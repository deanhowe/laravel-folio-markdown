<?php

namespace Moof\FolioMarkdown\Markdown;

use Embed\Embed as EmbedLib;
use League\CommonMark\Exception\MissingDependencyException;
use League\CommonMark\Extension\Embed\Embed;
use League\CommonMark\Extension\Embed\EmbedAdapterInterface;

class MoofOscaroteroEmbedAdapter implements EmbedAdapterInterface
{
    private EmbedLib $embedLib;

    public function __construct(?EmbedLib $embed = null)
    {
        if ($embed === null) {
            if (! \class_exists(EmbedLib::class)) {
                throw new MissingDependencyException('The embed/embed package is not installed. Please install it with Composer to use this adapter.');
            }

            $embed = new EmbedLib;
        }

        $embed->setSettings([
            'oembed:query_parameters' => [
                'maxwidth' => 650,
                'maxheight' => 600,
            ],
            // 'twitch:parent' => 'example.com',
            // 'facebook:token' => '1234|5678',
            // 'instagram:token' => '1234|5678',
            // 'twitter:token' => 'asdf',
        ]);

        $this->embedLib = $embed;
    }

    /**
     * {@inheritDoc}
     */
    public function updateEmbeds(array $embeds): void
    {
        $extractors = $this->embedLib->getMulti(...\array_map(static fn (Embed $embed) => $embed->getUrl(), $embeds));
        foreach ($extractors as $i => $extractor) {
            if ($extractor->code !== null) {
                // $embeds[$i]->setEmbedCode('DEAN');
                $embeds[$i]->setEmbedCode($extractor->code->html);
            }
        }
    }
}
