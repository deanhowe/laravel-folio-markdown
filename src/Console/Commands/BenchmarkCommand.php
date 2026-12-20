<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Console\Commands;

use Illuminate\Console\Command;
use Moof\FolioMarkdown\Benchmarks\MarkdownRenderingBenchmark;

class BenchmarkCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'x-folio-markdown:benchmark
                            {--iterations=100 : Number of iterations to run for each benchmark}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Run benchmarks for Moof Folio Markdown';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $iterations = (int) $this->option('iterations');

        $this->info('Running Moof Folio Markdown benchmarks...');
        $this->info("Using {$iterations} iterations per benchmark");
        $this->newLine();

        // Guard in case the Benchmark class isn't available in consumer installs
        if (! class_exists(MarkdownRenderingBenchmark::class)) {
            $this->error('Benchmark suite is not available. Install dev dependencies for this package to run benchmarks.');

            return Command::FAILURE;
        }

        $benchmark = new MarkdownRenderingBenchmark;
        $benchmark->setIterations($iterations);

        $this->output->write($benchmark->runWithOutput());

        $this->newLine();
        $this->info('Benchmarks completed successfully.');

        return Command::SUCCESS;
    }
}
