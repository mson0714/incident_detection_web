import assert from 'node:assert/strict';
import { test } from 'node:test';
import { catalogUrl, hlsStreamUrl, isLocalVideo, youtubeEmbedUrl } from '../../resources/js/lib/cctv.js';

test('catalog query encodes names and regions without changing pagination', () => {
    const url = new URL(catalogUrl('  A&B #1  ', 'Seattle, Mỹ', 3), 'http://localhost');
    assert.equal(url.pathname, '/api/cctv');
    assert.equal(url.searchParams.get('q'), 'A&B #1');
    assert.equal(url.searchParams.get('region'), 'Seattle, Mỹ');
    assert.equal(url.searchParams.get('page'), '3');
    assert.equal(url.searchParams.get('per_page'), '24');
    assert.equal(catalogUrl(), '/api/cctv?page=1&per_page=24');
});

test('local video selection accepts supported containers and rejects empty or nonvideo files', () => {
    assert.equal(isLocalVideo({ name: 'camera.mp4', type: 'video/mp4', size: 42 }), true);
    assert.equal(isLocalVideo({ name: 'camera.WEBM', type: '', size: 42 }), true);
    assert.equal(isLocalVideo({ name: 'camera.mp4', type: 'text/html', size: 42 }), false);
    assert.equal(isLocalVideo({ name: 'camera.mp4', type: 'video/mp4', size: 0 }), false);
    assert.equal(isLocalVideo({ name: 'camera.exe', type: '', size: 42 }), false);
    assert.equal(isLocalVideo(null), false);
});

test('hls player accepts only https playlists on the whitelisted public origins', () => {
    const seattle = 'https://61e0c5d388c2e.streamlock.net/live/24_NW_Market_EW.stream/playlist.m3u8';
    const deldot = 'https://video.deldot.gov/live/KCAM031.stream/playlist.m3u8';
    assert.equal(hlsStreamUrl(seattle), seattle);
    assert.equal(hlsStreamUrl('https://video.deldot.gov:443/live/KCAM031.stream/playlist.m3u8'), deldot);
    for (const unsafe of [null, '', 'javascript:alert(1)', 'http://video.deldot.gov/live/a.stream/playlist.m3u8', deldot + '?token=x', deldot + '#x',
        'https://video.deldot.gov.evil.test/live/a.stream/playlist.m3u8', 'https://video.deldot.gov:1935/live/a.stream/playlist.m3u8',
        'https://video.deldot.gov/live/a.stream/segment.ts', 'https://user:pw@video.deldot.gov/live/a.stream/playlist.m3u8', 'https://manifest.googlevideo.com/x/index.m3u8']) {
        assert.equal(hlsStreamUrl(unsafe), null, unsafe);
    }
});

test('youtube embed accepts an 11 character video id only', () => {
    assert.equal(youtubeEmbedUrl('BPNCPQ-UDZA'), 'https://www.youtube-nocookie.com/embed/BPNCPQ-UDZA?autoplay=1&mute=1&playsinline=1&rel=0');
    for (const bad of [null, '', 'BPNCPQ-UDZ', 'BPNCPQ-UDZA1', '../../evil', 'BPNCPQ UDZA']) assert.equal(youtubeEmbedUrl(bad), null, String(bad));
});
