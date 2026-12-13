import assert from 'node:assert/strict';
import { test } from 'node:test';
import { assignedCameras, assignedLabel, assignmentFor, initialCamera } from '../../resources/js/lib/monitoringCameras.js';

test('assignment always has the same shape', () => {
    assert.deepEqual(assignmentFor(null, 'helmet'), { live: null, note: null, cameras: [] });
    assert.deepEqual(assignmentFor({ flood: { live: null, note: 'Chưa có model', cameras: [] } }, 'flood').note, 'Chưa có model');
    assert.deepEqual(assignmentFor({ accident: { live: 'accident', cameras: 'bad' } }, 'accident').cameras, []);
});

test('initial camera honours a requested id only when it belongs to the model', () => {
    const cameras = [{ id: 'CMR-0310' }, { id: 'KCAM031' }];
    assert.equal(initialCamera(cameras, 'KCAM031').id, 'KCAM031');
    assert.equal(initialCamera(cameras, 'CMR-0322').id, 'CMR-0310');
    assert.equal(initialCamera(cameras, null).id, 'CMR-0310');
    assert.equal(initialCamera([], 'X'), null);
});

test('overview lists every assigned camera once, tagged with its model', () => {
    const data = { accident: { cameras: [{ id: 'A' }, { id: 'B' }] }, redlight: { cameras: [{ id: 'B' }, { id: 'C' }] }, helmet: { cameras: [] } };
    assert.deepEqual(assignedCameras(data).map((c) => `${c.id}:${c.model}`), ['A:accident', 'B:accident', 'C:redlight']);
    assert.deepEqual(assignedCameras(data).map((c) => c.models), [['accident'], ['accident', 'redlight'], ['redlight']]);
    assert.deepEqual(assignedCameras(null), []);
});

test('catalog label names the models that watch a camera', () => {
    assert.equal(assignedLabel(['accident']), 'Gắn: Tai nạn');
    assert.equal(assignedLabel(['accident', 'redlight']), 'Gắn: Tai nạn, Vượt đèn đỏ');
    assert.equal(assignedLabel([]), '');
    assert.equal(assignedLabel(undefined), '');
    assert.equal(assignedLabel(['unknown']), '');
});
