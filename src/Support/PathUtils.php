<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Support;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;

/**
 * Utility class for handling paths consistently across the codebase.
 */
class PathUtils
{
    /**
     * The filesystem instance.
     */
    protected Filesystem $filesystem;

    /**
     * Create a new PathUtils instance.
     */
    public function __construct(Filesystem $filesystem)
    {
        $this->filesystem = $filesystem;
    }

    /**
     * Get the absolute path for a given path.
     * If the path is already absolute, it will be returned as is.
     * If the path is relative, it will be resolved relative to the base path.
     *
     * @param  string  $path  The path to resolve
     * @return string The absolute path
     */
    public function getAbsolutePath(string $path): string
    {
        // Check if the path is already absolute
        if ($this->isAbsolutePath($path)) {
            return $path;
        }

        // Resolve relative path against the base path
        return base_path($path);
    }

    /**
     * Check if a path is absolute.
     *
     * @param  string  $path  The path to check
     * @return bool True if the path is absolute, false otherwise
     */
    public function isAbsolutePath(string $path): bool
    {
        // Unix-like systems
        if (str_starts_with($path, '/')) {
            return true;
        }

        // Windows systems
        if (PHP_OS_FAMILY === 'Windows' && preg_match('/^[A-Z]:\\\\/i', $path)) {
            return true;
        }

        return false;
    }

    /**
     * Normalize a path by converting backslashes to forward slashes and removing trailing slashes.
     *
     * @param  string  $path  The path to normalize
     * @return string The normalized path
     */
    public function normalizePath(string $path): string
    {
        // Convert backslashes to forward slashes
        $path = str_replace('\\', '/', $path);

        // Remove trailing slashes
        return rtrim($path, '/');
    }

    /**
     * Validate that a path exists and is accessible.
     *
     * @param  string  $path  The path to validate
     * @param  bool  $shouldBeDirectory  Whether the path should be a directory
     * @return bool True if the path is valid, false otherwise
     */
    public function validatePath(string $path, bool $shouldBeDirectory = false): bool
    {
        try {
            // Check if the path exists
            if (! $this->filesystem->exists($path)) {
                return false;
            }

            // Check if the path is a directory (if required)
            if ($shouldBeDirectory && ! $this->filesystem->isDirectory($path)) {
                return false;
            }

            // Check if the path is readable
            if (! $this->filesystem->isReadable($path)) {
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::error('Error validating path: '.$e->getMessage(), [
                'exception' => $e,
                'path' => $path,
                'trace' => $e->getTraceAsString(),
            ]);

            return false;
        }
    }

    /**
     * Get the relative path from one path to another.
     *
     * @param  string  $from  The source path
     * @param  string  $to  The target path
     * @return string The relative path
     */
    public function getRelativePath(string $from, string $to): string
    {
        // Normalize paths
        $from = $this->normalizePath($from);
        $to = $this->normalizePath($to);

        // If the paths are the same, return an empty string
        if ($from === $to) {
            return '';
        }

        // Get the absolute paths
        $from = $this->getAbsolutePath($from);
        $to = $this->getAbsolutePath($to);

        // Split the paths into segments
        $fromParts = explode('/', $from);
        $toParts = explode('/', $to);

        // Find the common path
        $commonPath = [];
        $commonLength = 0;

        while (isset($fromParts[$commonLength]) && isset($toParts[$commonLength]) && $fromParts[$commonLength] === $toParts[$commonLength]) {
            $commonPath[] = $fromParts[$commonLength];
            $commonLength++;
        }

        // If there's no common path, return the absolute path
        if ($commonLength === 0) {
            return $to;
        }

        // Build the relative path
        $relativePath = str_repeat('../', count($fromParts) - $commonLength);
        $relativePath .= implode('/', array_slice($toParts, $commonLength));

        return $relativePath;
    }

    /**
     * Join path segments into a single path.
     *
     * @param  string  ...$segments  The path segments to join
     * @return string The joined path
     */
    public function joinPaths(string ...$segments): string
    {
        $normalized = [];

        foreach ($segments as $segment) {
            $normalized[] = $this->normalizePath($segment);
        }

        return implode('/', $normalized);
    }
}
