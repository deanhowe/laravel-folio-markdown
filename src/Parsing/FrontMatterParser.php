<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Parsing;

use Closure;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Moof\FolioMarkdown\Security\XssProtector;
use RuntimeException;
use Spatie\YamlFrontMatter\Document;
use Spatie\YamlFrontMatter\YamlFrontMatter;
use TypeError;

/**
 * Class responsible for parsing YAML front matter from markdown files.
 */
class FrontMatterParser
{
    /**
     * The front matter validator instance.
     */
    protected ?FrontMatterValidator $validator;

    /**
     * The XSS protector instance.
     */
    protected ?XssProtector $xssProtector;

    /**
     * Create a new front matter parser instance.
     *
     * @param  FrontMatterValidator|null  $validator  The front matter validator
     * @param  XssProtector|null  $xssProtector  The XSS protector
     */
    public function __construct(
        ?FrontMatterValidator $validator = null,
        ?XssProtector $xssProtector = null
    ) {
        $this->validator = $validator;
        $this->xssProtector = $xssProtector;
    }

    /**
     * Set the front matter validator.
     *
     * @param  FrontMatterValidator  $validator  The front matter validator
     */
    public function setValidator(FrontMatterValidator $validator): self
    {
        $this->validator = $validator;

        return $this;
    }

    /**
     * Get the front matter validator.
     *
     * @return FrontMatterValidator|null The front matter validator
     */
    public function getValidator(): ?FrontMatterValidator
    {
        return $this->validator;
    }

    /**
     * Set the XSS protector.
     *
     * @param  XssProtector  $xssProtector  The XSS protector
     */
    public function setXssProtector(XssProtector $xssProtector): self
    {
        $this->xssProtector = $xssProtector;

        return $this;
    }

    /**
     * Get the XSS protector.
     *
     * @return XssProtector|null The XSS protector
     */
    public function getXssProtector(): ?XssProtector
    {
        return $this->xssProtector;
    }

    /**
     * Parse front matter from a file.
     *
     * @param  string  $path  The path to the file
     * @return Document The parsed document
     */
    public function parseFile(string $path): Document
    {
        return YamlFrontMatter::parseFile($path);
    }

    /**
     * Parse front matter from content.
     *
     * @param  string  $content  The content to parse
     * @return Document The parsed document
     */
    public function parseContent(string $content): Document
    {
        return YamlFrontMatter::parse($content);
    }

    /**
     * Process view data from parsed front matter and additional data.
     *
     * @param  array<string, mixed>  $matter  The front matter data
     * @param  array<string, mixed>  $additionalData  Additional data to merge with front matter
     * @param  string  $path  The path to the file (for error logging)
     * @return array<string, mixed> The processed view data
     */
    public function processViewData(array $matter, array $additionalData, string $path): array
    {
        // An empty front matter value (`title:`) means "not set": it falls through to the next level.
        $matter = $this->withoutNulls($matter);

        // Sanitize front matter data if XSS protector is set
        if ($this->xssProtector !== null) {
            // Check for potential XSS in front matter
            $this->checkForXssInFrontMatter($matter, $path);

            // Sanitize front matter data
            $matter = $this->sanitizeFrontMatter($matter);
        }

        // Validate front matter if a validator is set
        if ($this->validator !== null) {
            $matter = $this->validator->validate($matter, $path);
        }

        // Sanitize additional data if XSS protector is set
        if ($this->xssProtector !== null) {
            $additionalData = $this->sanitizeFrontMatter($additionalData);
        }

        // Site-wide defaults are the lowest level: page front matter, then route data, then these.
        $defaults = $this->siteDefaults($path);
        if ($this->xssProtector !== null) {
            $defaults = $this->sanitizeFrontMatter($defaults);
        }

        $viewData = $matter + $additionalData + $defaults;
        $data = collect($viewData)->mapWithKeys(function ($value, $key) {
            return [Str::replace(':', '.', $key) => $value];
        })->undot()->toArray();

        try {
            $viewData['meta'] = collect($data)->except(['view', 'slot'])->toArray();

            // Colon keys (og:title) are nested above (og.title) and also kept flat, because templates
            // commonly read $meta['og:title'].
            foreach ($viewData as $key => $value) {
                if (is_string($key) && $key !== 'meta' && str_contains($key, ':')) {
                    $viewData['meta'][$key] = $value;
                }
            }

            // Add the file path to the meta data
            $viewData['meta']['path'] = $path;
        } catch (InvalidArgumentException $e) {
            // Log specific exception for invalid arguments
            Log::error('Invalid argument when processing metadata: '.$e->getMessage(), [
                'exception' => $e,
                'path' => $path,
                'trace' => $e->getTraceAsString(),
            ]);
        } catch (TypeError $e) {
            // Log specific exception for type errors
            Log::error('Type error when processing metadata: '.$e->getMessage(), [
                'exception' => $e,
                'path' => $path,
                'trace' => $e->getTraceAsString(),
            ]);
        } catch (RuntimeException $e) {
            // Log runtime exceptions that might occur during processing
            Log::error('Runtime error when processing metadata: '.$e->getMessage(), [
                'exception' => $e,
                'path' => $path,
                'trace' => $e->getTraceAsString(),
            ]);
        } catch (LogicException $e) {
            // Log logical exceptions that might occur in the code
            Log::error('Logic error when processing metadata: '.$e->getMessage(), [
                'exception' => $e,
                'path' => $path,
                'trace' => $e->getTraceAsString(),
            ]);
        }

        return $viewData;
    }

    /**
     * Sanitize front matter data to prevent XSS attacks.
     *
     * @param  array<string, mixed>  $data  The data to sanitize
     * @return array<string, mixed> The sanitized data
     */
    protected function sanitizeFrontMatter(array $data): array
    {
        if ($this->xssProtector === null) {
            return $data;
        }

        return $this->xssProtector->sanitizeArray($data);
    }

    /**
     * Check for potential XSS attacks in front matter.
     *
     * @param  array<string, mixed>  $matter  The front matter to check
     * @param  string  $path  The path to the file (for error logging)
     */
    protected function checkForXssInFrontMatter(array $matter, string $path): void
    {
        if ($this->xssProtector === null) {
            return;
        }

        foreach ($matter as $key => $value) {
            if (is_string($value) && $this->xssProtector->containsXss($value)) {
                Log::warning('Potential XSS attack detected in front matter', [
                    'path' => $path,
                    'key' => $key,
                    'value' => substr($value, 0, 100).(strlen($value) > 100 ? '...' : ''),
                ]);
            } elseif (is_array($value)) {
                $this->checkForXssInFrontMatter($value, $path);
            }
        }
    }

    /**
     * The site-wide defaults for a page: config `folio-markdown.site_defaults`, an array or a function
     * from the page's path to an array.
     *
     * @return array<string, mixed>
     */
    protected function siteDefaults(string $path): array
    {
        $defaults = config('folio-markdown.site_defaults');

        if ($defaults instanceof Closure) {
            $defaults = $defaults($path);
        }

        return is_array($defaults) ? $this->withoutNulls($defaults) : [];
    }

    /**
     * Drop null values (an empty YAML value), keeping everything else as it is.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected function withoutNulls(array $values): array
    {
        return array_filter($values, fn ($value) => $value !== null);
    }
}
