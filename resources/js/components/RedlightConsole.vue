<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { evidenceUrl, redlightHealth, redlightRun, startRedlight } from '../lib/redlight';
import { clipNotice } from '../lib/redlightNotices';

const emit = defineEmits(['notice']);
function acceptResult(next) {
    run.value = next;
    const notice = clipNotice(next);
    if (notice) emit('notice', notice);
}

const health = ref(null);
const camera = ref('');
const file = ref(null);
const run = ref(null);
const busy = ref(false);
const error = ref('');
const showLines = ref(true);
const previewError = ref(false);
let timer;
let disposed = false;
let queuedSample = '';

const cameras = computed(() => health.value?.cameras ?? []);
const sample = computed(() => health.value?.samples?.[camera.value]);
const profile = computed(() => health.value?.profiles?.[camera.value]);
const statusLabel = computed(() => ({ queued: 'Đang xếp hàng', processing: 'Model đang xử lý', completed: 'Hoàn tất', failed: 'Thất bại' }[run.value?.status] ?? 'Chưa chạy'));
const events = computed(() => run.value?.report?.events ?? []);
const pending = computed(() => ['queued', 'processing'].includes(run.value?.status));
const limitMb = computed(() => Math.floor((health.value?.max_upload_bytes ?? 0) / 1048576));
const vehicleNames = { car: 'Ô tô', motorcycle: 'Xe máy', bus: 'Xe buýt', truck: 'Xe tải', bicycle: 'Xe đạp' };

function setFile(event) { file.value = event.target.files?.[0] ?? null; }
async function refreshHealth() {
    try {
        health.value = await redlightHealth();
        if (!cameras.value.includes(camera.value)) camera.value = cameras.value.includes('silva_day_through') ? 'silva_day_through' : cameras.value[0] ?? '';
    } catch { health.value = { ready: false, message: 'Không đọc được trạng thái worker.' }; }
}
function stopPolling() { clearTimeout(timer); }
async function poll(id) {
    if (disposed) return;
    try {
        const next = await redlightRun(id);
        if (disposed || run.value?.id !== id) return;
        acceptResult(next);
        error.value = '';
    } catch (cause) {
        if (disposed || run.value?.id !== id) return;
        if ([401, 403, 404].includes(cause.status)) { run.value = null; emit('notice', null); error.value = cause.message; return; }
        error.value = 'Gián đoạn kết nối. Đang thử đọc lại trạng thái…';
    }
    if (!disposed && pending.value) timer = setTimeout(() => poll(id), 2500);
}
async function submit(sample = false) {
    error.value = '';
    if (!camera.value || (!sample && !file.value)) { error.value = sample ? 'Chưa có clip mẫu.' : 'Chọn một video trước khi chạy.'; return; }
    if (!sample && file.value.size > health.value.max_upload_bytes) { error.value = 'Video vượt giới hạn tải lên.'; return; }
    busy.value = true;
    try {
        const next = await startRedlight({ camera: camera.value, file: file.value, sample });
        if (disposed) return;
        emit('notice', null);
        acceptResult(next);
        if (pending.value) poll(run.value.id);
    } catch (cause) { error.value = cause.message; }
    finally { busy.value = false; }
}
async function runSample(nextCamera) {
    if (pending.value) {
        error.value = 'Đang có một clip được xử lý. Chờ hoàn tất rồi chạy ca tiếp theo.';
        return;
    }
    if (busy.value || !health.value) {
        queuedSample = nextCamera;
        return;
    }
    if (!cameras.value.includes(nextCamera)) {
        error.value = 'Clip demo này chưa được đăng ký với worker hiện tại.';
        return;
    }
    camera.value = nextCamera;
    previewError.value = false;
    await submit(true);
}
defineExpose({ runSample });
onMounted(async () => {
    busy.value = true;
    try {
        await refreshHealth();
        run.value = (await redlightRun('latest')).run;
        if (pending.value) poll(run.value.id);
    } catch (cause) { error.value = cause.message || 'Không tải được lần phân tích gần nhất.'; }
    finally { busy.value = false; }
    if (queuedSample) {
        const nextCamera = queuedSample;
        queuedSample = '';
        await runSample(nextCamera);
    }
});
onUnmounted(() => { disposed = true; stopPolling(); });
</script>

