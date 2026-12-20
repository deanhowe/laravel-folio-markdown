<?php

namespace Moof\FolioMarkdown\Markdown;

use League\CommonMark\Extension\Mention\Generator\MentionGeneratorInterface;
use League\CommonMark\Extension\Mention\Mention;
use League\CommonMark\Node\Inline\AbstractInline;

class TwitterMentionGenerator implements MentionGeneratorInterface
{
    public function generateMention(Mention $mention): ?AbstractInline
    {
        $handle = str_replace(' on GitHub', '', $mention->getIdentifier());
        $mention->setUrl(\sprintf('https://twitter.com/%s', $handle));
        $mention->setLabel('@'.$handle);
        $mention->setTitle(\sprintf('View profile for @%s on GitHub', $handle));

        return $mention;
    }
}
