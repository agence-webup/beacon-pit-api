<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\AuthorizedSender;
use App\Models\ConsumptionReading;
use App\Models\DomoticsReading;
use App\Models\Order;
use App\Support\SenderAbility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The sender API under odd input: wrong types, extremes, hostile strings, odd bodies and methods.
 * The rule is the same everywhere: a clear 4xx for what is wrong, and never a 500.
 */
class ApiEdgeCasesTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    private AuthorizedSender $sender;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sender = AuthorizedSender::factory()->create(['abilities' => SenderAbility::all()]);
        $this->token = $this->sender->generateToken();
    }

    /**
     * @param  array<string, mixed>|list<mixed>  $payload
     */
    private function push(string $endpoint, array $payload): TestResponse
    {
        return $this->withToken($this->token)->postJson("/api/{$endpoint}", $payload);
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function validPayloads(): array
    {
        return [
            'order' => ['orders', ['amount' => 12.5, 'items_count' => 2, 'ordered_at' => '2026-10-08T10:00:00+02:00']],
            'alert' => ['alerts', ['level' => 'critical', 'title' => 'Boom']],
            'domotics' => ['domotics', ['location' => 'Salon', 'metric' => 'temperature', 'value' => 21.5]],
            'consumption' => ['consumption', ['location' => 'Salon', 'value' => 850]],
        ];
    }

    // --- Never a 500 ---

    /**
     * @return array<string, array{mixed}>
     */
    public static function oddValues(): array
    {
        return [
            'null' => [null],
            'empty string' => [''],
            'spaces' => ['   '],
            'array' => [['a' => ['b' => ['c']]]],
            'empty array' => [[]],
            'boolean' => [true],
            'float' => [1.5],
            'negative' => [-1],
            'zero' => [0],
            'huge int' => [PHP_INT_MAX],
            'huge float' => [1.0e308],
            'scientific string' => ['1e400'],
            'not a number' => ['NaN'],
            'infinity' => ['INF'],
            'hex' => ['0x1A'],
            'sql' => ['1; DROP TABLE orders; --'],
            'html' => ['<script>alert(1)</script>'],
            'null byte' => ["a\0b"],
            'very long' => [str_repeat('x', 100000)],
            'unicode' => ['éàü日本語😀'],
            'bad utf8' => ["\xC3\x28"],
        ];
    }

    #[Test]
    #[DataProvider('oddValues')]
    public function no_field_of_any_endpoint_can_cause_a_server_error(mixed $value): void
    {
        foreach (self::validPayloads() as [$endpoint, $payload]) {
            foreach (array_keys($payload) as $field) {
                $response = $this->push($endpoint, [...$payload, $field => $value]);

                $this->assertLessThan(500, $response->getStatusCode(), "{$endpoint}.{$field} = ".var_export($value, true)." gave HTTP {$response->getStatusCode()}");
            }
        }
    }

    #[Test]
    #[DataProvider('oddValues')]
    public function the_optional_fields_cannot_cause_a_server_error_either(mixed $value): void
    {
        $optional = [
            'orders' => ['external_id', 'currency'],
            'alerts' => ['external_id', 'behavior', 'detail', 'displays', 'occurred_at'],
            'domotics' => ['measured_at'],
            'consumption' => ['kind', 'metric', 'unit', 'measured_at'],
        ];

        foreach (self::validPayloads() as [$endpoint, $payload]) {
            foreach ($optional[$endpoint] as $field) {
                $response = $this->push($endpoint, [...$payload, $field => $value]);

                $this->assertLessThan(500, $response->getStatusCode(), "{$endpoint}.{$field} = ".var_export($value, true)." gave HTTP {$response->getStatusCode()}");
            }
        }
    }

    // --- Odd bodies and methods ---

    #[Test]
    #[DataProvider('validPayloads')]
    public function an_odd_body_is_refused_without_a_server_error(string $endpoint, array $payload): void
    {
        foreach (['not json at all', '{"broken":', '[]', '[1,2,3]', '"just a string"', '123', 'null', str_repeat('[', 5000), str_repeat('{"a":', 2000)] as $body) {
            $response = $this->call('POST', "/api/{$endpoint}", [], [], [], [
                'HTTP_AUTHORIZATION' => 'Bearer '.$this->token,
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ], $body);

            $this->assertContains($response->getStatusCode(), [400, 422], 'body ['.substr($body, 0, 30)."] gave HTTP {$response->getStatusCode()}");
        }
    }

    #[Test]
    #[DataProvider('validPayloads')]
    public function a_form_encoded_body_works_like_json_and_other_methods_are_refused(string $endpoint, array $payload): void
    {
        $this->withToken($this->token)->post("/api/{$endpoint}", $payload, ['Accept' => 'application/json'])->assertSuccessful();

        foreach (['GET', 'PUT', 'PATCH', 'DELETE'] as $method) {
            $this->withToken($this->token)->json($method, "/api/{$endpoint}", $payload)->assertStatus(405);
        }
    }

    #[Test]
    #[DataProvider('validPayloads')]
    public function the_token_can_only_travel_in_the_authorization_header(string $endpoint, array $payload): void
    {
        $this->postJson("/api/{$endpoint}?token={$this->token}", $payload)->assertUnauthorized();
        $this->postJson("/api/{$endpoint}", [...$payload, 'token' => $this->token, 'api_key' => $this->token])->assertUnauthorized();
        $this->withHeaders(['Authorization' => $this->token])->postJson("/api/{$endpoint}", $payload)->assertUnauthorized();
        $this->withHeaders(['Authorization' => 'Basic '.base64_encode("x:{$this->token}")])->postJson("/api/{$endpoint}", $payload)->assertUnauthorized();
        $this->withHeaders(['Authorization' => 'Bearer '.strtoupper($this->token)])->postJson("/api/{$endpoint}", $payload)->assertUnauthorized();
    }

    #[Test]
    #[DataProvider('validPayloads')]
    public function the_origin_and_the_ids_come_from_the_key_never_from_the_payload(string $endpoint, array $payload): void
    {
        $other = AuthorizedSender::factory()->create();

        $this->push($endpoint, [...$payload, 'id' => 999999, 'sender_id' => $other->id, 'authorized_sender_id' => $other->id, 'created_at' => '2000-01-01', 'is_admin' => true])->assertSuccessful();

        $this->assertSame(0, $other->orders()->count() + $other->alerts()->count() + $other->domoticsReadings()->count() + $other->consumptionReadings()->count());
        $this->assertNotSame(999999, Order::query()->value('id') ?? Alert::query()->value('id') ?? DomoticsReading::query()->value('id') ?? ConsumptionReading::query()->value('id'));
    }

    // --- Orders ---

    #[Test]
    public function an_order_accepts_its_boundaries_and_refuses_what_is_beyond(): void
    {
        $base = ['amount' => 0, 'items_count' => 1, 'ordered_at' => '2026-10-08'];

        $this->push('orders', $base)->assertCreated();
        $this->push('orders', [...$base, 'amount' => 99999999.99, 'items_count' => 100000])->assertCreated();
        $this->push('orders', [...$base, 'amount' => '12.50'])->assertCreated();
        $this->push('orders', [...$base, 'amount' => 1.005])->assertCreated();

        $this->push('orders', [...$base, 'amount' => -0.01])->assertUnprocessable();
        $this->push('orders', [...$base, 'amount' => 100000000])->assertUnprocessable();
        $this->push('orders', [...$base, 'items_count' => 0])->assertUnprocessable();
        $this->push('orders', [...$base, 'items_count' => 100001])->assertUnprocessable();
        $this->push('orders', [...$base, 'items_count' => 1.5])->assertUnprocessable();
        $this->push('orders', [...$base, 'currency' => 'EU'])->assertUnprocessable();
        $this->push('orders', [...$base, 'currency' => 'EURO'])->assertUnprocessable();
        $this->push('orders', [...$base, 'currency' => '€€€'])->assertUnprocessable();
        $this->push('orders', [...$base, 'external_id' => str_repeat('x', 101)])->assertUnprocessable();
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function dates(): array
    {
        return [
            'year 2000' => ['2000-01-01', true],
            'now' => [now()->toIso8601String(), true],
            'a few hours ahead (a drifting clock)' => [now()->addHours(5)->toIso8601String(), true],
            'with an offset' => ['2026-10-08T10:00:00+14:00', true],
            'day only' => ['2026-10-08', true],
            '1970 (the first TIMESTAMP)' => ['1970-01-01', false],
            'before 1970' => ['1969-12-31 23:59:59', false],
            'the year 1999' => ['1999-12-31', false],
            'the end of TIMESTAMP' => ['2038-01-19 03:14:08', false],
            'next year' => ['2027-10-08', false],
            'year 9999' => ['9999-12-31 23:59:59', false],
            'year 1' => ['0001-01-01', false],
            'zero date' => ['0000-00-00', false],
            'impossible day' => ['2026-02-30', false],
            'impossible month' => ['2026-13-01', false],
            'words' => ['next monday', false],
            'relative to the server clock' => ['tomorrow noon', false],
        ];
    }

    #[Test]
    #[DataProvider('dates')]
    public function every_date_a_sender_can_send_is_accepted_or_refused_cleanly_never_a_server_error(string $date, bool $accepted): void
    {
        $expected = $accepted ? [200, 201] : [422];

        foreach ([
            ['orders', ['amount' => 1, 'items_count' => 1, 'ordered_at' => $date]],
            ['alerts', ['level' => 'critical', 'title' => 'T', 'occurred_at' => $date]],
            ['domotics', ['location' => 'Salon', 'metric' => 'temperature', 'value' => 20, 'measured_at' => $date]],
            ['consumption', ['location' => 'Salon', 'value' => 5, 'measured_at' => $date]],
        ] as [$endpoint, $payload]) {
            $response = $this->push($endpoint, $payload);

            $this->assertContains($response->getStatusCode(), $expected, "{$endpoint} with {$date} gave HTTP {$response->getStatusCode()}");
        }
    }

    #[Test]
    public function a_reading_dated_far_ahead_can_no_longer_freeze_a_measure(): void
    {
        $this->push('domotics', ['location' => 'Salon', 'metric' => 'temperature', 'value' => 20, 'measured_at' => now()->subMinute()->toIso8601String()])->assertCreated();
        $this->push('domotics', ['location' => 'Salon', 'metric' => 'temperature', 'value' => -40, 'measured_at' => '2037-01-01T00:00:00Z'])->assertUnprocessable();
        $this->push('domotics', ['location' => 'Salon', 'metric' => 'temperature', 'value' => 22])->assertOk();

        $this->assertSame(22.0, (float) DomoticsReading::query()->sole()->value);
    }

    #[Test]
    public function an_order_keeps_its_amount_to_the_cent_and_a_replay_does_not_double_it(): void
    {
        $payload = ['external_id' => 'o-1', 'amount' => '19.99', 'items_count' => 3, 'ordered_at' => '2026-10-08T10:00:00Z'];

        $this->push('orders', $payload)->assertCreated();
        $this->push('orders', [...$payload, 'amount' => '500.00'])->assertOk();

        $this->assertSame(1, Order::query()->count());
        $this->assertSame('19.99', (string) Order::query()->sole()->amount);
    }

    #[Test]
    public function the_same_external_id_from_two_senders_makes_two_orders(): void
    {
        $other = AuthorizedSender::factory()->create(['abilities' => [SenderAbility::Orders]]);
        $otherToken = $other->generateToken();
        $payload = ['external_id' => 'same', 'amount' => 1, 'items_count' => 1, 'ordered_at' => '2026-10-08'];

        $this->push('orders', $payload)->assertCreated();
        $this->withToken($otherToken)->postJson('/api/orders', $payload)->assertCreated();

        $this->assertSame(2, Order::query()->count());
    }

    #[Test]
    public function hostile_text_is_stored_as_text_and_comes_back_unchanged(): void
    {
        $title = "'; DROP TABLE alerts; -- <script>alert(1)</script> éàü 日本語 😀";

        $this->push('alerts', ['external_id' => $title, 'level' => 'critical', 'title' => $title, 'detail' => $title])->assertCreated();

        $alert = Alert::query()->sole();
        $this->assertSame($title, $alert->title);
        $this->assertSame($title, $alert->external_id);
        $this->assertSame(1, Alert::query()->count());
    }

    // --- Domotics ---

    #[Test]
    public function domotics_values_are_bounded_per_metric(): void
    {
        $base = ['location' => 'Salon'];

        $this->push('domotics', [...$base, 'metric' => 'temperature', 'value' => -50])->assertSuccessful();
        $this->push('domotics', [...$base, 'metric' => 'temperature', 'value' => 100])->assertSuccessful();
        $this->push('domotics', [...$base, 'metric' => 'humidity', 'value' => 0])->assertSuccessful();
        $this->push('domotics', [...$base, 'metric' => 'humidity', 'value' => 100])->assertSuccessful();

        $this->push('domotics', [...$base, 'metric' => 'temperature', 'value' => -50.01])->assertUnprocessable();
        $this->push('domotics', [...$base, 'metric' => 'temperature', 'value' => 100.01])->assertUnprocessable();
        $this->push('domotics', [...$base, 'metric' => 'humidity', 'value' => -1])->assertUnprocessable();
        $this->push('domotics', [...$base, 'metric' => 'humidity', 'value' => 101])->assertUnprocessable();
        $this->push('domotics', [...$base, 'metric' => 'pressure', 'value' => 20])->assertUnprocessable();
        $this->push('domotics', [...$base, 'metric' => ['temperature'], 'value' => 20])->assertUnprocessable();
        $this->push('domotics', ['location' => str_repeat('x', 101), 'metric' => 'temperature', 'value' => 20])->assertUnprocessable();
    }

    #[Test]
    public function a_flood_of_distinct_places_cannot_be_used_to_grow_the_table_beyond_one_row_per_place_and_metric(): void
    {
        foreach (range(1, 30) as $i) {
            $this->push('domotics', ['location' => 'Salon', 'metric' => 'temperature', 'value' => 20 + $i / 10, 'measured_at' => now()->addSeconds($i)->toIso8601String()])->assertSuccessful();
        }

        $this->assertSame(1, DomoticsReading::query()->count());
    }

    // --- Consumption ---

    #[Test]
    public function consumption_values_are_bounded_and_samples_stay_few(): void
    {
        config(['senders.rate_limit.per_key' => 1000, 'senders.rate_limit.per_ip' => 1000]);
        $this->push('consumption', ['location' => 'Salon', 'value' => 0])->assertSuccessful();
        $this->push('consumption', ['location' => 'Salon', 'value' => 999999999.999])->assertSuccessful();
        $this->push('consumption', ['location' => 'Salon', 'value' => -1])->assertUnprocessable();
        $this->push('consumption', ['location' => 'Salon', 'value' => 1000000000])->assertUnprocessable();
        $this->push('consumption', ['location' => 'Salon', 'value' => 5, 'kind' => 'plutonium'])->assertUnprocessable();
        $this->push('consumption', ['location' => 'Salon', 'value' => 5, 'metric' => 'wrong'])->assertUnprocessable();
        $this->push('consumption', ['location' => 'Salon', 'value' => 5, 'unit' => str_repeat('u', 17)])->assertUnprocessable();

        foreach (range(1, 200) as $i) {
            $this->push('consumption', ['location' => 'Cuisine', 'value' => $i])->assertSuccessful();
        }

        $this->assertLessThanOrEqual(3, ConsumptionReading::query()->where('location', 'Cuisine')->count(), '200 pushes in a few seconds are merged, not stored one by one');
    }

    // --- Pixel art ---

    #[Test]
    public function pixel_art_refuses_what_does_not_fit_the_panel_and_never_breaks(): void
    {
        $ok = ['drawing' => [['x' => 0, 'y' => 0, 'r' => 255, 'g' => 0, 'b' => 0]]];

        $this->push('pixel-art', $ok)->assertCreated();
        $this->push('pixel-art', ['drawing' => []])->assertCreated();
        $this->push('pixel-art', ['drawing' => [['x' => 64, 'y' => 0, 'r' => 0, 'g' => 0, 'b' => 0]]])->assertUnprocessable();
        $this->push('pixel-art', ['drawing' => [['x' => 0, 'y' => 32, 'r' => 0, 'g' => 0, 'b' => 0]]])->assertUnprocessable();
        $this->push('pixel-art', ['drawing' => [['x' => 0, 'y' => 0, 'r' => 256, 'g' => 0, 'b' => 0]]])->assertUnprocessable();
        $this->push('pixel-art', ['drawing' => [['x' => -1, 'y' => 0, 'r' => 0, 'g' => 0, 'b' => 0]]])->assertUnprocessable();
        $this->push('pixel-art', ['drawing' => 'red'])->assertUnprocessable();
        $this->push('pixel-art', ['drawing' => array_fill(0, 64 * 32 * 2 + 1, ['x' => 0, 'y' => 0, 'r' => 0, 'g' => 0, 'b' => 0])])->assertUnprocessable();
        $this->push('pixel-art', ['drawing' => array_fill(0, 64 * 32 * 2, ['x' => 0, 'y' => 0, 'r' => 0, 'g' => 0, 'b' => 0])])->assertCreated();
    }
}
