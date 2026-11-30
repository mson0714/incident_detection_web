<script setup>
import { ref } from 'vue';

// Keep live and clip results independently dismissible, including simultaneous arrivals.
const notices = ref({});
function show(channel, notice) {
    if (!notice) { delete notices.value[channel]; return; }
    const pending = channel === 'live' ? notices.value.live?.count ?? 0 : 0;
    notices.value[channel] = { ...notice, count: notice.count + pending };
}
defineExpose({ show });
const vehicles = { car: 'Ô tô', motorcycle: 'Xe máy', truck: 'Xe tải', bus: 'Xe buýt', bicycle: 'Xe đạp' };
</script>

<template>
    <Teleport to="body">
        <aside v-if="Object.keys(notices).length" class="redlight-notifications" aria-label="Thông báo vượt đèn đỏ">
            <article v-for="(notice, channel) in notices" :key="channel">
                <div role="alert" aria-atomic="true">
                    <small>{{ notice.source }} · {{ notice.camera }}</small>
                    <strong>Phát hiện dấu hiệu vượt đèn đỏ</strong>
                    <span>{{ notice.count }} ứng viên · cần xác minh</span>
                </div>
                <div class="notice-evidence">
                    <img v-if="notice.image" :src="notice.image" alt="Khung hình AI đánh dấu">
                    <span>{{ vehicles[notice.vehicle] ?? notice.vehicle }} · {{ Number(notice.time).toLocaleString('vi-VN') }} giây</span>
                </div>
                <footer><a v-if="notice.caseId" :href="'/van-hanh/canh-bao/' + encodeURIComponent(notice.caseId)">Mở hồ sơ</a>
                    <button type="button" @click="show(channel, null)">Đã xem</button></footer>
            </article>
        </aside>
    </Teleport>
</template>

<style scoped>
.redlight-notifications{position:fixed;z-index:1500;right:16px;bottom:16px;width:min(360px,calc(100vw - 32px));max-height:80vh;overflow:auto;display:grid;gap:8px}
article{padding:14px 16px;border:1px solid #a5544f;border-left:4px solid #ff756f;border-radius:12px;background:#20191c;color:#fff4f1;box-shadow:0 8px 32px #0008}
article [role=alert]{display:grid;gap:4px}small{color:#ffc1ad}strong{font-size:17px}.notice-evidence,footer{display:flex;align-items:center;gap:10px;margin-top:10px;font-size:13px}
.notice-evidence img{width:85px;height:52px;object-fit:contain;background:#111}footer a{color:#ffd0bc;text-decoration:underline}footer button{margin-left:auto;padding:7px 14px;border:1px solid #bd827d;border-radius:7px;color:inherit;background:transparent;cursor:pointer}
</style>
