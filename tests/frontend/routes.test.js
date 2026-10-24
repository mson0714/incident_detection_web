import assert from 'node:assert/strict';
import { test } from 'node:test';
import { DASHBOARD_BASE, dashboardViews, viewFromLocation, viewHref } from '../../resources/js/lib/routes.js';

const incidentViews = ['incident-accident', 'incident-helmet', 'incident-redlight', 'incident-flood'];

test('view links stay under the dashboard and only CCTV gets a path of its own', () => {
    assert.equal(viewHref('cctv'), '/dashboard/cctv');
    assert.equal(viewHref('overview'), '/dashboard#overview');
    assert.equal(viewHref('incident-redlight'), '/dashboard#incident-redlight');
    for (const view of [...dashboardViews, ...incidentViews, 'station']) {
        assert.ok(viewHref(view).startsWith(DASHBOARD_BASE), view);
    }
});

test('every dashboard link resolves back to the view that produced it', () => {
    for (const view of [...dashboardViews, ...incidentViews]) {
        assert.equal(viewFromLocation(new URL(viewHref(view), 'http://localhost')), view, view);
    }
});

test('unknown hashes fall back to the overview and a trailing slash does not hide CCTV', () => {
    assert.equal(viewFromLocation(), 'overview');
    assert.equal(viewFromLocation({ pathname: '/dashboard', hash: '' }), 'overview');
    assert.equal(viewFromLocation({ pathname: '/dashboard', hash: '#nope' }), 'overview');
    assert.equal(viewFromLocation({ pathname: '/dashboard', hash: '#incident-unknown' }), 'overview');
    assert.equal(viewFromLocation({ pathname: '/dashboard/cctv/', hash: '' }), 'cctv');
});

test('the old root-relative CCTV address is the server\'s to redirect, not the app\'s to claim', () => {
    assert.equal(viewFromLocation({ pathname: '/cctv', hash: '' }), 'overview');
});
