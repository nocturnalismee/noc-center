import assert from 'node:assert/strict';
import test from 'node:test';
import { focusableElements, nextFocusIndex } from '../../resources/js/focus.js';

function element(attributes = {}, extra = {}) {
    const attrs = new Map(Object.entries(attributes));

    return {
        disabled: false,
        hidden: false,
        getAttribute(name) {
            return attrs.has(name) ? attrs.get(name) : null;
        },
        hasAttribute(name) {
            return attrs.has(name);
        },
        closest() {
            return null;
        },
        ...extra,
    };
}

test('focusableElements excludes disabled, hidden, and negative-tabindex controls', () => {
    const allowed = element({});
    const disabled = element({}, { disabled: true });
    const hidden = element({ hidden: '' }, { hidden: true });
    const ariaHidden = element({ 'aria-hidden': 'true' });
    const negativeTabindex = element({ tabindex: '-1' });
    const nestedInert = element({}, { closest: (selector) => selector.includes('[inert]') ? element({ inert: '' }) : null });
    const container = {
        querySelectorAll() {
            return [allowed, disabled, hidden, ariaHidden, negativeTabindex, nestedInert];
        },
    };

    assert.deepEqual(focusableElements(container), [allowed]);
});

test('focusableElements excludes controls with no layout box or computed-hidden styles', () => {
    const allowed = element({});
    const displayHidden = element({}, {
        getClientRects() {
            return [];
        },
    });
    const computedHidden = element({}, {
        ownerDocument: {
            defaultView: {
                getComputedStyle() {
                    return { display: 'none', visibility: 'visible' };
                },
            },
        },
    });
    const visibilityHidden = element({}, {
        ownerDocument: {
            defaultView: {
                getComputedStyle() {
                    return { display: 'block', visibility: 'hidden' };
                },
            },
        },
    });
    const container = {
        querySelectorAll() {
            return [allowed, displayHidden, computedHidden, visibilityHidden];
        },
    };

    assert.deepEqual(focusableElements(container), [allowed]);
});

test('focusableElements handles a missing container', () => {
    assert.deepEqual(focusableElements(null), []);
});

test('nextFocusIndex wraps in both directions', () => {
    assert.equal(nextFocusIndex(0, 1, 3), 1);
    assert.equal(nextFocusIndex(2, 1, 3), 0);
    assert.equal(nextFocusIndex(0, -1, 3), 2);
    assert.equal(nextFocusIndex(1, -1, 3), 0);
    assert.equal(nextFocusIndex(-1, 1, 3), 0);
    assert.equal(nextFocusIndex(-1, -1, 3), 2);
    assert.equal(nextFocusIndex(0, 1, 0), -1);
});
