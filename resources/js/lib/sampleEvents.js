// Video-test galleries replay stored model results. For a signed-in operator each replayed alarm is also saved as a "Clip mẫu" event
// (history, review page, Telegram), exactly like an alarm from a camera; the dashboard's own popup then raises it.

export const ALERTS_REFRESH = 'alerts-refresh';

function csrfHeaders() {
    const cookie = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='));
    return cookie ? { 'X-XSRF-TOKEN': decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) } : {};
}

/** One id per playback of a clip: replaying within the same playback (seek back) never saves a second event. */
export function newRunId() {
    return globalThis.crypto?.randomUUID?.() ?? `${Date.now().toString(16)}-${Math.random().toString(16).slice(2, 10)}`;
}

/**
 * Draws the frame on screen right now (optionally with the alarm box, given in clip pixels) and resolves to a JPEG blob, or null.
 * The drawing is synchronous so the frame is the one that raised the alarm, even though the blob is encoded a moment later.
 */
export function captureFrame(video, box, clipWidth, label = '') {
    try {
        if (!video || !video.videoWidth) return Promise.resolve(null);
        const width = Math.min(video.videoWidth, 960);
        const scale = width / video.videoWidth;
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = Math.round(video.videoHeight * scale);
        const context = canvas.getContext('2d');
        context.drawImage(video, 0, 0, canvas.width, canvas.height);
        if (box && clipWidth) {
            const k = canvas.width / clipWidth;
            const [x1, y1, x2, y2] = box.map((value) => value * k);
            context.lineWidth = 3;
            context.strokeStyle = '#ff756f';
            context.strokeRect(x1, y1, x2 - x1, y2 - y1);
            if (label) {
                context.font = '700 13px monospace';
                const w = context.measureText(label).width + 12;
                context.fillStyle = '#ff756f';
                context.fillRect(x1 - 1, Math.max(0, y1 - 20), w, 20);
                context.fillStyle = '#0b1118';
                context.fillText(label, x1 + 5, Math.max(14, y1 - 6));
            }
        }
        return new Promise((resolve) => canvas.toBlob((blob) => resolve(blob), 'image/jpeg', 0.85));
    } catch {
        return Promise.resolve(null);
    }
}

function appendFields(form, prefix, value) {
    Object.entries(value).forEach(([key, item]) => {
        if (item === undefined || item === null) return;
        const name = prefix ? `${prefix}[${key}]` : key;
        if (typeof item === 'object') appendFields(form, name, item);
        else form.append(name, String(item));
    });
}

/** POST /api/v1/<feed>/events/sample. Resolves to the server's answer; throws when it was not saved. */
export async function saveSampleEvent(feed, fields, frame) {
    const form = new FormData();
    appendFields(form, '', fields);
    if (frame) form.append('evidence', frame, 'evidence.jpg');
    const response = await fetch(`/api/v1/${feed}/events/sample`, {
        method: 'POST', headers: { Accept: 'application/json', ...csrfHeaders() }, body: form,
    });
    if (!response.ok) throw new Error(`HTTP ${response.status}`);
    const saved = await response.json();
    window.dispatchEvent(new CustomEvent(ALERTS_REFRESH));
    return saved;
}
