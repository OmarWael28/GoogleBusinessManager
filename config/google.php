<?php
return [
    'demo' => (bool) env('DEMO_MODE', false),
    'native_scheduling' => (bool) env('GOOGLE_NATIVE_SCHEDULING', false),
    'client_id' => env('GOOGLE_CLIENT_ID'),
    'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    'redirect_uri' => env('GOOGLE_REDIRECT_URI'),
    'media_url' => env('PUBLIC_MEDIA_URL'),
];
