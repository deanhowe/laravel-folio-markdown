<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Middleware to add CSRF protection to forms in markdown content.
 */
class CsrfProtectionMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Request  $request  The incoming request
     * @param  Closure  $next  The next middleware
     * @return mixed The response
     */
    public function handle(Request $request, Closure $next): mixed
    {
        // Process the request and get the response
        $response = $next($request);

        // Only process HTML responses
        if (! $this->isHtmlResponse($response)) {
            return $response;
        }

        // Get the response content
        $content = $response->getContent();

        if (! is_string($content)) {
            return $response;
        }

        // Add CSRF token to forms
        $content = $this->addCsrfTokenToForms($content);

        // Set the modified content
        $response->setContent($content);

        return $response;
    }

    /**
     * Check if the response is an HTML response.
     *
     * @param  mixed  $response  The response to check
     * @return bool True if the response is an HTML response, false otherwise
     */
    protected function isHtmlResponse(mixed $response): bool
    {
        if (! method_exists($response, 'getContent') || ! property_exists($response, 'headers') || ! is_object($response->headers)) {
            return false;
        }

        $contentType = $response->headers->get('Content-Type');

        return $contentType && Str::contains($contentType, 'text/html');
    }

    /**
     * Add CSRF token to forms in the content.
     *
     * @param  string  $content  The content to modify
     * @return string The modified content
     */
    protected function addCsrfTokenToForms(string $content): string
    {
        // Don't process empty content
        if (empty($content)) {
            return $content;
        }

        try {
            // Find all forms with POST method
            $pattern = '/<form\b[^>]*method\s*=\s*["\']?POST["\']?[^>]*>.*?<\/form>/is';

            // Replace forms with forms that include CSRF token
            $content = preg_replace_callback($pattern, function ($matches) {
                $form = $matches[0];

                // Check if form already has CSRF token
                if (Str::contains(strtolower($form), '@csrf') ||
                    Str::contains(strtolower($form), '_token') ||
                    Str::contains(strtolower($form), 'csrf') ||
                    Str::contains(strtolower($form), 'method="get"') ||
                    Str::contains(strtolower($form), 'method=\'get\'')) {
                    return $form;
                }

                // Add CSRF token field after form opening tag
                $formOpeningTag = substr($form, 0, strpos($form, '>') + 1);
                $formRest = substr($form, strpos($form, '>') + 1);

                return $formOpeningTag."\n".'@csrf'."\n".$formRest;
            }, $content);

            return $content;
        } catch (\Throwable $e) {
            // Log the error but don't break the response
            Log::error('Error adding CSRF token to forms: '.$e->getMessage(), [
                'exception' => $e,
                'trace' => $e->getTraceAsString(),
            ]);

            return $content;
        }
    }
}
