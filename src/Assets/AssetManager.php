<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Assets;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Moof\FolioMarkdown\Security\PathTraversalProtector;

/**
 * Class responsible for managing assets referenced in markdown files.
 */
class AssetManager
{
    /**
     * The filesystem instance.
     */
    protected Filesystem $filesystem;

    /**
     * The configuration for asset handling.
     *
     * @var array<string, mixed>
     */
    protected array $config;

    /**
     * The path traversal protector instance.
     */
    protected ?PathTraversalProtector $pathTraversalProtector = null;

    /**
     * Create a new AssetManager instance.
     *
     * @param  Filesystem|null  $filesystem  The filesystem instance
     * @param  PathTraversalProtector|null  $pathTraversalProtector  The path traversal protector
     */
    public function __construct(
        ?Filesystem $filesystem = null,
        ?PathTraversalProtector $pathTraversalProtector = null
    ) {
        $this->filesystem = $filesystem ?? new Filesystem;
        $this->config = config('folio-markdown.assets', []);
        $this->pathTraversalProtector = $pathTraversalProtector;
    }

    /**
     * Check if asset handling is enabled.
     *
     * @return bool True if asset handling is enabled, false otherwise
     */
    public function isEnabled(): bool
    {
        return (bool) ($this->config['enabled'] ?? true);
    }

