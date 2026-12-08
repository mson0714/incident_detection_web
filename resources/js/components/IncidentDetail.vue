<script setup>
import { computed, nextTick, ref } from 'vue';
import { eventTypes } from '../lib/monitoring';
import { createIncidentFixtures, filterIncidents, incidentProfiles, reviewStates, severityLabels } from '../lib/incidentDetails';
import IncidentEvidence from './IncidentEvidence.vue';
import RedlightConsole from './RedlightConsole.vue';
import RedlightVideoGallery from './RedlightVideoGallery.vue';
import RedlightLive from './RedlightLive.vue';
import RedlightNotifications from './RedlightNotifications.vue';
import HelmetConsole from './HelmetConsole.vue';
import HelmetVideoGallery from './HelmetVideoGallery.vue';
const clipOpen = ref(new URLSearchParams(window.location.search).get('clip') === '1');
const clipStarted = ref(clipOpen.value);
const redlightConsole = ref(null);
const notifications = ref(null);
function toggleClip(event) {
    clipOpen.value = event.target.open;
    if (clipOpen.value) clipStarted.value = true;
}
async function runRedlightSample(camera) {
    clipOpen.value = true;
    clipStarted.value = true;
    await nextTick();
    redlightConsole.value?.runSample(camera);
}
const requestedCamera = new URLSearchParams(window.location.search).get('liveCamera');
const liveHref = requestedCamera && /^[\w-]{1,40}$/.test(requestedCamera)
    ? '/van-hanh/cctv?camera=' + encodeURIComponent(requestedCamera) : '/van-hanh/cctv';

const props = defineProps({ typeId: { type: String, required: true }, canOperate: Boolean });
defineEmits(['back', 'open-type']);
const type = computed(() => eventTypes.find((item) => item.id === props.typeId));
const profile = computed(() => incidentProfiles[props.typeId]);
const showDemo = ref(false);
const records = ref([]);
const selectedId = ref(null);
function openDemo() {
    records.value = createIncidentFixtures(props.typeId);
    selectedId.value = records.value[0]?.id;
    showDemo.value = true;
}
const query = ref('');
const status = ref('');
const severity = ref('');
const tab = ref('evidence');
const message = ref('');
const activities = ref([]);
const checks = ref({});
const notes = ref({});
const rows = computed(() => filterIncidents(records.value, { query: query.value, status: status.value, severity: severity.value }));
const selected = computed(() => records.value.find((row) => row.id === selectedId.value));
const pendingCount = computed(() => records.value.filter((row) => row.status === 'pending').length);
const resolvedCount = computed(() => records.value.filter((row) => row.status === 'resolved').length);
const currentActivities = computed(() => activities.value.filter((item) => item.id === selectedId.value));
const checkedCount = computed(() => (checks.value[selectedId.value] ?? []).length);

function choose(row) { selectedId.value = row.id; message.value = ''; }
function resetFilters() { query.value = ''; status.value = ''; severity.value = ''; }
function toggleCheck(index, checked) {
    const next = new Set(checks.value[selectedId.value] ?? []);
    if (checked) next.add(index); else next.delete(index);
    checks.value[selectedId.value] = [...next];
}
function updateStatus(next) {
    if (!selected.value || selected.value.status === next) return;
    if (next === 'resolved' && checkedCount.value !== profile.value.checklist.length) return;
    selected.value.status = next;
    activities.value.unshift({ id: selectedId.value, time: new Date().toLocaleTimeString('vi-VN'), text: `Đổi trạng thái mẫu: ${reviewStates[next]}` });
    message.value = 'Đã cập nhật trong phiên UI demo. Không gửi cảnh báo hay lưu vào hệ thống thật.';
}
function saveNote() {
    const value = notes.value[selectedId.value]?.trim();
    if (!value) return;
    activities.value.unshift({ id: selectedId.value, time: new Date().toLocaleTimeString('vi-VN'), text: `Ghi chú mẫu: ${value}` });
    notes.value[selectedId.value] = '';
    message.value = 'Đã thêm ghi chú vào nhật ký demo; dữ liệu sẽ mất khi rời trang.';
}
</script>

