<script setup>
import { computed, ref } from 'vue';
import { beep } from '../lib/alertSound';
import { captureFrame, newRunId, saveSampleEvent } from '../lib/sampleEvents';
import { floodClipMeta, floodClips } from '../lib/floodClips';
import AlertPopupCard from './AlertPopupCard.vue';

// Pre-computed flood model results on the demo clips (generated in the AI repo by scripts/flood/build_web_clips.py). The browser replays
// the clip with the P(flooded) curve and raises the popup at the second the k-of-n rule confirmed the flood.
// Signed-in operators: a replayed alarm is saved as a "Clip mẫu" event (history, review, Telegram) and the dashboard popup raises it.
const props = defineProps({ canOperate: Boolean });
const selectedId = ref(floodClips[0]?.id);
let runId = newRunId();
const selected = computed(() => floodClips.find((clip) => clip.id === selectedId.value) ?? floodClips[0]);
const player = ref(null);
const now = ref(0);
const popup = ref(null);
const shown = ref(new Set());

const W = 600;
const H = 120;
const pct = (p) => `${Math.round(p * 100)}%`;
const sec = (t) => Number(t).toLocaleString('vi-VN', { maximumFractionDigits: 1 });
const x = (t) => (t / selected.value.duration) * W;
const y = (p) => H - p * H;
const curve = computed(() => selected.value.timeline.map(([t, p]) => `${x(t).toFixed(1)},${y(p).toFixed(1)}`).join(' '));
const current = computed(() => {
    const rows = selected.value.timeline.filter(([t]) => t <= now.value + 0.01);
    return rows.length ? rows[rows.length - 1][1] : null;
});
const raised = computed(() => selected.value.alarms.some((alarm) => now.value >= alarm.t && (alarm.end == null || now.value < alarm.end)));
const range = computed(() => { const ps = selected.value.timeline.map(([, p]) => p); return `${pct(Math.min(...ps))}–${pct(Math.max(...ps))}`; });
const verdict = computed(() => (selected.value.alarms.length ? 'Đúng · có báo ngập' : 'Bỏ sót'));

function choose(clip) {
    selectedId.value = clip.id;
    runId = newRunId();
    now.value = 0;
    popup.value = null;
    shown.value = new Set();
}
function onTime() {
    const video = player.value;
    if (!video) return;
    if (video.currentTime < now.value - 1) shown.value = new Set();
    now.value = video.currentTime;
    selected.value.alarms.forEach((alarm, index) => {
        if (now.value >= alarm.t && now.value < alarm.t + 3 && !shown.value.has(index)) {
            shown.value.add(index);
            raise(alarm, index);
        }
    });
}
async function raise(alarm, index) {
    if (props.canOperate) {
        const frame = captureFrame(player.value);
        try {
            await saveSampleEvent('flood', {
                clip: selected.value.id, run: runId, alarm_index: index, t: alarm.t, first_hit: alarm.firstHit, score: alarm.score,
                rule: { threshold: floodClipMeta.threshold, open_k: floodClipMeta.open_k, open_n: floodClipMeta.open_n, every_sec: floodClipMeta.every, model: floodClipMeta.model },
            }, await frame);
            return;
        } catch { /* not saved: fall back to the local popup so the demo still shows the alarm */ }
    }
    popup.value = alarm;
    beep();
    player.value?.pause();
}
function seek(seconds) {
    const video = player.value;
    if (!video) return;
    shown.value = new Set();
    const target = Math.max(0, seconds);
    video.currentTime = target;
    video.play().catch(() => {});
    // php artisan serve has no HTTP Range support, so seeking may fail: replay from the start instead.
    setTimeout(() => { if (Math.abs(video.currentTime - target) > 2) video.currentTime = 0; }, 500);
}
</script>

