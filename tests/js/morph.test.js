import assert from 'node:assert/strict';
import test from 'node:test';
import { createMorphedHandler } from '../../resources/js/morph.js';

test('a Livewire morph refreshes charts after the DOM update', () => {
    const calls = [];
    const element = { id: 'updated-dom' };
    const handler = createMorphedHandler({
        fitSeriesCharts: (el) => calls.push(['fit', el]),
        updateSeriesCharts: (el) => calls.push(['update', el]),
        initTabs: (el) => calls.push(['tabs', el]),
        initLiveValues: (el) => calls.push(['live', el]),
        initWaitingIndicators: (el) => calls.push(['waiting', el]),
        requestAnimationFrame: (callback) => callback(),
    });

    handler(element);

    assert.deepEqual(calls.map(([name]) => name), [
        'update',
        'fit',
        'tabs',
        'live',
        'waiting',
    ]);
    assert.ok(calls.every(([, el]) => el === element));
});
