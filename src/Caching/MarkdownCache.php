<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Caching;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * Class responsible for caching rendered markdown content.
 */
class MarkdownCache
{
    /**
     * The cache repository instance.
     */
    protected Cache $cache;

    /**
     * The cache key prefix.
     */
    protected string $prefix;

    /**
     * The cache TTL in seconds.
     */
    protected int $ttl;

    /**
     * Whether caching is enabled.
     */
    protected bool $enabled;

    /**
     * Whether the cache driver supports tagging.
     */
    protected bool $supportsTagging;

    /**
     * The list of cached keys with the configured prefix.
     *
     * @var array<string>
     */
    protected array $cachedKeys = [];

    /**
     * Create a new markdown cache instance.
     *
     * @param  Cache  $cache  The cache repository
     * @param  string  $prefix  The cache key prefix
     * @param  int  $ttl  The cache TTL in seconds
     * @param  bool  $enabled  Whether caching is enabled
     */
    public function __construct(Cache $cache, string $prefix = 'folio-markdown:', int $ttl = 3600, bool $enabled = true)
    {
        $this->cache = $cache;
        $this->prefix = $prefix;
        $this->ttl = $ttl;
        $this->enabled = Config::get('folio-markdown.cache.enabled', $enabled);

        // Load tracked keys from cache if available (only needed if tagging is not supported)
        $this->loadTrackedKeys();

    }

    /**
     * Load tracked keys from cache.
     */
    protected function loadTrackedKeys(): void
    {
        if ($this->enabled) {
            $trackedKeys = $this->cache->get($this->prefix.'tracked_keys', []);

            if (is_array($trackedKeys)) {
                $this->cachedKeys = $trackedKeys;
            }
        }
    }

    /**
     * Set whether caching is enabled.
     *
     * @param  bool  $enabled  Whether caching is enabled
     */
    public function setEnabled(bool $enabled): self
    {
        $this->enabled = $enabled;

        return $this;
    }

    /**
     * Check if caching is enabled.
     *
     * @return bool Whether caching is enabled
     */
    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Set the cache TTL.
     *
     * @param  int  $ttl  The cache TTL in seconds
     */
    public function setTtl(int $ttl): self
    {
        $this->ttl = $ttl;

        return $this;
    }

    /**
     * Get the cache TTL.
     *
     * @return int The cache TTL in seconds
     */
    public function getTtl(): int
    {
        return $this->ttl;
    }

    /**
     * Set the cache key prefix.
     *
     * @param  string  $prefix  The cache key prefix
     */
    public function setPrefix(string $prefix): self
    {
        $this->prefix = $prefix;

        return $this;
    }

    /**
     * Get the cache key prefix.
     *
     * @return string The cache key prefix
     */
    public function getPrefix(): string
    {
        return $this->prefix;
    }

    /**
     * Generate a cache key for the given path and content.
     *
     * @param  string  $path  The path to the file
     * @param  string|null  $content  The content to cache (used for hash generation)
     * @param  array<string, mixed>  $options  Additional options that affect rendering
     * @return string The cache key
     */
    public function generateKey(string $path, ?string $content = null, array $options = []): string
    {
        // Use the file path and modification time for the cache key
        $modTime = file_exists($path) ? filemtime($path) : 0;

        // If content is provided, include its hash in the key
        $contentHash = $content !== null ? md5($content) : '';

        // Include configuration options that affect rendering
        $configHash = $this->generateConfigHash($options);

        // Include dependencies (e.g., included files, assets)
        $dependenciesHash = $this->generateDependenciesHash($path);

        // Generate the final key
        return $this->prefix.md5($path.$modTime.$contentHash.$configHash.$dependenciesHash);
    }

