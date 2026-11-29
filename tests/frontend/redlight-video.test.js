import assert from 'node:assert/strict';
import { readFileSync, statSync } from 'node:fs';
import { test } from 'node:test';
import { viewFromLocation } from '../../resources/js/lib/routes.js';

test('redlight detail serves the final demo asset with playback and honest provenance', () => {
    const component = readFileSync(new URL('../../resources/js/components/IncidentEvidence.vue', import.meta.url), 'utf8');
    const asset = new URL('../../public/media/redlight-final-hybrid-960.mp4', import.meta.url);
    assert.ok(statSync(asset).size > 1_000_000);
    assert.match(component, /\/media\/redlight-final-hybrid-960\.mp4/);
    assert.match(component, /controls playsinline preload="metadata"/);
    assert.match(component, /vntraffic_reallight_final_hybrid_960_demo/);
    assert.match(component, /role="alert"/);
    assert.doesNotMatch(component, /demo_vuot_den_do\.mp4/);
    assert.equal(viewFromLocation({ pathname: '/dashboard', hash: '#incident-redlight' }), 'incident-redlight');
});
