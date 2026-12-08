import { watch } from "vue";
import { storeToRefs } from "pinia";
import { useToast } from "./useToast.js";
import { useAuthStore } from "../store/authStore.js";
import {
    disconnectEcho,
    getEcho,
    isRealtimeConfigured,
    readReverbConfig,
} from "../realtime/echo.js";
import { emitOpsNotification } from "../realtime/opsRealtimeBus.js";
import { playOpsSound } from "../realtime/opsSound.js";
import {
    channelKindsForRole,
    shouldShowOpsToast,
} from "../realtime/opsToastPolicy.js";

const EVENT_NAME = ".ops.notification";
/** Схлопывает дребезг bootstrapped/role/branch_id на старте. */
const SUBSCRIBE_DEBOUNCE_MS = 80;

/**
 * Подписка на private-branch.*.* после auth bootstrap.
 * Каналы = channelKindsForRole (без кросс-subscribe kitchen↔ops).
 * Sync всегда через шину; toast — только по audience/silent/actor/recipient.
 */
export function useOpsRealtime() {
    const auth = useAuthStore();
    const { employee, role, bootstrapped, isAuthenticated } = storeToRefs(auth);
    const toast = useToast();

    /** @type {string[]} */
    let joined = [];
    /** @type {ReturnType<typeof setTimeout>|null} */
    let subscribeTimer = null;

    function leaveAll() {
        const echo = getEcho();
        if (echo) {
            for (const name of joined) {
                try {
                    echo.leave(name);
                } catch {
                    /* noop */
                }
            }
        }
        joined = [];
    }

    /**
     * @param {Record<string, unknown>} payload
     */
    function onPayload(payload) {
        if (!isAuthenticated.value || auth.loggingOut) {
            return;
        }
        if (!payload || typeof payload !== "object") {
            return;
        }

        // Sync шире toast: актор тоже обновляет списки.
        emitOpsNotification(payload);

        if (
            !shouldShowOpsToast({
                payload,
                role: role.value,
                selfEmployeeId: Number(employee.value?.id),
            })
        ) {
            return;
        }

        const soundType = String(payload.type || "");
        if (soundType === "order.placed" || soundType === "order.confirmed.kitchen") {
            playOpsSound(soundType);
        }

        const context = String(payload.context || "system");
        const severity = String(payload.severity || "info");
        const title = String(payload.title || "").trim();
        const message = String(payload.message || "").trim();
        const text = [title, message].filter(Boolean).join(" · ") || "Событие";

        if (severity === "error") {
            toast.error(text, { context });
            return;
        }
        toast.success(text, { context });
    }

    /**
     * @param {string} name
     * @param {unknown} err
     */
    function reportChannelError(name, err) {
        console.warn("[ops-realtime] channel error", name, err);
        if (String(name).endsWith(".notes") && import.meta.env.DEV) {
            toast.error(`Notes-канал: подписка не удалась (${name})`, {
                context: "system",
            });
        }
    }

    /**
     * Полный disconnect только при logout / явном teardown —
     * не на каждом «ещё не готов» тике (Safari abort CONNECTING).
     */
    function disconnectIfLoggedOut() {
        if (auth.loggingOut || (bootstrapped.value && !isAuthenticated.value)) {
            disconnectEcho();
        }
    }

    function subscribeNow() {
        leaveAll();

        if (!bootstrapped.value || !isAuthenticated.value || auth.loggingOut) {
            disconnectIfLoggedOut();
            return;
        }

        if (!isRealtimeConfigured()) {
            console.warn(
                "[ops-realtime] skip: нет REVERB key (Blade __BACKOFFICE__.reverb / VITE_REVERB_APP_KEY)",
                readReverbConfig(),
            );
            return;
        }

        const branchId = Number(employee.value?.branch_id);
        if (!Number.isFinite(branchId) || branchId < 1) {
            console.warn("[ops-realtime] skip: нет employee.branch_id", employee.value);
            return;
        }

        const echo = getEcho();
        if (!echo) {
            return;
        }

        const kinds = channelKindsForRole(role.value);
        if (kinds.length === 0) {
            console.warn("[ops-realtime] skip: роль без каналов", role.value);
            return;
        }

        /** @type {string[]} */
        const pending = [];

        for (const kind of kinds) {
            const name = `branch.${branchId}.${kind}`;
            try {
                const channel = echo.private(name);
                channel.listen(EVENT_NAME, onPayload);
                channel.error((err) => {
                    reportChannelError(name, err);
                });
                // subscription_succeeded — факт join, не «вызвали private()».
                channel.subscribed(() => {
                    console.info("[ops-realtime] subscribed", name);
                });
                pending.push(name);
            } catch (err) {
                console.warn("[ops-realtime] join failed", name, err);
            }
        }

        joined = pending;

        console.info("[ops-realtime] joining", {
            branchId,
            role: role.value,
            channels: [...joined],
            reverb: readReverbConfig(),
        });
    }

    function scheduleSubscribe() {
        if (subscribeTimer != null) {
            clearTimeout(subscribeTimer);
        }
        subscribeTimer = setTimeout(() => {
            subscribeTimer = null;
            subscribeNow();
        }, SUBSCRIBE_DEBOUNCE_MS);
    }

    function teardown() {
        if (subscribeTimer != null) {
            clearTimeout(subscribeTimer);
            subscribeTimer = null;
        }
        leaveAll();
        disconnectEcho();
    }

    watch(
        [bootstrapped, isAuthenticated, role, () => employee.value?.branch_id],
        () => {
            scheduleSubscribe();
        },
        { immediate: true },
    );

    return {
        subscribe: scheduleSubscribe,
        teardown,
    };
}
