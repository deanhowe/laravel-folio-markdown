<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Markdown;

use Illuminate\Support\Facades\Blade;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\ExtensionInterface;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Text;

/**
 * Extension for using Blade components in Markdown content.
 *
 * This extension allows using Blade components in Markdown with a special syntax:
 *
 * ::component-name{attr1=value1 attr2=value2}
 *   Content for the component slot
 * ::end
 */
class BladeComponentExtension implements ExtensionInterface
{
    /**
     * Register the extension with the environment.
     *
     * @param  EnvironmentBuilderInterface  $environment  The environment to register with
     */
    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment->addEventListener(
            DocumentParsedEvent::class,
            [$this, 'onDocumentParsed'],
            10
        );
    }

    /**
     * Process the document after it's been parsed.
     *
     * @param  DocumentParsedEvent  $event  The document parsed event
     */
    public function onDocumentParsed(DocumentParsedEvent $event): void
    {
        $document = $event->getDocument();
        $walker = $document->walker();

        while ($event = $walker->next()) {
            $node = $event->getNode();

            // Only process paragraph nodes that contain text
            if (! $event->isEntering() || ! ($node instanceof Paragraph)) {
                continue;
            }

            $this->processComponentSyntax($node);
        }
    }

    /**
     * Process component syntax in a paragraph node.
     *
     * @param  Paragraph  $paragraph  The paragraph node to process
     */
    protected function processComponentSyntax(Paragraph $paragraph): void
    {
        $firstChild = $paragraph->firstChild();

        // Skip if the paragraph doesn't start with a text node
        if (! ($firstChild instanceof Text)) {
            return;
        }

        $text = $firstChild->getLiteral();

        // Check if the text starts with the component syntax
        if (! preg_match('/^::([a-zA-Z0-9\-]+)(\{.*?\})?\s*$/m', $text, $matches)) {
            return;
        }

        $componentName = $matches[1];
        $attributes = isset($matches[2]) ? $this->parseAttributes($matches[2]) : '';

        // Find the end marker
        $endMarker = '::end';
        $content = '';
        $currentNode = $firstChild->next();
        $nodesToRemove = [];

        while ($currentNode !== null) {
            if ($currentNode instanceof Text && trim($currentNode->getLiteral()) === $endMarker) {
                $nodesToRemove[] = $currentNode;
                break;
            }

            // Collect content between the component start and end
            if ($currentNode instanceof Text) {
                $content .= $currentNode->getLiteral();
            }

            $nodesToRemove[] = $currentNode;
            $currentNode = $currentNode->next();
        }

        // Remove the first child (component start) and all nodes up to the end marker
        $firstChild->detach();
        foreach ($nodesToRemove as $node) {
            $node->detach();
        }

        // Create the Blade component syntax
        $bladeComponent = "<x-{$componentName}{$attributes}>{$content}</x-{$componentName}>";

        // Replace the paragraph with an HTML block containing the Blade component
        $htmlBlock = new HtmlBlock(HtmlBlock::TYPE_6_BLOCK_ELEMENT);
        $htmlBlock->setLiteral($bladeComponent);
        $paragraph->replaceWith($htmlBlock);
    }

    /**
     * Parse component attributes from the syntax.
     *
     * @param  string  $attributesString  The attributes string from the syntax
     * @return string The formatted attributes string
     */
    protected function parseAttributes(string $attributesString): string
    {
        // Remove the curly braces
        $attributesString = trim($attributesString, '{}');

        if (empty($attributesString)) {
            return '';
        }

        // Split by spaces, but respect quoted values
        preg_match_all('/([a-zA-Z0-9\-_]+)=([^"\s]+|"[^"]*")/', $attributesString, $matches, PREG_SET_ORDER);

        $attributes = '';
        foreach ($matches as $match) {
            $name = $match[1];
            $value = $match[2];

            // If the value is not quoted, add quotes
            if ($value[0] !== '"') {
                $value = '"'.$value.'"';
            }

            $attributes .= " {$name}={$value}";
        }

        return $attributes;
    }
}
