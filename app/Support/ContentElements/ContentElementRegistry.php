<?php

namespace App\Support\ContentElements;

use App\Models\ContentElement;
use App\Support\ContentElements\Contracts\ContentElementDefinition;
use App\Support\ContentElements\Definitions\GroupElementDefinition;
use App\Support\ContentElements\Definitions\IconElementDefinition;
use App\Support\ContentElements\Definitions\ImageElementDefinition;
use App\Support\ContentElements\Definitions\LineElementDefinition;
use App\Support\ContentElements\Definitions\PixelArtElementDefinition;
use App\Support\ContentElements\Definitions\PixelElementDefinition;
use App\Support\ContentElements\Definitions\RectangleElementDefinition;
use App\Support\ContentElements\Definitions\TextElementDefinition;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;

final class ContentElementRegistry
{
    /** @var array<string, ContentElementDefinition> */
    private array $definitions = [];

    public function __construct()
    {
        foreach ($this->defaultDefinitions() as $definition) {
            $this->register($definition);
        }
    }

    public function register(ContentElementDefinition $definition): void
    {
        $type = $definition->type();

        if ($type === '') {
            throw new InvalidArgumentException('A content element definition must declare a non-empty type.');
        }

        if (isset($this->definitions[$type])) {
            throw new InvalidArgumentException("Duplicate content element definition for type [{$type}].");
        }

        $this->definitions[$type] = $definition;
    }

    public function has(string $type): bool
    {
        return isset($this->definitions[$type]);
    }

    public function get(string $type): ContentElementDefinition
    {
        if (! $this->has($type)) {
            throw new InvalidArgumentException("Unknown content element type [{$type}].");
        }

        return $this->definitions[$type];
    }

    /**
     * @return list<string>
     */
    public function types(): array
    {
        return array_keys($this->definitions);
    }

    /**
     * @return array<string, string>
     */
    public function labels(): array
    {
        $labels = [];

        foreach ($this->definitions as $type => $definition) {
            $labels[$type] = $definition->label();
        }

        return $labels;
    }

    /**
     * @return list<ContentElementDefinition>
     */
    public function all(): array
    {
        return array_values($this->definitions);
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultDataFor(string $type): array
    {
        return $this->get($type)->defaultData();
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function dataValidationRulesFor(string $type): array
    {
        return $this->get($type)->dataValidationRules();
    }

    /**
     * Rules prefixed with {@code data.} for validating a {@see ContentElement} payload.
     *
     * @return array<string, list<ValidationRule|string>>
     */
    public function prefixedDataValidationRulesFor(string $type): array
    {
        $prefixed = [];

        foreach ($this->dataValidationRulesFor($type) as $key => $rules) {
            $prefixed['data.'.$key] = $rules;
        }

        return $prefixed;
    }

    /**
     * @return list<ContentElementDefinition>
     */
    private function defaultDefinitions(): array
    {
        return [
            new TextElementDefinition,
            new IconElementDefinition,
            new ImageElementDefinition,
            new RectangleElementDefinition,
            new LineElementDefinition,
            new PixelElementDefinition,
            new GroupElementDefinition,
            new PixelArtElementDefinition,
        ];
    }
}
