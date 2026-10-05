<?php

namespace Tests\Feature;

use App\Filament\Resources\Displays\Pages\ViewDisplay;
use App\Models\Display;
use App\Models\DisplayEvent;
use App\Models\User;
use App\Support\Display\DisplayWebSocketSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DisplayClientStatusTest extends TestCase
{
    use RefreshDatabase;

    private const Token = 'token-display-01-0123456789abcdef';

    private Display $display;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-10-05 12:00:00', 'Europe/Paris'));
        $this->display = Display::factory()->create(['identifier' => 'display-01']);
        $this->display->forceFill(['token_hash' => hash('sha256', self::Token)])->save();
    }

    #[Test]
    public function a_status_is_stored_on_the_display_and_counts_as_activity(): void
    {
        $session = $this->authenticatedSession();
        $session->display()->forceFill(['last_seen_at' => now()->subHour()])->save();

        $session->receive($this->statusMessage());

        $display = $this->display->fresh();
        $this->assertSame('1.4.0', $display->client_version);
        $this->assertSame('v24.1.0', $display->client_status['node_version']);
        $this->assertSame(3600, $display->client_status['uptime_seconds']);
        $this->assertTrue(Carbon::parse($display->client_status['started_at'])->equalTo(now()->subHour()));
        $this->assertTrue($display->client_status['led_enabled']);
        $this->assertSame(60, $display->client_status['brightness']);
        $this->assertNull($display->client_status['last_error']);
        $this->assertTrue(now()->equalTo($display->client_status_at));
        $this->assertTrue(now()->equalTo($display->last_seen_at));
    }

    #[Test]
    public function a_status_before_authentication_is_refused_and_stores_nothing(): void
    {
        $reply = (new DisplayWebSocketSession)->receive($this->statusMessage());

        $this->assertTrue($reply->close);
        $this->assertNull($this->display->fresh()->client_version);
    }

    #[Test]
    public function a_status_with_another_protocol_version_is_ignored(): void
    {
        $session = $this->authenticatedSession();

        $session->receive([...$this->statusMessage(), 'protocol_version' => 2]);

        $this->assertNull($this->display->fresh()->client_version);
    }

    #[Test]
    public function the_values_are_shortened_and_bounded_and_unknown_fields_are_ignored(): void
    {
        $session = $this->authenticatedSession();

        $session->receive([
            ...$this->statusMessage(),
            'app_version' => str_repeat('v', 100),
            'brightness' => 500,
            'uptime_seconds' => -10,
            'is_admin' => true,
            'token_hash' => 'stolen',
            'last_error' => ['message' => str_repeat('e', 2000), 'at' => '2026-10-05T10:00:00Z'],
        ]);

        $display = $this->display->fresh();
        $this->assertSame(32, strlen($display->client_version));
        $this->assertSame(100, $display->client_status['brightness']);
        $this->assertSame(0, $display->client_status['uptime_seconds']);
        $this->assertSame(500, strlen($display->client_status['last_error']['message']));
        $this->assertNotSame('stolen', $display->token_hash);
        $this->assertArrayNotHasKey('is_admin', $display->client_status);
    }

    #[Test]
    public function a_junk_status_does_not_break_anything(): void
    {
        $session = $this->authenticatedSession();

        $session->receive(['type' => 'status', 'protocol_version' => 1, 'app_version' => ['x'], 'uptime_seconds' => 'long', 'brightness' => 'high', 'led_enabled' => 'yes', 'last_error' => 'oops']);

        $display = $this->display->fresh();
        $this->assertNull($display->client_version);
        $this->assertNull($display->client_status['uptime_seconds']);
        $this->assertNull($display->client_status['brightness']);
        $this->assertNull($display->client_status['led_enabled']);
        $this->assertNull($display->client_status['last_error']);
    }

    #[Test]
    public function a_new_error_reaches_the_activity_feed_once(): void
    {
        $session = $this->authenticatedSession();
        $error = ['message' => 'Invalid display: pixel out of bounds', 'at' => '2026-10-05T11:59:00.000Z'];

        $session->receive([...$this->statusMessage(), 'last_error' => $error]);
        $session->receive([...$this->statusMessage(), 'last_error' => $error]);

        $events = DisplayEvent::query()->where('display_id', $this->display->id)->get();
        $this->assertCount(1, $events);
        $this->assertSame(DisplayEvent::Error, $events->first()->type);
        $this->assertSame('Raspberry : Invalid display: pixel out of bounds', $events->first()->message);

        $session->receive([...$this->statusMessage(), 'last_error' => [...$error, 'at' => '2026-10-05T12:00:30.000Z']]);

        $this->assertSame(2, DisplayEvent::query()->count());
    }

    #[Test]
    public function the_display_page_shows_what_the_raspberry_reported(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->display->forceFill(['user_id' => $user->id])->save();
        $this->authenticatedSession()->receive([...$this->statusMessage(), 'last_error' => ['message' => 'Matrice absente', 'at' => '2026-10-05T11:00:00Z']]);

        Livewire::test(ViewDisplay::class, ['record' => $this->display->getRouteKey()])
            ->assertSee('1.4.0')
            ->assertSee('v24.1.0')
            ->assertSee('Actif')
            ->assertSee('60 %')
            ->assertSee('Matrice absente');
    }

    #[Test]
    public function the_display_page_says_so_when_nothing_was_ever_reported(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->display->forceFill(['user_id' => $user->id])->save();

        Livewire::test(ViewDisplay::class, ['record' => $this->display->getRouteKey()])
            ->assertSee('Inconnue (jamais reçue)')
            ->assertSee('Aucun');
    }

    #[Test]
    public function an_old_report_is_marked_as_such_and_its_error_is_no_longer_news(): void
    {
        $this->authenticatedSession()->receive([...$this->statusMessage(), 'last_error' => ['message' => 'Matrice absente', 'at' => '2026-10-05T11:00:00Z']]);
        $this->assertNotNull($this->display->fresh()->clientLastError());

        $this->travel(10)->minutes();

        $display = $this->display->fresh();
        $this->assertFalse($display->hasRecentClientStatus());
        $this->assertNull($display->clientLastError());
    }

    private function authenticatedSession(): DisplayWebSocketSession
    {
        $session = new DisplayWebSocketSession;
        $reply = $session->receive(['type' => 'hello', 'protocol_version' => 1, 'identifier' => 'display-01', 'token' => self::Token]);
        $this->assertFalse($reply->close);

        return $session;
    }

    /**
     * @return array<string, mixed>
     */
    private function statusMessage(): array
    {
        return [
            'type' => 'status',
            'protocol_version' => 1,
            'app_version' => '1.4.0',
            'node_version' => 'v24.1.0',
            'uptime_seconds' => 3600,
            'led_enabled' => true,
            'brightness' => 60,
            'last_error' => null,
        ];
    }
}
