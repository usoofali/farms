<?php

namespace App\Services\Weather;

interface WeatherProviderInterface
{
    /**
     * Fetch a 4-day daily weather forecast for a farm's GPS coordinates.
     *
     * @return list<array{
     *     forecast_date: string,
     *     temp_max_c: float,
     *     temp_min_c: float,
     *     humidity_max_pct: float,
     *     precipitation_mm: float,
     *     wind_speed_max_kmh: float
     * }>
     */
    public function fetchFourDayForecast(float $latitude, float $longitude, string $timezone = 'Africa/Lagos'): array;
}
