/**
 * Pick at most `maxRows` evenly spaced indices, always keeping the first and
 * last row. Short inputs keep every row.
 *
 * @param {number} count
 * @param {number} maxRows
 * @returns {number[]}
 */
export function downsampleIndices(count, maxRows = 24) {
    const total = Math.max(0, Math.floor(Number(count) || 0));
    const limit = Math.max(1, Math.floor(Number(maxRows) || 1));

    if (total === 0) {
        return [];
    }

    if (total <= limit) {
        return Array.from({ length: total }, (_, index) => index);
    }

    if (limit === 1) {
        return [0];
    }

    const last = total - 1;
    const indices = [];

    for (let row = 0; row < limit; row++) {
        indices.push(Math.round((row * last) / (limit - 1)));
    }

    return [...new Set(indices)].sort((a, b) => a - b);
}

/**
 * Build rows for the accessible data table. Missing cells stay an em dash.
 *
 * @param {Array<{x:number, values:Array<number|null>}>} merged
 * @param {Array<{label?:string}>} series
 * @param {(value:number, line:{label?:string}, index:number) => string} formatValue
 * @param {(x:number) => string} formatTime
 * @param {number} maxRows
 * @returns {{rows: Array<{time:string, cells:string[]}>, total:number, sampled:boolean}}
 */
export function buildChartTable(merged, series, formatValue, formatTime, maxRows = 24) {
    const points = Array.isArray(merged) ? merged : [];
    const lines = Array.isArray(series) ? series : [];
    const total = points.length;
    const indices = downsampleIndices(total, maxRows);

    const rows = indices.map((index) => {
        const point = points[index] ?? {};

        return {
            time: formatTime(point.x),
            cells: lines.map((line, lineIndex) => {
                const value = point.values?.[lineIndex];

                return value === null || value === undefined
                    ? '—'
                    : formatValue(value, line, lineIndex);
            }),
        };
    });

    return {
        rows,
        total,
        sampled: total > indices.length,
    };
}

/**
 * Chart animation length: 200ms on first render, 180ms on update, and zero
 * when the visitor prefers reduced motion.
 *
 * @param {boolean} initial
 * @param {boolean} reduced
 * @returns {number}
 */
export function chartAnimationDuration(initial = true, reduced = false) {
    if (reduced) {
        return 0;
    }

    return initial ? 200 : 180;
}

/**
 * True when two merged point sets carry identical timestamps and values.
 * Realtime refreshes with unchanged data skip replaying the chart animation.
 *
 * @param {Array<{x:number, values:Array<number|null>}>} a
 * @param {Array<{x:number, values:Array<number|null>}>} b
 * @returns {boolean}
 */
export function sameSeriesData(a, b) {
    const left = Array.isArray(a) ? a : [];
    const right = Array.isArray(b) ? b : [];

    if (left.length !== right.length) {
        return false;
    }

    return left.every((row, index) => {
        const other = right[index];

        if (!other || row?.x !== other.x) {
            return false;
        }

        const leftValues = Array.isArray(row.values) ? row.values : [];
        const rightValues = Array.isArray(other.values) ? other.values : [];

        if (leftValues.length !== rightValues.length) {
            return false;
        }

        return leftValues.every((value, valueIndex) => (value ?? null) === (rightValues[valueIndex] ?? null));
    });
}

/**
 * Latest, minimum, and maximum for each series. Null gaps are ignored and an
 * empty series reports an em dash for every statistic.
 *
 * @param {Array<{x:number, values:Array<number|null>}>} merged
 * @param {Array<{label?:string}>} series
 * @param {(value:number, line:{label?:string}, index:number) => string} formatValue
 * @returns {Array<{label:string, latest:string, min:string, max:string}>}
 */
export function seriesStats(merged, series, formatValue) {
    const points = Array.isArray(merged) ? merged : [];
    const lines = Array.isArray(series) ? series : [];

    return lines.map((line, lineIndex) => {
        const values = points
            .map((point) => point?.values?.[lineIndex])
            .filter((value) => value !== null && value !== undefined && value !== '')
            .map((value) => Number(value))
            .filter((value) => Number.isFinite(value));
        const label = String(line?.label ?? '');

        if (values.length === 0) {
            return { label, latest: '—', min: '—', max: '—' };
        }

        const latest = values[values.length - 1];
        const min = Math.min(...values);
        const max = Math.max(...values);

        return {
            label,
            latest: formatValue(latest, line, lineIndex),
            min: formatValue(min, line, lineIndex),
            max: formatValue(max, line, lineIndex),
        };
    });
}
