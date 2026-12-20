<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown;

use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Moof\FolioMarkdown\Pipeline\MatchedView;
use Moof\FolioMarkdown\Routing\RouteConstraintManager;
use Moof\FolioMarkdown\Theme\ThemeManager;
use Symfony\Component\HttpFoundation\Response;

class FolioMarkdownManager
{
    // --------------------------------------------------------------------------
    // Properties
    // --------------------------------------------------------------------------
    /**
     * The supported file extensions.
     *
     * @var string[]
     */
    protected array $supportedExtensions;

    /**
     * The mount paths.
     *
     * @var array<int, MountPath>
     */
    protected array $mountPaths = [];

    /**
     * A site's own function for turning a markdown file into a page, or null for the engine's default.
     *
     * @var (Closure(string, array<string, mixed>): Response)|null
     */
    protected ?Closure $pageRenderer = null;

    /**
     * Create a new FolioMarkdownManager instance.
     *
     * @param  ThemeManager|null  $themeManager  The theme manager instance
     * @param  RouteConstraintManager|null  $constraintManager  The route constraint manager instance
     */
    public function __construct(
        ?ThemeManager $themeManager = null,
        ?RouteConstraintManager $constraintManager = null
    ) {
        $this->supportedExtensions = config('folio-markdown.extensions', ['.blade.php', '.blade.md', '.md']);
        $this->themeManager = $themeManager ?? new ThemeManager(
            config('folio-markdown.markdown.theme', 'default')
        );
        $this->constraintManager = $constraintManager ?? new RouteConstraintManager;
    }

    /**
     * The callback that should be used to render matched views.
     */
    protected ?Closure $renderUsing = null;

    /**
     * The callback that should be used when terminating the manager.
     */
    protected ?Closure $terminateUsing = null;

    /**
     * The view that was last matched by Folio.
     */
    protected ?MatchedView $lastMatchedView = null;

    /**
     * The theme manager instance.
     */
    private ThemeManager $themeManager;

    /**
     * The route constraint manager instance.
     */
    private RouteConstraintManager $constraintManager;

    // --------------------------------------------------------------------------
    // Theme Methods
    // --------------------------------------------------------------------------

    /**
     * Get the current theme for Markdown rendering.
     *
     * @return string|array<string, string> The current theme
     */
    public function theme(): string|array
    {
        return $this->themeManager->getCurrentTheme();
    }

    /**
     * Set the theme for Markdown rendering.
     *
     * @param  string|array<string, string>  $theme  The theme to use
     * @return $this
     */
    public function setTheme(string|array $theme): self
    {
        $this->themeManager->setTheme($theme);

        return $this;
    }

    /**
     * Register a custom theme.
     *
     * @param  string  $name  The name of the theme
     * @param  string|array<string, string>  $theme  The theme or themes
     * @return $this
     */
    public function registerTheme(string $name, string|array $theme): self
    {
        $this->themeManager->registerTheme($name, $theme);

        return $this;
    }

    /**
     * Get all available themes.
     *
     * @return array<string, string|array<string, string>> The available themes
     */
    public function getAvailableThemes(): array
    {
        return $this->themeManager->getAvailableThemes();
    }

    /**
     * Check if a theme exists.
     *
     * @param  string  $name  The name of the theme
     * @return bool True if the theme exists, false otherwise
     */
    public function themeExists(string $name): bool
    {
        return $this->themeManager->themeExists($name);
    }

    // --------------------------------------------------------------------------
    // Routing Methods
    // --------------------------------------------------------------------------

    /**
     * Register a route to handle page based routing at the given paths.
     * This method creates a new PendingRoute instance that can be further configured.
     *
     * @param  string|null  $path  The directory path to register, or null to use the default path
     * @param  string|null  $uri  The URI to mount the path at
     * @param  array<string, array<int, string>>  $middleware  The middleware to apply to the route
     * @return PendingRoute The pending route instance for method chaining
     *
     * @throws InvalidArgumentException If the path is invalid
     */
    public function route(?string $path = null, ?string $uri = '/', array $middleware = []): PendingRoute
    {
        return new PendingRoute(
            $this,
            $path ? $path : config('view.paths')[0].'/pages',
            $uri,
            $middleware
        );
    }

