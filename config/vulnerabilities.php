<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Vulnerability inventory limits
    |--------------------------------------------------------------------------
    |
    | Package inventories are much larger than the 64 KiB sample payload.
    | The inventory endpoint has its own limits so a large submission cannot
    | affect normal metric ingest.
    |
    */

    'inventory' => [
        'max_bytes' => (int) env('VULNERABILITY_INVENTORY_MAX_BYTES', 4_194_304),
        'per_token_per_minute' => (int) env('VULNERABILITY_INVENTORY_PER_TOKEN_PER_MINUTE', 10),
        'max_packages' => (int) env('VULNERABILITY_INVENTORY_MAX_PACKAGES', 10_000),
    ],

    'feeds' => [
        'kev_url' => env(
            'VULNERABILITY_KEV_URL',
            'https://www.cisa.gov/sites/default/files/feeds/known_exploited_vulnerabilities.json',
        ),
        'epss_url' => env(
            'VULNERABILITY_EPSS_URL',
            'https://epss.empiricalsecurity.com/epss_scores-current.csv.gz',
        ),
    ],
];
