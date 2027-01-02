import assert from 'node:assert/strict';
import test from 'node:test';
import { bindRealtimeLifecycle } from '../../resources/js/realtime.js';

function fakeTarget() {
    const listeners = new Map();

    return {
        addEventListener(type, handler) {
            listeners.set(type, [...(listeners.get(type) ?? []), handler]);
        },
        removeEventListener(type, handler) {
            listeners.set(type, (listeners.get(type) ?? []).filter((item) => item !== handler));
        },
        dispatch(type, event = {}) {
            for (const handler of listeners.get(type) ?? []) {
                handler(event);
            }
        },
        count(type) {
            return (listeners.get(type) ?? []).length;
        },
    };
}

test('realtime closes the pusher connection before the page is frozen', () => {
    const target = fakeTarget();
    const statuses = [];
    const pusher = {
        connects: 0,
        disconnects: 0,
        connect() {
            this.connects += 1;
        },
        disconnect() {
            this.disconnects += 1;
        },
    };

    bindRealtimeLifecycle(target, pusher, (status) => statuses.push(status));

    target.dispatch('pagehide', { persisted: true });

    assert.equal(pusher.disconnects, 1);
    assert.equal(pusher.connects, 0);
});

test('realtime reconnects when restored from the back-forward cache', () => {
    const target = fakeTarget();
    const statuses = [];
    const pusher = {
        connects: 0,
        disconnects: 0,
        connect() {
            this.connects += 1;
        },
        disconnect() {
            this.disconnects += 1;
        },
    };

    bindRealtimeLifecycle(target, pusher, (status) => statuses.push(status));

    target.dispatch('pagehide', { persisted: true });
    target.dispatch('pageshow', { persisted: true });

    assert.equal(pusher.disconnects, 1);
    assert.equal(pusher.connects, 1);
    assert.deepEqual(statuses, ['connecting']);
});

test('initial pageshow does not create a second connection', () => {
    const target = fakeTarget();
    const pusher = {
        connects: 0,
        connect() {
            this.connects += 1;
        },
        disconnect() {},
    };

    bindRealtimeLifecycle(target, pusher, () => {});

    target.dispatch('pageshow', { persisted: false });

    assert.equal(pusher.connects, 0);
});

test('lifecycle cleanup removes both browser listeners', () => {
    const target = fakeTarget();
    const pusher = {
        connect() {},
        disconnect() {},
    };

    const cleanup = bindRealtimeLifecycle(target, pusher, () => {});

    assert.equal(target.count('pagehide'), 1);
    assert.equal(target.count('pageshow'), 1);

    cleanup();

    assert.equal(target.count('pagehide'), 0);
    assert.equal(target.count('pageshow'), 0);
});