    /**
     * Registers the given route for handling by the FolioMarkdown system.
     * This method validates the inputs and creates a MountPath instance.
     *
     * @param  string  $path  The directory path to register
     * @param  string  $uri  The URI to mount the path at
     * @param  array<string, array<int, string>>  $middleware  The middleware to apply to the route
     * @param  string|null  $domain  The domain to restrict the route to, or null for any domain
     *
     * @throws InvalidArgumentException If the path is not a directory
     * @throws InvalidArgumentException If the path contains directory traversal sequences
     * @throws InvalidArgumentException If the URI contains invalid characters
     * @throws InvalidArgumentException If the middleware structure is invalid
     * @throws InvalidArgumentException If the domain format is invalid
     */
    public function registerRoute(string $path, string $uri, array $middleware, ?string $domain): void
    {
        // Validate path for directory traversal attempts
        $originalPath = $path;
        $path = realpath($path);

        // Check if path contains suspicious patterns, ignore this in testing
        if (app()->environment('production') && preg_match('#(\.{2,}[/\\\]|[/\\\]\.{2,})#', $originalPath)) {
            throw new InvalidArgumentException("The given path [{$originalPath}] contains directory traversal sequences.");
        }

        // Validate URI format
        if (! preg_match('#^[a-zA-Z0-9/_-]*$#', ltrim($uri, '/'))) {
            throw new InvalidArgumentException("The given URI [{$uri}] contains invalid characters.");
        }

        $uri = '/'.ltrim($uri, '/');

        if (! $path || ! is_dir($path)) {
            throw new InvalidArgumentException("The given path [{$originalPath}, {$path}] is not a directory.");
        }

        // Validate middleware array structure
        foreach ($middleware as $group => $middlewareList) {
            if (! is_string($group) || ! is_array($middlewareList)) {
                throw new InvalidArgumentException('Invalid middleware structure. Expected array<string, array<int, string>>.');
            }

            foreach ($middlewareList as $middlewareName) {
                if (! is_string($middlewareName) && ! is_callable($middlewareName)) {
                    throw new InvalidArgumentException('Invalid middleware name. Expected string or callable.');
                }
            }
        }

        // Validate domain if provided
        if ($domain !== null) {
            // Allow domain patterns with placeholders like {domain}
            $patternDomain = preg_replace('/\{[a-zA-Z0-9_]+\}/', 'placeholder', $domain);

            if (! preg_match('/^(?:(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]*[a-zA-Z0-9])?\.)+[a-zA-Z0-9](?:[a-zA-Z0-9-]*[a-zA-Z0-9])?|\[(?:(?:25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)\.){3}(?:25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?|[a-zA-Z0-9-]*[a-zA-Z0-9]:(?:[\x01-\x08\x0b\x0c\x0e-\x1f\x21-\x5a\x53-\x7f]|\\[\x01-\x09\x0b\x0c\x0e-\x7f])+)\])$/', $patternDomain)) {
                throw new InvalidArgumentException("The given domain [{$domain}] is not valid.");
            }
        }

        $this->mountPaths[] = $mountPath = new MountPath(
            $path,
            $uri,
            $middleware,
            $domain,
        );

        Route::fallback($this->handler())->name('moof-foliomarkdown');
    }

    /**
     * Get the request handler function that processes incoming HTTP requests.
     * This method creates a closure that filters mount paths based on the request path,
     * then delegates to the RequestHandler class for further processing.
     *
     * @return Closure The request handler function that takes a Request object and returns a response
     */
    protected function handler(): Closure
    {
        return function (Request $request) {
            $this->terminateUsing = null;

            $mountPaths = collect($this->mountPaths)->filter(
                fn (MountPath $mountPath) => str_starts_with(mb_strtolower('/'.$request->path()), $mountPath->baseUri)
            )->all();

            return (new RequestHandler(
                $this,
                $mountPaths,
                $this->renderUsing,
                fn (MatchedView $matchedView) => $this->lastMatchedView = $matchedView,
            ))($request);
        };
    }

    // --------------------------------------------------------------------------
    // Extension Methods
    // --------------------------------------------------------------------------

    /**
     * Set the supported file extensions for markdown files.
     * This method configures which file extensions will be processed by the FolioMarkdown system.
     *
     * @param  array<int, string>  $extensions  The file extensions to support (e.g., ['.md', '.blade.md'])
     * @return static Returns the current instance for method chaining
     */
    public function extensions(array $extensions = []): static
    {
        $this->supportedExtensions = $extensions;

        return $this;
    }

    /**
     * Get the supported file extensions.
     *
     * @return array<int, string> The supported file extensions
     */
    public function supportedExtensions(): array
    {
        return $this->supportedExtensions;
    }

    // --------------------------------------------------------------------------
    // Routing Constraint Methods
    // --------------------------------------------------------------------------

    /**
     * Get the route constraint manager.
     *
     * @return RouteConstraintManager The constraint manager
     */
    public function constraints(): RouteConstraintManager
    {
        return $this->constraintManager;
    }

    // --------------------------------------------------------------------------
    // Middleware Methods
    // --------------------------------------------------------------------------

