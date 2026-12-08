<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { redlightHealth } from '../lib/redlight';
import { helmetHealth } from '../lib/helmet';
import { useUrbanResource } from '../composables/useUrbanResource';
import { formatDate } from '../lib/urban';
import CctvLiveViewer from './CctvLiveViewer.vue';
import CameraOverviewMap from './CameraOverviewMap.vue';
import { eventTypes, overviewCameras } from '../lib/monitoring';

const props = defineProps({ canOperate: Boolean });
defineEmits(['open-cctv', 'open-incident']);
const view = ref('camera');
const camera = ref(overviewCameras[0]);
const expanded = ref(null);
const redlightReady = ref(null);
const helmetReady = ref(null);
const redlightFeed = useUrbanResource('/api/v1/red-light/events', data => Number.isInteger(data?.count) && Array.isArray(data.events));
const helmetFeed = useUrbanResource('/api/v1/helmet/events', data => Number.isInteger(data?.count) && Array.isArray(data.events));
let refreshTimer;
onMounted(() => {
    redlightHealth().then(h => { redlightReady.value = h.ready === true; }).catch(() => { redlightReady.value = false; });
    if (props.canOperate) {
        helmetHealth().then(h => { helmetReady.value = h.ready === true; }).catch(() => { helmetReady.value = false; });
        redlightFeed.load();
        helmetFeed.load();
        refreshTimer = setInterval(() => {
            if (!redlightFeed.state.loading) redlightFeed.load(undefined, { clear: redlightFeed.state.error });
            if (!helmetFeed.state.loading) helmetFeed.load(undefined, { clear: helmetFeed.state.error });
        }, 15000);
    }
});
onBeforeUnmount(() => clearInterval(refreshTimer));
const events = computed(() => [...(redlightFeed.state.data?.events ?? []), ...(helmetFeed.state.data?.events ?? [])]
    .sort((left, right) => Date.parse(right.created_at) - Date.parse(left.created_at)).slice(0, 20));
const feedsReady = computed(() => Boolean(redlightFeed.state.data && helmetFeed.state.data));
const feedError = computed(() => redlightFeed.state.error || helmetFeed.state.error);
const connectedCount = computed(() => Number(redlightReady.value === true) + Number(helmetReady.value === true));
const statusNames = { suspected: 'Chờ xác minh', confirmed: 'Đã xác nhận', false_positive: 'Báo nhầm' };
function eventCount(type) {
    if (type === 'redlight') return redlightFeed.state.error ? '—' : (redlightFeed.state.data?.count ?? '—');
    if (type === 'helmet') return helmetFeed.state.error ? '—' : (helmetFeed.state.data?.count ?? '—');
    return '—';
}
function serviceReady(type) {
    return type === 'redlight' ? redlightReady.value : type === 'helmet' ? helmetReady.value : null;
}
function serviceText(type) {
    const ready = serviceReady(type);
    if (!['redlight', 'helmet'].includes(type)) return 'Chờ kết nối';
    if (type === 'helmet' && !props.canOperate) return 'Nội bộ';
    return ready === null ? 'Đang kiểm tra' : ready ? 'Worker sẵn sàng' : 'Chưa sẵn sàng';
}
function selectCamera(id) {
    camera.value = overviewCameras.find((item) => item.id === id) ?? overviewCameras[0];
    view.value = 'camera';
}
const paths = {
    accident: 'M12 3 2 21h20L12 3Zm0 6v5m0 3v1',
    helmet: 'M4 14a8 8 0 0 1 16 0v3H4v-3Zm8-8v8M3 17h18M7 20h10',
    traffic: 'M8 2h8v20H8zM11 6h2m-2 6h2m-2 6h2M4 5l4 3m8 0 4-3M4 12l4 3m8 0 4-3',
    water: 'M3 16c3-4 3 4 6 0s3 4 6 0 3 4 6 0M3 21c3-4 3 4 6 0s3 4 6 0 3 4 6 0M12 2s-4 5-4 7a4 4 0 0 0 8 0c0-2-4-7-4-7Z',
};
</script>

