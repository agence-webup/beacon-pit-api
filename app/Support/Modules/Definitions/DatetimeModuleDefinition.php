<?php

namespace App\Support\Modules\Definitions;

use App\Support\ContentElements\FilamentFieldType;
use App\Support\ContentElementType;
use App\Support\ContentType;
use App\Support\Modules\Contracts\ModuleDefinition;
use App\Support\Modules\ModuleElementBlueprint;
use App\Support\Preview\BitmapFont;
use App\Support\Preview\Panel;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

final class DatetimeModuleDefinition implements ModuleDefinition
{
    private const TimeSource = 'datetime.time';

    private const DateSource = 'datetime.date';

    public function key(): string
    {
        return ContentType::Datetime;
    }

    public function label(): string
    {
        return __('Date / heure');
    }

    public function description(): string
    {
        return __('Affiche l’heure, la date, ou les deux, selon une disposition prédéfinie.');
    }

    public function contentType(): string
    {
        return ContentType::Datetime;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultParameters(): array
    {
        return [
            'display' => 'both',
            'time_format' => 'H:i',
            'date_format' => 'd/m/Y',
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
            'display' => ['required', 'string', Rule::in(['time', 'date', 'both'])],
            'time_format' => ['required', 'string', Rule::in(['H:i', 'H:i:s'])],
            'date_format' => ['required', 'string', Rule::in(['d/m', 'd/m/Y'])],
            'layout' => ['required', 'string', Rule::in(['center', 'top', 'bottom', 'split'])],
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
                'key' => 'display',
                'component' => FilamentFieldType::Select,
                'label' => __('Affichage'),
                'required' => true,
                'default' => 'both',
                'options' => [
                    'time' => __('Heure'),
                    'date' => __('Date'),
                    'both' => __('Date et heure'),
                ],
            ],
            [
                'key' => 'time_format',
                'component' => FilamentFieldType::Select,
                'label' => __('Format de l’heure'),
                'required' => true,
                'default' => 'H:i',
                'options' => [
                    'H:i' => '14:30',
                    'H:i:s' => '14:30:45',
                ],
            ],
            [
                'key' => 'date_format',
                'component' => FilamentFieldType::Select,
                'label' => __('Format de la date'),
                'required' => true,
                'default' => 'd/m/Y',
                'options' => [
                    'd/m' => '29/09',
                    'd/m/Y' => '29/09/2026',
                ],
            ],
            [
                'key' => 'layout',
                'component' => FilamentFieldType::Select,
                'label' => __('Disposition'),
                'required' => true,
                'default' => 'center',
                'options' => [
                    'center' => __('Centré'),
                    'top' => __('Haut'),
                    'bottom' => __('Bas'),
                    'split' => __('Côte à côte'),
                ],
            ],
            [
                'key' => 'color',
                'component' => FilamentFieldType::Color,
                'label' => __('Couleur'),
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
        $lines = $this->lines($parameters);
        $color = is_string($parameters['color'] ?? null) ? $parameters['color'] : '#FFFFFF';
        $layout = is_string($parameters['layout'] ?? null) ? $parameters['layout'] : 'center';

        if ($layout === 'split' && $this->fitsSideBySide($lines)) {
            return $this->sideBySide($lines, $color);
        }

        $fullWidth = $layout === 'center' || $layout === 'split';

        return $this->stack(
            lines: $lines,
            color: $color,
            anchor: match ($layout) {
                'top' => 'top',
                'bottom' => 'bottom',
                default => 'middle',
            },
            x: $fullWidth ? 0 : 1,
            width: $fullWidth ? Panel::Width : Panel::Width - 2,
            align: $fullWidth ? 'center' : 'left',
            allowLarge: $layout === 'center',
        );
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return list<array{source: string, format: string, length: int}>
     */
    private function lines(array $parameters): array
    {
        $display = is_string($parameters['display'] ?? null) ? $parameters['display'] : 'both';
        $lines = [];

        if ($display === 'time' || $display === 'both') {
            $format = is_string($parameters['time_format'] ?? null) ? $parameters['time_format'] : 'H:i';
            $lines[] = [
                'source' => self::TimeSource,
                'format' => $format,
                'length' => $this->lengthOf($format),
            ];
        }

        if ($display === 'date' || $display === 'both') {
            $format = is_string($parameters['date_format'] ?? null) ? $parameters['date_format'] : 'd/m/Y';
            $lines[] = [
                'source' => self::DateSource,
                'format' => $format,
                'length' => $this->lengthOf($format),
            ];
        }

        return $lines;
    }

    /**
     * @param  list<array{source: string, format: string, length: int}>  $lines
     */
    private function fitsSideBySide(array $lines): bool
    {
        if (count($lines) !== 2) {
            return false;
        }

        foreach ($lines as $line) {
            if ($line['length'] * BitmapFont::Advance > 30) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<array{source: string, format: string, length: int}>  $lines
     * @return list<ModuleElementBlueprint>
     */
    private function sideBySide(array $lines, string $color): array
    {
        $height = Panel::LineBox;
        $y = intdiv(Panel::Height - $height, 2);

        return [
            $this->text($lines[0], 0, $y, 32, $height, 0, 1, 'center', $color),
            $this->text($lines[1], 32, $y, 32, $height, 1, 1, 'center', $color),
        ];
    }

    /**
     * @param  list<array{source: string, format: string, length: int}>  $lines
     * @return list<ModuleElementBlueprint>
     */
    private function stack(
        array $lines,
        string $color,
        string $anchor,
        int $x,
        int $width,
        string $align,
        bool $allowLarge,
    ): array {
        $scales = [];

        foreach ($lines as $line) {
            $scales[] = $allowLarge && ($line['length'] * BitmapFont::Advance * 2) <= $width ? 2 : 1;
        }

        if ($this->totalHeight($scales) > Panel::Height) {
            $scales = array_fill(0, count($lines), 1);
        }

        $y = $this->originY($anchor, $this->totalHeight($scales));
        $elements = [];

        foreach ($lines as $index => $line) {
            $scale = $scales[$index];
            $height = Panel::LineBox * $scale;
            $elements[] = $this->text($line, $x, $y, $width, $height, $index, $scale, $align, $color);
            $y += $height + Panel::LineGap;
        }

        return $elements;
    }

    /**
     * @param  list<int>  $scales
     */
    private function totalHeight(array $scales): int
    {
        if ($scales === []) {
            return 0;
        }

        $boxes = array_sum(array_map(
            fn (int $scale): int => Panel::LineBox * $scale,
            $scales,
        ));

        return $boxes + (Panel::LineGap * (count($scales) - 1));
    }

    private function originY(string $anchor, int $totalHeight): int
    {
        return match ($anchor) {
            'top' => 1,
            'bottom' => Panel::Height - $totalHeight - 1,
            default => intdiv(Panel::Height - $totalHeight, 2),
        };
    }

    /**
     * @param  array{source: string, format: string, length: int}  $line
     */
    private function text(
        array $line,
        int $x,
        int $y,
        int $width,
        int $height,
        int $sortOrder,
        int $scale,
        string $align,
        string $color,
    ): ModuleElementBlueprint {
        return new ModuleElementBlueprint(
            elementType: ContentElementType::Text,
            positionX: $x,
            positionY: $y,
            width: $width,
            height: $height,
            color: $color,
            data: [
                'text' => '',
                'source' => $line['source'],
                'format' => $line['format'],
                'size' => Panel::LineBox * $scale,
                'align' => $align,
                'color' => $color,
            ],
            sortOrder: $sortOrder,
        );
    }

    private function lengthOf(string $format): int
    {
        return match ($format) {
            'H:i', 'd/m' => 5,
            'H:i:s' => 8,
            'd/m/Y' => 10,
            default => throw new InvalidArgumentException("Unsupported datetime format [{$format}]."),
        };
    }
}
