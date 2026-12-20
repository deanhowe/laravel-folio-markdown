<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Routing;

/**
 * Interface for route constraints.
 */
interface RouteConstraint
{
    /**
     * Determine if the route parameter value matches the constraint.
     *
     * @param  mixed  $value  The parameter value to check
     * @return bool True if the value matches the constraint, false otherwise
     */
    public function matches(mixed $value): bool;
}
