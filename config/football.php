<?php

return [
    'base_url' => env('FOOTBALL_DATA_API_URL', 'https://api.football-data.org/v4'),
    'token' => env('FOOTBALL_DATA_API_TOKEN'),
    'timeout' => (int) env('FOOTBALL_DATA_API_TIMEOUT', 10),
    'catalog_ttl' => 86400,
    'matches_ttl' => 900,
];