<template>
    <div class="monitoring">
        <div class="demo-disclosure" role="note"><b>GIÁM SÁT</b><span>Kho vận hành lưu ứng viên Red Light từ clip và No Helmet từ ảnh. Mọi kết quả cần người xem lại.</span></div>

        <section aria-label="Tổng quan sự kiện">
            <div class="section-label"><span class="eyebrow">Tổng quan sự kiện</span></div>
            <div class="event-metrics">
                <button v-for="(type, index) in eventTypes" :key="type.id" class="event-metric" :style="{ '--event-color': type.color, '--reveal-order': index }" :aria-label="`Xem chi tiết ${type.label}`" @click="$emit('open-incident', type.id)">
                    <span class="metric-top"><span class="metric-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path :d="paths[type.icon]" /></svg></span><span class="metric-tag">{{ type.label }}</span><span class="metric-arrow" aria-hidden="true">↗</span></span>
                    <span class="metric-number">{{ eventCount(type.id) }}<span>{{ ['redlight', 'helmet'].includes(type.id) ? (canOperate ? 'hồ sơ cần xác minh' : 'Nội bộ') : 'Chưa kết nối' }}</span></span>
                    <span class="metric-desc">{{ type.description }}</span>
                </button>
            </div>
        </section>

        <section class="monitor-panel model-rail" aria-label="Bốn mô hình AI hỗ trợ quản lý đô thị">
            <header class="monitor-panel-head"><div><span class="section-number">01 / AI CAPABILITY MAP</span><h2>4 mô hình AI · 1 trung tâm điều hành</h2></div><span class="model-rail-status">Red Light · CCTV trực tiếp</span></header>
            <div class="model-rail-grid">
                <button v-for="(type, index) in eventTypes" :key="type.id" class="model-card" :style="{ '--event-color': type.color, '--reveal-order': index }" @click="$emit('open-incident', type.id)">
                    <span class="model-card-index">0{{ index + 1 }}</span>
                    <span class="model-card-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path :d="paths[type.icon]" /></svg></span>
                    <strong>{{ type.model }}</strong>
                    <span class="model-io"><span><i>Input</i>{{ type.input }}</span><span><i>Output</i>{{ type.output }}</span></span>
                    <span class="model-card-link">Mở workspace <b>↗</b></span>
                </button>
            </div>
        </section>

        <section class="monitor-panel overview-panel" aria-labelledby="camera-overview-title">
            <header class="monitor-panel-head">
                <div><span class="section-number">02 / CCTV OBSERVATION</span><h2 id="camera-overview-title">Nguồn quan sát đô thị</h2><p class="panel-heading-note">Chọn camera làm đầu vào để theo dõi, xác minh và chuyển sự kiện đến đúng model.</p></div>
                <div class="view-switch" role="group" aria-label="Chế độ quan sát">
                    <button :aria-pressed="view === 'camera'" @click="view = 'camera'">Camera</button>
                    <button :aria-pressed="view === 'map'" @click="view = 'map'">Bản đồ</button>
                </div>
            </header>
            <div class="observation-layout">
                <div class="observation-stage">
                    <div class="stage-heading"><strong>{{ view === 'camera' ? camera.name : 'TP. Hồ Chí Minh' }}</strong><span>{{ view === 'camera' ? `CAM / ${camera.id}` : 'CAMERA LOCATIONS' }}</span></div>
                    <CctvLiveViewer v-if="view === 'camera'" :key="camera.id" :camera="camera" />
                    <CameraOverviewMap v-else :cameras="overviewCameras" @select="selectCamera" />
                </div>
                <aside class="camera-directory" aria-label="Camera quan sát nhanh">
                    <div class="directory-heading">ĐIỂM QUAN SÁT <span>02</span></div>
                    <button v-for="(item, index) in overviewCameras" :key="item.id" :class="{ selected: camera.id === item.id }" :aria-pressed="camera.id === item.id" @click="selectCamera(item.id)">
                        <span class="camera-index">0{{ index + 1 }}</span><span><strong>{{ item.name }}</strong><small>{{ item.region }}</small><em>Ảnh cập nhật · 20 giây</em></span>
                    </button>
                    <div class="directory-note"><span class="directory-rule"></span><p>Quan sát tại nguồn.<br>Chưa chạy nhận diện AI trên ảnh camera.</p></div>
                    <button class="all-cameras" @click="$emit('open-cctv')">Mở danh mục CCTV <span aria-hidden="true">↗</span></button>
                </aside>
            </div>
        </section>

        <div class="monitoring-bottom">
            <section class="monitor-panel recent-events" aria-labelledby="recent-events-title">
                <header class="monitor-panel-head"><div><span class="section-number">03 / EVENT LOG</span><h2 id="recent-events-title">Luồng cảnh báo giao thông</h2></div><span class="demo-label">KHO XÁC MINH</span></header>
                <p v-if="!canOperate" class="event-empty"><a href="/van-hanh/canh-bao">Đăng nhập vận hành</a> để xem hồ sơ từ clip.</p>
                <p v-else-if="feedError" class="event-empty" role="alert">Không tải đủ kho cảnh báo. <button @click="redlightFeed.load(undefined, { clear: true }); helmetFeed.load(undefined, { clear: true })">Thử lại</button></p>
                <p v-else-if="!feedsReady" class="event-empty" role="status">Đang tải hồ sơ…</p>
                <p v-else-if="!events.length" class="event-empty">Chưa có hồ sơ Red Light hoặc No Helmet.</p>
                <ul v-else class="monitor-event-list">
                    <li v-for="event in events" :key="event.id" :style="{ '--event-color': event.event_type === 'no_helmet' ? '#f4a261' : '#e8cd74' }">
                        <button :aria-expanded="expanded === event.id" :aria-controls="`detail-${event.id}`" @click="expanded = expanded === event.id ? null : event.id">
                            <i aria-hidden="true"></i><span class="event-name">{{ event.event_type === 'no_helmet' ? 'No Helmet' : 'Red Light' }} · {{ statusNames[event.status] }}<small>{{ event.camera }}</small></span><span class="event-camera">{{ event.camera }}</span><time :datetime="event.created_at">{{ formatDate(event.created_at) }}</time><span class="event-chevron" aria-hidden="true">{{ expanded === event.id ? '−' : '+' }}</span>
                        </button>
                        <div v-if="expanded === event.id" :id="`detail-${event.id}`" class="event-explanation">{{ event.source_kind === 'sample' ? (event.event_type === 'no_helmet' ? 'Ảnh demo' : 'Clip mẫu') : (event.event_type === 'no_helmet' ? 'Ảnh tải lên' : 'Clip tải lên') }}<template v-if="event.event_type !== 'no_helmet'"> · {{ event.video_time_ms / 1000 }} giây trong clip</template> · <a :href="'/van-hanh/canh-bao/' + event.id">Mở hồ sơ xác minh</a></div>
                    </li>
                </ul>
                <footer v-if="canOperate" class="event-footer">Giờ lưu hồ sơ (Việt Nam) · <a href="/van-hanh/canh-bao">Xem toàn bộ hồ sơ</a></footer>
            </section>

            <section class="monitor-panel system-status" aria-labelledby="system-status-title">
                <header class="monitor-panel-head"><div><span class="section-number">04 / AI SERVICES</span><h2 id="system-status-title">Trạng thái hệ thống</h2></div><span class="service-count">{{ connectedCount }}/4</span></header>
                <ul class="service-list"><li v-for="type in eventTypes" :key="type.id" @click="$emit('open-incident', type.id)"><span><b class="service-index">{{ type.id.slice(0, 3).toUpperCase() }}</b>{{ type.model }}</span><span class="service-state" :class="{ online: serviceReady(type.id) === true }">{{ serviceText(type.id) }}<i aria-hidden="true"></i></span></li></ul>
                <div class="system-note"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12h4l3-7 4 14 3-7h4" /></svg><span>Luồng chuẩn: CCTV → AI inference → cảnh báo → xác minh → nhật ký điều hành.<br>Chưa hiển thị trạng thái online giả.</span></div>
            </section>
        </div>
        <footer class="monitoring-footer"><span>AIRSCOPE / URBAN INTELLIGENCE</span><span>Red Light + No Helmet · kho xác minh nội bộ</span></footer>
    </div>
