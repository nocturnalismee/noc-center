import { chartAxis, fitChartToContainer, seriesPointRadius } from './chart-scale.js';
import { formatMetricValue } from './chart-format.js';
import {
    buildChartTable,
    chartAnimationDuration,
    sameSeriesData,
    seriesStats,
} from './chart-data.js';

const DEFAULT_SERIES = [
    { metric: 'cpu', label: 'CPU', color: '--chart-cpu' },
    { metric: 'memory', label: 'Memory', color: '--chart-memory' },
    { metric: 'disk', label: 'Disk', color: '--chart-disk' },
];

function cssColor(name) {
    return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
}

const JAKARTA_TIME_ZONE = 'Asia/Jakarta';

const jakartaTickTime = new Intl.DateTimeFormat('en-GB', {
    timeZone: JAKARTA_TIME_ZONE,
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
});

const jakartaTickDay = new Intl.DateTimeFormat('en-GB', {
    timeZone: JAKARTA_TIME_ZONE,
    day: '2-digit',
    month: 'short',
});

const jakartaTooltip = new Intl.DateTimeFormat('en-GB', {
    timeZone: JAKARTA_TIME_ZONE,
    day: '2-digit',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
});

function formatJakarta(value, formatter) {
    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return '';
    }

    return formatter.format(date).replace(',', '');
}

function parseSeries(el) {
    try {
        const parsed = JSON.parse(el.dataset.series || '[]');

        return Array.isArray(parsed) && parsed.length > 0 ? parsed : DEFAULT_SERIES;
    } catch {
        return DEFAULT_SERIES;
    }
}

