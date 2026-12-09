export function catalogUrl(query = '', region = '', page = 1, feed = '', scope = '') {
    const params = new URLSearchParams({ page: String(page), per_page: '24' });
    if (query.trim()) params.set('q', query.trim());
    if (region) params.set('region', region);
    if (feed === 'video' || feed === 'snapshot') params.set('feed', feed);
    if (scope === 'vn' || scope === 'intl') params.set('scope', scope);
    return `/api/cctv?${params}`;
}

export function isLocalVideo(file) {
    return Boolean(file && file.size > 0 && (
        ['video/mp4', 'video/webm', 'video/ogg'].includes(file.type)
        || (!file.type && /\.(mp4|webm|ogv)$/i.test(file.name))
    ));
}

export function snapshotUrl(url, timestamp = Date.now()) {
    if (typeof url !== 'string' || !/^https:\/\/giaothong\.hochiminhcity\.gov\.vn\/render\/ImageHandler\.ashx\?id=[a-f0-9]{24}$/i.test(url)) return null;
    return `${url}&_t=${encodeURIComponent(timestamp)}`;
}

// Public HLS origins the player may load. Mirrors CctvController::HLS_HOSTS; both must agree.
export const HLS_HOSTS = ['video.deldot.gov', '61e0c5d388c2e.streamlock.net'];

export function hlsStreamUrl(url) {
    if (typeof url !== 'string') return null;
    let parsed;
    try { parsed = new URL(url); } catch { return null; }
    if (parsed.protocol !== 'https:' || parsed.search || parsed.hash || parsed.username || parsed.password) return null;
    if (!HLS_HOSTS.includes(parsed.hostname) || (parsed.port && parsed.port !== '443')) return null;
    if (!/^\/[A-Za-z0-9_./-]+\.m3u8$/.test(parsed.pathname)) return null;
    return `https://${parsed.hostname}${parsed.pathname}`;
}

export function youtubeEmbedUrl(videoId) {
    if (typeof videoId !== 'string' || !/^[A-Za-z0-9_-]{11}$/.test(videoId)) return null;
    return `https://www.youtube-nocookie.com/embed/${videoId}?autoplay=1&mute=1&playsinline=1&rel=0`;
}
