import { incidentTypeFromView } from './incidentDetails.js';

// The home page owns the site root; the dashboard lives under this path.
export const HOME_HREF = '/';
export const DASHBOARD_BASE = '/dashboard';
export const dashboardViews = ['overview', 'air-quality', 'map', 'alerts', 'model', 'pipeline', 'cctv'];

// CCTV has a path of its own; every other view is a hash on the dashboard page.
export function viewHref(view) {
    return view === 'cctv' ? `${DASHBOARD_BASE}/cctv` : `${DASHBOARD_BASE}#${view}`;
}

// Reads a location-like { pathname, hash } and returns the view it points at.
export function viewFromLocation({ pathname = '', hash = '' } = {}) {
    if (pathname.replace(/\/+$/, '') === `${DASHBOARD_BASE}/cctv`) return 'cctv';
    const view = hash.replace(/^#/, '');
    if (incidentTypeFromView(view)) return view;
    return dashboardViews.includes(view) ? view : 'overview';
}
