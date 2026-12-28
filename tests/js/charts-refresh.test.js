import assert from 'node:assert/strict';
import test from 'node:test';

function node(tag = 'div') {
    const attrs = new Map();

    return {
        tagName: tag.toUpperCase(),
        children: [],
        className: '',
        colSpan: 1,
        hidden: false,
        disabled: false,
        attrs,
        _text: '',
        get textContent() {
            return this._text;
        },
        set textContent(value) {
            this._text = String(value);

            if (value === '') {
                this.children = [];
            }
        },
        appendChild(child) {
            this.children.push(child);

            return child;
        },
        setAttribute(name, value) {
            attrs.set(name, String(value));
        },
        getAttribute(name) {
            return attrs.has(name) ? attrs.get(name) : null;
        },
        hasAttribute(name) {
            return attrs.has(name);
        },
        classList: {
            add() {},
            remove() {},
            contains() {
                return false;
            },
        },
        querySelector() {
            return null;
        },
        querySelectorAll() {
            return [];
        },
    };
}

function setupChartDom({ series = [], hasSample = true } = {}) {
    const latest = [node('span'), node('span')];
    latest[0].textContent = '42%';
    latest[1].textContent = '68%';

    const summary = node('p');
    summary.textContent = 'Old summary';

    const title = node('h3');
    title.textContent = 'CPU';

    const canvas = node('canvas');
    canvas.setAttribute('aria-label', 'CPU chart. Old summary');

    const tableBody = node('tbody');
    const caption = node('caption');
    const status = node('div');
    status.hidden = true;
    const error = node('div');
    error.hidden = true;
    const retry = node('button');

    const figure = {
        querySelectorAll(selector) {
            if (selector === '[data-series-latest]') {
                return latest;
            }

            if (selector === '[data-chart-summary]') {
                return [summary];
            }

            return [];
        },
        querySelector() {
            return null;
        },
    };

    figure.querySelector = (selector) => {
        if (selector === '[data-chart-summary]') {
            return summary;
        }

        return null;
    };

    const el = Object.create(HTMLElement.prototype);

    el.dataset = {
        chartUnit: 'percent',
        series: JSON.stringify(series.length > 0 ? series : [
            { metric: 'cpu', label: 'CPU', color: '--chart-cpu', url: '/servers/1/series' },
        ]),
        interval: '60',
        chartHasSample: hasSample ? 'true' : 'false',
        chartMounted: 'true',
        chartReady: 'true',
    };
    el.chart = {
        canvas,
        data: { datasets: [] },
        options: { animation: {} },
        __chartUnit: 'percent',
        __chartData: [{ x: 1, values: [1] }],
        destroyed: false,
        destroy() {
            this.destroyed = true;
        },
        update() {},
        resize() {},
    };
    el.setAttribute = () => {};
    el.closest = (selector) => (selector === 'figure' ? figure : null);
    el.querySelector = (selector) => {
        if (selector === 'canvas') {
            return canvas;
        }

        if (selector === '[data-chart-status]') {
            return status;
        }

        if (selector === '[data-chart-error]') {
            return error;
        }

        if (selector === '[data-chart-retry]') {
            return retry;
        }

        return null;
    };

    return { el, figure, latest, summary, title, canvas, tableBody, caption, status, figureNode: figure };
}

function installGlobals() {
    class FakeHTMLElement {}

    FakeHTMLElement.prototype.setAttribute = () => {};

    const document = {
        documentElement: {},
        addEventListener() {},
        createElement: (tag) => node(tag),
    };

    const window = {
        addEventListener() {},
        matchMedia: () => ({ matches: false }),
    };

    globalThis.HTMLElement = FakeHTMLElement;
    globalThis.document = document;
    globalThis.window = window;
    globalThis.Element = class {};
    globalThis.getComputedStyle = () => ({
        getPropertyValue: () => '#123456',
    });

    return () => {
        delete globalThis.HTMLElement;
        delete globalThis.document;
        delete globalThis.window;
        delete globalThis.Element;
        delete globalThis.getComputedStyle;
    };
}

function makeRoot(parts) {
    return parts;
}

test('an empty refresh destroys the plot and clears legend, summary, table, and canvas label', async () => {
    const cleanup = installGlobals();

    try {
        const { updateSeriesChart } = await import('../../resources/js/charts.js?empty-refresh');
        const dom = setupChartDom();
        const oldChart = dom.el.chart;
        const load = async () => ({ Chart: class {}, merged: [] });

        // Point root hooks at the table nodes too.
        dom.figure.querySelector = (selector) => {
            if (selector === '[data-chart-summary]') return dom.summary;
            if (selector === '[data-chart-table-body]') return dom.tableBody;
            if (selector === '[data-chart-caption]') return dom.caption;
            if (selector === '[data-chart-title]') return dom.title;
            return null;
        };

        await updateSeriesChart(dom.el, { loadSeriesData: load });

        assert.equal(oldChart.destroyed, true, 'the stale Chart.js instance must be destroyed');
        assert.equal(dom.el.chart, null);
        assert.equal(dom.el.dataset.chartReady, undefined);
        assert.equal(dom.latest[0].textContent, '—');
        assert.equal(dom.latest[1].textContent, '—');
        assert.equal(dom.summary.textContent, 'No metric points are available for this range.');
        assert.match(dom.canvas.getAttribute('aria-label'), /CPU chart\. No metric points are available for this range\./);
        assert.equal(dom.tableBody.children.length, 1);
        assert.equal(dom.tableBody.children[0].children[0].textContent, 'No metric points are available for this range.');
        assert.equal(dom.caption.textContent, 'Chart data');
    } finally {
        cleanup();
    }
});

