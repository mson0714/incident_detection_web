<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { helmetEvidenceUrl, helmetHealth, helmetRun, helmetSampleUrl, latestHelmetRun, runHelmetDemo, startHelmet } from '../lib/helmet';

const props = defineProps({ canOperate: Boolean });

const health = ref(null);
const file = ref(null);
const camera = ref('HELMET-UPLOAD');
const run = ref(null);
const busy = ref(false);
const error = ref('');
const localPreview = ref('');
let timer;
let disposed = false;

const detections = computed(() => run.value?.report?.detections ?? []);
const noHelmet = computed(() => detections.value.filter((item) => item.class_name === 'no_helmet'));
const helmet = computed(() => detections.value.filter((item) => item.class_name === 'helmet'));
const maxMb = computed(() => Math.floor((health.value?.max_upload_bytes ?? 0) / 1048576));
const pending = computed(() => run.value?.status === 'processing');
const evidenceUrl = computed(() => run.value?.evidence_data_url || (run.value?.id ? helmetEvidenceUrl(run.value.id) : ''));

function clearPreview() {
    if (localPreview.value) URL.revokeObjectURL(localPreview.value);
    localPreview.value = '';
}
function choose(event) {
    clearPreview();
    file.value = event.target.files?.[0] ?? null;
    run.value = null;
    error.value = '';
    if (file.value) localPreview.value = URL.createObjectURL(file.value);
}
async function refreshHealth() {
    try { health.value = await helmetHealth(); }
    catch (cause) { health.value = { ready: false, message: cause.message }; }
}
function stopPolling() { clearTimeout(timer); }
async function poll(id) {
    if (disposed) return;
    try {
        const next = await helmetRun(id);
        if (disposed || run.value?.id !== id) return;
        run.value = next;
        error.value = '';
    } catch (cause) { if (!disposed) error.value = cause.message; }
    if (!disposed && pending.value) timer = setTimeout(() => poll(id), 1500);
}
async function analyze(sample = false) {
    error.value = '';
    if (!sample && !file.value) { error.value = 'Chọn một ảnh trước khi phân tích.'; return; }
    if (!sample && file.value.size > health.value.max_upload_bytes) { error.value = 'Ảnh vượt giới hạn tải lên.'; return; }
    busy.value = true;
    try {
        const next = sample && !props.canOperate
            ? await runHelmetDemo()
            : await startHelmet({ file: file.value, sample, camera: camera.value });
        if (disposed) return;
        run.value = next;
        if (pending.value) poll(next.id);
    } catch (cause) { error.value = cause.message; }
    finally { busy.value = false; }
}
onMounted(async () => {
    busy.value = true;
    try {
        await refreshHealth();
        if (props.canOperate) {
            run.value = (await latestHelmetRun()).run;
            if (pending.value) poll(run.value.id);
        }
    } catch (cause) { error.value = cause.message; }
    finally { busy.value = false; }
});
onUnmounted(() => { disposed = true; stopPolling(); clearPreview(); });
</script>