</template>

<style scoped>
.monitoring { display: grid; gap: 20px; }
.event-empty { margin:16px 22px; color:var(--ink-dim); }
.event-camera { overflow-wrap:anywhere; }

.demo-disclosure { display: flex; align-items: center; gap: 14px; padding: 12px 16px; border: 1px solid var(--line); border-radius: 14px; background: rgba(230, 237, 246, .03); color: var(--ink-dim); font-size: 13.5px; line-height: 1.6; }
.demo-disclosure b { flex: none; padding: 4px 10px; border: 1px solid var(--accent-line); border-radius: 999px; background: var(--accent-soft); color: var(--ember); font: 500 12px/1.4 var(--mono); letter-spacing: .1em; }
.demo-disclosure strong { flex: none; margin-left: auto; color: var(--muted); font: 500 12px/1.4 var(--mono); letter-spacing: .1em; white-space: nowrap; }

.section-label { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 12px; }

.event-metrics { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; }
.event-metric { --event-color: var(--accent); position: relative; display: grid; gap: 16px; min-width: 0; padding: 18px; overflow: hidden; border: 1px solid var(--line); border-radius: var(--r); background: linear-gradient(180deg, rgba(17, 26, 43, .78), rgba(10, 16, 28, .92)); color: var(--ink); text-align: left; transition: transform .35s var(--ease), border-color .25s; animation: monitor-reveal .5s ease backwards; animation-delay: calc(var(--reveal-order) * 60ms); }
.event-metric::before { content: ''; position: absolute; inset: 0 0 auto; height: 2px; background: linear-gradient(90deg, var(--event-color), transparent 75%); }
.event-metric:hover { transform: translateY(-2px); border-color: color-mix(in srgb, var(--event-color) 50%, transparent); }
.metric-top { display: flex; align-items: center; gap: 12px; }
.metric-icon { display: grid; place-items: center; flex: none; width: 40px; height: 40px; border: 1px solid color-mix(in srgb, var(--event-color) 32%, transparent); border-radius: 12px; background: color-mix(in srgb, var(--event-color) 13%, transparent); }
.metric-icon svg { width: 20px; height: 20px; fill: none; stroke: var(--event-color); stroke-width: 1.6; stroke-linecap: round; stroke-linejoin: round; }
.metric-tag { color: var(--event-color); font: 500 12px/1.4 var(--mono); letter-spacing: .1em; text-transform: uppercase; }
.metric-arrow { margin-left: auto; color: var(--muted); font-size: 18px; transition: transform .35s var(--ease), color .25s; }
.event-metric:hover .metric-arrow { color: var(--event-color); transform: translate(2px, -2px); }
.metric-number { display: flex; align-items: baseline; gap: 10px; font: 600 clamp(38px, 3.6vw, 48px)/1 var(--font); letter-spacing: -.04em; font-variant-numeric: tabular-nums; }
.metric-number > span { color: var(--muted); font: 400 13px var(--font); letter-spacing: 0; }
.metric-desc { font-size: 14.5px; font-weight: 500; }