test('a no-sample refresh destroys the plot and resets stale metadata', async () => {
    const cleanup = installGlobals();

    try {
        const { updateSeriesChart } = await import('../../resources/js/charts.js?no-sample-refresh');
        const dom = setupChartDom({ hasSample: false });
        const oldChart = dom.el.chart;
        let loaded = false;
        const load = async () => {
            loaded = true;

            return { Chart: class {}, merged: [] };
        };

        dom.figure.querySelector = (selector) => {
            if (selector === '[data-chart-summary]') return dom.summary;
            if (selector === '[data-chart-table-body]') return dom.tableBody;
            if (selector === '[data-chart-caption]') return dom.caption;
            if (selector === '[data-chart-title]') return dom.title;
            return null;
        };

        await updateSeriesChart(dom.el, { loadSeriesData: load });

        assert.equal(loaded, false);
        assert.equal(oldChart.destroyed, true);
        assert.equal(dom.el.chart, null);
        assert.equal(dom.latest[0].textContent, '—');
        assert.equal(dom.summary.textContent, 'No samples received yet.');
        assert.match(dom.canvas.getAttribute('aria-label'), /No samples received yet\./);
    } finally {
        cleanup();
    }
});

test('a chart cleared to empty mounts fresh data when samples arrive', async () => {
    const cleanup = installGlobals();

    try {
        const { updateSeriesChart } = await import('../../resources/js/charts.js?empty-then-data');
        const dom = setupChartDom();
        const created = [];
        class FakeChart {
            constructor(canvas, config) {
                this.canvas = canvas;
                this.data = config.data;
                this.options = config.options;
                created.push(this);
            }

            destroy() {}
            update() {}
            resize() {}
        }

        dom.figure.querySelector = (selector) => {
            if (selector === '[data-chart-summary]') return dom.summary;
            if (selector === '[data-chart-table-body]') return dom.tableBody;
            if (selector === '[data-chart-caption]') return dom.caption;
            if (selector === '[data-chart-title]') return dom.title;
            return null;
        };

        await updateSeriesChart(dom.el, { loadSeriesData: async () => ({ Chart: FakeChart, merged: [] }) });
        assert.equal(dom.el.chart, null);

        dom.el.dataset.chartHasSample = 'true';
        await updateSeriesChart(dom.el, {
            loadSeriesData: async () => ({
                Chart: FakeChart,
                merged: [{ x: Date.parse('2026-11-23T10:00:00Z'), values: [12] }],
            }),
        });

        assert.equal(created.length, 1);
        assert.equal(dom.el.chart, created[0]);
        assert.equal(dom.el.dataset.chartReady, 'true');
        assert.equal(dom.latest[0].textContent, '12%');
        assert.equal(dom.latest[1].textContent, '—');
        assert.match(dom.summary.textContent, /CPU latest 12%/);
        assert.match(dom.canvas.getAttribute('aria-label'), /CPU chart\. CPU latest 12%/);
    } finally {
        cleanup();
    }
});

test('chart updates refresh every summary copy and the canvas accessible name', async () => {
    const cleanup = installGlobals();

    try {
        const { updateSeriesChart } = await import('../../resources/js/charts.js?summary-refresh');
        const dom = setupChartDom();
        const secondSummary = node('p');
        secondSummary.textContent = 'Old copy';
        dom.figure.querySelectorAll = (selector) => {
            if (selector === '[data-series-latest]') return dom.latest;
            if (selector === '[data-chart-summary]') return [dom.summary, secondSummary];
            return [];
        };
        dom.figure.querySelector = (selector) => {
            if (selector === '[data-chart-summary]') return dom.summary;
            if (selector === '[data-chart-table-body]') return dom.tableBody;
            if (selector === '[data-chart-caption]') return dom.caption;
            if (selector === '[data-chart-title]') return dom.title;
            return null;
        };
        dom.el.chart.__chartData = [];

        await updateSeriesChart(dom.el, {
            loadSeriesData: async () => ({
                Chart: class {},
                merged: [{ x: Date.parse('2026-11-23T10:00:00Z'), values: [55] }],
            }),
        });

        const expected = 'CPU latest 55%, minimum 55%, maximum 55%';

        assert.equal(dom.summary.textContent, expected);
        assert.equal(secondSummary.textContent, expected);
        assert.equal(dom.canvas.getAttribute('aria-label'), `CPU chart. ${expected}`);
    } finally {
        cleanup();
    }
});
