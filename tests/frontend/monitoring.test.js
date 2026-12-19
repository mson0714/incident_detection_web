import fs from 'node:fs';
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

test('helmet overview card clarifies head-region count rather than unique people', () => {
    const helmet = eventTypes.find((type) => type.id === 'helmet');
    assert.match(helmet.description, /hồ sơ vùng đầu/i);
    assert.match(helmet.description, /không phải số người duy nhất/i);
    const dashboard = fs.readFileSync(new URL('../../resources/js/components/UrbanMonitoringDashboard.vue', import.meta.url), 'utf8');
    assert.match(dashboard, /hồ sơ vùng đầu/);
});