<template>
    <section v-if="selected" class="flood-videos" aria-labelledby="flood-video-title">
        <header class="video-head">
            <div><span class="incident-kicker">VIDEO TEST / KẾT QUẢ MODEL</span><h3 id="flood-video-title">Phát hiện ngập trên video test</h3></div>
            <span class="video-count">{{ String(floodClips.length).padStart(2, '0') }} CLIP NGẬP</span>
        </header>
        <p class="video-intro">Camera phía trên đang khô nên model xác nhận <b>không ngập</b>. Để xem lúc có ngập, các video dưới đây đã được chạy qua cùng model và cùng luật với camera: ngưỡng {{ pct(floodClipMeta.threshold) }}, {{ floodClipMeta.open_k }}/{{ floodClipMeta.open_n }} lần chấm liên tiếp. Vì clip chỉ dài 24–30 giây nên model chấm mỗi {{ sec(floodClipMeta.every) }} giây thay vì 10 giây. <template v-if="canOperate">Mỗi lần model báo ngập, sự kiện được lưu vào lịch sử (nguồn <b>Clip mẫu</b>), gửi Telegram và hiện popup cảnh báo để xác minh.</template><template v-else>Đăng nhập vận hành để mỗi lần báo ngập được lưu vào lịch sử, gửi Telegram và xác minh như camera.</template></p>

        <div class="video-stage">
            <div class="video-player">
                <video :key="selected.id" ref="player" controls playsinline preload="metadata" :poster="selected.poster" :style="{ aspectRatio: `${selected.width} / ${selected.height}` }" @timeupdate="onTime" @seeked="onTime">
                    <source :src="selected.src" type="video/mp4">
                    Trình duyệt không hỗ trợ phát video MP4.
                </video>
                <span class="flood-badge" :class="{ on: raised }">{{ raised ? 'ĐANG BÁO NGẬP' : current == null ? 'CHƯA CHẤM' : `P(ngập) ${pct(current)}` }}</span>
            </div>
            <aside class="video-facts">
                <span class="video-index">VIDEO TEST / {{ selected.file }}</span>
                <p>{{ sec(selected.duration) }} giây · {{ selected.width }}×{{ selected.height }} · {{ Math.round(selected.fps) }} FPS</p>
                <dl>
                    <div><dt>Nhãn thực tế</dt><dd>Có ngập</dd></div>
                    <div><dt>Model báo ngập</dt><dd :class="selected.alarms.length ? 'event' : 'miss'">{{ selected.alarms.length }} lần</dd></div>
                    <div><dt>Đánh giá</dt><dd>{{ verdict }}</dd></div>
                </dl>
                <ul v-if="selected.alarms.length" class="flood-alarms" aria-label="Các lần model báo ngập">
                    <li v-for="(alarm, index) in selected.alarms" :key="index">
                        <span>Giây {{ sec(alarm.t) }} · P cao nhất {{ pct(alarm.score) }} (khung ngập đầu: giây {{ sec(alarm.firstHit) }})</span>
                        <button class="link-button" @click="seek(alarm.firstHit - 1)">Xem lại →</button>
                    </li>
                </ul>
                <p v-else class="flood-none">P(ngập) dao động {{ range }} nên chưa lần nào đủ {{ floodClipMeta.open_k }}/{{ floodClipMeta.open_n }} lần chấm vượt ngưỡng. Đây là giới hạn của CLIP zero-shot.</p>
            </aside>
        </div>

        <figure class="flood-chart">
            <svg :viewBox="`0 0 ${W} ${H}`" preserveAspectRatio="none" role="img" :aria-label="`P(ngập) theo thời gian, ngưỡng ${pct(floodClipMeta.threshold)}`">
                <rect v-for="(alarm, index) in selected.alarms" :key="index" :x="x(alarm.t)" y="0" :width="x(alarm.end ?? selected.duration) - x(alarm.t)" :height="H" class="alarm-band" />
                <line x1="0" :x2="W" :y1="y(floodClipMeta.threshold)" :y2="y(floodClipMeta.threshold)" class="threshold" />
                <polyline :points="curve" class="curve" />
                <line :x1="x(now)" :x2="x(now)" y1="0" :y2="H" class="playhead" />
            </svg>
            <figcaption>P(ngập) mỗi giây của clip · nét đứt là ngưỡng {{ pct(floodClipMeta.threshold) }} · vùng tô là lúc model đang báo ngập · vạch dọc là vị trí đang phát</figcaption>
        </figure>

        <div class="video-picker" role="list" aria-label="Chọn video test Ngập lụt">
            <button v-for="clip in floodClips" :key="clip.id" role="listitem" :aria-pressed="selectedId === clip.id" @click="choose(clip)">
                <span class="thumb"><img :src="clip.poster" alt="" loading="lazy"><i>▶</i></span>
                <span class="pick-copy"><b>{{ clip.file }}</b><span>{{ sec(clip.duration) }} giây</span></span>
                <span class="pick-result" :class="clip.alarms.length ? 'event' : 'miss'"><b>{{ clip.alarms.length }}</b><small>BÁO NGẬP</small></span>
            </button>
        </div>
        <p class="video-note" role="note">Model {{ floodClipMeta.model }} chấm từng giây của clip; luật báo ngập giống camera trực tiếp. Hai clip giữ nguyên watermark của nguồn video.</p>

        <!-- Same dialog as the live alerts (AlertPopup). Replayed results are not saved: the live worker is what writes events to the database. -->
        <AlertPopupCard v-if="popup" kicker="CẢNH BÁO · NGẬP LỤT" title="Phát hiện nghi vấn ngập" :note="`Clip mẫu. ${floodClipMeta.open_k}/${floodClipMeta.open_n} lần chấm liên tiếp vượt ${pct(floodClipMeta.threshold)}. Mô hình chỉ báo nghi vấn, cần người xem lại trước khi xác nhận.`">
            <template #body>
                Video test <b>{{ selected.file }}</b> · giây {{ sec(popup.t) }} trong video · P(ngập) cao nhất {{ pct(popup.score) }}
            </template>
            <button class="alert-popup-primary" autofocus @click="popup = null; player?.play()">Đã xem</button>
        </AlertPopupCard>
    </section>
</template>

