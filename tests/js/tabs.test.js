import assert from 'node:assert/strict';
import test from 'node:test';
import { syncAnchorTabs } from '../../resources/js/ui.js';

function anchor(href, current = false) {
    const attrs = new Map([['href', href]]);

    if (current) {
        attrs.set('aria-current', 'location');
    }

    return {
        getAttribute(name) {
            return attrs.has(name) ? attrs.get(name) : null;
        },
        setAttribute(name, value) {
            attrs.set(name, String(value));
        },
        removeAttribute(name) {
            attrs.delete(name);
        },
    };
}

test('syncAnchorTabs moves the current marker to the matching anchor', () => {
    const rules = anchor('#alert-rules', true);
    const email = anchor('#alert-email');
    const telegram = anchor('#alert-telegram');
    const tabset = {
        querySelectorAll() {
            return [rules, email, telegram];
        },
    };

    assert.equal(syncAnchorTabs(tabset, '#alert-email'), true);
    assert.equal(rules.getAttribute('aria-current'), null);
    assert.equal(email.getAttribute('aria-current'), 'location');
    assert.equal(telegram.getAttribute('aria-current'), null);
});

test('syncAnchorTabs ignores unknown hashes', () => {
    const rules = anchor('#alert-rules', true);
    const tabset = {
        querySelectorAll() {
            return [rules];
        },
    };

    assert.equal(syncAnchorTabs(tabset, '#missing'), false);
    assert.equal(rules.getAttribute('aria-current'), 'location');
});
