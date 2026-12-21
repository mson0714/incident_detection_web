<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useUrbanResource } from './composables/useUrbanResource';
import CctvBrowser from './components/CctvBrowser.vue';
import UrbanMonitoringDashboard from './components/UrbanMonitoringDashboard.vue';
import IncidentDetail from './components/IncidentDetail.vue';
import AlertPopup from './components/AlertPopup.vue';
import { incidentTypeFromView } from './lib/incidentDetails';
import { eventTypes, iconPaths, isEventFeed } from './lib/monitoring';
import { ALERTS_REFRESH } from './lib/sampleEvents';
import { HOME_HREF, viewFromLocation as resolveView, viewHref } from './lib/routes';

const activeView = ref(viewFromLocation());
const incidentType = computed(() => incidentTypeFromView(activeView.value));
const showMobileNav = ref(false);

const navigation = [
    { id: 'overview', label: 'Tổng quan', icon: 'grid' },
    { id: 'cctv', label: 'CCTV giao thông', icon: 'camera' },
];
const props = defineProps({ canOperate: Boolean, userName: { type: String, default: '' }, userRole: { type: String, default: '' } });
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

// Stored events awaiting review, for the sidebar badges. Only operators can read the feeds.
const feeds = {
    accident: useUrbanResource('/api/v1/accident/events', isEventFeed),
    redlight: useUrbanResource('/api/v1/red-light/events', isEventFeed),
    helmet: useUrbanResource('/api/v1/helmet/events', isEventFeed),
    flood: useUrbanResource('/api/v1/flood/events', isEventFeed),
};
const pendingFor = (id) => (props.canOperate ? Number(feeds[id]?.state.data?.pending) || 0 : 0);
const pendingTotal = computed(() => pendingFor('accident') + pendingFor('redlight') + pendingFor('helmet') + pendingFor('flood'));
// Accident and flood alerts the operator has not marked seen yet, oldest first; the popup is built from this list.
const unseenAlerts = computed(() => (props.canOperate
    ? [...(feeds.accident.state.data?.unseen ?? []), ...(feeds.flood.state.data?.unseen ?? [])].sort((a, b) => Date.parse(a.created_at) - Date.parse(b.created_at))
    : []));
let pendingTimer;
const loadPending = () => Object.values(feeds).forEach((feed) => { if (!feed.state.loading) feed.load(); });
const icon = (name) => ({
    grid: '<svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>',
    bell: '<svg viewBox="0 0 24 24"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>',
    camera: '<svg viewBox="0 0 24 24"><path d="M4 8h3l2-3h6l2 3h3a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2Z"/><circle cx="12" cy="14" r="3.5"/></svg>',
    history: '<svg viewBox="0 0 24 24"><path d="M3 12a9 9 0 1 0 3-6.7M3 4v5h5M12 7v5l3 2"/></svg>',
    home: '<svg viewBox="0 0 24 24"><path d="m3 11.5 9-7.5 9 7.5"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/></svg>',
}[name] || '');

const title = computed(() => incidentType.value ? `${eventTypes.find((type) => type.id === incidentType.value).short} / Chi tiết cảnh báo` : navigation.find((view) => view.id === activeView.value)?.label);
const subtitle = computed(() => activeView.value === 'overview' ? 'Điều hành đô thị bằng dữ liệu CCTV và 4 mô hình AI chuyên trách.' : '');

function navigate(view) {
    activeView.value = view;
    showMobileNav.value = false;
    window.history.pushState(null, '', viewHref(view));
    window.scrollTo({ top: 0, behavior: 'instant' });
}

function viewFromLocation() {
    return resolveView(window.location);
}

function syncLocation() {
    activeView.value = viewFromLocation();
    showMobileNav.value = false;
}

onMounted(() => {
    window.addEventListener('popstate', syncLocation);
    window.addEventListener('hashchange', syncLocation);
    window.addEventListener(ALERTS_REFRESH, loadPending);
    if (props.canOperate) {
        loadPending();
        pendingTimer = window.setInterval(loadPending, 10000);
    }
});
onBeforeUnmount(() => {
    window.clearInterval(pendingTimer);
    window.removeEventListener('popstate', syncLocation);
    window.removeEventListener('hashchange', syncLocation);
    window.removeEventListener(ALERTS_REFRESH, loadPending);
});
</script>

