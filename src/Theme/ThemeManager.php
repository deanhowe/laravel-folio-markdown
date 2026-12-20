<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Theme;

use InvalidArgumentException;

/**
 * Manages themes for markdown rendering.
 */
class ThemeManager
{
    /**
     * The available theme presets.
     *
     * @var array<string, string|array<string, string>>
     */
    protected array $presets = [
        'default' => 'github-light',
        'dark' => 'github-dark',
        'github' => [
            'light' => 'github-light',
            'dark' => 'github-dark',
        ],
        'material' => [
            'light' => 'material-theme-lighter',
            'dark' => 'material-theme-darker',
        ],
        'solarized' => [
            'light' => 'solarized-light',
            'dark' => 'solarized-dark',
        ],
        'nord' => 'nord',
        'dracula' => 'dracula',
        'monokai' => 'monokai',
    ];

    /**
     * The custom themes registered by the user.
     *
     * @var array<string, string|array<string, string>>
     */
    protected array $customThemes = [];

    /**
     * The current theme.
     *
     * @var string|array<string, string>
     */
    protected string|array $currentTheme;

    /**
     * Create a new theme manager instance.
     *
     * @param  string|array<string, string>  $defaultTheme  The default theme to use
     */
    public function __construct(string|array $defaultTheme = 'default')
    {
        $this->currentTheme = $this->resolveTheme($defaultTheme);
    }

    /**
     * Get the current theme.
     *
     * @return string|array<string, string> The current theme
     */
    public function getCurrentTheme(): string|array
    {
        return $this->currentTheme;
    }

    /**
     * Set the current theme.
     *
     * @param  string|array<string, string>  $theme  The theme to use
     * @return $this
     */
    public function setTheme(string|array $theme): self
    {
        $this->currentTheme = $this->resolveTheme($theme);

        return $this;
    }

    /**
     * Register a custom theme.
     *
     * @param  string  $name  The name of the theme
     * @param  string|array<string, string>  $theme  The theme or themes
     * @return $this
     */
    public function registerTheme(string $name, string|array $theme): self
    {
        $this->customThemes[$name] = $theme;

        return $this;
    }

    /**
     * Get all available themes.
     *
     * @return array<string, string|array<string, string>> The available themes
     */
    public function getAvailableThemes(): array
    {
        return array_merge($this->presets, $this->customThemes);
    }

    /**
     * Check if a theme exists.
     *
     * @param  string  $name  The name of the theme
     * @return bool True if the theme exists, false otherwise
     */
    public function themeExists(string $name): bool
    {
        return isset($this->presets[$name]) || isset($this->customThemes[$name]);
    }

    /**
     * Resolve a theme name to the actual theme.
     *
     * @param  string|array<string, string>  $theme  The theme name or theme array
     * @return string|array<string, string> The resolved theme
     *
     * @throws InvalidArgumentException If the theme does not exist
     */
    protected function resolveTheme(string|array $theme): string|array
    {
        // If it's already an array, return it as is
        if (is_array($theme)) {
            return $theme;
        }

        // Check if it's a preset
        if (isset($this->presets[$theme])) {
            return $this->presets[$theme];
        }

        // Check if it's a custom theme
        if (isset($this->customThemes[$theme])) {
            return $this->customThemes[$theme];
        }

        // If it's not a preset or custom theme, assume it's a valid Shiki theme name
        return $theme;
    }
}
