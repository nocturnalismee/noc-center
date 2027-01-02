import assert from 'node:assert/strict';
import test from 'node:test';
import {
    SKELETON_DELAY_MS,
    chartErrorMessage,
    clearChartSkeleton,
    scheduleChartSkeleton,
} from '../../resources/js/charts.js';

test('chart skeleton waits 300ms and clears immediately when data is ready', () => {
    const skeleton = { hidden: true };
    const el = {
        dataset: { chartMounted: 'true' },
        querySelector(selector) {
            return selector === '[data-chart-skeleton]' ? skeleton : null;
        },
    };
    const timers = [];
    globalThis.window = {
        setTimeout(callback, delay) {
            timers.push({ callback, delay });
            return 1;
        },
        clearTimeout() {},
    };

    try {
        assert.equal(SKELETON_DELAY_MS, 300);
        scheduleChartSkeleton(el);
        assert.equal(timers.length, 1);
        assert.equal(timers[0].delay, 300);
        assert.equal(skeleton.hidden, true);

        timers[0].callback();
        assert.equal(skeleton.hidden, false);

        clearChartSkeleton(el);
        assert.equal(skeleton.hidden, true);
    } finally {
        delete globalThis.window;
    }
});

test('chart errors explain network and server failures clearly', () => {
    assert.match(chartErrorMessage({ name: 'TypeError', message: 'Failed to fetch' }), /reach the server/i);
    assert.match(chartErrorMessage({ status: 500 }), /server could not return chart data/i);
    assert.match(chartErrorMessage({ status: 403 }), /not available/i);
    assert.match(chartErrorMessage({}), /could not be loaded/i);
});
