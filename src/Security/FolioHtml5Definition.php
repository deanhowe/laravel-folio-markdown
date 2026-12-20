<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Security;

use HTMLPurifier_HTMLDefinition;
use Stevebauman\Purify\Definitions\Definition;
use Stevebauman\Purify\Definitions\Html5Definition;

/**
 * Teaches HTMLPurifier the two attributes this package's own Markdown extensions emit.
 *
 * `config/folio-markdown.php` allows `img[loading]` (AssetManager sets loading="lazy" on
 * every image), `iframe[allowfullscreen]` and `video[autoplay|loop|muted]`. HTMLPurifier has no definition for either
 * and throws when it meets an allowed attribute it does not know, so without this every
 * page with an image fell back to unpurified HTML (deanhowe/moof#182).
 *
 * Registering the attribute keeps it. Dropping it from the allow-list would silently
 * remove lazy loading from every image instead.
 */
final class FolioHtml5Definition implements Definition
{
    /**
     * Version of the rules this class adds. HtmlPurifier folds it into the definition cache key, so
     * bump it whenever apply() changes: sites then rebuild the cached definition with no cache:clear.
     */
    public const VERSION = 2;

    public static function apply(HTMLPurifier_HTMLDefinition $definition): void
    {
        Html5Definition::apply($definition);

        $definition->addAttribute('img', 'loading', 'Enum#lazy,eager,auto');
        $definition->addAttribute('iframe', 'allowfullscreen', 'Bool');
        // AssetManager emits these on <video>; the stock definition does not know them.
        $definition->addAttribute('video', 'autoplay', 'Bool');
        $definition->addAttribute('video', 'loop', 'Bool');
        $definition->addAttribute('video', 'muted', 'Bool');

        // <audio>: editions rail and blog posts. src is a URI, so URI.AllowedSchemes applies as it
        // does for images (http, https, relative; never javascript:, data:, vbscript:). No
        // crossorigin, no autoplay. <source> comes from the stock definition (src, type).
        $definition->addElement('audio', 'Block', 'Optional: (source, Flow) | (Flow, source) | Flow', 'Common', [
            'src' => 'URI',
            'preload' => 'Enum#none,metadata,auto',
            'controls' => 'Bool',
            'loop' => 'Bool',
            'muted' => 'Bool',
        ]);
    }
}
