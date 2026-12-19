export const eventTypes = [
    { id: 'accident', label: 'Accident', short: 'Tai nạn', description: 'Tai nạn giao thông', color: '#ff756f', model: 'Accident AI', input: 'CCTV giao thông', output: 'Va chạm / dừng bất thường', icon: 'accident', alert: 'popup' },
    { id: 'helmet', label: 'Helmet', short: 'Mũ bảo hiểm', description: 'Hồ sơ vùng đầu nghi không đội mũ (không phải số người duy nhất)', color: '#f4a261', model: 'Helmet AI', input: 'CCTV làn xe máy', output: 'Hồ sơ vùng đầu cần xác minh', icon: 'helmet', alert: 'history' },
    { id: 'redlight', label: 'Red Light', short: 'Vượt đèn đỏ', description: 'Vượt đèn đỏ', color: '#e8cd74', model: 'Red Light AI', input: 'CCTV nút giao', output: 'Quỹ đạo qua vạch dừng', icon: 'traffic', alert: 'history' },
    { id: 'flood', label: 'Flood', short: 'Ngập lụt', description: 'Điểm ngập nước', color: '#75b9f3', model: 'Flood AI', input: 'CCTV mặt đường', output: 'Xác suất ngập trên cả khung hình', icon: 'water', alert: 'popup' },
];

// Icon outlines for the four incident types, shared by the overview cards and the sidebar.
export const iconPaths = {
    accident: 'M12 3 2 21h20L12 3Zm0 6v5m0 3v1',
    helmet: 'M4 14a8 8 0 0 1 16 0v3H4v-3Zm8-8v8M3 17h18M7 20h10',
    traffic: 'M8 2h8v20H8zM11 6h2m-2 6h2m-2 6h2M4 5l4 3m8 0 4-3M4 12l4 3m8 0 4-3',
    water: 'M3 16c3-4 3 4 6 0s3 4 6 0 3 4 6 0M3 21c3-4 3 4 6 0s3 4 6 0 3 4 6 0M12 2s-4 5-4 7a4 4 0 0 0 8 0c0-2-4-7-4-7Z',
};

// The two stored-event feeds (red light, helmet) share one response shape.
export const isEventFeed = (data) => Number.isInteger(data?.count) && Array.isArray(data.events);

// Fallback for the overview when /api/v1/monitoring/cameras cannot be read: the first camera of each model with a
// live worker (config/camera_models.php). Ids match docs/data/live-hls-cameras.csv.
export const overviewCameras = [
    {
        id: 'CMR-0398', name: 'Fairview Ave & Denny Way EW', region: 'Seattle, Mỹ', model: 'accident',
        page_url: 'https://the-sink.github.io/seattle-traffic-cams/',
        latitude: 47.6185172890584, longitude: -122.334254881063,
    },
    {
        id: 'CMR-0003', name: '14th Ave S & S Cloverdale St', region: 'Seattle, Mỹ', model: 'redlight',
        page_url: 'https://the-sink.github.io/seattle-traffic-cams/',
        latitude: 47.5264329899026, longitude: -122.31501862852,
    },
];

export function mappedCameras(cameras) {
    return cameras.filter((camera) => Number.isFinite(camera.latitude) && Number.isFinite(camera.longitude)
        && Math.abs(camera.latitude) <= 90 && Math.abs(camera.longitude) <= 180);
}

export function formatDate(value, timezone = 'Asia/Ho_Chi_Minh') {
    if (!value) return '—';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '—';
    return new Intl.DateTimeFormat('vi-VN', {
        timeZone: timezone, day: '2-digit', month: '2-digit', year: 'numeric',
        hour: '2-digit', minute: '2-digit', hour12: false,
    }).format(date);
}
