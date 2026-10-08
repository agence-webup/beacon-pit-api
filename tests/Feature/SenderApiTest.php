<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\AuthorizedSender;
use App\Models\ConsumptionReading;
use App\Models\Order;
use App\Support\SenderAbility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SenderApiTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{AuthorizedSender, string}
     */
    private function sender(array $abilities = [SenderAbility::Orders, SenderAbility::Alerts, SenderAbility::Consumption]): array
    {
        $sender = AuthorizedSender::factory()->allowing($abilities)->create();

        return [$sender, $sender->generateToken()];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function endpoints(): array
    {
        return [
            'orders' => ['/api/orders', SenderAbility::Orders],
            'alerts' => ['/api/alerts', SenderAbility::Alerts],
            'consumption' => ['/api/consumption', SenderAbility::Consumption],
        ];
    }

    #[Test]
    #[DataProvider('endpoints')]
    public function every_endpoint_needs_a_known_enabled_token_with_the_right_ability(string $url, string $ability): void
    {
        $this->postJson($url, [])->assertUnauthorized();
        $this->withToken('nope')->postJson($url, [])->assertUnauthorized();

        [$disabled, $disabledToken] = $this->sender();
        $disabled->update(['enabled' => false]);
        $this->withToken($disabledToken)->postJson($url, [])->assertUnauthorized();

        [, $limitedToken] = $this->sender(array_values(array_diff(SenderAbility::all(), [$ability])));
        $this->withToken($limitedToken)->postJson($url, [])->assertForbidden();

        [, $token] = $this->sender([$ability]);
        $this->withToken($token)->postJson($url, [])->assertUnprocessable();
    }

    #[Test]
    public function a_rotated_token_replaces_the_previous_one(): void
    {
        [$sender, $old] = $this->sender();
        $new = $sender->generateToken();

        $this->withToken($old)->postJson('/api/alerts', [])->assertUnauthorized();
        $this->withToken($new)->postJson('/api/alerts', [])->assertUnprocessable();
    }

    #[Test]
    public function a_call_records_when_the_sender_was_last_used(): void
    {
        [$sender, $token] = $this->sender();

        $this->withToken($token)->postJson('/api/alerts', [])->assertUnprocessable();

        $this->assertNotNull($sender->fresh()->last_used_at);
    }

    #[Test]
    public function an_order_is_stored_with_its_origin(): void
    {
        [$sender, $token] = $this->sender();

        $this->withToken($token)->postJson('/api/orders', [
            'external_id' => 'WEB-1042',
            'amount' => 129.9,
            'items_count' => 3,
            'ordered_at' => '2026-10-01T14:30:00+02:00',
        ])->assertCreated();

        $order = Order::query()->sole();
        $this->assertTrue($order->sender->is($sender));
        $this->assertSame('129.90', $order->amount);
        $this->assertSame('EUR', $order->currency);
        $this->assertSame(3, $order->items_count);
        $this->assertSame('2026-10-01 12:30:00', $order->ordered_at->utc()->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function an_order_pushed_twice_is_stored_once_per_sender(): void
    {
        [, $first] = $this->sender();
        [, $second] = $this->sender();
        $body = ['external_id' => 'A1', 'amount' => 10, 'items_count' => 1, 'ordered_at' => '2026-10-01T10:00:00Z'];

        $this->withToken($first)->postJson('/api/orders', $body)->assertCreated();
        $this->withToken($first)->postJson('/api/orders', $body)->assertOk();
        $this->withToken($second)->postJson('/api/orders', $body)->assertCreated();

        $this->assertSame(2, Order::query()->count());
    }

    #[Test]
    public function invalid_orders_are_refused(): void
    {
        [, $token] = $this->sender();
        $valid = ['amount' => 10, 'items_count' => 1, 'ordered_at' => '2026-10-01T10:00:00Z'];

        foreach ([
            ['amount' => -1],
            ['amount' => 'abc'],
            ['items_count' => 0],
            ['ordered_at' => 'yesterday-ish'],
            ['currency' => 'EURO'],
        ] as $override) {
            $this->withToken($token)->postJson('/api/orders', array_merge($valid, $override))->assertUnprocessable();
        }

        $this->withToken($token)->postJson('/api/orders', array_diff_key($valid, ['amount' => 1]))->assertUnprocessable();
        $this->assertSame(0, Order::query()->count());
    }

    #[Test]
    public function the_currency_is_normalized(): void
    {
        [, $token] = $this->sender();

        $this->withToken($token)->postJson('/api/orders', [
            'amount' => 10, 'currency' => 'usd', 'items_count' => 1, 'ordered_at' => '2026-10-01T10:00:00Z',
        ])->assertCreated();

        $this->assertSame('USD', Order::query()->sole()->currency);
    }

    #[Test]
    public function an_alert_is_stored_with_its_level_and_origin(): void
    {
        [$sender, $token] = $this->sender();

        $this->withToken($token)->postJson('/api/alerts', [
            'level' => 'critical',
            'title' => 'Paiement en échec',
            'detail' => 'Le module de paiement ne répond plus.',
        ])->assertCreated();

        $alert = Alert::query()->sole();
        $this->assertTrue($alert->sender->is($sender));
        $this->assertSame('critical', $alert->level);
        $this->assertSame('Le module de paiement ne répond plus.', $alert->detail);
        $this->assertNotNull($alert->occurred_at);
    }

    #[Test]
    public function an_alert_with_an_unknown_level_is_refused(): void
    {
        [, $token] = $this->sender();

        $this->withToken($token)->postJson('/api/alerts', ['level' => 'panic', 'title' => 'x'])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/alerts', ['level' => 'info'])->assertUnprocessable();
        $this->assertSame(0, Alert::query()->count());
    }

    #[Test]
    public function a_consumption_reading_is_stored_with_a_default_kind_and_unit(): void
    {
        [$sender, $token] = $this->sender();

        $this->withToken($token)->postJson('/api/consumption', ['location' => 'Salon', 'value' => 1.25])->assertCreated();
        $this->withToken($token)->postJson('/api/consumption', [
            'location' => 'Cuisine', 'kind' => 'water', 'value' => 0.4, 'measured_at' => '2026-10-01T08:00:00Z',
        ])->assertCreated();

        [$electricity, $water] = ConsumptionReading::query()->orderBy('id')->get()->all();
        $this->assertTrue($electricity->sender->is($sender));
        $this->assertSame(['electricity', 'kWh', '1.250'], [$electricity->kind, $electricity->unit, $electricity->value]);
        $this->assertSame(['water', 'm3', '0.400'], [$water->kind, $water->unit, $water->value]);
    }

    #[Test]
    public function invalid_consumption_readings_are_refused(): void
    {
        [, $token] = $this->sender();

        foreach ([
            ['value' => 1],
            ['location' => 'Salon'],
            ['location' => 'Salon', 'value' => -3],
            ['location' => 'Salon', 'value' => 1, 'kind' => 'steam'],
        ] as $body) {
            $this->withToken($token)->postJson('/api/consumption', $body)->assertUnprocessable();
        }

        $this->assertSame(0, ConsumptionReading::query()->count());
    }

    #[Test]
    public function the_create_command_prints_a_working_token(): void
    {
        $this->artisan('sender:create', ['name' => 'Revendeur Paris', '--type' => 'reseller', '--ability' => ['orders']])
            ->assertSuccessful();

        $sender = AuthorizedSender::query()->sole();
        $this->assertSame('revendeur-paris', $sender->identifier);
        $this->assertSame(['orders'], $sender->abilities);
        $this->assertSame(64, strlen($sender->token_hash));

        $this->artisan('sender:create', ['name' => 'Revendeur Paris'])->assertFailed();
        $this->artisan('sender:create', ['name' => 'X', '--ability' => ['teleport']])->assertFailed();
    }

    #[Test]
    public function a_key_that_floods_the_api_is_limited_without_blocking_the_others(): void
    {
        config(['senders.rate_limit.per_key' => 3, 'senders.rate_limit.per_ip' => 100]);
        [, $flooder] = $this->sender();
        [, $other] = $this->sender();
        $payload = ['level' => 'info', 'title' => 'X'];

        foreach (range(1, 3) as $ignored) {
            $this->withToken($flooder)->postJson('/api/alerts', $payload)->assertCreated();
        }

        $this->withToken($flooder)->postJson('/api/alerts', $payload)->assertStatus(429)->assertHeader('Retry-After');
        $this->withToken($other)->postJson('/api/alerts', $payload)->assertCreated();
    }

    #[Test]
    public function unknown_keys_are_limited_per_address(): void
    {
        config(['senders.rate_limit.per_key' => 100, 'senders.rate_limit.per_ip' => 4]);

        foreach (range(1, 4) as $n) {
            $this->withToken("guess-{$n}")->postJson('/api/alerts', [])->assertUnauthorized();
        }

        $this->withToken('guess-5')->postJson('/api/alerts', [])->assertStatus(429);
    }

    #[Test]
    public function there_is_no_personal_token_api_only_the_sender_endpoints(): void
    {
        $this->getJson('/api/user')->assertNotFound();
        $this->postJson('/api/tokens', [])->assertNotFound();

        $paths = collect(app('router')->getRoutes()->getRoutes())->map(fn ($route) => $route->uri())->filter(fn ($uri) => str_starts_with($uri, 'api/'))->sort()->values()->all();

        $this->assertSame(['api/alerts', 'api/alerts/{externalId}/resolve', 'api/consumption', 'api/domotics', 'api/orders', 'api/pixel-art'], $paths);
    }
}
