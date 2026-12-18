import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

/**
 * Laravel Echo, configured from the page rather than from the build.
 *
 * Vite would happily inline VITE_* variables, but the front-end bundle is
 * compiled in a Docker stage that has no .env — and baking a hostname into an
 * image means rebuilding it to deploy anywhere else. The server renders the
 * connection details into the layout instead, so one image runs against any
 * Reverb host by changing the environment and restarting.
 *
 * Broadcasting is optional: with no configuration on the page the portal still
 * works and statuses refresh when a page is opened, so we say so once and
 * leave window.Echo null for the listeners to skip.
 */
export default function createEcho() {
    const config = readConfig();

    if (!config?.key) {
        console.warn(
            'Broadcasting is not configured, so live updates are off. ' +
                'Document statuses will refresh when a page is loaded.',
        );

        return null;
    }

    // Echo's reverb broadcaster is Pusher-protocol compatible and expects the
    // client on the global.
    window.Pusher = Pusher;

    const port = Number(config.port) || 8081;

    return new Echo({
        broadcaster: 'reverb',
        key: config.key,
        wsHost: config.host || window.location.hostname,
        wsPort: port,
        wssPort: port,
        forceTLS: config.scheme === 'https',
        enabledTransports: ['ws', 'wss'],
    });
}

function readConfig() {
    const element = document.getElementById('broadcasting-config');

    if (!element?.textContent) {
        return null;
    }

    try {
        return JSON.parse(element.textContent);
    } catch (error) {
        console.error('Could not read the broadcasting configuration.', error);

        return null;
    }
}
