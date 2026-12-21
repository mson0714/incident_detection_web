<script setup>
// The alert dialog itself, with no data logic. AlertPopup (live events from the database) and the video-test galleries (replayed results)
// both render it, so a test alert looks exactly like a real one. Put the buttons and links in the default slot.
defineProps({
    kicker: { type: String, required: true },
    title: { type: String, required: true },
    note: { type: String, default: '' },
    more: { type: Number, default: 0 },
    error: { type: String, default: '' },
});
</script>

<template>
    <div class="alert-popup-backdrop">
        <div class="alert-popup" role="alertdialog" aria-modal="true" aria-labelledby="alert-popup-title" aria-describedby="alert-popup-body">
            <span class="alert-popup-kicker">{{ kicker }}</span>
            <h2 id="alert-popup-title">{{ title }}</h2>
            <p id="alert-popup-body"><slot name="body" /></p>
            <p v-if="note" class="alert-popup-note">{{ note }}</p>
            <p v-if="more" class="alert-popup-more">Còn {{ more }} cảnh báo chưa xem.</p>
            <p v-if="error" class="alert-popup-error" role="alert">{{ error }}</p>
            <div class="alert-popup-actions"><slot /></div>
        </div>
    </div>
</template>

<style>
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
