<script setup>
import { computed } from 'vue';
import { eventTypes } from '../lib/monitoring';
import { incidentProfiles } from '../lib/incidentDetails';
import RedlightVideoGallery from './RedlightVideoGallery.vue';
import HelmetVideoGallery from './HelmetVideoGallery.vue';
import AccidentVideoGallery from './AccidentVideoGallery.vue';
import MonitoredCameras from './MonitoredCameras.vue';
import ManualAnalysis from './ManualAnalysis.vue';
import FloodSampleGallery from './FloodSampleGallery.vue';
import FloodVideoGallery from './FloodVideoGallery.vue';

const props = defineProps({ typeId: { type: String, required: true }, canOperate: Boolean });
defineEmits(['back', 'open-type']);
const type = computed(() => eventTypes.find((item) => item.id === props.typeId));
const profile = computed(() => incidentProfiles[props.typeId]);
const popup = computed(() => type.value.alert === 'popup');
const policyText = computed(() => (popup.value
    ? 'Sự kiện được phát hiện sẽ hiện popup trên bảng điều khiển và giữ đến khi bấm "Đã xem".'
    : 'Sự kiện chỉ được ghi vào lịch sử kèm bằng chứng để xác minh sau, không hiện popup.'));
// Event type stored in the review queue (/van-hanh/canh-bao).
const historyType = computed(() => ({ accident: 'traffic_accident', helmet: 'no_helmet', redlight: 'red_light_violation', flood: 'flood' })[props.typeId] ?? null);
const demoLabel = computed(() => ({ redlight: 'Camera trực tiếp · clip · video test', helmet: 'Camera trực tiếp · ảnh · video test', accident: 'Camera trực tiếp · video test', flood: 'Camera trực tiếp · video test' })[props.typeId] ?? 'Demo giao diện · chưa kết nối suy luận');

</script>

<template>
    <div class="incident-page" :style="{ '--event': type.color }">
        <div class="incident-breadcrumb"><button @click="$emit('back')">← Tổng quan</button><span>/</span><span>Chi tiết cảnh báo</span><span>/</span><strong>{{ type.short }}</strong></div>
        <header class="incident-hero"><div><span class="incident-kicker">{{ profile.code }} / GIÁM SÁT</span><h2>{{ type.description }}<span>.</span></h2><p>{{ profile.intro }}</p></div><div class="hero-model"><i></i><span>{{ type.model }}<small>{{ demoLabel }}</small></span></div></header>
        <nav class="incident-type-tabs" aria-label="Nhóm cảnh báo"><button v-for="item in eventTypes" :key="item.id" :aria-current="item.id === typeId ? 'page' : undefined" :style="{ '--type-color': item.color }" @click="$emit('open-type', item.id)"><i></i>{{ item.short }}</button></nav>
        <p class="incident-policy" :class="{ popup }"><b>{{ popup ? 'POPUP CẢNH BÁO' : 'CHỈ LƯU LỊCH SỬ' }}</b>{{ policyText }}<a v-if="historyType" class="incident-history" :href="`/van-hanh/canh-bao?type=${historyType}`">Lịch sử {{ type.short }}{{ canOperate ? '' : ' (cần đăng nhập)' }} →</a></p>
        <MonitoredCameras :type-id="typeId" :can-operate="canOperate" />
        <ManualAnalysis :type-id="typeId" :can-operate="canOperate" />
        <RedlightVideoGallery v-if="typeId === 'redlight'" />
        <HelmetVideoGallery v-else-if="typeId === 'helmet'" />
        <AccidentVideoGallery v-else-if="typeId === 'accident'" :can-operate="canOperate" />
        <template v-else-if="typeId === 'flood'"><FloodVideoGallery :can-operate="canOperate" /><FloodSampleGallery /></template>
    </div>
</template>

<style scoped>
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

.incident-policy { display: flex; flex-wrap: wrap; align-items: baseline; gap: 12px; margin: 0; padding: 12px 16px; border: 1px solid var(--line); border-radius: 12px; background: rgba(230, 237, 246, .03); color: var(--ink-dim); font-size: 13.5px; line-height: 1.7; }
.incident-policy b { color: var(--muted); font: 500 12px var(--mono); letter-spacing: .1em; }
.incident-policy.popup { border-color: color-mix(in srgb, var(--event) 45%, transparent); }
.incident-policy.popup b { color: var(--event); }
.incident-history { margin-left: auto; color: var(--event); font-weight: 600; white-space: nowrap; }

.incident-run { display: grid; gap: 18px; }
.run-grid { display: grid; grid-template-columns: minmax(0, 1.3fr) minmax(280px, 1fr); gap: 18px; align-items: start; }
.run-grid > div { min-width: 0; }
.run-side { display: grid; gap: 12px; padding: 20px; border: 1px solid var(--line); border-radius: var(--r); background: linear-gradient(180deg, rgba(17, 26, 43, .78), rgba(10, 16, 28, .92)); }
.run-side h3 { margin: 0; font: 600 17px/1.4 var(--font); }
.run-side p { margin: 0; color: var(--ink-dim); font-size: 13.5px; line-height: 1.75; }
.run-button { min-height: 44px; padding: 0 18px; border: 1px solid var(--event); border-radius: 10px; background: var(--event); color: var(--accent-ink); font-weight: 700; }
.run-button:disabled { cursor: wait; opacity: .6; }
.run-result { display: grid; gap: 12px; padding: 14px 16px; border: 1px solid color-mix(in srgb, var(--event) 45%, transparent); border-radius: 12px; background: color-mix(in srgb, var(--event) 8%, transparent); }
.run-result header { display: flex; justify-content: space-between; gap: 10px; }
.run-result header span { color: var(--ember); font: 500 12.5px var(--mono); }
.run-result dl { display: grid; gap: 10px; margin: 0; }
.run-result dl > div { display: flex; justify-content: space-between; gap: 14px; font-size: 13px; }
.run-result dt { color: var(--muted); }
.run-result dd { margin: 0; text-align: right; overflow-wrap: anywhere; }
.run-result .link-button { justify-self: start; padding: 0; }

.incident-popup-backdrop { position: fixed; inset: 0; z-index: 50; display: grid; place-items: center; padding: 20px; background: rgba(2, 4, 10, .7); }
.incident-popup { width: min(440px, 100%); display: grid; gap: 10px; padding: 24px; border: 1px solid var(--event); border-radius: 16px; background: var(--panel); box-shadow: 0 0 0 4px color-mix(in srgb, var(--event) 18%, transparent), 0 24px 60px rgba(0, 0, 0, .6); }
.incident-popup h3 { margin: 0; font: 600 22px/1.3 var(--font); }
.incident-popup p { margin: 0; color: var(--ink-dim); font-size: 14px; }
.incident-popup .popup-note { color: var(--muted); font-size: 12.5px; }
.popup-actions { display: flex; align-items: center; gap: 16px; margin-top: 8px; }

@keyframes incident-in { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: translateY(0); } }
@media (prefers-reduced-motion: reduce) { .incident-page { animation: none; } }
@media (max-width: 1150px) { .run-grid { grid-template-columns: minmax(0, 1fr); } .incident-type-tabs button { padding: 0 12px; } }
@media (max-width: 600px) {
  .incident-hero { flex-direction: column; align-items: flex-start; gap: 16px; }
  .incident-type-tabs { grid-template-columns: 1fr 1fr; }
}
</style>
