import { accidentClips } from './accidentClips.js';

export { accidentClips };

// The model confirms a place after watching it a little longer, so a box first appears as "verify"
// (first hit -> alarm) and turns into "alarm" at the moment the rule confirms the accident.
export const ALARM_BOX_SECONDS = 6;

export function alarmPhase(alarm, time) {
    if (time >= alarm.firstHit && time < alarm.t) return 'verify';
    if (time >= alarm.t && time < alarm.t + ALARM_BOX_SECONDS) return 'alarm';
    return null;
}

export function formatSeconds(value) {
    return Number(value).toLocaleString('vi-VN', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
}
