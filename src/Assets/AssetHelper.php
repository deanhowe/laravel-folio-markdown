<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Assets;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Moof\FolioMarkdown\FolioMarkdownManager;

/**
 * Helper class for asset handling in Blade templates.
 */
class AssetHelper
{
    /**
     * The asset manager instance.
     */
    protected AssetManager $assetManager;

    /**
     * Create a new AssetHelper instance.
     *
     * @param  AssetManager|null  $assetManager  The asset manager instance
     */
    public function __construct(?AssetManager $assetManager = null)
    {
        $this->assetManager = $assetManager ?? new AssetManager;
    }

    /**
     * Register Blade directives for asset handling.
     */
    public function registerBladeDirectives(): void
    {
        // Register the @asset directive
        Blade::directive('asset', function ($expression) {
            return "<?php echo app(\Moof\FolioMarkdown\Assets\AssetHelper::class)->asset($expression); ?>";
        });

        // Register the @image directive
        Blade::directive('image', function ($expression) {
            return "<?php echo app(\Moof\FolioMarkdown\Assets\AssetHelper::class)->image($expression); ?>";
        });

        // Register the @video directive
        Blade::directive('video', function ($expression) {
            return "<?php echo app(\Moof\FolioMarkdown\Assets\AssetHelper::class)->video($expression); ?>";
        });

        // Register the @audio directive
        Blade::directive('audio', function ($expression) {
            return "<?php echo app(\Moof\FolioMarkdown\Assets\AssetHelper::class)->audio($expression); ?>";
        });

        // Register the @document directive
        Blade::directive('document', function ($expression) {
            return "<?php echo app(\Moof\FolioMarkdown\Assets\AssetHelper::class)->document($expression); ?>";
        });
    }

    /**
     * Generate a URL for an asset.
     *
     * @param  string  $path  The path to the asset
     * @param  array<string, mixed>  $attributes  Additional attributes for the asset
     * @return string The URL for the asset
     */
    public function asset(string $path, array $attributes = []): string
    {
        $markdownPath = $this->getCurrentMarkdownPath();

        return $this->assetManager->generateAssetUrl($path, $markdownPath);
    }

    /**
     * Generate HTML for an image asset.
     *
     * @param  string  $path  The path to the image
     * @param  array<string, mixed>  $attributes  Additional attributes for the image
     * @return string The HTML for the image
     */
    public function image(string $path, array $attributes = []): string
    {
        $markdownPath = $this->getCurrentMarkdownPath();

        $assetData = $this->assetManager->processAsset($path, $markdownPath, $attributes);

        return $this->assetManager->generateAssetHtml($assetData);
    }

    /**
     * Generate HTML for a video asset.
     *
     * @param  string  $path  The path to the video
     * @param  array<string, mixed>  $attributes  Additional attributes for the video
     * @return string The HTML for the video
     */
    public function video(string $path, array $attributes = []): string
    {
        $markdownPath = $this->getCurrentMarkdownPath();

        $assetData = $this->assetManager->processAsset($path, $markdownPath, $attributes);

        return $this->assetManager->generateAssetHtml($assetData);
    }

    /**
     * Generate HTML for an audio asset.
     *
     * @param  string  $path  The path to the audio
     * @param  array<string, mixed>  $attributes  Additional attributes for the audio
     * @return string The HTML for the audio
     */
    public function audio(string $path, array $attributes = []): string
    {
        $markdownPath = $this->getCurrentMarkdownPath();

        $assetData = $this->assetManager->processAsset($path, $markdownPath, $attributes);

        return $this->assetManager->generateAssetHtml($assetData);
    }

    /**
     * Generate HTML for a document asset.
     *
     * @param  string  $path  The path to the document
     * @param  array<string, mixed>  $attributes  Additional attributes for the document
     * @return string The HTML for the document
     */
    public function document(string $path, array $attributes = []): string
    {
        $markdownPath = $this->getCurrentMarkdownPath();

        $assetData = [
            'type' => 'document',
            'url' => $this->assetManager->generateAssetUrl($path, $markdownPath),
            'attributes' => $attributes,
        ];

        return $this->assetManager->generateAssetHtml($assetData);
    }

    /**
     * Get the current markdown path from the route.
     *
     * @return string The current markdown path
     */
    protected function getCurrentMarkdownPath(): string
    {
        // Try to get the current matched view from the FolioMarkdownManager
        $manager = app(FolioMarkdownManager::class);
        $data = $manager->data();

        if (isset($data['__path'])) {
            return $data['__path'];
        }

        // Fall back to the current route action
        $route = Route::current();

        if ($route && isset($route->action['uses'])) {
            $action = $route->action['uses'];

            if (is_string($action) && Str::startsWith($action, 'Moof\FolioMarkdown\\')) {
                // This is a Folio route, try to get the path from the parameters
                $parameters = $route->parameters();

                if (isset($parameters['path'])) {
                    return $parameters['path'];
                }
            }
        }

        // Fall back to the base asset path from config
        return config('folio-markdown.assets.path', public_path('assets'));
    }
}
