<script setup>
import { computed, ref } from 'vue';
import { accidentClips, alarmPhase, formatSeconds } from '../lib/accidentDemo';
import { beep } from '../lib/alertSound';
import { captureFrame, newRunId, saveSampleEvent } from '../lib/sampleEvents';
import AlertPopupCard from './AlertPopupCard.vue';

// Signed-in operators: a replayed alarm is saved as a "Clip mẫu" event (history, review, Telegram) and the dashboard popup raises it.
const props = defineProps({ canOperate: Boolean });
const selectedId = ref(accidentClips[0].id);
let runId = newRunId();
const selected = computed(() => accidentClips.find((clip) => clip.id === selectedId.value) ?? accidentClips[0]);
const player = ref(null);
const now = ref(0);
const popup = ref(null);
const seen = ref(new Set());
const accidentCount = accidentClips.filter((clip) => clip.expected === 'accident').length;

function choose(clip) {
    selectedId.value = clip.id;
    runId = newRunId();
    now.value = 0;
    popup.value = null;
    seen.value = new Set();
}
function onTime() {
    const video = player.value;
    if (!video) return;
    if (video.currentTime < now.value - 1) seen.value = new Set();
    now.value = video.currentTime;
    selected.value.alarms.forEach((alarm, index) => {
        if (now.value >= alarm.t && now.value < alarm.t + 3 && !seen.value.has(index)) {
            seen.value.add(index);
            raise(alarm, index);
        }
    });
}
async function raise(alarm, index) {
    if (props.canOperate) {
        const [x1, y1, x2, y2] = alarm.box;
        const frame = captureFrame(player.value, alarm.box, selected.value.width, 'TAI NẠN');
        try {
            await saveSampleEvent('accident', {
                clip: selected.value.id, run: runId, alarm_index: index, t: alarm.t, first_hit: alarm.firstHit, score: alarm.score,
                bbox: { x1, y1, x2, y2 },
            }, await frame);
            return;
        } catch { /* not saved: fall back to the local popup so the demo still shows the alarm */ }
    }
    popup.value = { alarm, index };
    beep();
}
function seek(seconds) {
    if (!player.value) return;
    seen.value = new Set();
    const video = player.value;
    const target = Math.max(0, seconds);
    video.currentTime = target;
    video.play().catch(() => {});
    // A server without HTTP Range support (php artisan serve) cannot seek: replay from the start instead.
    setTimeout(() => { if (Math.abs(video.currentTime - target) > 2) video.currentTime = 0; }, 500);
}
const boxes = computed(() => selected.value.alarms.flatMap((alarm, index) => {
    const phase = alarmPhase(alarm, now.value);
    if (!phase) return [];
    const [x1, y1, x2, y2] = alarm.box;
    const { width, height } = selected.value;
    return [{ index, phase, style: { left: `${(x1 / width) * 100}%`, top: `${(y1 / height) * 100}%`, width: `${((x2 - x1) / width) * 100}%`, height: `${((y2 - y1) / height) * 100}%` } }];
}));
const verdict = computed(() => {
    const clip = selected.value;
    if (clip.expected === 'normal') return clip.alarms.length ? 'Báo nhầm (đã biết)' : 'Đúng · không báo động';
    return clip.alarms.length ? 'Đúng · có báo động' : 'Bỏ sót';
});
</script>

