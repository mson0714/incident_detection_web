<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { hlsStreamUrl, snapshotUrl, youtubeEmbedUrl } from '../lib/cctv';

const props = defineProps({ camera: { type: Object, required: true } });
const source = ref(null);
const frame = ref('');
const receivedAt = ref('');
const state = ref('resolving');
const sourceGone = ref(false);
const paused = ref(false);
const streamUrl = ref('');
const embedUrl = ref('');
const hlsForAi = ref({ loading: false, url: '', error: '', copied: false });
const video = ref(null);
let request;
let pendingImage;
let refreshTimer;
let timeoutTimer;
let generation = 0;
let disposed = false;
let hls;

function cancelImage() {
    generation++;
    clearTimeout(refreshTimer);
    clearTimeout(timeoutTimer);
    if (pendingImage) {
        pendingImage.onload = pendingImage.onerror = null;
        pendingImage.src = '';
        pendingImage = null;
    }
}

function stopStream() {
    if (hls) {
        hls.destroy();
        hls = null;
    }
    if (video.value) {
        video.value.removeAttribute('src');
        video.value.load();
    }
}

function refresh() {
    cancelImage();
    if (disposed || paused.value || document.hidden) return;
    const url = snapshotUrl(source.value?.image_url);
    if (!url) return;
    state.value = 'loading';
    const current = generation;
    const image = new Image();
    pendingImage = image;
    image.referrerPolicy = 'no-referrer';
    const finish = (ok) => {
        if (disposed || current !== generation) return;
        clearTimeout(timeoutTimer);
        image.onload = image.onerror = null;
        pendingImage = null;
        if (ok) {
            frame.value = url;
            receivedAt.value = new Date().toLocaleTimeString('vi-VN');
            state.value = 'ready';
        } else {
            state.value = 'offline';
            image.src = '';
        }
        refreshTimer = setTimeout(refresh, 20000);
    };
    image.onload = () => finish(true);
    image.onerror = () => finish(false);
    timeoutTimer = setTimeout(() => finish(false), 12000);
    image.src = url;
}

// The HLS origins in the catalog send CORS headers, so the browser pulls the playlist itself; the server proxies nothing.
async function playStream() {
    stopStream();
    const url = streamUrl.value;
    if (!url || disposed) return;
    await nextTick();
    const element = video.value;
    if (!element || disposed) {
        state.value = 'error';
        return;
    }
    state.value = 'connecting';
    const current = ++generation;
    const onPlaying = () => { if (!disposed && current === generation) state.value = 'live'; };
    element.onplaying = onPlaying;
    element.onerror = () => { if (!disposed && current === generation) state.value = 'stream_offline'; };
    // hls.js first: recent Chromium advertises native HLS but its demuxer rejects these Wowza streams
    // (DEMUXER_ERROR_COULD_NOT_PARSE). Native playback stays as the fallback for Safari-like browsers without MSE.
    let Hls;
    try {
        ({ default: Hls } = await import('hls.js'));
    } catch {
        if (current === generation) state.value = 'error';
        return;
    }
    if (disposed || current !== generation) return;
    if (!Hls.isSupported()) {
        if (element.canPlayType('application/vnd.apple.mpegurl')) {
            element.src = url;
            element.play().catch(() => {});
        } else {
            state.value = 'unsupported';
        }
        return;
    }
    // Public Wowza origins answer slowly from Vietnam (several seconds per playlist), so the defaults (10 s) time out.
    hls = new Hls({
        liveSyncDurationCount: 3, maxBufferLength: 20, enableWorker: true,
        manifestLoadingTimeOut: 30000, levelLoadingTimeOut: 30000, fragLoadingTimeOut: 60000,
        manifestLoadingMaxRetry: 4, levelLoadingMaxRetry: 6, fragLoadingMaxRetry: 6,
    });
    hls.on(Hls.Events.ERROR, (_event, data) => {
        if (!data.fatal || disposed || current !== generation) return;
        if (data.type === Hls.ErrorTypes.NETWORK_ERROR) {
            state.value = 'stream_offline';
            hls.startLoad();
        } else if (data.type === Hls.ErrorTypes.MEDIA_ERROR) {
            hls.recoverMediaError();
        } else {
            state.value = 'stream_offline';
        }
    });
    hls.on(Hls.Events.MANIFEST_PARSED, () => element.play().catch(() => {}));
    // A slow origin trips a fatal network error while buffered video keeps playing; a new fragment means we recovered.
    hls.on(Hls.Events.FRAG_BUFFERED, () => { if (!disposed && current === generation && state.value === 'stream_offline') state.value = 'live'; });
    hls.loadSource(url);
    hls.attachMedia(element);
}