<template>
    <div class="app-shell" @keydown.esc="showMobileNav = false">
        <button v-if="showMobileNav" class="nav-backdrop" aria-label="Đóng menu" @click="showMobileNav = false"></button>
        <aside id="sidebar" class="sidebar" :class="{ open: showMobileNav }">
            <a class="brand" :href="HOME_HREF" aria-label="Airscope — về trang chủ">
                <svg viewBox="0 0 44 44" fill="none" aria-hidden="true"><circle cx="29" cy="14" r="6.6" fill="#ff8a1f" fill-opacity=".92"/><path d="M6 37V23h7v14M15 37V12h9v25M26 37V21h8v16" stroke="#e6edf6" stroke-width="1.5"/><path d="M4 37.5h36" stroke="#e6edf6" stroke-width="1.2" stroke-opacity=".6"/></svg>
                <span class="brand-name"><b>AIRSCOPE</b><i>BẢNG ĐIỀU HÀNH</i></span>
            </a>
            <nav class="nav" aria-label="Điều hướng chính">
                <div class="nav-group">
                    <div class="eyebrow nav-label">Giám sát</div>
                    <button v-for="view in navigation" :key="view.id" :class="{ active: activeView === view.id }" :aria-current="activeView === view.id ? 'page' : undefined" @click="navigate(view.id)">
                        <span aria-hidden="true" v-html="icon(view.icon)"></span>{{ view.label }}
                    </button>
                </div>
                <div class="nav-group">
                    <div class="eyebrow nav-label">Sự kiện</div>
                    <button v-for="type in eventTypes" :key="type.id" class="event-link" :style="{ '--event-color': type.color }" :class="{ active: activeView === `incident-${type.id}` }" :aria-current="activeView === `incident-${type.id}` ? 'page' : undefined" @click="navigate(`incident-${type.id}`)">
                        <span aria-hidden="true"><svg viewBox="0 0 24 24"><path :d="iconPaths[type.icon]" /></svg></span>{{ type.short }}
                        <b v-if="pendingFor(type.id)" class="nav-count">{{ pendingFor(type.id) }}</b>
                        <i v-else-if="type.alert === 'popup'" class="nav-popup" title="Hiện popup cảnh báo">Popup</i>
                    </button>
                </div>
                <div class="nav-group">
                    <div class="eyebrow nav-label">Vận hành</div>
                    <a class="nav-link" href="/van-hanh/canh-bao">
                        <span aria-hidden="true" v-html="icon('history')"></span>Lịch sử sự kiện
                        <b v-if="pendingTotal" class="nav-count">{{ pendingTotal }}</b>
                    </a>
                </div>
            </nav>
            <div class="sidebar-foot">
                <a v-if="!canOperate" class="home-link" href="/van-hanh/canh-bao"><span aria-hidden="true" v-html="icon('bell')"></span>Đăng nhập vận hành</a>
                <form v-else class="account-box" method="post" action="/dang-xuat">
                    <input type="hidden" name="_token" :value="csrfToken">
                    <div class="account-name"><strong>{{ userName }}</strong><small>{{ userRole }}</small></div>
                    <button type="submit">Đăng xuất</button>
                </form>
                <div class="sidebar-card">
                    <div class="eyebrow">Nguồn camera</div>
                    <div class="status-line">Seattle SDOT · DelDOT · YouTube</div>
                    <div class="status-line"><i class="dot warn"></i>Camera công khai · Chưa có camera Việt Nam</div>
                    <div v-if="activeView === 'overview' || incidentType" class="status-line">{{ ({ accident: 'Accident AI · camera trực tiếp', redlight: 'Red Light AI · camera và clip', helmet: 'Helmet AI · camera trực tiếp và ảnh', flood: 'Flood AI · camera trực tiếp' })[incidentType] ?? '4 model · đã tích hợp' }}</div>
                </div>
                <a class="home-link" :href="HOME_HREF"><span aria-hidden="true" v-html="icon('home')"></span>Về trang chủ</a>
            </div>
        </aside>

        <main class="main">
            <header class="topbar">
                <div class="head-left">
                    <button class="mobile-menu" aria-label="Mở menu điều hướng" aria-controls="sidebar" :aria-expanded="showMobileNav" @click="showMobileNav = !showMobileNav"><span aria-hidden="true" v-html="icon('grid')"></span></button>
                    <div class="head-title"><div class="eyebrow">Theo dõi đô thị / Giám sát sự cố</div><h1 class="page-title">{{ title }}</h1><p v-if="subtitle" class="head-sub">{{ subtitle }}</p></div>
                </div>
                <div v-if="activeView === 'overview'" class="top-actions">
                    <span class="chip"><i class="dot idle"></i>Trung tâm điều hành</span>
                </div>
            </header>

            <CctvBrowser v-if="activeView === 'cctv'" :can-operate="canOperate" />
            <UrbanMonitoringDashboard v-if="activeView === 'overview'" :can-operate="canOperate" @open-cctv="navigate('cctv')" @open-incident="navigate(`incident-${$event}`)" />
            <IncidentDetail v-if="incidentType" :key="incidentType" :type-id="incidentType" :can-operate="canOperate" @back="navigate('overview')" @open-type="navigate(`incident-${$event}`)" />
        </main>
        <AlertPopup :alerts="unseenAlerts" @seen="loadPending" />
    </div>
</template>
