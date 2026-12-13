<script setup>
import { computed, onMounted, ref } from 'vue';
import { assignmentFor, fetchMonitoringCameras, initialCamera } from '../lib/monitoringCameras';
import AccidentLiveControl from './AccidentLiveControl.vue';
import CctvLiveViewer from './CctvLiveViewer.vue';
import HelmetLiveControl from './HelmetLiveControl.vue';
import FloodLiveControl from './FloodLiveControl.vue';
import RedlightLive from './RedlightLive.vue';
import RedlightNotifications from './RedlightNotifications.vue';

// "Camera giám sát": the cameras assigned to this model, live video, and the model's start/stop controls.
const props = defineProps({ typeId: { type: String, required: true }, canOperate: Boolean });

const state = ref('loading');
const assignment = ref(assignmentFor(null, props.typeId));
const selected = ref(null);
const requested = new URLSearchParams(window.location.search).get('liveCamera');
const consoleOpen = ref(false);
const notifications = ref(null);
const cameras = computed(() => assignment.value.cameras);
const redlightIds = computed(() => cameras.value.map((camera) => camera.id));

onMounted(async () => {
    try {
        assignment.value = assignmentFor(await fetchMonitoringCameras(), props.typeId);
        selected.value = initialCamera(cameras.value, requested);
        // Arriving from "Kẻ vạch và nhận diện trực tiếp" (/van-hanh/cctv?camera=…) opens the console straight away.
        consoleOpen.value = props.typeId === 'redlight' && props.canOperate && selected.value?.id === requested;
        state.value = 'ready';
    } catch {
        state.value = 'error';
    }
});

function choose(camera) {
    if (selected.value?.id === camera.id) return;
    selected.value = camera;
    consoleOpen.value = false;
}
</script>

<template>
    <section class="monitor" aria-labelledby="monitor-title">
        <header class="monitor-head">
            <div>
                <span class="incident-kicker">CAMERA GIÁM SÁT</span>
                <h3 id="monitor-title">Camera được gắn cho model này</h3>
            </div>
            <p>Camera được chọn theo vị trí phù hợp với loại sự cố; một camera có thể phục vụ nhiều model (Ngập lụt dùng chung camera với Tai nạn). Khi triển khai thật, worker AI chạy liên tục trên thiết bị đặt cạnh camera hoặc máy chủ GPU; trong demo, người vận hành bật và dừng model bằng tay.</p>
        </header>

        <p v-if="state === 'loading'" class="monitor-note">Đang tải danh sách camera…</p>
        <p v-else-if="state === 'error'" class="monitor-note warn" role="alert">Không tải được danh sách camera giám sát. Kiểm tra Laravel rồi tải lại trang.</p>
        <p v-else-if="!cameras.length" class="monitor-note">{{ assignment.note || 'Chưa gắn camera nào cho model này.' }}</p>

        <template v-else>
            <div class="monitor-cameras" role="group" aria-label="Chọn camera">
                <button v-for="camera in cameras" :key="camera.id" :aria-pressed="selected?.id === camera.id" @click="choose(camera)">
                    <b>{{ camera.id }}</b><span>{{ camera.name }} · {{ camera.region }}</span>
                </button>
            </div>
            <div v-if="selected" class="monitor-grid">
                <CctvLiveViewer :key="selected.id" :camera="selected" />
                <aside class="monitor-side">
                    <div>
                        <div class="monitor-label">Vì sao gắn camera này</div>
                        <p>{{ selected.reason }}</p>
                    </div>
                    <AccidentLiveControl v-if="assignment.live === 'accident'" :key="selected.id" :camera="selected" :can-operate="canOperate" />
                    <template v-else-if="assignment.live === 'redlight'">
                        <p v-if="!canOperate" class="monitor-note">Cần đăng nhập vận hành để chạy model trên camera. <a href="/van-hanh/canh-bao">Đăng nhập →</a></p>
                        <template v-else>
                            <p class="monitor-note">Vượt đèn đỏ cần kiểm tra vạch dừng và vùng đèn trên khung hình hiện tại trước khi bật model. Worker Red Light phải đang chạy.</p>
                            <button v-if="!consoleOpen" class="run-button" @click="consoleOpen = true">Kẻ vạch và bắt đầu phát hiện</button>
                            <button v-else class="stop-button" @click="consoleOpen = false">Đóng console</button>
                        </template>
                    </template>
                    <template v-else-if="assignment.live === 'helmet'">
                        <p v-if="assignment.note" class="monitor-note">{{ assignment.note }}</p>
                        <HelmetLiveControl :key="selected.id" :camera="selected" :can-operate="canOperate" />
                    </template>
                    <template v-else-if="assignment.live === 'flood'">
                        <p v-if="assignment.note" class="monitor-note">{{ assignment.note }}</p>
                        <FloodLiveControl :key="selected.id" :camera="selected" :can-operate="canOperate" />
                    </template>
                    <p v-else-if="assignment.note" class="monitor-note">{{ assignment.note }}</p>
                </aside>
            </div>
            <template v-if="assignment.live === 'redlight' && canOperate && consoleOpen && selected">
                <RedlightNotifications ref="notifications" />
                <RedlightLive :key="selected.id" :initial-camera="selected.id" :only="redlightIds" @notice="notifications?.show('live', $event)" />
            </template>
        </template>
    </section>
