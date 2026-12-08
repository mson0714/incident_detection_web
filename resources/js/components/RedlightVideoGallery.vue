<script setup>
import { computed, ref } from 'vue';

const props = defineProps({ canOperate: Boolean });
const emit = defineEmits(['run-sample']);

const videos = [
    {
        id: 'normal', scenario: 'Giao thông bình thường', title: 'NCAM035 · đối chứng âm',
        context: 'Ban đêm · 124/124 khung · không tạo sự kiện',
        src: '/media/redlight-normal-ncam035.mp4', poster: '/media/redlight-normal-ncam035.jpg',
        duration: '8,27 giây', fps: 15, violations: 0, camera: 'deldot_ncam035',
        result: '0 ứng viên vượt đèn đỏ', tone: 'normal',
        sourceLabel: 'Nguồn: camera công khai DelDOT', source: 'https://deldot.gov/map/',
    },
    {
        id: 'event', scenario: 'Có sự kiện để model detect', title: 'Silva · vượt đèn đỏ',
        context: 'Ban ngày · 251/251 khung · đúng 1 ứng viên',
        src: '/media/redlight-violation-silva.mp4', poster: '/media/redlight-violation-silva.jpg',
        duration: '8,37 giây', fps: 30, violations: 1, camera: 'silva_day_through',
        result: 'Ô tô tại 1,90 giây', vehicleConfidence: '93,6%', lightConfidence: '75,5%', tone: 'event',
        sourceLabel: 'Tiago Silva · CC BY 4.0 · DOI 10.5281/zenodo.14041920',
        source: 'https://doi.org/10.5281/zenodo.14041920',
    },
];

const additionalSamples = [
    { camera: 'sdot_cmr0003', name: 'Seattle SDOT · CMR-0003', note: 'Vạch dừng trên mặt đường' },
    { camera: 'sdot_cmr0310', name: 'Seattle SDOT · CMR-0310', note: 'Mép vạch bộ hành, bị che một phần' },
    { camera: 'deldot_kcam031', name: 'DelDOT · KCAM031', note: 'Vạch dừng trên mặt đường' },
    { camera: 'deldot_kcam181', name: 'DelDOT · KCAM181', note: 'Vạch dừng trên mặt đường' },
    { camera: 'deldot_kcam184', name: 'DelDOT · KCAM184', note: 'Vạch tham chiếu ở giao lộ xa' },
    { camera: 'deldot_ncam040', name: 'DelDOT · NCAM040', note: 'Vạch tham chiếu ở giao lộ xa' },
    { camera: 'deldot_ncam077', name: 'DelDOT · NCAM077', note: 'Vạch tham chiếu ở giao lộ xa' },
    { camera: 'deldot_kcam005', name: 'DelDOT · KCAM005', note: 'Vạch dừng trên mặt đường' },
];

const selectedId = ref(videos[0].id);
const selected = computed(() => videos.find((video) => video.id === selectedId.value) ?? videos[0]);
</script>

