<script setup>
import { computed, ref } from 'vue';

const videos = [
    {
        id: 'test1', group: 'Bộ test chính', scenario: 'Có người không đội mũ', title: 'Hai người đi xe máy: một có mũ, một không',
        context: 'Ban ngày · camera ngang tầm đầu', src: '/media/helmet-test1.mp4', poster: '/media/helmet-test1.jpg',
        duration: '4,5 giây', fps: 10, helmet: 45, noHelmet: 45, noHelmetFrames: 45, tone: 'event',
        source: '',
    },
    {
        id: 'night', group: 'Kịch bản bổ sung', scenario: 'Điều kiện khó', title: 'Giao lộ xe máy ban đêm',
        context: 'Ban đêm · góc nhìn cao', src: '/media/helmet-night-motorbikes.mp4', poster: '/media/helmet-night-motorbikes.jpg',
        duration: '14,5 giây', fps: 10, helmet: 2166, noHelmet: 11, noHelmetFrames: 10, tone: 'event',
        source: 'https://www.pexels.com/video/busy-city-intersection-with-motorbikes-at-night-36135625/',
    },
];

const selectedId = ref('test1');
const selected = computed(() => videos.find((video) => video.id === selectedId.value) ?? videos[0]);
</script>

<template>
    <section class="helmet-videos" aria-labelledby="helmet-video-title">
        <header class="video-head">
            <div><span class="incident-kicker">VIDEO TEST / KẾT QUẢ MODEL</span><h3 id="helmet-video-title">No Helmet trên video giao thông xe máy</h3></div>
            <span class="video-count">02 CLIP · 01 BAN NGÀY / 01 BAN ĐÊM</span>
        </header>
        <p class="video-intro">Clip đầu là bộ test chính: hai người đi xe máy cạnh nhau, một người đội mũ và một người không, nên model phải tách được hai trường hợp trong cùng khung hình. Clip thứ hai mở rộng sang ban đêm. Cả hai đã chạy bằng checkpoint Helmet đang tích hợp với crop chồng lấn để bắt vùng đầu nhỏ.</p>

        <div class="video-stage">
            <div class="video-player">
                <video :key="selected.id" controls playsinline preload="metadata" :poster="selected.poster">
                    <source :src="selected.src" type="video/mp4">
                    Trình duyệt không hỗ trợ phát video MP4.
                </video>
                <div class="video-legend" aria-hidden="true"><span class="helmet">HELMET</span><span class="no-helmet">NO HELMET</span></div>
                <span class="scenario-badge" :class="selected.tone">{{ selected.scenario }}</span>
            </div>
            <aside class="video-facts">
                <span class="video-index">{{ selected.group.toUpperCase() }} / {{ selected.id.toUpperCase() }}</span>
                <h4>{{ selected.title }}</h4>
                <p>{{ selected.context }} · {{ selected.duration }} · {{ selected.fps }} FPS</p>
                <dl><div><dt>helmet bbox</dt><dd>{{ selected.helmet }}</dd></div><div><dt>no_helmet bbox</dt><dd :class="selected.tone">{{ selected.noHelmet }}</dd></div><div><dt>Frame có no_helmet</dt><dd>{{ selected.noHelmetFrames }}</dd></div></dl>
                <a v-if="selected.source" :href="selected.source" target="_blank" rel="noopener">Nguồn video Pexels ↗</a>
            </aside>
        </div>

        <div class="video-picker" role="list" aria-label="Chọn video test Helmet">
            <button v-for="video in videos" :key="video.id" role="listitem" :aria-pressed="selectedId === video.id" @click="selectedId = video.id">
                <span class="thumb"><img :src="video.poster" alt="" loading="lazy"><i>▶</i></span>
                <span class="pick-copy"><small>{{ video.scenario }}</small><b>{{ video.title }}</b><span>{{ video.context }}</span></span>
                <span class="pick-result" :class="video.tone"><b>{{ video.noHelmet }}</b><small>NO_HELMET BBOX</small></span>
            </button>
        </div>
        <p class="video-note" role="note">Số lượng là tổng bbox qua các frame, không phải số người duy nhất. No Helmet hiện nhận diện vùng đầu và chưa chứng minh liên kết người–xe máy; mọi ứng viên cần người vận hành xác minh, không phải bằng chứng xử phạt.</p>
    </section>
</template>

