<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Routing\Constraints;

use Moof\FolioMarkdown\Routing\RouteConstraint;

/**
 * Constraint that ensures a parameter value contains only alphabetic characters.
 */
class AlphaConstraint implements RouteConstraint
{
    /**
     * Determine if the route parameter value matches the constraint.
     *
     * @param  mixed  $value  The parameter value to check
     * @return bool True if the value contains only alphabetic characters, false otherwise
     */
    public function matches(mixed $value): bool
    {
        if (! is_string($value)) {
            return false;
        }

        return ctype_alpha($value);
    }
}