<template>
    <div class="incident-page" :style="{ '--event': type.color }">
        <div class="incident-breadcrumb"><button @click="$emit('back')">← Tổng quan</button><span>/</span><span>Chi tiết cảnh báo</span><span>/</span><strong>{{ type.label }}</strong></div>
        <header class="incident-hero"><div><span class="incident-kicker">{{ profile.code }} / INCIDENT WORKSPACE</span><h2>{{ type.description }}<span>.</span></h2><p>{{ profile.intro }}</p></div><div class="hero-model"><i></i><span>{{ type.model }}<small>{{ typeId === 'redlight' ? 'CCTV trực tiếp / clip + demo đã xử lý' : typeId === 'helmet' ? 'Ảnh trực tiếp / video demo đã xử lý' : 'Chưa kết nối suy luận' }}</small></span></div></header>
        <nav class="incident-type-tabs" aria-label="Nhóm cảnh báo"><button v-for="item in eventTypes" :key="item.id" :aria-current="item.id === typeId ? 'page' : undefined" :style="{ '--type-color': item.color }" @click="$emit('open-type', item.id)"><i></i>{{ item.label }}</button></nav>
        <template v-if="typeId === 'helmet'">
            <HelmetVideoGallery />
            <HelmetConsole :can-operate="canOperate" />
        </template>
        <template v-else-if="typeId === 'redlight'">
            <RedlightVideoGallery :can-operate="canOperate" @run-sample="runRedlightSample" />
            <p class="redlight-entry" v-if="canOperate"><a href="/van-hanh/canh-bao">Mở danh sách cảnh báo và nhật ký xác minh →</a></p>
            <p class="redlight-entry" v-else>Phân tích và ảnh ứng viên dành cho tài khoản nội bộ.
                <a href="/van-hanh/phan-tich-clip">Đăng nhập để phân tích clip</a> · <a :href="liveHref">Đăng nhập để mở AI trực tiếp</a>
            </p>
            <RedlightNotifications v-if="canOperate" ref="notifications" />
            <RedlightLive v-if="canOperate" @notice="notifications?.show('live', $event)" />
            <details v-if="canOperate" class="redlight-archive" :open="clipOpen" @toggle="toggleClip"><summary>Phân tích clip tải lên hoặc chạy lại bộ demo</summary><RedlightConsole v-if="clipStarted" ref="redlightConsole" @notice="notifications?.show('clip', $event)" /></details>
            <details class="redlight-archive"><summary>Video tham khảo · Hà Nội (đã phân tích sẵn)</summary><IncidentEvidence type="redlight" camera="VNTRAFFIC" /></details>
        </template>
        <section v-else-if="!showDemo" class="incident-demo">
            <p>Chưa kết nối nguồn cảnh báo {{ type.description.toLowerCase() }}. Hiện chưa có hồ sơ vận hành để hiển thị.</p>
            <button class="select" @click="openDemo">Xem ví dụ minh họa</button>
        </section>
        <template v-else>
        <p class="incident-demo" role="note"><b>UI DEMO</b> Toàn bộ bản ghi, thời gian, mức độ và sơ đồ bên dưới là minh họa. Thao tác chỉ tồn tại trên trang này, sẽ đặt lại khi rời trang hoặc tải lại. Không phải kết luận AI hay bằng chứng vi phạm.</p>
        <section class="incident-stats" aria-label="Thống kê cảnh báo mẫu"><div><span>{{ typeId === 'flood' ? 'Vị trí theo dõi' : 'Tổng sự kiện' }}</span><strong>{{ String(records.length).padStart(2, '0') }}<small>MẪU</small></strong></div><div><span>Chờ xác minh</span><strong>{{ String(pendingCount).padStart(2, '0') }}</strong></div><div><span>Đã xử lý</span><strong>{{ String(resolvedCount).padStart(2, '0') }}</strong></div><div><span>Bằng chứng thực tế</span><strong>—<small>CHƯA KẾT NỐI</small></strong></div></section>

        <div class="incident-workspace">
            <section class="incident-list-panel" aria-labelledby="incident-list-title">
                <div class="incident-panel-heading"><div><span class="incident-kicker">01 / RECORDS</span><h3 id="incident-list-title">{{ typeId === 'flood' ? 'Danh sách điểm ngập' : 'Danh sách sự kiện' }}</h3></div><span class="small-count">{{ rows.length }}/{{ records.length }}</span></div>
                <form class="incident-filters" @submit.prevent><label>Tìm cảnh báo<input v-model="query" type="search" placeholder="Mã, camera, vị trí…" maxlength="100"></label><div><label>Trạng thái<select v-model="status"><option value="">Tất cả</option><option v-for="(label, key) in reviewStates" :key="key" :value="key">{{ label }}</option></select></label><label>Mức độ<select v-model="severity"><option value="">Tất cả</option><option v-for="(label, key) in severityLabels" :key="key" :value="key">{{ label }}</option></select></label></div></form>
                <div class="incident-list-summary" role="status">{{ rows.length }} kết quả · 05/10/2026 (mẫu)<button v-if="query || status || severity" @click="resetFilters">Xóa lọc</button></div>
                <ul class="incident-records"><li v-for="row in rows" :key="row.id"><button :aria-pressed="selectedId === row.id" @click="choose(row)"><div><span class="record-id">{{ row.id }}</span><time>{{ row.time }}</time></div><strong>{{ row.location }}</strong><div><span>{{ row.camera }} · {{ severityLabels[row.severity] }}</span><span class="record-state" :class="row.status">{{ reviewStates[row.status] }}</span></div></button></li></ul>
                <div v-if="!rows.length" class="incident-empty"><strong>Không có cảnh báo phù hợp</strong><p>Thử tên ngắn hơn hoặc xóa bộ lọc.</p><button @click="resetFilters">Xóa bộ lọc</button></div>
                <p class="list-footnote">Mã CAM là mã giả lập, không ánh xạ tới camera công khai.</p>
            </section>

            <section v-if="selected" class="incident-inspector" aria-labelledby="incident-detail-title">
                <header class="inspector-heading"><div><span class="incident-kicker">02 / EVENT DETAIL</span><h3 id="incident-detail-title">{{ selected.id }}</h3><p>{{ selected.location }} · {{ selected.camera }} · {{ selected.time }}</p></div><span class="record-state" :class="selected.status">{{ reviewStates[selected.status] }}</span></header>
                <p v-if="!rows.some((row) => row.id === selectedId)" class="selection-note">Bản ghi đang xem nằm ngoài bộ lọc hiện tại.</p>
                <div class="inspector-tabs" role="group" aria-label="Nội dung chi tiết"><button :aria-pressed="tab === 'evidence'" @click="tab = 'evidence'">Quan sát & xác minh</button><button :aria-pressed="tab === 'history'" @click="tab = 'history'">Nhật ký <span>{{ currentActivities.length + 1 }}</span></button></div>
                <div v-if="tab === 'evidence'" class="inspector-body">
                    <IncidentEvidence :type="typeId" :camera="selected.camera" />
                    <div class="incident-scenario"><div><h4>{{ profile.evidenceLabel }}</h4><p>{{ profile.scenario }}</p></div><div class="scenario-measurement"><span>{{ profile.measurement }}</span><strong>{{ profile.value }}</strong><small>{{ profile.unit }}</small></div></div>
                    <dl class="incident-facts"><div v-for="[label, value] in profile.facts" :key="label"><dt>{{ label }}</dt><dd>{{ value }}</dd></div><div><dt>Độ tin cậy AI</dt><dd>Chưa có kết quả</dd></div><div><dt>Thời gian mẫu</dt><dd>05/10/2026 · {{ selected.time }}</dd></div></dl>
                    <section class="verification"><header><h4>Checklist xác minh</h4><span>{{ checkedCount }}/{{ profile.checklist.length }}</span></header><label v-for="(item, index) in profile.checklist" :key="item"><input type="checkbox" :checked="(checks[selectedId] ?? []).includes(index)" @change="toggleCheck(index, $event.target.checked)"><span>{{ item }}</span></label></section>
                </div>
                <div v-else class="inspector-body history-panel"><h4>Nhật ký trong phiên demo</h4><p class="history-disclaimer">Không phải nhật ký vận hành thật. Các thao tác không được lưu trên máy chủ.</p><ol><li v-for="(entry, index) in currentActivities" :key="index"><time>{{ entry.time }} · giờ trên máy</time><p>{{ entry.text }}</p></li><li><time>{{ selected.time }} · thời gian mẫu</time><p>Bản ghi {{ selected.id }} được tạo từ dữ liệu minh họa giao diện.</p></li></ol></div>
                <div class="incident-review"><label :for="`note-${selectedId}`">Ghi chú xác minh <span>Chỉ lưu trong phiên demo</span></label><textarea :id="`note-${selectedId}`" v-model="notes[selectedId]" rows="2" maxlength="500" placeholder="Nhập nhận xét kiểm tra…"></textarea><button class="note-save" :disabled="!notes[selectedId]?.trim()" @click="saveNote">Thêm ghi chú</button><div class="review-actions"><button :disabled="selected.status === 'reviewing'" @click="updateStatus('reviewing')">Đánh dấu đang xem xét</button><button class="resolve-button" :disabled="selected.status === 'resolved' || checkedCount !== profile.checklist.length" @click="updateStatus('resolved')">Hoàn tất kiểm tra</button></div><p class="review-help">Hoàn thành checklist để thử thao tác xử lý. Không gửi thông báo bên ngoài.</p><p v-if="message" class="action-message" role="status">{{ message }}</p></div>
            </section>
        </div>
        <footer class="incident-footer"><span>AIRSCOPE / {{ profile.code }} WORKSPACE</span><span>GIAO DIỆN MINH HỌA · AI CHƯA KẾT NỐI</span></footer>
        </template>
    </div>
