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
use App\Support\Modules\ModulePresetRegistry;
use App\Support\Modules\ModuleRegistry;
use App\Support\Preview\Panel;
use App\Support\Preview\PanelPreview;
use App\Support\Preview\PreviewSourceRegistry;
use App\Support\Preview\Sources\OpenWeatherPreviewSources;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DisplayModulesTest extends TestCase
{
    #[Test]
    public function registry_registers_the_modules_that_do_not_wait_for_an_external_source(): void
    {
        $this->assertSame([
            ContentType::Datetime,
            ContentType::Weather,
            ContentType::Stats,
            ContentType::Domotics,
            ContentType::Alert,
            'text',
            'image',
            'clock-weather',
            'pixel-art',
            'composition',
        ], app(ModuleRegistry::class)->types());
    }

    #[Test]
    public function the_events_module_is_kept_but_not_registered_until_a_calendar_is_connected(): void
    {
        $this->assertSame([ContentType::Event], ContentType::awaitingExternalData());
        $this->assertNotContains(ContentType::Event, array_keys(ContentType::selectableLabels()));
        $this->assertContains(ContentType::Stats, array_keys(ContentType::selectableLabels()));
        $this->assertContains(ContentType::Domotics, array_keys(ContentType::selectableLabels()));
        $this->assertFalse(app(ModuleRegistry::class)->has(ContentType::Event));
        $this->assertTrue(app(ModuleRegistry::class)->has(ContentType::Domotics));
        $this->assertTrue(app(ModulePresetRegistry::class)->has('orders-today'));
        $this->assertNull(app(PreviewSourceRegistry::class)->resolve('event.1.title', null, now()));

        $all = new ModuleRegistry(includeAwaitingData: true);

        $this->assertTrue($all->has(ContentType::Event));
    }

    #[Test]
    public function every_module_default_fits_on_the_panel_and_passes_validation(): void
    {
        $modules = app(ModuleRegistry::class);
        $elements = app(ContentElementRegistry::class);

        foreach ($modules->all() as $definition) {
            // A composition has no default: it needs one to be chosen.
            if ($definition->key() === 'composition') {
                continue;
            }

            $validator = Validator::make(
                $definition->defaultParameters(),
                $definition->parameterValidationRules(),
            );

            $this->assertFalse($validator->fails(), $definition->key().' '.json_encode($validator->errors()->all()));
            $this->assertNotSame('', $definition->label());
            $this->assertNotSame('', $definition->description());
            $this->assertSame($definition->defaultParameters() === [], $definition->filamentFields() === []);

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
        $this->assertSame('TROYES', $elements[2]->data['text']);
        $this->assertNull($elements[2]->data['source']);
    }

    #[Test]
    public function weather_preview_draws_the_sample_temperature_and_the_cloud(): void
    {
        $this->fakeOpenWeather();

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
    public function weather_humidity_and_wind_replace_the_icon_with_text_lines(): void
    {
        $definition = new WeatherModuleDefinition;
        $compact = $definition->elements(array_replace($definition->defaultParameters(), [
            'show_humidity' => true,
        ]));
        $detailed = $definition->elements(array_replace($definition->defaultParameters(), [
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
    public function events_show_the_time_and_the_title_at_full_size(): void
    {
        $definition = (new ModuleRegistry(includeAwaitingData: true))->get(ContentType::Event);
        $titles = $definition->elements(array_replace($definition->defaultParameters(), [
            'count' => 1,
            'format' => 'title',
        ]));
        $two = $definition->elements(array_replace($definition->defaultParameters(), [
            'count' => 2,
            'format' => 'time_title',
        ]));
        $three = $definition->elements(array_replace($definition->defaultParameters(), [
            'count' => 3,
            'format' => 'time_title',
        ]));

        $this->assertSame(['event.1.title'], $this->sources($titles));
        $this->assertSame(Panel::LineBox, $titles[0]->data['size']);

        $this->assertSame(['event.1.time', 'event.1.title', 'event.2.time', 'event.2.title'], $this->sources($two));
        $this->assertSame(Panel::LineBox, $two[0]->data['size']);
        $this->assertGreaterThan($two[0]->positionY, $two[1]->positionY);
        $this->assertSame($two[0]->positionX, $two[1]->positionX);

        $this->app->singleton(
            PreviewSourceRegistry::class,
            fn (): PreviewSourceRegistry => new PreviewSourceRegistry(app(OpenWeatherPreviewSources::class), includeSampleData: true),
        );
        $preview = app(PanelPreview::class)->render($this->scene($two));

        $this->assertSame('#FFFFFF', $preview->get(11, 4));

        $this->assertCount(6, $three);
        $this->assertLessThan(Panel::LineBox, $three[0]->data['size']);
        $this->assertSame($three[0]->positionY, $three[1]->positionY);
        $this->assertGreaterThan($three[0]->positionX + $three[0]->width, $three[1]->positionX);
        $this->assertSame('event.3.title', $three[5]->data['source']);

        foreach ($three as $element) {
            $this->assertElementFits('events', $element);
        }
    }

    #[Test]
    public function three_events_leave_room_for_a_ten_letter_title_inside_the_panel(): void
    {
        $definition = (new ModuleRegistry(includeAwaitingData: true))->get(ContentType::Event);
        $three = $definition->elements(array_replace($definition->defaultParameters(), [
            'count' => 3,
            'format' => 'time_title',
        ]));

        $this->app->singleton(
            PreviewSourceRegistry::class,
            fn (): PreviewSourceRegistry => new PreviewSourceRegistry(app(OpenWeatherPreviewSources::class), includeSampleData: true),
        );
        $preview = app(PanelPreview::class)->render($this->scene($three));
        $title = $three[3];

        $this->assertGreaterThanOrEqual(10 * 4, $title->width);
        $this->assertSame(Panel::Width, $title->positionX + $title->width);

        // "LIVRAISON": its last letter starts at the ninth four-pixel cell, which a title cut at five letters never reaches.
        $lastLetterX = $title->positionX + (8 * 4);
        $lit = array_filter(
            $preview->litPixels(),
            fn (array $pixel): bool => $pixel[0] >= $lastLetterX && $pixel[1] >= $title->positionY && $pixel[1] < $title->positionY + $title->height,
        );

        $this->assertNotEmpty($lit);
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

        $amount = $definition->elements(array_replace($definition->defaultParameters(), [
            'metric' => 'amount',
            'layout' => 'top',
        ]));

        $this->assertSame('{value} €', $amount[0]->data['format']);
        $this->assertSame(1, $amount[0]->positionY);
    }

    #[Test]
    public function domotics_lists_only_the_selected_metrics(): void
    {
        $definition = (new ModuleRegistry(includeAwaitingData: true))->get(ContentType::Domotics);
        $elements = $definition->elements($definition->defaultParameters());

        $this->assertSame(['domotics.temperature', 'domotics.consumption'], $this->sources($elements));
        $humidity = $definition->elements(['metrics' => ['humidity'], 'color' => '#FFFFFF']);
        $this->assertSame(['domotics.humidity'], $this->sources($humidity));
        $this->assertSame('{value}%', $humidity[0]->data['format']);
        $this->assertSame('{value}°', $elements[0]->data['format']);
        $this->assertSame('{value}W', $elements[1]->data['format']);
    }

    #[Test]
    public function domotics_period_and_unit_options_pick_the_source_and_the_format(): void
    {
        $definition = (new ModuleRegistry(includeAwaitingData: true))->get(ContentType::Domotics);
        $elements = $definition->elements([
            'metrics' => ['temperature', 'humidity', 'consumption'],
            'period' => 'week',
            'stat' => 'max',
            'temperature_unit' => 'f',
            'consumption_unit' => 'kw',
            'color' => '#FFFFFF',
        ]);

        $this->assertSame(['domotics.temperature.week.max.f', 'domotics.humidity.week.max', 'domotics.consumption.week.max.kw'], $this->sources($elements));
        $this->assertSame(['{value}°F', '{value}%', '{value}kW'], array_map(fn (ModuleElementBlueprint $element): string => $element->data['format'], $elements));

        $now = $definition->elements(['metrics' => ['temperature', 'consumption'], 'temperature_unit' => 'f', 'consumption_unit' => 'kw', 'color' => '#FFFFFF']);
        $this->assertSame(['domotics.temperature.now.value.f', 'domotics.consumption.now.value.kw'], $this->sources($now));

        $total = $definition->elements(['metrics' => ['temperature', 'consumption'], 'period' => 'month', 'stat' => 'total', 'consumption_unit' => 'kw', 'color' => '#FFFFFF']);
        $this->assertSame(['domotics.temperature.month.avg', 'domotics.consumption.month.total'], $this->sources($total));
        $this->assertSame('{value}kWh', $total[1]->data['format']);

        $bare = $definition->elements(['metrics' => ['temperature', 'consumption'], 'show_unit' => false, 'color' => '#FFFFFF']);
        $this->assertSame(['{value}', '{value}'], array_map(fn (ModuleElementBlueprint $element): string => $element->data['format'], $bare));
    }

    #[Test]
    public function every_domotics_source_a_module_can_ask_for_exists(): void
    {
        $registry = app(PreviewSourceRegistry::class);
        $definition = (new ModuleRegistry(includeAwaitingData: true))->get(ContentType::Domotics);

        foreach (['now', 'today', 'week', 'month'] as $period) {
            foreach (['avg', 'min', 'max', 'total'] as $stat) {
                foreach ([false, true] as $imperial) {
                    $elements = $definition->elements([
                        'metrics' => ['temperature', 'humidity', 'consumption'],
                        'period' => $period,
                        'stat' => $stat,
                        'temperature_unit' => $imperial ? 'f' : 'c',
                        'consumption_unit' => $imperial ? 'kw' : 'w',
                        'color' => '#FFFFFF',
                    ]);

                    foreach ($this->sources($elements) as $source) {
                        $this->assertTrue($registry->has($source), $source);
                    }
                }
            }
        }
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
        $this->assertSame(13, $elements[1]->positionY);

        $preview = app(PanelPreview::class)->render($this->scene($elements));

        $this->assertSame('#FF0000', $preview->get(0, 0));
        $this->assertNull($preview->get(0, 2));
        $this->assertSame('#FF0000', $preview->get(15, 13));
    }

    #[Test]
    public function a_long_alert_wraps_onto_several_lines_in_the_color_of_its_level(): void
    {
        $elements = (new AlertModuleDefinition)->elements([
            'message' => "FERMETURE\nEXCEPTIONNELLE",
            'level' => 'warning',
            'behavior' => 'static',
        ]);

        $texts = array_values(array_filter(array_map(
            fn (ModuleElementBlueprint $element): ?string => $element->elementType === ContentElementType::Text
                ? $element->data['text']
                : null,
            $elements,
        )));

        $this->assertSame(['FERMETURE', 'EXCEPTIONN', 'ELLE'], $texts);
        $this->assertSame('#FFA500', $elements[1]->color);

        foreach ($elements as $element) {
            $this->assertElementFits('alert', $element);
        }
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
    public function welcome_text_wraps_onto_several_lines(): void
    {
        $definition = new TextModuleDefinition;
        $message = collect($definition->filamentFields())->firstWhere('key', 'message');
        $elements = $definition->elements([
            'message' => "FERMETURE\nEXCEPTIONNELLE",
            'layout' => 'center',
            'color' => '#FFFFFF',
        ]);
        $short = $definition->elements([
            'message' => 'OK',
            'layout' => 'center',
            'color' => '#FFFFFF',
        ]);

        $this->assertSame('textarea', $message['component']);
        $this->assertSame(['FERMETURE', 'EXCEPTIONN', 'ELLE'], array_map(
            fn (ModuleElementBlueprint $element): string => $element->data['text'],
            $elements,
        ));
        $this->assertSame(Panel::LineBox, $elements[0]->data['size']);
        $this->assertSame('center', $elements[0]->data['align']);
        $this->assertSame('OK', $short[0]->data['text']);
        $this->assertSame(Panel::LineBox * 2, $short[0]->data['size']);

        foreach ([...$elements, ...$short] as $element) {
            $this->assertElementFits('text', $element);
        }
    }

    #[Test]
    public function clock_and_weather_share_one_screen(): void
    {
        $elements = app(ModuleRegistry::class)->get('clock-weather')->elements([
            'city' => 'TROYES',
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
        $this->assertSame('TROYES', $elements[2]->data['text']);
        $this->assertSame(ContentType::Drawing, app(ModuleRegistry::class)->get('clock-weather')->contentType());
    }

    #[Test]
    public function clock_and_weather_follows_the_formats_and_can_hide_the_city(): void
    {
        $elements = app(ModuleRegistry::class)->get('clock-weather')->elements([
            'city' => 'TROYES',
            'time_format' => 'H:i:s',
            'temperature_format' => '{value}°',
            'show_temperature' => true,
            'show_city' => false,
            'show_conditions' => true,
            'color' => '#FFFFFF',
        ]);

        $this->assertSame(['datetime.time', 'weather.temperature', 'weather.conditions'], $this->sources($elements));
        $this->assertSame('H:i:s', $elements[0]->data['format']);
        $this->assertSame('{value}°', $elements[1]->data['format']);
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
