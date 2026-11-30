export const eventTypes = [
    { id: 'accident', label: 'Accident', description: 'Tai nạn giao thông', color: '#ff756f', model: 'Accident AI', input: 'CCTV giao thông', output: 'Va chạm / dừng bất thường', icon: 'accident' },
    { id: 'helmet', label: 'No Helmet', description: 'Không đội mũ bảo hiểm', color: '#f4a261', model: 'Helmet AI', input: 'CCTV làn xe máy', output: 'Đối tượng cần xác minh', icon: 'helmet' },
    { id: 'redlight', label: 'Red Light', description: 'Vượt đèn đỏ', color: '#e8cd74', model: 'Red Light AI', input: 'CCTV nút giao', output: 'Quỹ đạo qua vạch dừng', icon: 'traffic' },
    { id: 'flood', label: 'Flood', description: 'Điểm ngập nước', color: '#75b9f3', model: 'Flood AI', input: 'CCTV mặt đường', output: 'Vùng nước / lưu thông', icon: 'water' },
];

export const overviewCameras = [
    {
        id: '209690', name: '11B Nguyễn Bỉnh Khiêm', region: 'TP. Hồ Chí Minh',
        page_url: 'https://opencctv.org/cameras/vietnam/ho-chi-minh-city/11b-nguyen-binh-khiem-209690',
        latitude: 10.7857353555811, longitude: 106.706600189209,
    },
    {
        id: '210152', name: '255 Hoàng Văn Thụ', region: 'TP. Hồ Chí Minh',
        page_url: 'https://opencctv.org/cameras/vietnam/ho-chi-minh-city/255-hoang-van-thu-210152',
    },
];

export function mappedCameras(cameras) {
    return cameras.filter((camera) => Number.isFinite(camera.latitude) && Number.isFinite(camera.longitude)
        && Math.abs(camera.latitude) <= 90 && Math.abs(camera.longitude) <= 180);
}