<template>
    <section class="redlight-videos" aria-labelledby="redlight-video-title">
        <header class="video-head">
            <div><span class="incident-kicker">BỘ DEMO ĐÃ KIỂM CHỨNG / MODEL OUTPUT</span><h3 id="redlight-video-title">Hai ca Red Light để trình diễn</h3></div>
            <span class="video-count">02 CLIP · 0 / 1 SỰ KIỆN</span>
        </header>
        <p class="video-intro">Video dưới đây là output đã chạy bằng checkpoint hiện tại. Mỗi clip đã khóa đúng cấu hình camera; có thể phát ngay khi worker offline hoặc chạy lại bằng worker để demo end-to-end.</p>

        <div class="video-stage">
            <div class="video-player">
                <video :key="selected.id" controls playsinline preload="metadata" :poster="selected.poster">
                    <source :src="selected.src" type="video/mp4">
                    Trình duyệt không hỗ trợ phát video MP4.
                </video>
                <span class="scenario-badge" :class="selected.tone">{{ selected.scenario }}</span>
            </div>
            <aside class="video-facts">
                <span class="video-index">{{ selected.camera }}</span>
                <h4>{{ selected.title }}</h4>
                <p>{{ selected.context }} · {{ selected.duration }} · {{ selected.fps }} FPS</p>
                <dl>
                    <div><dt>Ứng viên</dt><dd :class="selected.tone">{{ selected.violations }}</dd></div>
                    <div><dt>Kết quả</dt><dd class="result-copy">{{ selected.result }}</dd></div>
                    <div v-if="selected.vehicleConfidence"><dt>Tin cậy xe / đèn</dt><dd class="confidence">{{ selected.vehicleConfidence }} / {{ selected.lightConfidence }}</dd></div>
                </dl>
                <button v-if="props.canOperate" @click="emit('run-sample', selected.camera)">Chạy lại clip này bằng model</button>
                <a :href="selected.source" target="_blank" rel="noopener">{{ selected.sourceLabel }} ↗</a>
            </aside>
        </div>

        <div class="video-picker" role="list" aria-label="Chọn kịch bản demo Red Light">
            <button v-for="video in videos" :key="video.id" role="listitem" :aria-pressed="selectedId === video.id" @click="selectedId = video.id">
                <span class="thumb"><img :src="video.poster" alt="" loading="lazy"><i>▶</i></span>
                <span class="pick-copy"><small>{{ video.scenario }}</small><b>{{ video.title }}</b><span>{{ video.camera }}</span></span>
                <span class="pick-result" :class="video.tone"><b>{{ video.violations }}</b><small>ỨNG VIÊN</small></span>
            </button>
        </div>
        <details class="sample-library">
            <summary>8 clip bổ sung đã đăng ký với worker <span>10 GÓC CAMERA TỔNG CỘNG</span></summary>
            <p>Hai clip phía trên đã được chốt kết quả. Tám clip dưới đây dùng để thử thêm góc camera và hiệu chỉnh; chưa được gắn nhãn kết quả nên không dùng làm benchmark.</p>
            <div class="sample-grid">
                <article v-for="item in additionalSamples" :key="item.camera">
                    <div><b>{{ item.name }}</b><code>{{ item.camera }}</code><small>{{ item.note }}</small></div>
                    <span><a :href="`/api/v1/red-light/samples/${item.camera}`" target="_blank" rel="noopener">Xem clip ↗</a><button v-if="props.canOperate" @click="emit('run-sample', item.camera)">Chạy model</button></span>
                </article>
            </div>
        </details>
        <p class="video-note" role="note">Đây là các ca demo đã chọn, không phải phép đo độ chính xác tổng quát. Ứng viên Red Light vẫn cần người vận hành kiểm tra quan hệ đèn–làn, vạch dừng và ảnh bằng chứng.</p>
    </section>
</template>

