<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Security;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Class responsible for protecting against path traversal attacks.
 */
class PathTraversalProtector
{
    /**
     * The configuration for path traversal protection.
     *
     * @var array<string, mixed>
     */
    protected array $config;

    /**
     * Create a new path traversal protector instance.
     */
    public function __construct()
    {
        $this->config = config('folio-markdown.security.path_traversal', []);
    }

    /**
     * Validate a file path to prevent path traversal attacks.
     *
     * @param  string  $path  The file path to validate
     * @param  array<int, string>|null  $allowedPaths  The allowed base paths, or null to use the configured paths
     * @return bool True if the path is valid, false otherwise
     */
    public function isValidPath(string $path, ?array $allowedPaths = null): bool
    {
        // If path traversal protection is disabled, return true
        if (! ($this->config['enabled'] ?? true)) {
            return true;
        }

        // Normalize the path
        $normalizedPath = $this->normalizePath($path);

        // Check if the path contains any path traversal sequences
        if ($this->containsPathTraversalSequences($normalizedPath)) {
            Log::warning('Path contains path traversal sequences', [
                'path' => $path,
                'normalized_path' => $normalizedPath,
            ]);

            return false;
        }

        // Get the allowed paths
        $paths = $allowedPaths ?? $this->config['allowed_paths'] ?? [
            resource_path('views'),
            public_path(),
        ];

        // Check if the path is within any of the allowed paths
        foreach ($paths as $allowedPath) {
            $normalizedAllowedPath = $this->normalizePath($allowedPath);
            if (Str::startsWith($normalizedPath, $normalizedAllowedPath)) {
                return true;
            }
        }

        // Log the invalid path
        Log::warning('Path is not within allowed paths', [
            'path' => $path,
            'normalized_path' => $normalizedPath,
            'allowed_paths' => $paths,
        ]);

        return false;
    }

    /**
     * Validate a file path to prevent path traversal attacks and throw an exception if invalid.
     *
     * @param  string  $path  The file path to validate
     * @param  array<int, string>|null  $allowedPaths  The allowed base paths, or null to use the configured paths
     * @return string The validated path
     *
     * @throws InvalidArgumentException If the path is invalid
     */
    public function validatePath(string $path, ?array $allowedPaths = null): string
    {
        if (! $this->isValidPath($path, $allowedPaths)) {
            throw new InvalidArgumentException("Invalid path: {$path}");
        }

        return $path;
    }

    /**
     * Normalize a file path.
     *
     * @param  string  $path  The file path to normalize
     * @return string The normalized path
     */
    public function normalizePath(string $path): string
    {
        // Convert backslashes to forward slashes
        $path = str_replace('\\', '/', $path);

        // Remove multiple consecutive slashes
        $path = preg_replace('#/+#', '/', $path);

        // Resolve relative paths
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '.' || $part === '') {
                continue;
            }

            if ($part === '..') {
                array_pop($parts);
            } else {
                $parts[] = $part;
            }
        }

        // Reconstruct the path
        $normalizedPath = '/'.implode('/', $parts);

        // Add drive letter back for Windows paths
        if (preg_match('/^\/[a-zA-Z]:/', $normalizedPath)) {
            $normalizedPath = substr($normalizedPath, 1);
        }

        return $normalizedPath;
    }

    /**
     * Check if a path contains any path traversal sequences.
     *
     * @param  string  $path  The path to check
     * @return bool True if the path contains path traversal sequences, false otherwise
     */
    protected function containsPathTraversalSequences(string $path): bool
    {
        // Check for common path traversal sequences
        $sequences = [
            '../', // Relative path traversal
            '..\\', // Windows relative path traversal
            '%2e%2e%2f', // URL encoded ../
            '%2e%2e/', // URL encoded ../
            '..%2f', // URL encoded ../
            '%2e%2e%5c', // URL encoded ..\
            '%2e%2e\\', // URL encoded ..\
            '..%5c', // URL encoded ..\
            '0x2e0x2e0x2f', // Hex encoded ../
            '0x2e0x2e/', // Hex encoded ../
            '..0x2f', // Hex encoded ../
            '0x2e0x2e0x5c', // Hex encoded ..\
            '0x2e0x2e\\', // Hex encoded ..\
            '..0x5c', // Hex encoded ..\
        ];

        foreach ($sequences as $sequence) {
            if (Str::contains($path, $sequence)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get a safe path by ensuring it's within the allowed paths.
     *
     * @param  string  $path  The file path to make safe
     * @param  array<int, string>|null  $allowedPaths  The allowed base paths, or null to use the configured paths
     * @param  string|null  $defaultPath  The default path to use if the path is invalid, or null to throw an exception
     * @return string The safe path
     *
     * @throws InvalidArgumentException If the path is invalid and no default path is provided
     */
    public function getSafePath(string $path, ?array $allowedPaths = null, ?string $defaultPath = null): string
    {
        try {
            return $this->validatePath($path, $allowedPaths);
        } catch (InvalidArgumentException $e) {
            if ($defaultPath !== null) {
                Log::warning('Using default path for invalid path', [
                    'path' => $path,
                    'default_path' => $defaultPath,
                ]);

                return $defaultPath;
            }

            throw $e;
        }
    }
}
