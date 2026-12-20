<?php

namespace Moof\FolioMarkdown\Markdown;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\ExtensionInterface;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;

class MoofMarkdownWrappersRendererExtension implements ExtensionInterface
{
    public Node $node;

    private int $count = 0;

    public array $rendered = [];

    private HtmlInline|HtmlBlock $replacement;

    protected Environment|EnvironmentBuilderInterface $environment;

    private array $tabs;

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment->addEventListener(
            DocumentParsedEvent::class, [$this, 'onDocumentParsed'], 100
        );

        $this->environment = $environment;
    }

    public function onDocumentParsed(DocumentParsedEvent $event)
    {
        // Loop over the document
        foreach ($event->getDocument()->iterator() as $node) {

            /* @var \League\CommonMark\Node\Node $this ->>node */

            // If the node is not a heading continue to the next node
            if (! $this->isHeadingNode($node)) {
                // continue;
            }
            if (! $this->isTextNode($node)) {
                continue;
            }

            // If the heading is not level 4 (####) (h4) continue to the next node
            //            if ($node->getLevel() != 4) {
            //                //continue;
            //            }

            $string = substr($node->getLiteral(), 0, 56);  // get the first 56 characters of the string

            // If the heading does not contain the text `Question -` continue to the next node
            if (! in_array($string, [
                '@prose',
                '@endProse',
                '@heroshout',
                '@endHeroshout',
                '@sectionMastHead',
                '@sectionMastHeadEnd',
                '@tabs',
                '@endTabs',
                '@tabPanel',
                '@endTabPanel',
                '@nextPanel',
            ])) {
                continue;
            }

            // ray('caught', $string);

            $this->replacement = match ($string) {
                // Create a new HTML block
                '@stripeSubscriptions' => new HtmlBlock(HtmlBlock::TYPE_6_BLOCK_ELEMENT),
                // Create a new HTML inline element?
                default => new HtmlInline,

            };

            match ($string) {
                '@tabs' => $this->collectTabs($node),
                '@tabsOLD' => $this->replacement->setLiteral('<x-tabs><x-slot:nav>'),
                '@endTabs' => $this->replacement->setLiteral('</x-tab-panel></x-tabs>'),
                '@tabNav' => $this->replacement->setLiteral('<x-slot:nav>'),
                '@endTabNav' => $this->replacement->setLiteral('</x-slot>'),
                '@tabPanel' => $this->replacement->setLiteral('<x-tab-panel>'),
                '@endTabPanel' => $this->replacement->setLiteral('</x-tab-panel>'),
                '@nextPanel' => $this->replacement->setLiteral('</x-tab-panel><x-tab-panel>'),
                '@prose' => $this->replacement->setLiteral('<x-homepage-prose-wrapper :meta="$meta">'),
                '@endProse' => $this->replacement->setLiteral('</x-homepage-prose-wrapper>'),
                '@heroshout' => $this->replacement->setLiteral('<x-heroshout-wrapper :meta="$meta">'),
                '@endHeroshout' => $this->replacement->setLiteral('</x-heroshout-wrapper>'),
                '@sectionMastHead' => $this->replacement->setLiteral('@section(\'mast-head\')'),
                '@sectionMastHeadEnd' => $this->replacement->setLiteral('@endsection'),
                default => $this->replacement->setLiteral(''),
            };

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
            // $jsonArrayOfAnswers = str_replace('"', '\'', json_encode($potentialAnswers));

            // Create a new HTML block

            // Add the blade/livewire code to generate a poll

            match ($string) {
                // '@tabs' => $node->replaceWith($this->node),
                default => $node->replaceWith($this->replacement),
            }; // Replace the original h4 with the component above

        }
    }

    protected function collectTabs(mixed $node)
    {
        // $replacement->setLiteral('<x-tabs><x-slot:nav>');

        // Add a button whilst testing…
        // $this->tabs[] = '<x-tab-button :count="6">666</x-tab-button>';

        //        if ($this->isLinkNode($node->next()->next())) {
        //            $this->tabs[] = '<x-tab-button :count="6">dave</x-tab-button>';
        //        }
        //        foreach ($node->next()->children() as $potentialTab) {
        //            ray('child',$potentialTab)->purple();
        //        }
        $this->node = $node->next()->next();
        while ($this->addTabLink()) {
            // $this->tabs[] = '<x-tab-button :count="6">dave</x-tab-button>';
            $this->count++;
        }
        // $replacement->setLiteral('</x-slot>');

        // We need to keep checking the next node until we find the end of the tabs
        $this->tabs[] = '</x-slot>';

        $this->replacement->setLiteral('<x-tabs><x-slot:nav>'.implode('', $this->tabs));
    }

    protected function isHeadingNode(mixed $node)
    {
        return $node instanceof Heading;
    }

    protected function isTextNode(mixed $node)
    {
        return $node instanceof Text;
    }

    protected function isLinkNode(mixed $node)
    {
        return $node instanceof Link;
    }

    protected function addTabLink()
    {
        if ($this->node instanceof Link) {
            $this->tabs[] = "<x-tab-button count='".$this->node->getUrl()."'>{$this->node->firstChild()->getLiteral()}</x-tab-button>";
            if ($this->node->next() && $this->node->next()->next()) {

                $nextNode = $this->node->next()->next();
                $this->node->detach();
                $this->node = $nextNode;

                return true;
            } else {
                $this->node->detach();

                return false;
            }
        }

        return false;
    }
}
