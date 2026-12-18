<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Usage quotas
    |--------------------------------------------------------------------------
    |
    | Asking a question is the operation that costs money upstream: it runs a
    | retrieval and then an LLM call. Uploads are bounded by file size and
    | storage, so the quota that matters is the number of questions a workspace
    | may ask per calendar month.
    |
    | A workspace with its own `monthly_question_limit` overrides this; the rest
    | follow whatever is configured here.
    |
    */

    // A blank or non-numeric value casts to 0, and a limit of zero would put
    // every workspace that follows this default permanently over quota. Fall
    // back to the documented default instead.
    'monthly_question_limit' => ((int) env('PORTAL_MONTHLY_QUESTION_LIMIT', 200)) ?: 200,

    /*
    |--------------------------------------------------------------------------
    | Where the browser reaches the WebSocket server
    |--------------------------------------------------------------------------
    |
    | Laravel's broadcasting configuration has a single address for Reverb,
    | which is right when both the application and the browser reach it the
    | same way. In Docker they do not: PHP publishes events to the container
    | ("reverb" on the compose network) while the browser has to dial the
    | published port on the host ("localhost"). Using one value for both means
    | either the server cannot publish or the browser cannot connect.
    |
    | These are the browser's side of that, and they fall back to the server's
    | address so an installation where the two coincide needs nothing extra.
    |
    */

    'broadcasting' => [
        'public_host' => env('REVERB_PUBLIC_HOST', env('REVERB_HOST', '')),
        'public_port' => (int) env('REVERB_PUBLIC_PORT', env('REVERB_PORT', 443)),
        'public_scheme' => env('REVERB_PUBLIC_SCHEME', env('REVERB_SCHEME', 'https')),
    ],

];