</template>

<style scoped>
.redlight-entry{margin:14px 0 18px;padding:14px 18px;background:var(--panel);border-left:3px solid var(--event);line-height:1.6}.redlight-entry a{color:var(--event);text-decoration:underline}
.redlight-archive summary { padding: 14px 0; color: var(--ink-dim); cursor: pointer; }
.incident-page { --event: #ff756f; display: grid; gap: 18px; animation: incident-in .35s ease backwards; }

.incident-breadcrumb { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; color: var(--muted); font-size: 13px; }
.incident-breadcrumb button { min-height: 36px; padding: 0; border: 0; background: none; color: var(--ink-dim); font-weight: 500; transition: color .25s; }
.incident-breadcrumb button:hover { color: var(--ember); }
.incident-breadcrumb strong { color: var(--event); font-weight: 600; }

.incident-hero { display: flex; align-items: center; justify-content: space-between; gap: 24px; padding: 6px 0 4px; }
.incident-kicker { color: var(--event); font: 500 12px/1.4 var(--mono); letter-spacing: .12em; }
.incident-hero h2 { margin: 10px 0; font: 600 clamp(28px, 3.2vw, 40px)/1.15 var(--font); letter-spacing: -.03em; }
.incident-hero h2 > span { color: var(--event); }
.incident-hero p { max-width: 64ch; margin: 0; color: var(--ink-dim); font-size: 14.5px; }
.hero-model { display: flex; flex: none; align-items: center; gap: 12px; padding: 12px 16px; border: 1px solid var(--line); border-radius: 14px; background: rgba(230, 237, 246, .03); font-size: 14px; font-weight: 600; }
.hero-model i { width: 8px; height: 8px; border-radius: 50%; background: var(--muted); }
.hero-model small { display: block; margin-top: 3px; color: var(--muted); font: 400 12.5px var(--font); }

.incident-type-tabs { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 6px; padding: 5px; border: 1px solid var(--line); border-radius: 14px; background: rgba(230, 237, 246, .03); }
.incident-type-tabs button { display: flex; align-items: center; gap: 10px; min-height: 46px; padding: 0 16px; border: 0; border-radius: 10px; background: none; color: var(--ink-dim); font: 500 14px var(--font); transition: color .25s, background-color .25s; }
.incident-type-tabs button:hover { color: var(--ink); }
.incident-type-tabs i { flex: none; width: 8px; height: 8px; border-radius: 50%; background: var(--type-color); }
.incident-type-tabs button > span { margin-left: auto; color: var(--muted); font: 500 13px var(--mono); }
.incident-type-tabs button[aria-current=page] { color: var(--ink); background: color-mix(in srgb, var(--type-color) 13%, transparent); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--type-color) 45%, transparent); }

