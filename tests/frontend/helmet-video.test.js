import assert from 'node:assert/strict';
import { readFileSync, statSync } from 'node:fs';
import { test } from 'node:test';

test('helmet detail ships normal, event and difficult-condition processed clips with honest counting copy', () => {
    const component = readFileSync(new URL('../../resources/js/components/HelmetVideoGallery.vue', import.meta.url), 'utf8');
    const clips = ['helmet-normal-traffic.mp4', 'helmet-nohelmet-closeup.mp4', 'helmet-night-motorbikes.mp4', 'helmet-vietnam-dusk.mp4'];
    for (const clip of clips) {
        assert.ok(statSync(new URL(`../../public/media/${clip}`, import.meta.url)).size > 1_000_000, clip);
        assert.match(component, new RegExp(`/media/${clip.replaceAll('.', '\\.')}`));
    }
    assert.match(component, /controls playsinline preload="metadata"/);
    assert.match(component, /tổng bbox qua các frame, không phải số người duy nhất/);
    assert.match(component, /Giao thông bình thường/);
    assert.match(component, /Có sự kiện rõ để model detect/);
    assert.match(component, /người thật sự không đội mũ đi sát camera/);
    assert.match(component, /ref\('closeup'\)/);
    assert.match(component, /chưa chứng minh liên kết người–xe máy/);
    assert.match(component, /Nguồn video Pexels/);
});
