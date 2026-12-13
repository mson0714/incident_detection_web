// Cameras assigned to each model (config/camera_models.php on the server, joined with the live CCTV catalog).

export const modelLabels = { accident: 'Tai nạn', redlight: 'Vượt đèn đỏ', helmet: 'Mũ bảo hiểm', flood: 'Ngập lụt' };

export async function fetchMonitoringCameras() {
    const response = await fetch('/api/v1/monitoring/cameras', { headers: { Accept: 'application/json' }, cache: 'no-store' });
    const payload = await response.json().catch(() => null);
    if (!response.ok || !payload?.data) throw new Error('Không tải được danh sách camera giám sát.');
    return payload.data;
}

// The assignment of one model, always in the same shape even when the server omits it.
export function assignmentFor(data, model) {
    const entry = data?.[model];
    return {
        live: entry?.live ?? null,
        note: entry?.note ?? null,
        cameras: Array.isArray(entry?.cameras) ? entry.cameras : [],
    };
}

// Every assigned camera once, tagged with the model that watches it (overview page list and map).
export function assignedCameras(data) {
    const byId = new Map();
    for (const model of Object.keys(modelLabels)) {
        for (const camera of assignmentFor(data, model).cameras) {
            const item = byId.get(camera.id) ?? byId.set(camera.id, { ...camera, model, models: [] }).get(camera.id);
            item.models.push(model);
        }
    }
    return [...byId.values()];
}

// Which assigned camera to show first: one requested in the URL if it belongs to this model, else the first one.
export function initialCamera(cameras, requested) {
    return cameras.find((camera) => camera.id === requested) ?? cameras[0] ?? null;
}

// Catalog card label, e.g. "Gắn: Tai nạn" or "Gắn: Tai nạn, Vượt đèn đỏ"; empty when no model watches the camera.
export function assignedLabel(models) {
    const names = (models ?? []).map((model) => modelLabels[model]).filter(Boolean);
    return names.length ? `Gắn: ${names.join(', ')}` : '';
}
