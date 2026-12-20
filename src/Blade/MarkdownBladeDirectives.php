<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Blade;

use Illuminate\Support\Facades\Blade;
use Moof\FolioMarkdown\Rendering\MarkdownRenderer;

/**
 * Class responsible for registering Markdown-specific Blade directives.
 */
class MarkdownBladeDirectives
{
    /**
     * The markdown renderer instance.
     */
    protected MarkdownRenderer $renderer;

    /**
     * Create a new MarkdownBladeDirectives instance.
     *
     * @param  MarkdownRenderer  $renderer  The markdown renderer
     */
    public function __construct(MarkdownRenderer $renderer)
    {
        $this->renderer = $renderer;
    }

    /**
     * Register all Markdown-specific Blade directives.
     */
    public function register(): void
    {
        $this->registerMarkdownDirective();
        $this->registerComponentDirectives();
    }

    /**
     * Register the @markdown directive for rendering Markdown content.
     */
    protected function registerMarkdownDirective(): void
    {
        // Register the @markdown directive
        Blade::directive('markdown', function ($expression) {
            return "<?php echo app(\Moof\FolioMarkdown\Blade\MarkdownBladeDirectives::class)->renderMarkdown($expression); ?>";
        });

        // Register the @markdownFile directive
        Blade::directive('markdownFile', function ($expression) {
            return "<?php echo app(\Moof\FolioMarkdown\Blade\MarkdownBladeDirectives::class)->renderMarkdownFile($expression); ?>";
        });
    }

    /**
     * Register directives for including Blade components in Markdown.
     */
    protected function registerComponentDirectives(): void
    {
        // Register the @markdownComponent directive
        Blade::directive('markdownComponent', function ($expression) {
            return "<?php echo app(\Moof\FolioMarkdown\Blade\MarkdownBladeDirectives::class)->renderComponent($expression); ?>";
        });
    }

    /**
     * Render Markdown content to HTML.
     *
     * @param  string  $content  The Markdown content to render
     * @param  array<string, mixed>  $options  Additional rendering options
     * @return string The rendered HTML
     */
    public function renderMarkdown(string $content, array $options = []): string
    {
        // Remove any leading/trailing quotes from the content
        $content = trim($content, "'\"");

        return $this->renderer->render($content);
    }

    /**
     * Render a Markdown file to HTML.
     *
     * @param  string  $path  The path to the Markdown file
     * @param  array<string, mixed>  $options  Additional rendering options
     * @return string The rendered HTML
     */
    public function renderMarkdownFile(string $path, array $options = []): string
    {
        // Remove any leading/trailing quotes from the path
        $path = trim($path, "'\"");

        // Ensure the path is valid
        if (! file_exists($path)) {
            return "<!-- Markdown file not found: {$path} -->";
        }

        // Read the file content
        $content = file_get_contents($path);

        if ($content === false) {
            return "<!-- Error reading Markdown file: {$path} -->";
        }

        return $this->renderer->render($content, $path);
    }

    /**
     * Render a Blade component within Markdown.
     *
     * @param  string  $component  The component name
     * @param  array<string, mixed>  $attributes  The component attributes
     * @return string The rendered component
     */
    public function renderComponent(string $component, array $attributes = []): string
    {
        // Remove any leading/trailing quotes from the component name
        $component = trim($component, "'\"");

        // Render the component using Blade's component method
        return Blade::renderComponent($component, $attributes);
    }
}
