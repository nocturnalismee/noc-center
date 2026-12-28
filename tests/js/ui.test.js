import assert from 'node:assert/strict';
import test from 'node:test';
import { flashElement, tabIndicatorGeometry } from '../../resources/js/ui.js';

test('tab indicator geometry is relative to the container content box', () => {
    const container = { clientLeft: 4 };
    const active = { offsetLeft: 44, offsetWidth: 96 };

    assert.deepEqual(tabIndicatorGeometry(active, container), { x: 40, width: 96 });
});

test('flashElement adds the value flash class and clears it on animation end', () => {
    const classes = new Set();
    let listener = null;
    const element = {
        classList: {
            add: (name) => classes.add(name),
            remove: (name) => classes.delete(name),
            contains: (name) => classes.has(name),
        },
        addEventListener: (name, callback) => {
            if (name === 'animationend') {
                listener = callback;
            }
        },
        removeEventListener: () => {
            listener = null;
        },
    };

    flashElement(element);

    assert.equal(classes.has('is-value-flash'), true);
    assert.equal(typeof listener, 'function');
    listener();

    assert.equal(classes.has('is-value-flash'), false);
});
