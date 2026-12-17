<?php

return [
    'key' => env('SPORTS_API_KEY'),
    'listen' => env('FOOTBALL_LISTEN', '127.0.0.1:8090'),
    'origins' => array_filter(array_map('trim', explode(',', env('FOOTBALL_ORIGINS',
        env('APP_ENV') === 'local' ? 'http://localhost:8081,http://127.0.0.1:8081' : rtrim(env('APP_URL', ''), '/')
    )))),
    // SportsAPI Pro V2 unique tournament IDs, independent of the fantasy calendar.
    'leagues' => [
        170 => 'Croatia',
        210 => 'Serbia',
        222 => 'BiH',
        212 => 'Slovenia',
        154 => 'Montenegro',
    ],
];
