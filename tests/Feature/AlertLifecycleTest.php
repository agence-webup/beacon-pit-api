<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\AuthorizedSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AlertLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private AuthorizedSender $sender;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sender = AuthorizedSender::factory()->create();
        $this->token = $this->sender->generateToken();
    }

    private function raise(array $override = [], ?string $token = null)
    {
        return $this->withToken($token ?? $this->token)->postJson('/api/alerts', array_merge([
            'external_id' => 'db-down', 'level' => 'critical', 'title' => 'Base hors ligne',
        ], $override));
    }

    #[Test]
    public function a_new_alert_is_active(): void
    {
        $this->raise()->assertCreated();

        $this->assertTrue(Alert::query()->sole()->isActive());
    }

    #[Test]
    public function raising_the_same_external_id_updates_the_alert_instead_of_duplicating_it(): void
    {
        $this->raise()->assertCreated();
        $this->raise(['level' => 'warning', 'title' => 'Base lente'])->assertOk();

        $alert = Alert::query()->sole();
        $this->assertSame(['warning', 'Base lente'], [$alert->level, $alert->title]);
    }

    #[Test]
    public function two_senders_may_use_the_same_external_id(): void
    {
        $other = AuthorizedSender::factory()->create();

        $this->raise()->assertCreated();
        $this->raise([], $other->generateToken())->assertCreated();

        $this->assertSame(2, Alert::query()->count());
    }

    #[Test]
    public function the_sender_can_resolve_its_alert_and_a_new_raise_reopens_it(): void
    {
        $this->raise()->assertCreated();

        $this->withToken($this->token)->postJson('/api/alerts/db-down/resolve')
            ->assertOk()
            ->assertJsonStructure(['id', 'resolved_at']);
        $this->assertFalse(Alert::query()->sole()->isActive());
        $this->assertSame(0, Alert::query()->active()->count());

        $this->raise()->assertOk();
        $this->assertTrue(Alert::query()->sole()->isActive());
    }

    #[Test]
    public function an_active_alert_posted_again_keeps_its_date_and_a_reopened_one_gets_a_new_date(): void
    {
        $this->travelTo(now()->startOfSecond());
        $this->raise()->assertCreated();
        $occurredAt = Alert::query()->sole()->occurred_at;

        $this->travel(10)->minutes();
        $this->raise()->assertOk();

        $this->assertTrue($occurredAt->equalTo(Alert::query()->sole()->occurred_at));

        $this->withToken($this->token)->postJson('/api/alerts/db-down/resolve')->assertOk();
        $this->raise()->assertOk();

        $this->assertTrue(Alert::query()->sole()->occurred_at->greaterThan($occurredAt));
    }

    #[Test]
    public function an_occurred_at_given_by_the_sender_is_always_applied(): void
    {
        $this->raise()->assertCreated();
        $this->raise(['occurred_at' => '2026-10-01T08:00:00Z'])->assertOk();

        $this->assertSame('2026-10-01 08:00:00', Alert::query()->sole()->occurred_at->utc()->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function resolving_twice_keeps_the_first_resolution_date(): void
    {
        $this->raise()->assertCreated();
        $this->travelTo(now()->subHour());
        $this->withToken($this->token)->postJson('/api/alerts/db-down/resolve')->assertOk();
        $first = Alert::query()->sole()->resolved_at;
        $this->travelBack();

        $this->withToken($this->token)->postJson('/api/alerts/db-down/resolve')->assertOk();

        $this->assertTrue($first->equalTo(Alert::query()->sole()->resolved_at));
    }

    #[Test]
    public function a_sender_cannot_resolve_the_alert_of_another_sender(): void
    {
        $this->raise()->assertCreated();
        $other = AuthorizedSender::factory()->create();

        $this->withToken($other->generateToken())->postJson('/api/alerts/db-down/resolve')->assertNotFound();
        $this->withToken($this->token)->postJson('/api/alerts/unknown/resolve')->assertNotFound();
        $this->assertTrue(Alert::query()->sole()->isActive());
    }

    #[Test]
    public function resolving_needs_the_alerts_ability(): void
    {
        $limited = AuthorizedSender::factory()->allowing(['orders'])->create();

        $this->postJson('/api/alerts/db-down/resolve')->assertUnauthorized();
        $this->withToken($limited->generateToken())->postJson('/api/alerts/db-down/resolve')->assertForbidden();
    }

    #[Test]
    public function only_old_resolved_alerts_are_pruned(): void
    {
        $active = Alert::factory()->create(['occurred_at' => now()->subYear()]);
        $recent = Alert::factory()->create(['resolved_at' => now()->subDay()]);
        $old = Alert::factory()->create(['resolved_at' => now()->subDays(120)]);

        $this->artisan('model:prune', ['--model' => [Alert::class]])->assertSuccessful();

        $this->assertNotNull($active->fresh());
        $this->assertNotNull($recent->fresh());
        $this->assertNull($old->fresh());
    }
}
