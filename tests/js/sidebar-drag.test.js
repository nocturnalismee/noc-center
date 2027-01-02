import assert from 'node:assert/strict';
import test from 'node:test';
import { clampDragOffset, shouldCloseSidebar } from '../../resources/js/sidebar-drag.js';

test('sidebar drag offset is clamped between closed and fully open', () => {
    assert.equal(clampDragOffset(-120, 240), -120);
    assert.equal(clampDragOffset(-400, 240), -240);
    assert.equal(clampDragOffset(40, 240), 0);
    assert.equal(clampDragOffset(-10, 0), 0);
});

test('sidebar closes past a quarter width or on a short fast left swipe', () => {
    assert.equal(shouldCloseSidebar(-80, 0, 300), true);
    assert.equal(shouldCloseSidebar(-60, 0, 300), false);
    assert.equal(shouldCloseSidebar(-40, -0.6, 300), true);
    assert.equal(shouldCloseSidebar(-40, -0.2, 300), false);
    assert.equal(shouldCloseSidebar(-20, -1, 300), false);
    assert.equal(shouldCloseSidebar(10, -1, 300), false);
});
