const api = '/api/v1/red-light';

export function csrfHeaders() {
    const cookie = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='));
    return cookie ? { 'X-XSRF-TOKEN': decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) } : {};
}

export async function liveRequest(path, method = 'GET', body, options = {}) {
    const response = await fetch(`${api}/live${path}`, {
        method, cache: 'no-store', headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...csrfHeaders() },
        body: body === undefined ? undefined : JSON.stringify(body), ...options,
    });
    const data = await response.json().catch(() => null);
    if (!response.ok || data === null) throw Object.assign(new Error(data?.message ?? 'Không đọc được dữ liệu CCTV.'), { status: response.status });
    return data;
}

export async function redlightHealth() {
    const response = await fetch(`${api}/health`, { headers: { Accept: 'application/json' } });
    const data = await response.json().catch(() => ({}));
    if (!response.ok && response.status !== 503) throw new Error(data.message || 'Không đọc được trạng thái worker.');
    return data;
}

export async function startRedlight({ camera, file, sample = false }) {
    const form = new FormData();
    form.set('camera', camera);
    form.set('source', sample ? 'sample' : 'upload');
    if (!sample && file) form.set('file', file);
    const response = await fetch(`${api}/runs`, { method: 'POST', body: form, headers: { Accept: 'application/json', ...csrfHeaders() } });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        if ([401, 403].includes(response.status)) throw new Error('Vui lòng đăng nhập lại bằng tài khoản vận hành.');
        if (response.status === 419) throw new Error('Phiên đã hết hạn. Tải lại trang rồi thử lại.');
        if (response.status === 413) throw new Error('Video vượt giới hạn tải lên.');
        throw new Error(response.status < 500 ? (Object.values(data.errors ?? {}).flat()[0] || data.message || 'Video không hợp lệ.')
            : 'Không gửi được video. Kiểm tra worker và kết nối máy chủ.');
    }
    return data;
}

export async function redlightRun(id) {
    const response = await fetch(`${api}/runs/${encodeURIComponent(id)}`, { headers: { Accept: 'application/json' } });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        const error = new Error([401, 403].includes(response.status) ? 'Phiên không còn quyền vận hành. Vui lòng đăng nhập lại.'
            : response.status === 404 ? 'Tài khoản này không có lần phân tích đó.' : 'Không đọc được kết quả phân tích.');
        error.status = response.status;
        throw error;
    }
    return data;
}

export function evidenceUrl(id, index) {
    return `${api}/runs/${encodeURIComponent(id)}/evidence/${index}`;
}
