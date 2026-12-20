<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Middleware;

use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Collection;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use InvalidArgumentException;

/**
 * Manages middleware groups and provides a centralized way to register and retrieve middleware.
 */
class MiddlewareManager
{
    /**
     * The registered middleware groups.
     *
     * @var array<string, MiddlewareGroup>
     */
    protected array $groups = [];

    /**
     * The default middleware groups that are always available.
     *
     * @var array<string, array<int, string>>
     */
    protected array $defaultGroups = [
        'web' => [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            VerifyCsrfToken::class,
            SubstituteBindings::class,
        ],
        'api' => [
            SubstituteBindings::class,
        ],
        'auth' => [
            Authenticate::class,
        ],
        'guest' => [
            RedirectIfAuthenticated::class,
        ],
    ];

    /**
     * Create a new middleware manager instance.
     */
    public function __construct()
    {
        // Register default groups
        foreach ($this->defaultGroups as $name => $middleware) {
            $this->registerGroup($name, $middleware);
        }
    }

    /**
     * Register a middleware group.
     *
     * @param  string  $name  The name of the group
     * @param  array<int, string>  $middleware  The middleware in the group
     * @return MiddlewareGroup The registered middleware group
     */
    public function registerGroup(string $name, array $middleware = []): MiddlewareGroup
    {
        return $this->groups[$name] = new MiddlewareGroup($name, $middleware);
    }

    /**
     * Get a middleware group by name.
     *
     * @param  string  $name  The name of the group
     * @return MiddlewareGroup The middleware group
     *
     * @throws InvalidArgumentException If the group does not exist
     */
    public function getGroup(string $name): MiddlewareGroup
    {
        if (! isset($this->groups[$name])) {
            throw new InvalidArgumentException("Middleware group [{$name}] does not exist.");
        }

        return $this->groups[$name];
    }

    /**
     * Check if a middleware group exists.
     *
     * @param  string  $name  The name of the group
     * @return bool True if the group exists, false otherwise
     */
    public function hasGroup(string $name): bool
    {
        return isset($this->groups[$name]);
    }

    /**
     * Get all registered middleware groups.
     *
     * @return array<string, MiddlewareGroup> The registered middleware groups
     */
    public function getGroups(): array
    {
        return $this->groups;
    }

    /**
     * Resolve middleware from a list of middleware or group names.
     *
     * @param  array<int, string>|string  $middleware  The middleware or group names to resolve
     * @return Collection<int, string> The resolved middleware
     */
    public function resolveMiddleware(array|string $middleware): Collection
    {
        $middleware = is_array($middleware) ? $middleware : [$middleware];
        $resolved = collect();

        foreach ($middleware as $item) {
            // Check if this is a middleware group
            if ($this->hasGroup($item)) {
                $resolved = $resolved->merge($this->getGroup($item)->middleware());
            } else {
                $resolved->push($item);
            }
        }

        return $resolved->unique();
    }

    /**
     * Parse middleware with parameters.
     *
     * @param  string  $middleware  The middleware string to parse
     * @return array{0: string, 1: array<int, string>} The parsed middleware and parameters
     */
    public function parseMiddlewareWithParameters(string $middleware): array
    {
        if (strpos($middleware, ':') === false) {
            return [$middleware, []];
        }

        [$name, $parameters] = explode(':', $middleware, 2);
        $parameters = explode(',', $parameters);

        return [trim($name), array_map('trim', $parameters)];
    }
}