<style scoped>
.helmet-videos { margin: 0 0 22px; padding: 20px; overflow: hidden; border: 1px solid color-mix(in srgb, var(--event) 42%, var(--line)); border-radius: 14px; background: radial-gradient(circle at 90% 0, color-mix(in srgb, var(--event) 16%, transparent), transparent 35%), #080d15; }
.video-head { display: flex; align-items: end; justify-content: space-between; gap: 18px; }.video-head h3 { margin: 6px 0 0; font-size: clamp(18px, 2vw, 24px); }.video-count { padding: 7px 10px; border: 1px solid color-mix(in srgb, var(--event) 45%, var(--line)); border-radius: 999px; color: var(--event); font: 500 10px var(--mono); letter-spacing: .08em; white-space: nowrap; }
.video-intro { max-width: 920px; margin: 12px 0 18px; color: var(--muted); font-size: 12.5px; line-height: 1.65; }.video-intro b { color: var(--ink); }
.video-stage { display: grid; grid-template-columns: minmax(0, 2.25fr) minmax(230px, .75fr); overflow: hidden; border: 1px solid var(--line-hi); border-radius: 12px; background: #05080d; }.video-player { position: relative; min-width: 0; }.video-player video { display: block; width: 100%; aspect-ratio: 16 / 9; background: #000; object-fit: contain; }.video-legend { position: absolute; top: 12px; left: 12px; display: flex; gap: 6px; pointer-events: none; }.video-legend span, .scenario-badge { padding: 5px 8px; border-radius: 4px; color: #fff; font: 600 9px var(--mono); letter-spacing: .06em; box-shadow: 0 2px 14px rgba(0,0,0,.35); }.video-legend .helmet { background: #21a952; }.video-legend .no-helmet { background: #e44a3b; }.scenario-badge { position: absolute; right: 12px; bottom: 12px; color: #07120b; background: #58db8a; pointer-events: none; }.scenario-badge.event { color: #fff; background: #e44a3b; }
.video-facts { display: flex; flex-direction: column; min-width: 0; padding: 20px; border-left: 1px solid var(--line-hi); background: linear-gradient(180deg, rgba(255,255,255,.025), transparent); }.video-index { color: var(--event); font: 500 10px var(--mono); letter-spacing: .09em; }.video-facts h4 { margin: 18px 0 6px; font-size: 20px; line-height: 1.25; }.video-facts p { margin: 0; color: var(--muted); font-size: 12px; line-height: 1.6; }.video-facts dl { display: grid; gap: 9px; margin: 22px 0; }.video-facts dl div { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding-bottom: 9px; border-bottom: 1px solid var(--line); }.video-facts dt { color: var(--muted); font-size: 11px; }.video-facts dd { margin: 0; color: var(--ink); font: 600 18px var(--mono); }.video-facts dd.normal { color: var(--good); }.video-facts dd.event { color: #ff8177; }.video-facts a { margin-top: auto; color: var(--event); font-size: 11px; }
.video-picker { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 9px; margin-top: 10px; }.video-picker button { display: grid; grid-template-columns: 86px minmax(0, 1fr) auto; align-items: center; gap: 10px; min-width: 0; padding: 8px; border: 1px solid var(--line); border-radius: 9px; background: rgba(255,255,255,.018); color: var(--ink); text-align: left; transition: border-color .2s ease, background .2s ease, transform .2s ease; }.video-picker button:hover { transform: translateY(-2px); border-color: var(--line-hi); }.video-picker button[aria-pressed="true"] { border-color: var(--event); background: color-mix(in srgb, var(--event) 9%, transparent); }.thumb { position: relative; display: block; aspect-ratio: 16 / 9; overflow: hidden; border-radius: 6px; background: #020407; }.thumb img { width: 100%; height: 100%; object-fit: cover; }.thumb i { position: absolute; inset: 0; display: grid; place-items: center; color: #fff; font-style: normal; font-size: 12px; background: rgba(0,0,0,.18); }.pick-copy { display: grid; gap: 3px; min-width: 0; }.pick-copy b { overflow: hidden; font-size: 12px; text-overflow: ellipsis; white-space: nowrap; }.pick-copy small, .pick-copy span, .pick-result small { color: var(--muted); font: 500 9px var(--mono); letter-spacing: .04em; }.pick-result { display: grid; gap: 2px; justify-items: end; }.pick-result b { color: #ff8177; font: 600 18px var(--mono); }.pick-result.normal b { color: var(--good); }.video-note { margin: 13px 0 0; color: var(--muted); font-size: 11px; line-height: 1.6; }
@media (max-width: 980px) { .video-stage { grid-template-columns: 1fr; }.video-facts { border-top: 1px solid var(--line-hi); border-left: 0; }.video-facts dl { grid-template-columns: repeat(3, 1fr); }.video-facts dl div { display: grid; }.video-facts a { margin-top: 2px; }.video-picker { grid-template-columns: 1fr; }.video-picker button { grid-template-columns: 90px minmax(0, 1fr) auto; } }
@media (max-width: 560px) { .helmet-videos { padding: 14px; }.video-head { align-items: flex-start; flex-direction: column; }.video-facts { padding: 16px; }.video-facts dl { grid-template-columns: 1fr; }.video-facts dl div { display: flex; }.video-picker button { grid-template-columns: 72px minmax(0, 1fr); }.pick-result { display: none; } }
</style>