    /**
     * Get the asset type based on file extension.
     *
     * @param  string  $path  The path to the asset
     * @return string|null The asset type or null if not recognized
     */
    public function getAssetType(string $path): ?string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        foreach ($this->config['types'] ?? [] as $type => $settings) {
            if (in_array($extension, $settings['extensions'] ?? [])) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Resolve an asset path relative to a markdown file.
     *
     * @param  string  $assetPath  The relative path to the asset
     * @param  string  $markdownPath  The path to the markdown file
     * @return string The resolved absolute path to the asset
     *
     * @throws InvalidArgumentException If the asset path cannot be resolved
     */
    public function resolveAssetPath(string $assetPath, string $markdownPath): string
    {
        // If the asset path is already absolute, return it
        if (Str::startsWith($assetPath, '/') || preg_match('/^[a-zA-Z]:\\\\/', $assetPath) || Str::startsWith($assetPath, 'http')) {
            return $assetPath;
        }

        // If relative_to_markdown is enabled, resolve relative to the markdown file
        if ($this->config['organization']['relative_to_markdown'] ?? true) {
            $markdownDir = dirname($markdownPath);

            // Handle paths with "../" by resolving them properly
            if (Str::contains($assetPath, '../')) {
                // Split the path into segments
                $segments = explode('/', $assetPath);
                $resolvedSegments = [];

                foreach ($segments as $segment) {
                    if ($segment === '..') {
                        // Go up one directory level
                        array_pop($resolvedSegments);
                    } elseif ($segment !== '.') {
                        // Add the segment to the resolved path
                        $resolvedSegments[] = $segment;
                    }
                }

                // Special handling for paths that go up to the public directory
                if (Str::contains($assetPath, '../public/')) {
                    // Extract the part after "../public/"
                    $publicPath = Str::after($assetPath, '../public/');
                    $resolvedPath = public_path($publicPath);

                    if ($this->filesystem->exists($resolvedPath)) {
                        return $resolvedPath;
                    }
                }

                // Reconstruct the path
                $relativePath = implode('/', $resolvedSegments);
                $resolvedPath = $markdownDir;

                // Go up the directory tree based on the number of ".." segments
                $upCount = substr_count($assetPath, '../');
                for ($i = 0; $i < $upCount; $i++) {
                    $resolvedPath = dirname($resolvedPath);
                }

                $resolvedPath .= '/'.$relativePath;
            } else {
                $resolvedPath = $markdownDir.'/'.$assetPath;
            }

            // Validate the path using the path traversal protector if available
            if ($this->pathTraversalProtector !== null) {
                try {
                    $resolvedPath = $this->pathTraversalProtector->validatePath($resolvedPath);
                } catch (InvalidArgumentException $e) {
                    // Log the error and continue with the next resolution method
                    Log::warning('Invalid asset path', [
                        'asset_path' => $assetPath,
                        'markdown_path' => $markdownPath,
                        'resolved_path' => $resolvedPath,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            if ($this->filesystem->exists($resolvedPath)) {
                return $resolvedPath;
            }
        }

        // Try to resolve using the base asset path and type-specific subdirectories
        $assetType = $this->getAssetType($assetPath);
        $basePath = $this->config['path'] ?? public_path('assets');

        if ($assetType && isset($this->config['organization']['subdirectories'][$assetType])) {
            $subdir = $this->config['organization']['subdirectories'][$assetType];
            $resolvedPath = $basePath.'/'.$subdir.'/'.$assetPath;

            // Validate the path using the path traversal protector if available
            if ($this->pathTraversalProtector !== null) {
                try {
                    $resolvedPath = $this->pathTraversalProtector->validatePath($resolvedPath);
                } catch (InvalidArgumentException $e) {
                    // Log the error and continue with the next resolution method
                    Log::warning('Invalid asset path', [
                        'asset_path' => $assetPath,
                        'asset_type' => $assetType,
                        'resolved_path' => $resolvedPath,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            if ($this->filesystem->exists($resolvedPath)) {
                return $resolvedPath;
            }
        }

        // Try the base path directly
        $resolvedPath = $basePath.'/'.$assetPath;

        // Validate the path using the path traversal protector if available
        if ($this->pathTraversalProtector !== null) {
            try {
                $resolvedPath = $this->pathTraversalProtector->validatePath($resolvedPath);
            } catch (InvalidArgumentException $e) {
                // Log the error and throw an exception
                Log::warning('Invalid asset path', [
                    'asset_path' => $assetPath,
                    'resolved_path' => $resolvedPath,
                    'error' => $e->getMessage(),
                ]);
                throw new InvalidArgumentException("Invalid asset path: {$assetPath}");
            }
        }

        if ($this->filesystem->exists($resolvedPath)) {
            return $resolvedPath;
        }

        // If we couldn't resolve the path, throw an exception
        throw new InvalidArgumentException("Could not resolve asset path: {$assetPath}");
    }

    /**
     * Generate a URL for an asset.
     *
     * @param  string  $assetPath  The path to the asset
     * @param  string  $markdownPath  The path to the markdown file
     * @return string The URL for the asset
     */
    public function generateAssetUrl(string $assetPath, string $markdownPath): string
    {
        // If the asset path is already a URL, return it
        if (Str::startsWith($assetPath, 'http')) {
            return $assetPath;
        }

        try {
            // Resolve the asset path
            $resolvedPath = $this->resolveAssetPath($assetPath, $markdownPath);

            // If the path is outside the public directory, we need to generate a URL
            $baseUrl = $this->config['url'] ?? '/assets';
            $basePath = $this->config['path'] ?? public_path('assets');

            // If the resolved path is within the base path, generate a URL relative to the base URL
            if (Str::startsWith($resolvedPath, $basePath)) {
                $relativePath = Str::after($resolvedPath, $basePath);
                $url = $baseUrl.'/'.ltrim($relativePath, '/');
            } else {
                // For assets outside the base path, we'll use a relative URL from the markdown file
                $markdownDir = dirname($markdownPath);
                $relativePath = $this->getRelativePath($markdownDir, $resolvedPath);
                $url = $relativePath;
            }

            // Apply versioning if enabled
            if ($this->config['versioning']['enabled'] ?? true) {
                $url = $this->applyVersioning($url, $resolvedPath);
            }

            return $url;
        } catch (InvalidArgumentException $e) {
            // If we couldn't resolve the path, return the original path
            return $assetPath;
        }
    }

    /**
     * Apply versioning to an asset URL.
     *
     * @param  string  $url  The asset URL
     * @param  string  $resolvedPath  The resolved path to the asset
     * @return string The versioned URL
     */
    protected function applyVersioning(string $url, string $resolvedPath): string
    {
        // Get the versioning method
        $method = $this->config['versioning']['method'] ?? 'query';
        $parameter = $this->config['versioning']['parameter'] ?? 'v';

        // Generate a version based on the file's last modification time
        try {
            $version = $this->filesystem->lastModified($resolvedPath);
        } catch (\Exception $e) {
            // If we can't get the last modified time, use the current time
            $version = time();
        }

        // Apply versioning based on the method
        if ($method === 'query') {
            // Add a query parameter
            $separator = Str::contains($url, '?') ? '&' : '?';

            return $url.$separator.$parameter.'='.$version;
        } elseif ($method === 'filename') {
            // Insert the version before the file extension
            $pathInfo = pathinfo($url);
            $dirname = $pathInfo['dirname'] === '.' ? '' : $pathInfo['dirname'].'/';
            $filename = $pathInfo['filename'];
            $extension = $pathInfo['extension'] ?? '';

            return $dirname.$filename.'.'.$version.($extension ? '.'.$extension : '');
        }

        return $url;
    }

    /**
     * Get the relative path from one directory to another.
     *
     * @param  string  $from  The source directory
     * @param  string  $to  The target directory or file
     * @return string The relative path
     */
    protected function getRelativePath(string $from, string $to): string
    {
        // Normalize directory separators
        $from = str_replace('\\', '/', $from);
        $to = str_replace('\\', '/', $to);

        // Get the common prefix
        $commonPrefix = $this->getCommonPrefix($from, $to);

        // Remove the common prefix
        $fromParts = explode('/', substr($from, strlen($commonPrefix)));
        $toParts = explode('/', substr($to, strlen($commonPrefix)));

        // Build the relative path
        $relativePath = str_repeat('../', count($fromParts)).implode('/', $toParts);

        return $relativePath;
    }

    /**
     * Get the common prefix of two paths.
     *
     * @param  string  $path1  The first path
     * @param  string  $path2  The second path
     * @return string The common prefix
     */
    protected function getCommonPrefix(string $path1, string $path2): string
    {
        $parts1 = explode('/', $path1);
        $parts2 = explode('/', $path2);
        $common = '';

        foreach ($parts1 as $i => $part) {
            if (! isset($parts2[$i]) || $parts2[$i] !== $part) {
                break;
            }
            $common .= $part.'/';
        }

        return $common;
    }

    /**
     * Process an asset based on its type and configuration.
     *
     * @param  string  $assetPath  The path to the asset
     * @param  string  $markdownPath  The path to the markdown file
     * @param  array<string, mixed>  $attributes  Additional attributes for the asset
     * @return array<string, mixed> The processed asset data
     */
    public function processAsset(string $assetPath, string $markdownPath, array $attributes = []): array
    {
        $assetType = $this->getAssetType($assetPath);
        $url = $this->generateAssetUrl($assetPath, $markdownPath);

        $result = [
            'type' => $assetType,
            'url' => $url,
            'attributes' => $attributes,
        ];

        // Apply type-specific processing
        if ($assetType === 'image') {
            $result = $this->processImageAsset($result, $assetPath, $markdownPath);
        } elseif ($assetType === 'video') {
            $result = $this->processVideoAsset($result);
        } elseif ($assetType === 'audio') {
            $result = $this->processAudioAsset($result);
        }

        return $result;
    }

    /**
     * Process an image asset.
     *
     * @param  array<string, mixed>  $asset  The asset data
     * @param  string  $assetPath  The path to the asset
     * @param  string  $markdownPath  The path to the markdown file
     * @return array<string, mixed> The processed asset data
     */
    protected function processImageAsset(array $asset, string $assetPath, string $markdownPath): array
    {
        $config = $this->config['types']['image'] ?? [];

        // Add lazy loading if enabled
        if ($config['lazy_loading'] ?? true) {
            $asset['attributes']['loading'] = 'lazy';
        }

        // Add responsive image attributes if enabled
        if ($config['responsive'] ?? false) {
            try {
                $resolvedPath = $this->resolveAssetPath($assetPath, $markdownPath);
                if ($this->filesystem->exists($resolvedPath)) {
                    $size = getimagesize($resolvedPath);
                    if ($size) {
                        $asset['attributes']['width'] = $size[0];
                        $asset['attributes']['height'] = $size[1];
                    }
                }
            } catch (\Exception $e) {
                // Ignore errors when getting image size
            }
        }

        return $asset;
    }

    /**
     * Process a video asset.
     *
     * @param  array<string, mixed>  $asset  The asset data
     * @return array<string, mixed> The processed asset data
     */
    protected function processVideoAsset(array $asset): array
    {
        $config = $this->config['types']['video'] ?? [];

        // Add video attributes based on configuration
        if ($config['controls'] ?? true) {
            $asset['attributes']['controls'] = true;
        }

        if ($config['autoplay'] ?? false) {
            $asset['attributes']['autoplay'] = true;
        }

        if ($config['loop'] ?? false) {
            $asset['attributes']['loop'] = true;
        }

        if ($config['muted'] ?? false) {
            $asset['attributes']['muted'] = true;
        }

        return $asset;
    }

    /**
     * Process an audio asset.
     *
     * @param  array<string, mixed>  $asset  The asset data
     * @return array<string, mixed> The processed asset data
     */
    protected function processAudioAsset(array $asset): array
    {
        $config = $this->config['types']['audio'] ?? [];

        // Add audio attributes based on configuration
        if ($config['controls'] ?? true) {
            $asset['attributes']['controls'] = true;
        }

        if ($config['autoplay'] ?? false) {
            $asset['attributes']['autoplay'] = true;
        }

        if ($config['loop'] ?? false) {
            $asset['attributes']['loop'] = true;
        }

        return $asset;
    }

    /**
     * Generate HTML for an asset.
     *
     * @param  array<string, mixed>  $asset  The asset data
     * @return string The HTML representation of the asset
     */
    public function generateAssetHtml(array $asset): string
    {
        $type = $asset['type'] ?? null;
        $url = $asset['url'] ?? '';
        $attributes = $asset['attributes'] ?? [];

        // Convert attributes to HTML attribute string
        $attributesString = $this->attributesToString($attributes);

        // Generate HTML based on asset type
        if ($type === 'image') {
            return sprintf('<img src="%s" %s>', htmlspecialchars($url), $attributesString);
        } elseif ($type === 'video') {
            return sprintf('<video src="%s" %s></video>', htmlspecialchars($url), $attributesString);
        } elseif ($type === 'audio') {
            return sprintf('<audio src="%s" %s></audio>', htmlspecialchars($url), $attributesString);
        } elseif ($type === 'document') {
            return sprintf('<a href="%s" %s>%s</a>', htmlspecialchars($url), $attributesString, $attributes['title'] ?? basename($url));
        }

        // Default to a link for unknown types
        return sprintf('<a href="%s" %s>%s</a>', htmlspecialchars($url), $attributesString, $attributes['title'] ?? basename($url));
    }

    /**
     * Convert an array of attributes to an HTML attribute string.
     *
     * @param  array<string, mixed>  $attributes  The attributes
     * @return string The HTML attribute string
     */
    protected function attributesToString(array $attributes): string
    {
        $result = [];

        foreach ($attributes as $key => $value) {
            if (is_bool($value)) {
                if ($value) {
                    $result[] = htmlspecialchars($key);
                }
            } else {
                $result[] = sprintf('%s="%s"', htmlspecialchars($key), htmlspecialchars((string) $value));
            }
        }

        return implode(' ', $result);
    }
}
