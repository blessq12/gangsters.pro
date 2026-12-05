import Echo from "laravel-echo";
import Pusher from "pusher-js";
import {
    getBackofficeActiveRole,
    getBackofficeAuthToken,
} from "../authToken.js";

/** @type {import('laravel-echo').default|null} */
let echoInstance = null;

/**
 * @returns {Record<string, string>}
 */
function authHeaders() {
    /** @type {Record<string, string>} */
    const headers = {
        Accept: "application/json",
        "Content-Type": "application/json",
        "X-Requested-With": "XMLHttpRequest",
    };
    const token = getBackofficeAuthToken();
    if (token) {
        headers.Authorization = `Bearer ${token}`;
    }
    const role = getBackofficeActiveRole();
    if (role) {
        headers["X-Backoffice-Role"] = role;
    }
    return headers;
}

/**
 * Конфиг Reverb: сначала runtime из Blade (window.__BACKOFFICE__),
 * иначе import.meta.env (vite-bo / rebuild).
 *
 * @returns {{ key: string, host: string, port: number, scheme: string }}
 */
export function readReverbConfig() {
    const fromWindow = window.__BACKOFFICE__?.reverb;
    if (fromWindow && typeof fromWindow === "object") {
        const key = String(fromWindow.key || "").trim();
        const host = String(fromWindow.host || "localhost").trim() || "localhost";
        const port = Number(fromWindow.port) || 8082;
        const scheme = String(fromWindow.scheme || "http").trim() || "http";
        if (key) {
            return { key, host, port, scheme };
        }
    }

    const key = String(import.meta.env.VITE_REVERB_APP_KEY || "").trim();
    const host = String(import.meta.env.VITE_REVERB_HOST || "localhost").trim() || "localhost";
    const port = Number(import.meta.env.VITE_REVERB_PORT || 8082) || 8082;
    const scheme = String(import.meta.env.VITE_REVERB_SCHEME || "http").trim() || "http";
    return { key, host, port, scheme };
}

/**
 * @returns {boolean}
 */
export function isRealtimeConfigured() {
    return readReverbConfig().key !== "";
}

/**
 * Singleton Echo (протокол Reverb / Pusher).
 * Пока CONNECTING — возвращаем тот же инстанс, без второго connect/abort.
 * @returns {import('laravel-echo').default|null}
 */
export function getEcho() {
    if (!isRealtimeConfigured()) {
        return null;
    }
    if (echoInstance) {
        return echoInstance;
    }

    window.Pusher = Pusher;

    const { key, host, port, scheme } = readReverbConfig();

    echoInstance = new Echo({
        broadcaster: "reverb",
        key,
        wsHost: host,
        wsPort: port,
        wssPort: port,
        forceTLS: scheme === "https",
        enabledTransports: ["ws", "wss"],
        authEndpoint: "/broadcasting/auth",
        authorizer: (channel) => ({
            /**
             * @param {string} socketId
             * @param {(error: boolean, data: unknown) => void} callback
             */
            authorize(socketId, callback) {
                fetch("/broadcasting/auth", {
                    method: "POST",
                    headers: authHeaders(),
                    body: JSON.stringify({
                        socket_id: socketId,
                        channel_name: channel.name,
                    }),
                })
                    .then(async (response) => {
                        const data = await response.json().catch(() => ({}));
                        if (!response.ok) {
                            console.warn(
                                "[ops-realtime] /broadcasting/auth",
                                response.status,
                                channel.name,
                                data,
                            );
                            callback(true, data);
                            return;
                        }
                        callback(false, data);
                    })
                    .catch((error) => {
                        console.warn(
                            "[ops-realtime] auth fetch failed",
                            channel.name,
                            error,
                        );
                        callback(true, error);
                    });
            },
        }),
    });

    return echoInstance;
}

/**
 * Явный teardown (logout / unmount ShellLayout).
 * Не вызывать на промежуточных «ещё не готов» тиках подписки.
 */
export function disconnectEcho() {
    if (!echoInstance) {
        return;
    }
    try {
        echoInstance.disconnect();
    } catch {
        /* noop */
    }
    echoInstance = null;
}
