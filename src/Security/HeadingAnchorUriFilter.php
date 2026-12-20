<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Security;

use HTMLPurifier_Config;
use HTMLPurifier_Context;
use HTMLPurifier_URI;
use HTMLPurifier_URIFilter;

/**
 * Points same-page anchor links at the ids the purifier actually emits.
 *
 * Heading ids get the purifier's id prefix (Attr.IDPrefix, then Attr.IDPrefixLocal), so an
 * author's `[Intro](#intro)` would point at nothing. This filter rewrites an `<a href>` that is only
 * a fragment (`#intro`) to the same prefix plus the fragment (`#user-content-intro`).
 *
 * The prefix is read from the config the purifier is running with, not hard-coded, so a caller
 * that sets Attr.IDPrefix gets matching links. It is built the same way as
 * HTMLPurifier_AttrDef_HTML_ID builds it. An empty Attr.IDPrefix means no ids are prefixed, so
 * nothing is rewritten.
 *
 * Only `<a href>` is touched, and only when the URI has no scheme, host, port, userinfo, path or
 * query, so `https://…#x`, `/guide#x`, `guide.md#x` and `mailto:` are left alone. A fragment that
 * already starts with the prefix is not prefixed again.
 *
 * Registered on the URI definition (see HtmlPurifier::registerUriFilters), so it runs for every
 * config, including a caller-supplied one.
 */
final class HeadingAnchorUriFilter extends HTMLPurifier_URIFilter
{
    public $name = 'FolioHeadingAnchor';

    public $always_load = true;

    /**
     * @param  HTMLPurifier_URI  $uri  Reference
     */
    public function filter(&$uri, $config, $context): bool
    {
        $prefix = $this->idPrefix($config);

        if ($prefix === '' || ! $this->isSamePageFragment($uri) || ! $this->isAnchorHref($context)) {
            return true;
        }

        if (str_starts_with($uri->fragment, $prefix)) {
            return true;
        }

        $uri->fragment = $prefix.$uri->fragment;

        return true;
    }

    /**
     * The prefix HTMLPurifier_AttrDef_HTML_ID puts on every id it keeps.
     */
    private function idPrefix(HTMLPurifier_Config $config): string
    {
        $prefix = (string) $config->get('Attr.IDPrefix');

        return $prefix === '' ? '' : $prefix.(string) $config->get('Attr.IDPrefixLocal');
    }

    private function isSamePageFragment(HTMLPurifier_URI $uri): bool
    {
        return $uri->scheme === null
            && $uri->userinfo === null
            && $uri->host === null
            && $uri->port === null
            && ($uri->path === null || $uri->path === '')
            && $uri->query === null
            && $uri->fragment !== null
            && $uri->fragment !== '';
    }

    private function isAnchorHref(HTMLPurifier_Context $context): bool
    {
        $token = $context->get('CurrentToken', true);

        return $context->get('CurrentAttr', true) === 'href'
            && is_object($token)
            && ($token->name ?? null) === 'a';
    }
}
