<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Data\HTML\Meta;

use Moof\FolioMarkdown\Data\Mappers\KebabCaseMapper;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;

#[MapOutputName(KebabCaseMapper::class)]
#[MapInputName(KebabCaseMapper::class)]
class HeadMetaDataDTOData extends Data
{
    public string $title;

    public string $viewCss;

    public string $description;

    public array $classes;

    public string $relManifest = 'sitess.webmanifest';

    public array $rel;

    public string $shortlink;

    public array $article;

    public string $backLinkTitle;

    public string $backLinkUrl;

    public string $backLinkIcon;

    public string $forwardLinkTitle;

    public string $forwardLinkUrl;

    public string $forwardLinkIcon;

    public string $robots = 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';

    public string $mobileWebAppCapable = 'yes';

    public string $AppleMobileWebAppCapable = 'yes';

    public string $AppleMobileWebAppTitle;

    public array $og;

    public array $twitter;

    public string $twitterLink;

    public array $getInTouch;

    public string $msapplicationTileColor = '#ffffff';

    public string $msapplicationTileImage = '/mstile-144x144.png';

    public string $themeColor = 'transparent';

    public string $githubSponsorLink = 'https://github.com/sponsors/deanhowe';

    public StripeMetaDataDTOData $stripe;

    public array $gallery;

    public array $articles;

    public array $snippets;

    public string $calLink;

    public function __construct(
        //
    ) {}
}