<template>
    <section class="helmet-videos accident-videos" aria-labelledby="accident-video-title">
        <header class="video-head">
            <div><span class="incident-kicker">VIDEO TEST / KẾT QUẢ MODEL</span><h3 id="accident-video-title">Phát hiện tai nạn trên video test</h3></div>
            <span class="video-count">{{ String(accidentClips.length).padStart(2, '0') }} CLIP · {{ accidentCount }} TAI NẠN / {{ accidentClips.length - accidentCount }} BÌNH THƯỜNG</span>
        </header>
        <p class="video-intro">Video test của nhóm được chạy qua model <b>X3D-S tile scan</b> (<code>x3d_tiles_best.pt</code>) với cùng luật cảnh báo như trên camera. Khung hiện đúng thời điểm model xác nhận tai nạn. <template v-if="canOperate">Mỗi lần model báo động, sự kiện được lưu vào lịch sử (nguồn <b>Clip mẫu</b>), gửi Telegram và hiện popup cảnh báo để xác minh, giống một camera.</template><template v-else>Đăng nhập vận hành để mỗi lần báo động được lưu vào lịch sử, gửi Telegram và xác minh như camera.</template> Muốn chạy model trên camera trực tiếp, dùng khung Camera giám sát phía trên.</p>

        <div class="video-stage">
            <div class="video-player">
                <div class="accident-frame" :style="{ aspectRatio: `${selected.width} / ${selected.height}` }">
                    <video :key="selected.id" ref="player" controls playsinline preload="metadata" :poster="selected.poster" @timeupdate="onTime" @seeked="onTime">
                        <source :src="selected.src" type="video/mp4">
                        Trình duyệt không hỗ trợ phát video MP4.
                    </video>
                    <span v-for="box in boxes" :key="box.index" class="accident-box" :class="box.phase" :style="box.style">
                        <b>{{ box.phase === 'alarm' ? 'TAI NẠN' : 'ĐANG XÁC MINH' }}</b>
                    </span>
                </div>
                <span class="scenario-badge" :class="selected.expected === 'accident' ? 'event' : 'normal'">{{ selected.expected === 'accident' ? 'Có sự kiện để model detect' : 'Giao thông bình thường' }}</span>
            </div>
            <aside class="video-facts">
                <span class="video-index">VIDEO TEST / {{ selected.id.toUpperCase() }}</span>
                <h4>{{ selected.title }}</h4>
                <p>{{ formatSeconds(selected.duration) }} giây · {{ selected.width }}×{{ selected.height }} · {{ Math.round(selected.fps) }} FPS</p>
                <dl>
                    <div><dt>Nhãn thực tế</dt><dd>{{ selected.expected === 'accident' ? 'Có tai nạn' : 'Không tai nạn' }}</dd></div>
                    <div><dt>Model báo động</dt><dd :class="selected.alarms.length ? 'event' : 'normal'">{{ selected.alarms.length }} lần</dd></div>
                    <div><dt>Đánh giá</dt><dd>{{ verdict }}</dd></div>
                </dl>
                <ul v-if="selected.alarms.length" class="accident-alarms" aria-label="Các lần model báo động">
                    <li v-for="(alarm, index) in selected.alarms" :key="index">
                        <span>Giây {{ formatSeconds(alarm.t) }} · p={{ alarm.score.toLocaleString('vi-VN', { maximumFractionDigits: 2 }) }}</span>
                        <button class="link-button" @click="seek(alarm.firstHit - 1)">Xem lại →</button>
                    </li>
                </ul>
                <p v-else class="accident-none">Model không phát hiện tai nạn nào trong clip này.</p>
                <p v-if="selected.knownFalseAlarm" class="accident-caveat">{{ selected.knownFalseAlarm }}</p>
            </aside>
        </div>

        <div class="video-picker" role="list" aria-label="Chọn video test Tai nạn">
            <button v-for="clip in accidentClips" :key="clip.id" role="listitem" :aria-pressed="selectedId === clip.id" @click="choose(clip)">
                <span class="thumb"><img :src="clip.poster" alt="" loading="lazy"><i>▶</i></span>
                <span class="pick-copy"><small>{{ clip.expected === 'accident' ? 'Có sự kiện' : clip.knownFalseAlarm ? 'Báo nhầm đã biết' : 'Đối chứng âm' }}</small><b>{{ clip.title }}</b><span>{{ formatSeconds(clip.duration) }} giây</span></span>
                <span class="pick-result" :class="clip.alarms.length ? 'event' : 'normal'"><b>{{ clip.alarms.length }}</b><small>BÁO ĐỘNG</small></span>
            </button>
        </div>
        <p class="video-note" role="note">Kết quả theo luật cảnh báo của model (ngưỡng 0,97, xác minh thêm 2 giây). Trang chỉ chiếu {{ accidentClips.length }} clip; đánh giá đầy đủ trên 13 clip test cho 7/7 clip tai nạn có báo động và 1 báo nhầm trên 6 clip bình thường. Đây là video test nhỏ, không phải phép đo độ chính xác tổng quát.</p>

        <!-- Same dialog as the live alerts (AlertPopup). Replayed results are not saved: the live worker is what writes events to the database. -->
        <AlertPopupCard v-if="popup" kicker="CẢNH BÁO · TAI NẠN GIAO THÔNG" title="Phát hiện nghi vấn tai nạn" :note="`Clip mẫu. Vượt ngưỡng 0,97 và được xác minh thêm 2 giây. Mô hình chỉ báo nghi vấn, cần người xem lại trước khi xác nhận.`">
            <template #body>
                Video test <b>{{ selected.title }}</b> · giây {{ formatSeconds(popup.alarm.t) }} trong video · độ tin cậy {{ Math.round(popup.alarm.score * 100) }}%
            </template>
            <button class="alert-popup-primary" autofocus @click="popup = null">Đã xem</button>
        </AlertPopupCard>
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
.accident-frame { position: relative; width: 100%; background: #000; }
.accident-frame video { display: block; width: 100%; height: 100%; object-fit: contain; }
.accident-box { position: absolute; z-index: 2; box-sizing: border-box; pointer-events: none; border: 2px solid var(--ember); }
.accident-box b { position: absolute; left: -2px; bottom: 100%; padding: 2px 7px; background: var(--ember); color: #0b1118; font: 700 11px var(--mono); letter-spacing: .06em; white-space: nowrap; }
.accident-box.alarm { border: 3px solid var(--red); box-shadow: 0 0 0 2px rgba(255, 117, 111, .25); }
.accident-box.alarm b { background: var(--red); }
.accident-alarms { display: grid; gap: 8px; margin: 14px 0 0; padding: 0; list-style: none; }
.accident-alarms li { display: flex; align-items: center; justify-content: space-between; gap: 10px; font-size: 12.5px; color: var(--ink-dim); }
.accident-alarms .link-button { padding: 0; }
.video-facts .accident-caveat { margin: 14px 0 0; padding: 10px 12px; border-left: 3px solid var(--ember); border-radius: 4px; background: color-mix(in srgb, var(--ember) 10%, transparent); color: var(--ink-dim); font-size: 12px; line-height: 1.6; }
.accident-none { margin: 14px 0 0; color: var(--muted); font-size: 12.5px; line-height: 1.6; }
</style>