async function resolve() {
    request?.abort();
    cancelImage();
    stopStream();
    source.value = null;
    streamUrl.value = '';
    embedUrl.value = '';
    hlsForAi.value = { loading: false, url: '', error: '', copied: false };
    state.value = 'resolving';
    sourceGone.value = false;
    const controller = new AbortController();
    request = controller;
    const timeout = setTimeout(() => controller.abort(), 12000);
    try {
        const response = await fetch(`/api/cctv/${encodeURIComponent(props.camera.id)}/playback`, {
            signal: controller.signal, headers: { Accept: 'application/json' },
        });
        // 502: the catalog page no longer exists upstream (the camera was removed or its address changed).
        if (!response.ok) { sourceGone.value = response.status === 502; throw new Error('Source unavailable'); }
        const payload = await response.json();
        if (disposed || request !== controller) return;
        source.value = payload.data;
        const type = payload.data?.type;
        if (type === 'snapshot' && snapshotUrl(payload.data.image_url)) {
            state.value = 'waiting';
            refresh();
        } else if (type === 'hls' && hlsStreamUrl(payload.data.stream_url)) {
            streamUrl.value = hlsStreamUrl(payload.data.stream_url);
            state.value = 'connecting';
            playStream();
        } else if (type === 'youtube' && youtubeEmbedUrl(payload.data.video_id)) {
            embedUrl.value = youtubeEmbedUrl(payload.data.video_id);
            state.value = 'embed';
        } else {
            state.value = 'unsupported';
        }
    } catch {
        if (!disposed && request === controller) state.value = 'error';
    } finally {
        clearTimeout(timeout);
    }
}

