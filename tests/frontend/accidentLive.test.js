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

test('live activity proves the worker reads the stream and says when the model has nothing to score', async () => {
    const { liveActivity } = await import('../../resources/js/lib/accidentLive.js');
    const idle = liveActivity({ t: 130.8, tiles: 74, tiles_scored: 0 }, 2);
    assert.equal(idle.reading, true);
    assert.match(idle.readingText, /giây 131/);
    assert.match(idle.scoring, /chưa cần chấm/);
    const busy = liveActivity({ t: 40, tiles: 74, tiles_scored: 6 }, 1);
    assert.match(busy.scoring, /6\/74/);
    const stale = liveActivity({ t: 40, tiles: 74, tiles_scored: 6 }, 15);
    assert.equal(stale.reading, false);
    assert.match(stale.readingText, /15 giây/);
    assert.equal(liveActivity({}, 0).readingText, 'Chưa đọc được khung nào');
});
