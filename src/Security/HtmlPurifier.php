<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Security;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Stevebauman\Purify\Facades\Purify;

/**
 * Class responsible for purifying HTML content.
 *
 * Note: This class uses the "stevebauman/purify" package for HTML purification.
 */
class HtmlPurifier
{
    /**
     * The configuration for HTML purification.
     *
     * @var array<string, mixed>
     */
    protected array $config;

    /**
     * Create a new HTML purifier instance.
     */
    public function __construct()
    {
        $this->config = config('folio-markdown.security.html_purifier', []);
    }

    /**
     * Purify HTML content.
     *
     * @param  string  $html  The HTML content to purify
     * @return string The purified HTML content
     */
    public function purify(string $html): string
    {
        // If purification is disabled, return the original HTML
        if (! ($this->config['enabled'] ?? true)) {
            return $html;
        }

        try {
            // Create a custom configuration for Purify
            $purifyConfig = [
                // Ensure PHP code is properly handled
                'HTML.Allowed' => config('purify.settings.HTML.Allowed', 'h1[id],h2[id],h3[id],h4[id],h5[id],h6[id],b,strong,i,em,a[href|title],ul,ol,li,p[style],br,span[style],img[width|height|alt|src],code,pre,table[border|cellpadding|cellspacing],tr,td,th,tbody,thead,tfoot'),
                'HTML.ForbiddenElements' => config('purify.settings.HTML.ForbiddenElements', ['script', 'style', 'iframe', 'applet', 'object', 'embed', 'form', 'input', 'textarea', 'button', 'select', 'option', 'optgroup', 'fieldset', 'legend', 'php']),
                'HTML.ForbiddenAttributes' => config('purify.settings.HTML.ForbiddenAttributes', ['on*', 'style']),
                // Ids are allowed only where HTML.Allowed lists them (heading anchors). Every kept id gets
                // the fixed prefix, so a user-supplied id can never shadow a page global (DOM clobbering).
                'Attr.EnableID' => config('purify.settings.Attr.EnableID', true),
                'Attr.IDPrefix' => config('purify.settings.Attr.IDPrefix', 'user-content-'),
                'Attr.AllowedFrameTargets' => config('purify.settings.Attr.AllowedFrameTargets', ['_blank', '_self', '_parent', '_top']),
                'URI.DisableExternalResources' => config('purify.settings.URI.DisableExternalResources', false),
                'URI.DisableResources' => config('purify.settings.URI.DisableResources', false),
                'CSS.AllowedProperties' => config('purify.settings.CSS.AllowedProperties', 'font,font-size,font-weight,font-style,font-family,text-decoration,color,background-color,text-align'),
                'AutoFormat.RemoveEmpty' => config('purify.settings.AutoFormat.RemoveEmpty', true),
            ];

            // Apply additional configuration from config file
            foreach ($this->config['config'] ?? [] as $key => $value) {
                $purifyConfig[$key] = $value;
            }

            // Key the cached HTML definition on the effective config and the definition version, so a
            // change takes effect without `cache:clear`.
            $this->useSaltedDefinitionCache(
                self::definitionCacheSalt($purifyConfig, (string) config('purify.definitions'))
            );

            // First, escape any PHP tags that might be in the HTML
            $html = str_replace(
                ['<?php', '<?=', '<?', '?>'],
                ['&lt;?php', '&lt;?=', '&lt;?', '?&gt;'],
                $html
            );

            // Preserve snippet placeholders before purification
            $html = $this->preserveSnippetPlaceholders($html);

            // Purify the HTML with the custom configuration
            $purify = Purify::config($purifyConfig);
            $this->registerUriFilters($purify->getPurifier());
            $purified = $purify->clean($html);

            // Restore snippet placeholders
            $purified = $this->restoreSnippetPlaceholders($purified);

            // Log if the HTML was modified
            if ($purified !== $html) {
                Log::debug('HTML content was purified', [
                    'original_length' => strlen($html),
                    'purified_length' => strlen($purified),
                ]);
            }

            return $purified;
        } catch (\Throwable $e) {
            // Log the error
            Log::error('Error purifying HTML content', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Fail closed. Returning the HTML unchanged would serve script tags and event
            // handlers whenever the purifier is misconfigured (deanhowe/moof#182). Escape
            // it instead: the page shows the source as text, which is visible and safe.
            // Snippet placeholders contain no special characters, so restore them after escaping.
            return $this->restoreSnippetPlaceholders(
                htmlspecialchars($html, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false)
            );
        }
    }

    /**
     * Purify HTML content with caching.
     *
     * @param  string  $html  The HTML content to purify
     * @param  string|null  $cacheKey  The cache key to use, or null to generate one
     * @param  int|null  $ttl  The cache TTL in seconds, or null to use the default
     * @return string The purified HTML content
     */
    public function purifyWithCache(string $html, ?string $cacheKey = null, ?int $ttl = null): string
    {
        // If purification is disabled, return the original HTML
        if (! ($this->config['enabled'] ?? true)) {
            return $html;
        }

        // Generate a cache key if none is provided
        $key = $cacheKey ?? 'html-purifier:'.md5($html);

        // Get the cache TTL
        $cacheTtl = $ttl ?? config('folio-markdown.cache.ttl', 3600);

        // Return the cached purified HTML if it exists
        return Cache::remember($key, $cacheTtl, function () use ($html) {
            return $this->purify($html);
        });
    }

    /**
     * The salt appended to every Purify definition cache key: a hash of the effective purifier
     * config, the definitions class in use, and this package's definition version.
     *
     * @param  array<string, mixed>  $purifyConfig
     */
    public static function definitionCacheSalt(array $purifyConfig, string $definitionsClass): string
    {
        $file = class_exists($definitionsClass) ? (new \ReflectionClass($definitionsClass))->getFileName() : false;
        $content = $file !== false && is_file($file) ? (string) md5_file($file) : '';

        return md5(serialize($purifyConfig).'|'.$definitionsClass.'|'.$content).'-v'.FolioHtml5Definition::VERSION;
    }

    /**
     * Swap Purify's Laravel-cache definition cache for one whose key carries the salt.
     * A site that chose another definition cache (or none) is left alone.
     */
    protected function useSaltedDefinitionCache(string $salt): void
    {
        $cache = config('purify.serializer.cache');

        if ($cache === \Stevebauman\Purify\Cache\CacheDefinitionCache::class || $cache === SaltedDefinitionCache::class) {
            \HTMLPurifier_DefinitionCacheFactory::instance()->register(SaltedDefinitionCache::class, SaltedDefinitionCache::class);
            config(['purify.serializer.cache' => SaltedDefinitionCache::class]);
            SaltedDefinitionCache::$salt = $salt;
        }
    }

    /**
     * Attach the URI filters this package needs to the purifier's URI definition.
     *
     * Purify's `definitions` hook only receives the HTML definition, so URI filters are added
     * here, to the instance Purify built. addFilter() is keyed by filter name, so calling this
     * again on the same (cached) Purify instance does not stack filters.
     */
    protected function registerUriFilters(\HTMLPurifier $purifier): void
    {
        $purifier->config->getDefinition('URI')->addFilter(new HeadingAnchorUriFilter, $purifier->config);
    }

    /**
     * Preserve snippet placeholders before purification.
     *
     * @param  string  $html  The HTML content with snippet placeholders
     * @return string The HTML content with preserved snippet placeholders
     */
    protected function preserveSnippetPlaceholders(string $html): string
    {
        // Initialize the array
        $this->snippetPlaceholders = [];

        // Preserve snippet placeholders
        $html = preg_replace_callback(
            '/\[\[snippet:([a-f0-9]{32})\]\]/',
            function ($matches) {
                $snippetId = $matches[1];
                $key = md5('snippet'.$snippetId);

                // Store the original snippet placeholder for later restoration
                $this->snippetPlaceholders[$key] = "[[snippet:{$snippetId}]]";

                return "SNIPPET_PLACEHOLDER_{$key}_";
            },
            $html
        );

        return $html;
    }

    /**
     * Restore preserved snippet placeholders after purification.
     *
     * @param  string  $html  The purified HTML content with placeholders
     * @return string The purified HTML content with restored snippet placeholders
     */
    protected function restoreSnippetPlaceholders(string $html): string
    {
        // Replace placeholders with original snippet placeholders
        if (! empty($this->snippetPlaceholders)) {
            foreach ($this->snippetPlaceholders as $key => $placeholder) {
                $html = str_replace("SNIPPET_PLACEHOLDER_{$key}_", $placeholder, $html);
            }
        }

        return $html;
    }

    /**
     * Storage for snippet placeholders during purification.
     *
     * @var array<string, string>
     */
    protected array $snippetPlaceholders = [];
}
