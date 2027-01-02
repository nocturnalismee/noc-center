export const CONNECTION_MESSAGES = {
    poll: 'Connection lost — showing the last data received. Retrying automatically.',
    realtime: 'Realtime unavailable — falling back to polling.',
};

/**
 * Manage the global connection banner. Multiple sources (Livewire polling and
 * the realtime socket) can fail independently; the banner stays visible until
 * every failing source reports recovery.
 */
export function createConnectionStatus(banner) {
    const active = new Set();
    const priority = ['poll', 'realtime'];

    const render = () => {
        if (!banner) {
            return;
        }

        const reason = priority.find((key) => active.has(key)) ?? [...active][0] ?? null;
        const message = reason ? (CONNECTION_MESSAGES[reason] ?? '') : '';

        banner.hidden = message === '';
        banner.textContent = message;
        if (banner.dataset) {
            banner.dataset.state = message === '' ? 'ok' : 'degraded';
        }
    };

    return {
        set(reason, failed) {
            if (failed) {
                active.add(reason);
            } else {
                active.delete(reason);
            }

            render();
        },
        get state() {
            return active.size > 0 ? 'degraded' : 'ok';
        },
    };
}

export function registerLivewireConnectionStatus(livewire, banner) {
    const status = createConnectionStatus(banner);

    // Livewire 4 request interceptors expose network failures; the legacy
    // `commit` hook only reports server-side errors and finishes silently on
    // a dropped connection.
    if (typeof livewire?.interceptRequest === 'function') {
        livewire.interceptRequest(({ onFailure, onSuccess }) => {
            onFailure?.(() => status.set('poll', true));
            onSuccess?.(() => status.set('poll', false));
        });

        return status;
    }

    livewire?.hook?.('commit', ({ fail, respond, succeed }) => {
        let failed = false;

        fail?.(() => {
            failed = true;
            status.set('poll', true);
        });

        const clear = () => {
            if (!failed) {
                status.set('poll', false);
            }
        };

        succeed?.(clear);
        respond?.(clear);
    });

    return status;
}

export function realtimeFailure(enabled, status) {
    return Boolean(enabled) && status === 'unavailable';
}
