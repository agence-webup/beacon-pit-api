<?php

namespace App\Support\Modules\Definitions;

use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentType;
use App\Support\Modules\Contracts\ModuleDefinition;
use App\Support\Modules\ModuleElementBlueprint;
use App\Support\Modules\PanelTextLayout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

final class OrdersModuleDefinition implements ModuleDefinition
{
    public function __construct(private PanelTextLayout $layout = new PanelTextLayout) {}

    public function key(): string
    {
        return ContentType::Stats;
    }

    public function label(): string
    {
        return 'Commandes';
    }

    public function description(): string
    {
        return 'Affiche un indicateur de commandes. D’autres statistiques pourront réutiliser ce type plus tard.';
    }

    public function contentType(): string
    {
        return ContentType::Stats;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultParameters(): array
    {
        return [
            'period' => 'today',
            'metric' => 'count',
            'format' => 'label_value',
            'layout' => 'center',
            'color' => '#FFFFFF',
        ];
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function parameterValidationRules(): array
    {
        return [
            'period' => ['required', 'string', Rule::in(['today', 'week', 'month'])],
            'metric' => ['required', 'string', Rule::in(['count', 'amount'])],
            'format' => ['required', 'string', Rule::in(['value', 'label_value'])],
            'layout' => ['required', 'string', Rule::in(['center', 'top', 'bottom'])],
            'color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}([0-9A-Fa-f]{2})?$/'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function filamentFields(): array
    {
        return [
            [
                'key' => 'period',
                'component' => FilamentFieldType::Select,
                'label' => 'Période',
                'required' => true,
                'default' => 'today',
                'options' => [
                    'today' => 'Aujourd’hui',
                    'week' => 'Cette semaine',
                    'month' => 'Ce mois',
                ],
            ],
            [
                'key' => 'metric',
                'component' => FilamentFieldType::Select,
                'label' => 'Indicateur',
                'required' => true,
                'default' => 'count',
                'options' => [
                    'count' => 'Nombre de commandes',
                    'amount' => 'Montant',
                ],
            ],
            [
                'key' => 'format',
                'component' => FilamentFieldType::Select,
                'label' => 'Format',
                'required' => true,
                'default' => 'label_value',
                'options' => [
                    'value' => 'Valeur seule',
                    'label_value' => 'Valeur et libellé',
                ],
            ],
            [
                'key' => 'layout',
                'component' => FilamentFieldType::Select,
                'label' => 'Disposition',
                'required' => true,
                'default' => 'center',
                'options' => [
                    'center' => 'Centré',
                    'top' => 'Haut',
                    'bottom' => 'Bas',
                ],
            ],
            [
                'key' => 'color',
                'component' => FilamentFieldType::Color,
                'label' => 'Couleur',
                'required' => true,
                'default' => '#FFFFFF',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return list<ModuleElementBlueprint>
     */
    public function elements(array $parameters): array
    {
        $period = is_string($parameters['period'] ?? null) ? $parameters['period'] : 'today';
        $metric = is_string($parameters['metric'] ?? null) ? $parameters['metric'] : 'count';
        $format = is_string($parameters['format'] ?? null) ? $parameters['format'] : 'label_value';
        $layout = is_string($parameters['layout'] ?? null) ? $parameters['layout'] : 'center';
        $color = is_string($parameters['color'] ?? null) ? $parameters['color'] : '#FFFFFF';
        $unit = $metric === 'amount' ? '€' : 'CMD';
        $mask = $format === 'label_value' ? "{value} {$unit}" : '{value}';

        return $this->layout->place([
            [
                'source' => "stats.orders.{$period}.{$metric}",
                'format' => $mask,
                'text' => '',
            ],
        ], $color, anchor: match ($layout) {
            'top' => 'top',
            'bottom' => 'bottom',
            default => 'middle',
        }, align: 'center', x: 0, width: 64);
    }
}
