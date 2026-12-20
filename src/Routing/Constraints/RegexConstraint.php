<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Routing\Constraints;

use Moof\FolioMarkdown\Routing\RouteConstraint;

/**
 * Constraint that matches a parameter value against a regular expression.
 */
class RegexConstraint implements RouteConstraint
{
    /**
     * Create a new regex constraint instance.
     *
     * @param  string  $pattern  The regular expression pattern to match against
     */
    public function __construct(
        protected string $pattern
    ) {}

    /**
     * Determine if the route parameter value matches the constraint.
     *
     * @param  mixed  $value  The parameter value to check
     * @return bool True if the value matches the constraint, false otherwise
     */
    public function matches(mixed $value): bool
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return false;
        }

        return preg_match($this->pattern, (string) $value) === 1;
    }
}
