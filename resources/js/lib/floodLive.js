import { csrfHeaders } from './redlight.js';

const url = '/api/v1/flood/live';

async function call(method, body) {
    const response = await fetch(url, {
        method, cache: 'no-store',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...csrfHeaders() },
        body: body === undefined ? undefined : JSON.stringify(body),
    });
    const payload = await response.json().catch(() => null);
    if (!response.ok || payload === null) throw Object.assign(new Error(payload?.message ?? 'Không đọc được trạng thái worker.'), { status: response.status });
    return payload;
}

export const floodLiveStatus = () => call('GET').then((payload) => payload.data);
export const floodLiveStart = (camera) => call('POST', { camera }).then((payload) => payload.data ?? payload);
export const floodLiveStop = () => call('DELETE').then((payload) => payload.data);

const pct = (p) => `${Math.round(p * 100)}%`;

// What the operator reads about the flood model's latest scores. `recent` = [[t, p], ...] (stream seconds, P(flooded)).
export function floodReading(status) {
    const recent = Array.isArray(status?.recent) ? status.recent : [];
    const threshold = status?.threshold ?? null;
    if (!recent.length || threshold == null) return { text: 'Đang chờ khung đầu tiên…', tone: 'idle', recent, threshold };
    const n = status.open_n ?? 4;
    const k = status.open_k ?? 3;
    const hits = recent.slice(-n).filter(([, p]) => p >= threshold).length;
    if (status.episode) return { text: `Đang trong đợt nghi ngập: ${hits}/${Math.min(n, recent.length)} lần chấm gần nhất ≥ ${pct(threshold)}.`, tone: 'alarm', recent, threshold };
    if (hits) return { text: `${hits}/${n} lần chấm gần nhất ≥ ${pct(threshold)}; cần ${k} để báo.`, tone: 'warn', recent, threshold };
    return { text: `Không lần chấm nào gần đây vượt ${pct(threshold)}: mặt đường bình thường.`, tone: 'ok', recent, threshold };
}

// SVG polyline points for the recent P(flooded) values in a w×h box (p = 1 at the top).
export function sparkPoints(recent, w = 240, h = 48) {
    if (!recent.length) return '';
    const step = recent.length > 1 ? w / (recent.length - 1) : 0;
    return recent.map(([, p], i) => `${(i * step).toFixed(1)},${(h - p * h).toFixed(1)}`).join(' ');
}
