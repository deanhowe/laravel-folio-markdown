<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Rendering;

use Illuminate\Support\Str;

/**
 * Gives every heading that carries an id a slug id that is unique within one rendered document,
 * like GitHub: `intro`, `intro-1`, `intro-2`. The purifier keeps only one copy of an id per
 * document, so without this every repeated heading but the first loses its anchor.
 *
 * Runs on the renderer's HTML, before purification. The id is slugged from the heading's visible
 * text (tags dropped, entities decoded); a slug that comes out empty becomes `section`. A fresh
 * set of used ids is made on every call, so each document starts at the plain slug.
 *
 * Only h1-h6 are touched. The purifier's forced `user-content-` prefix and its h1-h6-only id rule
 * are applied afterwards and are not affected.
 */
final class UniqueHeadingIds
{
    public static function apply(string $html): string
    {
        $used = [];

        return (string) preg_replace_callback(
            '#<h([1-6])((?:\s[^>]*)?)>(.*?)</h\1>#is',
            function (array $m) use (&$used): string {
                if (! preg_match('/\sid\s*=\s*(?:"[^"]*"|\'[^\']*\')/i', $m[2])) {
                    return $m[0];
                }

                $attributes = preg_replace('/\sid\s*=\s*(?:"[^"]*"|\'[^\']*\')/i', '', $m[2]);
                $id = self::uniqueId($m[3], $used);

                return '<h'.$m[1].$attributes.' id="'.$id.'">'.$m[3].'</h'.$m[1].'>';
            },
            $html,
        );
    }

    /**
     * @param  array<string, true>  $used
     */
    private static function uniqueId(string $innerHtml, array &$used): string
    {
        $text = html_entity_decode(strip_tags($innerHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $base = Str::slug($text);
        $base = $base === '' ? 'section' : $base;

        $id = $base;
        for ($n = 1; isset($used[$id]); $n++) {
            $id = $base.'-'.$n;
        }
        $used[$id] = true;

        return $id;
    }
}
