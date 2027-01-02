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
        // CISA's official GitHub mirror, used when the main cisa.gov endpoint
        // rejects the panel's network with HTTP 403.
        'kev_fallback_url' => env(
            'VULNERABILITY_KEV_FALLBACK_URL',
            'https://raw.githubusercontent.com/cisagov/kev-data/develop/known_exploited_vulnerabilities.json',
        ),
        'epss_url' => env(
            'VULNERABILITY_EPSS_URL',
            'https://epss.empiricalsecurity.com/epss_scores-current.csv.gz',
        ),
    ],

    'osv' => [
        'base_url' => env('VULNERABILITY_OSV_URL', 'https://api.osv.dev'),
        'batch_size' => (int) env('VULNERABILITY_OSV_BATCH_SIZE', 1000),
        'timeout' => (int) env('VULNERABILITY_OSV_TIMEOUT', 20),
        'cache_ttl_hours' => (int) env('VULNERABILITY_OSV_CACHE_TTL_HOURS', 24),
        'detail_cache_hours' => (int) env('VULNERABILITY_OSV_DETAIL_CACHE_HOURS', 24),
    ],

    'oval' => [
        'url_template' => env(
            'VULNERABILITY_OVAL_URL_TEMPLATE',
            'https://errata.cloudlinux.com/oval/org.cloudlinux.clsa-%d.xml',
        ),
        'majors' => [8, 9, 10],
        'timeout' => (int) env('VULNERABILITY_OVAL_TIMEOUT', 240),
    ],
];
