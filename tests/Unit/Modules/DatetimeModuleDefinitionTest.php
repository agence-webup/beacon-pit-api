<?php

namespace Tests\Unit\Modules;

use App\Support\ContentElements\ContentElementRegistry;
use App\Support\ContentElementType;
use App\Support\ContentType;
use App\Support\Modules\Definitions\DatetimeModuleDefinition;
use App\Support\Modules\ModuleElementBlueprint;
use App\Support\Preview\Panel;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DatetimeModuleDefinitionTest extends TestCase
{
    #[Test]
    public function datetime_module_declares_defaults_that_pass_its_own_rules(): void
    {
        $definition = new DatetimeModuleDefinition;

        $this->assertSame(ContentType::Datetime, $definition->key());
        $this->assertSame(ContentType::Datetime, $definition->contentType());
        $this->assertSame('Date / heure', $definition->label());
        $this->assertSame([
            'display' => 'both',
            'time_format' => 'H:i',
            'date_format' => 'd/m/Y',
            'layout' => 'center',
            'color' => '#FFFFFF',
        ], $definition->defaultParameters());

        $validator = Validator::make(
            $definition->defaultParameters(),
            $definition->parameterValidationRules(),
        );

        $this->assertFalse($validator->fails());
    }

    #[Test]
    public function datetime_module_exposes_parameter_fields(): void
    {
        $this->assertSame(
            ['display', 'time_format', 'date_format', 'layout', 'color'],
            array_column((new DatetimeModuleDefinition)->filamentFields(), 'key'),
        );
    }

    #[Test]
    public function centered_clock_places_a_large_time_above_the_date(): void
    {
        $elements = $this->elements();

        $this->assertCount(2, $elements);
        $this->assertSame(ContentElementType::Text, $elements[0]->elementType);
        $this->assertSame(0, $elements[0]->positionX);
        $this->assertSame(3, $elements[0]->positionY);
        $this->assertSame(Panel::Width, $elements[0]->width);
        $this->assertSame(16, $elements[0]->height);
        $this->assertSame('#FFFFFF', $elements[0]->color);
        $this->assertSame('datetime.time', $elements[0]->data['source']);
        $this->assertSame('H:i', $elements[0]->data['format']);
        $this->assertSame(16, $elements[0]->data['size']);
        $this->assertSame('center', $elements[0]->data['align']);
        $this->assertSame('', $elements[0]->data['text']);

        $this->assertSame(21, $elements[1]->positionY);
        $this->assertSame(8, $elements[1]->height);
        $this->assertSame('datetime.date', $elements[1]->data['source']);
        $this->assertSame('d/m/Y', $elements[1]->data['format']);
        $this->assertSame(8, $elements[1]->data['size']);
        $this->assertSame(1, $elements[1]->sortOrder);
    }

    #[Test]
    public function time_only_centers_a_single_large_line(): void
    {
        $elements = $this->elements(['display' => 'time']);

        $this->assertCount(1, $elements);
        $this->assertSame('datetime.time', $elements[0]->data['source']);
        $this->assertSame(8, $elements[0]->positionY);
        $this->assertSame(16, $elements[0]->height);
    }

    #[Test]
    public function date_only_centers_a_single_small_line(): void
    {
        $elements = $this->elements(['display' => 'date']);

        $this->assertCount(1, $elements);
        $this->assertSame('datetime.date', $elements[0]->data['source']);
        $this->assertSame(12, $elements[0]->positionY);
        $this->assertSame(8, $elements[0]->height);
    }

    #[Test]
    public function seconds_stay_at_normal_size_because_they_do_not_fit_enlarged(): void
    {
        $elements = $this->elements([
            'display' => 'time',
            'time_format' => 'H:i:s',
        ]);

        $this->assertSame('H:i:s', $elements[0]->data['format']);
        $this->assertSame(8, $elements[0]->data['size']);
        $this->assertSame(12, $elements[0]->positionY);
    }

    #[Test]
    public function two_enlarged_lines_fall_back_to_normal_size_so_they_stay_on_the_panel(): void
    {
        $elements = $this->elements(['date_format' => 'd/m']);

        $this->assertSame(8, $elements[0]->data['size']);
        $this->assertSame(7, $elements[0]->positionY);
        $this->assertSame(8, $elements[1]->data['size']);
        $this->assertSame(17, $elements[1]->positionY);
    }

    #[Test]
    public function top_layout_aligns_both_lines_to_the_upper_left(): void
    {
        $elements = $this->elements(['layout' => 'top']);

        $this->assertSame(1, $elements[0]->positionX);
        $this->assertSame(1, $elements[0]->positionY);
        $this->assertSame(62, $elements[0]->width);
        $this->assertSame('left', $elements[0]->data['align']);
        $this->assertSame(8, $elements[0]->data['size']);
        $this->assertSame(11, $elements[1]->positionY);
    }

    #[Test]
    public function bottom_layout_aligns_both_lines_to_the_lower_left(): void
    {
        $elements = $this->elements(['layout' => 'bottom']);

        $this->assertSame(1, $elements[0]->positionX);
        $this->assertSame(13, $elements[0]->positionY);
        $this->assertSame(23, $elements[1]->positionY);
        $this->assertSame('left', $elements[1]->data['align']);
    }

    #[Test]
    public function split_layout_places_short_values_side_by_side(): void
    {
        $elements = $this->elements([
            'layout' => 'split',
            'date_format' => 'd/m',
        ]);

        $this->assertSame(0, $elements[0]->positionX);
        $this->assertSame(32, $elements[0]->width);
        $this->assertSame(12, $elements[0]->positionY);
        $this->assertSame('center', $elements[0]->data['align']);
        $this->assertSame(32, $elements[1]->positionX);
        $this->assertSame(32, $elements[1]->width);
        $this->assertSame(12, $elements[1]->positionY);
        $this->assertSame('datetime.date', $elements[1]->data['source']);
        $this->assertSame('d/m', $elements[1]->data['format']);
    }

    #[Test]
    public function split_layout_stacks_values_that_do_not_fit_side_by_side(): void
    {
        $elements = $this->elements(['layout' => 'split']);

        $this->assertSame(0, $elements[0]->positionX);
        $this->assertSame(Panel::Width, $elements[0]->width);
        $this->assertSame(7, $elements[0]->positionY);
        $this->assertSame(17, $elements[1]->positionY);
        $this->assertSame('center', $elements[0]->data['align']);
        $this->assertSame(8, $elements[0]->data['size']);
    }

    #[Test]
    public function color_is_copied_onto_every_generated_element(): void
    {
        $elements = $this->elements(['color' => '#FF8800']);

        $this->assertSame('#FF8800', $elements[0]->color);
        $this->assertSame('#FF8800', $elements[0]->data['color']);
        $this->assertSame('#FF8800', $elements[1]->color);
    }

    #[Test]
    public function every_layout_keeps_elements_inside_the_panel_and_valid_for_storage(): void
    {
        $registry = app(ContentElementRegistry::class);

        foreach (['time', 'date', 'both'] as $display) {
            foreach (['center', 'top', 'bottom', 'split'] as $layout) {
                foreach (['H:i', 'H:i:s'] as $timeFormat) {
                    foreach (['d/m', 'd/m/Y'] as $dateFormat) {
                        $elements = $this->elements([
                            'display' => $display,
                            'layout' => $layout,
                            'time_format' => $timeFormat,
                            'date_format' => $dateFormat,
                        ]);

                        $this->assertNotEmpty($elements);

                        foreach ($elements as $element) {
                            $this->assertGreaterThanOrEqual(0, $element->positionX);
                            $this->assertGreaterThanOrEqual(0, $element->positionY);
                            $this->assertLessThanOrEqual(Panel::Width, $element->positionX + $element->width);
                            $this->assertLessThanOrEqual(Panel::Height, $element->positionY + $element->height);

                            $validator = Validator::make(
                                ['data' => $element->data],
                                $registry->prefixedDataValidationRulesFor($element->elementType),
                            );

                            $this->assertFalse(
                                $validator->fails(),
                                "[{$display}/{$layout}/{$timeFormat}/{$dateFormat}] ".json_encode($validator->errors()->all()),
                            );
                        }
                    }
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return list<ModuleElementBlueprint>
     */
    private function elements(array $overrides = []): array
    {
        $definition = new DatetimeModuleDefinition;

        return $definition->elements(array_replace($definition->defaultParameters(), $overrides));
    }
}
