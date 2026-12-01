<?php

return [

    'track_ips' => true,
    'track_utms' => true,
    'track_user_agent' => true,
    'track_http_referrer' => false,

    // Records on each campaign whether a Google click ID arrived. Also add
    // "gclid" to campaign_columns. The ID itself is never stored.
    'track_gclid_present' => false,

    // Query parameters that identify a campaign. If you are switching from the
    // Ruby gem, this must match its campaign_columns.
    'campaign_columns' => [
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_term',
        'utm_content',
    ],

    // Your own extra columns on the visits table, such as "hmid".
    'visit_columns' => [],

    // "utm" gives utm_browsers, utm_campaigns and utm_visits. Use a prefix if
    // your app already has tables with the unprefixed names.
    'table_prefix' => '',

    // Database connection name, or null for the default connection.
    'connection' => null,

    // Hash format for new campaigns: "3.4", "3.2" or "3.0". Lookups search all
    // three, so this only matters if a Ruby app will read the new rows.
    'hash_format' => '3.4',

];
