<?php

namespace Moof\FolioMarkdown\Markdown;

use Giberti\EmojiExtension\Element;
use Giberti\EmojiExtension\Parser\EmojiParser;
use Giberti\EmojiExtension\Renderer;
use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Extension\ExtensionInterface;

class MoofEmojiExtension implements ExtensionInterface
{
    private array $alternateMapping = [
        ':smirk:' => ':smirking_face:',
        ':hmm:' => ':face_with_monocle:',
        ':sadface:' => ':disappointed_face:',
        ':sad_face:' => ':disappointed_face:',
        ':coffee:' => ':hot_beverage:',
        ':smile:' => ':grinning_face_with_smiling_eyes:',
    ];

    public function __construct(?array $alternateMapping = null)
    {

        if (is_array($alternateMapping)) {
            $this->alternateMapping = array_merge($alternateMapping, $this->alternateMapping);
        }

    }

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment->addInlineParser(new EmojiParser($this->alternateMapping), 0);
        $environment->addRenderer(Element\Span::class, new Renderer\Span, 0);
    }
}
