<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Parsing;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use Spatie\YamlFrontMatter\YamlFrontMatter;

/**
 * Class responsible for handling snippets in markdown files.
 */
class SnippetHandler
{
    /**
     * The filesystem instance.
     */
    protected Filesystem $filesystem;

    /**
     * Create a new SnippetHandler instance.
     *
     * @param  Filesystem  $filesystem  The filesystem instance
     */
    public function __construct(Filesystem $filesystem)
    {
        $this->filesystem = $filesystem;
    }

    /**
     * Load snippets from the snippets directory.
     *
     * @param  string  $path  The path to the markdown file
     * @return array<int, array<string, mixed>> The loaded snippets
     */
    public function loadSnippets(string $path): array
    {
        $snippets = [];
        $snippetsPath = Str::of($path)->replace(Str::of($path)->afterLast('/')->toString(), 'snippets')->toString();

        if (is_dir($snippetsPath)) {
            collect($this->filesystem->files($snippetsPath))
                ->each(function ($file) use (&$snippets) {
                    $matter = YamlFrontMatter::parse(file_get_contents($file->getPathname()))->matter();
                    $snippets[] = $matter;
                });
        }

        return $snippets;
    }
}
