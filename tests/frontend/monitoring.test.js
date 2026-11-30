import assert from 'node:assert/strict';
import { test } from 'node:test';
import { eventTypes, mappedCameras, overviewCameras } from '../../resources/js/lib/monitoring.js';

test('the monitoring catalog has no hardcoded incident counts', () => {
    assert.ok(eventTypes.every(type => !('count' in type)));
});

test('camera map excludes missing and invalid coordinates rather than inventing positions', () => {
    assert.deepEqual(mappedCameras(overviewCameras).map((camera) => camera.id), ['209690']);
    assert.deepEqual(mappedCameras([
        { latitude: null, longitude: null }, { latitude: 91, longitude: 106 },
        { latitude: 10, longitude: 181 }, { latitude: NaN, longitude: 106 },
    ]), []);
});
