<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Moof\FolioMarkdown\Caching\MarkdownCache;
use Moof\FolioMarkdown\FolioMarkdownManager;
use Moof\FolioMarkdown\Parsing\FrontMatterParser;
use Moof\FolioMarkdown\Rendering\MarkdownRenderer;
use Moof\FolioMarkdown\Support\PathUtils;

class CacheWarmCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'x-folio-markdown:cache-warm
                            {path? : The path to warm cache for (defaults to all registered paths)}
                            {--recursive : Recursively warm cache for subdirectories}
                            {--force : Force cache warming even if the cache is already warm}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Warm the cache for Moof Folio Markdown files';

    /**
     * The filesystem instance.
     */
    protected Filesystem $filesystem;

    /**
     * The markdown renderer instance.
     */
    protected MarkdownRenderer $renderer;

    /**
     * The markdown cache instance.
     */
    protected MarkdownCache $cache;

    /**
     * The front matter parser instance.
     */
    protected FrontMatterParser $frontMatterParser;

    /**
     * The FolioMarkdownManager instance.
     */
    protected FolioMarkdownManager $manager;

    /**
     * The path utilities instance.
     */
    protected PathUtils $pathUtils;

    /**
     * Create a new command instance.
     */
    public function __construct(
        Filesystem $filesystem,
        MarkdownRenderer $renderer,
        MarkdownCache $cache,
        FrontMatterParser $frontMatterParser,
        FolioMarkdownManager $manager,
        PathUtils $pathUtils
    ) {
        parent::__construct();

        $this->filesystem = $filesystem;
        $this->renderer = $renderer;
        $this->cache = $cache;
        $this->frontMatterParser = $frontMatterParser;
        $this->manager = $manager;
        $this->pathUtils = $pathUtils;
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->cache->setEnabled(config('folio-markdown.cache.enabled'));

        // Check if caching is enabled
        if (! $this->cache->isEnabled()) {
            $this->error('Caching is disabled. Enable caching in the configuration to use this command.');
            $this->info('You can enable caching by setting "cache.enabled" to true in config/folio-markdown.php');
            $this->info('Or by setting the FOLIO_MARKDOWN_CACHE_ENABLED=true in your .env file');

            return Command::FAILURE;
        }

        // Get the path to warm cache for
        $path = $this->argument('path');
        $recursive = $this->option('recursive');
        $force = $this->option('force');

        // If no path is provided, use all registered paths
        if ($path === null) {
            $paths = $this->manager->paths();

            if (empty($paths)) {
                $this->error('No paths registered. Register paths using FolioMarkdown::route() before warming the cache.');

                return Command::FAILURE;
            }

            $this->info('Warming cache for all registered paths...');

            $totalWarmed = 0;
            foreach ($paths as $registeredPath) {
                $warmed = $this->warmCacheForPath($registeredPath, $recursive, $force);
                $totalWarmed += $warmed;
            }

            $this->info("Cache warming completed. Warmed cache for {$totalWarmed} files.");

            return Command::SUCCESS;
        }

        // Validate the provided path
        if (! $this->pathUtils->validatePath($path)) {
            $this->error("The path [{$path}] does not exist or is not accessible.");

            // Check if it might be a relative path issue
            $absolutePath = $this->pathUtils->getAbsolutePath($path);
            if ($absolutePath !== $path && $this->pathUtils->validatePath($absolutePath)) {
                $this->info('Did you mean to use the absolute path? Try:');
                $this->line("  php artisan x-folio-markdown:cache-warm {$absolutePath}".($recursive ? ' --recursive' : '').($force ? ' --force' : ''));
            } else {
                $this->info('Please provide a valid path to a directory or file containing Markdown content.');
                $this->info('You can use either a relative path (relative to the application base path) or an absolute path.');
            }

            return Command::FAILURE;
        }

        // Warm cache for the provided path
        $this->info("Warming cache for path: {$path}");
        $warmed = $this->warmCacheForPath($path, $recursive, $force);

        $this->info("Cache warming completed. Warmed cache for {$warmed} files.");

        return Command::SUCCESS;
    }

    /**
     * Warm the cache for a specific path.
     *
     * @param  string  $path  The path to warm cache for
     * @param  bool  $recursive  Whether to recursively warm cache for subdirectories
     * @param  bool  $force  Whether to force cache warming even if the cache is already warm
     * @return int The number of files warmed
     */
    protected function warmCacheForPath(string $path, bool $recursive, bool $force): int
    {
        $warmed = 0;

        // Normalize the path
        $path = $this->pathUtils->normalizePath($path);

        // If the path is a directory, warm cache for all markdown files in it
        if ($this->filesystem->isDirectory($path)) {
            $pattern = $recursive ? '**/*.{md,blade.md}' : '*.{md,blade.md}';
            $files = $this->filesystem->glob($path.'/'.$pattern, GLOB_BRACE);

            if (empty($files)) {
                $this->warn("No Markdown files found in directory: {$path}");
                $this->info('Make sure the directory contains files with .md or .blade.md extensions.');
                if (! $recursive) {
                    $this->info('You can use the --recursive option to search in subdirectories.');
                }

                return 0;
            }

            $this->info('Found '.count($files).' Markdown files to process.');
            $this->output->progressStart(count($files));

            $errors = [];
            foreach ($files as $file) {
                try {
                    if ($this->warmCacheForFile($file, $force)) {
                        $warmed++;
                    }
                } catch (\Throwable $e) {
                    $errors[] = "Error processing file {$file}: ".$e->getMessage();
                    Log::error('Error warming cache for file: '.$e->getMessage(), [
                        'exception' => $e,
                        'file' => $file,
                        'trace' => $e->getTraceAsString(),
                    ]);
                }

                $this->output->progressAdvance();
            }

            $this->output->progressFinish();

            // Report any errors after the progress bar is finished
            if (! empty($errors)) {
                $this->newLine();
                $this->warn('Encountered '.count($errors).' errors while warming cache:');
                foreach ($errors as $error) {
                    $this->line('  - '.$error);
                }
                $this->info('Check the Laravel log for more details.');
            }
        }
        // If the path is a file, warm cache for it
        elseif ($this->filesystem->isFile($path) && $this->isMarkdownFile($path)) {
            try {
                if ($this->warmCacheForFile($path, $force)) {
                    $warmed++;
                    $this->info("Successfully warmed cache for file: {$path}");
                } else {
                    $this->info("Cache already warm for file: {$path}");
                    $this->line('Use --force to re-warm the cache for this file.');
                }
            } catch (\Throwable $e) {
                $this->error("Error warming cache for file {$path}: ".$e->getMessage());
                Log::error('Error warming cache for file: '.$e->getMessage(), [
                    'exception' => $e,
                    'file' => $path,
                    'trace' => $e->getTraceAsString(),
                ]);
            }
        } elseif ($this->filesystem->isFile($path) && ! $this->isMarkdownFile($path)) {
            $this->warn("The file {$path} is not a Markdown file.");
            $this->info('Only files with .md or .blade.md extensions are supported.');
        }

        return $warmed;
    }

    /**
     * Warm the cache for a specific file.
     *
     * @param  string  $file  The file to warm cache for
     * @param  bool  $force  Whether to force cache warming even if the cache is already warm
     * @return bool True if the cache was warmed, false otherwise
     *
     * @throws \Exception If an error occurs during cache warming
     */
    protected function warmCacheForFile(string $file, bool $force): bool
    {
        // Normalize the file path
        $file = $this->pathUtils->normalizePath($file);

        // Validate the file
        if (! $this->pathUtils->validatePath($file)) {
            throw new \InvalidArgumentException("File does not exist or is not accessible: {$file}");
        }

        try {
            // Generate the cache key for this file
            $content = $this->filesystem->get($file);

            // Check if the file is empty
            if (empty(trim($content))) {
                throw new \InvalidArgumentException("File is empty: {$file}");
            }

            $cacheKey = $this->cache->generateKey($file, $content);

            // Check if the cache is already warm
            if (! $force && $this->cache->has($cacheKey)) {
                return false;
            }

            // Parse the front matter
            try {
                $document = $this->frontMatterParser->parseContent($content);
            } catch (\Throwable $e) {
                throw new \RuntimeException("Error parsing front matter in file {$file}: ".$e->getMessage(), 0, $e);
            }

            // Render the markdown and store it in the cache
            try {
                $renderedContent = $this->renderer->render($document->body(), $file);
            } catch (\Throwable $e) {
                throw new \RuntimeException("Error rendering markdown in file {$file}: ".$e->getMessage(), 0, $e);
            }

            // Explicitly store the rendered content in the cache
            try {
                $this->cache->put($cacheKey, $renderedContent);
            } catch (\Throwable $e) {
                throw new \RuntimeException("Error storing rendered content in cache for file {$file}: ".$e->getMessage(), 0, $e);
            }

            return true;
        } catch (\Throwable $e) {
            // Log the error with detailed information
            Log::error('Error warming cache for file: '.$e->getMessage(), [
                'exception' => $e,
                'file' => $file,
                'trace' => $e->getTraceAsString(),
            ]);

            // Re-throw the exception to be handled by the caller
            throw $e;
        }
    }

    /**
     * Check if a file is a markdown file.
     *
     * @param  string  $file  The file to check
     * @return bool True if the file is a markdown file, false otherwise
     */
    protected function isMarkdownFile(string $file): bool
    {
        // Normalize the file path
        $file = $this->pathUtils->normalizePath($file);

        $extension = pathinfo($file, PATHINFO_EXTENSION);

        return in_array($extension, ['md']) ||
               (str_ends_with($file, '.blade.md'));
    }
}
