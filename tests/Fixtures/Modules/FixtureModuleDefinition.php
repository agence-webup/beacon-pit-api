<?php

namespace Tests\Fixtures\Modules;

use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentElementType;
use App\Support\ContentType;
use App\Support\Modules\Contracts\ModuleDefinition;
use App\Support\Modules\ModuleElementBlueprint;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Configurable module used to exercise the registry and the sync service.
 */
final class FixtureModuleDefinition implements ModuleDefinition
{
    /**
     * @param  array<string, mixed>  $defaultParameters
     * @param  array<string, list<ValidationRule|string>>  $parameterValidationRules
     * @param  (Closure(array<string, mixed>): list<ModuleElementBlueprint>)|null  $elements
     */
    public function __construct(
        private string $key = 'fixture-text',
        private string $contentType = ContentType::Drawing,
        private array $defaultParameters = ['message' => 'Bonjour'],
        private array $parameterValidationRules = ['message' => ['required', 'string', 'max:32']],
        private ?Closure $elements = null,
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    public function label(): string
    {
        return 'Texte fixe';
    }

    public function description(): string
    {
        return 'Module de test qui produit un texte.';
    }

    public function contentType(): string
    {
        return $this->contentType;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultParameters(): array
    {
        return $this->defaultParameters;
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function parameterValidationRules(): array
    {
        return $this->parameterValidationRules;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function filamentFields(): array
    {
        return [
            [
                'key' => 'message',
                'component' => FilamentFieldType::Text,
                'label' => 'Message',
                'required' => true,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return list<ModuleElementBlueprint>
     */
    public function elements(array $parameters): array
    {
        if ($this->elements !== null) {
            return ($this->elements)($parameters);
        }

        return [
            new ModuleElementBlueprint(
                elementType: ContentElementType::Text,
                positionX: 0,
                positionY: 8,
                width: 64,
                height: 8,
                color: '#FFFFFF',
                data: [
                    'text' => $parameters['message'],
                    'size' => 8,
                    'align' => 'left',
                    'color' => '#FFFFFF',
                ],
                sortOrder: 0,
            ),
        ];
    }
}
