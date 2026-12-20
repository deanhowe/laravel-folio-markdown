<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Rendering;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use League\CommonMark\Extension\ExtensionInterface;
use Moof\FolioMarkdown\Caching\CodeSnippetCache;
use Moof\FolioMarkdown\Caching\MarkdownCache;
use Moof\FolioMarkdown\FolioMarkdownManager;
use Moof\FolioMarkdown\Markdown\AssetHandlingExtension;
use Moof\FolioMarkdown\Markdown\BladeRendererExtension;
use Moof\FolioMarkdown\Security\HtmlPurifier;
use Moof\FolioMarkdown\Security\XssProtector;
use Spatie\LaravelMarkdown\MarkdownRenderer as SpatieMarkdownRenderer;
use Stevebauman\Purify\Facades\Purify;

/**
 * Class responsible for rendering markdown content to HTML.
 */
class MarkdownRenderer
{
    /**
     * The Spatie Markdown renderer instance.
     */
    protected SpatieMarkdownRenderer $renderer;

    /**
     * The rendering options.
     *
     * @var array<string, mixed>
     */
    protected array $options;

    /**
     * Custom extensions for the markdown renderer.
     *
     * @var array<int, ExtensionInterface>
     */
    protected array $extensions = [];

    /**
     * Custom block renderers.
     *
     * @var array<string, callable>
     */
    protected array $blockRenderers = [];

    /**
     * Custom inline renderers.
     *
     * @var array<string, callable>
     */
    protected array $inlineRenderers = [];

    /**
     * The markdown cache instance.
     */
    protected ?MarkdownCache $cache;

    /**
     * The code snippet cache instance.
     */
    protected ?CodeSnippetCache $snippetCache;

    /**
     * The HTML purifier instance.
     */
    protected ?HtmlPurifier $htmlPurifier = null;

    /**
     * The XSS protector instance.
     */
    protected ?XssProtector $xssProtector = null;

    /**
     * Whether to preserve snippet placeholders (for testing).
     */
    protected bool $preserveSnippetPlaceholders = false;

    /**
     * Create a new MarkdownRenderer instance.
     *
     * @param  SpatieMarkdownRenderer  $renderer  The Spatie Markdown renderer
     * @param  FolioMarkdownManager|null  $manager  The FolioMarkdown manager
     * @param  MarkdownCache|null  $cache  The markdown cache
     * @param  CodeSnippetCache|null  $snippetCache  The code snippet cache
     * @param  HtmlPurifier|null  $htmlPurifier  The HTML purifier
     * @param  XssProtector|null  $xssProtector  The XSS protector
     */
    public function __construct(
        SpatieMarkdownRenderer $renderer,
        ?FolioMarkdownManager $manager = null,
        ?MarkdownCache $cache = null,
        ?CodeSnippetCache $snippetCache = null,
        ?HtmlPurifier $htmlPurifier = null,
        ?XssProtector $xssProtector = null
    ) {
        $this->renderer = $renderer;
        $this->options = config('folio-markdown.markdown.options', []);
        $this->cache = $cache;
        $this->snippetCache = $snippetCache ?? $this->createDefaultCodeSnippetCache();

        // Always ensure we have an HTML purifier for security
        $this->htmlPurifier = $htmlPurifier ?? $this->createDefaultHtmlPurifier();

        // Always ensure we have an XSS protector for security
        $this->xssProtector = $xssProtector ?? $this->createDefaultXssProtector();

        $theme = $manager?->theme();

        // Register extensions from config
        $configExtensions = config('folio-markdown.markdown.extensions', []);
        foreach ($configExtensions as $extension) {
            if ($extension === BladeRendererExtension::class && is_string($theme) && $renderer::class === SpatieMarkdownRenderer::class) {
                $this->addExtension(new BladeRendererExtension($theme));
            } elseif (class_exists($extension) && is_subclass_of($extension, ExtensionInterface::class)) {
                $this->addExtension(new $extension);
            }
        }

        // Configure the renderer based on options
        if (isset($this->options['highlight']) && $this->options['highlight'] === false) {
            $this->renderer->disableHighlighting();
        }

        if (isset($this->options['anchors']) && $this->options['anchors'] === false) {
            $this->renderer->disableAnchors();
        }

        if (isset($this->options['github_flavored']) && $this->options['github_flavored'] === true) {
            $this->renderer->commonmarkOptions(['github_flavored' => true]);
        }

        if (isset($this->options['max_nesting_level'])) {
            $this->renderer->commonmarkOptions(['max_nesting_level' => $this->options['max_nesting_level']]);
        }

        // Apply theme from the manager if provided
        if ($theme !== null) {
            $this->renderer->highlightTheme($theme);
        }
    }

    /**
     * Set the markdown cache.
     *
     * @param  MarkdownCache  $cache  The markdown cache
     */
    public function setCache(MarkdownCache $cache): self
    {
        $this->cache = $cache;

        return $this;
    }

    /**
     * Set whether to preserve snippet placeholders (for testing).
     *
     * @param  bool  $preserve  Whether to preserve snippet placeholders
     */
    public function preserveSnippetPlaceholders(bool $preserve = true): self
    {
        $this->preserveSnippetPlaceholders = $preserve;

        return $this;
    }

    /**
     * Get the markdown cache.
     *
     * @return MarkdownCache|null The markdown cache
     */
    public function getCache(): ?MarkdownCache
    {
        return $this->cache;
    }