.incident-demo { margin: 0; padding: 12px 16px; border: 1px solid var(--line); border-left: 3px solid var(--ember); border-radius: 12px; background: rgba(255, 180, 84, .07); color: var(--ink-dim); font-size: 13.5px; line-height: 1.7; }
.incident-demo b { margin-right: 10px; color: var(--ember); font: 500 12px var(--mono); letter-spacing: .1em; }

.incident-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; }
.incident-stats > div { position: relative; padding: 16px 20px; overflow: hidden; border: 1px solid var(--line); border-radius: var(--r); background: linear-gradient(180deg, rgba(17, 26, 43, .78), rgba(10, 16, 28, .92)); }
.incident-stats > div::before { content: ''; position: absolute; inset: 0 0 auto; height: 2px; background: linear-gradient(90deg, var(--accent-line), transparent 70%); }
.incident-stats > div > span { color: var(--ink-dim); font-size: 13.5px; font-weight: 500; }
.incident-stats strong { display: flex; flex-wrap: wrap; align-items: baseline; gap: 10px; margin-top: 10px; font: 600 32px/1.1 var(--font); letter-spacing: -.03em; font-variant-numeric: tabular-nums; }
.incident-stats > div:first-child strong { color: var(--event); }
.incident-stats small { color: var(--muted); font: 500 12px var(--mono); letter-spacing: .08em; }