<template>
    <section class="helmet-console" aria-labelledby="helmet-console-title">
        <header class="helmet-head"><div><span class="incident-kicker">LIVE WORKER / NO HELMET AI</span><h3 id="helmet-console-title">{{ canOperate ? 'Phân tích ảnh và tạo hồ sơ xác minh' : 'Demo nhận diện ngay trong mục Helmet' }}</h3></div><span class="worker-state" :class="{ ready: health?.ready }"><i></i>{{ health?.ready ? 'Worker sẵn sàng' : 'Worker chưa sẵn sàng' }}</span></header>
        <p class="helmet-note">Model đánh dấu vùng đầu <b>có mũ</b> hoặc <b>không mũ</b>. {{ canOperate ? 'Ứng viên không mũ được lưu vào kho vận hành;' : 'Bản demo công khai không lưu hồ sơ;' }} kết quả ảnh đơn chưa chứng minh người đó đang đi xe máy hay đủ căn cứ vi phạm.</p>
        <p v-if="health?.ready" class="helmet-note">Profile <code>{{ health.profile }}</code> · tối đa {{ maxMb }} MiB / 20 megapixel. Phần trăm là độ tin cậy từng bbox, không phải accuracy toàn model.</p>
        <p v-else-if="health" class="helmet-offline" role="status">{{ health.message }} <button @click="refreshHealth">Kiểm tra lại</button></p>

        <div v-if="canOperate" class="helmet-controls">
            <label>Mã camera / nguồn<input v-model.trim="camera" maxlength="40" pattern="[A-Za-z0-9_-]+" :disabled="busy || pending" placeholder="HELMET-UPLOAD"></label>
            <label>Ảnh của bạn<input type="file" aria-label="Chọn ảnh để phân tích" :disabled="busy || pending" accept="image/jpeg,image/png,image/webp" @change="choose"></label>
        </div>
        <div class="helmet-actions"><button v-if="canOperate" :disabled="!file || busy || pending || !health?.ready" @click="analyze(false)">{{ busy ? 'Đang phân tích…' : 'Phân tích ảnh' }}</button><button v-if="health?.sample" :class="{ secondary: canOperate }" :disabled="busy || pending || !health?.ready" @click="analyze(true)">{{ busy ? 'AI đang phân tích…' : 'Chạy ảnh demo' }}</button><a v-if="canOperate && run?.status === 'completed'" href="/van-hanh/canh-bao?type=no_helmet">Mở kho No Helmet →</a><a v-else-if="!canOperate" class="operator-login" href="/dang-nhap">Đăng nhập để tải ảnh và lưu hồ sơ →</a></div>
        <p v-if="error" class="helmet-error" role="alert">{{ error }}</p>

        <div v-if="!run && (localPreview || health?.sample)" class="helmet-preview">
            <img :src="localPreview || helmetSampleUrl" :alt="localPreview ? 'Ảnh đang chờ phân tích' : 'Ảnh demo No Helmet'">
            <p>{{ localPreview ? 'Ảnh tải lên chưa chạy model.' : health.sample.note }}</p>
        </div>
        <div v-if="run" class="helmet-result">
            <div class="helmet-result-image">
                <img v-if="run.status === 'completed'" :src="evidenceUrl" alt="Ảnh No Helmet AI đã đánh dấu bbox" loading="lazy">
                <div v-else class="helmet-processing" role="status">{{ run.status === 'processing' ? 'Model đang xử lý ảnh…' : run.error }}</div>
            </div>
            <div class="helmet-summary">
                <span class="helmet-run-status">{{ run.source_kind === 'sample' ? 'ẢNH DEMO' : 'ẢNH TẢI LÊN' }} · {{ run.camera }}</span>
                <h4>{{ run.status === 'completed' ? `${noHelmet.length} ứng viên không mũ` : 'Đang xử lý' }}</h4>
                <p v-if="run.report">{{ helmet.length }} vùng có mũ · {{ detections.length }} bbox · {{ Math.round(run.report.elapsed_ms) }} ms suy luận</p>
                <ol v-if="detections.length">
                    <li v-for="item in detections" :key="item.event_id"><b :class="item.class_name">{{ item.class_name === 'no_helmet' ? 'Không đội mũ' : 'Có mũ' }}</b><span>{{ Math.round(item.confidence * 100) }}%</span><a v-if="canOperate && item.traffic_event_id" :href="`/van-hanh/canh-bao/${item.traffic_event_id}`">Xác minh →</a></li>
                </ol>
                <p v-else-if="run.status === 'completed'">Không phát hiện bbox ở ngưỡng profile hiện tại.</p>
                <small v-if="run.report">Model {{ run.report.weights_sha256.slice(0, 12) }}… · {{ run.report.profile }}</small>
            </div>
        </div>
    </section>
</template>

