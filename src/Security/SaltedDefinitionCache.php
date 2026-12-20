<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Security;

use Stevebauman\Purify\Cache\CacheDefinitionCache;

/**
 * Purify's Laravel-cache definition cache with a salt appended to the key. HtmlPurifier sets the
 * salt (config hash + definition version) before each purify, so stale definitions are never read.
 */
final class SaltedDefinitionCache extends CacheDefinitionCache
{
    public static string $salt = '';

    public function generateKey($config)
    {
        return parent::generateKey($config).','.self::$salt;
    }
}
