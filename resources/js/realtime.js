import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

let echo = null;
let status = 'unavailable';
let unbindLifecycle = null;

function realtimeConfig() {
    return window.__NOC_REALTIME__ ?? {};
}

function setStatus(next) {
    status = next;

    document.documentElement.setAttribute('data-realtime-status', next);

    if (typeof window !== 'undefined' && typeof window.dispatchEvent === 'function') {
        window.dispatchEvent(new CustomEvent('noc:realtime-status', { detail: { status: next } }));
    }
}

function disableRealtime() {
    unbindLifecycle?.();
    unbindLifecycle = null;
    echo = null;
    window.NocRealtime = {
        enabled: false,
        subscribe: () => () => {},
        get status() {
            return status;
        },
    };

    setStatus('unavailable');
}

export function bindRealtimeLifecycle(target, pusher, onStatus = () => {}) {
    const handlePageHide = () => {
        pusher?.disconnect?.();
    };

    const handlePageShow = (event) => {
        if (!event?.persisted) {
            return;
        }

        onStatus('connecting');
        pusher?.connect?.();
    };

    target.addEventListener('pagehide', handlePageHide);
    target.addEventListener('pageshow', handlePageShow);

    return () => {
        target.removeEventListener('pagehide', handlePageHide);
        target.removeEventListener('pageshow', handlePageShow);
    };
}

export function bootRealtime() {
    const config = realtimeConfig();

    if (!config.enabled || !config.key || !config.host) {
        disableRealtime();

        return null;
    }

    window.Pusher = Pusher;
    setStatus('connecting');

    try {
        echo = new Echo({
            broadcaster: 'reverb',
            key: config.key,
            wsHost: config.host,
            wsPort: config.port,
            wssPort: config.port,
            forceTLS: config.scheme === 'https',
            enabledTransports: ['ws', 'wss'],
            disableStats: true,
        });

        echo.connector?.pusher?.connection?.bind('connected', () => setStatus('connected'));
        echo.connector?.pusher?.connection?.bind('disconnected', () => setStatus('connecting'));
        echo.connector?.pusher?.connection?.bind('unavailable', () => setStatus('unavailable'));
        echo.connector?.pusher?.connection?.bind('failed', () => setStatus('unavailable'));

        unbindLifecycle?.();
        unbindLifecycle = bindRealtimeLifecycle(window, echo.connector?.pusher, setStatus);
    } catch (error) {
        console.error('Realtime could not start; continuing with polling.', error);
        disableRealtime();

        return null;
    }

    window.NocRealtime = {
        enabled: true,
        subscribe: subscribeRealtime,
        get status() {
            return status;
        },
    };

    return echo;
}

export function subscribeRealtime(channel, event, handler) {
    if (!echo) {
        return () => {};
    }

    const privateChannel = echo.private(channel);

    privateChannel.listen(`.${event}`, handler);

    return () => privateChannel.stopListening(`.${event}`, handler);
}
