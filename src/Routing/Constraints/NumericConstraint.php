<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Routing\Constraints;

use Moof\FolioMarkdown\Routing\RouteConstraint;

/**
 * Constraint that ensures a parameter value is numeric.
 */
class NumericConstraint implements RouteConstraint
{
    /**
     * Determine if the route parameter value matches the constraint.
     *
     * @param  mixed  $value  The parameter value to check
     * @return bool True if the value is numeric, false otherwise
     */
    public function matches(mixed $value): bool
    {
        return is_numeric($value);
    }
}
