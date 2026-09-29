<?php

namespace Tests\Unit\Services\Weather;

use App\Services\Weather\OpenWeatherCityQuery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OpenWeatherCityQueryTest extends TestCase
{
    #[Test]
    public function module_label_without_country_becomes_title_case_with_default_country(): void
    {
        config(['services.openweather.country' => 'FR']);

        $this->assertSame('Troyes,FR', OpenWeatherCityQuery::fromModuleLabel('TROYES'));
        $this->assertSame('Paris,FR', OpenWeatherCityQuery::fromModuleLabel('paris'));
    }

    #[Test]
    public function qualified_queries_are_left_unchanged(): void
    {
        $this->assertSame('London,GB', OpenWeatherCityQuery::fromModuleLabel('London,GB'));
    }
}
