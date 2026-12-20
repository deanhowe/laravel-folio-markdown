<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Facades;

use Illuminate\Support\Facades\Facade;
use Moof\FolioMarkdown\FolioMarkdownManager;

/**
 * @method static array middlewareFor(string $uri)
 * @method static mixed|null data(string|null $key = null, mixed|null $default = null)
 * @method static \Moof\FolioMarkdown\FolioMarkdownManager renderUsing(\Closure|null $callback = null)
 * @method static \Moof\FolioMarkdown\FolioMarkdownManager renderPagesUsing(\Closure|null $renderer)
 * @method static \Moof\FolioMarkdown\FolioMarkdownManager siteDefaultsUsing(array|\Closure|null $defaults)
 * @method static array mountPaths()
 * @method static array paths()
 * @method static \Moof\FolioMarkdown\PendingRoute route(string|null $path = null, string|null $uri = '/', array $middleware = [])
 * @method static \Moof\FolioMarkdown\PendingRoute path(string $path)
 * @method static \Moof\FolioMarkdown\PendingRoute uri(string $uri)
 * @method static \Moof\FolioMarkdown\PendingRoute domain(string $domain)
 * @method static \Moof\FolioMarkdown\PendingRoute middleware(array $middleware)
 *
 * @see FolioMarkdownManager
 */
class FolioMarkdown extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return FolioMarkdownManager::class;
    }
}