.monitor-panel { min-width: 0; overflow: hidden; border: 1px solid var(--line); border-radius: var(--r); background: linear-gradient(180deg, rgba(17, 26, 43, .78), rgba(10, 16, 28, .92)); box-shadow: inset 0 1px 0 rgba(255, 255, 255, .035), 0 24px 48px -36px rgba(0, 0, 0, .9); }
.monitor-panel-head { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 20px 22px; border-bottom: 1px solid var(--line); }
.monitor-panel-head h2 { margin: 6px 0 0; font: 600 18px/1.3 var(--font); letter-spacing: -.015em; }
.section-number { color: var(--ember); font: 500 12px/1.4 var(--mono); letter-spacing: .12em; }
.panel-heading-note { margin: 6px 0 0; color: var(--muted); font-size: 13px; line-height: 1.55; }

.model-rail-status { display: inline-flex; align-items: center; gap: 8px; color: var(--ink-dim); font: 500 12px/1.4 var(--mono); letter-spacing: .06em; white-space: nowrap; }
.model-rail-status i { width: 7px; height: 7px; border-radius: 50%; background: var(--ember); }
.model-rail-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; padding: 16px; }
.model-card { --event-color: var(--accent); position: relative; display: flex; flex-direction: column; align-items: flex-start; gap: 4px; min-width: 0; padding: 16px; border: 1px solid var(--line); border-radius: 14px; background: rgba(230, 237, 246, .025); color: var(--ink); text-align: left; transition: transform .35s var(--ease), border-color .25s, background-color .25s; animation: monitor-reveal .45s ease backwards; animation-delay: calc(var(--reveal-order) * 50ms); }
.model-card:hover { transform: translateY(-2px); border-color: color-mix(in srgb, var(--event-color) 50%, transparent); background: color-mix(in srgb, var(--event-color) 7%, transparent); }
.model-card-index { position: absolute; top: 14px; right: 14px; color: var(--muted); font: 500 12px/1.4 var(--mono); }
.model-card-icon { display: grid; place-items: center; width: 38px; height: 38px; margin-bottom: 12px; border: 1px solid color-mix(in srgb, var(--event-color) 35%, transparent); border-radius: 11px; background: color-mix(in srgb, var(--event-color) 12%, transparent); color: var(--event-color); }
.model-card-icon svg { width: 19px; height: 19px; fill: none; stroke: currentColor; stroke-width: 1.6; stroke-linecap: round; stroke-linejoin: round; }
.model-card strong { font: 600 15.5px/1.3 var(--font); }
.model-io { display: grid; gap: 9px; margin-top: 10px; color: var(--ink-dim); font-size: 13.5px; line-height: 1.45; }
.model-io > span { display: grid; gap: 2px; }
.model-io i { color: var(--muted); font: 500 12px/1.4 var(--mono); font-style: normal; letter-spacing: .1em; text-transform: uppercase; }
.model-card-link { margin-top: auto; padding-top: 16px; color: var(--event-color); font-size: 13px; font-weight: 600; }
.model-card-link b { margin-left: 4px; font-size: 15px; font-weight: 400; }