<template>
    <section class="redlight-console" aria-labelledby="redlight-console-title">
        <header class="redlight-console-head"><div><span class="incident-kicker">PHÂN TÍCH CLIP / RED LIGHT AI</span><h3 id="redlight-console-title">Chạy nhận diện từ video</h3></div><span class="redlight-worker-state" :class="{ ready: health?.ready }"><i></i>{{ health?.ready ? 'Worker sẵn sàng' : 'Worker chưa sẵn sàng' }}</span></header>
        <p class="redlight-console-note">Chọn video đúng góc camera đã hiệu chỉnh để vạch dừng và vùng đèn khớp hình. Kết quả là ứng viên cần xác minh, không phải quyết định xử phạt.</p>
        <p class="redlight-console-note">Ứng viên đèn đỏ và ảnh của clip gửi ở đây được lưu cho tổ vận hành cùng xác minh. Chỉ gửi video được phép chia sẻ nội bộ.</p>
        <p v-if="health?.ready" class="redlight-console-note">Tối đa {{ limitMb }} MiB · phân tích tối đa {{ health.max_frames }} khung đầu tiên.</p>
        <p v-else-if="health && !health.ready" role="status">{{ health.message }} <button @click="refreshHealth">Kiểm tra lại</button></p>
        <div class="redlight-controls">
            <label>Camera ({{ cameras.length }} góc)<select v-model="camera" :disabled="busy || pending || !cameras.length" @change="previewError = false"><option v-for="item in cameras" :key="item" :value="item">{{ health.profiles?.[item]?.name || item }}</option></select></label>
            <label>Video của bạn<input type="file" accept="video/mp4,video/webm,video/quicktime,video/x-matroska" :disabled="busy" @change="setFile"></label>
        </div>
        <figure v-if="sample" class="calibration-preview">
            <div class="calibration-bar"><strong>Góc camera · {{ sample.source }}</strong><label><input type="checkbox" v-model="showLines"> Hiện vạch</label></div>
            <div class="calibration-frame" :key="camera">
                <video :src="'/api/v1/red-light/samples/' + encodeURIComponent(camera)" playsinline controls preload="auto" @error="previewError = true" aria-label="Clip mẫu đúng góc camera"></video>
                <svg v-if="showLines && !previewError" class="calibration-lines" viewBox="0 0 1 1" preserveAspectRatio="none" aria-label="Vạch dừng, điểm phía xe tới và vùng đèn">
                    <g v-for="a in profile?.approaches ?? []" :key="a.id">
                        <line :x1="a.stop_line[0][0]" :y1="a.stop_line[0][1]" :x2="a.stop_line[1][0]" :y2="a.stop_line[1][1]" stroke="#0b171b" stroke-width="6" vector-effect="non-scaling-stroke"/>
                        <line :x1="a.stop_line[0][0]" :y1="a.stop_line[0][1]" :x2="a.stop_line[1][0]" :y2="a.stop_line[1][1]" stroke="#ffcf45" stroke-width="3" vector-effect="non-scaling-stroke"/>
                        <circle :cx="a.before_point[0]" :cy="a.before_point[1]" r=".007" fill="#74e0ff" stroke="#172124" stroke-width="1" vector-effect="non-scaling-stroke"/>
                        <rect v-if="a.light_roi" :x="a.light_roi[0]" :y="a.light_roi[1]" :width="a.light_roi[2]-a.light_roi[0]" :height="a.light_roi[3]-a.light_roi[1]" fill="none" stroke="#83ff91" stroke-width="2" vector-effect="non-scaling-stroke"/>
                    </g>
                </svg>
            </div>
            <figcaption v-if="previewError" role="alert">Không phát được clip mẫu. Kiểm tra tệp clip và tải lại trang.</figcaption>
            <figcaption v-else><b>Vàng: vạch</b> · Xanh lam: phía xe tới · Khung xanh lá: vùng đọc đèn. {{ sample.note }} Clip đã ghi, không phải camera trực tiếp; quan hệ đèn–làn cần người kiểm tra.</figcaption>
        </figure>
        <div class="redlight-actions"><button :disabled="busy || pending || !health?.ready || !file" @click="submit(false)">Phân tích video</button><button v-if="sample" class="secondary" :disabled="busy || pending || !health?.ready" @click="submit(true)">Chạy clip mẫu của camera</button></div>
        <p v-if="error" class="redlight-error" role="alert">{{ error }}</p>
        <div v-if="run" class="redlight-run">
            <p>{{ run.filename }} · {{ run.camera }}</p>
            <div class="redlight-run-meta" role="status"><span>{{ statusLabel }}</span><b v-if="run.report">{{ run.report.violations }} ứng viên</b><small v-if="run.report">{{ run.report.frames_processed }} khung · {{ run.report.duration_s }} giây</small></div>
            <p v-if="run.status === 'queued'">Đang chờ tiến trình hàng đợi Red Light nhận clip. Bạn có thể tải lại trang để xem tiếp.</p>
            <p v-if="run.status === 'failed'" role="alert">{{ run.error }}</p>
            <ol v-if="events.length" class="redlight-events">
                <li v-for="(event, index) in events" :key="event.event_id">
                    <a :href="evidenceUrl(run.id, index)" target="_blank" rel="noopener" :aria-label="`Mở ảnh bằng chứng tại giây ${event.t}`"><img :src="evidenceUrl(run.id, index)" :alt="`Bằng chứng ${event.event_id}`" loading="lazy"></a>
                    <div><strong>{{ vehicleNames[event.vehicle_class] ?? event.vehicle_class }} · {{ event.light_state === 'red' ? 'Đèn đỏ' : 'Đèn vàng' }}</strong><span>Hướng {{ event.approach_id }} · {{ Number(event.t).toFixed(2) }} giây · tin cậy xe {{ Math.round(event.vehicle_conf * 100) }}%</span><code>{{ event.event_id }}</code><a v-if="event.traffic_event_id" :href="'/van-hanh/canh-bao/' + encodeURIComponent(event.traffic_event_id)">Mở hồ sơ xác minh →</a></div>
                </li>
            </ol>
            <p v-else-if="run.status === 'completed'" class="redlight-empty">Không phát hiện ứng viên trong phần video đã phân tích.</p>
        </div>
    </section>
