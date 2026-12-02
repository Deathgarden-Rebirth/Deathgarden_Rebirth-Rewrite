<?php

/*
|--------------------------------------------------------------------------
| Game client flavour
|--------------------------------------------------------------------------
|
| One code base serves two deployments:
|  - "bh": Deathgarden: Bloodharvest (default, the existing live backend)
|  - "og": the original Deathgarden (UE 4.20 client), hosted in its own
|          container and database (og.playdeathgarden.live)
|
| The flavour is fixed per deployment via the GAME_CLIENT env variable.
|
*/

return [
    'client' => env('GAME_CLIENT', 'bh'),

    // Log every game API request (method, path, headers, body) to the "og_requests" channel.
    // Defaults to on for the OG deployment while its API is still being verified.
    'log_requests' => (bool) env('GAME_LOG_REQUESTS', env('GAME_CLIENT', 'bh') === 'og'),

    'og' => [
        // Build string the OG client compares against (VER_LATEST_CLIENT_DATA) and that is used as
        // matchmaking category suffix. Unknown until confirmed from a live OG request log.
        'latest_client_version' => env('OG_LATEST_CLIENT_VERSION', ''),

        // Catalog file relative to the "local" disk.
        'catalog_path' => env('OG_CATALOG_PATH', '/catalog/og/catalog_og.json'),

        // The only currency id found in the OG client. Stored in the player_data.currency_a column.
        'currency_id' => 'PROGRESSION_CURRENCY',

        // Status code for OG requests that hit no route (they are always logged).
        'fallback_status' => (int) env('OG_FALLBACK_STATUS', 404),
    ],
];
