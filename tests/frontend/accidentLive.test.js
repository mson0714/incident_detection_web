import assert from 'node:assert/strict';
import { test } from 'node:test';
import { liveStateText } from '../../resources/js/lib/accidentLive.js';

test('live state text tells the operator what the worker is doing', () => {
    assert.equal(liveStateText(null, 'A').busy, false);
    assert.equal(liveStateText({ available: false, message: 'Chưa kết nối' }, 'A').tone, 'warn');
    assert.deepEqual(liveStateText({ available: true, state: 'running', camera: 'A' }, 'A'), { text: 'Đang phát hiện', busy: true, tone: 'ok' });
    assert.match(liveStateText({ available: true, state: 'running', camera: 'B' }, 'A').text, /camera B/);
    assert.equal(liveStateText({ available: true, state: 'starting', camera: 'A' }, 'A').busy, true);
    assert.match(liveStateText({ available: true, state: 'ended', message: 'Mất luồng video' }, 'A').text, /Mất luồng video/);
    assert.equal(liveStateText({ available: true, state: 'error', message: 'Không mở được luồng video' }, 'A').tone, 'warn');
    assert.equal(liveStateText({ available: true, state: 'idle' }, 'A').busy, false);
});