    /**
     * Generate a hash of configuration options that affect rendering.
     *
     * @param  array<string, mixed>  $options  Additional options that affect rendering
     * @return string The configuration hash
     */
    protected function generateConfigHash(array $options = []): string
    {
        // Get relevant configuration options
        $config = [
            // Do not serve pages cached with highlighted snippet placeholders.
            'code_examples' => 2,

            // Theme settings
            'theme' => $options['theme'] ?? config('folio-markdown.markdown.theme', 'default'),

            // Markdown rendering options
            'highlight' => $options['highlight'] ?? config('folio-markdown.markdown.options.highlight', true),
            'anchors' => $options['anchors'] ?? config('folio-markdown.markdown.options.anchors', true),
            'github_flavored' => $options['github_flavored'] ?? config('folio-markdown.markdown.options.github_flavored', true),
            'max_nesting_level' => $options['max_nesting_level'] ?? config('folio-markdown.markdown.options.max_nesting_level', 100),

            // Extensions
            'extensions' => $options['extensions'] ?? config('folio-markdown.markdown.extensions', []),

            // View settings
            'default_view' => $options['default_view'] ?? config('folio-markdown.default_view', 'page'),

            // Security settings
            'html_purifier_enabled' => $options['html_purifier_enabled'] ?? config('folio-markdown.security.html_purifier.enabled', true),
            'xss_protection_enabled' => $options['xss_protection_enabled'] ?? config('folio-markdown.security.xss.enabled', true),
        ];

        return md5(serialize($config));
    }

    /**
     * Generate a hash of dependencies for the given path.
     *
     * @param  string  $path  The path to the file
     * @return string The dependencies hash
     */
    protected function generateDependenciesHash(string $path): string
    {
        $dependencies = [];

        // If the file exists, check for dependencies
        if (file_exists($path)) {
            // Get the directory containing the file
            $directory = dirname($path);

            // Check for asset directory
            $assetDir = $directory.'/assets';
            if (is_dir($assetDir)) {
                $dependencies['assets_mod_time'] = $this->getDirectoryModTime($assetDir);
            }

            // Check for includes directory
            $includesDir = $directory.'/includes';
            if (is_dir($includesDir)) {
                $dependencies['includes_mod_time'] = $this->getDirectoryModTime($includesDir);
            }

            // Check for components directory
            $componentsDir = $directory.'/components';
            if (is_dir($componentsDir)) {
                $dependencies['components_mod_time'] = $this->getDirectoryModTime($componentsDir);
            }

            // Add any other dependencies here
        }

        return md5(serialize($dependencies));
    }

    /**
     * Get the latest modification time for files in a directory.
     *
     * @param  string  $directory  The directory to check
     * @return int The latest modification time
     */
    protected function getDirectoryModTime(string $directory): int
    {
        $latestModTime = 0;

        if (! is_dir($directory)) {
            return $latestModTime;
        }

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($files as $file) {
            if ($file->isFile()) {
                $modTime = $file->getMTime();
                if ($modTime > $latestModTime) {
                    $latestModTime = $modTime;
                }
            }
        }

        return $latestModTime;
    }

    /**
     * Get an item from the cache.
     *
     * @param  string  $key  The cache key
     * @param  mixed  $default  The default value to return if the key doesn't exist
     * @return mixed The cached value or default
     */
    public function get(string $key, mixed $default = null): mixed
    {
        if (! $this->enabled) {
            return $default;
        }

        return $this->cache->get($key, $default);

    }

    /**
     * Store an item in the cache.
     *
     * @param  string  $key  The cache key
     * @param  mixed  $value  The value to cache
     * @param  int|null  $ttl  The TTL in seconds, or null to use the default
     * @return bool True if the item was stored, false otherwise
     */
    public function put(string $key, mixed $value, ?int $ttl = null): bool
    {
        if (! $this->enabled) {
            return false;
        }

        // Track this key for later flushing if tagging is not supported
        $this->trackKey($key);

        return $this->cache->put($key, $value, $ttl ?? $this->ttl);

    }

    /**
     * Track a cache key for later flushing.
     *
     * @param  string  $key  The cache key to track
     */
    protected function trackKey(string $key): void
    {
        if (! in_array($key, $this->cachedKeys)) {
            $this->cachedKeys[] = $key;

            // Store the list of keys in the cache as well
            // This ensures the list persists across requests
            $this->cache->put($this->prefix.'tracked_keys', $this->cachedKeys, $this->ttl * 2);
        }
    }

    /**
     * Remove an item from the cache.
     *
     * @param  string  $key  The cache key
     * @return bool True if the item was removed, false otherwise
     */
    public function forget(string $key): bool
    {
        // Remove the key from our tracked keys
        $this->cachedKeys = array_filter($this->cachedKeys, function ($cachedKey) use ($key) {
            return $cachedKey !== $key;
        });

        // Update the tracked keys in the cache
        $this->cache->put($this->prefix.'tracked_keys', $this->cachedKeys, $this->ttl * 2);

        return $this->cache->forget($key);
    }

