<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Use "*" to trust all reverse proxies (for example Nginx Proxy Manager),
    | or supply a comma-separated list of trusted proxy IPs or CIDR ranges.
    |
    */

    'proxies' => env('TRUSTED_PROXIES', '*'),

];
