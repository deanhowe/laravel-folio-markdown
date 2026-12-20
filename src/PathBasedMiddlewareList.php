<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown;

use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Moof\FolioMarkdown\Middleware\MiddlewareManager;
use Moof\FolioMarkdown\Pipeline\MatchedView;

class PathBasedMiddlewareList
{
    /**
     * The middleware manager instance.
     */
    protected ?MiddlewareManager $middlewareManager = null;

    /**
     * Create a new path based middleware list instance.
     *
     * @param  array<string, array<int, string>|string>  $middleware  The middleware to register
     */
    public function __construct(public array $middleware) {}

    /**
     * Find the middleware that match the given matched view's path.
     *
     * @param  MatchedView  $view  The matched view to find middleware for
     * @return Collection<int, string> The matched middleware
     */
    public function match(MatchedView $view): Collection
    {
        $matched = [];

        $relativePath = trim($view->relativePath(), '/');

        foreach ($this->middleware as $pattern => $middleware) {
            if (Str::is(trim($pattern, '/'), $relativePath)) {
                $matched = array_merge($matched, Arr::wrap($middleware));
            }
        }

        // Resolve middleware groups and parameters
        return $this->resolveMiddleware(collect($matched));
    }

    /**
     * Resolve middleware groups and parameters.
     *
     * @param  Collection<int, string>  $middleware  The middleware to resolve
     * @return Collection<int, string> The resolved middleware
     */
    protected function resolveMiddleware(Collection $middleware): Collection
    {
        $resolved = collect();

        foreach ($middleware as $item) {
            // Skip non-string middleware items (like closures)
            if (! is_string($item)) {
                $resolved->push($item);

                continue;
            }

            // If this is a middleware group, resolve it
            if ($this->getMiddlewareManager()->hasGroup($item)) {
                $resolved = $resolved->merge(
                    $this->getMiddlewareManager()->getGroup($item)->middleware()
                );
            } else {
                // Parse middleware with parameters
                [$name, $parameters] = $this->getMiddlewareManager()->parseMiddlewareWithParameters($item);

                // If there are parameters, add them to the middleware
                if (! empty($parameters)) {
                    $resolved->push($name.':'.implode(',', $parameters));
                } else {
                    $resolved->push($name);
                }
            }
        }

        return $resolved->unique();
    }

    /**
     * Get the middleware manager instance.
     *
     * @return MiddlewareManager The middleware manager instance
     */
    protected function getMiddlewareManager(): MiddlewareManager
    {
        if ($this->middlewareManager === null) {
            $this->middlewareManager = app(MiddlewareManager::class);
        }

        return $this->middlewareManager;
    }
}
