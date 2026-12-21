<script setup>
import { computed, ref, watch } from 'vue';
import { beep } from '../lib/alertSound';
import { formatDate } from '../lib/monitoring';
import AlertPopupCard from './AlertPopupCard.vue';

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
const seenError = 'Không lưu được trạng thái "Đã xem". Hãy thử lại.';
const note = computed(() => `${sourceNames[current.value?.source_kind] ?? current.value?.source_kind}. Mô hình chỉ báo nghi vấn, cần người xem lại trước khi xác nhận.`);

function csrfHeaders() {
    const cookie = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='));
    return cookie ? { 'X-XSRF-TOKEN': decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) } : {};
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
    <AlertPopupCard v-if="current" :kicker="kind.kicker" :title="kind.title" :note="note" :more="more" :error="failed ? seenError : ''">
        <template #body>
            Camera <b>{{ current.camera }}</b> · {{ current.source_kind === 'live' ? 'sau' : 'giây' }} {{ (current.video_time_ms / 1000).toLocaleString('vi-VN', { maximumFractionDigits: 1 }) }} {{ current.source_kind === 'live' ? 'giây theo dõi' : 'trong video' }} ·
            {{ kind.score }} {{ Math.round(current.vehicle_confidence * 100) }}% · {{ formatDate(current.created_at) }}
        </template>
        <button class="alert-popup-primary" :disabled="busy" autofocus @click="markSeen">Đã xem</button>
        <a :href="`/van-hanh/canh-bao/${current.id}`">Mở hồ sơ xác minh →</a>
    </AlertPopupCard>
</template>
