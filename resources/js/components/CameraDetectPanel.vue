<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { accidentLiveStart, accidentLiveStatus, accidentLiveStop, liveStateText } from '../lib/accidentLive';

// Pick one of the four models for the selected camera. Only Accident runs live on a catalog stream through the AI worker;
// Red Light has its own live console, and Helmet/Flood explain why they cannot run on a video stream yet.
const props = defineProps({
    camera: { type: Object, required: true },
    canOperate: { type: Boolean, default: false },
    redlightReady: { type: Boolean, default: false },
});

const models = [
    { id: 'accident', label: 'Tai nạn' },
    { id: 'redlight', label: 'Vượt đèn đỏ' },
    { id: 'helmet', label: 'Mũ bảo hiểm' },
    { id: 'flood', label: 'Ngập lụt' },
];
const model = ref('accident');
const status = ref(null);
const error = ref('');
const busy = ref(false);
let timer;
let disposed = false;

const isHls = computed(() => props.camera.playback === 'hls');
const view = computed(() => liveStateText(status.value, props.camera.id));
const mine = computed(() => view.value.busy && status.value?.camera === props.camera.id);
const otherBusy = computed(() => view.value.busy && !mine.value);
const seconds = (value) => (value == null ? '—' : Math.round(value).toLocaleString('vi-VN'));

async function refresh() {
    if (!props.canOperate || disposed) return;
    try { status.value = await accidentLiveStatus(); } catch { status.value = { available: false, state: 'offline', message: 'Không đọc được trạng thái worker.' }; }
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
    <section class="detect" aria-label="Phát hiện bằng AI">
        <div class="eyebrow">PHÁT HIỆN BẰNG AI</div>
        <p v-if="!canOperate" class="detect-note">Cần đăng nhập vận hành để chạy model trên camera. <a href="/van-hanh/canh-bao">Đăng nhập →</a></p>
        <template v-else>
            <label class="detect-model">Model
                <select v-model="model" class="select">
                    <option v-for="item in models" :key="item.id" :value="item.id">{{ item.label }}</option>
                </select>
            </label>

            <template v-if="model === 'accident'">
                <p v-if="!isHls" class="detect-note">Camera YouTube chưa chạy được model. Hãy chọn camera Seattle SDOT hoặc DelDOT.</p>
                <template v-else>
                    <p class="detect-state" :class="view.tone" role="status" aria-live="polite">{{ view.text }}</p>
                    <dl v-if="mine" class="detect-stats">
                        <div><dt>Đã theo dõi</dt><dd>{{ seconds(status.elapsed) }} giây</dd></div>
                        <div><dt>Xác suất cao nhất</dt><dd>{{ status.max_p == null ? '—' : Math.round(status.max_p * 100) + '%' }}</dd></div>
                        <div><dt>Cảnh báo</dt><dd>{{ status.alarms }}</dd></div>
                        <div><dt>Tốc độ chấm</dt><dd>{{ status.step_ms == null ? '—' : status.step_ms + ' ms/bước' }}</dd></div>
                    </dl>
                    <div class="detect-actions">
                        <button v-if="!mine" class="select cctv-primary" :disabled="busy || otherBusy || status?.available === false" @click="start">Bắt đầu phát hiện</button>
                        <button v-else class="select" :disabled="busy" @click="stop">Dừng</button>
                    </div>
                    <p v-if="error" class="detect-state warn" role="alert">{{ error }}</p>
                    <p class="detect-note">Model đọc cùng luồng với video bên trên, chấm điểm mỗi 0,5 giây và chỉ báo khi tai nạn được xác nhận lại sau 2 giây. Cảnh báo hiện dạng popup (có thể trễ tới 10 giây) và lưu ở Lịch sử sự kiện. Độ trễ tổng khoảng 20–30 giây; mỗi lần chỉ chạy được một camera.</p>
                </template>
            </template>

            <template v-else-if="model === 'redlight'">
                <p v-if="redlightReady" class="detect-note">Vượt đèn đỏ cần kẻ vạch dừng và vùng đèn trên khung hình trước khi chạy.</p>
                <p v-else class="detect-note">Camera này chưa được đăng ký cho Red Light AI hoặc worker Red Light chưa bật.</p>
                <a v-if="redlightReady" class="select cctv-primary detect-link" :href="'/van-hanh/cctv?camera=' + encodeURIComponent(camera.id)">Kẻ vạch và nhận diện trực tiếp →</a>
            </template>

            <p v-else-if="model === 'helmet'" class="detect-note">Model Mũ bảo hiểm hiện chỉ nhận ảnh tĩnh, chưa chạy trên luồng video. Xem các clip demo ở trang Mũ bảo hiểm.</p>
            <p v-else class="detect-note">Model Ngập lụt chưa được xây dựng nên chưa chạy được trên camera.</p>
        </template>
    </section>
</template>

<style scoped>
.detect { margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--line); display: grid; gap: 12px; }
.detect-model { display: grid; gap: 7px; font-size: 12px; color: var(--muted); }
.detect-note { margin: 0; font-size: 12.5px; line-height: 1.7; color: var(--muted); }
.detect-note a { color: var(--ember, #ff9d4a); }
.detect-state { margin: 0; font-size: 13px; color: var(--ink-dim); }
.detect-state.ok { color: var(--cyan); }
.detect-state.warn { color: #f4c175; }
.detect-stats { margin: 0; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
.detect-stats > div { display: grid; gap: 2px; padding: 10px 12px; border: 1px solid var(--line); border-radius: 8px; background: #0e1822; }
.detect-stats dt { font-size: 11px; color: var(--muted); }
.detect-stats dd { margin: 0; font: 500 16px 'DM Mono', monospace; }
.detect-actions { display: flex; gap: 10px; }
.detect-actions button, .detect-link { min-height: 44px; padding: 0 20px; }
.detect-link { display: inline-flex; width: fit-content; text-decoration: none; }
</style>
