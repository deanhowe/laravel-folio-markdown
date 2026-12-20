<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Security;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Class responsible for protecting against XSS attacks.
 */
class XssProtector
{
    /**
     * The configuration for XSS protection.
     *
     * @var array<string, mixed>
     */
    protected array $config;

    /**
     * Create a new XSS protector instance.
     */
    public function __construct()
    {
        $this->config = config('folio-markdown.security.xss', []);
    }

    /**
     * Add XSS protection headers to a response.
     *
     * @param  Response  $response  The response to add headers to
     * @return Response The response with XSS protection headers
     */
    public function addXssHeaders(Response $response): Response
    {
        // If XSS protection is disabled, return the original response
        if (! ($this->config['enabled'] ?? true)) {
            return $response;
        }

        // If adding headers is disabled, return the original response
        if (! ($this->config['add_header'] ?? true)) {
            return $response;
        }

        // Add X-XSS-Protection header
        $response->header('X-XSS-Protection', '1; mode=block');

        // Add Content-Security-Policy header
        $response->header('Content-Security-Policy', config('app.content_security_policy'));

        // Add X-Content-Type-Options header
        $response->header('X-Content-Type-Options', 'nosniff');

        // Add Referrer-Policy header
        $response->header('Referrer-Policy', 'strict-origin-when-cross-origin');

        // Add Permissions-Policy header
        $response->header('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), interest-cohort=()');

        // Log that headers were added
        Log::debug('Added XSS protection headers to response');

        return $response;
    }

    /**
     * Sanitize a string to prevent XSS attacks.
     *
     * @param  string  $input  The input to sanitize
     * @return string The sanitized input
     */
    public function sanitize(string $input): string
    {
        // If XSS protection is disabled, return the original input
        if (! ($this->config['enabled'] ?? true)) {
            return $input;
        }

        // Sanitize the input
        $sanitized = htmlspecialchars($input, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Log if the input was modified
        if ($sanitized !== $input) {
            Log::debug('Input was sanitized for XSS protection', [
                'original_length' => strlen($input),
                'sanitized_length' => strlen($sanitized),
            ]);
        }

        return $sanitized;
    }

    /**
     * Sanitize an array of strings to prevent XSS attacks.
     *
     * @param  array<string, mixed>  $input  The input array to sanitize
     * @return array<string, mixed> The sanitized input array
     */
    public function sanitizeArray(array $input): array
    {
        // If XSS protection is disabled, return the original input
        if (! ($this->config['enabled'] ?? true)) {
            return $input;
        }

        // Sanitize each value in the array
        $sanitized = [];
        foreach ($input as $key => $value) {
            if (is_array($value)) {
                $sanitized[$key] = $this->sanitizeArray($value);
            } elseif (is_string($value)) {
                $sanitized[$key] = $this->sanitize($value);
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    /**
     * Check if a string contains potential XSS attack vectors.
     *
     * @param  string  $input  The input to check
     * @return bool True if the input contains potential XSS attack vectors, false otherwise
     */
    public function containsXss(string $input): bool
    {
        // Check for common XSS attack vectors
        $patterns = [
            // Script tags
            '/<script\b[^>]*>(.*?)<\/script>/is',
            // On* attributes
            '/\bon\w+\s*=\s*["\'][^"\']*["\']/',
            // JavaScript URLs
            '/\bjavascript\s*:/i',
            // Expression and behavior properties
            '/\bexpression\s*\(/i',
            '/\bbehavior\s*:/i',
            // VBScript URLs
            '/\bvbscript\s*:/i',
            // Embedded SVG with script
            '/<svg\b[^>]*>.*?<script\b[^>]*>/is',
            // Embedded data URIs
            '/data\s*:[^,]*base64/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $input)) {
                Log::warning('Input contains potential XSS attack vectors', [
                    'input' => substr($input, 0, 100).(strlen($input) > 100 ? '...' : ''),
                    'pattern' => $pattern,
                ]);

                return true;
            }
        }

        return false;
    }
}
