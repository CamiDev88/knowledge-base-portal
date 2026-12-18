<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Config;

/**
 * What the browser needs in order to open a WebSocket to Reverb.
 *
 * The front-end bundle is compiled in a container that has no .env, and an
 * image with a hostname compiled into it cannot be deployed anywhere else
 * without rebuilding — so these travel in the page instead of in the bundle,
 * and one image runs against any Reverb host.
 *
 * Only the public app key is ever exposed: the secret is what authenticates
 * the *server* to Reverb, and it never leaves PHP.
 */
final readonly class BroadcastingSettings
{
    /**
     * Null when this installation has no WebSocket server, which is a
     * supported way to run the portal — statuses then refresh on page load.
     *
     * @return array{key: string, host: string, port: int, scheme: string}|null
     */
    public static function forBrowser(): ?array
    {
        // Read loosely: BROADCAST_CONNECTION=null arrives here as PHP null,
        // not as a string, so a strict accessor would throw on a perfectly
        // valid configuration.
        if (Config::get('broadcasting.default') !== 'reverb') {
            return null;
        }

        $key = Config::get('broadcasting.connections.reverb.key');

        if (! is_string($key) || $key === '') {
            return null;
        }

        // Not broadcasting.connections.reverb.options.*: that address is how
        // PHP reaches Reverb, which in Docker is a name only the compose
        // network resolves. See config/portal.php.
        return [
            'key' => $key,
            'host' => (string) Config::get('portal.broadcasting.public_host', ''),
            'port' => (int) Config::get('portal.broadcasting.public_port', 443),
            'scheme' => (string) Config::get('portal.broadcasting.public_scheme', 'https'),
        ];
    }
}
