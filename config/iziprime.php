<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Dirección Física de Bodega / Casillero en EE. UU. (Miami, FL)
    |--------------------------------------------------------------------------
    */
    'us_locker' => [
        'warehouse_name' => env('IZIPRIME_US_WAREHOUSE_NAME', 'IZIPrime Logistics Miami'),
        'street' => env('IZIPRIME_US_STREET', '8450 NW 70th St'),
        'suite_prefix' => env('IZIPRIME_US_SUITE_PREFIX', 'Suite 102'),
        'city' => env('IZIPRIME_US_CITY', 'Miami'),
        'state' => env('IZIPRIME_US_STATE', 'FL'),
        'zip_code' => env('IZIPRIME_US_ZIP', '33166'),
        'country' => env('IZIPRIME_US_COUNTRY', 'Estados Unidos'),
        'phone' => env('IZIPRIME_US_PHONE', '+1 (305) 555-0199'),
        'receiving_hours' => env('IZIPRIME_US_HOURS', 'Lunes a Viernes · 9:00 AM – 5:30 PM EST'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Valores por Defecto para Liquidación Financiera (USD / COP)
    |--------------------------------------------------------------------------
    */
    'liquidation' => [
        'default_rate_per_lb_usd' => (float) env('IZIPRIME_DEFAULT_RATE_PER_LB_USD', 3.00),
        'default_trm_cop' => (float) env('IZIPRIME_DEFAULT_TRM_COP', 4200.00),
    ],
];
