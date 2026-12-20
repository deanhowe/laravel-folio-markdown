<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Parsing;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

/**
 * Class responsible for validating front matter against a schema.
 */
class FrontMatterValidator
{
    /**
     * The validation schema.
     *
     * @var array<string, array<string, mixed>>
     */
    protected array $schema = [];

    /**
     * Create a new front matter validator instance.
     *
     * @param  array<string, array<string, mixed>>|null  $schema  The validation schema
     */
    public function __construct(?array $schema = null)
    {
        if ($schema !== null) {
            $this->schema = $schema;
        } else {
            // Load default schema from config
            $this->schema = config('folio-markdown.front_matter.schema', []);
        }
    }

    /**
     * Set the validation schema.
     *
     * @param  array<string, array<string, mixed>>  $schema  The validation schema
     */
    public function setSchema(array $schema): self
    {
        $this->schema = $schema;

        return $this;
    }

    /**
     * Get the validation schema.
     *
     * @return array<string, array<string, mixed>> The validation schema
     */
    public function getSchema(): array
    {
        return $this->schema;
    }

    /**
     * Add a field to the validation schema.
     *
     * @param  string  $field  The field name
     * @param  array<string, mixed>  $rules  The validation rules
     */
    public function addField(string $field, array $rules): self
    {
        $this->schema[$field] = $rules;

        return $this;
    }

    /**
     * Remove a field from the validation schema.
     *
     * @param  string  $field  The field name
     */
    public function removeField(string $field): self
    {
        unset($this->schema[$field]);

        return $this;
    }

    /**
     * Validate front matter against the schema.
     *
     * @param  array<string, mixed>  $matter  The front matter to validate
     * @param  string  $path  The path to the file (for error logging)
     * @return array<string, mixed> The validated front matter
     *
     * @throws InvalidArgumentException If validation fails
     */
    public function validate(array $matter, string $path): array
    {
        if (empty($this->schema)) {
            return $matter; // No schema, no validation needed
        }

        // Create a validator instance
        $validator = Validator::make($matter, $this->getValidationRules());

        // Check if validation fails
        if ($validator->fails()) {
            $errors = $validator->errors()->toArray();

            // Log the validation errors
            Log::warning('Front matter validation failed', [
                'path' => $path,
                'errors' => $errors,
                'matter' => $matter,
            ]);

            // If strict validation is enabled, throw an exception
            if (config('folio-markdown.front_matter.strict_validation', false)) {
                throw new InvalidArgumentException('Front matter validation failed: '.json_encode($errors));
            }

            // Otherwise, return the matter with default values for invalid fields
            return $this->applyDefaultValues($matter, $errors);
        }

        return $matter;
    }

    /**
     * Get the validation rules from the schema.
     *
     * @return array<string, string|array<string, mixed>> The validation rules
     */
    protected function getValidationRules(): array
    {
        $rules = [];

        foreach ($this->schema as $field => $fieldSchema) {
            if (isset($fieldSchema['rules'])) {
                $rules[$field] = $fieldSchema['rules'];
            }
        }

        return $rules;
    }

    /**
     * Apply default values for invalid fields.
     *
     * @param  array<string, mixed>  $matter  The front matter
     * @param  array<string, array<int, string>>  $errors  The validation errors
     * @return array<string, mixed> The front matter with default values
     */
    protected function applyDefaultValues(array $matter, array $errors): array
    {
        foreach (array_keys($errors) as $field) {
            if (isset($this->schema[$field]['default'])) {
                $matter[$field] = $this->schema[$field]['default'];
            } elseif (! isset($matter[$field])) {
                $matter[$field] = null;
            }
        }

        return $matter;
    }
}
