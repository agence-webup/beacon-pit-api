<?php

namespace App\Services\Weather;

/**
 * Turns a panel city label into an OpenWeather {@see OpenWeatherService::current} query.
 */
final class OpenWeatherCityQuery
{
    public static function fromModuleLabel(string $label): string
    {
        $label = trim($label);

        if ($label === '') {
            throw OpenWeatherException::invalidResponse('city is not configured');
        }

        if (str_contains($label, ',')) {
            return $label;
        }

        $name = mb_convert_case($label, MB_CASE_TITLE, 'UTF-8');
        $country = (string) config('services.openweather.country', 'FR');

        return $country === '' ? $name : "{$name},{$country}";
    }
}
