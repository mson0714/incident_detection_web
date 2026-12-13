<script setup>
import { onMounted, ref } from 'vue';
import HelmetConsole from './HelmetConsole.vue';
import RedlightConsole from './RedlightConsole.vue';
import RedlightNotifications from './RedlightNotifications.vue';

// "Phân tích thủ công": run the model on a recorded clip (Red Light) or a still image (Helmet).
// Reached from the model page and from "Phân tích Red Light / No Helmet" in the review queue (?clip=1).
const props = defineProps({ typeId: { type: String, required: true }, canOperate: Boolean });
const root = ref(null);
const notifications = ref(null);

onMounted(() => {
    if (new URLSearchParams(window.location.search).get('clip') === '1') root.value?.scrollIntoView({ block: 'start' });
});
</script>

<template>
    <section v-if="typeId === 'redlight' || typeId === 'helmet'" ref="root" class="manual" aria-labelledby="manual-title">
        <header>
            <span class="incident-kicker">PHÂN TÍCH THỦ CÔNG</span>
            <h3 id="manual-title">{{ typeId === 'redlight' ? 'Chạy model trên clip đã ghi' : 'Chạy model trên ảnh' }}</h3>
            <p>{{ typeId === 'redlight'
                ? 'Dùng khi cần xem lại một đoạn video đã ghi đúng góc camera đã hiệu chỉnh. Ứng viên đèn đỏ được lưu vào lịch sử sự kiện để xác minh.'
                : 'Ngoài camera trực tiếp, có thể chạy model trên một ảnh tĩnh. Khi đăng nhập, ứng viên không đội mũ được lưu vào lịch sử sự kiện để xác minh.' }}</p>
        </header>
        <template v-if="typeId === 'redlight'">
            <p v-if="!canOperate" class="manual-note">Cần đăng nhập vận hành để gửi clip. <a href="/van-hanh/canh-bao">Đăng nhập →</a></p>
            <template v-else>
                <RedlightNotifications ref="notifications" />
                <RedlightConsole @notice="notifications?.show('clip', $event)" />
            </template>
        </template>
        <HelmetConsole v-else :can-operate="canOperate" />
    </section>
</template>

<style scoped>
.manual { display: grid; gap: 14px; }
.manual header h3 { margin: 8px 0 4px; font: 600 20px/1.3 var(--font); }
.manual header p, .manual-note { margin: 0; color: var(--ink-dim); font-size: 13.5px; line-height: 1.7; }
.manual-note a { color: var(--ember, #ff9d4a); }
</style>
