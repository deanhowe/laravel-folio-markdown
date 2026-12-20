<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Pipeline;

use Moof\FolioMarkdown\Routing\RouteConstraintManager;

/**
 * Pipeline step to check if route parameters match their constraints.
 */
class CheckRouteConstraints
{
    /**
     * Create a new check route constraints instance.
     *
     * @param  RouteConstraintManager  $constraintManager  The constraint manager
     */
    public function __construct(
        protected RouteConstraintManager $constraintManager
    ) {}

    /**
     * Process the pipeline step.
     *
     * @param  State  $state  The current state
     * @param  \Closure  $next  The next pipeline step
     * @return mixed The result of the pipeline step
     */
    public function handle(State $state, \Closure $next): mixed
    {
        // If there are no constraints, continue to the next step
        if (! $this->constraintManager->hasConstraints()) {
            return $next($state);
        }

        // Check if all parameters match their constraints
        foreach ($state->data as $parameter => $value) {
            if (! $this->constraintManager->matches($parameter, $value)) {
                // If any parameter doesn't match its constraints, return null
                return null;
            }
        }

        // All parameters match their constraints, continue to the next step
        return $next($state);
    }
}
