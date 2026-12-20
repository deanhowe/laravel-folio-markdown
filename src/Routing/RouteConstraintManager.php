<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Routing;

/**
 * Manages route constraints for parameters.
 */
class RouteConstraintManager
{
    /**
     * The registered constraints.
     *
     * @var array<string, array<RouteConstraint>>
     */
    protected array $constraints = [];

    /**
     * Register a constraint for a parameter.
     *
     * @param  string  $parameter  The parameter name
     * @param  RouteConstraint  $constraint  The constraint to register
     * @return $this
     */
    public function where(string $parameter, RouteConstraint $constraint): static
    {
        if (! isset($this->constraints[$parameter])) {
            $this->constraints[$parameter] = [];
        }

        $this->constraints[$parameter][] = $constraint;

        return $this;
    }

    /**
     * Register a regex constraint for a parameter.
     *
     * @param  string  $parameter  The parameter name
     * @param  string  $pattern  The regular expression pattern
     * @return $this
     */
    public function whereRegex(string $parameter, string $pattern): static
    {
        return $this->where($parameter, new Constraints\RegexConstraint($pattern));
    }

    /**
     * Register a numeric constraint for a parameter.
     *
     * @param  string  $parameter  The parameter name
     * @return $this
     */
    public function whereNumber(string $parameter): static
    {
        return $this->where($parameter, new Constraints\NumericConstraint);
    }

    /**
     * Register an alpha constraint for a parameter.
     *
     * @param  string  $parameter  The parameter name
     * @return $this
     */
    public function whereAlpha(string $parameter): static
    {
        return $this->where($parameter, new Constraints\AlphaConstraint);
    }

    /**
     * Register an alphanumeric constraint for a parameter.
     *
     * @param  string  $parameter  The parameter name
     * @return $this
     */
    public function whereAlphaNumeric(string $parameter): static
    {
        return $this->where($parameter, new Constraints\AlphaNumericConstraint);
    }

    /**
     * Check if a parameter value matches all constraints.
     *
     * @param  string  $parameter  The parameter name
     * @param  mixed  $value  The parameter value
     * @return bool True if the value matches all constraints, false otherwise
     */
    public function matches(string $parameter, mixed $value): bool
    {
        if (! isset($this->constraints[$parameter])) {
            return true;
        }

        foreach ($this->constraints[$parameter] as $constraint) {
            if (! $constraint->matches($value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get all registered constraints.
     *
     * @return array<string, array<RouteConstraint>>
     */
    public function getConstraints(): array
    {
        return $this->constraints;
    }

    /**
     * Check if there are any constraints registered.
     *
     * @return bool True if there are constraints, false otherwise
     */
    public function hasConstraints(): bool
    {
        return ! empty($this->constraints);
    }
}
