import assert from 'node:assert/strict';
import test from 'node:test';
import { buildChartTable, chartAnimationDuration, downsampleIndices, sameSeriesData, seriesStats } from '../../resources/js/chart-data.js';

test('downsampling sixty points to twenty-four keeps first and last without duplicates', () => {
    const indices = downsampleIndices(60, 24);

    assert.equal(indices.length, 24);
    assert.equal(indices[0], 0);
    assert.equal(indices.at(-1), 59);
    assert.equal(new Set(indices).size, indices.length);
    assert.deepEqual(indices, [...indices].sort((a, b) => a - b));
});

test('short data keeps every row', () => {
    const merged = [
        { x: 1000, values: [10] },
        { x: 2000, values: [20] },
        { x: 3000, values: [30] },
    ];

    assert.deepEqual(downsampleIndices(merged.length, 24), [0, 1, 2]);

    const table = buildChartTable(merged, [{ label: 'CPU' }], (value) => `${value}%`, (x) => `t${x}`);

    assert.equal(table.total, 3);
    assert.equal(table.sampled, false);
    assert.equal(table.rows.length, 3);
    assert.deepEqual(table.rows.map((row) => row.time), ['t1000', 't2000', 't3000']);
});

test('null chart values become em dashes and long tables are downsampled', () => {
    const merged = Array.from({ length: 30 }, (_, index) => ({
        x: index * 1000,
        values: [index === 5 ? null : index, null],
    }));

    const table = buildChartTable(
        merged,
        [{ label: 'CPU' }, { label: 'Memory' }],
        (value, line, index) => value === null ? '—' : `${line.label}:${value}:${index}`,
        (x) => `t${x}`,
        24,
    );

    assert.equal(table.total, 30);
    assert.equal(table.sampled, true);
    assert.equal(table.rows.length, 24);
    assert.equal(table.rows[0].time, 't0');
    assert.equal(table.rows.at(-1).time, 't29000');
    assert.equal(table.rows[0].cells[0], 'CPU:0:0');
    assert.equal(table.rows[0].cells[1], '—');
});

test('chart animation is 200ms initially, 180ms on update, and zero with reduced motion', () => {
    assert.equal(chartAnimationDuration(true, false), 200);
    assert.equal(chartAnimationDuration(false, false), 180);
    assert.equal(chartAnimationDuration(true, true), 0);
    assert.equal(chartAnimationDuration(false, true), 0);
});

test('identical merged series data is detected so refreshes do not replay animation', () => {
    const first = [{ x: 1, values: [10, null] }, { x: 2, values: [20, 3] }];

    assert.equal(sameSeriesData(first, [{ x: 1, values: [10, null] }, { x: 2, values: [20, 3] }]), true);
    assert.equal(sameSeriesData(first, [{ x: 1, values: [10, null] }, { x: 2, values: [21, 3] }]), false);
    assert.equal(sameSeriesData(first, [{ x: 1, values: [10, null] }]), false);
});

test('series stats ignore nulls and return em dashes for empty input', () => {
    const merged = [
        { x: 1, values: [5, null] },
        { x: 2, values: [null, null] },
        { x: 3, values: [2, null] },
        { x: 4, values: [9, null] },
    ];
    const series = [{ label: 'CPU' }, { label: 'Memory' }];
    const formatValue = (value, line) => `${line.label} ${value}%`;

    assert.deepEqual(seriesStats(merged, series, formatValue), [
        { label: 'CPU', latest: 'CPU 9%', min: 'CPU 2%', max: 'CPU 9%' },
        { label: 'Memory', latest: '—', min: '—', max: '—' },
    ]);

    assert.deepEqual(seriesStats([], series, formatValue), [
        { label: 'CPU', latest: '—', min: '—', max: '—' },
        { label: 'Memory', latest: '—', min: '—', max: '—' },
    ]);
});