<style scoped>
.flood-videos { display: grid; gap: 12px; padding: 20px; border: 1px solid color-mix(in srgb, var(--event) 42%, var(--line)); border-radius: 14px; background: radial-gradient(circle at 90% 0, color-mix(in srgb, var(--event) 16%, transparent), transparent 35%), #080d15; }
.incident-kicker { color: var(--event); font: 500 12px/1.4 var(--mono); letter-spacing: .12em; }
.video-head { display: flex; align-items: end; justify-content: space-between; gap: 18px; }
.video-head h3 { margin: 6px 0 0; font-size: clamp(18px, 2vw, 24px); }
.video-count { padding: 7px 10px; border: 1px solid color-mix(in srgb, var(--event) 45%, var(--line)); border-radius: 999px; color: var(--event); font: 500 10px var(--mono); letter-spacing: .08em; white-space: nowrap; }
.video-intro { max-width: 920px; margin: 0; color: var(--muted); font-size: 12.5px; line-height: 1.65; }
.video-intro b { color: var(--ink); }
.video-stage { display: grid; grid-template-columns: minmax(0, 2fr) minmax(230px, 1fr); overflow: hidden; border: 1px solid var(--line-hi); border-radius: 12px; background: #05080d; }
.video-player { position: relative; min-width: 0; }
.video-player video { display: block; width: 100%; background: #000; object-fit: contain; }
.flood-badge { position: absolute; top: 12px; left: 12px; padding: 5px 9px; border-radius: 4px; background: rgba(5, 8, 13, .8); color: var(--ink); font: 600 11px var(--mono); letter-spacing: .06em; pointer-events: none; }
.flood-badge.on { background: #75b9f3; color: #06121f; }
.video-facts { display: flex; flex-direction: column; gap: 6px; min-width: 0; padding: 20px; border-left: 1px solid var(--line-hi); }
.video-index { color: var(--event); font: 500 10px var(--mono); letter-spacing: .06em; overflow-wrap: anywhere; }
.video-facts p { margin: 0; color: var(--muted); font-size: 12px; line-height: 1.6; }
.video-facts dl { display: grid; gap: 9px; margin: 14px 0; }
.video-facts dl div { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding-bottom: 9px; border-bottom: 1px solid var(--line); }
.video-facts dt { color: var(--muted); font-size: 11px; }
.video-facts dd { margin: 0; color: var(--ink); font: 600 16px var(--mono); }
.video-facts dd.event { color: #75b9f3; }
.video-facts dd.miss { color: #f4c175; }
.flood-alarms { display: grid; gap: 8px; margin: 0; padding: 0; list-style: none; }
.flood-alarms li { display: grid; gap: 4px; font-size: 12.5px; color: var(--ink-dim); }
.flood-alarms .link-button { justify-self: start; padding: 0; border: 0; background: none; color: var(--event); font-weight: 600; }
.flood-none { color: var(--ink-dim) !important; font-size: 12.5px !important; }
.flood-chart { margin: 0; display: grid; gap: 6px; }
.flood-chart svg { width: 100%; height: 120px; border: 1px solid var(--line); border-radius: 8px; background: #0e1822; }
.flood-chart figcaption { color: var(--muted); font-size: 11.5px; }
.curve { fill: none; stroke: #75b9f3; stroke-width: 2; vector-effect: non-scaling-stroke; }
.threshold { stroke: #f4c175; stroke-dasharray: 6 5; stroke-width: 1; vector-effect: non-scaling-stroke; }
.playhead { stroke: var(--ink); stroke-width: 1; vector-effect: non-scaling-stroke; }
.alarm-band { fill: rgba(117, 185, 243, .16); }
.video-picker { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 9px; }
.video-picker button { display: grid; grid-template-columns: 86px minmax(0, 1fr) auto; align-items: center; gap: 10px; min-width: 0; padding: 8px; border: 1px solid var(--line); border-radius: 9px; background: rgba(255,255,255,.018); color: var(--ink); text-align: left; }
.video-picker button[aria-pressed="true"] { border-color: var(--event); background: color-mix(in srgb, var(--event) 9%, transparent); }
.thumb { position: relative; display: block; aspect-ratio: 4 / 3; overflow: hidden; border-radius: 6px; background: #020407; }
.thumb img { width: 100%; height: 100%; object-fit: cover; }
.thumb i { position: absolute; inset: 0; display: grid; place-items: center; color: #fff; font-style: normal; font-size: 12px; background: rgba(0,0,0,.18); }
.pick-copy { display: grid; gap: 3px; min-width: 0; }
.pick-copy b { overflow: hidden; font-size: 12px; text-overflow: ellipsis; white-space: nowrap; }
.pick-copy span, .pick-result small { color: var(--muted); font: 500 9px var(--mono); }
.pick-result { display: grid; gap: 2px; justify-items: end; }
.pick-result b { color: #75b9f3; font: 600 18px var(--mono); }
.pick-result.miss b { color: #f4c175; }
.video-note { margin: 0; color: var(--muted); font-size: 11px; line-height: 1.6; }
@media (max-width: 980px) { .video-stage { grid-template-columns: 1fr; } .video-facts { border-top: 1px solid var(--line-hi); border-left: 0; } .video-picker { grid-template-columns: 1fr; } }
</style>
