<?php

use App\Markdown\BlockEmbedRenderer;
use App\Markdown\GitHubMentionGenerator;
use App\Markdown\MoofEmojiExtension;
use App\Markdown\MoofMarkdownWrappersRendererExtension;
use App\Markdown\MoofOscaroteroEmbedAdapter;
use App\Markdown\QuickQuestionMarkDownRendererExtension;
use App\Markdown\StripeSubscriptionsMarkdownDownRendererExtension;
use App\Markdown\TabsMarkDownRendererExtension;
use App\Markdown\TwitterMentionGenerator;
use League\CommonMark\Extension\Attributes\AttributesExtension;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\DescriptionList\DescriptionListExtension;
use League\CommonMark\Extension\DisallowedRawHtml\DisallowedRawHtmlExtension;
use League\CommonMark\Extension\Embed\Embed as CommonMarkEmbed;
use League\CommonMark\Extension\Embed\EmbedExtension;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\Footnote\FootnoteExtension;
use League\CommonMark\Extension\Mention\Mention;
use League\CommonMark\Extension\Mention\MentionExtension;
use League\CommonMark\Extension\SmartPunct\SmartPunctExtension;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\Extension\TaskList\TaskListExtension;
use Spatie\LaravelMarkdown\MarkdownRenderer;

