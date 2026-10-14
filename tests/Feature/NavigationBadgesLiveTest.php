<?php

namespace Tests\Feature;

use App\Events\NavigationBadgesChanged;
use App\Models\Alert;
use App\Models\Display;
use App\Models\DisplayEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * The counters of the admin menu follow the alerts and the display errors without a page reload (Laravel Reverb).
 */
class NavigationBadgesLiveTest extends TestCase
{
    use RefreshDatabase;

    private function reverb(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
            'broadcasting.browser' => ['host' => null, 'port' => 8081, 'scheme' => 'http'],
        ]);

        // The channels were registered at boot on the `null` broadcaster of the test environment: register them again
        // on the Reverb one.
        require base_path('routes/channels.php');
    }

    private function displayEvent(string $type): DisplayEvent
    {
        return DisplayEvent::query()->create(['display_id' => Display::factory()->create()->id, 'type' => $type]);
    }

    // --- Events ---

    #[Test]
    public function an_alert_that_is_raised_resolved_or_deleted_refreshes_the_menu(): void
    {
        $this->reverb();
        Event::fake([NavigationBadgesChanged::class]);

        $alert = Alert::factory()->create();
        Event::assertDispatchedTimes(NavigationBadgesChanged::class, 1);

        $alert->resolve();
        Event::assertDispatchedTimes(NavigationBadgesChanged::class, 2);

        $alert->delete();
        Event::assertDispatchedTimes(NavigationBadgesChanged::class, 3);
    }

    #[Test]
    public function only_an_error_of_the_journal_refreshes_the_menu(): void
    {
        $this->reverb();
        Event::fake([NavigationBadgesChanged::class]);

        $this->displayEvent(DisplayEvent::Shown);
        $this->displayEvent(DisplayEvent::Connected);
        Event::assertNotDispatched(NavigationBadgesChanged::class);

        $error = $this->displayEvent(DisplayEvent::Error);
        Event::assertDispatchedTimes(NavigationBadgesChanged::class, 1);

        $error->delete();
        Event::assertDispatchedTimes(NavigationBadgesChanged::class, 2);
    }

    #[Test]
    public function nothing_is_broadcast_when_reverb_is_not_the_broadcaster(): void
    {
        Event::fake([NavigationBadgesChanged::class]);

        Alert::factory()->create();
        $this->displayEvent(DisplayEvent::Error);

        Event::assertNotDispatched(NavigationBadgesChanged::class);
    }

    #[Test]
    public function an_unreachable_reverb_never_breaks_what_raised_the_change(): void
    {
        $this->reverb();
        Event::listen(NavigationBadgesChanged::class, fn () => throw new RuntimeException('Connection refused'));

        $alert = Alert::factory()->create();
        $error = $this->displayEvent(DisplayEvent::Error);

        $this->assertTrue($alert->exists);
        $this->assertTrue($error->exists);
    }

    #[Test]
    public function publishing_to_reverb_gives_up_within_seconds(): void
    {
        $options = config('broadcasting.connections.reverb.client_options');

        $this->assertLessThanOrEqual(2, $options['timeout']);
        $this->assertLessThanOrEqual(1, $options['connect_timeout']);
    }

    // --- Channel ---

    #[Test]
    public function a_guest_cannot_listen_to_the_menu_channel(): void
    {
        $this->reverb();

        $this->postJson('/broadcasting/auth', $this->subscription())->assertForbidden();
    }

    #[Test]
    public function a_deactivated_user_cannot_listen_to_the_menu_channel(): void
    {
        $this->reverb();

        $this->actingAs(User::factory()->inactive()->create())->postJson('/broadcasting/auth', $this->subscription())->assertForbidden();
    }

    #[Test]
    public function an_active_user_can_listen_to_the_menu_channel(): void
    {
        $this->reverb();

        $this->actingAs(User::factory()->create())->postJson('/broadcasting/auth', $this->subscription())
            ->assertOk()
            ->assertJsonStructure(['auth']);
    }

    /**
     * @return array<string, string>
     */
    private function subscription(): array
    {
        return ['socket_id' => '1234.5678', 'channel_name' => 'private-admin.navigation'];
    }

    // --- Counters ---

    #[Test]
    public function the_counters_endpoint_needs_a_login(): void
    {
        $this->getJson('/admin/navigation-badges')->assertUnauthorized();
    }

    #[Test]
    public function the_counters_endpoint_renders_a_badge_per_entry_and_an_empty_string_when_there_is_none(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $quiet = $this->getJson('/admin/navigation-badges')->assertOk();
        $this->assertSame('', $quiet->json(url('/admin/alerts')));
        $this->assertSame('', $quiet->json(url('/admin/display-events')));

        Alert::factory()->create(['level' => 'critical']);
        Alert::factory()->create(['level' => 'warning']);
        Alert::factory()->create(['resolved_at' => now()]);
        $this->displayEvent(DisplayEvent::Error);

        $busy = $this->getJson('/admin/navigation-badges')->assertOk();
        $alerts = $busy->json(url('/admin/alerts'));
        $this->assertStringContainsString('fi-sidebar-item-badge-ctn', $alerts);
        $this->assertStringContainsString('fi-color-danger', $alerts);
        $this->assertMatchesRegularExpression('/>\s*2\s*</', $alerts);
        $this->assertMatchesRegularExpression('/>\s*1\s*</', $busy->json(url('/admin/display-events')));
    }

    // --- Page ---

    #[Test]
    public function the_admin_loads_the_live_client_and_allows_its_socket_only_with_reverb(): void
    {
        $this->actingAs(User::factory()->create());

        $off = $this->get('/admin');
        $off->assertDontSee('beaconPitLive', false);
        $this->assertStringContainsString("connect-src 'self';", $off->headers->get('Content-Security-Policy'));

        $this->reverb();
        $on = $this->get('/admin');
        $on->assertSee('window.beaconPitLive', false)->assertSee('navigation-badges', false);
        $this->assertStringContainsString("connect-src 'self' ws://localhost:8081;", $on->headers->get('Content-Security-Policy'));
    }

    #[Test]
    public function behind_the_reverse_proxy_the_policy_needs_no_extra_origin(): void
    {
        $this->reverb();
        config(['broadcasting.browser' => ['host' => null, 'port' => 443, 'scheme' => 'https']]);

        $policy = $this->actingAs(User::factory()->create())->get('/admin')->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("connect-src 'self';", $policy);
    }
}
