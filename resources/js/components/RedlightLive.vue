<script setup>
import { computed, onMounted, onBeforeUnmount, ref } from 'vue';
import { liveRequest } from '../lib/redlight';
import { liveNotice } from '../lib/redlightNotices';

const emit = defineEmits(['notice']);
// initialCamera: preselect this worker camera; only: limit the list to the cameras assigned to Red Light.
const props = defineProps({ initialCamera: { type: String, default: '' }, only: { type: Array, default: null } });

const cameras = ref({}), camera = ref(''), key = ref(''), info = ref({}), picture = ref('');
const points = ref([]), drawing = ref(false), busy = ref(false), error = ref(''), events = ref([]), savedNote = ref('');
let timer, generation = 0, disposed = false, version = -1, seen = -1;
const steps = ['đầu thứ nhất của vạch', 'đầu thứ hai của vạch', 'phía xe tiến tới vạch', 'góc thứ nhất của cụm đèn', 'góc đối diện của cụm đèn'];
const phaseNames = { connecting: 'Đang kết nối nguồn HLS', preview: 'Kiểm tra góc camera', loading: 'Đang nạp model', running: 'Đang nhận diện', stopped: 'Đã dừng', offline: 'Mất nguồn hoặc đổi góc', error: 'Lỗi nhận diện' };
const signals = { red: 'Đỏ', green: 'Xanh', yellow: 'Vàng', unknown: 'Chưa xác định', off: 'Tắt' };
const phase = computed(() => info.value.phase);
const roi = computed(() => {
    if (points.value.length !== 5) return null;
    const [a,b] = points.value.slice(3);
    return { x: Math.min(a[0],b[0]), y: Math.min(a[1],b[1]), width: Math.abs(a[0]-b[0]), height: Math.abs(a[1]-b[1]) };
});
const jpg = s => 'data:image/jpeg;base64,' + s;
const saved = computed(() => cameras.value[camera.value]?.saved ?? null);
const savedText = computed(() => saved.value ? `Vạch đã lưu${saved.value.by ? ' bởi ' + saved.value.by : ''}${saved.value.at ? ' lúc ' + new Date(saved.value.at).toLocaleString('vi-VN') : ''}` : 'Vạch gợi ý của worker (chưa ai lưu vạch cho camera này)');
async function saveLine() {
    busy.value = true; error.value = ''; savedNote.value = '';
    try {
        const { data } = await liveRequest('/lines/'+encodeURIComponent(camera.value), 'POST', {points:points.value});
        cameras.value[camera.value] = { ...cameras.value[camera.value], points: data.points, saved: { at: data.at, by: data.by } };
        savedNote.value = 'Đã lưu. Lần sau mở camera này sẽ dùng vạch này.';
    } catch (e) { error.value = e.message; }
    finally { busy.value = false; }
}
function reference() { points.value = (cameras.value[camera.value]?.points ?? []).map(p => [...p]); drawing.value = false; }
function mark(e) {
    if (!drawing.value || phase.value !== 'preview') return;
    const b = e.currentTarget.getBoundingClientRect();
    const clamp = v => Math.max(0, Math.min(1, v));
    points.value.push([clamp((e.clientX-b.left)/b.width), clamp((e.clientY-b.top)/b.height)]);
    if (points.value.length === 5) drawing.value = false;
}
async function load() {
    try {
        const all = await liveRequest('/cameras');
        cameras.value = props.only ? Object.fromEntries(Object.entries(all).filter(([id]) => props.only.includes(id))) : all;
        const requested = props.initialCamera || new URLSearchParams(location.search).get('liveCamera');
        camera.value = Object.hasOwn(cameras.value, requested) ? requested : Object.keys(cameras.value)[0];
        reference(); error.value = '';
    } catch (e) { error.value = e.message; }
}
async function poll(k, gen) {
    if (disposed || gen !== generation) return;
    try {
        const d = await liveRequest('/'+k+'?after='+version+'&seen='+seen);
        if (disposed || gen !== generation) return;
        if (d.frame) picture.value = jpg(d.frame);
        if (d.events) events.value = d.events;
        const notice = liveNotice(d, seen);
        if (notice) emit('notice', notice);
        error.value = '';
        version = d.version; seen = d.count;
        const { frame, events: ignored, ...status } = d;
        info.value = status;
        if (['offline','stopped','error'].includes(d.phase)) { error.value = d.message; key.value = ''; return; }
    } catch (e) {
        if (disposed || gen !== generation) return;
        if ([401, 403].includes(e.status)) {
            key.value = ''; picture.value = ''; events.value = []; info.value = {phase: 'stopped'};
            emit('notice', null);
            error.value = 'Phiên không còn quyền vận hành. Vui lòng đăng nhập lại.';
            return;
        }
        error.value = e.message;
        if (e.status === 404) { key.value = ''; info.value = {phase:'stopped'}; return; }
    }
    timer = setTimeout(() => poll(k, gen), 240);
}
async function open() {
    emit('notice', null);
    busy.value = true; error.value = ''; reference(); picture.value = ''; events.value = [];
    info.value = {phase:'connecting'}; version = seen = -1;
    const gen = ++generation;
    try {
        const d = await liveRequest('', 'POST', {camera:camera.value});
        if (disposed || gen !== generation) { liveRequest('/'+d.id, 'DELETE', undefined, {keepalive:true}).catch(()=>{}); return; }
        key.value = d.id; poll(d.id, gen);
    } catch (e) { error.value = e.message; info.value = {}; }
    finally { busy.value = false; }
}
async function arm() {
    busy.value = true; error.value = '';
    try {
        await liveRequest('/'+key.value+'/arm', 'POST', {points:points.value});
        info.value = {...info.value,phase:'loading'};
    } catch(e) { error.value = e.message; }
    finally { busy.value = false; }
}
async function stop() {
    const k = key.value; if (!k) return;
    ++generation; clearTimeout(timer); busy.value = true;
    try { await liveRequest('/'+k,'DELETE',undefined,{keepalive:true}); }
    catch(e) { error.value = e.message; }
    finally { key.value = ''; busy.value = false; picture.value = ''; info.value = {phase:'stopped'}; }
}
onMounted(() => { load(); window.addEventListener('pagehide',stop); });
onBeforeUnmount(() => { disposed = true; ++generation; clearTimeout(timer); window.removeEventListener('pagehide',stop); stop(); });
</script>