<style scoped>
.helmet-console { margin: 0 0 22px; padding: 18px; border: 1px solid color-mix(in srgb, var(--event) 38%, var(--line)); border-radius: 14px; background: linear-gradient(135deg, color-mix(in srgb, var(--event) 8%, transparent), rgba(230,237,246,.025)); }
.helmet-head { display: flex; align-items: center; justify-content: space-between; gap: 16px; }.helmet-head h3 { margin: 6px 0 0; font-size: 18px; }
.worker-state { color: var(--muted); font-size: 12px; white-space: nowrap; }.worker-state i { display: inline-block; width: 7px; height: 7px; margin-right: 7px; border-radius: 50%; background: var(--muted); }.worker-state.ready { color: var(--good); }.worker-state.ready i { background: var(--good); box-shadow: 0 0 0 4px rgba(62,224,138,.12); }
.helmet-note, .helmet-offline { margin: 12px 0; color: var(--muted); font-size: 12.5px; line-height: 1.65; }.helmet-note b { color: var(--ink); }.helmet-note code { color: var(--event); }
.helmet-offline button { border: 0; background: none; color: var(--event); text-decoration: underline; }
.helmet-controls { display: grid; grid-template-columns: minmax(180px,.7fr) minmax(260px,1.3fr); gap: 12px; }.helmet-controls label { display: grid; gap: 6px; color: var(--muted); font-size: 12px; }.helmet-controls input { min-height: 40px; padding: 8px 10px; border: 1px solid var(--line-hi); border-radius: 8px; background: rgba(0,0,0,.18); color: var(--ink); font: inherit; }
.helmet-actions { display: flex; align-items: center; flex-wrap: wrap; gap: 9px; margin-top: 12px; }.helmet-actions button { min-height: 40px; padding: 0 14px; border: 1px solid var(--event); border-radius: 8px; background: var(--event); color: #170d0c; font-weight: 700; }.helmet-actions button.secondary { border-color: var(--line-hi); background: transparent; color: var(--ink); }.helmet-actions button:disabled { opacity: .45; cursor: not-allowed; }.helmet-actions a { margin-left: auto; color: var(--event); }.helmet-error { color: #ffaaa5; }
.helmet-preview { max-width: 760px; margin-top: 16px; }.helmet-preview img { display: block; width: 100%; max-height: 420px; object-fit: contain; border-radius: 10px; background: #060b12; }.helmet-preview p { color: var(--muted); font-size: 12px; }
.helmet-result { display: grid; grid-template-columns: minmax(0,2fr) minmax(240px,1fr); gap: 18px; margin-top: 18px; padding-top: 18px; border-top: 1px solid var(--line); }.helmet-result-image img { width: 100%; max-height: 620px; object-fit: contain; border: 1px solid var(--line); border-radius: 10px; background: #060b12; }.helmet-processing { display: grid; place-items: center; min-height: 260px; border: 1px dashed var(--line-hi); border-radius: 10px; color: var(--muted); }
.helmet-summary { min-width: 0; }.helmet-run-status { color: var(--event); font: 500 11px var(--mono); letter-spacing: .08em; }.helmet-summary h4 { margin: 10px 0 5px; font-size: 20px; }.helmet-summary p, .helmet-summary small { color: var(--muted); font-size: 12px; line-height: 1.6; overflow-wrap: anywhere; }.helmet-summary ol { display: grid; gap: 7px; margin: 16px 0; padding: 0; list-style: none; }.helmet-summary li { display: grid; grid-template-columns: minmax(0,1fr) auto; gap: 5px 10px; padding: 9px 10px; border: 1px solid var(--line); border-radius: 8px; }.helmet-summary li a { grid-column: 1 / -1; color: var(--event); font-size: 12px; }.helmet-summary b.no_helmet { color: var(--event); }.helmet-summary b.helmet { color: var(--good); }.helmet-summary li span { color: var(--muted); font: 500 12px var(--mono); }
@media (max-width: 760px) { .helmet-head { align-items: flex-start; flex-direction: column; }.helmet-controls, .helmet-result { grid-template-columns: 1fr; }.helmet-actions a { width: 100%; margin-left: 0; } }
</style>
