<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | RAG Document API
    |--------------------------------------------------------------------------
    |
    | Connection details for the upstream RAG Document API. The portal never
    | talks to a model provider itself: every embedding, search and answer
    | comes from this service, reached through App\Rag\RagGateway.
    |
    */

    'base_url' => env('RAG_API_URL', 'http://localhost:8000'),

    /*
    | Sent as the X-API-Key header on every request. Service-to-service auth
    | only — this is never a per-user credential.
    */
    'api_key' => env('RAG_API_KEY'),

    'timeout' => [
        // Uploads carry a whole PDF, so they get a longer budget than reads.
        'default' => (int) env('RAG_TIMEOUT', 15),
        'upload' => (int) env('RAG_UPLOAD_TIMEOUT', 60),
        // Answering a question runs retrieval plus an LLM call upstream.
        'ask' => (int) env('RAG_ASK_TIMEOUT', 120),
    ],

    /*
    | Which implementation backs App\Rag\RagGateway: "http" talks to the real
    | service, "fake" is the in-memory double. Tests and CI use "fake" so no
    | automated run ever reaches a model provider.
    */
    'driver' => env('RAG_DRIVER', 'http'),

];
