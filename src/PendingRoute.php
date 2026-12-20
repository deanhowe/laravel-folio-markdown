<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown;

use Moof\FolioMarkdown\Routing\Constraints\AlphaConstraint;
use Moof\FolioMarkdown\Routing\Constraints\AlphaNumericConstraint;
use Moof\FolioMarkdown\Routing\Constraints\NumericConstraint;
use Moof\FolioMarkdown\Routing\Constraints\RegexConstraint;
use Moof\FolioMarkdown\Routing\RouteConstraint;

class PendingRoute
{
    /**
     * The custom name for the route.
     */
    protected ?string $name = null;

    /**
     * Create a new pending route instance.
     *
     * @param  array<string, array<int, string>|string>  $middleware  The middleware to apply to the route
     */
    public function __construct(
        protected FolioMarkdownManager $manager,
        protected string $path,
        protected string $uri,
        protected array $middleware,
        protected ?string $domain = null,
    ) {}

    /**
     * Set the domain for the route.
     *
     * @param  string  $domain  The domain to restrict the route to
     * @return $this
     */
    public function domain(string $domain): static
    {
        $this->domain = $domain;

        return $this;
    }

    /**
     * Set the path for the route.
     *
     * @param  string  $path  The directory path to register
     * @return $this
     */
    public function path(string $path): static
    {
        $this->path = $path;

        return $this;
    }

    /**
     * Set the middleware for the route.
     *
     * @param  array<string, array<int, string>|string>  $middleware  The middleware to apply to the route
     * @return $this
     */
    public function middleware(array $middleware): static
    {
        $this->middleware = $middleware;

        return $this;
    }

    /**
     * Add middleware to a specific path pattern.
     *
     * @param  string  $path  The path pattern to apply middleware to
     * @param  string|array<int, string>  $middleware  The middleware to apply
     * @return $this
     */
    public function middlewareFor(string $path, string|array $middleware): static
    {
        $middleware = is_array($middleware) ? $middleware : [$middleware];

        if (isset($this->middleware[$path])) {
            $existing = (array) $this->middleware[$path];
            $this->middleware[$path] = array_merge($existing, $middleware);
        } else {
            $this->middleware[$path] = $middleware;
        }

        return $this;
    }

    /**
     * Add a middleware group to a specific path pattern.
     *
     * @param  string  $path  The path pattern to apply middleware to
     * @param  string  $group  The middleware group to apply
     * @return $this
     */
    public function middlewareGroup(string $path, string $group): static
    {
        return $this->middlewareFor($path, $group);
    }

    /**
     * Apply the web middleware group to all routes.
     *
     * @return $this
     */
    public function web(): static
    {
        return $this->middlewareFor('*', 'web');
    }

    /**
     * Apply the api middleware group to all routes.
     *
     * @return $this
     */
    public function api(): static
    {
        return $this->middlewareFor('*', 'api');
    }

    /**
     * Apply the auth middleware to all routes.
     *
     * @return $this
     */
    public function auth(): static
    {
        return $this->middlewareFor('*', 'auth');
    }

    /**
     * Apply the guest middleware to all routes.
     *
     * @return $this
     */
    public function guest(): static
    {
        return $this->middlewareFor('*', 'guest');
    }

    /**
     * Set the URI for the route.
     *
     * @param  string  $uri  The URI to mount the path at
     * @return $this
     */
    public function uri(string $uri): static
    {
        $this->uri = $uri;

        return $this;
    }

    /**
     * Add a constraint for a route parameter.
     *
     * @param  string  $parameter  The parameter name
     * @param  RouteConstraint  $constraint  The constraint to apply
     * @return $this
     */
    public function where(string $parameter, RouteConstraint $constraint): static
    {
        $this->manager->constraints()->where($parameter, $constraint);

        return $this;
    }

    /**
     * Add a regex constraint for a route parameter.
     *
     * @param  string  $parameter  The parameter name
     * @param  string  $pattern  The regular expression pattern
     * @return $this
     */
    public function whereRegex(string $parameter, string $pattern): static
    {
        return $this->where($parameter, new RegexConstraint($pattern));
    }

    /**
     * Add a numeric constraint for a route parameter.
     *
     * @param  string  $parameter  The parameter name
     * @return $this
     */
    public function whereNumber(string $parameter): static
    {
        return $this->where($parameter, new NumericConstraint);
    }

    /**
     * Add an alpha constraint for a route parameter.
     *
     * @param  string  $parameter  The parameter name
     * @return $this
     */
    public function whereAlpha(string $parameter): static
    {
        return $this->where($parameter, new AlphaConstraint);
    }

    /**
     * Add an alphanumeric constraint for a route parameter.
     *
     * @param  string  $parameter  The parameter name
     * @return $this
     */
    public function whereAlphaNumeric(string $parameter): static
    {
        return $this->where($parameter, new AlphaNumericConstraint);
    }

    /**
     * Register the route upon instance destruction.
     *
     * @return void
     */
    public function __destruct()
    {
        $this->manager->registerRoute(
            $this->path,
            $this->uri,
            $this->middleware,
            $this->domain,
        );
    }
}
