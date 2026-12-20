<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Rendering;

use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;

/**
 * Adapter that wraps a callable to implement NodeRendererInterface.
 */
class CallableNodeRendererAdapter implements NodeRendererInterface
{
    /**
     * The callable to wrap.
     *
     * @var callable
     */
    protected $callable;

    /**
     * Create a new CallableNodeRendererAdapter instance.
     *
     * @param  callable  $callable  The callable to wrap
     */
    public function __construct(callable $callable)
    {
        $this->callable = $callable;
    }

    /**
     * Render the node.
     *
     * @param  Node  $node  The node to render
     * @param  ChildNodeRendererInterface  $childRenderer  The child node renderer
     * @return string|null The rendered output
     */
    public function render(Node $node, ChildNodeRendererInterface $childRenderer): ?string
    {
        return call_user_func($this->callable, $node, $childRenderer);
    }
}
