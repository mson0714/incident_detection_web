import assert from 'node:assert/strict';
import { test } from 'node:test';
import { eventTypes, formatDate, mappedCameras, overviewCameras } from '../../resources/js/lib/monitoring.js';

test('the monitoring catalog has no hardcoded incident counts', () => {
    assert.ok(eventTypes.every(type => !('count' in type)));
});

test('camera map excludes missing and invalid coordinates rather than inventing positions', () => {
    assert.deepEqual(mappedCameras(overviewCameras).map((camera) => camera.id), ['CMR-0398', 'CMR-0003']);
    assert.deepEqual(mappedCameras([{ id: 'ok', latitude: 10.78, longitude: 106.7 }]).map((camera) => camera.id), ['ok']);
    assert.deepEqual(mappedCameras([
        { latitude: null, longitude: null }, { latitude: 91, longitude: 106 },
        { latitude: 10, longitude: 181 }, { latitude: NaN, longitude: 106 },
    ]), []);
});

test('timestamps have an explicit display timezone and missing states', () => {
    assert.match(formatDate('2026-09-13T08:00:00Z'), /15:00/);
    assert.equal(formatDate(null), '—');
    assert.equal(formatDate('bad'), '—');
});

test('only accidents and floods raise a popup; red light and helmet keep history only', () => {
    const policy = Object.fromEntries(eventTypes.map((type) => [type.id, type.alert]));
    assert.deepEqual(policy, { accident: 'popup', helmet: 'history', redlight: 'history', flood: 'popup' });
});
