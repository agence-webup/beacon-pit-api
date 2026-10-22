<?php

namespace Tests\Unit\Modules;

use App\Models\Composition;
use App\Models\User;
use App\Support\ContentType;
use App\Support\Modules\ContentModuleFormState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ContentModuleFormStateTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function preset_parameters_stay_when_the_form_sets_another_allowed_value(): void
    {
        $resolved = app(ContentModuleFormState::class)->resolve('clock', null, [
            'color' => '#FF0000',
            'city' => 'TROYES',
        ]);

        $this->assertSame('datetime', $resolved['module']);
        $this->assertSame('time', $resolved['parameters']['display']);
        $this->assertSame('#FF0000', $resolved['parameters']['color']);
        $this->assertArrayNotHasKey('city', $resolved['parameters']);
    }

    #[Test]
    public function a_choice_with_nothing_to_show_says_so_and_a_composition_shows_the_latest_one(): void
    {
        $thumbnail = fn (string $label): string => collect(app(ContentModuleFormState::class)->choices())->firstWhere('label', $label)['svg'];

        $this->assertStringContainsString('#808080', $thumbnail('Composition'));
        $this->assertStringContainsString('#808080', $thumbnail('Pixel art'));

        Composition::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Vitrine',
            'widgets' => [['id' => 'a', 'kind' => 'rectangle', 'x' => 0, 'y' => 0, 'w' => 0.5, 'h' => 0.5, 'color' => '#FF0000']],
        ]);

        $this->assertStringContainsString('#FF0000', $thumbnail('Composition'));
        $this->assertStringNotContainsString('#808080', $thumbnail('Composition'));
    }

    #[Test]
    public function null_parameter_keeps_the_module_default(): void
    {
        $resolved = app(ContentModuleFormState::class)->resolve('datetime', null, [
            'color' => null,
        ]);

        $this->assertSame('#FFFFFF', $resolved['parameters']['color']);
    }

    #[Test]
    public function parameter_lines_list_each_field_once(): void
    {
        $lines = app(ContentModuleFormState::class)->parameterLines('weather', [
            'city' => 'TROYES',
        ]);

        $this->assertSame('Ville : TROYES', $lines[0]);
        $this->assertCount(7, $lines);
    }

    #[Test]
    public function saved_weather_content_fills_the_weather_preset(): void
    {
        $filled = app(ContentModuleFormState::class)->fill([
            'settings' => [
                'module' => ContentType::Weather,
                'parameters' => [
                    'city' => 'TROYES',
                ],
            ],
        ]);

        $this->assertSame('weather', $filled['preset']);
        $this->assertSame('TROYES', $filled['parameters']['city']);
    }

    #[Test]
    public function saved_clock_content_fills_the_clock_preset(): void
    {
        $filled = app(ContentModuleFormState::class)->fill([
            'settings' => [
                'module' => ContentType::Datetime,
                'parameters' => [
                    'display' => 'time',
                ],
            ],
        ]);

        $this->assertSame('clock', $filled['preset']);
    }

    #[Test]
    public function choices_offer_only_prefabricated_presets(): void
    {
        $keys = app(ContentModuleFormState::class)->choiceKeys();

        $this->assertContains('weather', $keys);
        $this->assertNotContains(ContentModuleFormState::Custom, $keys);
        $this->assertNotContains(ContentModuleFormState::Free, $keys);
    }

    #[Test]
    public function free_choice_clears_the_module(): void
    {
        $resolved = app(ContentModuleFormState::class)->resolve(ContentModuleFormState::Free, 'weather', [
            'city' => 'TROYES',
        ]);

        $this->assertNull($resolved['module']);
        $this->assertSame([], $resolved['parameters']);
    }
}
