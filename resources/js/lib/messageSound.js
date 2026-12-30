/**
 * The new-message sound: two short soft notes made by the browser, so there is no file to load.
 * On or off is remembered in this browser.
 */
const MUTED_KEY = 'chat-sound-muted';
const RUNG_KEY = 'chat-sound-last-id';

let context = null;
let callRinger = null;

const read = (key) => {
    try {
        return window.localStorage.getItem(key);
    } catch {
        return null; // Storage is blocked: the sound is on
    }
};

const write = (key, value) => {
    try {
        window.localStorage.setItem(key, value);
    } catch {
        // Not remembered
    }
};

export const isSoundMuted = () => read(MUTED_KEY) === '1';

export const saveSoundMuted = (muted) => write(MUTED_KEY, muted ? '1' : '0');

/** Browsers only allow sound after a click or key press on the page: call it from one */
export function unlockSound() {
    const AudioContextClass = window.AudioContext ?? window.webkitAudioContext;
    if (!AudioContextClass) return;
    context ??= new AudioContextClass();
    if (context.state === 'suspended') context.resume().catch(() => {});
}

export function playMessageSound() {
    if (context?.state !== 'running') return;

    [
        { frequency: 660, at: 0 },
        { frequency: 880, at: 0.12 },
    ].forEach(({ frequency, at }) => {
        const start = context.currentTime + at;
        const oscillator = context.createOscillator();
        const volume = context.createGain();
        oscillator.type = 'sine';
        oscillator.frequency.value = frequency;
        // Fades in and out, so it doesn't click
        volume.gain.setValueAtTime(0.0001, start);
        volume.gain.exponentialRampToValueAtTime(0.25, start + 0.015);
        volume.gain.exponentialRampToValueAtTime(0.0001, start + 0.35);
        oscillator.connect(volume).connect(context.destination);
        oscillator.start(start);
        oscillator.stop(start + 0.36);
    });
}

export function playUnlockedMessageSound() {
    unlockSound();
    if (context?.state === 'running') {
        playMessageSound();
        return;
    }
    context?.resume()
        .then(() => playMessageSound())
        .catch(() => {});
}

export function startCallRingtone() {
    if (isSoundMuted()) return;
    unlockSound();

    const ring = () => {
        if (context?.state !== 'running') return;
        [440, 554].forEach((frequency, index) => {
            const start = context.currentTime + index * 0.18;
            const oscillator = context.createOscillator();
            const volume = context.createGain();
            oscillator.type = 'sine';
            oscillator.frequency.value = frequency;
            volume.gain.setValueAtTime(0.0001, start);
            volume.gain.exponentialRampToValueAtTime(0.32, start + 0.02);
            volume.gain.setValueAtTime(0.32, start + 0.42);
            volume.gain.exponentialRampToValueAtTime(0.0001, start + 0.52);
            oscillator.connect(volume).connect(context.destination);
            oscillator.start(start);
            oscillator.stop(start + 0.54);
        });
    };

    stopCallRingtone();
    ring();
    callRinger = window.setInterval(ring, 2200);
}

export function stopCallRingtone() {
    if (callRinger) {
        window.clearInterval(callRinger);
        callRinger = null;
    }
}

/** Rings for message `id` once, however many tabs of this browser are open. A muted or silent tab leaves it to the others. */
export function ringForMessage(id, userId) {
    if (isSoundMuted()) return;
    const key = `${RUNG_KEY}:${userId}`;
    if (Number(read(key) ?? 0) >= id) return;

    unlockSound();
    if (context?.state === 'running') {
        write(key, String(id));
        playMessageSound();
        return;
    }

    context?.resume()
        .then(() => {
            if (context.state !== 'running') return;
            write(key, String(id));
            playMessageSound();
        })
        .catch(() => {});
}
