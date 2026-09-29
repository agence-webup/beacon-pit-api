<?php

namespace Tests\Unit\Modules;

use App\Models\ContentElement;
use App\Support\ContentElements\ContentElementRegistry;
use App\Support\ContentElementType;
use App\Support\ContentType;
use App\Support\Modules\Definitions\AlertModuleDefinition;
use App\Support\Modules\Definitions\OrdersModuleDefinition;
use App\Support\Modules\Definitions\TextModuleDefinition;
use App\Support\Modules\Definitions\WeatherModuleDefinition;
use App\Support\Modules\ModuleElementBlueprint;
use App\Support\Modules\ModuleRegistry;
use App\Support\Preview\Panel;
use App\Support\Preview\PanelPreview;
use App\Support\Preview\PreviewSourceRegistry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DisplayModulesTest extends TestCase
{
    #[Test]
    public function registry_registers_every_ready_to_use_module(): void
    {
        $this->assertSame([
            ContentType::Datetime,
            ContentType::Weather,
            ContentType::Event,
            ContentType::Stats,
            ContentType::Domotics,
            ContentType::Alert,
            'text',
            'image',
            'clock-weather',
        ], app(ModuleRegistry::class)->types());
    }

    #[Test]
    public function every_module_default_fits_on_the_panel_and_passes_validation(): void
    {
        $modules = app(ModuleRegistry::class);
        $elements = app(ContentElementRegistry::class);

        foreach ($modules->all() as $definition) {
            $validator = Validator::make(
                $definition->defaultParameters(),
                $definition->parameterValidationRules(),
            );

            $this->assertFalse($validator->fails(), $definition->key().' '.json_encode($validator->errors()->all()));
            $this->assertNotSame('', $definition->label());
            $this->assertNotSame('', $definition->description());
            $this->assertNotEmpty($definition->filamentFields());

            foreach ($definition->elements($definition->defaultParameters()) as $blueprint) {
                $this->assertElementFits($definition->key(), $blueprint);

                $dataValidator = Validator::make(
                    ['data' => $blueprint->data],
                    $elements->prefixedDataValidationRulesFor($blueprint->elementType),
                );

                $this->assertFalse(
                    $dataValidator->fails(),
                    $definition->key().' '.json_encode($dataValidator->errors()->all()),
                );
            }
        }
    }

    #[Test]
    public function every_generated_source_has_a_preview_value(): void
    {
        $modules = app(ModuleRegistry::class);
        $sources = app(PreviewSourceRegistry::class);

        foreach ($modules->all() as $definition) {
            foreach ($definition->elements($definition->defaultParameters()) as $blueprint) {
                if ($blueprint->elementType !== ContentElementType::Text) {
                    continue;
                }

                $source = $blueprint->data['source'] ?? null;

                if (! is_string($source) || $source === '') {
                    continue;
                }

                $this->assertTrue($sources->has($source), "Missing preview source [{$source}].");
            }
        }
    }

    #[Test]
    public function weather_compact_shows_an_icon_temperature_and_city(): void
    {
        $elements = (new WeatherModuleDefinition)->elements((new WeatherModuleDefinition)->defaultParameters());

        $this->assertSame(ContentElementType::Icon, $elements[0]->elementType);
        $this->assertSame('cloud', $elements[0]->data['icon']);
        $this->assertSame('weather.temperature', $elements[1]->data['source']);
        $this->assertSame('{value}C', $elements[1]->data['format']);
        $this->assertSame(12, $elements[1]->positionX);
        $this->assertSame(7, $elements[1]->positionY);
        $this->assertSame('REIMS', $elements[2]->data['text']);
        $this->assertNull($elements[2]->data['source']);
    }

    #[Test]
    public function weather_preview_draws_the_sample_temperature_and_the_cloud(): void
    {
        config(['app.display_timezone' => 'Europe/Paris']);
        $definition = new WeatherModuleDefinition;
        $preview = app(PanelPreview::class)->render(
            $this->scene($definition->elements($definition->defaultParameters())),
            Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris'),
        );

        $this->assertSame('#FFFFFF', $preview->get(14, 7));
        $this->assertNull($preview->get(12, 7));
        $this->assertSame('#FFFFFF', $preview->get(4, 14));
    }

    #[Test]
    public function weather_can_add_humidity_and_a_detailed_layout_drops_the_icon(): void
    {
        $definition = new WeatherModuleDefinition;
        $compact = $definition->elements(array_replace($definition->defaultParameters(), [
            'show_humidity' => true,
        ]));
        $detailed = $definition->elements(array_replace($definition->defaultParameters(), [
            'layout' => 'detailed',
            'show_humidity' => true,
            'show_wind' => true,
        ]));

        $this->assertContains('weather.humidity', $this->sources($compact));
        $this->assertNotContains(ContentElementType::Icon, array_map(
            fn (ModuleElementBlueprint $element): string => $element->elementType,
            $detailed,
        ));
        $this->assertSame([
            'weather.temperature',
            'weather.conditions',
            'weather.humidity',
            'weather.wind',
        ], $this->sources($detailed));
    }

    #[Test]
    public function events_follow_the_requested_count_and_stop_at_four_lines(): void
    {
        $definition = app(ModuleRegistry::class)->get(ContentType::Event);
        $titles = $definition->elements(array_replace($definition->defaultParameters(), [
            'count' => 1,
            'format' => 'title',
        ]));
        $three = $definition->elements(array_replace($definition->defaultParameters(), [
            'count' => 3,
            'format' => 'time_title',
        ]));

        $this->assertSame(['event.1.title'], $this->sources($titles));
        $this->assertCount(4, $three);
        $this->assertSame('event.2.title', $three[3]->data['source']);
    }

    #[Test]
    public function orders_keep_the_stats_type_and_follow_period_and_metric(): void
    {
        $definition = new OrdersModuleDefinition;

        $this->assertSame(ContentType::Stats, $definition->contentType());
        $this->assertSame('Commandes', $definition->label());

        $week = $definition->elements(array_replace($definition->defaultParameters(), [
            'period' => 'week',
            'metric' => 'amount',
            'format' => 'value',
        ]));

        $this->assertSame('stats.orders.week.amount', $week[0]->data['source']);
        $this->assertSame('{value}', $week[0]->data['format']);
    }

    #[Test]
    public function domotics_lists_only_the_selected_metrics(): void
    {
        $definition = app(ModuleRegistry::class)->get(ContentType::Domotics);
        $elements = $definition->elements(array_replace($definition->defaultParameters(), [
            'metrics' => ['temperature', 'presence'],
        ]));

        $this->assertSame(['domotics.temperature', 'domotics.presence'], $this->sources($elements));
    }

    #[Test]
    public function alert_uses_the_level_color_and_keeps_the_message(): void
    {
        $definition = new AlertModuleDefinition;
        $elements = $definition->elements(array_replace($definition->defaultParameters(), [
            'level' => 'critical',
            'message' => 'ALERTE',
            'behavior' => 'blink',
        ]));

        $this->assertSame(ContentElementType::Rectangle, $elements[0]->elementType);
        $this->assertSame('#FF0000', $elements[0]->color);
        $this->assertSame('ALERTE', $elements[1]->data['text']);
        $this->assertSame(8, $elements[1]->positionY);

        $preview = app(PanelPreview::class)->render($this->scene($elements));

        $this->assertSame('#FF0000', $preview->get(0, 0));
        $this->assertNull($preview->get(0, 2));
        $this->assertSame('#FF0000', $preview->get(15, 8));
    }

    #[Test]
    public function text_layout_moves_the_line_and_image_keeps_its_storage_path(): void
    {
        $text = new TextModuleDefinition;
        $top = $text->elements(array_replace($text->defaultParameters(), ['layout' => 'top']));
        $bottom = $text->elements(array_replace($text->defaultParameters(), ['layout' => 'bottom']));
        $image = app(ModuleRegistry::class)->get('image')->elements([
            'path' => 'panels/logo.png',
            'fit' => 'contain',
            'color' => '#FFFFFF',
        ]);

        $this->assertSame(1, $top[0]->positionY);
        $this->assertSame(23, $bottom[0]->positionY);
        $this->assertSame(ContentElementType::Image, $image[0]->elementType);
        $this->assertSame('panels/logo.png', $image[0]->data['path']);
        $this->assertSame('storage', $image[0]->data['source']);
    }

    #[Test]
    public function clock_and_weather_share_one_screen(): void
    {
        $elements = app(ModuleRegistry::class)->get('clock-weather')->elements([
            'city' => 'REIMS',
            'color' => '#FFFFFF',
        ]);

        $this->assertSame([
            'datetime.time',
            'weather.temperature',
            null,
        ], array_map(
            fn (ModuleElementBlueprint $element): ?string => $element->data['source'],
            $elements,
        ));
        $this->assertSame('REIMS', $elements[2]->data['text']);
        $this->assertSame(ContentType::Drawing, app(ModuleRegistry::class)->get('clock-weather')->contentType());
    }

    private function assertElementFits(string $module, ModuleElementBlueprint $element): void
    {
        $this->assertGreaterThanOrEqual(0, $element->positionX, $module);
        $this->assertGreaterThanOrEqual(0, $element->positionY, $module);
        $this->assertLessThanOrEqual(Panel::Width, $element->positionX + $element->width, $module);
        $this->assertLessThanOrEqual(Panel::Height, $element->positionY + $element->height, $module);
    }

    /**
     * @param  list<ModuleElementBlueprint>  $elements
     * @return list<string>
     */
    private function sources(array $elements): array
    {
        return array_values(array_filter(array_map(
            fn (ModuleElementBlueprint $element): ?string => is_string($element->data['source'] ?? null) ? $element->data['source'] : null,
            $elements,
        )));
    }

    /**
     * @param  list<ModuleElementBlueprint>  $elements
     * @return list<ContentElement>
     */
    private function scene(array $elements): array
    {
        return array_map(
            fn (ModuleElementBlueprint $element): ContentElement => new ContentElement($element->toAttributes()),
            $elements,
        );
    }
}
