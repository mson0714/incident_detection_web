<script setup>
import { floodSampleMeta, floodSamples } from '../lib/floodSamples';

// Pre-computed CLIP scores on known images (generated in the AI repo by scripts/flood/build_web_samples.py). The live cameras rarely flood,
// so this shows what the model says on real flood photos and on the dry scenes it confuses.
const pct = (p) => `${Math.round(p * 100)}%`;
const verdict = (s) => (s.flagged === (s.expected === 'flooded') ? 'Đúng' : 'Báo nhầm');
</script>

<template>
    <section class="flood-samples" aria-labelledby="flood-samples-title">
        <div class="flood-head">
            <span class="incident-kicker">FLD / MODEL TRÊN ẢNH MẪU</span>
            <h3 id="flood-samples-title">CLIP chấm {{ floodSamples.length }} ảnh: 3 ảnh ngập thật, 3 cảnh khô</h3>
            <p>Mỗi ảnh được chấm một lần, ngưỡng {{ pct(floodSampleMeta.threshold) }} ({{ floodSampleMeta.model }}, không huấn luyện thêm). Trên camera, một ảnh vượt ngưỡng chưa đủ để báo: cần 3 trong 4 lần chấm liên tiếp.</p>
        </div>
        <ul>
            <li v-for="s in floodSamples" :key="s.id" :class="{ wrong: verdict(s) === 'Báo nhầm' }">
                <img :src="s.image" :alt="s.title" loading="lazy">
                <div>
                    <strong>{{ s.title }}</strong>
                    <span class="flood-score" :class="{ hit: s.flagged }">P(ngập) {{ pct(s.p) }} · {{ s.flagged ? 'vượt ngưỡng' : 'dưới ngưỡng' }}</span>
                    <small>Thực tế: {{ s.expected === 'flooded' ? 'ngập' : 'không ngập' }} · <b>{{ verdict(s) }}</b></small>
                    <small>{{ s.source }}</small>
                </div>
            </li>
        </ul>
        <p class="flood-foot">Cầu vượt hồ bị chấm như ngập vì CLIP nhìn cả khung hình và thấy nhiều mặt nước. Vì vậy camera gắn cho model là những điểm không nhìn ra sông hồ.</p>
    </section>
</template>

<style scoped>
.flood-samples { display: grid; gap: 14px; padding: 20px; border: 1px solid var(--line); border-radius: var(--r, 16px); background: linear-gradient(180deg, rgba(17, 26, 43, .78), rgba(10, 16, 28, .92)); }
.flood-head h3 { margin: 8px 0 6px; font: 600 18px/1.4 var(--font); }
.flood-head p, .flood-foot { margin: 0; color: var(--ink-dim); font-size: 13.5px; line-height: 1.7; }
.incident-kicker { color: var(--event); font: 500 12px/1.4 var(--mono); letter-spacing: .12em; }
ul { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 12px; margin: 0; padding: 0; list-style: none; }
li { display: grid; overflow: hidden; border: 1px solid var(--line); border-radius: 12px; background: #0e1822; }
li.wrong { border-color: #f4c175; }
li img { width: 100%; aspect-ratio: 16 / 10; object-fit: cover; }
li > div { display: grid; gap: 4px; padding: 10px 12px; }
li strong { font-size: 13.5px; }
li small { color: var(--muted); font-size: 12px; }
li.wrong b { color: #f4c175; }
.flood-score { font: 500 13px var(--mono); color: var(--cyan); }
.flood-score.hit { color: #75b9f3; }
</style>
