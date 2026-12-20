<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Rendering;

use Closure;
use Moof\FolioMarkdown\Security\HtmlPurifier;

/**
 * One public door for sites: sanitise HTML that came from ANY Markdown renderer (a site's own, Spatie's, CommonMark).
 * Unique heading ids first, then the purifier, which fails closed. Use it for untrusted content; a site's own trusted pages
 * may carry components and scripts the purifier would (rightly) remove.
 */
final class Sanitize
{
    public static function html(string $html): string
    {
        return app(HtmlPurifier::class)->purify(UniqueHeadingIds::apply($html));
    }

    /** @return Closure(string): string */
    public static function closure(): Closure
    {
        return fn (string $html): string => self::html($html);
    }
}
