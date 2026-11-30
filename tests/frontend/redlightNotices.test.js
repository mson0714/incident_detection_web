import assert from 'node:assert/strict';
import { test } from 'node:test';
import { clipNotice, liveNotice } from '../../resources/js/lib/redlightNotices.js';

test('live notices are emitted only when the worker count advances', () => {
    const first = liveNotice({ count: 0, camera: 'cam', events: [] }, -1);
    assert.equal(first, null);
    const next = liveNotice({ count: 2, camera: 'cam', events: [{ vehicle: 'car', t: 1.2, image: 'abc' }] }, 0);
    assert.equal(next.count, 2);
    assert.equal(next.camera, 'cam');
    assert.equal(liveNotice({ count: 2, camera: 'cam', events: null }, 2), null);
});

test('clip notices ignore yellow candidates and keep the evidence index', () => {
    const notice = clipNotice({
        id: 'run-1', status: 'completed', source_kind: 'upload',
        report: { camera_id: 'cam', events: [
            { type: 'red_light_violation', light_state: 'yellow', vehicle_class: 'car', t: 1 },
            { type: 'red_light_violation', light_state: 'red', vehicle_class: 'motorcycle', t: 2, traffic_event_id: 'event-1' },
        ] },
    });
    assert.equal(notice.count, 1);
    assert.match(notice.image, /runs\/run-1\/evidence\/1$/);
    assert.equal(notice.caseId, 'event-1');
});
