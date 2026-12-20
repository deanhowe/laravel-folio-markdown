<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown;

use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Moof\FolioMarkdown\Security\FolioHtml5Definition;
use Spatie\LaravelMarkdown\MarkdownRenderer;
use Stevebauman\Purify\Definitions\Html5Definition;

class FolioMarkdownServiceProvider extends ServiceProvider
{
    /**
     * Register the package's services in the application's service container.
     * This method registers all the necessary bindings, singletons, and configurations
     * required by the FolioMarkdown package.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/folio-markdown.php', 'folio-markdown');

        //        $this->app->singleton('router', function ($app) {
        //            return new Routing\Router($app['events'], $app);
        //        });

        // Register the theme manager
        $this->app->singleton(Theme\ThemeManager::class, function ($app) {
            return new Theme\ThemeManager(
                config('folio-markdown.markdown.theme', 'default')
            );
        });

        // Register the FolioMarkdownManager with the theme manager
        $this->app->singleton(FolioMarkdownManager::class, function ($app) {
            return new FolioMarkdownManager(
                $app->make(Theme\ThemeManager::class)
            );
        });

        $this->app->singleton(InlineMetadataInterceptor::class);
        $this->app->singleton(FolioRoutes::class);

        // Register middleware manager and security middlewares
        $this->app->singleton(Middleware\MiddlewareManager::class);
        // $this->app->singleton(Middleware\CsrfProtectionMiddleware::class);
        $this->app->singleton(Middleware\RateLimitingMiddleware::class, function ($app) {
            return new Middleware\RateLimitingMiddleware($app->make('Illuminate\Cache\RateLimiter'));
        });

        // Register the MarkdownCache
        $this->app->singleton(Caching\MarkdownCache::class, function ($app) {
            $cacheConfig = config('folio-markdown.cache', []);
            $enabled = $cacheConfig['enabled'] ?? true;
            $ttl = $cacheConfig['ttl'] ?? 3600;
            $prefix = $cacheConfig['prefix'] ?? 'folio-markdown:';
            $driver = $cacheConfig['driver'] ?? null;

            $cache = $driver ? $app['cache']->driver($driver) : $app['cache']->store();

            return new Caching\MarkdownCache($cache, $prefix, $ttl, $enabled);
        });

        // Register the CodeSnippetCache
        $this->app->singleton(Caching\CodeSnippetCache::class, function ($app) {
            $cacheConfig = config('folio-markdown.cache', []);
            $enabled = $cacheConfig['enabled'] ?? true;
            $ttl = $cacheConfig['ttl'] ?? 3600;
            $prefix = $cacheConfig['prefix'] ?? 'folio-markdown-snippet:';
            $driver = $cacheConfig['driver'] ?? null;

            $cache = $driver ? $app['cache']->driver($driver) : $app['cache']->store();

            return new Caching\CodeSnippetCache($cache, $prefix, $ttl, $enabled);
        });

        // Register the security classes
        $this->app->singleton(Security\HtmlPurifier::class, function ($app) {
            return new Security\HtmlPurifier;
        });

        $this->app->singleton(Security\XssProtector::class, function ($app) {
            return new Security\XssProtector;
        });

        $this->app->singleton(Security\PathTraversalProtector::class, function ($app) {
            return new Security\PathTraversalProtector;
        });

        // Register the path utilities
        $this->app->singleton(Support\PathUtils::class, function ($app) {
            return new Support\PathUtils($app->make('files'));
        });

        // Register the MarkdownRenderer with the FolioMarkdownManager, MarkdownCache, CodeSnippetCache, and security classes
        $this->app->singleton(Rendering\MarkdownRenderer::class, function ($app) {
            return new Rendering\MarkdownRenderer(
                $app->make(MarkdownRenderer::class),
                $app->make(FolioMarkdownManager::class),
                $app->make(Caching\MarkdownCache::class),
                $app->make(Caching\CodeSnippetCache::class),
                $app->make(Security\HtmlPurifier::class),
                $app->make(Security\XssProtector::class)
            );
        });

        // Register the AssetManager with the PathTraversalProtector
        $this->app->singleton(Assets\AssetManager::class, function ($app) {
            return new Assets\AssetManager(
                null,
                $app->make(Security\PathTraversalProtector::class)
            );
        });

        // Register the AssetHelper with the AssetManager
        $this->app->singleton(Assets\AssetHelper::class, function ($app) {
            return new Assets\AssetHelper($app->make(Assets\AssetManager::class));
        });

        $this->app->when(FolioRoutes::class)
            ->needs('$cachedFolioRoutesPath')
            ->give(fn () => dirname($this->app->getCachedRoutesPath()).DIRECTORY_SEPARATOR.'folio-routes.php');
    }

    /**
     * Bootstrap the package's services after registration.
     * This method registers commands, publishing groups, URL generator,
     * termination callbacks, route caching, Blade directives, and security middleware.
     */
    public function boot(): void
    {
        // Teach the purifier our attributes unless a site chose its own definition. The package ships
        // Html5Definition as its default, which counts as "not chosen"; ours delegates to it, so a site
        // keeps everything the stock definition does.
        $chosen = config('purify.definitions');
        if ($chosen === null || $chosen === Html5Definition::class) {
            config(['purify.definitions' => FolioHtml5Definition::class]);
        }
        $this->registerCommands();
        $this->registerPublishing();
        $this->registerUrlGenerator();
        $this->registerTerminationCallback();
        $this->cacheFolioRoutesOnRouteCache();
        $this->registerBladeDirectives();
        $this->registerSecurityMiddleware();
    }