</template>

<style scoped>
.monitor { display: grid; gap: 16px; padding: 20px; border: 1px solid color-mix(in srgb, var(--event) 40%, var(--line)); border-radius: var(--r, 16px); background: linear-gradient(180deg, rgba(17, 26, 43, .78), rgba(10, 16, 28, .92)); }
.monitor-head { display: grid; grid-template-columns: minmax(0, auto) minmax(0, 1fr); gap: 8px 28px; align-items: end; }
.monitor-head h3 { margin: 8px 0 0; font: 600 20px/1.3 var(--font); }
.monitor-head p { margin: 0; color: var(--ink-dim); font-size: 13.5px; line-height: 1.7; }
.monitor-note { margin: 0; color: var(--muted); font-size: 13px; line-height: 1.7; }
.monitor-note.warn { color: #f4c175; }
.monitor-note a { color: var(--ember, #ff9d4a); }
.monitor-cameras { display: flex; flex-wrap: wrap; gap: 8px; }
.monitor-cameras button { display: grid; gap: 2px; min-height: 48px; padding: 8px 14px; border: 1px solid var(--line); border-radius: 10px; background: rgba(230, 237, 246, .03); color: var(--ink-dim); text-align: left; }
.monitor-cameras button b { font: 500 13px var(--mono); color: var(--ink); }
.monitor-cameras button span { font-size: 12px; }
.monitor-cameras button[aria-pressed=true] { border-color: var(--event); background: color-mix(in srgb, var(--event) 12%, transparent); }
.monitor-grid { display: grid; grid-template-columns: minmax(0, 1.5fr) minmax(280px, 1fr); gap: 18px; align-items: start; }
.monitor-grid > * { min-width: 0; }
.monitor-side { display: grid; gap: 16px; align-content: start; }
.monitor-label { color: var(--muted); font-size: 12px; margin-bottom: 4px; }
.monitor-side p { margin: 0; font-size: 13.5px; line-height: 1.7; color: var(--ink-dim); }
.run-button, .stop-button { justify-self: start; min-height: 44px; padding: 0 20px; border-radius: 10px; font-weight: 700; }
.run-button { border: 1px solid var(--event); background: var(--event); color: var(--accent-ink, #0b1118); }
.stop-button { border: 1px solid var(--line-hi, #3a4a5a); background: #142830; color: var(--ink); }
@media (max-width: 1150px) { .monitor-grid, .monitor-head { grid-template-columns: minmax(0, 1fr); } }
</style>
