// A short two-tone beep used by every alert popup. Browsers only allow sound after the user has interacted with the page, so failure is silent.
export function beep() {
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