.incident-workspace { display: grid; grid-template-columns: 360px minmax(0, 1fr); align-items: start; gap: 18px; }
.incident-list-panel, .incident-inspector { min-width: 0; overflow: hidden; border: 1px solid var(--line); border-radius: var(--r); background: linear-gradient(180deg, rgba(17, 26, 43, .78), rgba(10, 16, 28, .92)); box-shadow: inset 0 1px 0 rgba(255, 255, 255, .035), 0 24px 48px -36px rgba(0, 0, 0, .9); }
.incident-panel-heading, .inspector-heading { display: flex; align-items: center; justify-content: space-between; gap: 15px; padding: 20px; border-bottom: 1px solid var(--line); }
.incident-panel-heading h3, .inspector-heading h3 { margin: 6px 0 0; font: 600 17px/1.3 var(--font); letter-spacing: -.012em; }
.small-count { color: var(--event); font: 500 13px var(--mono); }

.incident-filters { display: grid; gap: 12px; padding: 18px 16px 10px; }
.incident-filters > div { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.incident-filters label { display: grid; gap: 7px; min-width: 0; color: var(--muted); font-size: 12.5px; font-weight: 500; }
.incident-page input:not([type=checkbox]), .incident-page select, .incident-page textarea { width: 100%; min-width: 0; min-height: 44px; padding: 9px 12px; border: 1px solid var(--line-hi); border-radius: 10px; background-color: rgba(230, 237, 246, .05); color: var(--ink); font-size: 14px; }
.incident-page select { padding-right: 36px; appearance: none; background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 12 12'%3E%3Cpath d='m2.5 4.5 3.5 3.5 3.5-3.5' fill='none' stroke='%23a9b6c6' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 12px center; background-size: 12px; }
.incident-page textarea { resize: vertical; line-height: 1.6; }
.incident-page input::placeholder, .incident-page textarea::placeholder { color: var(--muted); }
.incident-list-summary { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 0 16px 12px; color: var(--muted); font-size: 12.5px; }
.incident-list-summary button { min-height: 32px; border: 0; background: none; color: var(--ember); font-size: 12.5px; font-weight: 600; }

.incident-records { max-height: 640px; margin: 0; padding: 0 10px 10px; overflow-y: auto; list-style: none; scrollbar-width: thin; scrollbar-color: rgba(230, 237, 246, .25) transparent; }
.incident-records li { margin-bottom: 8px; }
.incident-records button { display: block; width: 100%; padding: 14px 12px; border: 1px solid var(--line); border-radius: 12px; background: rgba(230, 237, 246, .025); color: var(--ink); text-align: left; transition: border-color .25s, background-color .25s; }
.incident-records button:hover { border-color: var(--line-hi); }
.incident-records button[aria-pressed=true] { border-color: color-mix(in srgb, var(--event) 55%, transparent); background: linear-gradient(115deg, color-mix(in srgb, var(--event) 12%, transparent), rgba(230, 237, 246, .02)); }
.incident-records button > div { display: flex; align-items: center; justify-content: space-between; gap: 8px; color: var(--muted); font-size: 12.5px; }
.record-id, .incident-records time { font: 500 12.5px var(--mono); }
.incident-records button[aria-pressed=true] .record-id { color: var(--event); }
.incident-records strong { display: block; margin: 9px 0 10px; font-size: 14.5px; font-weight: 600; }

.record-state { display: inline-flex; align-items: center; gap: 6px; padding: 3px 9px; border: 1px solid var(--line-hi); border-radius: 999px; color: var(--ink-dim); font: 500 12px/1.4 var(--font); white-space: nowrap; }
.record-state::before { content: ''; width: 5px; height: 5px; border-radius: 50%; background: currentColor; }
.record-state.pending { color: var(--ember); border-color: var(--accent-line); background: var(--accent-soft); }
.record-state.reviewing { color: var(--blue); border-color: rgba(117, 185, 243, .4); background: rgba(117, 185, 243, .1); }
.record-state.resolved { color: var(--good); border-color: rgba(62, 224, 138, .4); background: rgba(62, 224, 138, .1); }
.list-footnote { margin: 0; padding: 16px; border-top: 1px solid var(--line); color: var(--muted); font-size: 12.5px; line-height: 1.7; }
.incident-empty { padding: 30px 20px; color: var(--muted); font-size: 14px; text-align: center; }
.incident-empty button { min-height: 44px; padding: 0 16px; border: 1px solid var(--accent-line); border-radius: 10px; background: none; color: var(--ember); font-weight: 600; }

.inspector-heading p { margin: 6px 0 0; color: var(--muted); font-size: 13px; }
.inspector-heading h3 { color: var(--event); font: 500 20px/1.3 var(--mono); letter-spacing: .02em; }
.selection-note { margin: 0; padding: 10px 20px; background: rgba(255, 180, 84, .1); color: var(--ember); font-size: 13px; }
.inspector-tabs { display: flex; gap: 24px; padding: 0 20px; border-bottom: 1px solid var(--line); }
.inspector-tabs button { min-height: 48px; padding: 0; border: 0; border-bottom: 2px solid transparent; background: none; color: var(--ink-dim); font: 500 14px var(--font); transition: color .25s; }
.inspector-tabs button:hover { color: var(--ink); }
.inspector-tabs button[aria-pressed=true] { border-bottom-color: var(--event); color: var(--ink); }
.inspector-tabs button span { margin-left: 6px; padding: 2px 7px; border-radius: 6px; background: rgba(230, 237, 246, .08); font: 500 12px var(--mono); }
.inspector-body { padding: 20px; }

.incident-scenario { display: grid; grid-template-columns: 1fr 190px; gap: 20px; margin-top: 20px; padding-bottom: 20px; border-bottom: 1px solid var(--line); }
.incident-scenario h4, .verification h4, .history-panel h4 { margin: 0 0 8px; font: 600 15px/1.4 var(--font); }
.incident-scenario p { margin: 0; color: var(--ink-dim); font-size: 13.5px; line-height: 1.75; }
.scenario-measurement { display: grid; gap: 4px; padding-left: 20px; border-left: 1px solid var(--line); }
.scenario-measurement > span, .scenario-measurement small { color: var(--muted); font-size: 12.5px; }
.scenario-measurement strong { color: var(--event); font: 500 30px/1.2 var(--mono); }
.incident-facts { display: grid; grid-template-columns: 1fr 1fr; gap: 18px 24px; margin: 20px 0 22px; }
.incident-facts dt { margin-bottom: 4px; color: var(--muted); font-size: 12.5px; font-weight: 500; }
.incident-facts dd { margin: 0; color: var(--ink); font-size: 14.5px; overflow-wrap: anywhere; }

.verification { padding: 16px; border: 1px solid var(--line); border-radius: 14px; background: rgba(230, 237, 246, .025); }
.verification header { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 6px; }
.verification header > span { color: var(--event); font: 500 13px var(--mono); }
.verification label { display: flex; align-items: flex-start; gap: 12px; padding: 10px 0; color: var(--ink-dim); font-size: 13.5px; line-height: 1.65; cursor: pointer; }
.verification input { flex: none; width: 17px; height: 17px; margin-top: 3px; accent-color: var(--event); }

.incident-review { padding: 20px; border-top: 1px solid var(--line); background: rgba(5, 8, 16, .35); }
.incident-review > label { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 6px; margin-bottom: 10px; font-size: 14px; font-weight: 600; }
.incident-review > label span { color: var(--muted); font-size: 12.5px; font-weight: 400; }
.note-save { display: block; min-height: 40px; margin: 10px 0 20px auto; padding: 0 16px; border: 1px solid var(--line-hi); border-radius: 10px; background: rgba(230, 237, 246, .05); color: var(--ink); font-size: 13px; font-weight: 500; }
.review-actions { display: flex; flex-wrap: wrap; gap: 10px; }
.review-actions button { flex: 1; min-height: 44px; padding: 10px; border: 1px solid var(--line-hi); border-radius: 10px; background: rgba(230, 237, 246, .05); color: var(--ink); font-size: 13.5px; font-weight: 500; }
.review-actions .resolve-button { border-color: var(--event); background: var(--event); color: var(--accent-ink); font-weight: 700; }
.incident-page button:disabled { cursor: not-allowed; opacity: .45; }
.review-help, .history-disclaimer { margin: 12px 0 0; color: var(--muted); font-size: 12.5px; line-height: 1.7; }
.action-message { margin: 12px 0 0; padding: 12px 14px; border-radius: 10px; background: rgba(62, 224, 138, .1); color: #b8f3d2; font-size: 13.5px; line-height: 1.7; }

.history-panel { min-height: 350px; }
.history-panel ol { margin: 22px 0 0; padding-left: 18px; border-left: 1px solid var(--line-hi); list-style: none; }
.history-panel li { position: relative; padding: 0 0 22px 8px; }
.history-panel li::before { content: ''; position: absolute; top: 5px; left: -22px; width: 8px; height: 8px; border-radius: 50%; background: var(--event); }
.history-panel time { color: var(--event); font: 500 12.5px var(--mono); }
.history-panel li p { margin: 6px 0 0; color: var(--ink-dim); font-size: 14px; line-height: 1.7; overflow-wrap: anywhere; }

.incident-footer { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 10px; padding-top: 4px; color: var(--muted); font: 400 12px/1.5 var(--mono); letter-spacing: .06em; }

@keyframes incident-in { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: translateY(0); } }
@media (prefers-reduced-motion: reduce) { .incident-page { animation: none; } }
@media (min-width: 1400px) { .incident-workspace { grid-template-columns: 390px minmax(0, 1fr); } }

@media (max-width: 1150px) {
  .incident-workspace { grid-template-columns: minmax(0, 1fr); }
  .incident-records { max-height: 320px; }
  .incident-stats { gap: 10px; }
  .incident-stats > div { padding: 14px; }
  .incident-type-tabs button { padding: 0 12px; }
}

@media (max-width: 600px) {
  .incident-hero { flex-direction: column; align-items: flex-start; gap: 16px; }
  .incident-type-tabs { grid-template-columns: 1fr 1fr; }
  .incident-stats { grid-template-columns: 1fr 1fr; }
  .incident-stats strong { font-size: 26px; }
  .inspector-heading { flex-wrap: wrap; padding: 16px; }
  .inspector-body, .incident-review { padding: 14px; }
  .incident-scenario { grid-template-columns: 1fr; gap: 15px; }
  .scenario-measurement { grid-template-columns: 1fr auto; align-items: center; padding: 14px 0 0; border-top: 1px solid var(--line); border-left: 0; }
  .scenario-measurement small { grid-column: 1 / -1; }
  .incident-facts { grid-template-columns: 1fr; gap: 16px; }
  .review-actions { flex-direction: column; }
}
</style>
