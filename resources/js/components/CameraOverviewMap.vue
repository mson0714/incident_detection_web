<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { mappedCameras } from '../lib/monitoring';

const props = defineProps({ cameras: { type: Array, required: true } });
const emit = defineEmits(['select']);
const element = ref(null);
const tileError = ref(false);
let map;
let observer;
onMounted(() => {
    map = L.map(element.value).setView([10.785735, 106.7066], 14);
    const tiles = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>', maxZoom: 19,
    }).addTo(map);
    tiles.on('tileerror', () => { tileError.value = true; });
    for (const camera of mappedCameras(props.cameras)) {
        const marker = L.marker([camera.latitude, camera.longitude], {
            icon: L.divIcon({ className: 'camera-location-pin', html: '<span aria-hidden="true">C</span>', iconSize: [36, 36] }),
            title: `Xem camera ${camera.name}`, alt: `Xem camera ${camera.name}`,
        }).addTo(map);
        marker.on('click', () => emit('select', camera.id));
    }
    observer = new ResizeObserver(() => map.invalidateSize());
    observer.observe(element.value);
});
onBeforeUnmount(() => { observer?.disconnect(); map?.remove(); });
</script>

<template>
    <div class="camera-map-wrap">
        <div ref="element" class="camera-map" aria-label="Bản đồ vị trí camera công khai"></div>
        <p v-if="tileError" class="map-warning" role="status">Không tải được nền bản đồ. Điểm camera vẫn có thể chọn.</p>
        <p class="map-note">{{ mappedCameras(cameras).length }}/{{ cameras.length }} camera có tọa độ xác minh · Chọn điểm để xem ảnh.</p>
    </div>
</template>

<style scoped>
.camera-map-wrap{position:relative}
.camera-map{height:360px;border:1px solid var(--line);border-radius:12px;background:#0a1220;isolation:isolate;z-index:0}
.map-note{margin:12px 0 0;color:var(--muted);font-size:12.5px}
.map-warning{position:absolute;top:12px;left:12px;right:12px;z-index:1;padding:10px 12px;border:1px solid var(--accent-line);border-radius:10px;background:rgba(8,13,22,.94);color:var(--ember);font-size:13px;pointer-events:none}
:deep(.camera-location-pin){display:grid;place-items:center;background:var(--accent);color:var(--accent-ink);border:3px solid #050810;border-radius:50%;font:700 15px 'DM Mono',monospace;box-shadow:0 0 0 1px rgba(230,237,246,.35),0 6px 18px rgba(0,0,0,.6)}
:deep(.leaflet-container){background:#0a1220;font:inherit}
:deep(.leaflet-tile-pane){filter:invert(1) hue-rotate(180deg) brightness(.92) contrast(.9) saturate(.55)}
:deep(.leaflet-bar){border:1px solid var(--line-hi);box-shadow:none}
:deep(.leaflet-bar a){color:var(--ink);background:#0d1626;border-bottom-color:var(--line)}
:deep(.leaflet-bar a:hover){color:var(--ember);background:#16223a}
:deep(.leaflet-control-attribution){color:var(--muted);background:rgba(8,13,22,.85)}
:deep(.leaflet-control-attribution a){color:var(--ember)}
@media(max-width:600px){.camera-map{height:290px}}
</style>
