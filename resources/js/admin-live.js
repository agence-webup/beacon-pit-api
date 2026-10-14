import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

const config = window.beaconPitLive;

// Replaces the counter of each menu entry with the one the server rendered (or removes it when there is none).
async function refreshBadges() {
    try {
        const response = await fetch(config.badgesUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });

        if (!response.ok) {
            return;
        }

        for (const [url, html] of Object.entries(await response.json())) {
            document.querySelectorAll('a.fi-sidebar-item-btn').forEach((link) => {
                if (link.href !== url) {
                    return;
                }

                link.querySelector('.fi-sidebar-item-badge-ctn')?.remove();
                link.insertAdjacentHTML('beforeend', html);
            });
        }
    } catch {
        // Offline or signed out: the counters keep their last value.
    }
}

// A burst of events (a panel failing in a loop) triggers a single request.
let pending = null;

function scheduleRefresh() {
    clearTimeout(pending);
    pending = setTimeout(refreshBadges, 300);
}

if (config) {
    window.Pusher = Pusher;

    const echo = new Echo({
        broadcaster: 'reverb',
        key: config.key,
        wsHost: config.host,
        wsPort: config.port,
        wssPort: config.port,
        forceTLS: config.scheme === 'https',
        enabledTransports: ['ws', 'wss'],
        authEndpoint: '/broadcasting/auth',
        auth: { headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' } },
    });

    echo.private('admin.navigation')
        .listen('.badges.changed', scheduleRefresh);

    // Events sent while the socket was down are lost: catch up when it comes back.
    echo.connector.pusher.connection.bind('connected', scheduleRefresh);

    window.beaconPitEcho = echo;
}
