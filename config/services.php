<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'transitous' => [
        'map_tile_url' => env('TRANSITOUS_MAP_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
        'base_url' => env('TRANSITOUS_BASE_URL', 'https://api.transitous.org/api/v6'),
        'geocode_url' => env('TRANSITOUS_GEOCODE_URL', 'https://api.transitous.org/api/v1/geocode'),
        'user_agent' => env('TRANSITOUS_USER_AGENT', 'WWTransit/0.1 (+https://wwtransit.app)'),
        'stop_id' => 'nl-OpenOV_NL:S:31008000',
        'radius' => 200,
        'modes' => [
            'HIGHSPEED_RAIL' => 'Hogesnelheidstrein',
            'LONG_DISTANCE' => 'Intercity / langeafstandstrein',
            'NIGHT_RAIL' => 'Nachttrein',
            'REGIONAL_RAIL' => 'Regionale trein / Sprinter',
            'SUBURBAN' => 'Voorstadstrein / S-Bahn',
            'SUBWAY' => 'Metro',
            'TRAM' => 'Tram',
            'BUS' => 'Bus',
            'COACH' => 'Touringcar / langeafstandsbus',
            'FERRY' => 'Veerboot',
            'AIRPLANE' => 'Vliegtuig',
            'FUNICULAR' => 'Kabelspoorweg',
            'AERIAL_LIFT' => 'Kabelbaan',
            'ODM' => 'Vervoer op afroep',
            'RIDE_SHARING' => 'Gedeelde rit',
            'OTHER' => 'Overig openbaar vervoer',
        ],
    ],
    'motis' => [
    'base_url' => env('MOTIS_BASE_URL'),
    'geocode_url' => env('MOTIS_GEOCODE_URL'),
],

    'oebb' => [
        'node_binary' => env('OEBB_NODE_BINARY', 'node'),
        'map_tile_url' => env('OEBB_MAP_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
    ],

    'discord' => [
        'client_id' => env('DISCORD_CLIENT_ID'),
        'client_secret' => env('DISCORD_CLIENT_SECRET'),
        'redirect' => env('DISCORD_REDIRECT_URI'),
    ],

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
