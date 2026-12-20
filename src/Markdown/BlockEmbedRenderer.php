<?php

namespace Moof\FolioMarkdown\Markdown;

use League\CommonMark\Extension\Embed\EmbedRenderer;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;

class BlockEmbedRenderer implements NodeRendererInterface
{
    private NodeRendererInterface $inner;

    private string $tag;

    /** @var array<string, string|string[]|bool> */
    private array $attributes;

    private bool $selfClosing;

    public function __construct()
    {
        $this->inner = new EmbedRenderer;
        $this->tag = 'div';
        $this->attributes = ['class' => 'embedded-content h-128 overflow-y-auto px-2 mb-6'];
        $this->selfClosing = false;

    }

    /**
     * {@inheritDoc}
     */
    public function render(Node $node, ChildNodeRendererInterface $childRenderer)
    {
        return new HtmlElement($this->tag, $this->attributes, $this->inner->render($node, $childRenderer), $this->selfClosing);
    }
}
