<?php

namespace Moof\FolioMarkdown\Markdown;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\ExtensionInterface;
use League\CommonMark\Node\Inline\Text;

class TabsMarkDownRendererExtension implements ExtensionInterface
{
    public array $rendered = [];

    protected Environment|EnvironmentBuilderInterface $environment;

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment->addEventListener(
            DocumentParsedEvent::class, [$this, 'onDocumentParsed'], -10
        );

        $this->environment = $environment;
    }

    public function onDocumentParsed(DocumentParsedEvent $event)
    {
        // Loop over the document
        foreach ($event->getDocument()->iterator() as $node) {

            /* @var \League\CommonMark\Node\Node $node */

            // If the node is not a heading continue to the next node
            if (! $this->isHeadingNode($node)) {
                continue;
            }

            // If the heading is not level 4 (####) (h4) continue to the next node
            if ($node->getLevel() != 6) {
                continue;
            }
            $q = $node->firstChild()->getLiteral();

            //
            //            // If the heading does not contain the text `Question -` continue to the next node
            //            if (!str_contains($q, '@')) {
            // //                continue;
            //            }

            $potentialAnswers = [];

            //            foreach ($node->next()->children() as $potentialAnswer) {
            //
            //                // if not a text node continue to the next node
            //                if (!$this->isTextNode($potentialAnswer)) {
            //                    continue;
            //                }
            //                /* @var Text $potentialAnswer */
            //
            //                // @TODO Check that the text is a question and expand the ( ), (•), (x) matches?
            //                // Strip the questions of formatting, create HTML entities of odd characters and add it to the $potentialAnswers array
            //                $potentialAnswers[] = htmlentities(str_replace('( ) ', '', $potentialAnswer->getLiteral()), ENT_QUOTES);
            //
            //                //remove the answer $node
            //                $potentialAnswer->detach();
            //            }

            // Convert the answers array into a json string swapping double quotes for single quotes
            $jsonArrayOfAnswers = str_replace('"', '\'', json_encode($potentialAnswers));

            // Create a new HTML block
            $replacement = new HtmlBlock(HtmlBlock::TYPE_6_BLOCK_ELEMENT);

            // Add the blade/livewire code to generate a poll
            $replacement->setLiteral('<x-tab-button :count="6">'.$q.'</x-tab-button>');

            // Replace the original h4 with the component above
            $node->replaceWith($replacement);
        }
    }

    protected function isHeadingNode(mixed $node)
    {
        return $node instanceof Heading;
    }

    protected function isTextNode(mixed $node)
    {
        return $node instanceof Text;
    }
}
