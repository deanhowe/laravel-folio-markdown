<?php

namespace Moof\FolioMarkdown\Data\HTML\Meta;

use App\Data\HTML\Meta\StripeSubscriptionPackageMetaDataDTOData;
use Moof\FolioMarkdown\Data\Mappers\KebabCaseMapper;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;

class StripeMetaDataDTOData extends Data
{
    /** @var StripeSubscriptionPackageMetaDataDTOData[] */
    public array $packages;

    #[MapOutputName(KebabCaseMapper::class)]
    #[MapInputName(KebabCaseMapper::class)]
    public string $packagesStrapLine;

    #[MapOutputName(KebabCaseMapper::class)]
    #[MapInputName(KebabCaseMapper::class)]
    public string $packagesCallToAction;

    public function __construct(
        //
    ) {}
}