    /**
     * Invalidate cache for a specific file.
     *
     * @param  string  $path  The path to the file
     * @return bool True if the cache was invalidated, false otherwise
     */
    public function invalidateFile(string $path): bool
    {
        if (! $this->enabled) {
            return false;
        }

        try {
            // Find all keys that match this path
            $keysToInvalidate = [];

            foreach ($this->cachedKeys as $key) {
                // Check if this key is for the specified path
                // This is a simplistic approach and may not catch all keys for the path
                if (strpos($key, md5($path)) !== false) {
                    $keysToInvalidate[] = $key;
                }
            }

            // Invalidate all matching keys
            $success = true;
            foreach ($keysToInvalidate as $key) {
                $success = $this->forget($key) && $success;
            }

            return $success;
        } catch (\Exception $e) {
            Log::error('Error invalidating cache for file: '.$e->getMessage(), [
                'exception' => $e,
                'path' => $path,
                'trace' => $e->getTraceAsString(),
            ]);

            return false;
        }
    }

    /**
     * Invalidate cache for a directory and its contents.
     *
     * @param  string  $directory  The directory path
     * @param  bool  $recursive  Whether to invalidate subdirectories recursively
     * @return bool True if the cache was invalidated, false otherwise
     */
    public function invalidateDirectory(string $directory, bool $recursive = true): bool
    {
        if (! $this->enabled || ! is_dir($directory)) {
            return false;
        }

        try {
            $success = true;

            // Get all files in the directory
            $files = new \DirectoryIterator($directory);

            foreach ($files as $file) {
                if ($file->isDot()) {
                    continue;
                }

                $path = $file->getPathname();

                if ($file->isFile()) {
                    // Invalidate cache for this file
                    $success = $this->invalidateFile($path) && $success;
                } elseif ($recursive && $file->isDir()) {
                    // Recursively invalidate cache for subdirectory
                    $success = $this->invalidateDirectory($path, true) && $success;
                }
            }

            return $success;
        } catch (\Exception $e) {
            Log::error('Error invalidating cache for directory: '.$e->getMessage(), [
                'exception' => $e,
                'directory' => $directory,
                'trace' => $e->getTraceAsString(),
            ]);

            return false;
        }
    }

    /**
     * Remove all items with the configured prefix from the cache.
     *
     * @return bool True if the items were removed, false otherwise
     */
    public function flush(): bool
    {
        try {
            $success = true;

            // If we have tracked keys, use them for precise flushing
            if (! empty($this->cachedKeys)) {
                foreach ($this->cachedKeys as $key) {
                    $success = $this->cache->forget($key) && $success;
                }

                // Reset the tracked keys
                $this->cachedKeys = [];

                // Also forget the tracked keys list itself
                $this->cache->forget($this->prefix.'tracked_keys');

                return $success;
            }

            // Fallback to flushing the entire cache with a warning
            Log::warning('Flushing entire cache because no tracked keys were found', [
                'prefix' => $this->prefix,
            ]);

            return $this->cache->flush();
        } catch (\Exception $e) {
            Log::error('Error flushing markdown cache: '.$e->getMessage(), [
                'exception' => $e,
                'trace' => $e->getTraceAsString(),
                'prefix' => $this->prefix,
            ]);

            return false;
        }
    }

    /**
     * Remember an item in the cache.
     *
     * @param  string  $key  The cache key
     * @param  int|null  $ttl  The TTL in seconds, or null to use the default
     * @param  \Closure  $callback  The callback to generate the value
     * @return mixed The cached value
     */
    public function remember(string $key, ?int $ttl, \Closure $callback): mixed
    {
        if (! $this->enabled) {
            return $callback();
        }

        // Track this key for later flushing
        $this->trackKey($key);

        return $this->cache->remember($key, $ttl ?? $this->ttl, $callback);
    }

    /**
     * Check if an item exists in the cache.
     *
     * @param  string  $key  The cache key
     * @return bool True if the item exists, false otherwise
     */
    public function has(string $key): bool
    {
        if (! $this->enabled) {
            return false;
        }

        return $this->cache->has($key);
    }
}
