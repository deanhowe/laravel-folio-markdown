<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Pipeline;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

trait FindsWildcardViews
{
    /**
     * Attempt to find a wildcard multi-segment view at the given directory.
     *
     * @param  string  $directory  The directory to search in
     * @return string|null The filename if found, null otherwise
     */
    protected function findWildcardMultiSegmentView(string $directory): ?string
    {
        return $this->findViewWith($directory, '[...', ']');
    }

    /**
     * Attempt to find a wildcard view at the given directory.
     *
     * @param  string  $directory  The directory to search in
     * @return string|null The filename if found, null otherwise
     */
    protected function findWildcardView(string $directory): ?string
    {
        return $this->findViewWith($directory, '[', ']');
    }

    /**
     * Attempt to find a wildcard view at the given directory with the given beginning and ending strings.
     *
     * @param  string  $directory  The directory to search in
     * @param  string  $startsWith  The string that the filename should start with
     * @param  string  $endsWith  The string that the filename should end with
     * @return string|null The filename if found, null otherwise
     */
    protected function findViewWith(string $directory, string $startsWith, string $endsWith): ?string
    {
        $files = (new Filesystem)->files($directory);

        return collect($files)->first(function (\SplFileInfo $file) use ($startsWith, $endsWith) {
            $filename = Str::of($file->getFilename());
            $fileExtension = false;

            foreach ($this->extensions as $extension) {
                if ($filename->endsWith($extension)) {
                    $fileExtension = $extension;
                    break;
                }
            }

            if (! $fileExtension) {
                return false;
            }

            $filename = $filename->before($fileExtension);

            return $filename->startsWith($startsWith) &&
                $filename->endsWith($endsWith);
        })?->getFilename();
    }
}
