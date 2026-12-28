import assert from 'node:assert/strict';
import test from 'node:test';
import {
    createRefreshProgress,
    registerLivewireProgress,
} from '../../resources/js/refresh-progress.js';

function progressBar() {
    const classes = new Set();

    return {
        hidden: true,
        attrs: new Map(),
        classList: {
            toggle(name, force) {
                if (force) {
                    classes.add(name);
                } else {
                    classes.delete(name);
                }
            },
            contains(name) {
                return classes.has(name);
            },
        },
        setAttribute(name, value) {
            this.attrs.set(name, String(value));
        },
        getAttribute(name) {
            return this.attrs.has(name) ? this.attrs.get(name) : null;
        },
    };
}

test('refresh progress stays visible while nested requests are pending', () => {
    const bar = progressBar();
    const progress = createRefreshProgress(bar);

    progress.start();
    assert.equal(bar.hidden, false);
    assert.equal(bar.classList.contains('is-active'), true);

    progress.start();
    progress.finish();
    assert.equal(bar.hidden, false);

    progress.finish();
    assert.equal(bar.hidden, true);
    assert.equal(bar.classList.contains('is-active'), false);
});

test('refresh progress tracks Livewire commits until they respond', () => {
    const bar = progressBar();
    const hooks = new Map();
    const livewire = {
        hook(name, callback) {
            hooks.set(name, callback);
        },
    };

    registerLivewireProgress(livewire, bar);

    let respond = null;
    hooks.get('commit')({
        respond(callback) {
            respond = callback;
        },
        succeed() {},
        fail() {},
    });

    assert.equal(bar.hidden, false);
    assert.equal(typeof respond, 'function');

    respond();
    assert.equal(bar.hidden, true);
});
