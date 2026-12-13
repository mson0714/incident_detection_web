const api = '/api/v1/helmet';

function csrfHeaders() {
    const cookie = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='));
    return cookie ? { 'X-XSRF-TOKEN': decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) } : {};
}

async function jsonResponse(response, fallback) {
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        const validation = Object.values(data.errors ?? {}).flat()[0];
        const message = [401, 403].includes(response.status) ? 'Vui lòng đăng nhập lại bằng tài khoản vận hành.'
            : response.status === 419 ? 'Phiên đã hết hạn. Tải lại trang rồi thử lại.'
                : validation || data.message || fallback;
        throw Object.assign(new Error(message), { status: response.status });
    }
    return data;
}

export async function helmetHealth() {
    const response = await fetch(`${api}/health`, { headers: { Accept: 'application/json' }, cache: 'no-store' });
    if (response.status === 503) return response.json().catch(() => ({ ready: false }));
    return jsonResponse(response, 'Không đọc được trạng thái No Helmet worker.');
}

export async function startHelmet({ file, sample = false, camera = '' }) {
    const body = new FormData();
    body.set('source', sample ? 'sample' : 'upload');
    if (camera) body.set('camera', camera);
    if (!sample && file) body.set('file', file);
    const response = await fetch(`${api}/runs`, {
        method: 'POST', body, headers: { Accept: 'application/json', ...csrfHeaders() },
    });
    return jsonResponse(response, response.status >= 500
        ? 'Không gửi được ảnh. Kiểm tra worker và kết nối máy chủ.' : 'Ảnh không hợp lệ.');
}

export async function runHelmetDemo() {
    const response = await fetch(`${api}/demo`, {
        method: 'POST', headers: { Accept: 'application/json', ...csrfHeaders() },
    });
    return jsonResponse(response, response.status >= 500
        ? 'Không chạy được ảnh demo. Kiểm tra worker No Helmet.' : 'Không thể chạy demo lúc này.');
}

export async function helmetRun(id) {
    const response = await fetch(`${api}/runs/${encodeURIComponent(id)}`, {
        headers: { Accept: 'application/json' }, cache: 'no-store',
    });
    return jsonResponse(response, response.status === 404
        ? 'Tài khoản này không có lần phân tích đó.' : 'Không đọc được kết quả No Helmet.');
}

export async function latestHelmetRun() {
    const response = await fetch(`${api}/runs/latest`, { headers: { Accept: 'application/json' }, cache: 'no-store' });
    return jsonResponse(response, 'Không đọc được lần phân tích gần nhất.');
}

export function helmetEvidenceUrl(id) {
    return `${api}/runs/${encodeURIComponent(id)}/evidence`;
}

export const helmetSampleUrl = `${api}/sample`;

/** Background detection on an assigned camera (the Helmet worker's live session). */
export async function helmetLiveStatus() {
    const response = await fetch(`${api}/live`, { headers: { Accept: 'application/json' }, cache: 'no-store' });
    return (await jsonResponse(response, 'Không đọc được trạng thái worker Helmet.')).data;
}

export async function startHelmetLive(camera) {
    const response = await fetch(`${api}/live`, {
        method: 'POST', body: JSON.stringify({ camera }),
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...csrfHeaders() },
    });
    return jsonResponse(response, 'Worker không bật được phát hiện trên camera này.');
}

export async function stopHelmetLive() {
    const response = await fetch(`${api}/live`, { method: 'DELETE', headers: { Accept: 'application/json', ...csrfHeaders() } });
    return jsonResponse(response, 'Không dừng được worker Helmet.');
}

export const helmetLiveFrameUrl = (tick) => `${api}/live/frame?t=${tick}`;
