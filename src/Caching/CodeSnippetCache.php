<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Caching;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;

/**
 * Class responsible for caching and processing code snippets in markdown content.
 * This class specifically handles PHP tags in code snippets to prevent them from being evaluated.
 */
class CodeSnippetCache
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
     * The list of cached snippet keys with the configured prefix.
     *
     * @var array<string>
     */
    protected array $cachedSnippetKeys = [];

    /**
     * Create a new code snippet cache instance.
     *
     * @param  Cache  $cache  The cache repository
     * @param  string  $prefix  The cache key prefix
     * @param  int  $ttl  The cache TTL in seconds
     * @param  bool  $enabled  Whether caching is enabled
     */
    public function __construct(Cache $cache, string $prefix = 'folio-markdown-snippet:', int $ttl = 3600, bool $enabled = true)
    {
        $this->cache = $cache;
        $this->prefix = $prefix;
        $this->ttl = $ttl;
        $this->enabled = Config::get('folio-markdown.cache.enabled', $enabled);

        // Load tracked keys from cache if available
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
                $this->cachedSnippetKeys = $trackedKeys;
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
     * Process code snippets in the given content.
     * This method identifies code blocks, converts PHP tags to HTML entities,
     * caches the processed snippets, and replaces them with placeholders.
     *
     * @param  string  $content  The markdown content to process
     * @param  string|null  $path  The path to the file (for cache key generation)
     * @return string The content with code snippets replaced by placeholders
     */
    public function processSnippets(string $content, ?string $path = null): string
    {
        if (! $this->enabled || empty($content)) {
            Log::debug('CodeSnippetCache: Skipping processing (disabled or empty content)');

            return $content;
        }

        // First, escape any PHP tags outside of code blocks
        $content = $this->escapePhpTagsOutsideCodeBlocks($content);

        // Regular expressions for different types of code blocks
        $patterns = [
            // Fenced code blocks with language specification
            '/```([a-zA-Z0-9_\-+]+)?\s*\n([\s\S]*?)\n```/m',

            // Inline code blocks
            '/`([^`]+)`/m',
        ];

        $processedContent = $content;
        $snippets = [];

        foreach ($patterns as $pattern) {
            $processedContent = preg_replace_callback($pattern, function ($matches) use (&$snippets, $path) {
                // For fenced code blocks
                if (count($matches) === 3) {
                    $language = $matches[1] ?? '';
                    $codeContent = $matches[2];

                    // Check if this is a PHP code block or contains PHP tags
                    $containsPhpTags = preg_match('/<\?(?:php|=|\s)/', $codeContent) === 1 || preg_match('/\?>/', $codeContent) === 1;

                    if ($containsPhpTags || strtolower($language) === 'php') {
                        // Generate a unique ID for this snippet
                        $snippetId = md5($codeContent);

                        // Process the code content to escape PHP tags
                        $processedCode = $this->escapePhpTags($codeContent);

                        Log::debug('CodeSnippetCache: Processing PHP code block', [
                            'original' => substr($codeContent, 0, 100),
                            'processed' => substr($processedCode, 0, 100),
                            'language' => $language,
                            'snippet_id' => $snippetId,
                        ]);

                        // Cache the processed code
                        $this->cacheSnippet($snippetId, $processedCode, $path);

                        // Return a placeholder that will be replaced later
                        return "```{$language}\n[[snippet:{$snippetId}]]\n```";
                    }
                }
                // For inline code blocks
                elseif (count($matches) === 2) {
                    $codeContent = $matches[1];

                    // Check if contains PHP tags
                    if (preg_match('/<\?(?:php|=|\s)/', $codeContent) === 1 || preg_match('/\?>/', $codeContent) === 1) {
                        // Generate a unique ID for this snippet
                        $snippetId = md5($codeContent);

                        // Process the code content to escape PHP tags
                        $processedCode = $this->escapePhpTags($codeContent);

                        Log::debug('CodeSnippetCache: Processing inline PHP code', [
                            'original' => $codeContent,
                            'processed' => $processedCode,
                            'snippet_id' => $snippetId,
                        ]);

                        // Cache the processed code
                        $this->cacheSnippet($snippetId, $processedCode, $path);

                        // Return a placeholder that will be replaced later
                        return "`[[snippet:{$snippetId}]]`";
                    }
                }

                // Return the original match if no processing was needed
                return $matches[0];
            }, $processedContent);
        }

        return $processedContent;
    }

    /**
     * Restore code snippets in the given content.
     * This method replaces placeholders with the cached, processed code snippets.
     *
     * @param  string  $content  The content with placeholders
     * @param  bool  $preservePlaceholders  Whether to preserve the placeholders (for testing)
     * @return string The content with placeholders replaced by processed code snippets
     */
    public function restoreSnippets(string $content, bool $preservePlaceholders = false): string
    {
        if (! $this->enabled || empty($content)) {
            return $content;
        }

        // Log the content before restoration
        Log::debug('CodeSnippetCache: Content before restoration', [
            'content_preview' => substr($content, 0, 200),
            'php_tags_count' => count($this->phpTags),
            'php_tags_keys' => array_keys($this->phpTags),
            'content_contains_placeholders' => str_contains($content, 'PHP_TAG_PLACEHOLDER_'),
            'preserve_placeholders' => $preservePlaceholders,
        ]);

        // First restore code snippets
        $content = preg_replace_callback('/\[\[snippet:([a-f0-9]{32})\]\]/', function ($matches) use ($preservePlaceholders) {
            $snippetId = $matches[1];

            // If we're preserving placeholders, return the original placeholder
            if ($preservePlaceholders) {
                return $matches[0];
            }

            $snippet = $this->getSnippet($snippetId);

            return $snippet ?? $matches[0];
        }, $content);

        // Then restore PHP tags outside code blocks
        if (! empty($this->phpTags)) {
            foreach ($this->phpTags as $placeholder => $escapedTag) {
                $contentBefore = $content;
                $content = str_replace($placeholder, $escapedTag, $content);

                // Log if the replacement was made
                if ($contentBefore !== $content) {
                    Log::debug('CodeSnippetCache: Replaced placeholder', [
                        'placeholder' => $placeholder,
                        'escaped_tag' => $escapedTag,
                    ]);
                } else {
                    Log::debug('CodeSnippetCache: Placeholder not found', [
                        'placeholder' => $placeholder,
                    ]);
                }
            }

            // Log the restoration
            Log::debug('CodeSnippetCache: Restored PHP tags', [
                'count' => count($this->phpTags),
                'content_after' => substr($content, 0, 200),
            ]);
        } else {
            Log::debug('CodeSnippetCache: No PHP tags to restore');
        }

        return $content;
    }

    /**
     * Escape PHP tags in the given code content.
     *
     * @param  string  $code  The code content to process
     * @return string The processed code content with PHP tags escaped
     */
    protected function escapePhpTags(string $code): string
    {
        // Convert PHP tags to HTML entities
        $code = str_replace(
            ['<?php', '<?=', '<?'],
            ['&lt;?php', '&lt;?=', '&lt;?'],
            $code
        );

        // Also escape closing PHP tags
        $code = str_replace('?>', '?&gt;', $code);

        return $code;
    }

    /**
     * Cache a code snippet.
     *
     * @param  string  $snippetId  The snippet ID (MD5 hash)
     * @param  string  $processedCode  The processed code content
     * @param  string|null  $path  The path to the file (for cache key generation)
     * @return bool True if the snippet was cached, false otherwise
     */
    protected function cacheSnippet(string $snippetId, string $processedCode, ?string $path = null): bool
    {
        if (! $this->enabled) {
            return false;
        }

        $cacheKey = $this->generateSnippetKey($snippetId, $path);

        // Track this key for later flushing
        $this->trackKey($cacheKey);

        return $this->cache->put($cacheKey, $processedCode, $this->ttl);
    }

    /**
     * Get a cached code snippet.
     *
     * @param  string  $snippetId  The snippet ID (MD5 hash)
     * @param  string|null  $path  The path to the file (for cache key generation)
     * @return string|null The cached snippet or null if not found
     */
    public function getSnippet(string $snippetId, ?string $path = null): ?string
    {
        if (! $this->enabled) {
            return null;
        }

        $cacheKey = $this->generateSnippetKey($snippetId, $path);

        return $this->cache->get($cacheKey);
    }

    /**
     * Generate a cache key for a code snippet.
     *
     * @param  string  $snippetId  The snippet ID (MD5 hash)
     * @param  string|null  $path  The path to the file
     * @return string The cache key
     */
    protected function generateSnippetKey(string $snippetId, ?string $path = null): string
    {
        $pathHash = $path !== null ? md5($path) : '';

        return $this->prefix.$snippetId.$pathHash;
    }

    /**
     * Track a cache key for later flushing.
     *
     * @param  string  $key  The cache key to track
     */
    protected function trackKey(string $key): void
    {
        if (! in_array($key, $this->cachedSnippetKeys)) {
            $this->cachedSnippetKeys[] = $key;

            // Store the list of keys in the cache as well
            $this->cache->put($this->prefix.'tracked_keys', $this->cachedSnippetKeys, $this->ttl * 2);
        }
    }

    /**
     * Flush all cached snippets.
     *
     * @return bool True if the snippets were flushed, false otherwise
     */
    public function flush(): bool
    {
        if (! $this->enabled || empty($this->cachedSnippetKeys)) {
            return false;
        }

        try {
            $success = true;

            foreach ($this->cachedSnippetKeys as $key) {
                $success = $this->cache->forget($key) && $success;
            }

            // Reset the tracked keys
            $this->cachedSnippetKeys = [];

            // Also forget the tracked keys list itself
            $this->cache->forget($this->prefix.'tracked_keys');

            return $success;
        } catch (\Exception $e) {
            Log::error('Error flushing code snippet cache: '.$e->getMessage(), [
                'exception' => $e,
                'trace' => $e->getTraceAsString(),
                'prefix' => $this->prefix,
            ]);

            return false;
        }
    }

    /**
     * Escape PHP tags outside of code blocks.
     *
     * @param  string  $content  The content to process
     * @return string The processed content with PHP tags escaped outside of code blocks
     */
    /**
     * @var array<string, string> Storage for PHP tags during processing
     */
    protected array $phpTags = [];

    /**
     * Escape PHP tags outside of code blocks.
     *
     * @param  string  $content  The content to process
     * @return string The processed content with PHP tags escaped outside of code blocks
     */
    protected function escapePhpTagsOutsideCodeBlocks(string $content): string
    {
        // Reset the PHP tags storage
        $this->phpTags = [];

        // First, temporarily replace code blocks with placeholders
        $codeBlocks = [];
        $counter = 0;

        // Replace fenced code blocks
        $content = preg_replace_callback('/```([a-zA-Z0-9_\-+]+)?\s*\n([\s\S]*?)\n```/m', function ($matches) use (&$codeBlocks, &$counter) {
            $placeholder = "CODE_BLOCK_PLACEHOLDER_{$counter}_";
            $codeBlocks[$placeholder] = $matches[0];
            $counter++;

            return $placeholder;
        }, $content);

        // Replace inline code blocks
        $content = preg_replace_callback('/`([^`]+)`/m', function ($matches) use (&$codeBlocks, &$counter) {
            $placeholder = "CODE_BLOCK_PLACEHOLDER_{$counter}_";
            $codeBlocks[$placeholder] = $matches[0];
            $counter++;

            return $placeholder;
        }, $content);

        // Now escape PHP tags in the remaining content
        $content = preg_replace_callback('/<\?(php|=|\s)(.*?)(\?>)/is', function ($matches) {
            $type = $matches[1];
            $code = $matches[2];
            $key = md5($type.$code);
            $placeholder = "PHP_TAG_PLACEHOLDER_{$key}_";

            // Store the escaped version for later restoration
            $this->phpTags[$placeholder] = "&lt;?{$type}{$code}?&gt;";

            return $placeholder;
        }, $content);

        // Restore code blocks
        foreach ($codeBlocks as $placeholder => $codeBlock) {
            $content = str_replace($placeholder, $codeBlock, $content);
        }

        return $content;
    }
}
