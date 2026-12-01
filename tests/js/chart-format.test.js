import assert from 'node:assert/strict';
import test from 'node:test';
import { formatBytes, formatLoad, formatMetricValue, formatRate, formatStorageBytes, formatStorageGb } from '../../resources/js/chart-format.js';

test('bytes use KB, MB, GB, and TB', () => {
    assert.equal(formatBytes(0), '0 B');
    assert.equal(formatBytes(1024), '1 KB');
    assert.equal(formatBytes(1.5 * 1024 ** 2), '1.5 MB');
    assert.equal(formatBytes(2 * 1024 ** 4), '2 TB');
});

test('storage uses decimal units', () => {
    assert.equal(formatStorageGb(1000), '1 TB');
    assert.equal(formatStorageGb(950), '950 GB');
    assert.equal(formatStorageGb(117342.2), '117.3 TB');
    assert.equal(formatStorageGb(0), '0 B');
    assert.equal(formatStorageBytes(1000 ** 4), '1 TB');
    assert.equal(formatStorageBytes(999.7), '999.7 B');
    assert.equal(formatStorageBytes(999999), '1 MB');
    assert.equal(formatStorageBytes(999.96 * 1000 ** 3), '1 TB');
});

test('network rates append per second', () => {
    assert.equal(formatRate(1024), '1 KB/s');
    assert.equal(formatMetricValue(1024, 'rate'), '1 KB/s');
});

test('load and percent keep their own formatting', () => {
    assert.equal(formatLoad(1.234), '1.23');
    assert.equal(formatMetricValue(42.4, 'percent'), '42%');
});

test('formatMetricValue covers every format emitted by chart definitions', () => {
    assert.equal(formatMetricValue(1536, 'bytes'), '1.5 KB');
    assert.equal(formatMetricValue(1.234, 'load'), '1.23');
    assert.equal(formatMetricValue(42.4, 'percent'), '42%');
    assert.equal(formatMetricValue(1024, 'rate'), '1 KB/s');
    assert.equal(formatMetricValue(1000 ** 4, 'storage'), '1 TB');
    assert.equal(formatMetricValue(null, 'bytes'), '—');
});
