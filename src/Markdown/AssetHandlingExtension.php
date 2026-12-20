<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Markdown;

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\ExtensionInterface;
use League\CommonMark\Node\Inline\Text;
use Moof\FolioMarkdown\Assets\AssetManager;

/**
 * Extension for handling assets in markdown content.
 */
class AssetHandlingExtension implements ExtensionInterface
{
    /**
     * The asset manager instance.
     */
    protected AssetManager $assetManager;

    /**
     * The path to the markdown file being processed.
     */
    protected ?string $markdownPath = null;

    /**
     * Create a new AssetHandlingExtension instance.
     *
     * @param  AssetManager|null  $assetManager  The asset manager instance
     */
    public function __construct(?AssetManager $assetManager = null)
    {
        $this->assetManager = $assetManager ?? new AssetManager;
    }

    /**
     * Set the path to the markdown file being processed.
     *
     * @param  string  $path  The path to the markdown file
     */
    public function setMarkdownPath(string $path): self
    {
        $this->markdownPath = $path;

        return $this;
    }

    /**
     * Register the extension with the environment.
     *
     * @param  EnvironmentBuilderInterface  $environment  The environment builder
     */
    public function register(EnvironmentBuilderInterface $environment): void
    {
        // Register the event listener for processing assets
        $environment->addEventListener(
            DocumentParsedEvent::class,
            [$this, 'onDocumentParsed'],
            -50 // Run before other extensions
        );
    }

    /**
     * Process the document to handle assets.
     *
     * @param  DocumentParsedEvent  $event  The document parsed event
     */
    public function onDocumentParsed(DocumentParsedEvent $event): void
    {
        // Skip processing if asset handling is disabled or no markdown path is set
        if (! $this->assetManager->isEnabled() || $this->markdownPath === null) {
            return;
        }

        // Process all nodes in the document
        foreach ($event->getDocument()->iterator() as $node) {
            // Process images
            if ($node instanceof Image) {
                $this->processImageNode($node);
            }
            // Process links that might be media or documents
            elseif ($node instanceof Link) {
                $this->processLinkNode($node);
            }
        }
    }

    /**
     * Process an image node.
     *
     * @param  Image  $node  The image node
     */
    protected function processImageNode(Image $node): void
    {
        $url = $node->getUrl();
        $title = $node->getTitle();
        $alt = '';

        // Extract alt text from the image node
        foreach ($node->children() as $child) {
            if ($child instanceof Text) {
                $alt .= $child->getLiteral();
            }
        }

        // Prepare attributes for the image
        $attributes = [
            'alt' => $alt,
        ];

        if ($title) {
            $attributes['title'] = $title;
        }

        // Process the image asset
        $assetData = $this->assetManager->processAsset($url, $this->markdownPath, $attributes);

        // Update the image node with the processed URL
        $node->setUrl($assetData['url']);

        // Add additional attributes to the node
        foreach ($assetData['attributes'] as $key => $value) {
            if ($key !== 'alt' && $key !== 'title') {
                $node->data->set("attributes.$key", $value);
            }
        }
    }

    /**
     * Process a link node that might be a media or document.
     *
     * @param  Link  $node  The link node
     */
    protected function processLinkNode(Link $node): void
    {
        $url = $node->getUrl();
        $title = $node->getTitle();
        $text = '';

        // Extract text from the link node
        foreach ($node->children() as $child) {
            if ($child instanceof Text) {
                $text .= $child->getLiteral();
            }
        }

        // Skip processing if the URL is a regular link (not a media or document)
        $assetType = $this->assetManager->getAssetType($url);
        if ($assetType === null || $assetType === 'image') {
            return;
        }

        // Prepare attributes for the asset
        $attributes = [
            'title' => $title ?: $text,
        ];

        // Process the asset
        $assetData = $this->assetManager->processAsset($url, $this->markdownPath, $attributes);

        // Update the link node with the processed URL
        $node->setUrl($assetData['url']);

        // For video and audio assets, replace the link with the appropriate HTML
        if ($assetType === 'video' || $assetType === 'audio') {
            // Generate HTML for the asset
            $html = $this->assetManager->generateAssetHtml($assetData);

            // Replace the link node with an HTML node
            $htmlNode = new HtmlInline($html);
            $node->replaceWith($htmlNode);
        } else {
            // For other asset types, just update the link attributes
            foreach ($assetData['attributes'] as $key => $value) {
                if ($key !== 'title') {
                    $node->data->set("attributes.$key", $value);
                }
            }
        }
    }
}