return [
    'code_highlighting' => [
        /*
         * To highlight code, we'll use Shiki under the hood. Make sure it's installed.
         *
         * More info: https://spatie.be/docs/laravel-markdown/v1/installation-setup
         */
        'enabled' => true,

        /*
         * The name of or path to a Shiki theme
         *
         * More info: https://github.com/shikijs/shiki/blob/main/docs/themes.md
         */
        'theme' => 'monokai',
    ],

    /*
     * When enabled, anchor links will be added to all titles
     */
    'add_anchors_to_headings' => true,

    /**
     * When enabled, anchors will be rendered as links.
     */
    'render_anchors_as_links' => false,

    /*
     * These options will be passed to the league/commonmark package which is
     * used under the hood to render sites.
     *
     * More info: https://spatie.be/docs/laravel-markdown/v1/using-the-blade-component/passing-options-to-commonmark
     */
    'commonmark_options' => [
        'allow_unsafe_links' => false,
        'external_link' => [
            'internal_hosts' => [
                // config('app.domain'),
            ],
            'nofollow' => 'external',
            'noopener' => 'external',
            'noreferrer' => 'external',
            'open_in_new_window' => true,
        ],
        'smartpunct' => [
            'double_quote_opener' => '“',
            'double_quote_closer' => '”',
            'single_quote_opener' => '‘',
            'single_quote_closer' => '’',
        ],
        'footnote' => [
            'backref_class' => 'footnote-backref',
            'backref_symbol' => '↩',
            'container_add_hr' => true,
            'container_class' => 'footnotes',
            'ref_class' => 'footnote-ref',
            'ref_id_prefix' => 'fnref:',
            'footnote_class' => 'footnote',
            'footnote_id_prefix' => 'fn:',
        ],

        'mentions' => [
            // GitHub handler mention configuration.
            // Sample Input:  `@colinodell`
            // Sample Output: `<a href="https://www.github.com/colinodell">@colinodell</a>`
            'github_handle' => [
                'prefix' => 'git@',
                'pattern' => '[a-z\d](?:[a-z\d]|-(?=[a-z\d])){0,38} on GitHub(?!\w)',
                'generator' => GitHubMentionGenerator::class,
            ],
            // GitHub issue mention configuration.
            // Sample Input:  `#473`
            // Sample Output: `<a href="https://github.com/thephpleague/commonmark/issues/473">#473</a>`
            'github_issue' => [
                'prefix' => 'bug#',
                'pattern' => '\d+',
                'generator' => 'https://github.com/deanhowe/moof-moof/issues/%d',
            ],
            // Twitter handler mention configuration.
            // Sample Input:  `@colinodell`
            // Sample Output: `<a href="https://www.twitter.com/colinodell">@colinodell</a>`
            // Note: when registering more than one mention parser with the same prefix, the first mention parser to
            // successfully match and return a properly constructed Mention object (where the URL has been set) will be the
            // the mention parser that is used. In this example, the GitHub handle would actually match first because
            // there isn't any real validation to check whether https://www.github.com/colinodell exists. However, in
            // CMS applications, you could check whether its a local user first, then check Twitter and then GitHub, etc.
            'twitter_handle' => [
                'prefix' => 'X@',
                'pattern' => '[A-Za-z0-9_]{1,15}(?!\w)',
                'generator' => TwitterMentionGenerator::class,
            ],
        ],

        'embed' => [

            'adapter' => MoofOscaroteroEmbedAdapter::class,
            'allowed_domains' => [
                'youtube.com',
                'github.com',
                'twitter.com',
                'en.wikipedia.org',
                'x.com',
                // 'google.com',
                // 'foxtonparishcouncil.gov.uk' @todo this would be effing awesome?
            ],
            'fallback' => 'link',
        ],
    ],

    /*
     * Rendering sites to HTML can be resource intensive. By default
     * we'll cache the results.
     *
     * You can specify the name of a cache store here. When set to `null`
     * the default cache store will be used. If you do not want to use
     * caching set this value to `false`.
     */
    'cache_store' => env('MARKDOWN_CACHE_STORE', null),

    /*
     * This class will convert sites to HTML
     *
     * You can change this to a class of your own to greatly
     * customize the rendering process
     *
     * More info: https://spatie.be/docs/laravel-markdown/v1/advanced-usage/customizing-the-rendering-process
     */
    'renderer_class' => MarkdownRenderer::class,

    /*
     * These extensions should be added to the sites environment. A valid
     * extension implements League\CommonMark\Extension\ExtensionInterface
     *
     * More info: https://commonmark.thephpleague.com/2.4/extensions/overview/
     */

    'extensions' => [
        // /new \League\CommonMark\Extension\GithubFlavoredMarkdownExtension(),
        AttributesExtension::class,
        MoofEmojiExtension::class,
        SmartPunctExtension::class,
        AutolinkExtension::class,
        DisallowedRawHtmlExtension::class,
        StrikethroughExtension::class,
        TableExtension::class,
        TaskListExtension::class,
        ExternalLinkExtension::class,
        DescriptionListExtension::class,

        // \App\Markdown\BladeRendererExtension::class,
        TabsMarkDownRendererExtension::class,
        MoofMarkdownWrappersRendererExtension::class,
        QuickQuestionMarkDownRendererExtension::class,
        StripeSubscriptionsMarkdownDownRendererExtension::class,

        MentionExtension::class,
        FootnoteExtension::class,
        EmbedExtension::class,
        //
    ],

    /*
     * These block renderers should be added to the sites environment. A valid
     * renderer implements League\CommonMark\Renderer\NodeRendererInterface;
     *
     * More info: https://commonmark.thephpleague.com/2.4/customization/rendering/
     */
    'block_renderers' => [
        // ['class' => FencedCode::class, 'renderer' => MyCustomCodeRenderer::class, 'priority' => 0]
        [
            'class' => CommonMarkEmbed::class,
            'renderer' => BlockEmbedRenderer::class,
            'priority' => 0,
        ],
    ],

    /*
     * These inline renderers should be added to the sites environment. A valid
     * renderer implements League\CommonMark\Renderer\NodeRendererInterface;
     *
     * More info: https://commonmark.thephpleague.com/2.4/customization/rendering/
     */
    'inline_renderers' => [
        // ['class' => FencedCode::class, 'renderer' => MyCustomCodeRenderer::class, 'priority' => 0]
    ],

    /*
     * These inline parsers should be added to the sites environment. A valid
     * parser implements League\CommonMark\Renderer\InlineParserInterface;
     *
     * More info: https://commonmark.thephpleague.com/2.4/customization/inline-parsing/
     */
    'inline_parsers' => [
        // ['parser' => MyCustomInlineParser::class, 'priority' => 0]
    ],
];