function parseThresholds(el) {
    try {
        const parsed = JSON.parse(el.dataset.chartThresholds || '[]');

        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

function prefersReducedMotion() {
    return typeof window !== 'undefined'
        && typeof window.matchMedia === 'function'
        && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function animationOptions(initial) {
    return {
        duration: chartAnimationDuration(initial, prefersReducedMotion()),
        easing: 'easeOutQuart',
    };
}

function withAlpha(color, alpha) {
    const value = String(color || '').trim();
    const match = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(value);

    if (!match) {
        return value;
    }

    let hex = match[1];

    if (hex.length === 3) {
        hex = hex.split('').map((part) => part + part).join('');
    }

    const red = parseInt(hex.slice(0, 2), 16);
    const green = parseInt(hex.slice(2, 4), 16);
    const blue = parseInt(hex.slice(4, 6), 16);

    return `rgba(${red}, ${green}, ${blue}, ${alpha})`;
}

function formatChartTableTime(x) {
    const formatted = formatJakarta(x, jakartaTooltip);

    return formatted === '' ? '—' : `${formatted} WIB`;
}

function seriesValueFormatter(unit) {
    return (value, line) => {
        const format = line?.format ?? unit;

        return formatMetricValue(value, format);
    };
}

const thresholdLinesPlugin = {
    id: 'nocThresholds',
    beforeDatasetsDraw(chart, _args, options) {
        const thresholds = Array.isArray(options?.thresholds) ? options.thresholds : [];
        const y = chart.scales?.y;
        const area = chart.chartArea;

        if (!y || !area || thresholds.length === 0) {
            return;
        }

        const ctx = chart.ctx;

        ctx.save();
        ctx.lineWidth = 1;
        ctx.setLineDash([4, 4]);

        thresholds.forEach((threshold) => {
            const value = Number(threshold?.value);

            if (!Number.isFinite(value)) {
                return;
            }

            const pixel = y.getPixelForValue(value);

            if (!Number.isFinite(pixel) || pixel < area.top || pixel > area.bottom) {
                return;
            }

            const token = threshold.tone === 'critical' ? '--critical' : '--warning';

            ctx.strokeStyle = cssColor(token);
            ctx.beginPath();
            ctx.moveTo(area.left, Math.round(pixel) + 0.5);
            ctx.lineTo(area.right, Math.round(pixel) + 0.5);
            ctx.stroke();
        });

        ctx.restore();
    },
};

const crosshairPlugin = {
    id: 'nocCrosshair',
    afterDatasetsDraw(chart) {
        const active = chart.tooltip?.getActiveElements?.() ?? [];

        if (active.length === 0) {
            return;
        }

        const x = Number(active[0]?.element?.x);
        const area = chart.chartArea;

        if (!Number.isFinite(x) || !area || x < area.left || x > area.right) {
            return;
        }

        const ctx = chart.ctx;

        ctx.save();
        ctx.lineWidth = 1;
        ctx.strokeStyle = cssColor('--border-strong');
        ctx.setLineDash([2, 3]);
        ctx.beginPath();
        ctx.moveTo(Math.round(x) + 0.5, area.top);
        ctx.lineTo(Math.round(x) + 0.5, area.bottom);
        ctx.stroke();
        ctx.restore();
    },
};

/**
 * Update the legend latest values, every summary copy, the canvas accessible
 * name, and the collapsed data table from the same merged payload as the plot.
 */
function updateChartMeta(el, series, merged, emptySummary = 'No metric points are available for this range.') {
    const unit = el.dataset.chartUnit || 'percent';
    const formatValue = seriesValueFormatter(unit);
    const stats = seriesStats(merged, series, formatValue);
    const root = el.closest('figure') ?? el;

    root.querySelectorAll('[data-series-latest]').forEach((node, index) => {
        node.textContent = stats[index]?.latest ?? '—';
    });

    const summaryText = merged.length > 0 && stats.length > 0
        ? stats
            .map((entry) => `${entry.label} latest ${entry.latest}, minimum ${entry.min}, maximum ${entry.max}`)
            .join('; ')
        : emptySummary;

    root.querySelectorAll('[data-chart-summary]').forEach((summary) => {
        summary.textContent = summaryText;
    });

    const canvas = el.querySelector('canvas') ?? root.querySelector('canvas');
    const title = root.querySelector('[data-chart-title]')?.textContent?.trim() || 'Chart';

    canvas?.setAttribute('aria-label', `${title} chart. ${summaryText}`);

    const table = buildChartTable(merged, series, formatValue, formatChartTableTime, 24);
    const body = root.querySelector('[data-chart-table-body]');

    if (body) {
        body.textContent = '';

        if (table.rows.length === 0) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');

            cell.colSpan = series.length + 1;
            cell.className = 'py-3 text-[12px] text-text-muted';
            cell.textContent = 'No metric points are available for this range.';
            row.appendChild(cell);
            body.appendChild(row);
        } else {
            table.rows.forEach((entry) => {
                const row = document.createElement('tr');
                const time = document.createElement('td');

                row.className = 'border-b border-divider';
                time.className = 'whitespace-nowrap py-2 pr-4 font-mono text-[12px] text-text-muted';
                time.textContent = entry.time;
                row.appendChild(time);

                entry.cells.forEach((value) => {
                    const cell = document.createElement('td');

                    cell.className = 'py-2 pr-4 text-[12px] tabular-nums text-text';
                    cell.textContent = value;
                    row.appendChild(cell);
                });

                body.appendChild(row);
            });
        }
    }

    const caption = root.querySelector('[data-chart-caption]');

    if (caption) {
        caption.textContent = table.sampled
            ? `Chart data, showing ${table.rows.length} of ${table.total} samples`
            : 'Chart data';
    }
}

/**
 * Merge timestamped points into one dataset per series.
 * A missing timestamp between two points leaves a null so Chart.js breaks the line;
 * the API omits gaps instead of filling them with zero.
 */
function mergePoints(payloads, fallbackStepSeconds) {
    const byTime = new Map();

    payloads.forEach((payload, index) => {
        for (const point of payload.points || []) {
            const timestamp = Date.parse(point.t);

            if (!Number.isFinite(timestamp)) {
                continue;
            }

            if (!byTime.has(timestamp)) {
                byTime.set(timestamp, new Array(payloads.length).fill(null));
            }

            const value = Number(point.v);
            byTime.get(timestamp)[index] = Number.isFinite(value) ? value : null;
        }
    });

    const times = [...byTime.keys()].sort((a, b) => a - b);
    const step = Math.max(
        1,
        ...payloads.map((payload) => Number(payload.resolution) || 0),
        Number(fallbackStepSeconds) || 0,
    ) * 1000;
    const merged = [];

    times.forEach((timestamp, index) => {
        if (index > 0 && timestamp - times[index - 1] > step * 2.5) {
            merged.push({
                x: Math.round((times[index - 1] + timestamp) / 2),
                values: new Array(payloads.length).fill(null),
            });
        }

        merged.push({ x: timestamp, values: byTime.get(timestamp) });
    });

    return merged;
}

export const SKELETON_DELAY_MS = 300;

export function chartErrorMessage(error) {
    const status = Number(error?.status);

    if (Number.isFinite(status) && status >= 500) {
        return `The server could not return chart data (HTTP ${status}). Try again.`;
    }

    if ([401, 403, 404].includes(status)) {
        return 'Chart data is not available for this range.';
    }

    if (error?.name === 'TypeError' || /failed to fetch|network/i.test(String(error?.message ?? ''))) {
        return 'Could not reach the server. Check your connection and try again.';
    }

    return 'Chart data could not be loaded.';
}

export function clearChartSkeleton(el) {
    if (!el) {
        return;
    }

    if (el.__skeletonTimer != null && typeof window !== 'undefined' && typeof window.clearTimeout === 'function') {
        window.clearTimeout(el.__skeletonTimer);
    }

    el.__skeletonTimer = null;
    const skeleton = el.querySelector?.('[data-chart-skeleton]');

    if (skeleton) {
        skeleton.hidden = true;
    }
}

export function scheduleChartSkeleton(el, delay = SKELETON_DELAY_MS) {
    if (!el) {
        return;
    }

    clearChartSkeleton(el);
    const skeleton = el.querySelector?.('[data-chart-skeleton]');

    if (!skeleton || typeof window === 'undefined' || typeof window.setTimeout !== 'function') {
        return;
    }

    el.__skeletonTimer = window.setTimeout(() => {
        el.__skeletonTimer = null;

        if (el.dataset?.chartMounted === 'true'
            && el.dataset?.chartReady !== 'true'
            && el.dataset?.chartError !== 'true') {
            skeleton.hidden = false;
        }
    }, delay);
}

async function fetchPayload(series) {
    const response = await fetch(series.url, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
    });

    if (!response.ok) {
        const error = new Error(`Series request failed (${response.status})`);
        error.status = response.status;
        throw error;
    }

    return response.json();
}

async function loadSeriesData(el, series) {
    const [chartModule, , ...payloads] = await Promise.all([
        import('chart.js/auto'),
        import('chartjs-adapter-date-fns'),
        ...series.map((line) => fetchPayload(line)),
    ]);

    return {
        Chart: chartModule.default,
        merged: mergePoints(payloads, Number(el.dataset.interval) || 60),
    };
}

function chartOptions(el, series, initial = true) {
    const divider = cssColor('--divider');
    const muted = cssColor('--text-muted');
    const unit = el.dataset.chartUnit || 'percent';
    const thresholds = parseThresholds(el);
    const axis = chartAxis(unit);
    const yTicks = axis.ticks ?? {};
    const y = {
        ...axis,
        grid: { color: divider, drawTicks: false },
        border: { display: false },
        ticks: {
            ...yTicks,
            color: muted,
            font: { size: 11 },
            padding: 8,
        },
    };
    const scales = {
        x: {
            type: 'time',
            time: { tooltipFormat: 'dd MMM HH:mm', displayFormats: { hour: 'HH:mm', day: 'dd MMM' } },
            grid: { color: divider, drawTicks: false },
            border: { color: divider },
            ticks: {
                color: muted,
                font: { size: 11 },
                maxRotation: 0,
                autoSkipPadding: 18,
                callback(value) {
                    const span = Number(this.max) - Number(this.min);
                    const formatter = span > 2 * 24 * 60 * 60 * 1000 ? jakartaTickDay : jakartaTickTime;

                    return formatJakarta(value, formatter);
                },
            },
        },
        y,
    };

    return {
        responsive: true,
        maintainAspectRatio: false,
        animation: animationOptions(initial),
        interaction: { mode: 'index', intersect: false },
        plugins: {
            nocThresholds: { thresholds },
            legend: { display: false },
            tooltip: {
                backgroundColor: cssColor('--surface-2'),
                borderColor: cssColor('--border'),
                borderWidth: 1,
                titleColor: cssColor('--text'),
                bodyColor: cssColor('--text-sub'),
                padding: 10,
                displayColors: true,
                callbacks: {
                    title: (items) => {
                        if (!Array.isArray(items) || items.length === 0) {
                            return '';
                        }

                        const timestamp = items[0]?.parsed?.x;

                        return timestamp === undefined || timestamp === null
                            ? ''
                            : `${formatJakarta(timestamp, jakartaTooltip)} WIB`;
                    },
                    label: (context) => {
                        const line = series[context.datasetIndex] ?? {};
                        const format = line.format ?? unit;

                        return `${context.dataset.label}: ${formatMetricValue(context.parsed?.y, format)}`;
                    },
                },
            },
        },
        scales,
    };
}

function buildDatasets(series, merged) {
    const single = series.length === 1;

    return series.map((line, index) => {
        const borderColor = cssColor(line.color || DEFAULT_SERIES[index]?.color || '--chart-cpu');

        return {
            label: line.label,
            data: merged.map((entry) => ({ x: entry.x, y: entry.values[index] })),
            borderColor,
            backgroundColor: single ? withAlpha(borderColor, 0.14) : 'transparent',
            fill: single,
            borderWidth: 1.8,
            yAxisID: 'y',
            pointRadius: seriesPointRadius(merged.length),
            pointHitRadius: 8,
            spanGaps: false,
            tension: 0,
        };
    });
}

function setChartState(el, state, message = '', errorDetail = '') {
    const status = el.querySelector('[data-chart-status]');
    const error = el.querySelector('[data-chart-error]');
    const errorMessage = el.querySelector('[data-chart-error-message]');
    const retry = el.querySelector('[data-chart-retry]');

    el.setAttribute('aria-busy', state === 'loading' ? 'true' : 'false');

    if (state === 'loading') {
        scheduleChartSkeleton(el);
    } else {
        clearChartSkeleton(el);
    }

    if (status) {
        status.hidden = !['loading', 'empty'].includes(state);
        status.textContent = message;
    }

    if (error) {
        error.hidden = state !== 'error';
    }

    if (errorMessage && state === 'error') {
        errorMessage.textContent = errorDetail || 'Chart data could not be loaded.';
    }

    if (retry) {
        retry.disabled = state === 'loading';
    }
}

function resetChartInstance(el) {
    clearChartSkeleton(el);
    el.chart?.destroy?.();
    el.chart = null;
    delete el.dataset.chartMounted;
    delete el.dataset.chartReady;
    delete el.dataset.chartError;
}

function renderEmptySeriesChart(el, series, message) {
    resetChartInstance(el);
    updateChartMeta(el, series, [], message);
    setChartState(el, 'empty', message);
}

/**
 * Mount a time-series chart from one or more `servers.series` URLs.
 *
 * @param {HTMLElement} el
 * @param {string|null} url Optional single-series URL when the element has no data-series payload.
 * @param {{loadSeriesData?: Function}} deps Optional loader for tests.
 */
export async function mountSeriesChart(el, url = null, deps = {}) {
    if (!(el instanceof HTMLElement) || el.dataset.chartMounted === 'true') {
        return;
    }

    const canvas = el.querySelector('canvas');

    if (!canvas) {
        return;
    }

    const series = url
        ? [{ ...DEFAULT_SERIES[0], url }]
        : parseSeries(el);
    const valid = series.filter((line) => typeof line.url === 'string' && line.url !== '');

    if (valid.length === 0) {
        return;
    }

    const load = deps.loadSeriesData ?? loadSeriesData;

    el.dataset.chartMounted = 'true';
    setChartState(el, 'loading', 'Loading chart data…');

    if (el.dataset.chartHasSample === 'false') {
        renderEmptySeriesChart(el, valid, 'No samples received yet.');
        return;
    }

    try {
        const { Chart, merged } = await load(el, valid);

        if (merged.length === 0) {
            renderEmptySeriesChart(el, valid, 'No metric points are available for this range.');
            return;
        }

        updateChartMeta(el, valid, merged);

        el.chart = new Chart(canvas, {
            type: 'line',
            data: { datasets: buildDatasets(valid, merged) },
            options: chartOptions(el, valid, true),
            plugins: [thresholdLinesPlugin, crosshairPlugin],
        });
        el.chart.__chartUnit = el.dataset.chartUnit || 'percent';
        el.chart.__chartData = merged;

        el.dataset.chartReady = 'true';
        setChartState(el, 'ready');
    } catch (error) {
        console.warn('Series chart unavailable', error);
        el.dataset.chartError = 'true';
        setChartState(el, 'error', '', chartErrorMessage(error));
    }
}

/**
 * Update an already-mounted chart without destroying its canvas.
 *
 * Realtime refreshes should leave the previous line visible while the next
 * payload is loading. A destroy-and-remount creates a blank chart for the
 * duration of the three series requests.
 */
export async function updateSeriesChart(el, deps = {}) {
    if (!(el instanceof HTMLElement)) {
        return;
    }

    const canvas = el.querySelector('canvas');

    if (!canvas) {
        return;
    }

    if (!el.chart || el.chart.canvas !== canvas) {
        resetChartInstance(el);
        await mountSeriesChart(el, null, deps);

        return;
    }

    const unit = el.dataset.chartUnit || 'percent';

    if (el.chart.__chartUnit !== unit) {
        resetChartInstance(el);
        await mountSeriesChart(el, null, deps);

        return;
    }

    const series = parseSeries(el);
    const valid = series.filter((line) => typeof line.url === 'string' && line.url !== '');

    if (valid.length === 0) {
        return;
    }

    const load = deps.loadSeriesData ?? loadSeriesData;

    if (el.dataset.chartHasSample === 'false') {
        renderEmptySeriesChart(el, valid, 'No samples received yet.');

        return;
    }

    try {
        const { merged } = await load(el, valid);

        if (merged.length === 0) {
            renderEmptySeriesChart(el, valid, 'No metric points are available for this range.');

            return;
        }

        const unchanged = sameSeriesData(el.chart.__chartData, merged);

        updateChartMeta(el, valid, merged);

        if (!unchanged) {
            el.chart.data.datasets = buildDatasets(valid, merged);
            el.chart.options.animation = animationOptions(false);
            el.chart.__chartData = merged;
            el.chart.resize?.();
            el.chart.update();
        }

        el.dataset.chartReady = 'true';
        setChartState(el, 'ready');
    } catch (error) {
        console.warn('Series chart refresh unavailable', error);
        el.dataset.chartError = 'true';
        setChartState(el, 'error', '', chartErrorMessage(error));
    }
}

export function initSeriesCharts(root = document) {
    root.querySelectorAll('[data-series-chart]').forEach((el) => {
        mountSeriesChart(el);
    });
}

export function refreshSeriesCharts(root = document) {
    root.querySelectorAll('[data-series-chart]').forEach((el) => {
        resetChartInstance(el);
        mountSeriesChart(el);
    });
}

export function updateSeriesCharts(root = document) {
    root.querySelectorAll('[data-series-chart]').forEach((el) => {
        updateSeriesChart(el);
    });
}

export function fitSeriesCharts(root = document) {
    root.querySelectorAll('[data-series-chart]').forEach((el) => {
        fitChartToContainer(el.chart);
    });
}

if (typeof document !== 'undefined') {
    document.addEventListener('click', (event) => {
        const target = event.target;

        if (!(target instanceof Element)) {
            return;
        }

        const retry = target.closest('[data-chart-retry]');
        const chart = retry?.closest('[data-series-chart]');

        if (chart) {
            event.preventDefault();
            resetChartInstance(chart);
            mountSeriesChart(chart);
        }
    });
}

/**
 * Repaint mounted charts from the current CSS tokens without destroying the
 * canvas or refetching series data. Theme switching is purely visual.
 */
export function applySeriesChartTheme(root = document) {
    root.querySelectorAll('[data-series-chart]').forEach((el) => {
        const chart = el.chart;

        if (!chart) {
            return;
        }

        const series = parseSeries(el);
        const single = series.length === 1;

        if (Array.isArray(chart.data?.datasets)) {
            chart.data.datasets.forEach((dataset, index) => {
                const line = series[index] ?? DEFAULT_SERIES[index] ?? {};
                const borderColor = cssColor(line.color || '--chart-cpu');
                dataset.borderColor = borderColor;
                dataset.backgroundColor = single ? withAlpha(borderColor, 0.14) : 'transparent';
            });
        }

        const options = chart.options ?? {};
        const scales = options.scales ?? {};

        if (scales.x) {
            scales.x.grid = { ...(scales.x.grid ?? {}), color: cssColor('--divider') };
            scales.x.border = { ...(scales.x.border ?? {}), color: cssColor('--divider') };
            scales.x.ticks = { ...(scales.x.ticks ?? {}), color: cssColor('--text-muted') };
        }

        if (scales.y) {
            scales.y.grid = { ...(scales.y.grid ?? {}), color: cssColor('--divider') };
            scales.y.ticks = { ...(scales.y.ticks ?? {}), color: cssColor('--text-muted') };
        }

        const tooltip = options.plugins?.tooltip;

        if (tooltip) {
            tooltip.backgroundColor = cssColor('--surface-2');
            tooltip.borderColor = cssColor('--border');
            tooltip.titleColor = cssColor('--text');
            tooltip.bodyColor = cssColor('--text-sub');
        }

        chart.update?.('none');
    });
}

if (typeof window !== 'undefined') {
    window.addEventListener('theme-changed', () => applySeriesChartTheme());
}
