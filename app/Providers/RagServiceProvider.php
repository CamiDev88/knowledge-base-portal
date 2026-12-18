<?php

declare(strict_types=1);

namespace App\Providers;

use App\Rag\FakeRagGateway;
use App\Rag\HttpRagGateway;
use App\Rag\RagGateway;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

/**
 * Binds the one port the portal depends on to a concrete adapter.
 *
 * This is the only place that decides whether the application talks to the
 * real RAG Document API or to the in-memory double, which is what lets the
 * entire test suite run without a network or an API key.
 */
final class RagServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(RagGateway::class, function (): RagGateway {
            $driver = (string) config('rag.driver');

            return match ($driver) {
                'http' => new HttpRagGateway(
                    baseUrl: (string) config('rag.base_url'),
                    apiKey: config('rag.api_key'),
                    timeout: (int) config('rag.timeout.default'),
                    uploadTimeout: (int) config('rag.timeout.upload'),
                    askTimeout: (int) config('rag.timeout.ask'),
                ),
                'fake' => new FakeRagGateway,
                default => throw new InvalidArgumentException(
                    "Unsupported RAG driver [{$driver}]. Use \"http\" or \"fake\"."
                ),
            };
        });
    }
}