    /**
     * Get the middleware that should be applied to the Folio handled URI.
     *
     * @param  string  $uri  The URI to get middleware for
     * @return array<int, string> The list of middleware to apply
     */
    public function middlewareFor(string $uri): array
    {
        foreach ($this->mountPaths as $mountPath) {
            if (! $matchedView = (new Router($mountPath, $this->supportedExtensions, $this->constraintManager))->match(new Request, $uri)) {
                continue;
            }

            return $mountPath->middleware->match($matchedView)->merge(
                $matchedView->inlineMiddleware()
            )->unique()->values()->all();
        }

        return [];
    }

    // --------------------------------------------------------------------------
    // Data and View Methods
    // --------------------------------------------------------------------------

    /**
     * Get a piece of data from the route / view that was last matched by Folio.
     *
     * @param  string|null  $key  The key to get data for, or null to get all data
     * @param  mixed  $default  The default value to return if the key doesn't exist
     * @return mixed The data value or default
     */
    public function data(?string $key = null, mixed $default = null): mixed
    {
        return Arr::get($this->lastMatchedView?->data ?: [], $key, $default);
    }

    /**
     * Specify the callback that should be used to render matched views.
     *
     * @param  Closure|null  $callback  The callback to use for rendering, or null to reset
     */
    public function renderUsing(?Closure $callback = null): static
    {
        $this->renderUsing = $callback;

        return $this;
    }

    // --------------------------------------------------------------------------
    // Termination Methods
    // --------------------------------------------------------------------------

    /**
     * Execute the pending termination callback.
     */
    public function terminate(): void
    {
        if ($this->terminateUsing) {
            try {
                ($this->terminateUsing)();
            } finally {
                $this->terminateUsing = null;
            }
        }
    }

    /**
     * Specify the callback that should be used when terminating the application.
     *
     * @param  Closure|null  $callback  The callback to use when terminating, or null to reset
     */
    public function terminateUsing(?Closure $callback = null): static
    {
        $this->terminateUsing = $callback;

        return $this;
    }

    // --------------------------------------------------------------------------
    // Path Methods
    // --------------------------------------------------------------------------

    /**
     * Get the array of mounted paths that have been registered.
     *
     * @return array<int, MountPath>
     */
    public function mountPaths(): array
    {
        return $this->mountPaths;
    }

    /**
     * Get the mounted directory paths as strings.
     *
     * @return array<int, string>
     */
    public function paths(): array
    {
        return collect($this->mountPaths)->map->path->all();
    }

    /**
     * Unmount all mounted paths
     */
    public function unmountPaths(): void
    {
        $this->mountPaths = [];
    }

    /**
     * Unmount a path from the mounted paths via it's index in $this->mountPaths or its $path
     */
    public function unmountPath(int|string $path): void
    {

        if (is_numeric($path) && isset($this->mountPaths[$path])) {
            unset($this->mountPaths[$path]);
        } else {
            $path = realpath($path);
            $this->mountPaths = collect($this->mountPaths)->filter(function ($mountPath) use ($path) {
                return ($mountPath->path != $path) ? $mountPath : null;
            })->toArray();
        }
    }

    // --------------------------------------------------------------------------
    // Magic Methods
    // --------------------------------------------------------------------------

    /**
     * Dynamically pass methods to a new pending route registration.
     * This magic method allows calling methods on a new PendingRoute instance
     * when they don't exist on the FolioMarkdownManager class.
     *
     * @param  string  $method  The method name to call on the PendingRoute instance
     * @param  array<int, mixed>  $parameters  The parameters to pass to the method
     * @return PendingRoute The PendingRoute instance after the method call
     */
    public function __call(string $method, array $parameters): PendingRoute
    {
        return $this->route()->$method(...$parameters);
    }

    /**
     * Plug in a site's own page renderer: it is called with the markdown file's path and the matched
     * route's data and returns the response. The engine's default renders safely (purified HTML, PHP tags
     * escaped, cached); a site that trusts its own authors, or needs a different page, supplies this one
     * function instead of copying RequestHandler. Pass null to go back to the default.
     *
     * @param  (Closure(string, array<string, mixed>): Response)|null  $renderer
     */
    public function renderPagesUsing(?Closure $renderer): static
    {
        $this->pageRenderer = $renderer;

        return $this;
    }

    /**
     * The site's page renderer, if one was plugged in.
     */
    public function pageRenderer(): ?Closure
    {
        return $this->pageRenderer;
    }

    /**
     * Site-wide front matter defaults that every page inherits (an array, or a function from the page's
     * path to an array). The page's own front matter and the route's data win over them.
     *
     * @param  array<string, mixed>|(Closure(string): array<string, mixed>)|null  $defaults
     */
    public function siteDefaultsUsing(array|Closure|null $defaults): static
    {
        config(['folio-markdown.site_defaults' => $defaults]);

        return $this;
    }
}