// Asks the server to resolve the YouTube live to its HLS playlist (yt-dlp) so the AI service can read it with OpenCV.
async function resolveHlsForAi() {
    hlsForAi.value = { loading: true, url: '', error: '', copied: false };
    try {
        const response = await fetch(`/api/cctv/${encodeURIComponent(props.camera.id)}/playback?resolve=1`, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('Source unavailable');
        const payload = await response.json();
        if (disposed) return;
        hlsForAi.value = { loading: false, url: payload.data?.hls_url ?? '', error: payload.data?.hls_error ?? (payload.data?.hls_url ? '' : 'Không lấy được link HLS.'), copied: false };
    } catch {
        if (!disposed) hlsForAi.value = { loading: false, url: '', error: 'Máy chủ không phản hồi.', copied: false };
    }
}

async function copyHlsForAi() {
    try {
        await navigator.clipboard.writeText(hlsForAi.value.url);
        hlsForAi.value.copied = true;
    } catch {
        hlsForAi.value.copied = false;
    }
}

function togglePause() {
    paused.value = !paused.value;
    if (paused.value) cancelImage();
    else refresh();
}

function visibilityChanged() {
    if (source.value?.type !== 'snapshot') return;
    if (document.hidden) cancelImage();
    else refresh();
}

onMounted(() => {
    document.addEventListener('visibilitychange', visibilityChanged);
    resolve();
});
onBeforeUnmount(() => {
    disposed = true;
    request?.abort();
    cancelImage();
    stopStream();
    document.removeEventListener('visibilitychange', visibilityChanged);
});
</script>

<template>
    <div class="camera-view">
        <div class="camera-status" role="status" aria-live="polite">
            <span class="camera-dot" :class="{ active: (state === 'ready' && !paused) || state === 'live' || state === 'embed' }"></span>
            <span v-if="paused">Đã tạm dừng cập nhật</span>
            <span v-else-if="state === 'resolving'">Đang tìm nguồn camera…</span>
            <span v-else-if="state === 'loading'">Đang nhận ảnh…</span>
            <span v-else-if="state === 'ready'">Ảnh camera · Cập nhật mỗi 20 giây</span>
            <span v-else-if="state === 'offline'">Không nhận được ảnh mới · Tự thử lại sau 20 giây</span>
            <span v-else-if="state === 'connecting'">Đang tải luồng video… nguồn ở nước ngoài, mạng chậm có thể mất 30–60 giây</span>
            <span v-else-if="state === 'live'">Video trực tiếp (HLS) · Trễ khoảng {{ source?.latency_seconds ?? 15 }} giây</span>
            <span v-else-if="state === 'stream_offline'">Luồng video gián đoạn · Đang thử nối lại</span>
            <span v-else-if="state === 'embed'">Video trực tiếp từ YouTube</span>
            <span v-else-if="state === 'error'">Chưa kết nối được nguồn</span>
            <span v-else-if="state === 'unsupported'">Trình duyệt hoặc camera này chưa hỗ trợ xem trong web</span>
            <span v-else>Đang chờ cập nhật</span>
        </div>
        <div class="camera-frame" :class="{ wide: source?.type === 'hls' || source?.type === 'youtube' }">
            <video v-if="source?.type === 'hls'" ref="video" class="camera-video" muted autoplay playsinline controls :aria-label="`Video trực tiếp ${camera.name}`"></video>
            <iframe v-else-if="embedUrl" :src="embedUrl" class="camera-video" :title="`YouTube live ${camera.name}`" allow="autoplay; encrypted-media; picture-in-picture" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
            <img v-else-if="frame" :src="frame" :alt="`Camera ${camera.name}`" referrerpolicy="no-referrer">
            <div v-else class="camera-placeholder">
                <span class="camera-mark">CCTV / {{ camera.id }}</span>
                <p v-if="state === 'offline'">Camera có thể tạm ngừng hoặc nguồn ảnh không truy cập được.</p>
                <p v-else-if="state === 'unsupported'">Nguồn không cho nhúng ảnh hay video của camera này. Bấm "Trang nguồn" để xem trực tiếp trên OpenCCTV.</p>
                <p v-else-if="state === 'error' && sourceGone">Trang của camera này không còn trên nguồn công khai (đã gỡ hoặc đổi địa chỉ). Hãy chọn camera khác.</p>
                <p v-else-if="state === 'error'">Nguồn phản hồi lỗi hoặc quá thời gian chờ. Hãy thử lại.</p>
                <p v-else>Đang kết nối {{ camera.name }}…</p>
            </div>
            <div v-if="source?.type === 'hls' && (state === 'connecting' || state === 'stream_offline')" class="camera-overlay">
                {{ state === 'connecting' ? 'Đang tải luồng, vui lòng chờ…' : 'Luồng tạm gián đoạn, đang nối lại…' }}
            </div>
            <span v-if="frame && (state === 'offline' || paused)" class="camera-stale">Ảnh cũ · {{ paused ? 'Đã tạm dừng' : 'Mất kết nối' }}</span>
        </div>
        <div class="camera-controls">
            <template v-if="source?.type === 'snapshot'">
                <button class="select" @click="togglePause">{{ paused ? 'Tiếp tục' : 'Tạm dừng' }}</button>
                <button class="select" :disabled="paused || state === 'loading'" @click="refresh">Làm mới ảnh</button>
            </template>
            <button v-if="source?.type === 'hls'" class="select" :disabled="state === 'connecting'" @click="playStream">Tải lại luồng</button>
            <button v-if="source?.type === 'youtube'" class="select" :disabled="hlsForAi.loading" @click="resolveHlsForAi">{{ hlsForAi.loading ? 'Đang lấy link…' : 'Lấy link HLS cho AI' }}</button>
            <button v-if="state === 'error'" class="select" @click="resolve">Thử kết nối lại</button>
            <a :href="camera.page_url" target="_blank" rel="noopener noreferrer">Trang nguồn ↗</a>
        </div>
        <p v-if="source?.type === 'snapshot'" class="camera-caption">
            Nguồn ảnh: {{ source.source }}. Đây là ảnh chụp cập nhật, không phải video liên tục.
            <span v-if="receivedAt">Nhận ảnh lúc {{ receivedAt }} (giờ trên máy); không phải thời gian camera chụp ảnh.</span>
        </p>
        <p v-else-if="source?.type === 'hls'" class="camera-caption">
            Nguồn video: {{ source.source }} (HLS công khai, trình duyệt tải trực tiếp từ nguồn).
            <span v-if="source.notes">{{ source.notes }}</span>
            <span v-if="source.bitrate_kbps">Luồng {{ source.resolution ?? '' }} khoảng {{ (source.bitrate_kbps / 1000).toLocaleString('vi-VN', { maximumFractionDigits: 1 }) }} Mbps; mạng chậm hơn mức này sẽ đệm lâu hoặc đứt quãng.</span>
            <span>Luồng cho AI: <code class="camera-url">{{ source.stream_url }}</code></span>
        </p>
        <p v-else-if="source?.type === 'youtube'" class="camera-caption">
            Nguồn video: {{ source.source }}, phát qua trình nhúng chính thức của YouTube.
            <span v-if="source.notes">{{ source.notes }}</span>
            <span v-if="hlsForAi.url">Link HLS (hết hạn sau vài giờ): <code class="camera-url">{{ hlsForAi.url }}</code>
                <button class="link-button" @click="copyHlsForAi">{{ hlsForAi.copied ? 'Đã sao chép' : 'Sao chép' }}</button></span>
            <span v-else-if="hlsForAi.error" class="camera-warn">{{ hlsForAi.error }}</span>
        </p>
    </div>
</template>

<style scoped>
.camera-status{display:flex;align-items:center;gap:8px;min-height:40px;font-size:12px;color:var(--muted);line-height:1.6}
.camera-dot{width:7px;height:7px;border-radius:50%;background:#e9b35f;flex-shrink:0}.camera-dot.active{background:var(--cyan);box-shadow:0 0 10px #5eead44d}
.camera-frame{position:relative;background:#070e15;border:1px solid var(--line);border-radius:10px;overflow:hidden;aspect-ratio:4/3;display:grid;align-items:center}
.camera-frame.wide{aspect-ratio:16/9}
.camera-frame img{display:block;width:100%;height:100%;max-height:100%;object-fit:contain;min-height:0}
.camera-video{display:block;width:100%;height:100%;border:0;background:#050a10}
.camera-overlay{position:absolute;inset:0;display:grid;place-items:center;background:#070e15b3;color:var(--muted);font-size:13px;pointer-events:none}
.camera-placeholder{text-align:center;padding:24px;color:var(--muted);font-size:13px;line-height:1.8}.camera-mark{font:12px 'DM Mono',monospace;letter-spacing:.15em;color:var(--cyan)}
.camera-stale{position:absolute;bottom:10px;left:10px;background:#0b1118e8;color:#f4c175;padding:7px 10px;border-radius:5px;font-size:12px}
.camera-controls{display:flex;align-items:center;flex-wrap:wrap;gap:10px;margin-top:14px}.camera-controls button{min-height:44px}.camera-controls a{color:var(--cyan);font-size:12px;margin-left:auto}
.camera-caption{font-size:12px;color:var(--muted);line-height:1.8;margin-bottom:0}.camera-caption span{display:block}
.camera-url{font:11px 'DM Mono',monospace;color:#9aadbd;overflow-wrap:anywhere;user-select:all}
.camera-warn{color:#f4c175}
.camera-caption .link-button{padding:0 0 0 8px;font-size:12px}
.camera-mark{font-weight:var(--font-weight-body)}
.camera-status,.camera-stale,.camera-controls a{font-weight:var(--font-weight-label)}
</style>
