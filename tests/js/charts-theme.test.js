import assert from 'node:assert/strict';
import test from 'node:test';

function eventTargetStub() {
    const listeners = new Map();

    return {
        listeners,
        addEventListener(type, listener) {
            listeners.set(type, listener);
        },
        dispatch(type) {
            listeners.get(type)?.();
        },
    };
}

test('a window theme change refreshes mounted charts', async () => {
    const windowTarget = eventTargetStub();
    const documentTarget = eventTargetStub();
    let chartQueries = 0;

    documentTarget.querySelectorAll = () => {
        chartQueries += 1;

        return [];
    };

    globalThis.window = windowTarget;
    globalThis.document = documentTarget;
    globalThis.HTMLElement = class {};

    try {
        await import('../../resources/js/charts.js?theme-regression');

        windowTarget.dispatch('theme-changed');

        assert.equal(
            chartQueries,
            1,
            'charts must refresh when the window emits theme-changed',
        );
    } finally {
        delete globalThis.window;
        delete globalThis.document;
        delete globalThis.HTMLElement;
    }
});