<style scoped>
.redlight-videos { margin: 0 0 22px; padding: 20px; overflow: hidden; border: 1px solid color-mix(in srgb, var(--event) 42%, var(--line)); border-radius: 14px; background: radial-gradient(circle at 92% 0, color-mix(in srgb, var(--event) 17%, transparent), transparent 34%), #080d15; }
.video-head { display: flex; align-items: end; justify-content: space-between; gap: 18px; }.video-head h3 { margin: 6px 0 0; font-size: clamp(18px, 2vw, 24px); }.video-count { padding: 7px 10px; border: 1px solid color-mix(in srgb, var(--event) 45%, var(--line)); border-radius: 999px; color: var(--event); font: 500 10px var(--mono); letter-spacing: .08em; white-space: nowrap; }
.video-intro { max-width: 900px; margin: 12px 0 18px; color: var(--muted); font-size: 12.5px; line-height: 1.65; }
.video-stage { display: grid; grid-template-columns: minmax(0, 2.2fr) minmax(250px, .8fr); overflow: hidden; border: 1px solid var(--line-hi); border-radius: 12px; background: #05080d; }.video-player { position: relative; min-width: 0; }.video-player video { display: block; width: 100%; aspect-ratio: 16 / 9; background: #000; object-fit: contain; }.scenario-badge { position: absolute; top: 12px; left: 12px; padding: 6px 9px; border-radius: 5px; color: #07120b; background: #58db8a; font: 600 9px var(--mono); letter-spacing: .06em; pointer-events: none; box-shadow: 0 2px 14px rgba(0,0,0,.35); }.scenario-badge.event { color: #fff; background: #e44a3b; }
.video-facts { display: flex; flex-direction: column; min-width: 0; padding: 20px; border-left: 1px solid var(--line-hi); background: linear-gradient(180deg, rgba(255,255,255,.025), transparent); }.video-index { color: var(--event); font: 500 10px var(--mono); letter-spacing: .09em; }.video-facts h4 { margin: 18px 0 6px; font-size: 20px; line-height: 1.25; }.video-facts p { margin: 0; color: var(--muted); font-size: 12px; line-height: 1.6; }.video-facts dl { display: grid; gap: 9px; margin: 22px 0; }.video-facts dl div { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding-bottom: 9px; border-bottom: 1px solid var(--line); }.video-facts dt { color: var(--muted); font-size: 11px; }.video-facts dd { margin: 0; color: var(--ink); font: 600 18px var(--mono); text-align: right; }.video-facts dd.normal { color: var(--good); }.video-facts dd.event { color: #ff8177; }.video-facts dd.result-copy, .video-facts dd.confidence { max-width: 160px; font-size: 11px; line-height: 1.4; }.video-facts button { min-height: 39px; margin: auto 0 10px; border: 1px solid var(--event); border-radius: 8px; background: var(--event); color: #170d0c; font-weight: 700; }.video-facts a { color: var(--event); font-size: 10.5px; line-height: 1.45; }
.video-picker { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 9px; margin-top: 10px; }.video-picker button { display: grid; grid-template-columns: 96px minmax(0, 1fr) auto; align-items: center; gap: 11px; min-width: 0; padding: 8px; border: 1px solid var(--line); border-radius: 9px; background: rgba(255,255,255,.018); color: var(--ink); text-align: left; transition: border-color .2s ease, background .2s ease, transform .2s ease; }.video-picker button:hover { transform: translateY(-2px); border-color: var(--line-hi); }.video-picker button[aria-pressed="true"] { border-color: var(--event); background: color-mix(in srgb, var(--event) 9%, transparent); }.thumb { position: relative; display: block; aspect-ratio: 16 / 9; overflow: hidden; border-radius: 6px; background: #020407; }.thumb img { width: 100%; height: 100%; object-fit: cover; }.thumb i { position: absolute; inset: 0; display: grid; place-items: center; color: #fff; font-style: normal; font-size: 12px; background: rgba(0,0,0,.18); }.pick-copy { display: grid; gap: 3px; min-width: 0; }.pick-copy b { overflow: hidden; font-size: 12px; text-overflow: ellipsis; white-space: nowrap; }.pick-copy small, .pick-copy span, .pick-result small { color: var(--muted); font: 500 9px var(--mono); letter-spacing: .04em; }.pick-result { display: grid; gap: 2px; justify-items: end; }.pick-result b { color: var(--good); font: 600 20px var(--mono); }.pick-result.event b { color: #ff8177; }.video-note { margin: 13px 0 0; color: var(--muted); font-size: 11px; line-height: 1.6; }
.sample-library { margin-top: 12px; border: 1px solid var(--line); border-radius: 10px; background: rgba(255,255,255,.015); }.sample-library summary { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 14px; color: var(--ink-dim); font-size: 12px; cursor: pointer; }.sample-library summary span { color: var(--event); font: 500 9px var(--mono); letter-spacing: .06em; }.sample-library > p { margin: 0; padding: 0 14px 12px; color: var(--muted); font-size: 11px; line-height: 1.6; }.sample-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 7px; padding: 0 10px 10px; }.sample-grid article { display: flex; align-items: center; justify-content: space-between; gap: 10px; min-width: 0; padding: 10px; border: 1px solid var(--line); border-radius: 8px; background: rgba(0,0,0,.12); }.sample-grid article > div { display: grid; gap: 3px; min-width: 0; }.sample-grid b { font-size: 11px; }.sample-grid code, .sample-grid small { overflow: hidden; color: var(--muted); font: 500 9px var(--mono); text-overflow: ellipsis; white-space: nowrap; }.sample-grid article > span { display: grid; flex: none; gap: 5px; justify-items: end; }.sample-grid a, .sample-grid button { color: var(--event); font-size: 10px; white-space: nowrap; }.sample-grid button { padding: 0; border: 0; background: none; text-decoration: underline; }
@media (max-width: 980px) { .video-stage { grid-template-columns: 1fr; }.video-facts { border-top: 1px solid var(--line-hi); border-left: 0; }.video-facts dl { grid-template-columns: repeat(3, 1fr); }.video-facts dl div { display: grid; }.video-facts button { margin-top: 2px; }.video-picker { grid-template-columns: 1fr; } }
@media (max-width: 700px) { .sample-grid { grid-template-columns: 1fr; } }
@media (max-width: 560px) { .redlight-videos { padding: 14px; }.video-head { align-items: flex-start; flex-direction: column; }.video-facts { padding: 16px; }.video-facts dl { grid-template-columns: 1fr; }.video-facts dl div { display: flex; }.video-picker button { grid-template-columns: 76px minmax(0, 1fr); }.pick-result { display: none; }.sample-library summary { align-items: flex-start; flex-direction: column; }.sample-grid article { align-items: flex-start; flex-direction: column; }.sample-grid article > span { display: flex; justify-items: start; } }
</style>
