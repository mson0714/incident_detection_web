import assert from 'node:assert/strict';
import { readFileSync, statSync } from 'node:fs';
import { test } from 'node:test';

test('helmet detail ships a daytime and a night processed clip with honest counting copy', () => {
    const component = readFileSync(new URL('../../resources/js/components/HelmetVideoGallery.vue', import.meta.url), 'utf8');
    const clips = ['helmet-test1.mp4', 'helmet-night-motorbikes.mp4'];
    for (const clip of clips) {
        assert.ok(statSync(new URL(`../../public/media/${clip}`, import.meta.url)).size > 500_000, clip);
        assert.match(component, new RegExp(`/media/${clip.replaceAll('.', '\\.')}`));
        const poster = clip.replace('.mp4', '.jpg');
        assert.ok(statSync(new URL(`../../public/media/${poster}`, import.meta.url)).size > 10_000, poster);
    }
    assert.match(component, /controls playsinline preload="metadata"/);
    assert.match(component, /tổng bbox qua các frame, không phải số người duy nhất/);
    assert.match(component, /ref\('test1'\)/);
    assert.match(component, /chưa chứng minh liên kết người–xe máy/);
    // the clips that were taken out must not come back by accident
    for (const removed of ['helmet-normal-traffic', 'helmet-nohelmet-closeup', 'helmet-vietnam-dusk']) {
        assert.doesNotMatch(component, new RegExp(removed));
    }
});
