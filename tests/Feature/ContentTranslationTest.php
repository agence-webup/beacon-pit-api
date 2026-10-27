<?php

namespace Tests\Feature;

use App\Filament\Resources\Contents\Pages\EditContent;
use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayFrame;
use App\Models\User;
use App\Support\Display\DisplayBroadcaster;
use App\Support\Locale;
use App\Support\Modules\ContentModuleFormState;
use App\Support\Modules\ContentModuleSync;
use App\Support\Preview\BitmapFont;
use App\Support\Preview\ModulePreview;
use App\Support\Preview\PanelPreview;
use App\Support\Preview\PreviewSourceRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What a panel draws follows its language: the texts an author wrote per language, the texts of the modules and the
 * way dates and accents are drawn.
 */
class ContentTranslationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_text_written_in_several_languages_is_stored_with_each_of_them(): void
    {
        $content = $this->textContent(['fr' => 'BONJOUR', 'en' => 'HELLO']);

        // The database keeps a JSON object's keys in its own order, so only the pairs are compared.
        $this->assertEquals(['fr' => 'BONJOUR', 'en' => 'HELLO'], $content->moduleSettings()->parameters['message']);
    }

    #[Test]
    public function a_text_written_only_in_french_is_stored_as_before(): void
    {
        $content = $this->textContent(['fr' => 'BONJOUR', 'en' => '']);

        $this->assertSame('BONJOUR', $content->moduleSettings()->parameters['message']);
    }

    #[Test]
    public function the_stored_elements_are_drawn_in_french(): void
    {
        $content = $this->textContent(['fr' => 'BONJOUR', 'en' => 'HELLO']);

        $this->assertSame(['BONJOUR'], $content->elements->pluck('data.text')->all());
    }

    #[Test]
    public function a_text_without_its_french_version_is_refused(): void
    {
        try {
            $this->textContent(['en' => 'HELLO']);
            $this->fail('The text without French was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('message.fr', $exception->errors());
        }
    }

    #[Test]
    public function a_translation_longer_than_the_panel_allows_is_refused(): void
    {
        try {
            $this->textContent(['fr' => 'BONJOUR', 'en' => str_repeat('A', 41)]);
            $this->fail('The long translation was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('message.en', $exception->errors());
        }
    }

    #[Test]
    public function a_panel_draws_the_text_in_its_language(): void
    {
        $content = $this->textContent(['fr' => 'BONJOUR', 'en' => 'HELLO']);

        $english = Locale::using('en', fn (): string => app(PanelPreview::class)->renderContent($content)->toSvg());

        $this->assertSame(app(ModulePreview::class)->svg('text', ['message' => 'HELLO'], 1), $english);
    }

    #[Test]
    public function a_panel_falls_back_to_french_for_a_language_that_was_not_written(): void
    {
        $content = $this->textContent(['fr' => 'BONJOUR', 'en' => 'HELLO']);

        $italian = Locale::using('it', fn (): string => app(PanelPreview::class)->renderContent($content)->toSvg());

        $this->assertSame(app(ModulePreview::class)->svg('text', ['message' => 'BONJOUR'], 1), $italian);
    }

    #[Test]
    public function the_language_is_put_back_once_the_panel_is_drawn(): void
    {
        $content = $this->textContent(['fr' => 'BONJOUR', 'en' => 'HELLO']);

        Locale::using('en', fn () => app(PanelPreview::class)->renderContent($content));

        $this->assertSame('fr', app()->getLocale());
    }

    #[Test]
    public function a_content_sent_to_a_display_is_drawn_in_the_language_of_that_display(): void
    {
        $content = $this->textContent(['fr' => 'BONJOUR', 'en' => 'HELLO']);
        $english = Display::factory()->create(['locale' => 'en']);
        $french = Display::factory()->create(['locale' => 'fr']);

        app(DisplayBroadcaster::class)->show($english, $content);
        app(DisplayBroadcaster::class)->show($french, $content);

        $pixels = fn (Display $display): array => DisplayFrame::query()->where('display_id', $display->id)->sole()->payload['pixels'];

        $this->assertNotSame($pixels($french), $pixels($english));
        $this->assertSame('fr', app()->getLocale());
    }

    #[Test]
    public function the_settings_of_a_content_name_the_language_of_each_text(): void
    {
        $lines = app(ContentModuleFormState::class)->parameterLines('text', ['message' => ['en' => 'HELLO', 'fr' => 'BONJOUR']]);

        $this->assertSame(__('Texte').' : FR BONJOUR / EN HELLO', $lines[0]);
    }

    #[Test]
    public function the_editor_saves_the_text_of_each_language(): void
    {
        $this->actingAs(User::factory()->create());
        $content = $this->textContent(['fr' => 'BONJOUR']);

        Livewire::test(EditContent::class, ['record' => $content->getRouteKey()])
            ->assertFormSet(['parameters.message.fr' => 'BONJOUR'])
            ->fillForm(['parameters' => ['message' => ['fr' => 'BONJOUR', 'en' => 'HELLO', 'es' => '']]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(['fr' => 'BONJOUR', 'en' => 'HELLO'], $content->fresh()->moduleSettings()->parameters['message']);
    }

    #[Test]
    public function the_editor_requires_the_french_text(): void
    {
        $this->actingAs(User::factory()->create());
        $content = $this->textContent(['fr' => 'BONJOUR']);

        Livewire::test(EditContent::class, ['record' => $content->getRouteKey()])
            ->fillForm(['parameters' => ['message' => ['fr' => '', 'en' => 'HELLO']]])
            ->call('save')
            ->assertHasFormErrors(['parameters.message.fr']);
    }

    #[Test]
    public function the_weather_conditions_follow_the_language(): void
    {
        Cache::flush();
        config(['services.openweather.key' => 'test-key', 'services.openweather.city' => 'Troyes,FR']);
        Http::fake(['api.openweathermap.org/*' => Http::response([
            'name' => 'Troyes',
            'main' => ['temp' => 21.4, 'humidity' => 55],
            'weather' => [['main' => 'Rain']],
            'wind' => ['speed' => 5],
            'coord' => ['lat' => 48.29, 'lon' => 4.07],
        ])]);
        $at = Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris');

        $conditions = fn (string $locale): string => Locale::using($locale, fn (): string => app(PreviewSourceRegistry::class)->resolve('weather.conditions', '{value}', $at));

        $this->assertSame('PLUIE', $conditions('fr'));
        $this->assertSame('RAIN', $conditions('en'));
        $this->assertSame('LLUVIA', $conditions('es'));
        $this->assertSame('REGEN', $conditions('de'));
        $this->assertSame('PIOGGIA', $conditions('it'));
    }

    #[Test]
    public function every_language_names_every_weather_condition_within_the_width_of_the_panel(): void
    {
        $french = require base_path('lang/fr/weather.php');

        foreach (Locale::all() as $locale) {
            $conditions = require base_path("lang/{$locale}/weather.php");

            $this->assertSame(array_keys($french['conditions']), array_keys($conditions['conditions']), $locale);

            foreach ($conditions['conditions'] as $condition => $label) {
                $this->assertMatchesRegularExpression('/^[A-Z]{1,10}$/', $label, "{$locale} {$condition}");
            }
        }
    }

    #[Test]
    public function german_umlauts_are_drawn_the_german_way_and_the_other_languages_lose_the_accent(): void
    {
        $font = app(BitmapFont::class);

        $this->assertSame('GRUESSE', Locale::using('de', fn (): string => $font->normalize('GRÜSSE')));
        $this->assertSame('STRASSE', Locale::using('de', fn (): string => $font->normalize('STRAßE')));
        $this->assertSame('Strasse', Locale::using('de', fn (): string => $font->normalize('Straße')));
        $this->assertSame('GRUSSE', Locale::using('en', fn (): string => $font->normalize('GRÜSSE')));
        $this->assertSame('ESPANA', Locale::using('es', fn (): string => $font->normalize('ESPAÑA')));
        $this->assertSame('12°C 5€', Locale::using('fr', fn (): string => $font->normalize('12°C 5€')));
    }

    #[Test]
    public function the_date_of_a_panel_is_written_the_way_its_language_writes_it(): void
    {
        $at = Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris');
        $date = fn (string $locale): string => Locale::using($locale, fn (): string => app(PreviewSourceRegistry::class)->resolve('datetime.date', null, $at));

        $this->assertSame('29/09/2026', $date('fr'));
        $this->assertSame('29/09/2026', $date('en'));
        $this->assertSame('29.09.2026', $date('de'));
    }

    /**
     * @param  array<string, string>  $message
     */
    private function textContent(array $message): Content
    {
        return app(ContentModuleSync::class)->sync(Content::factory()->create(['name' => 'Accueil']), 'text', ['message' => $message]);
    }
}
