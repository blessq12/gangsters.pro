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

const EVENT_NAME = ".ops.notification";

/**
 * Каналы по активной роли + общий notes.
 * @param {string|null|undefined} role
 * @returns {Array<'ops'|'kitchen'|'delivery'|'notes'>}
 */
function channelKindsForRole(role) {
    switch (role) {
        case "administrator":
        case "owner":
            return ["ops", "notes"];
        case "kitchen":
            return ["kitchen", "notes"];
        case "courier":
            return ["delivery", "notes"];
        default:
            return [];
    }
}

/**
 * Подписка на private-branch.*.* после auth bootstrap.
 * Toast + soft refresh; silent / actor / recipient фильтры.
 */
export function useOpsRealtime() {
    const auth = useAuthStore();
    const { employee, role, bootstrapped, isAuthenticated } = storeToRefs(auth);
    const toast = useToast();

    /** @type {string[]} */
    let joined = [];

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
        if (!payload || typeof payload !== "object") {
            return;
        }

        emitOpsNotification(payload);

        if (payload.silent === true) {
            return;
        }

        const selfId = Number(employee.value?.id);

        const actorId = Number(payload.actor_employee_id);
        if (Number.isFinite(actorId) && actorId > 0 && actorId === selfId) {
            return;
        }

        const recipientId = Number(payload.recipient_employee_id);
        if (Number.isFinite(recipientId) && recipientId > 0 && recipientId !== selfId) {
            return;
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

    function subscribe() {
        leaveAll();

        if (!bootstrapped.value || !isAuthenticated.value) {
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

    function teardown() {
        leaveAll();
        disconnectEcho();
    }

    watch(
        [bootstrapped, isAuthenticated, role, () => employee.value?.branch_id],
        () => {
            subscribe();
        },
        { immediate: true },
    );

    return {
        subscribe,
        teardown,
    };
}
