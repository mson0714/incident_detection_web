import { csrfHeaders } from './redlight.js';

const url = '/api/v1/accident/live';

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

export const accidentLiveStatus = () => call('GET').then((payload) => payload.data);
export const accidentLiveStart = (camera) => call('POST', { camera }).then((payload) => payload.data ?? payload);
export const accidentLiveStop = () => call('DELETE').then((payload) => payload.data);

// What the operator reads for each worker state; `busy` means the worker holds a job right now.
export function liveStateText(status, cameraId) {
    if (!status) return { text: 'Đang kiểm tra worker…', busy: false, tone: 'idle' };
    if (status.available === false) return { text: status.message || 'Chưa kết nối được worker Tai nạn.', busy: false, tone: 'warn' };
    const other = status.camera && status.camera !== cameraId;
    const where = other ? ` (camera ${status.camera})` : '';
    switch (status.state) {
        case 'starting': return { text: `Đang mở luồng video${where}…`, busy: true, tone: 'idle' };
        case 'running': return { text: `Đang phát hiện${where}`, busy: true, tone: 'ok' };
        case 'error': return { text: status.message || 'Worker gặp lỗi.', busy: false, tone: 'warn' };
        case 'ended': return { text: status.message ? `Luồng đã dừng: ${status.message}` : 'Luồng đã kết thúc.', busy: false, tone: 'idle' };
        case 'stopped': return { text: 'Đã dừng.', busy: false, tone: 'idle' };
        default: return { text: 'Worker sẵn sàng.', busy: false, tone: 'idle' };
    }
}
