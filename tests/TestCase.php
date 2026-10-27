<?php

namespace Tests;

use App\Support\Settings\Settings;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The admin theme is a Vite asset: the pages render without a built manifest.
        $this->withoutVite();

        // Settings are remembered for a few seconds: never carry them from one test to the next.
        Settings::forget();
    }

    /**
     * A fixed OpenWeather reading (18 °C, clouds, 64 %, wind 12 km/h), so that a weather scene does not depend on
     * an API key or on the network.
     */
    protected function fakeOpenWeather(): void
    {
        config(['services.openweather.key' => 'test-key']);

        Http::fake(['api.openweathermap.org/*' => Http::response([
            'name' => 'Troyes',
            'main' => ['temp' => 18.0, 'humidity' => 64],
            'weather' => [['main' => 'Clouds']],
            'wind' => ['speed' => 3.3],
            'coord' => ['lat' => 48.29, 'lon' => 4.07],
        ])]);
    }
}
