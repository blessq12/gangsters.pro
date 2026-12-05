import Echo from "laravel-echo";
import Pusher from "pusher-js";
import { getClientAuthToken } from "../modules/client/authToken.js";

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
    const token = getClientAuthToken();
    if (token) {
        headers.Authorization = `Bearer ${token}`;
    }
    return headers;
}

/**
 * @returns {{ key: string, host: string, port: number, scheme: string }}
 */
export function readReverbConfig() {
    const fromWindow = window.__PUBLIC__?.reverb;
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

export function isRealtimeConfigured() {
    return readReverbConfig().key !== "";
}

/**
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
    const keyHint = key ? `${key.slice(0, 4)}…${key.slice(-4)}` : "(empty)";
    console.log("[client-realtime] echo init", { host, port, scheme, key: keyHint });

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
                                "[client-realtime] /broadcasting/auth",
                                response.status,
                                channel.name,
                                data,
                            );
                            callback(true, data);
                            return;
                        }
                        console.log(
                            "[client-realtime] auth ok",
                            channel.name,
                            socketId,
                        );
                        callback(false, data);
                    })
                    .catch((error) => {
                        console.warn(
                            "[client-realtime] auth fetch failed",
                            channel.name,
                            error,
                        );
                        callback(true, error);
                    });
            },
        }),
    });

    const pusher = echoInstance.connector?.pusher;
    const connection = pusher?.connection;
    if (connection) {
        connection.bind("state_change", (states) => {
            console.log("[client-realtime] ws state_change", states);
        });
        connection.bind("connected", () => {
            console.log(
                "[client-realtime] ws connected",
                connection.socket_id,
            );
        });
        connection.bind("unavailable", () => {
            console.warn("[client-realtime] ws unavailable");
        });
        connection.bind("failed", () => {
            console.warn("[client-realtime] ws failed");
        });
        connection.bind("disconnected", () => {
            console.warn("[client-realtime] ws disconnected");
        });
    } else {
        console.warn("[client-realtime] pusher connection missing after Echo init");
    }

    return echoInstance;
}

export function disconnectEcho() {
    if (echoInstance) {
        try {
            echoInstance.disconnect();
        } catch {
            /* noop */
        }
        echoInstance = null;
    }
}
