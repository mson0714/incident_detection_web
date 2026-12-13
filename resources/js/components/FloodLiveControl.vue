<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { liveStateText } from '../lib/accidentLive';
import { floodLiveStart, floodLiveStatus, floodLiveStop, floodReading, sparkPoints } from '../lib/floodLive';

// Start/stop the Flood model (CLIP zero-shot) on one assigned camera. The web only sends the command; the AI worker
// (AI repo, scripts/flood/live_worker.py) pulls the stream and posts confirmed flood episodes back to the events API.
const props = defineProps({
    camera: { type: Object, required: true },
    canOperate: { type: Boolean, default: false },
});

const status = ref(null);
const error = ref('');
const busy = ref(false);
let timer;
let disposed = false;

const view = computed(() => {
    const base = liveStateText(status.value, props.camera.id);
    return status.value?.available === false && !status.value.message ? { ...base, text: 'Chưa kết nối được worker Ngập lụt.' } : base;
});
const mine = computed(() => view.value.busy && status.value?.camera === props.camera.id);
const otherBusy = computed(() => view.value.busy && !mine.value);
const reading = computed(() => floodReading(status.value));
const W = 240;
const H = 48;
const points = computed(() => sparkPoints(reading.value.recent, W, H));
const thresholdY = computed(() => (reading.value.threshold == null ? null : H - reading.value.threshold * H));
const pct = (p) => (p == null ? '—' : `${Math.round(p * 100)}%`);
const seconds = (value) => (value == null ? '—' : Math.round(value).toLocaleString('vi-VN'));

async function refresh() {
    if (!props.canOperate || disposed) return;
    try { status.value = await floodLiveStatus(); } catch { status.value = { available: false, state: 'offline', message: 'Không đọc được trạng thái worker.' }; }
}

async function start() {
    busy.value = true;
    error.value = '';
    try { await floodLiveStart(props.camera.id); await refresh(); } catch (e) { error.value = e.message; }
    busy.value = false;
}

async function stop() {
    busy.value = true;
    error.value = '';
    try { await floodLiveStop(); await refresh(); } catch (e) { error.value = e.message; }
    busy.value = false;
}

onMounted(() => { refresh(); timer = setInterval(refresh, 3000); });
onBeforeUnmount(() => { disposed = true; clearInterval(timer); });
</script>

<template>
    <div class="live-control">
        <p v-if="!canOperate" class="live-note">Cần đăng nhập vận hành để chạy model trên camera. <a href="/van-hanh/canh-bao">Đăng nhập →</a></p>
        <template v-else>
            <p class="live-state" :class="view.tone" role="status" aria-live="polite">{{ view.text }}</p>
            <div v-if="mine" class="flood-proof">
                <p class="flood-reading" :class="reading.tone">{{ reading.text }}</p>
                <svg v-if="reading.recent.length" :viewBox="`0 0 ${W} ${H}`" class="flood-spark" role="img" :aria-label="`P(ngập) ${reading.recent.length} lần chấm gần nhất, ngưỡng ${pct(reading.threshold)}`">
                    <line v-if="thresholdY != null" x1="0" :x2="W" :y1="thresholdY" :y2="thresholdY" class="flood-threshold" />
                    <polyline :points="points" class="flood-line" />
                    <circle v-for="([, p], i) in reading.recent" :key="i" :cx="reading.recent.length > 1 ? i * W / (reading.recent.length - 1) : 0" :cy="H - p * H" r="2.5" :class="{ hit: p >= reading.threshold }" />
                </svg>
                <small>P(ngập) các lần chấm gần nhất · đường ngang là ngưỡng {{ pct(reading.threshold) }}</small>
            </div>
            <dl v-if="mine" class="live-stats">
                <div><dt>Giây trên luồng</dt><dd>{{ seconds(status.t) }}</dd></div>
                <div><dt>Số lần chấm</dt><dd>{{ status.samples }}<small v-if="status.every"> · mỗi {{ seconds(status.every) }} giây</small></dd></div>
                <div><dt>P(ngập) hiện tại</dt><dd>{{ pct(status.p) }}</dd></div>
                <div><dt>Cao nhất</dt><dd>{{ pct(status.max_p) }}</dd></div>
                <div><dt>Khung ≥ ngưỡng</dt><dd>{{ status.flooded }}</dd></div>
                <div><dt>Cảnh báo</dt><dd>{{ status.alarms }}</dd></div>
            </dl>
            <div class="live-actions">
                <button v-if="!mine" class="run-button" :disabled="busy || otherBusy || status?.available === false" @click="start">Bắt đầu phát hiện</button>
                <button v-else class="stop-button" :disabled="busy" @click="stop">Dừng phát hiện</button>
            </div>
            <p v-if="error" class="live-state warn" role="alert">{{ error }}</p>
            <p class="live-note">CLIP chấm cả khung hình, chưa huấn luyện trên camera giao thông: đường ướt, mặt sông và khung tối ban đêm có thể bị chấm cao. Vì vậy chỉ báo khi nhiều lần chấm liên tiếp vượt ngưỡng. Cảnh báo hiện popup và lưu ở Lịch sử; mỗi lần chỉ chạy một camera.</p>
        </template>
    </div>
</template>

<style scoped>
.live-control { display: grid; gap: 12px; }
.live-note { margin: 0; font-size: 12.5px; line-height: 1.7; color: var(--muted); }
.live-note a { color: var(--ember, #ff9d4a); }
.live-state { margin: 0; font-size: 13.5px; color: var(--ink-dim); }
.live-state.ok { color: var(--cyan); }
.live-state.warn { color: #f4c175; }
.flood-proof { display: grid; gap: 6px; padding: 10px 12px; border: 1px solid var(--line); border-radius: 8px; background: #0e1822; }
.flood-proof small { color: var(--muted); font-size: 11.5px; }
.flood-reading { margin: 0; font-size: 13px; line-height: 1.6; color: var(--ink-dim); }
.flood-reading.ok { color: var(--cyan); }
.flood-reading.warn { color: #f4c175; }
.flood-reading.alarm { color: #75b9f3; font-weight: 600; }
.flood-spark { width: 100%; height: 56px; overflow: visible; }
.flood-threshold { stroke: #f4c175; stroke-dasharray: 4 4; stroke-width: 1; }
.flood-line { fill: none; stroke: #75b9f3; stroke-width: 1.5; }
.flood-spark circle { fill: #0e1822; stroke: #75b9f3; stroke-width: 1.2; }
.flood-spark circle.hit { fill: #75b9f3; }
.live-stats { margin: 0; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
.live-stats > div { display: grid; gap: 2px; padding: 10px 12px; border: 1px solid var(--line); border-radius: 8px; background: #0e1822; }
.live-stats dt { font-size: 11px; color: var(--muted); }
.live-stats dd { margin: 0; font: 500 16px 'DM Mono', monospace; }
.live-stats dd small { font-size: 11px; color: var(--muted); }
.live-actions button { min-height: 44px; padding: 0 20px; border-radius: 10px; font-weight: 700; }
.run-button { border: 1px solid var(--event, #75b9f3); background: var(--event, #75b9f3); color: var(--accent-ink, #0b1118); }
.stop-button { border: 1px solid var(--line-hi, #3a4a5a); background: #142830; color: var(--ink); }
.live-actions button:disabled { cursor: not-allowed; opacity: .55; }
</style>
