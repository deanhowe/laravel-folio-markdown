<?php

use Moof\FolioMarkdown\Markdown\AssetHandlingExtension;
use Moof\FolioMarkdown\Markdown\BladeComponentExtension;
use Moof\FolioMarkdown\Markdown\BladeRendererExtension;
use Moof\FolioMarkdown\Markdown\MoofMarkdownWrappersRendererExtension;
use Moof\FolioMarkdown\Markdown\QuickQuestionMarkDownRendererExtension;
use Moof\FolioMarkdown\Markdown\StripeSubscriptionsMarkdownDownRendererExtension;
use Moof\FolioMarkdown\Markdown\TabsMarkDownRendererExtension;
use Spatie\LaravelMarkdown\MarkdownRenderer;

return [
    /*
    |--------------------------------------------------------------------------
    | Security
    |--------------------------------------------------------------------------
    |
    | These options control the security features of the package.
    | It's important to configure these options to protect against common vulnerabilities.
    |
    */
    'security' => [
        /*
        |--------------------------------------------------------------------------
        | HTML Purification
        |--------------------------------------------------------------------------
        |
        | Options for HTML purification of rendered Markdown content.
        |
        */
        'html_purifier' => [
            'enabled' => env('FOLIO_MARKDOWN_HTML_PURIFIER_ENABLED', true),
            'config' => [
                'HTML.Allowed' => 'p,b,i,u,strong,em,a[href|title|target],ul,ol,li,br,span[style],img[src|alt|title|width|height|loading],h1[id],h2[id],h3[id],h4[id],h5[id],h6[id],blockquote,pre,code,table,thead,tbody,tr,th,td,hr,div,iframe[src|width|height|frameborder|allowfullscreen],video[src|controls|autoplay|loop|muted|width|height|poster|preload],audio[src|controls|preload|loop|muted],source[src|type]',
                'HTML.SafeIframe' => true,
                'URI.SafeIframeRegexp' => '%^(https?:)?//(www\.youtube\.com/embed/|player\.vimeo\.com/video/)%',
                'AutoFormat.AutoParagraph' => true,
                'AutoFormat.RemoveEmpty' => true,
                // AssetManager emits empty <video src=...></video> and embeds are empty iframes (content
                // comes from src, which URI.SafeIframeRegexp restricts). RemoveEmpty would delete them.
                'AutoFormat.RemoveEmpty.Predicate' => ['video' => ['src'], 'iframe' => ['src'], 'audio' => ['src'], 'source' => ['src']],
                'CSS.AllowedProperties' => 'font,font-size,font-weight,font-style,font-family,text-decoration,color,background-color,text-align',
                'Cache.SerializerPath' => storage_path('app/purifier'),
            ],
        ],

        /*
        |--------------------------------------------------------------------------
        | Input Validation
        |--------------------------------------------------------------------------
        |
        | Options for validating user inputs.
        |
        */
        'input_validation' => [
            'enabled' => env('FOLIO_MARKDOWN_INPUT_VALIDATION_ENABLED', true),
            'strict' => env('FOLIO_MARKDOWN_STRICT_VALIDATION', false),
        ],

        /*
        |--------------------------------------------------------------------------
        | Path Traversal Protection
        |--------------------------------------------------------------------------
        |
        | Options for protecting against path traversal attacks.
        |
        */
        'path_traversal' => [
            'enabled' => env('FOLIO_MARKDOWN_PATH_TRAVERSAL_PROTECTION_ENABLED', true),
            'allowed_paths' => [
                resource_path('views'),
                public_path(),
            ],
        ],

        /*
        |--------------------------------------------------------------------------
        | XSS Protection
        |--------------------------------------------------------------------------
        |
        | Options for protecting against XSS attacks.
        |
        */
        'xss' => [
            'enabled' => env('FOLIO_MARKDOWN_XSS_PROTECTION_ENABLED', true),
            'add_header' => env('FOLIO_MARKDOWN_ADD_XSS_HEADER', true),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Front Matter
    |--------------------------------------------------------------------------
    |
    | These options control the parsing and validation of front matter in Markdown files.
    |
    */
    'front_matter' => [
        'enabled' => env('FOLIO_MARKDOWN_FRONT_MATTER_ENABLED', true),
        'strict_validation' => env('FOLIO_MARKDOWN_STRICT_VALIDATION', false),
        'schema' => [
            'title' => [
                'rules' => 'nullable|string|max:255',
                'default' => null,
            ],
            'description' => [
                'rules' => 'nullable|string',
                'default' => null,
            ],
            'author' => [
                'rules' => 'nullable|string|max:100',
                'default' => null,
            ],
            'date' => [
                'rules' => 'nullable|date',
                'default' => null,
            ],
            'tags' => [
                'rules' => 'nullable|array',
                'default' => [],
            ],
            'layout' => [
                'rules' => 'nullable|string',
                'default' => 'default',
            ],
            'view' => [
                'rules' => 'nullable|string',
                'default' => 'page',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Supported File Extensions
    |--------------------------------------------------------------------------
    |
    | This option controls the file extensions that Folio Markdown will process.
    | By default, it supports .blade.php, .blade.md, and .md files.
    |
    */
    'extensions' => [
        '.blade.php',
        '.blade.md',
        '.md',
    ],

    /*
    |--------------------------------------------------------------------------
    | Asset Handling
    |--------------------------------------------------------------------------
    |
    | These options control how assets referenced in Markdown files are handled.
    | This includes resolving paths, optimization, and versioning.
    |
    */
    'assets' => [
        /*
        |--------------------------------------------------------------------------
        | Enable Asset Handling
        |--------------------------------------------------------------------------
        |
        | Whether to enable automatic asset handling for Markdown files.
        |
        */
        'enabled' => env('FOLIO_MARKDOWN_ASSETS_ENABLED', true),

        /*
        |--------------------------------------------------------------------------
        | Asset Path
        |--------------------------------------------------------------------------
        |
        | The base path where assets are stored. This is used to resolve
        | relative paths in Markdown files.
        |
        */
        'path' => env('FOLIO_MARKDOWN_ASSETS_PATH', public_path('assets')),

        /*
        |--------------------------------------------------------------------------
        | Asset URL
        |--------------------------------------------------------------------------
        |
        | The base URL for assets. This is used to generate URLs for assets
        | referenced in Markdown files.
        |
        */
        'url' => env('FOLIO_MARKDOWN_ASSETS_URL', '/assets'),

        /*
        |--------------------------------------------------------------------------
        | Asset Types
        |--------------------------------------------------------------------------
        |
        | The types of assets that should be processed. Each type can have
        | specific processing options.
        |
        */
        'types' => [
            'image' => [
                'extensions' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'],
                'optimize' => env('FOLIO_MARKDOWN_ASSETS_OPTIMIZE_IMAGES', false),
                'responsive' => env('FOLIO_MARKDOWN_ASSETS_RESPONSIVE_IMAGES', false),
                'lazy_loading' => env('FOLIO_MARKDOWN_ASSETS_LAZY_LOADING', true),
            ],
            'video' => [
                'extensions' => ['mp4', 'webm', 'ogg'],
                'controls' => true,
                'autoplay' => false,
                'loop' => false,
                'muted' => false,
            ],
            'audio' => [
                'extensions' => ['mp3', 'wav', 'ogg'],
                'controls' => true,
                'autoplay' => false,
                'loop' => false,
            ],
            'document' => [
                'extensions' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx'],
            ],
        ],

        /*
        |--------------------------------------------------------------------------
        | Versioning
        |--------------------------------------------------------------------------
        |
        | Options for asset versioning and cache busting.
        |
        */
        'versioning' => [
            'enabled' => env('FOLIO_MARKDOWN_ASSETS_VERSIONING', true),
            'method' => env('FOLIO_MARKDOWN_ASSETS_VERSIONING_METHOD', 'query'), // 'query' or 'filename'
            'parameter' => env('FOLIO_MARKDOWN_ASSETS_VERSIONING_PARAMETER', 'v'),
        ],

        /*
        |--------------------------------------------------------------------------
        | Organization
        |--------------------------------------------------------------------------
        |
        | Options for asset organization and discovery.
        |
        */
        'organization' => [
            'relative_to_markdown' => env('FOLIO_MARKDOWN_ASSETS_RELATIVE_TO_MARKDOWN', true),
            'subdirectories' => [
                'images' => 'images',
                'videos' => 'videos',
                'audio' => 'audio',
                'documents' => 'documents',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Caching
    |--------------------------------------------------------------------------
    |
    | These options control the caching of rendered Markdown content.
    | Enabling caching can significantly improve performance for frequently
    | accessed pages.
    |
    */
    'cache' => [
        /*
        |--------------------------------------------------------------------------
        | Enable Caching
        |--------------------------------------------------------------------------
        |
        | Whether to enable caching of rendered Markdown content.
        |
        */
        'enabled' => env('FOLIO_MARKDOWN_CACHE_ENABLED', true),

        /*
        |--------------------------------------------------------------------------
        | Cache TTL
        |--------------------------------------------------------------------------
        |
        | The time-to-live (in seconds) for cached Markdown content.
        | Default is 3600 seconds (1 hour).
        |
        */
        'ttl' => env('FOLIO_MARKDOWN_CACHE_TTL', 3600),

        /*
        |--------------------------------------------------------------------------
        | Cache Key Prefix
        |--------------------------------------------------------------------------
        |
        | The prefix to use for cache keys to avoid collisions with other cached data.
        |
        */
        'prefix' => env('FOLIO_MARKDOWN_CACHE_PREFIX', 'folio-markdown:'),

        /*
        |--------------------------------------------------------------------------
        | Cache Driver
        |--------------------------------------------------------------------------
        |
        | The cache driver to use for storing rendered Markdown content.
        | Uses the default cache driver if not specified.
        |
        */
        'driver' => env('FOLIO_MARKDOWN_CACHE_DRIVER', null),
    ],

    /*
    |--------------------------------------------------------------------------
    | Default View
    |--------------------------------------------------------------------------
    |
    | This option controls the default view used to render Markdown content.
    | If the view doesn't exist, the content will be rendered without a layout.
    |
    */
    'default_view' => 'page',

    /*
    |--------------------------------------------------------------------------
    | Site Defaults
    |--------------------------------------------------------------------------
    |
    | Front matter every page inherits (SEO, social, contact data). An array, or a
    | function from the page's path to an array; use FolioMarkdown::siteDefaultsUsing()
    | for the function form when you cache config. The page's own front matter and the
    | matched route's data win over these. An empty value (`title:`) falls through.
    |
    */
    'site_defaults' => null,

    /*
    |--------------------------------------------------------------------------
    | Response Settings
    |--------------------------------------------------------------------------
    |
    | These options control the HTTP response settings for rendered Markdown.
    |
    */
    'response' => [
        'content_type' => 'text/html',
        'status_code' => 200,
    ],

    /*
    |--------------------------------------------------------------------------
    | Markdown Rendering
    |--------------------------------------------------------------------------
    |
    | These options control how Markdown is rendered to HTML.
    |
    */
    'markdown' => [
        /*
        |--------------------------------------------------------------------------
        | Renderer
        |--------------------------------------------------------------------------
        |
        | The renderer to use for converting Markdown to HTML.
        | By default, it uses Spatie's Laravel Markdown renderer.
        |
        */
        'renderer' => MarkdownRenderer::class,

        /*
        |--------------------------------------------------------------------------
        | Theme
        |--------------------------------------------------------------------------
        |
        | The theme to use for syntax highlighting in code blocks.
        | Available themes: default, dark, github, etc.
        |
        */
        'theme' => 'github-dark-high-contrast',

        /*
        |--------------------------------------------------------------------------
        | Options
        |--------------------------------------------------------------------------
        |
        | Additional options for the Markdown renderer.
        |
        */
        'options' => [
            'highlight' => true,
            'anchors' => true,
            'table_of_contents' => false,
            'github_flavored' => true,
            'max_nesting_level' => 10,
        ],

        /*
        |--------------------------------------------------------------------------
        | Extensions
        |--------------------------------------------------------------------------
        |
        | The extensions to use with the Markdown renderer.
        | These should implement the League\CommonMark\Extension\ExtensionInterface.
        |
        */
        'extensions' => [
            AssetHandlingExtension::class,
            BladeRendererExtension::class,
            BladeComponentExtension::class,
            MoofMarkdownWrappersRendererExtension::class,
            QuickQuestionMarkDownRendererExtension::class,
            TabsMarkDownRendererExtension::class,
            StripeSubscriptionsMarkdownDownRendererExtension::class,
        ],
    ],
];
