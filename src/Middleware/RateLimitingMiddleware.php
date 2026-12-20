<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Middleware;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware to implement rate limiting for markdown routes.
 */
class RateLimitingMiddleware
{
    /**
     * The rate limiter instance.
     */
    protected RateLimiter $limiter;

    /**
     * Create a new rate limiting middleware instance.
     *
     * @param  RateLimiter  $limiter  The rate limiter
     */
    public function __construct(RateLimiter $limiter)
    {
        $this->limiter = $limiter;
    }

    /**
     * Handle an incoming request.
     *
     * @param  Request  $request  The incoming request
     * @param  Closure  $next  The next middleware
     * @param  int  $maxAttempts  The maximum number of attempts
     * @param  int  $decayMinutes  The number of minutes until the rate limit decays
     * @return mixed The response
     */
    public function handle(Request $request, Closure $next, int $maxAttempts = 60, int $decayMinutes = 1): mixed
    {
        // Get the rate limit key based on the request
        $key = $this->resolveRequestSignature($request);

        // Check if the request exceeds the rate limit
        if ($this->limiter->tooManyAttempts($key, $maxAttempts)) {
            Log::warning('Rate limit exceeded', [
                'ip' => $request->ip(),
                'path' => $request->path(),
                'key' => $key,
                'max_attempts' => $maxAttempts,
            ]);

            return $this->buildTooManyAttemptsResponse($key, $maxAttempts);
        }

        // Increment the rate limit counter
        $this->limiter->hit($key, $decayMinutes * 60);

        // Get the response
        $response = $next($request);

        // Add rate limit headers to the response
        return $this->addHeaders(
            $response,
            $maxAttempts,
            $this->calculateRemainingAttempts($key, $maxAttempts)
        );
    }

    /**
     * Resolve the request signature for rate limiting.
     *
     * @param  Request  $request  The request
     * @return string The request signature
     */
    protected function resolveRequestSignature(Request $request): string
    {
        // Use IP address and path as the signature
        return sha1($request->ip().'|'.$request->path());
    }

    /**
     * Calculate the number of remaining attempts.
     *
     * @param  string  $key  The rate limit key
     * @param  int  $maxAttempts  The maximum number of attempts
     * @return int The number of remaining attempts
     */
    protected function calculateRemainingAttempts(string $key, int $maxAttempts): int
    {
        return $maxAttempts - $this->limiter->attempts($key) + 1;
    }

    /**
     * Build the response for when too many attempts have been made.
     *
     * @param  string  $key  The rate limit key
     * @param  int  $maxAttempts  The maximum number of attempts
     * @return Response The too many attempts response
     */
    protected function buildTooManyAttemptsResponse(string $key, int $maxAttempts): Response
    {
        $retryAfter = $this->limiter->availableIn($key);

        $headers = [
            'Retry-After' => $retryAfter,
            'X-RateLimit-Limit' => $maxAttempts,
            'X-RateLimit-Remaining' => 0,
            'X-RateLimit-Reset' => time() + $retryAfter,
        ];

        return new Response('Too Many Attempts.', 429, $headers);
    }

    /**
     * Add the rate limit headers to the response.
     *
     * @param  mixed  $response  The response
     * @param  int  $maxAttempts  The maximum number of attempts
     * @param  int  $remainingAttempts  The number of remaining attempts
     * @return mixed The response with headers
     */
    protected function addHeaders(mixed $response, int $maxAttempts, int $remainingAttempts): mixed
    {
        if (! method_exists($response, 'header')) {
            return $response;
        }

        $response->header('X-RateLimit-Limit', $maxAttempts);
        $response->header('X-RateLimit-Remaining', $remainingAttempts);

        return $response;
    }
}
