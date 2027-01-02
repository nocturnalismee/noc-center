import assert from 'node:assert/strict';
import test from 'node:test';
import {
    CONNECTION_MESSAGES,
    createConnectionStatus,
    realtimeFailure,
    registerLivewireConnectionStatus,
} from '../../resources/js/connection-status.js';

function banner() {
    return { hidden: true, textContent: '', dataset: {} };
}

test('connection banner shows a message until the failing source recovers', () => {
    const el = banner();
    const status = createConnectionStatus(el);

    assert.equal(el.hidden, true);

    status.set('poll', true);
    assert.equal(el.hidden, false);
    assert.equal(el.textContent, CONNECTION_MESSAGES.poll);
    assert.equal(el.dataset.state, 'degraded');

    status.set('realtime', true);
    status.set('poll', false);
    assert.equal(el.hidden, false);
    assert.equal(el.textContent, CONNECTION_MESSAGES.realtime);

    status.set('realtime', false);
    assert.equal(el.hidden, true);
    assert.equal(el.textContent, '');
    assert.equal(el.dataset.state, 'ok');
});

test('a failed Livewire request is visible and the next successful request clears it', () => {
    const el = banner();
    let interceptor = null;
    const livewire = {
        interceptRequest(callback) {
            interceptor = callback;
        },
    };

    registerLivewireConnectionStatus(livewire, el);

    let fail = null;
    interceptor({
        onFailure(callback) {
            fail = callback;
        },
        onSuccess() {},
    });

    fail();
    assert.equal(el.hidden, false);
    assert.equal(el.textContent, CONNECTION_MESSAGES.poll);

    let succeed = null;
    interceptor({
        onFailure() {},
        onSuccess(callback) {
            succeed = callback;
        },
    });

    succeed();
    assert.equal(el.hidden, true);
});

test('realtime failure only surfaces when realtime is enabled', () => {
    assert.equal(realtimeFailure(false, 'unavailable'), false);
    assert.equal(realtimeFailure(true, 'unavailable'), true);
    assert.equal(realtimeFailure(true, 'connected'), false);
    assert.equal(realtimeFailure(true, 'connecting'), false);
});
