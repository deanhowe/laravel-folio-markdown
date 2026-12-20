<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Middleware;

use Illuminate\Support\Collection;

/**
 * Represents a named group of middleware that can be applied together.
 */
class MiddlewareGroup
{
    /**
     * The middleware in this group.
     *
     * @var Collection<int, string>
     */
    protected Collection $middleware;

    /**
     * Create a new middleware group instance.
     *
     * @param  string  $name  The name of the middleware group
     * @param  array<int, string>  $middleware  The middleware in this group
     */
    public function __construct(
        protected string $name,
        array $middleware = []
    ) {
        $this->middleware = collect($middleware);
    }

    /**
     * Get the name of the middleware group.
     *
     * @return string The name of the middleware group
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * Get the middleware in this group.
     *
     * @return Collection<int, string> The middleware in this group
     */
    public function middleware(): Collection
    {
        return $this->middleware;
    }

    /**
     * Add middleware to this group.
     *
     * @param  string|array<int, string>  $middleware  The middleware to add
     * @return $this
     */
    public function add(string|array $middleware): self
    {
        $this->middleware = $this->middleware->merge(
            is_array($middleware) ? $middleware : [$middleware]
        )->unique();

        return $this;
    }

    /**
     * Remove middleware from this group.
     *
     * @param  string|array<int, string>  $middleware  The middleware to remove
     * @return $this
     */
    public function remove(string|array $middleware): self
    {
        $toRemove = is_array($middleware) ? $middleware : [$middleware];
        $this->middleware = $this->middleware->filter(
            fn ($item) => ! in_array($item, $toRemove)
        );

        return $this;
    }

    /**
     * Get all middleware in this group as an array.
     *
     * @return array<int, string> The middleware in this group
     */
    public function toArray(): array
    {
        return $this->middleware->all();
    }
}
