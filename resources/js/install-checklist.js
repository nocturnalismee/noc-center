const STEP_COUNT = 3;

function storageKey(key) {
    return `noc.install-checklist.${key}`;
}

function emptyState() {
    return [false, false, false];
}

export function loadChecklist(storage, key) {
    try {
        const parsed = JSON.parse(storage?.getItem(storageKey(key)) ?? 'null');

        if (Array.isArray(parsed)
            && parsed.length === STEP_COUNT
            && parsed.every((value) => typeof value === 'boolean')) {
            return parsed;
        }
    } catch {
        // Corrupt or unavailable storage falls back to unchecked steps.
    }

    return emptyState();
}

export function saveChecklist(storage, key, state) {
    try {
        storage?.setItem(storageKey(key), JSON.stringify(state));
    } catch {
        // Storage can be unavailable (private mode or quota); progress stays in memory.
    }
}

export function markChecklistStep(state, index) {
    const next = Array.isArray(state) && state.length === STEP_COUNT ? [...state] : emptyState();

    if (Number.isInteger(index) && index >= 0 && index < STEP_COUNT) {
        next[index] = true;
    }

    return next;
}

export function checklistComplete(state) {
    return Array.isArray(state)
        && state.length === STEP_COUNT
        && state.every((value) => value === true);
}

export function initInstallChecklists(root = document) {
    root.querySelectorAll('[data-install-checklist]').forEach((list) => {
        if (list.dataset.installChecklistReady === 'true') {
            return;
        }

        list.dataset.installChecklistReady = 'true';

        const key = list.dataset.installKey;
        const boxes = Array.from(list.querySelectorAll('[data-install-check]'));
        const status = document.querySelector('[data-install-status]');
        const pollUrl = list.dataset.installPollUrl;
        const timeoutMs = Number(list.dataset.installTimeoutMs) || 600000;

        if (!key || boxes.length !== STEP_COUNT) {
            return;
        }

        let state = loadChecklist(window.localStorage, key);
        let startedAt = Date.now();
        let timer = null;

        const render = () => {
            boxes.forEach((box, index) => {
                box.checked = Boolean(state[index]);
            });
        };

        const setStatus = (message) => {
            if (status) {
                status.textContent = message;
            }
        };

        const persist = () => {
            saveChecklist(window.localStorage, key, state);
            render();
        };

        const stop = () => {
            if (timer !== null) {
                window.clearInterval(timer);
                timer = null;
            }
        };

        const checkStatus = async () => {
            if (document.hidden || state[2] || !pollUrl) {
                return;
            }

            if (Date.now() - startedAt > timeoutMs) {
                stop();
                setStatus('Still waiting for the first sample. Open the waiting page for troubleshooting.');

                return;
            }

            try {
                const response = await fetch(pollUrl, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });

                if (!response.ok) {
                    return;
                }

                const data = await response.json();

                if (data?.has_sample) {
                    state = markChecklistStep(state, 2);
                    persist();
                    stop();
                    setStatus('First sample received. Open the server to see live metrics.');
                }
            } catch {
                // A transient network failure leaves the checklist waiting; the next poll retries.
            }
        };

        const start = () => {
            if (timer !== null || state[2]) {
                return;
            }

            timer = window.setInterval(checkStatus, 5000);
        };

        boxes.forEach((box, index) => {
            box.addEventListener('change', () => {
                const next = [...state];
                next[index] = box.checked;
                state = next;
                saveChecklist(window.localStorage, key, state);
            });
        });

        document.addEventListener('noc:copied', (event) => {
            if (event?.detail?.targetId === 'agent-token' && !state[0]) {
                state = markChecklistStep(state, 0);
                persist();

                if (!state[2]) {
                    setStatus('Token copied. Install the agent, then wait for the first sample.');
                } else if (checklistComplete(state)) {
                    setStatus('Installation steps complete.');
                }
            }
        });

        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                stop();
                startedAt = Date.now();
            } else if (!state[2]) {
                start();
                checkStatus();
            }
        });

        render();

        if (checklistComplete(state)) {
            setStatus('Installation steps complete.');
        } else if (!state[2]) {
            start();
            checkStatus();
        }
    });
}
