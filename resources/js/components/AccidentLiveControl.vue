<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { accidentLiveStart, accidentLiveStatus, accidentLiveStop, liveActivity, liveStateText } from '../lib/accidentLive';

// Start/stop the Accident model on one assigned camera. The web only sends the command; the AI worker
// (scripts/accident/live_worker.py) pulls the stream and posts confirmed accidents back to the events API.
const props = defineProps({
    camera: { type: Object, required: true },
    canOperate: { type: Boolean, default: false },
});

const status = ref(null);
const error = ref('');
const busy = ref(false);
let timer;
let disposed = false;
let lastT = null;
const lastMove = ref(Date.now());
const now = ref(Date.now());

const view = computed(() => liveStateText(status.value, props.camera.id));
const mine = computed(() => view.value.busy && status.value?.camera === props.camera.id);
const otherBusy = computed(() => view.value.busy && !mine.value);
const activity = computed(() => liveActivity(status.value, (now.value - lastMove.value) / 1000));
const seconds = (value) => (value == null ? '—' : Math.round(value).toLocaleString('vi-VN'));

async function refresh() {
    if (!props.canOperate || disposed) return;
    try {
        const next = await accidentLiveStatus();
        now.value = Date.now();
        if (next?.t !== lastT) { lastT = next?.t ?? null; lastMove.value = now.value; }
        status.value = next;
    } catch { status.value = { available: false, state: 'offline', message: 'Không đọc được trạng thái worker.' }; }
}

async function start() {
    busy.value = true;
    error.value = '';
    try { await accidentLiveStart(props.camera.id); await refresh(); } catch (e) { error.value = e.message; }
    busy.value = false;
}

async function stop() {
    busy.value = true;
    error.value = '';
    try { await accidentLiveStop(); await refresh(); } catch (e) { error.value = e.message; }
    busy.value = false;
}

watch(() => props.camera.id, () => { error.value = ''; });
onMounted(() => { refresh(); timer = setInterval(refresh, 3000); });
onBeforeUnmount(() => { disposed = true; clearInterval(timer); });
</script>

<template>
    <div class="live-control">
        <p v-if="!canOperate" class="live-note">Cần đăng nhập vận hành để chạy model trên camera. <a href="/van-hanh/canh-bao">Đăng nhập →</a></p>
        <template v-else>
            <p class="live-state" :class="view.tone" role="status" aria-live="polite">{{ view.text }}</p>
            <div v-if="mine" class="live-proof">
                <p class="live-beat" :class="{ on: activity.reading }"><i aria-hidden="true"></i>{{ activity.readingText }}</p>
                <p class="live-scoring">{{ activity.scoring }}</p>
            </div>
            <dl v-if="mine" class="live-stats">
                <div><dt>Đã theo dõi</dt><dd>{{ seconds(status.elapsed) }} giây</dd></div>
                <div><dt>Ô đang chấm</dt><dd>{{ activity.tiles == null ? '—' : activity.scored + '/' + activity.tiles }}</dd></div>
                <div><dt>Xác suất cao nhất</dt><dd>{{ !activity.scored ? '—' : Math.round(status.max_p * 100) + '%' }}</dd></div>
                <div><dt>Cảnh báo</dt><dd>{{ status.alarms }}</dd></div>
                <div><dt>Thời gian chấm</dt><dd>{{ !activity.scored || status.step_ms == null ? '—' : status.step_ms + ' ms/bước' }}</dd></div>
            </dl>
            <div class="live-actions">
                <button v-if="!mine" class="run-button" :disabled="busy || otherBusy || status?.available === false" @click="start">Bắt đầu phát hiện</button>
                <button v-else class="stop-button" :disabled="busy" @click="stop">Dừng phát hiện</button>
            </div>
            <p v-if="error" class="live-state warn" role="alert">{{ error }}</p>
            <p class="live-note">Model đọc cùng luồng với video, chấm điểm mỗi 0,5 giây và chỉ báo khi tai nạn được xác nhận lại sau 2 giây. Không có cảnh báo nghĩa là giao thông đang bình thường. Cảnh báo hiện popup (trễ tới 10 giây) và lưu ở Lịch sử sự kiện; mỗi lần chỉ chạy một camera.</p>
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
.live-proof { display: grid; gap: 4px; padding: 10px 12px; border: 1px solid var(--line); border-radius: 8px; background: #0e1822; }
.live-proof p { margin: 0; font-size: 13px; line-height: 1.6; color: var(--ink-dim); }
.live-beat { display: flex; align-items: center; gap: 8px; font-family: 'DM Mono', monospace; }
.live-beat i { width: 8px; height: 8px; border-radius: 50%; background: #f4c175; }
.live-beat.on i { background: var(--cyan); animation: beat 1s ease-in-out infinite; }
@keyframes beat { 50% { opacity: .25; } }
@media (prefers-reduced-motion: reduce) { .live-beat.on i { animation: none; } }
.live-stats { margin: 0; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
.live-stats > div { display: grid; gap: 2px; padding: 10px 12px; border: 1px solid var(--line); border-radius: 8px; background: #0e1822; }
.live-stats dt { font-size: 11px; color: var(--muted); }
.live-stats dd { margin: 0; font: 500 16px 'DM Mono', monospace; }
.live-actions button { min-height: 44px; padding: 0 20px; border-radius: 10px; font-weight: 700; }
.run-button { border: 1px solid var(--event, #ff756f); background: var(--event, #ff756f); color: var(--accent-ink, #0b1118); }
.stop-button { border: 1px solid var(--line-hi, #3a4a5a); background: #142830; color: var(--ink); }
.live-actions button:disabled { cursor: not-allowed; opacity: .55; }
</style>
