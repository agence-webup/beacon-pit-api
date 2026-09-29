<?php

namespace Tests\Unit\Services\Weather;

use App\Services\Weather\OpenWeatherCurrent;
use App\Services\Weather\OpenWeatherException;
use App\Services\Weather\OpenWeatherService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OpenWeatherServiceTest extends TestCase
{
    private const ApiKey = 'test-openweather-key-0123456789';

    /** @var list<string> */
    private array $loggedLines = [];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        config([
            'services.openweather.key' => self::ApiKey,
            'services.openweather.city' => 'Troyes,FR',
            'services.openweather.cache_seconds' => 600,
            'services.openweather.timeout_seconds' => 10,
        ]);
    }

    #[Test]
    public function it_returns_metric_current_weather_and_caches_the_response(): void
    {
        Http::fake([
            'api.openweathermap.org/data/2.5/weather*' => Http::response($this->samplePayload()),
            'api.openweathermap.org/data/2.5/uvi*' => Http::response('4.2'),
        ]);

        $service = app(OpenWeatherService::class);

        $first = $service->current();
        $second = $service->current();

        $this->assertInstanceOf(OpenWeatherCurrent::class, $first);
        $this->assertSame('Troyes', $first->city);
        $this->assertSame(18.5, $first->temperatureCelsius);
        $this->assertSame(64, $first->humidity);
        $this->assertSame('CLOUDS', $first->conditions);
        $this->assertSame(3.5, $first->windSpeedMetersPerSecond);
        $this->assertSame(4.2, $first->uvIndex);
        $this->assertEquals($first, $second);

        Http::assertSentCount(2);

        Http::assertSent(function (Request $request): bool {
            if (! str_contains($request->url(), '/data/2.5/weather')) {
                return false;
            }

            $this->assertSame('GET', $request->method());
            $this->assertSame('Troyes,FR', $request->data()['q']);
            $this->assertSame('metric', $request->data()['units']);
            $this->assertSame(self::ApiKey, $request->data()['appid']);

            return true;
        });
    }

    #[Test]
    public function it_uses_a_custom_city_when_one_is_provided(): void
    {
        Http::fake([
            'api.openweathermap.org/data/2.5/weather*' => Http::response($this->samplePayload([
                'name' => 'Paris',
            ])),
            'api.openweathermap.org/data/2.5/uvi*' => Http::response('2'),
        ]);

        $current = app(OpenWeatherService::class)->current('Paris,FR');

        $this->assertSame('Paris', $current->city);

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/data/2.5/weather')
            && $request->data()['q'] === 'Paris,FR');
    }

    #[Test]
    public function it_rejects_a_missing_api_key_without_calling_the_network(): void
    {
        config(['services.openweather.key' => null]);
        Http::fake();

        $this->expectException(OpenWeatherException::class);
        $this->expectExceptionMessage('API key');

        try {
            app(OpenWeatherService::class)->current();
        } finally {
            Http::assertNothingSent();
        }
    }

    #[Test]
    public function it_maps_openweather_api_errors_and_logs_without_the_api_key(): void
    {
        $this->captureLogs();

        Http::fake([
            'api.openweathermap.org/data/2.5/weather*' => Http::response([
                'cod' => 401,
                'message' => 'Invalid API key. Please see https://openweathermap.org/faq#error401 for more info.',
            ], 401),
        ]);

        try {
            app(OpenWeatherService::class)->current();
            $this->fail('An OpenWeather API error should throw.');
        } catch (OpenWeatherException $exception) {
            $this->assertStringContainsString('401', $exception->getMessage());
            $this->assertStringContainsString('Invalid API key', $exception->getMessage());
        }

        $this->assertTrue(collect($this->loggedLines)->contains(
            fn (string $line): bool => str_contains($line, 'OpenWeather current weather request failed')
                && str_contains($line, 'Troyes,FR')
                && ! str_contains($line, self::ApiKey),
        ));
    }

    #[Test]
    public function it_wraps_network_failures_and_logs_without_the_api_key(): void
    {
        $this->captureLogs();

        Http::fake(function (): never {
            throw new ConnectionException('Connection timed out');
        });

        try {
            app(OpenWeatherService::class)->current();
            $this->fail('A network failure should throw.');
        } catch (OpenWeatherException $exception) {
            $this->assertStringContainsString('could not be completed', $exception->getMessage());
            $this->assertInstanceOf(ConnectionException::class, $exception->getPrevious());
        }

        $this->assertTrue(collect($this->loggedLines)->contains(
            fn (string $line): bool => str_contains($line, 'OpenWeather current weather request failed')
                && str_contains($line, 'connection')
                && ! str_contains($line, self::ApiKey),
        ));
    }

    #[Test]
    public function it_recovers_from_a_legacy_cached_object_by_refetching(): void
    {
        Http::fake([
            'api.openweathermap.org/data/2.5/weather*' => Http::response($this->samplePayload()),
            'api.openweathermap.org/data/2.5/uvi*' => Http::response('1'),
        ]);

        $key = 'openweather:current:'.sha1(strtolower('Troyes,FR'));
        Cache::put($key, (object) ['broken' => true], 600);

        $current = app(OpenWeatherService::class)->current();

        $this->assertSame('Troyes', $current->city);
        $this->assertSame(18.5, $current->temperatureCelsius);
        Http::assertSentCount(2);
        $this->assertIsArray(Cache::get($key));
    }

    #[Test]
    public function it_keeps_weather_when_the_uv_request_fails(): void
    {
        Http::fake([
            'api.openweathermap.org/data/2.5/weather*' => Http::response($this->samplePayload()),
            'api.openweathermap.org/data/2.5/uvi*' => Http::response(['message' => 'nope'], 503),
        ]);

        $current = app(OpenWeatherService::class)->current();

        $this->assertSame('Troyes', $current->city);
        $this->assertNull($current->uvIndex);
    }

    #[Test]
    public function it_rejects_an_invalid_payload(): void
    {
        Http::fake([
            'api.openweathermap.org/data/2.5/weather*' => Http::response(['name' => 'Troyes'], 200),
        ]);

        $this->expectException(OpenWeatherException::class);
        $this->expectExceptionMessage('invalid');

        app(OpenWeatherService::class)->current();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function samplePayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'name' => 'Troyes',
            'main' => [
                'temp' => 18.5,
                'humidity' => 64,
            ],
            'weather' => [
                [
                    'main' => 'Clouds',
                    'description' => 'broken clouds',
                ],
            ],
            'wind' => [
                'speed' => 3.5,
            ],
            'coord' => [
                'lat' => 48.2973,
                'lon' => 4.0744,
            ],
        ], $overrides);
    }

    private function captureLogs(): void
    {
        $this->loggedLines = [];

        Log::listen(function (MessageLogged $event): void {
            $this->loggedLines[] = $event->message.' '.json_encode($event->context, JSON_THROW_ON_ERROR);
        });
    }
}
