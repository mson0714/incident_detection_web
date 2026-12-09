import assert from 'node:assert/strict';
import { existsSync } from 'node:fs';
import { test } from 'node:test';
import { ALARM_BOX_SECONDS, accidentClips, alarmPhase, formatSeconds } from '../../resources/js/lib/accidentDemo.js';

test('a box is "verify" from the first hit, "alarm" once the rule confirms, then disappears', () => {
    const alarm = { firstHit: 4, t: 7 };
    assert.equal(alarmPhase(alarm, 3.9), null);
    assert.equal(alarmPhase(alarm, 4), 'verify');
    assert.equal(alarmPhase(alarm, 6.99), 'verify');
    assert.equal(alarmPhase(alarm, 7), 'alarm');
    assert.equal(alarmPhase(alarm, 7 + ALARM_BOX_SECONDS - 0.01), 'alarm');
    assert.equal(alarmPhase(alarm, 7 + ALARM_BOX_SECONDS), null);
});

test('seconds use the Vietnamese decimal comma', () => {
    assert.equal(formatSeconds(10.5), '10,5');
    assert.equal(formatSeconds(7), '7,0');
});

test('accident demo clips ship with their media and model results', () => {
    assert.ok(accidentClips.some((clip) => clip.expected === 'accident'));
    assert.ok(accidentClips.some((clip) => clip.expected === 'normal'));
    assert.equal(new Set(accidentClips.map((clip) => clip.id)).size, accidentClips.length);
    for (const clip of accidentClips) {
        for (const file of [clip.src, clip.poster]) {
            assert.ok(existsSync(new URL(`../../public${file}`, import.meta.url)), file);
        }
        assert.ok(clip.width > 0 && clip.height > 0 && clip.duration > 0, clip.id);
        for (const alarm of clip.alarms) {
            const [x1, y1, x2, y2] = alarm.box;
            assert.ok(x1 >= 0 && y1 >= 0 && x2 <= clip.width && y2 <= clip.height && x2 > x1 && y2 > y1, `${clip.id} box`);
            assert.ok(alarm.firstHit <= alarm.t && alarm.t <= clip.duration, `${clip.id} times`);
            assert.ok(alarm.score > 0 && alarm.score <= 1, `${clip.id} score`);
        }
    }
});
