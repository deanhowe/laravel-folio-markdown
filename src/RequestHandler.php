<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown;

use Closure;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Pipeline;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Moof\FolioMarkdown\Parsing\FrontMatterParser;
use Moof\FolioMarkdown\Parsing\SnippetHandler;
use Moof\FolioMarkdown\Pipeline\MatchedView;
use Moof\FolioMarkdown\Rendering\MarkdownRenderer;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class RequestHandler
{
    /**
     * Create a new request handler instance.
     * This handler processes incoming HTTP requests and matches them to the appropriate views.
     *
     * @param  FolioMarkdownManager  $manager  The FolioMarkdown manager instance
     * @param  array<int, MountPath>  $mountPaths  The mount paths to match against
     * @param  Closure|null  $renderUsing  Optional custom rendering callback
     * @param  Closure|null  $onViewMatch  Optional callback to execute when a view is matched
     * @return void
     */
    public function __construct(
        protected FolioMarkdownManager $manager,
        protected array $mountPaths,
        protected ?Closure $renderUsing = null,
        protected ?Closure $onViewMatch = null,
    ) {}

    /**
     * Handle the incoming request using Folio.
     * This method processes the request by validating the path, matching it against
     * mount paths, applying middleware, and rendering the appropriate view.
     *
     * @param  Request  $request  The incoming HTTP request
     * @return mixed The response to the request (typically a Response object)
     *
     * @throws NotFoundHttpException When no view matches the request
     * @throws HttpException When the request path is invalid
     */
    public function __invoke(Request $request): mixed
    {
        // Validate request path for security
        $requestPath = $request->path();

        // Strip .html extension if present
        if (str_ends_with($requestPath, '.html')) {
            $requestPath = substr($requestPath, 0, -5);
        }

        // Check for suspicious patterns in the request path
        if (preg_match('#(\.{2,}[/\\\]|[/\\\]\.{2,}|[<>:"|?*])#', $requestPath)) {
            abort(400, 'Invalid request path');
        }

        // Normalize the request path
        $requestPath = '/'.ltrim($requestPath, '/');

        // Validate request path length
        if (strlen($requestPath) > 1000) {
            abort(414, 'Request URI too long');
        }

        $matchedView = null;
        foreach ($this->mountPaths as $mountPath) {
            // Ensure the request path starts with the mount path's base URI
            if (! str_starts_with(mb_strtolower($requestPath), $mountPath->baseUri)) {
                continue;
            }

            $uri = '/'.ltrim(substr($requestPath, strlen($mountPath->baseUri)), '/');

            // Validate URI length
            if (strlen($uri) > 1000) {
                abort(414, 'Request URI too long');
            }

            // Validate URI format
            if (! preg_match('#^[a-zA-Z0-9/_\-\.]*$#', ltrim($uri, '/'))) {
                abort(400, 'Invalid URI format');
            }

            if ($matchedView = (new Router($mountPath, $this->manager->supportedExtensions()))->match($request, $uri)) {
                break;
            }
        }

        abort_unless($matchedView ?? false, 404);

        if ($name = $matchedView->name()) {
            $request->route()->action['as'] = $name;
        }

        app(Dispatcher::class)->dispatch(new Events\ViewMatched($matchedView, $mountPath));

        $middleware = collect($this->middleware($mountPath, $matchedView));

        return (new Pipeline(app()))
            ->send($request)
            ->through($middleware->all())
            ->then(function (Request $request) use ($matchedView, $middleware) {
                if ($this->onViewMatch) {
                    ($this->onViewMatch)($matchedView);
                }

                $response = $this->renderUsing
                    ? ($this->renderUsing)($request, $matchedView)
                    : $this->toResponse($request, $matchedView);

                $app = app();

                $app->make(FolioMarkdownManager::class)->terminateUsing(function () use ($middleware, $app, $request, $response) {
                    $middleware->filter(fn ($m) => is_string($m) && class_exists($m) && method_exists($m, 'terminate'))
                        ->map(fn (string $m) => $app->make($m))
                        ->each(fn (object $m) => $app->call([$m, 'terminate'], ['request' => $request, 'response' => $response]));

                    $request->route()->action['as'] = 'moof-foliomarkdown';
                });

                return $response;
            });
    }

    /**
     * Get the middleware that should be applied to the matched view.
     * This method resolves and combines middleware from the mount path and the matched view,
     * ensuring that the 'web' middleware group is always included and duplicates are removed.
     *
     * @param  MountPath  $mountPath  The mount path containing middleware configuration
     * @param  MatchedView  $matchedView  The matched view to get middleware for
     * @return array<int, string|object> The resolved middleware instances or class names
     */
    protected function middleware(MountPath $mountPath, MatchedView $matchedView): array
    {
        return Route::resolveMiddleware(
            $mountPath
                ->middleware
                ->match($matchedView)
                ->prepend('web')
                ->merge($matchedView->inlineMiddleware())
                ->unique()
                ->values()
                ->all()
        );
    }

    /**
     * Create a response instance for the given matched view.
     * This method handles different view types (.blade.php vs .md files) and renders
     * them appropriately, either using Laravel's View system or the markdown renderer.
     *
     * @param  Request  $request  The incoming HTTP request
     * @param  MatchedView  $matchedView  The matched view to create a response for
     * @return \Symfony\Component\HttpFoundation\Response|Response The HTTP response
     */
    protected function toResponse(Request $request, MatchedView $matchedView): \Symfony\Component\HttpFoundation\Response|Response
    {
        if (Str::of($matchedView->path)->endsWith('.blade.php')) {
            $view = View::file($matchedView->path, $matchedView->data);

            return Route::toResponse($request, app()->call(
                $matchedView->renderUsing(),
                ['view' => $view, ...$view->getData()]
            ) ?? $view);
        }

        // Render the markdown content with the path for caching
        return $this->renderFolioPages($matchedView->path, $matchedView->data);
    }

    /**
     * Render Folio pages from markdown files.
     *
     * @param  string  $path  The path to the markdown file
     * @param  array<string, mixed>  $data  Additional data to pass to the view
     * @return Response The HTTP response
     *
     * @throws \InvalidArgumentException When invalid arguments are provided in metadata
     * @throws \TypeError When type errors occur during metadata processing
     * @throws \RuntimeException When runtime errors occur during processing
     * @throws \LogicException When logical errors occur in the code
     */
    public static function renderFolioPages(string $path, array $data): Response
    {
        // A site's own renderer, plugged in with FolioMarkdown::renderPagesUsing(), replaces the default below.
        if ($renderer = app(FolioMarkdownManager::class)->pageRenderer()) {
            return $renderer($path, $data);
        }

        // Load snippets using the SnippetHandler
        $snippetHandler = new SnippetHandler(new Filesystem);
        $snippets = $snippetHandler->loadSnippets($path);

        // Parse front matter using the FrontMatterParser
        $frontMatterParser = new FrontMatterParser;
        $document = $frontMatterParser->parseFile($path);

        // Get the front matter and body
        $matter = $document->matter();
        $body = $document->body();

        // Process view data
        $viewData = $frontMatterParser->processViewData($matter, $data, $path);

        // Get the view name from the view data or use the default from config
        $view = $viewData['view'] ?? config('folio-markdown.default_view', 'page');

        // Render the markdown content using the MarkdownRenderer
        // Pass the path for caching purposes
        $markdownRenderer = app(MarkdownRenderer::class);

        // Blade inside the body is compiled while the Markdown renders, before the page view gets its data:
        // share the page meta now so {{ $meta['title'] }} and <x-foo :meta="$meta"> work in the body.
        \Illuminate\Support\Facades\View::share('meta', $viewData['meta'] ?? $matter);

        $renderedContent = $markdownRenderer->render($body, $path);

        // Add snippets to the view data
        $viewData['meta']['snippets'] = $snippets;

        // Create and return the response
        return $markdownRenderer->createResponse($renderedContent, $view, $viewData);
    }
}
