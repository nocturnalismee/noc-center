import assert from 'node:assert/strict';
import test from 'node:test';
import {
    checklistComplete,
    loadChecklist,
    markChecklistStep,
    saveChecklist,
} from '../../resources/js/install-checklist.js';

function memoryStorage() {
    const values = new Map();

    return {
        getItem(key) {
            return values.has(key) ? values.get(key) : null;
        },
        setItem(key, value) {
            values.set(key, String(value));
        },
    };
}

test('install checklist state persists across reloads', () => {
    const storage = memoryStorage();

    assert.deepEqual(loadChecklist(storage, 'server-1'), [false, false, false]);

    const next = markChecklistStep(loadChecklist(storage, 'server-1'), 0);
    saveChecklist(storage, 'server-1', next);

    assert.deepEqual(loadChecklist(storage, 'server-1'), [true, false, false]);
    assert.equal(checklistComplete(loadChecklist(storage, 'server-1')), false);
    assert.deepEqual(markChecklistStep(next, 2), [true, false, true]);
    assert.equal(checklistComplete([true, true, true]), true);
});

test('corrupt or unavailable storage falls back to unchecked state', () => {
    const corrupt = {
        getItem: () => '{broken',
        setItem: () => {
            throw new Error('quota');
        },
    };

    assert.deepEqual(loadChecklist(corrupt, 'server-1'), [false, false, false]);
    assert.doesNotThrow(() => saveChecklist(corrupt, 'server-1', [true, false, false]));
    assert.deepEqual(loadChecklist({ getItem: () => JSON.stringify([true, false]) }, 'server-1'), [false, false, false]);
});
