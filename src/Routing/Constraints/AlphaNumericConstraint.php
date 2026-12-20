<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Routing\Constraints;

use Moof\FolioMarkdown\Routing\RouteConstraint;

/**
 * Constraint that ensures a parameter value contains only alphanumeric characters.
 */
class AlphaNumericConstraint implements RouteConstraint
{
    /**
     * Determine if the route parameter value matches the constraint.
     *
     * @param  mixed  $value  The parameter value to check
     * @return bool True if the value contains only alphanumeric characters, false otherwise
     */
    public function matches(mixed $value): bool
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return false;
        }

        return ctype_alnum((string) $value);
    }
}
