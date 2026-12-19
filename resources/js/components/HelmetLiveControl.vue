<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { helmetLiveFrameUrl, helmetLiveStatus, startHelmetLive, stopHelmetLive } from '../lib/helmet';

// Start/stop and status of the Helmet worker's background session on one assigned camera. The worker keeps running
// when this page is closed; only heads that pass its four filters become events in the history.
const props = defineProps({ camera: { type: Object, required: true }, canOperate: Boolean });

const status = ref(null);
const busy = ref(false);
const error = ref('');
const tick = ref(0);
let timer = null;

const active = computed(() => ['starting', 'running'].includes(status.value?.state));
const here = computed(() => status.value?.camera === props.camera.id);
const elsewhere = computed(() => active.value && !here.value);

async function refresh() {
    try {
        status.value = await helmetLiveStatus();
        if (status.value?.available) error.value = '';
        if (status.value.has_preview && here.value) tick.value += 1;
    } catch (exception) {
        error.value = exception.message;
    }
}

async function start() {
    busy.value = true;
    error.value = '';
    try {
        await startHelmetLive(props.camera.id);
        await refresh();
    } catch (exception) {
        error.value = exception.message;
    } finally {
        busy.value = false;
    }
}

async function stop() {
    busy.value = true;
    error.value = '';
    try {
        await stopHelmetLive();
        await refresh();
    } catch (exception) {
        error.value = exception.message;
    } finally {
        busy.value = false;
    }
}

onMounted(() => {
    if (!props.canOperate) return;
    refresh();
    timer = setInterval(refresh, 2000);
});
onBeforeUnmount(() => clearInterval(timer));

const minutes = (sec) => (sec >= 60 ? `${Math.floor(sec / 60)} phút ${Math.round(sec % 60)} giây` : `${Math.round(sec)} giây`);
</script>

<template>
    <div class="helmet-live">
        <p v-if="!canOperate" class="note">Cần đăng nhập vận hành để chạy model trên camera. <a href="/van-hanh/canh-bao">Đăng nhập →</a></p>
        <template v-else>
            <p v-if="status && !status.available" class="error" role="alert">{{ status.message }}</p>
            <p v-else-if="elsewhere" class="note">Worker đang chạy trên camera <b>{{ status.camera }}</b>. Dừng ở đó trước khi bật camera này.</p>
            <template v-else>
                <button v-if="!(active && here)" class="run-button" :disabled="busy || !status?.available" @click="start">{{ busy ? 'Đang mở luồng camera…' : 'Bắt đầu phát hiện' }}</button>
                <button v-else class="stop-button" :disabled="busy" @click="stop">Dừng phát hiện</button>
            </template>
            <p v-if="error" class="error" role="alert">{{ error }}</p>

            <template v-if="here && status">
                <p class="status" role="status">
                    <i :class="status.state" />
                    <template v-if="status.state === 'starting'">Đang mở luồng camera…</template>
                    <template v-else-if="status.state === 'running'">Model đang chạy ngầm · {{ minutes(status.elapsed) }} · {{ status.frames }} khung hình<template v-if="status.step_ms"> · {{ status.step_ms }} ms/khung</template></template>
                    <template v-else-if="status.state === 'error'">Đã dừng do lỗi: {{ status.message }}</template>
                    <template v-else>Đã dừng sau {{ status.frames }} khung hình.</template>
                </p>
                <dl v-if="status.frames" class="funnel">
                    <div><dt>Lượt đầu có mũ</dt><dd>{{ status.helmet }}</dd></div>
                    <div><dt>Box “không mũ” thô</dt><dd>{{ status.no_helmet_raw }}</dd></div>
                    <div><dt>Qua kiểm tra ảnh phóng to</dt><dd>{{ status.verified }}</dd></div>
                    <div class="events"><dt>Gửi xác minh</dt><dd>{{ status.events }}</dd></div>
                </dl>
                <p v-if="status.state === 'running' && status.message" class="error">{{ status.message }}</p>
                <figure v-if="status.has_preview">
                    <img :src="helmetLiveFrameUrl(tick)" :alt="`Khung hình mới nhất model đã chạy trên ${camera.id}`">
                    <figcaption>Khung hình mới nhất model đã xem (xanh: có mũ, đỏ: không mũ ở lượt đầu, chưa phải sự kiện).</figcaption>
                </figure>
                <p class="note">Một người không đội mũ chỉ thành sự kiện khi model thấy lại trên ảnh phóng to và ở ít nhất 2 trong 3 khung liền nhau. <a href="/van-hanh/canh-bao?type=no_helmet">Mở lịch sử No Helmet →</a></p>
            </template>
        </template>
    </div>
</template>

<style scoped>
.helmet-live { display: grid; gap: 10px; }
.run-button, .stop-button { justify-self: start; min-height: 44px; padding: 0 20px; border-radius: 10px; font-weight: 700; }
.run-button { border: 1px solid var(--event); background: var(--event); color: var(--accent-ink, #0b1118); }
.run-button:disabled { opacity: .55; cursor: wait; }
.stop-button { border: 1px solid var(--line-hi, #3a4a5a); background: #142830; color: var(--ink); }
.note, .status { margin: 0; color: var(--muted); font-size: 13px; line-height: 1.7; }
.note a { color: var(--ember, #ff9d4a); }
.note b { color: var(--ink); }
.status i { display: inline-block; width: 8px; height: 8px; margin-right: 8px; border-radius: 50%; background: var(--muted); }
.status i.running { background: var(--good, #3ee08a); box-shadow: 0 0 0 4px rgba(62,224,138,.14); }
.status i.starting { background: #f4c175; }
.status i.error { background: #ff756f; }
.error { margin: 0; color: #ffaaa5; font-size: 13px; }
.funnel { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 6px; margin: 0; }
.funnel div { padding: 8px; border: 1px solid var(--line); border-radius: 8px; }
.funnel dt { color: var(--muted); font-size: 11px; line-height: 1.3; }
.funnel dd { margin: 4px 0 0; font: 600 18px var(--mono, monospace); }
.funnel .events dd { color: var(--event, #ff9d4a); }
figure { margin: 0; }
figure img { display: block; width: 100%; border: 1px solid var(--line); border-radius: 10px; background: #060b12; }
figcaption { margin-top: 6px; color: var(--muted); font-size: 12px; }
</style>
