<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Rendering;

use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use Spatie\ShikiPhp\Shiki;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/** Share one Shiki startup across simple fences in one document. */
final class ShikiBatch
{
    /**
     * Missing results go through the original CommonMark renderer.
     *
     * @param  array<string, FencedCode>  $fences
     * @return array<string, string>
     */
    public static function highlight(array $fences, string $theme): array
    {
        $blocks = [];
        foreach ($fences as $id => $node) {
            $language = $node->getInfoWords()[0] ?: 'php';
            $code = $node->getLiteral();

            // Leave line highlights, diff markers and custom grammars to Spatie.
            if (! preg_match('/^[a-z0-9_-]+$/iD', $language) || preg_match('/^[+-] /m', $code)) {
                continue;
            }

            $blocks[$id] = [$language, $code];
        }

        if (count($blocks) < 2 || ! method_exists(Shiki::class, 'getWorkingDirPath')) {
            return [];
        }

        $directory = (new Shiki)->getWorkingDirPath();
        $node = (new ExecutableFinder)->find('node', null, ['/usr/local/bin', '/opt/homebrew/bin', getenv('HOME').'/n/bin']);
        if ($node === null || ! is_file($directory.'/renderer.js')) {
            return [];
        }

        try {
            $input = json_encode([$theme, $blocks], JSON_THROW_ON_ERROR);
            $process = new Process([$node, __DIR__.'/shiki-batch.cjs'], $directory, null, $input);
            $output = $process->mustRun()->getOutput();
            $results = json_decode($output, true, flags: JSON_THROW_ON_ERROR);

            return is_array($results) ? array_filter($results, 'is_string') : [];
        } catch (ExceptionInterface|\JsonException) {
            return [];
        }
    }
}
