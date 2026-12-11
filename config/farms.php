<?php

return [
    'currency' => env('FARMS_CURRENCY', 'NGN'),
    'currency_symbol' => env('FARMS_CURRENCY_SYMBOL', '₦'),
    'timezone' => env('APP_TIMEZONE', 'Africa/Lagos'),
    'eggs_per_crate' => (int) env('FARMS_EGGS_PER_CRATE', 30),
    'booking_safety_factor' => (float) env('FARMS_BOOKING_SAFETY_FACTOR', 0.90),
    'booking_buffer_days' => (int) env('FARMS_BOOKING_BUFFER_DAYS', 1),
];