    /**
     * Register the security middleware group and add security middleware to the web group.
     * This method configures CSRF protection and rate limiting middleware.
     */
    protected function registerSecurityMiddleware(): void
    {
        $middlewareManager = $this->app->make(Middleware\MiddlewareManager::class);

        // Register the security middleware group
        $middlewareManager->registerGroup('security', [
            Middleware\CsrfProtectionMiddleware::class,
            Middleware\RateLimitingMiddleware::class.':60,1', // 60 requests per minute
        ]);

        // Add security middleware to the web group
        if ($middlewareManager->hasGroup('web')) {
            $webGroup = $middlewareManager->getGroup('web');
            $webGroup->add(Middleware\CsrfProtectionMiddleware::class);
        }
    }

    /**
     * Register the Blade directives for asset handling and markdown rendering.
     * This method registers asset-related directives through AssetHelper and
     * markdown-related directives through MarkdownBladeDirectives.
     */
    protected function registerBladeDirectives(): void
    {
        // Register asset-related directives
        $this->app->make(Assets\AssetHelper::class)->registerBladeDirectives();

        // Register the MarkdownBladeDirectives singleton
        $this->app->singleton(Blade\MarkdownBladeDirectives::class, function ($app) {
            return new Blade\MarkdownBladeDirectives(
                $app->make(Rendering\MarkdownRenderer::class)
            );
        });

        // Register markdown-related directives
        $this->app->make(Blade\MarkdownBladeDirectives::class)->register();
    }

    /**
     * Register the package's console commands when running in console mode.
     * This method registers installation, listing, creation, benchmarking,
     * and cache warming commands.
     */
    protected function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                Console\InstallCommand::class,
                Console\ListCommand::class,
                Console\MakeCommand::class,
                Console\Commands\BenchmarkCommand::class,
                Console\Commands\CacheWarmCommand::class,
            ]);
        }
    }

    /**
     * Register the package's publishable resources when running in console mode.
     * This method publishes the configuration file and service provider stub
     * that can be published using the artisan vendor:publish command.
     */
    protected function registerPublishing(): void
    {
        if ($this->app->runningInConsole()) {
            // Publish the configuration file
            $this->publishes([
                __DIR__.'/../config/folio-markdown.php' => config_path('folio-markdown.php'),
            ], 'folio-markdown-config');

            // Publish the service provider
            $this->publishes([
                __DIR__.'/../stubs/FolioMarkdownServiceProvider.stub' => app_path('Providers/FolioMarkdownServiceProvider.php'),
            ], 'folio-markdown-provider');
        }
    }

    /**
     * Register the URL generator route resolver for handling named routes.
     * This method extends Laravel's URL generator to resolve missing named routes
     * using the FolioRoutes class when the standard route resolver fails.
     */
    protected function registerUrlGenerator(): void
    {
        $this->callAfterResolving(UrlGenerator::class, function ($url) {
            $url->resolveMissingNamedRoutesUsing(function ($name, $parameters, $absolute) {
                $routes = app(FolioRoutes::class);

                if ($routes->has($name)) {
                    return $routes->get($name, $parameters, $absolute);
                }
            });
        });
    }

    /**
     * Register the package's terminating callback to clean up resources.
     * This method registers a callback that will be executed when the application
     * is terminating, allowing the FolioMarkdownManager to perform cleanup tasks.
     */
    protected function registerTerminationCallback(): void
    {
        $this->app->terminating(fn (FolioMarkdownManager $manager) => $manager->terminate());
    }

    /**
     * Cache Folio's routes when the route:cache and route:clear commands are run.
     * This method listens for Laravel's route cache commands and ensures that
     * FolioMarkdown routes are properly persisted or flushed along with Laravel's routes.
     */
    protected function cacheFolioRoutesOnRouteCache(): void
    {
        Event::listen(CommandFinished::class, function (CommandFinished $event) {
            if ($event->command === 'route:cache') {
                $this->app->make(FolioRoutes::class)->persist();
            }
        });

        Event::listen(CommandStarting::class, function (CommandStarting $event) {
            if ($event->command === 'route:clear') {
                $this->app->make(FolioRoutes::class)->flush();
            }
        });
    }
}
