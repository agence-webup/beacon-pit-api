<?php

namespace Tests\Feature;

use App\Filament\Pages\Configuration;
use App\Filament\Resources\Displays\Pages\EditDisplay;
use App\Models\Alert;
use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayFrame;
use App\Models\DisplayHistory;
use App\Models\Setting;
use App\Models\User;
use App\Support\Display\DisplayAlertOverlay;
use App\Support\Display\DisplayBlink;
use App\Support\Display\DisplayBroadcaster;
use App\Support\Display\DisplayTransition;
use App\Support\Modules\ContentModuleSync;
use App\Support\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ConfigurationTest extends TestCase
{
    use RefreshDatabase;

    // --- Access ---

    #[Test]
    public function a_guest_and_a_regular_user_cannot_reach_the_configuration(): void
    {
        $this->get('/admin/configuration')->assertRedirect(route('filament.admin.auth.login'));

        $this->actingAs(User::factory()->create());
        $this->get('/admin/configuration')->assertForbidden();
        $this->get('/admin')->assertDontSee('/admin/configuration');
    }

    #[Test]
    public function an_administrator_reaches_the_configuration_from_the_menu(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get('/admin')->assertSee('/admin/configuration');
        $this->get('/admin/configuration')->assertOk()->assertSee('Transition par défaut');
    }

    // --- The page ---

    #[Test]
    public function the_page_starts_with_the_defaults(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(Configuration::class)->assertFormSet([
            'transition_type' => 'fade',
            'transition_duration_ms' => 400,
            'blink_on_ms' => 600,
            'blink_off_ms' => 400,
            'domotics_fresh_minutes' => 30,
            'live_modules_refresh_seconds' => 30,
            'history_retention_days' => 90,
            'events_retention_days' => 30,
            'orders_retention_days' => 365,
            'alerts_retention_days' => 90,
        ]);
    }

    #[Test]
    public function saving_stores_the_values_and_the_code_uses_them_at_once(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(Configuration::class)
            ->fillForm([
                'transition_type' => 'slide',
                'transition_direction' => 'up',
                'transition_duration_ms' => 800,
                'blink_on_ms' => 900,
                'blink_off_ms' => 300,
                'domotics_fresh_minutes' => 10,
                'live_modules_refresh_seconds' => 15,
                'history_retention_days' => 30,
                'events_retention_days' => 14,
                'orders_retention_days' => 180,
                'alerts_retention_days' => 7,
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Configuration enregistrée');

        $this->assertSame(['type' => 'slide', 'direction' => 'up', 'duration_ms' => 800], DisplayTransition::default());
        $this->assertSame(['on_ms' => 900, 'off_ms' => 300], DisplayBlink::default());
        $this->assertSame(10, Settings::get('domotics.fresh_minutes'));
        $this->assertSame(15, Settings::get('live_modules.refresh_seconds'));
        $this->assertSame(30, Settings::get('history.retention_days'));
        $this->assertSame(14, Settings::get('events.retention_days'));
        $this->assertSame(180, Settings::get('orders.retention_days'));
        $this->assertSame(7, Settings::get('alerts.retention_days'));
    }

    #[Test]
    public function values_out_of_bounds_are_refused(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(Configuration::class)
            ->fillForm(['transition_duration_ms' => 50, 'blink_on_ms' => 99999, 'domotics_fresh_minutes' => 0, 'history_retention_days' => 0])
            ->call('save')
            ->assertHasFormErrors(['transition_duration_ms', 'blink_on_ms', 'domotics_fresh_minutes', 'history_retention_days']);

        $this->assertSame(0, Setting::query()->count());
    }

    #[Test]
    public function resetting_goes_back_to_the_defaults(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Settings::set(['transition.type' => 'none', 'blink.on_ms' => 1000]);

        Livewire::test(Configuration::class)->callAction('reset')->assertFormSet(['transition_type' => 'fade', 'blink_on_ms' => 600]);

        $this->assertSame(0, Setting::query()->count());
    }

    // --- Settings ---

    #[Test]
    public function an_unknown_setting_is_an_error_and_unknown_keys_are_not_stored(): void
    {
        Settings::set(['nonsense' => 1, 'blink.on_ms' => 700]);

        $this->assertSame(['blink.on_ms'], Setting::query()->pluck('key')->all());
        $this->expectException(\InvalidArgumentException::class);
        Settings::get('nonsense');
    }

    #[Test]
    public function the_env_still_provides_the_defaults_until_a_value_is_saved(): void
    {
        config(['senders.domotics.fresh_minutes' => 12]);

        $this->assertSame(12, Settings::get('domotics.fresh_minutes'));

        Settings::set(['domotics.fresh_minutes' => 45]);

        $this->assertSame(45, Settings::get('domotics.fresh_minutes'));
    }

    // --- Effects ---

    #[Test]
    public function the_system_transition_applies_to_the_fixed_display_and_none_removes_it(): void
    {
        $display = Display::factory()->create();
        $content = app(ContentModuleSync::class)->sync(Content::factory()->create(['enabled' => true]), 'text', ['message' => 'A']);
        $broadcaster = app(DisplayBroadcaster::class);

        Settings::set(['transition.type' => 'slide', 'transition.direction' => 'right', 'transition.duration_ms' => 700]);
        $this->assertSame(['type' => 'slide', 'direction' => 'right', 'duration_ms' => 700], $broadcaster->show($display, $content)['transition']);

        Settings::set(['transition.type' => 'none']);
        $this->assertArrayNotHasKey('transition', $broadcaster->show($display, $content));

        $broadcaster->stop($display);
        $this->assertArrayNotHasKey('transition', DisplayFrame::query()->latest('id')->first()->payload);
    }

    #[Test]
    public function a_display_can_have_its_own_default_transition(): void
    {
        $plain = Display::factory()->create();
        $custom = Display::factory()->create(['transition_type' => 'slide', 'transition_direction' => 'down', 'transition_duration_ms' => 250]);
        $silent = Display::factory()->create(['transition_type' => 'none']);
        $partial = Display::factory()->create(['transition_type' => 'slide']);

        $this->assertSame(['type' => 'fade', 'duration_ms' => 400], DisplayTransition::defaultFor($plain));
        $this->assertSame(['type' => 'slide', 'direction' => 'down', 'duration_ms' => 250], DisplayTransition::defaultFor($custom));
        $this->assertNull(DisplayTransition::defaultFor($silent));
        $this->assertSame(['type' => 'slide', 'direction' => 'left', 'duration_ms' => 400], DisplayTransition::defaultFor($partial->id));
        $this->assertSame(['type' => 'fade', 'duration_ms' => 400], DisplayTransition::defaultFor(null));
    }

    #[Test]
    public function the_display_form_saves_its_transition_and_the_panel_uses_it(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $display = Display::factory()->for($user)->create();
        $content = app(ContentModuleSync::class)->sync(Content::factory()->create(['enabled' => true]), 'text', ['message' => 'A']);

        Livewire::test(EditDisplay::class, ['record' => $display->getRouteKey()])
            ->fillForm(['transition_type' => 'slide', 'transition_direction' => 'up', 'transition_duration_ms' => 600])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('slide', $display->fresh()->transition_type);
        $this->assertSame(['type' => 'slide', 'direction' => 'up', 'duration_ms' => 600], app(DisplayBroadcaster::class)->show($display->fresh(), $content)['transition']);
    }

    #[Test]
    public function a_display_transition_outside_the_bounds_is_refused(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $display = Display::factory()->for($user)->create();

        Livewire::test(EditDisplay::class, ['record' => $display->getRouteKey()])
            ->fillForm(['transition_type' => 'fade', 'transition_duration_ms' => 20])
            ->call('save')
            ->assertHasFormErrors(['transition_duration_ms']);
    }

    #[Test]
    public function the_blinking_rhythm_comes_from_the_configuration(): void
    {
        Settings::set(['blink.on_ms' => 1000, 'blink.off_ms' => 500]);
        Display::factory()->create();
        Alert::factory()->create(['level' => 'critical']);

        app(DisplayAlertOverlay::class)->tick();

        $this->assertSame(['on_ms' => 1000, 'off_ms' => 500], DisplayFrame::query()->sole()->payload['blink']);
    }

    #[Test]
    public function the_retention_settings_decide_what_is_pruned(): void
    {
        $display = Display::factory()->create();
        app(DisplayBroadcaster::class)->show($display, app(ContentModuleSync::class)->sync(Content::factory()->create(['enabled' => true]), 'text', ['message' => 'A']));
        DisplayHistory::query()->update(['created_at' => now()->subDays(10)]);
        $old = Alert::factory()->create(['resolved_at' => now()->subDays(10)]);
        $active = Alert::factory()->create(['resolved_at' => null, 'occurred_at' => now()->subDays(100)]);

        $this->artisan('model:prune', ['--model' => [DisplayHistory::class, Alert::class]])->assertSuccessful();
        $this->assertSame(1, DisplayHistory::query()->count(), 'kept: 90 days by default');
        $this->assertModelExists($old);

        Settings::set(['history.retention_days' => 5, 'alerts.retention_days' => 5]);
        $this->artisan('model:prune', ['--model' => [DisplayHistory::class, Alert::class]])->assertSuccessful();

        $this->assertSame(0, DisplayHistory::query()->count());
        $this->assertModelMissing($old);
        $this->assertModelExists($active);
    }
}
