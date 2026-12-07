import orderPlacedMp3 from "../../assets/sounds/order-placed.mp3";
import orderPlacedOgg from "../../assets/sounds/order-placed.ogg";
import kitchenTicketMp3 from "../../assets/sounds/kitchen-ticket.mp3";
import kitchenTicketOgg from "../../assets/sounds/kitchen-ticket.ogg";

/** @typedef {'order.placed'|'order.confirmed.kitchen'} OpsSoundType */

const VOLUME = 0.5;
/** Антидубль Echo + SW push (per-type). */
const PLAY_COOLDOWN_MS = 800;

/** @type {Record<OpsSoundType, { mp3: string, ogg: string }>} */
const SOUND_SRC = {
    "order.placed": { mp3: orderPlacedMp3, ogg: orderPlacedOgg },
    "order.confirmed.kitchen": { mp3: kitchenTicketMp3, ogg: kitchenTicketOgg },
};

/** @type {Map<string, HTMLAudioElement>} */
const audioByType = new Map();
/** @type {AudioContext|null} */
let audioCtx = null;
let unlocked = false;
let unlockBound = false;
/** @type {null | (() => void)} */
let unbindGestures = null;
/** @type {Map<string, number>} */
const lastPlayAtByType = new Map();
let pushListenerBound = false;

function isDev() {
    return Boolean(import.meta.env?.DEV);
}

/**
 * @param {...unknown} args
 */
function warnDev(...args) {
    if (isDev()) {
        console.warn("[ops-sound]", ...args);
    }
}

/**
 * @param {...unknown} args
 */
function infoDev(...args) {
    if (isDev()) {
        console.info("[ops-sound]", ...args);
    }
}

/**
 * @param {string} type
 * @returns {type is OpsSoundType}
 */
function isOpsSoundType(type) {
    return Object.prototype.hasOwnProperty.call(SOUND_SRC, type);
}

/**
 * @param {OpsSoundType} type
 * @returns {HTMLAudioElement}
 */
function ensureAudio(type) {
    const existing = audioByType.get(type);
    if (existing) {
        return existing;
    }
    const src = SOUND_SRC[type];
    const el = new Audio();
    el.preload = "auto";
    el.volume = VOLUME;
    if (el.canPlayType("audio/ogg")) {
        el.src = src.ogg;
    } else {
        el.src = src.mp3;
    }
    audioByType.set(type, el);
    return el;
}

/**
 * @returns {AudioContext|null}
 */
function ensureAudioContext() {
    if (typeof window === "undefined") {
        return null;
    }
    const AC = window.AudioContext || window.webkitAudioContext;
    if (!AC) {
        return null;
    }
    if (!audioCtx) {
        audioCtx = new AC();
    }
    return audioCtx;
}

/**
 * Тихий probe через Web Audio (gain=0) — без слышимого клипа.
 * @param {AudioContext} ctx
 */
async function silentContextProbe(ctx) {
    try {
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        gain.gain.value = 0;
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + 0.01);
    } catch {
        /* noop */
    }
}

/**
 * Снять autoplay lock после жеста без audibility:
 * только AudioContext.resume + silent oscillator (gain=0).
 * Боевые mp3/ogg НЕ play() — иначе на части браузеров слышен клип даже при muted.
 * @returns {Promise<void>}
 */
export async function unlockOpsSound() {
    if (unlocked) {
        return;
    }
    try {
        const ctx = ensureAudioContext();
        if (ctx && ctx.state === "suspended") {
            await ctx.resume();
        }
        if (ctx) {
            await silentContextProbe(ctx);
        }

        // Preload без play — элементы готовы к реальному playOpsSound.
        ensureAudio("order.placed");
        ensureAudio("order.confirmed.kitchen");

        unlocked = true;
        infoDev("unlock ok (silent, no clip play)");
    } catch (err) {
        warnDev("unlock failed", err);
    }
}

function detachGestureListeners() {
    if (typeof unbindGestures === "function") {
        unbindGestures();
    }
    unbindGestures = null;
    unlockBound = false;
}

/**
 * Listener на document, пока !unlocked. После успешного unlock — remove.
 */
export function bindOpsSoundUnlockOnce() {
    if (unlocked || typeof document === "undefined") {
        return;
    }
    if (unlockBound) {
        return;
    }
    unlockBound = true;

    const onGesture = () => {
        void unlockOpsSound().then(() => {
            if (!unlocked) {
                return;
            }
            detachGestureListeners();
        });
    };

    document.addEventListener("pointerdown", onGesture, true);
    document.addEventListener("keydown", onGesture, true);
    document.addEventListener("touchstart", onGesture, { capture: true, passive: true });

    unbindGestures = () => {
        document.removeEventListener("pointerdown", onGesture, true);
        document.removeEventListener("keydown", onGesture, true);
        document.removeEventListener("touchstart", onGesture, true);
    };
}

function rearmUnlock() {
    unlocked = false;
    detachGestureListeners();
    bindOpsSoundUnlockOnce();
}

/**
 * @param {OpsSoundType|string} type
 */
export function playOpsSound(type) {
    if (!isOpsSoundType(type)) {
        return;
    }

    const now = Date.now();
    const last = lastPlayAtByType.get(type) || 0;
    if (now - last < PLAY_COOLDOWN_MS) {
        return;
    }
    lastPlayAtByType.set(type, now);

    try {
        const el = ensureAudio(type);
        el.muted = false;
        el.volume = VOLUME;
        el.currentTime = 0;
        const p = el.play();
        if (p && typeof p.catch === "function") {
            p.catch((err) => {
                const name = err && typeof err === "object" ? String(err.name || "") : "";
                if (name === "NotAllowedError") {
                    warnDev("play NotAllowed — нужен жест пользователя (Audio permission dialog нет)", err);
                    rearmUnlock();
                    return;
                }
                if (name === "AbortError") {
                    warnDev("play AbortError", err);
                    return;
                }
                warnDev("play failed", err);
            });
        }
    } catch (err) {
        warnDev("play threw", err);
        rearmUnlock();
    }
}

/**
 * SW при visible шлёт ops.push (+ system Notification) — mp3 на вкладке в фокусе.
 */
export function bindOpsPushSoundListener() {
    if (pushListenerBound || typeof navigator === "undefined" || !("serviceWorker" in navigator)) {
        return;
    }
    pushListenerBound = true;

    navigator.serviceWorker.addEventListener("message", (event) => {
        const data = event?.data;
        if (!data || data.type !== "ops.push") {
            return;
        }
        if (typeof document !== "undefined" && document.visibilityState !== "visible") {
            return;
        }
        const payload = data.payload && typeof data.payload === "object" ? data.payload : null;
        const soundType = String(payload?.type || "");
        if (!isOpsSoundType(soundType)) {
            return;
        }
        playOpsSound(soundType);
    });
}
