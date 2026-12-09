import assert from 'node:assert/strict';
import { readFileSync, statSync } from 'node:fs';
import { test } from 'node:test';

test('redlight detail ships verified normal and violation scenarios with matching camera profiles', () => {
    const component = readFileSync(new URL('../../resources/js/components/RedlightVideoGallery.vue', import.meta.url), 'utf8');
    const consoleComponent = readFileSync(new URL('../../resources/js/components/RedlightConsole.vue', import.meta.url), 'utf8');
    const incidentDetail = readFileSync(new URL('../../resources/js/components/IncidentDetail.vue', import.meta.url), 'utf8');
    const clips = ['redlight-normal-ncam035.mp4', 'redlight-violation-silva.mp4'];
    for (const clip of clips) {
        assert.ok(statSync(new URL(`../../public/media/${clip}`, import.meta.url)).size > 100_000, clip);
        assert.match(component, new RegExp(`/media/${clip.replaceAll('.', '\\.')}`));
    }
    assert.match(component, /deldot_ncam035/);
    assert.match(component, /silva_day_through/);
    assert.match(component, /Giao thông bình thường/);
    assert.match(component, /Có sự kiện để model detect/);
    assert.match(component, /1,90 giây/);
    assert.match(component, /CC BY 4\.0/);
    assert.match(component, /8 clip bổ sung đã đăng ký với worker/);
    assert.match(component, /10 GÓC CAMERA TỔNG CỘNG/);
    for (const camera of ['sdot_cmr0003', 'sdot_cmr0310', 'deldot_kcam031', 'deldot_kcam181', 'deldot_kcam184', 'deldot_ncam040', 'deldot_ncam077', 'deldot_kcam005']) {
        assert.match(component, new RegExp(camera));
    }
    assert.match(consoleComponent, /defineExpose\(\{ runSample \}\)/);
    assert.match(consoleComponent, /queuedSample/);
    // Red Light shows only the prebuilt demo set: no rerun button, no live console on this page.
    assert.match(incidentDetail, /<RedlightVideoGallery v-if="typeId === 'redlight'" \/>/);
    assert.doesNotMatch(incidentDetail, /runRedlightSample|RedlightLive|RedlightConsole/);
    assert.match(component, /không phải phép đo độ chính xác tổng quát/);
});