    /**
     * Add a custom extension to the markdown renderer.
     *
     * @param  ExtensionInterface  $extension  The extension to add
     */
    public function addExtension(ExtensionInterface $extension): self
    {
        $this->extensions[] = $extension;

        return $this;
    }

    /**
     * Add a custom block renderer to the markdown renderer.
     *
     * @param  string  $blockClass  The block class to render
     * @param  callable  $renderer  The renderer function
     */
    public function addBlockRenderer(string $blockClass, callable $renderer): self
    {
        $this->blockRenderers[$blockClass] = $renderer;

        return $this;
    }

    /**
     * Add a custom inline renderer to the markdown renderer.
     *
     * @param  string  $inlineClass  The inline class to render
     * @param  callable  $renderer  The renderer function
     */
    public function addInlineRenderer(string $inlineClass, callable $renderer): self
    {
        $this->inlineRenderers[$inlineClass] = $renderer;

        return $this;
    }

    /**
     * Apply all registered extensions and renderers to the markdown renderer.
     *
     * @param  string|null  $path  The path to the markdown file being rendered
     */
    protected function applyExtensionsAndRenderers(?string $path = null): void
    {
        // Apply extensions
        foreach ($this->extensions as $extension) {
            // Set the markdown path on AssetHandlingExtension if available
            if ($extension instanceof AssetHandlingExtension && $path !== null) {
                $extension->setMarkdownPath($path);
            }

            $this->renderer->addExtension($extension);
        }

        // Apply block renderers
        foreach ($this->blockRenderers as $blockClass => $renderer) {
            $this->renderer->addBlockRenderer($blockClass, new CallableNodeRendererAdapter($renderer));
        }

        // Apply inline renderers
        foreach ($this->inlineRenderers as $inlineClass => $renderer) {
            $this->renderer->addInlineRenderer($inlineClass, new CallableNodeRendererAdapter($renderer));
        }
    }

    /**
     * Render markdown content to HTML.
     *
     * @param  string  $content  The markdown content to render
     * @param  string|null  $path  The path to the file (for cache key generation)
     * @return string The rendered HTML
     */
    public function render(string $content, ?string $path = null): string
    {
        // Validate input content
        if (empty($content)) {
            return '';
        }

        // Check for potentially malicious content
        if ($this->xssProtector->containsXss($content)) {
            Log::warning('Potential XSS attack detected in markdown content', [
                'path' => $path ?? 'unknown',
                'content_preview' => substr($content, 0, 100).(strlen($content) > 100 ? '...' : ''),
            ]);
        }

        // Placeholder mode is diagnostic only. A highlighted placeholder is split across
        // spans and can no longer be restored. Never cache this mode as a rendered page.
        if ($this->preserveSnippetPlaceholders) {
            $escaped = str_replace(['<?', '?>'], ['&lt;?', '?&gt;'], $content);

            return $this->renderDocument($this->snippetCache->processSnippets($escaped, $path), $path);
        }

        if ($this->cache === null || $path === null) {
            return $this->renderDocument($content, $path);
        }

        $cacheKey = $this->cache->generateKey($path, $content);

        return $this->cache->remember($cacheKey, null, fn () => $this->renderDocument($content, $path));
    }

    private function renderDocument(string $content, ?string $path): string
    {
        // BladeRendererExtension isolates the actual CommonMark code nodes before
        // compiling the page, so the highlighter sees the example exactly as written.
        $this->applyExtensionsAndRenderers($path);
        $html = $this->renderer->toHtml($content);
        $html = str_replace(['<?', '?>'], ['&lt;?', '?&gt;'], $html);

        return $this->htmlPurifier->purify(UniqueHeadingIds::apply($html));
    }

    /**
     * Create a default HTML purifier instance.
     *
     * @return HtmlPurifier The default HTML purifier
     */
    protected function createDefaultHtmlPurifier(): HtmlPurifier
    {
        return new HtmlPurifier;
    }

    /**
     * Create a default XSS protector instance.
     *
     * @return XssProtector The default XSS protector
     */
    protected function createDefaultXssProtector(): XssProtector
    {
        return new XssProtector;
    }

    /**
     * Create a default code snippet cache instance.
     *
     * @return CodeSnippetCache The default code snippet cache
     */
    protected function createDefaultCodeSnippetCache(): CodeSnippetCache
    {
        return new CodeSnippetCache(app('cache.store'));
    }

    /**
     * Create a response with the rendered content.
     *
     * @param  string  $content  The rendered HTML content
     * @param  string|null  $view  The view to use for rendering
     * @param  array<string, mixed>  $viewData  The data to pass to the view
     * @return Response The HTTP response
     */
    public function createResponse(string $content, ?string $view, array $viewData): Response
    {
        // Get response settings from config
        $contentType = config('folio-markdown.response.content_type', 'text/html');
        $statusCode = config('folio-markdown.response.status_code', 200);

        // Use the provided view or fall back to the default view from config
        $viewToUse = $view ?? config('folio-markdown.default_view', 'page');

        // Create the response
        $response = null;

        if ($viewToUse !== null && View::exists($viewToUse)) {
            $viewData['slot'] = $viewData['content'] = $content;

            $response = new Response(
                View::make($viewToUse, $viewData),
                $statusCode,
                ['Content-Type' => $contentType],
            );
        } else {
            // Return the "bland" Markdown
            $response = new Response(
                $content,
                $statusCode,
                ['Content-Type' => $contentType],
            );
        }

        // Always add XSS protection headers
        $response = $this->xssProtector->addXssHeaders($response);

        return $response;
    }
}