.view-switch { display: flex; gap: 4px; padding: 4px; border: 1px solid var(--line); border-radius: 12px; background: rgba(230, 237, 246, .03); }
.view-switch button { min-height: 40px; padding: 0 18px; border: 0; border-radius: 9px; background: none; color: var(--ink-dim); font: 500 13.5px/1 var(--font); transition: color .25s, background-color .25s; }
.view-switch button:hover { color: var(--ink); }
.view-switch button[aria-pressed=true] { background: var(--accent-soft); color: var(--ember); box-shadow: inset 0 0 0 1px var(--accent-line); }

.observation-layout { display: grid; grid-template-columns: minmax(0, 1fr) 300px; }
.observation-stage { min-width: 0; padding: 18px 22px 22px; }
.stage-heading { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 8px; }
.stage-heading strong { font-size: 14.5px; font-weight: 600; }
.stage-heading > span { color: var(--muted); font: 500 12px/1.4 var(--mono); letter-spacing: .06em; }
.observation-stage :deep(.camera-frame) { aspect-ratio: 16 / 9; max-height: 440px; background: #04070d; }
.observation-stage :deep(.camera-caption) { font-size: 12.5px; line-height: 1.65; }
.observation-stage :deep(.camera-status) { min-height: 34px; font-size: 13px; }
.observation-stage :deep(.camera-controls) { margin-top: 12px; }

.camera-directory { display: flex; flex-direction: column; gap: 10px; padding: 20px 16px; border-left: 1px solid var(--line); background: rgba(5, 8, 16, .35); }
.directory-heading { display: flex; justify-content: space-between; margin-bottom: 4px; color: var(--muted); font: 500 12px/1.4 var(--mono); letter-spacing: .1em; }
.directory-heading > span { color: var(--ember); }
.camera-directory > button { display: flex; gap: 12px; padding: 14px 12px; border: 1px solid var(--line); border-radius: 12px; background: rgba(230, 237, 246, .03); color: var(--ink); text-align: left; transition: border-color .25s, background-color .25s; }
.camera-directory > button:hover { border-color: var(--line-hi); }
.camera-directory > button.selected { border-color: var(--accent-line); background: linear-gradient(120deg, rgba(255, 138, 31, .14), rgba(255, 138, 31, .03)); }
.camera-index { padding-top: 2px; color: var(--ember); font: 500 12px/1.4 var(--mono); }
.camera-directory strong { display: block; font-size: 14px; font-weight: 600; line-height: 1.45; }
.camera-directory small { display: block; margin-top: 3px; color: var(--muted); font-size: 12.5px; }
.camera-directory em { display: block; margin-top: 8px; color: var(--ink-dim); font-size: 12.5px; font-style: normal; }
.directory-note { margin-top: auto; padding-top: 22px; }
.directory-rule { display: block; width: 26px; height: 2px; background: var(--accent-line); }
.directory-note p { margin: 10px 0 0; color: var(--muted); font-size: 12.5px; line-height: 1.7; }
.camera-directory > .all-cameras { align-items: center; justify-content: space-between; min-height: 44px; border-color: var(--accent-line); background: transparent; color: var(--ember); font-size: 13.5px; font-weight: 600; }
.camera-directory > .all-cameras:hover { background: var(--accent-soft); }

.monitoring-bottom { display: grid; grid-template-columns: minmax(0, 1.5fr) minmax(280px, 1fr); gap: 20px; }
.demo-label { padding: 4px 10px; border: 1px solid var(--accent-line); border-radius: 999px; background: var(--accent-soft); color: var(--ember); font: 500 12px/1.4 var(--mono); letter-spacing: .08em; }
.event-filter-bar { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 22px; border-bottom: 1px solid var(--line); color: var(--muted); font-size: 13px; }
.event-filter-bar button { min-height: 32px; border: 0; background: none; color: var(--ember); font-size: 13px; font-weight: 600; }
.monitor-event-list, .service-list { margin: 0; padding: 0 22px; list-style: none; }
.monitor-event-list li { border-bottom: 1px solid var(--line); }
.monitor-event-list li:last-child { border-bottom: 0; }
.monitor-event-list li > button { display: grid; grid-template-columns: 10px minmax(0, 1fr) minmax(80px,1fr) 11ch 16px; align-items: center; gap: 14px; width: 100%; min-height: 56px; padding: 12px 0; border: 0; background: none; color: var(--ink); text-align: left; transition: color .25s; }
.monitor-event-list li > button:hover { color: var(--event-color); }
.monitor-event-list i { display: block; width: 9px; height: 9px; border-radius: 50%; background: var(--event-color); box-shadow: 0 0 0 4px color-mix(in srgb, var(--event-color) 18%, transparent); }
.event-name { font-size: 14.5px; font-weight: 600; }
.event-name small { display: none; }
.event-camera, .monitor-event-list time { color: var(--ink-dim); font: 500 13px/1.4 var(--mono); }
.event-chevron { color: var(--muted); font-size: 18px; }
.event-explanation { margin-bottom: 14px; padding: 12px 14px; border-radius: 10px; background: rgba(230, 237, 246, .04); color: var(--ink-dim); font-size: 13.5px; line-height: 1.7; }
.event-footer { padding: 13px 22px; border-top: 1px solid var(--line); color: var(--muted); font-size: 12.5px; }

.service-count { color: var(--muted); font: 500 15px/1 var(--mono); }
.service-list li { display: flex; align-items: center; justify-content: space-between; gap: 10px; min-height: 56px; padding: 12px 0; border-bottom: 1px solid var(--line); font-size: 14px; font-weight: 500; cursor: pointer; transition: color .25s; }
.service-list li:last-child { border-bottom: 0; }
.service-list li:hover { color: var(--ember); }
.service-index { display: inline-grid; place-items: center; min-width: 38px; height: 24px; margin-right: 10px; border: 1px solid var(--line-hi); border-radius: 6px; color: var(--ink-dim); font: 500 12px/1 var(--mono); letter-spacing: .04em; }
.service-state { display: flex; align-items: center; gap: 9px; color: var(--ink-dim); font-size: 13px; font-weight: 400; }
.service-state i { display: block; width: 8px; height: 8px; border-radius: 50%; background: var(--ember); }
.service-state.online { color: var(--good); }.service-state.online i { background: var(--good); }
.system-note { display: flex; align-items: center; gap: 14px; padding: 16px 22px; border-top: 1px solid var(--line); color: var(--muted); font-size: 12.5px; line-height: 1.7; }
.system-note svg { flex: none; width: 24px; height: 24px; fill: none; stroke: var(--ember); stroke-width: 1.5; stroke-linecap: round; stroke-linejoin: round; }
.monitoring-footer { display: flex; justify-content: space-between; gap: 15px; padding-top: 4px; color: var(--muted); font: 400 12px/1.5 var(--mono); letter-spacing: .06em; }

@keyframes monitor-reveal { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }
@media (prefers-reduced-motion: reduce) { .event-metric, .model-card { animation: none; } }

@media (max-width: 1200px) {
  .observation-layout { grid-template-columns: minmax(0, 1fr) 250px; }
}

@media (max-width: 1100px) {
  .event-metrics, .model-rail-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .observation-layout { grid-template-columns: minmax(0, 1fr); }
  .camera-directory { display: grid; grid-template-columns: 1fr 1fr; border-top: 1px solid var(--line); border-left: 0; }
  .directory-heading, .all-cameras { grid-column: 1 / -1; }
  .directory-note { display: none; }
  .monitoring-bottom { grid-template-columns: minmax(0, 1fr); }
}

@media (max-width: 600px) {
  .monitoring { gap: 16px; }
  .demo-disclosure { flex-wrap: wrap; align-items: flex-start; }
  .demo-disclosure strong { margin-left: 0; }
  .event-metrics { gap: 10px; }
  .event-metric { gap: 12px; padding: 14px; }
  .metric-icon { width: 34px; height: 34px; }
  .metric-icon svg { width: 18px; height: 18px; }
  .metric-tag { font-size: 12px; letter-spacing: .06em; }
  .metric-number { font-size: 34px; }
  .metric-desc { font-size: 13.5px; }
  .model-rail-grid { grid-template-columns: minmax(0, 1fr); padding: 12px; }
  .monitor-panel-head { flex-wrap: wrap; padding: 16px; }
  .monitor-panel-head h2 { font-size: 16.5px; }
  .observation-stage { padding: 14px; }
  .stage-heading { flex-wrap: wrap; gap: 4px; }
  .camera-directory { grid-template-columns: minmax(0, 1fr); padding: 14px; }
  .monitor-event-list, .service-list { padding: 0 16px; }
  .event-filter-bar { padding: 12px 16px; }
  .monitor-event-list li > button { grid-template-columns: 10px minmax(0, 1fr) 11ch 16px; gap: 10px; }
  .event-camera { display: none; }
  .event-name small { display: block; margin-top: 3px; color: var(--muted); font: 400 12px var(--mono); }
  .event-footer, .system-note { padding-inline: 16px; }
  .monitoring-footer { flex-wrap: wrap; }
}
</style>
