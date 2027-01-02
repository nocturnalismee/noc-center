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

test('a window theme change recolors mounted charts in place without remounting or refetching', async () => {
    const windowTarget = eventTargetStub();
    const documentTarget = eventTargetStub();
    let tokenColor = '#111111';
    const updates = [];
    const dataset = { borderColor: '#000000', backgroundColor: 'transparent', yAxisID: 'y' };
    const chart = {
        data: { datasets: [dataset] },
        options: {
            scales: {
                x: { grid: { color: '' }, border: { color: '' }, ticks: { color: '' } },
                y: { grid: { color: '' }, border: { display: false }, ticks: { color: '' } },
            },
            plugins: { tooltip: { backgroundColor: '', borderColor: '', titleColor: '', bodyColor: '' } },
        },
        update(mode) {
            updates.push(mode);
        },
    };
    const chartElement = {
        dataset: {
            chartUnit: 'percent',
            series: JSON.stringify([{ metric: 'cpu', label: 'CPU', color: '--chart-cpu', url: '/series' }]),
        },
        chart,
    };
    let chartQueries = 0;
    let createdElements = 0;

    documentTarget.querySelectorAll = (selector) => {
        if (selector === '[data-series-chart]') {
            chartQueries += 1;

            return [chartElement];
        }

        return [];
    };
    documentTarget.createElement = () => {
        createdElements += 1;

        return {};
    };

    globalThis.window = windowTarget;
    globalThis.document = documentTarget;
    globalThis.HTMLElement = class {};
    globalThis.getComputedStyle = () => ({ getPropertyValue: () => tokenColor });

    try {
        await import('../../resources/js/charts.js?theme-in-place');

        assert.equal(typeof windowTarget.listeners.get('theme-changed'), 'function');

        windowTarget.dispatch('theme-changed');

        assert.equal(updates.at(-1), 'none', 'theme changes must repaint without chart animation');
        assert.equal(dataset.borderColor, '#111111', 'dataset colour resolves from the current token');
        assert.equal(createdElements, 0, 'theme changes must not create replacement chart DOM');

        tokenColor = '#222222';
        windowTarget.dispatch('theme-changed');

        assert.equal(dataset.borderColor, '#222222');
        assert.equal(chartQueries, 2);
        assert.deepEqual(updates, ['none', 'none']);
    } finally {
        delete globalThis.window;
        delete globalThis.document;
        delete globalThis.HTMLElement;
        delete globalThis.getComputedStyle;
    }
});
