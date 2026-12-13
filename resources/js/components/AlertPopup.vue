<script setup>
import { computed, ref, watch } from 'vue';
import { formatDate } from '../lib/monitoring';

// Accident and flood alerts: shown on top of every page and kept until an operator marks them seen.
const props = defineProps({ alerts: { type: Array, default: () => [] } });
const emit = defineEmits(['seen']);

const busy = ref(false);
const failed = ref(false);
const current = computed(() => props.alerts[0] ?? null);
const more = computed(() => Math.max(0, props.alerts.length - 1));
const sourceNames = { sample: 'Clip mẫu', upload: 'Clip tải lên', live: 'Camera trực tiếp' };
const kinds = {
    traffic_accident: { feed: 'accident', kicker: 'CẢNH BÁO · TAI NẠN GIAO THÔNG', title: 'Phát hiện nghi vấn tai nạn', score: 'độ tin cậy' },
    flood: { feed: 'flood', kicker: 'CẢNH BÁO · NGẬP LỤT', title: 'Phát hiện nghi vấn ngập', score: 'P(ngập) cao nhất' },
};
const kind = computed(() => kinds[current.value?.event_type] ?? kinds.traffic_accident);

function csrfHeaders() {
    const cookie = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='));
    return cookie ? { 'X-XSRF-TOKEN': decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) } : {};
}

// A short two-tone beep. Browsers only allow sound after the user has interacted with the page, so failure is silent.
function beep() {
    try {
        const context = new (window.AudioContext || window.webkitAudioContext)();
        [880, 660].forEach((frequency, index) => {
            const oscillator = context.createOscillator();
            const gain = context.createGain();
            oscillator.frequency.value = frequency;
            gain.gain.value = 0.08;
            oscillator.connect(gain).connect(context.destination);
            oscillator.start(context.currentTime + index * 0.25);
            oscillator.stop(context.currentTime + index * 0.25 + 0.2);
        });
        setTimeout(() => context.close(), 800);
    } catch { /* no sound */ }
}

watch(() => current.value?.id, (id, previous) => { if (id && id !== previous) beep(); });

async function markSeen() {
    if (!current.value || busy.value) return;
    busy.value = true;
    failed.value = false;
    try {
        const response = await fetch(`/api/v1/${kind.value.feed}/events/${current.value.id}/seen`, {
            method: 'POST', headers: { Accept: 'application/json', ...csrfHeaders() },
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        emit('seen', current.value.id);
    } catch {
        failed.value = true;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div v-if="current" class="alert-popup-backdrop">
        <div class="alert-popup" role="alertdialog" aria-modal="true" aria-labelledby="alert-popup-title" aria-describedby="alert-popup-body">
            <span class="alert-popup-kicker">{{ kind.kicker }}</span>
            <h2 id="alert-popup-title">{{ kind.title }}</h2>
            <p id="alert-popup-body">
                Camera <b>{{ current.camera }}</b> · {{ current.source_kind === 'live' ? 'sau' : 'giây' }} {{ (current.video_time_ms / 1000).toLocaleString('vi-VN', { maximumFractionDigits: 1 }) }} {{ current.source_kind === 'live' ? 'giây theo dõi' : 'trong video' }} ·
                {{ kind.score }} {{ Math.round(current.vehicle_confidence * 100) }}% · {{ formatDate(current.created_at) }}
            </p>
            <p class="alert-popup-note">{{ sourceNames[current.source_kind] ?? current.source_kind }}. Mô hình chỉ báo nghi vấn, cần người xem lại trước khi xác nhận.</p>
            <p v-if="more" class="alert-popup-more">Còn {{ more }} cảnh báo chưa xem.</p>
            <p v-if="failed" class="alert-popup-error" role="alert">Không lưu được trạng thái "Đã xem". Hãy thử lại.</p>
            <div class="alert-popup-actions">
                <button class="alert-popup-primary" :disabled="busy" autofocus @click="markSeen">Đã xem</button>
                <a :href="`/van-hanh/canh-bao/${current.id}`">Mở hồ sơ xác minh →</a>
            </div>
        </div>
    </div>
</template>

<style scoped>
.alert-popup-backdrop { position: fixed; inset: 0; z-index: 100; display: grid; place-items: center; padding: 20px; background: rgba(2, 4, 10, .72); }
.alert-popup { width: min(480px, 100%); display: grid; gap: 10px; padding: 26px; border: 1px solid var(--red); border-radius: 16px; background: var(--panel); box-shadow: 0 0 0 4px rgba(255, 117, 111, .18), 0 24px 60px rgba(0, 0, 0, .6); }
.alert-popup-kicker { color: var(--red); font: 500 12px/1.4 var(--mono); letter-spacing: .12em; }
.alert-popup h2 { margin: 0; font: 600 24px/1.3 var(--font); }
.alert-popup p { margin: 0; color: var(--ink-dim); font-size: 14px; line-height: 1.7; }
.alert-popup b { color: var(--ink); }
.alert-popup-note, .alert-popup-more { color: var(--muted) !important; font-size: 12.5px !important; }
.alert-popup-error { color: var(--red) !important; }
.alert-popup-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 18px; margin-top: 8px; }
.alert-popup-actions a { color: var(--ember); font-size: 13.5px; }
.alert-popup-primary { min-height: 44px; padding: 0 22px; border: 1px solid var(--red); border-radius: 10px; background: var(--red); color: #0b1118; font-weight: 700; }
.alert-popup-primary:disabled { opacity: .6; cursor: wait; }
</style>