</template>

<style scoped>
.calibration-preview { margin: 18px 0 0; max-width: 800px; }
.calibration-bar { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; padding: 8px 0; color: var(--ink-dim); font-size: 13px; }
.calibration-bar input { accent-color: var(--event); }
.calibration-frame { position: relative; background: #080d12; }
.calibration-frame video { display: block; width: 100%; height: auto; }
.calibration-lines { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; }
.calibration-preview figcaption { margin-top: 6px; color: var(--muted); font-size: 12px; line-height: 1.6; }
.calibration-preview figcaption b { color: #ffcf45; }
.redlight-console { margin: 0 0 22px; padding: 18px; border: 1px solid color-mix(in srgb, var(--event) 38%, var(--line)); border-radius: 14px; background: linear-gradient(135deg, color-mix(in srgb, var(--event) 8%, transparent), rgba(230,237,246,.025)); }
.redlight-console-head, .redlight-run-meta { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.redlight-console-head h3 { margin: 5px 0 0; font-size: 18px; }
.redlight-worker-state { color: var(--muted); font-size: 12px; white-space: nowrap; }.redlight-worker-state i { display: inline-block; width: 7px; height: 7px; margin-right: 7px; border-radius: 50%; background: var(--muted); }.redlight-worker-state.ready { color: var(--good); }.redlight-worker-state.ready i { background: var(--good); box-shadow: 0 0 0 4px rgba(62,224,138,.12); }
.redlight-console-note, .redlight-empty { margin: 12px 0; color: var(--muted); font-size: 12.5px; line-height: 1.6; }.redlight-controls { display: grid; grid-template-columns: 1fr 1.5fr; gap: 12px; }.redlight-controls label { display: grid; gap: 6px; color: var(--muted); font-size: 12px; }.redlight-controls select, .redlight-controls input { min-height: 40px; padding: 0 10px; border: 1px solid var(--line-hi); border-radius: 8px; background: rgba(0,0,0,.18); color: var(--ink); font: inherit; }.redlight-controls input { padding-top: 9px; }
.redlight-actions { display: flex; flex-wrap: wrap; gap: 9px; margin-top: 12px; }.redlight-actions button { min-height: 40px; padding: 0 14px; border: 1px solid var(--event); border-radius: 8px; background: var(--event); color: #170d0c; font-weight: 700; }.redlight-actions button.secondary { border-color: var(--line-hi); background: transparent; color: var(--ink); }.redlight-actions button:disabled { opacity: .45; cursor: not-allowed; }.redlight-error { margin: 12px 0 0; color: #ffaaa5; font-size: 13px; }.redlight-run { margin-top: 15px; padding-top: 14px; border-top: 1px solid var(--line); }.redlight-run-meta { color: var(--event); font: 500 12px var(--mono); }.redlight-run-meta b { margin-left: auto; color: var(--ink); }.redlight-run-meta small { color: var(--muted); font: inherit; }.redlight-run > p { color: var(--muted); font-size: 13px; }.redlight-events { display: grid; grid-template-columns: repeat(auto-fill,minmax(230px,1fr)); gap: 10px; margin: 13px 0 0; padding: 0; list-style: none; }.redlight-events li { display: flex; gap: 10px; min-width: 0; padding: 8px; border: 1px solid var(--line); border-radius: 9px; background: rgba(0,0,0,.15); }.redlight-events img { width: 92px; height: 58px; flex: none; object-fit: cover; border-radius: 5px; }.redlight-events div { display: grid; align-content: center; gap: 3px; min-width: 0; }.redlight-events strong { color: var(--ink); font-size: 12.5px; }.redlight-events span { color: var(--muted); font-size: 11px; }.redlight-events code { overflow: hidden; color: var(--event); font-size: 10px; text-overflow: ellipsis; white-space: nowrap; }
@media (max-width: 600px) { .redlight-console-head { align-items: flex-start; flex-direction: column; }.redlight-controls { grid-template-columns: 1fr; } }
</style>
