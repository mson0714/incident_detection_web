import { evidenceUrl } from './redlight.js';

// Live snapshots repeat the last 12 images, newest first; count is session-wide.
export function liveNotice(snapshot, previousCount) {
    const count = snapshot.count - Math.max(0, previousCount);
    const event = snapshot.events?.[0];
    if (!event || !Number.isInteger(count) || count <= 0) return null;
    return { source: 'CCTV trực tiếp', count, camera: snapshot.camera, vehicle: event.vehicle,
        time: event.t, image: event.image ? 'data:image/jpeg;base64,' + event.image : null };
}

export function clipNotice(run) {
    if (run?.status !== 'completed') return null;
    const events = run.report?.events ?? [];
    const red = events.filter(e => e.light_state === 'red' && e.type === 'red_light_violation');
    if (!red.length) return null;
    const event = red[0];
    return { source: run.source_kind === 'sample' ? 'Clip mẫu' : 'Clip đã phân tích', count: red.length,
        camera: run.report.camera_id, vehicle: event.vehicle_class, time: event.t,
        image: evidenceUrl(run.id, events.indexOf(event)), caseId: event.traffic_event_id };
}
