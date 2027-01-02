import assert from 'node:assert/strict';
import test from 'node:test';
import { COPY_FEEDBACK_MS, activeAnchorForScroll, flashElement, tabIndicatorGeometry } from '../../resources/js/ui.js';

test('copy feedback lasts two seconds per the design contract', () => {
    assert.equal(COPY_FEEDBACK_MS, 2000);
});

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

test('scroll spy picks the last section whose top has crossed the offset', () => {
    const entries = [
        { hash: '#alert-rules', top: 240 },
        { hash: '#alert-email', top: 640 },
        { hash: '#alert-telegram', top: 1040 },
    ];

    assert.equal(activeAnchorForScroll(entries, 0, 96), '#alert-rules');
    assert.equal(activeAnchorForScroll(entries, 700, 96), '#alert-email');
    assert.equal(activeAnchorForScroll(entries, 1400, 96), '#alert-telegram');
    assert.equal(activeAnchorForScroll(entries, 1400, 96, true), '#alert-telegram');
    assert.equal(activeAnchorForScroll([], 100, 96), null);
});

test('rail tooltip anchors to the right of the focused nav item at its vertical centre', async () => {
    const { tooltipAnchor } = await import('../../resources/js/rail-tooltip.js');

    assert.deepEqual(tooltipAnchor({ right: 60, top: 120, height: 44 }), { left: 70, top: 142 });
});
