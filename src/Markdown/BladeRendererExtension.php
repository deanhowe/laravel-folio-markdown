<?php

namespace Moof\FolioMarkdown\Markdown;

use Illuminate\Support\Facades\Blade;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Event\DocumentRenderedEvent;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\IndentedCode;
use League\CommonMark\Extension\CommonMark\Node\Inline\Code as InlineCode;
use League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use League\CommonMark\Extension\Embed\Embed;
use League\CommonMark\Extension\ExtensionInterface;
use League\CommonMark\Output\RenderedContent;
use League\CommonMark\Renderer\HtmlRenderer;
use Moof\FolioMarkdown\Rendering\ShikiBatch;
use Spatie\CommonMarkShikiHighlighter\Renderers\FencedCodeRenderer;
use Str;

class BladeRendererExtension implements ExtensionInterface
{
    public array $rendered = [];

    protected Environment|EnvironmentBuilderInterface $environment;

    public function __construct(private readonly ?string $highlightTheme = null) {}

    public function register(EnvironmentBuilderInterface $environment): void
    {
        // A reused renderer may register this instance again. A second Blade pass
        // would compile the code examples restored at the end of the first pass.
        if (isset($this->environment) && $this->environment === $environment) {
            return;
        }

        $environment->addEventListener(
            DocumentParsedEvent::class, [$this, 'onDocumentParsed'], -10
        );

        $environment->addEventListener(
            DocumentRenderedEvent::class, [$this, 'onDocumentRendered'], 10
        );

        $this->environment = $environment;
    }

    public function onDocumentParsed(DocumentParsedEvent $event)
    {
        $renderer = new HtmlRenderer($this->environment);
        $theme = $this->batchTheme();
        $fences = [];
        foreach ($event->getDocument()->iterator() as $node) {

            // Is this inline code, fenced code, indented code or an embed?
            if (! $this->isCodeNode($node)) {
                continue;
            }

            // Generate a UUID
            $id = Str::uuid()->toString();

            $replacement = $this->isInlineCodeNode($node) ? new HtmlInline : new HtmlBlock(HtmlBlock::TYPE_6_BLOCK_ELEMENT);

            $replacement->setLiteral("[[replacement:$id]]");

            $node->replaceWith($replacement);

            if ($node instanceof FencedCode && $theme !== null) {
                $fences[$id] = $node;
            } else {
                $this->rendered[$id] = $renderer->renderNodes([$node]);
            }
        }

        if ($theme === null || $fences === []) {
            return;
        }

        $highlighted = ShikiBatch::highlight($fences, $theme);
        foreach ($fences as $id => $node) {
            $this->rendered[$id] = $highlighted[$id] ?? $renderer->renderNodes([$node]);
        }
    }

    private function batchTheme(): ?string
    {
        // Respect disabled highlighting and any renderer with higher priority.
        foreach ($this->environment->getRenderersForClass(FencedCode::class) as $first) {
            return $first::class === FencedCodeRenderer::class ? $this->highlightTheme : null;
        }

        return null;
    }

    public function onDocumentRendered(DocumentRenderedEvent $event)
    {
        // Code nodes are still hidden. Escape any PHP outside them before Blade runs.
        $content = str_replace(['<?', '?>'], ['&lt;?', '?&gt;'], $event->getOutput()->getContent());
        $content = Blade::render($content);

        $search = [];
        $replace = [];

        foreach ($this->rendered as $id => $rendered) {
            // The purifier removes whitespace-only spans. Unwrap Shiki's space
            // tokens so words and indentation survive without allowing extra HTML.
            if (str_starts_with($rendered, '<pre class="shiki')) {
                $rendered = preg_replace('~<span style="[^"]*">([ \t]+)</span>~', '$1', $rendered);
            }

            $search[] = "<p>[[replacement:$id]]</p>";
            $replace[] = $rendered;

            $search[] = "[[replacement:$id]]";
            $replace[] = $rendered;
        }

        $this->rendered = [];
        $content = str_replace($search, $replace, $content);

        $event->replaceOutput(
            new RenderedContent(
                $event->getOutput()->getDocument(), $content
            )
        );

        //        dd($this->rendered);
    }

    protected function isCodeNode(mixed $node)
    {
        return $node instanceof FencedCode
            || $node instanceof IndentedCode
            || $node instanceof InlineCode
            || $node instanceof Embed;
    }

    protected function isInlineCodeNode(mixed $node)
    {
        return $node instanceof InlineCode;
    }
}