<template>
    <section class="live-workbench">
        <header><div class="incident-kicker">CCTV / LIVE INFERENCE</div><h3>Nhận diện trên camera trực tiếp</h3><p>Kiểm tra vạch trên hình hiện tại rồi bật AI. Chỉ một camera dùng GPU tại một thời điểm; HLS có độ trễ từ nguồn.</p></header>
        <div class="controls"><label>Camera HLS ({{ Object.keys(cameras).length }}) <select v-model="camera" :disabled="!!key || busy" @change="reference"><option v-for="(c,id) in cameras" :key="id" :value="id">{{ c.source }} · {{ c.name }}</option></select></label>
            <button v-if="!key" :disabled="busy || !camera" @click="open">Mở CCTV trực tiếp</button><button v-else @click="stop" :disabled="busy">Dừng CCTV</button>
            <button v-if="!camera && !busy" @click="load">Thử tải danh sách</button></div>
        <p v-if="phase" role="status"><b>{{ phaseNames[phase] }}</b> <span v-if="key && info.age > 3">· Chưa có khung mới ({{ info.age }} giây)</span></p>
        <div v-if="picture" class="screen" :class="{ marking:drawing }" @click="mark">
            <img :src="picture" alt="Khung hình từ nguồn CCTV đang chọn">
            <svg v-if="phase === 'preview'" viewBox="0 0 1 1" preserveAspectRatio="none" aria-label="Vạch, phía xe và vùng đèn">
                <line v-if="points.length >= 2" :x1="points[0][0]" :y1="points[0][1]" :x2="points[1][0]" :y2="points[1][1]" stroke="#ffd65a" stroke-width="4" vector-effect="non-scaling-stroke"/>
                <circle v-for="(pt,i) in points" :key="i" :cx="pt[0]" :cy="pt[1]" r=".007" :fill="i===2?'#00dfff':'#ffd65a'"/>
                <rect v-if="roi" v-bind="roi" fill="none" stroke="#8fff9a" stroke-width="3" vector-effect="non-scaling-stroke"/>
            </svg>
        </div>
        <template v-if="key && phase === 'preview'">
            <p>Vàng: vạch dừng · Lam: phía xe tới · Khung xanh: đèn điều khiển làn. <b>{{ savedText }}.</b> Nếu camera đã xoay hoặc vạch không khớp hình, kẻ lại rồi lưu.</p>
            <div class="controls"><button @click="points=[];drawing=true">Kẻ lại 5 điểm</button><button @click="reference">{{ saved ? 'Dùng vạch đã lưu' : 'Dùng vạch gợi ý' }}</button>
                <button :disabled="busy || points.length!==5" @click="saveLine">Lưu vạch này cho camera</button>
                <button class="arm" :disabled="busy || points.length!==5 || !picture || info.age > 3" @click="arm">Xác nhận vạch và bật AI</button></div>
            <p v-if="savedNote" role="status">{{ savedNote }}</p>
            <p v-if="drawing" role="status">Điểm {{ points.length+1 }}/5: chạm vào {{ steps[points.length] }}.</p>
        </template>
        <p v-if="error" role="alert">{{ error }}</p>
        <p v-if="phase==='running'" class="readout">Đèn: {{ signals[info.signal] }} · {{ info.tracks }} xe đang bám · {{ info.processed }} khung AI · {{ info.count }} ứng viên</p>
        <div v-if="events.length" class="events"><figure v-for="e in events" :key="e.id"><img :src="jpg(e.image)" alt="Khung hình ứng viên vượt vạch"><figcaption>{{ e.vehicle }} #{{ e.track }} · {{ e.t }} s từ đầu luồng · đã lưu vào lịch sử, cần xác minh</figcaption></figure></div>
    </section>
</template>

<style scoped>
.live-workbench{padding:clamp(15px,3vw,28px);border:1px solid var(--line-hi);border-radius:16px;background:linear-gradient(128deg,#142b32,#0c151c 68%);min-width:0}
h3{font-size:clamp(20px,3vw,30px);margin:7px 0}.live-workbench p{color:var(--ink-dim);font-size:14px;line-height:1.6}
.controls{display:flex;align-items:end;gap:10px;flex-wrap:wrap}.controls label{display:grid;gap:4px;max-width:100%;font-size:13px}
select,button{background:#142830;color:var(--ink);border:1px solid var(--line-hi);border-radius:8px;min-height:40px;padding:7px 12px;max-width:100%}
button{cursor:pointer}.arm{background:#9de6cf;color:#102824;font-weight:700}button:disabled{opacity:.5;cursor:not-allowed}
.screen{position:relative;max-width:900px}.screen img{width:100%;display:block}.screen svg{position:absolute;inset:0;width:100%;height:100%;pointer-events:none}.screen.marking{cursor:crosshair}.readout{font-family:var(--mono)}
.events{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px}.events figure{margin:0}.events img{width:100%}.events figcaption{font-size:12px}p[role=alert]{color:#ffb49e}
</style>
