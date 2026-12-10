<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { storeToRefs } from "pinia";
import { getBranch } from "../../../api/company.js";
import { getRouteSheet, settleStop, takeRouteSheet } from "../../../api/delivery.js";
import { useApi } from "../../../shell/composables/useApi.js";
import { useOpsListSync } from "../../../shell/composables/useOpsListSync.js";
import { useToast } from "../../../shell/composables/useToast.js";
import { matchCourierSheet } from "../../../shell/realtime/opsListMatch.js";
import { useAuthStore } from "../../../shell/store/authStore.js";
import { OrderNotesTrigger } from "../../../shell/modules/orderNotes/index.js";
import RouteOrdersMap from "../../../shell/components/maps/RouteOrdersMap.vue";
import { pointHasCoords, routeDeepLink } from "../../../shell/geo/routeDeepLinks.js";
import UiBadge from "../../../shell/components/ui/UiBadge.vue";
import UiButton from "../../../shell/components/ui/UiButton.vue";
import UiFormField from "../../../shell/components/ui/UiFormField.vue";
import UiModal from "../../../shell/components/ui/UiModal.vue";
import {
    formatAddress,
    paymentMethodLabel,
    sheetHint,
    sheetStatusLabel,
    sheetStatusVariant,
    stopIsOpen,
    stopOutcomeLabel,
    stopOutcomeVariant,
} from "../../../shell/domain/orderStage.js";
import SlaCountdownChip from "../../../shell/components/SlaCountdownChip.vue";
import { formatSlaRemaining, slaCountdownTone, SLA_TICK_MS } from "../../../shell/domain/slaClock.js";

const PAYMENT_OPTIONS = [
    { value: "cash", label: "Наличные" },
    { value: "card_courier", label: "Карта курьеру" },
    { value: "card_online", label: "Карта онлайн" },
];

const route = useRoute();
const router = useRouter();
const toast = useToast();
const auth = useAuthStore();
const { employee } = storeToRefs(auth);
const detailApi = useApi();
const actionApi = useApi();

const sheet = ref(/** @type {Record<string, unknown>|null} */ (null));
const writeOffOpen = ref(false);
const writeOffOrderId = ref(/** @type {number|null} */ (null));
const writeOffReason = ref("");
const deliverOpen = ref(false);
const deliverOrderId = ref(/** @type {number|null} */ (null));
const deliverPaymentMethod = ref("cash");
const mapShell = ref(/** @type {HTMLElement|null} */ (null));
const mapRef = ref(
    /** @type {{ refreshViewport?: () => void, focusSelected?: () => void }|null} */ (null),
);
const mapFullscreen = ref(false);
const fullscreenSupported = ref(false);
const branchCity = ref("");
/** Выделение точки на карте. */
const mapSelectedIds = ref(/** @type {number[]} */ ([]));
/** Выбранная/раскрытая остановка (order_id). */
const focusedOrderId = ref(/** @type {number|null} */ (null));
/** Какое меню «Маршрут» открыто: 'sheet' | order_id | null */
const routeMenuKey = ref(/** @type {string|null} */ (null));
/** Якоря SLA заказа на остановках (order_id → base + anchor). */
const stopSlaAnchors = ref(
    /** @type {Map<number, { baseSeconds: number|null, anchorMs: number }>} */ (new Map()),
);
const nowTick = ref(Date.now());
/** @type {ReturnType<typeof setInterval>|null} */
let slaTickTimer = null;

const sheetId = computed(() => {
    const id = Number(route.params.id);
    return Number.isFinite(id) && id > 0 ? id : null;
});

const branchId = computed(() => {
    const fromSheet = Number(sheet.value?.branch_id);
    if (Number.isFinite(fromSheet) && fromSheet > 0) {
        return fromSheet;
    }
    const raw = employee.value?.branch_id;
    const id = Number(raw);
    return Number.isFinite(id) && id > 0 ? id : null;
});

const sheetStops = computed(() =>
    Array.isArray(sheet.value?.stops) ? sheet.value.stops : [],
);

/**
 * @param {number|null|undefined} baseSeconds
 * @param {number} anchorMs
 * @param {number} nowMs
 */
function liveOrderRemainingSeconds(baseSeconds, anchorMs, nowMs) {
    if (baseSeconds === null || baseSeconds === undefined) {
        return null;
    }
    const base = Number(baseSeconds);
    if (!Number.isFinite(base)) {
        return null;
    }
    const elapsed = Math.floor((nowMs - anchorMs) / 1000);
    return base - elapsed;
}

/**
 * @param {Record<string, unknown>|null|undefined} stop
 * @param {number} nowMs
 */
function stopLiveOrderRemaining(stop, nowMs) {
    const orderId = Number(stop?.order_id);
    const entry = stopSlaAnchors.value.get(orderId);
    if (!entry) {
        return null;
    }
    return liveOrderRemainingSeconds(entry.baseSeconds, entry.anchorMs, nowMs);
}

/** Остановки для списка: сортировка по order SLA (asc), без PATCH домена. */
const displayStops = computed(() => {
    void nowTick.value;
    const nowMs = Date.now();
    const stops = [...sheetStops.value];
    stops.sort((a, b) => {
        const ra = stopLiveOrderRemaining(a, nowMs);
        const rb = stopLiveOrderRemaining(b, nowMs);
        if (ra == null && rb == null) {
            return Number(a.position) - Number(b.position);
        }
        if (ra == null) {
            return 1;
        }
        if (rb == null) {
            return -1;
        }
        if (ra !== rb) {
            return ra - rb;
        }
        return Number(a.position) - Number(b.position);
    });
    return stops;
});

/**
 * @param {Record<string, unknown>|null|undefined} stop
 */
function stopOrderSlaText(stop) {
    void nowTick.value;
    const remaining = stopLiveOrderRemaining(stop, Date.now());
    if (remaining === null) {
        return "";
    }
    return formatSlaRemaining(remaining);
}

/**
 * @param {Record<string, unknown>|null|undefined} stop
 */
function stopOrderSlaTone(stop) {
    void nowTick.value;
    const remaining = stopLiveOrderRemaining(stop, Date.now());
    if (remaining === null) {
        return "ok";
    }
    return slaCountdownTone(remaining, remaining < 0);
}

/**
 * @param {Array<Record<string, unknown>>} stops
 */
function syncStopSlaAnchors(stops) {
    const now = Date.now();
    /** @type {Map<number, { baseSeconds: number|null, anchorMs: number }>} */
    const next = new Map();
    for (const stop of stops) {
        const orderId = Number(stop.order_id);
        if (!Number.isFinite(orderId) || orderId < 1) {
            continue;
        }
        const sla = /** @type {{ order_remaining_seconds?: number|null }} */ (
            stop?.order?.sla ?? {}
        );
        const raw = sla.order_remaining_seconds ?? null;
        const baseSeconds =
            raw === null || raw === undefined ? null : Number(raw);
        next.set(orderId, {
            baseSeconds: Number.isFinite(baseSeconds) ? baseSeconds : null,
            anchorMs: now,
        });
    }
    stopSlaAnchors.value = next;
    nowTick.value = now;
}

const openStops = computed(() =>
    sheetStops.value.filter((stop) => stopIsOpen(stop?.outcome)),
);

const openDisplayStops = computed(() =>
    displayStops.value.filter((stop) => stopIsOpen(stop?.outcome)),
);

const openCount = computed(() => openStops.value.length);
const totalStops = computed(() => sheetStops.value.length);
const closedCount = computed(() => Math.max(0, totalStops.value - openCount.value));

const progressLabel = computed(() => {
    if (totalStops.value < 1) {
        return "";
    }
    return `${closedCount.value} из ${totalStops.value} закрыто · открыто ${openCount.value}`;
});

const canStartRoute = computed(() => sheet.value?.status === "released");
const isInDelivery = computed(() => sheet.value?.status === "in_delivery");

const startRouteHint = computed(() =>
    canStartRoute.value
        ? "После старта лист уйдёт в доставку, заказы — «В пути». Тогда появятся «Доставлен» / «Списать»."
        : "",
);

/** Первая открытая по SLA — текущая по умолчанию. */
const defaultCurrentOrderId = computed(() => {
    const first = openDisplayStops.value[0];
    const id = Number(first?.order_id);
    return Number.isFinite(id) && id > 0 ? id : null;
});

const effectiveFocusedOrderId = computed(() => {
    if (focusedOrderId.value != null) {
        const stillThere = sheetStops.value.some(
            (stop) => Number(stop.order_id) === Number(focusedOrderId.value),
        );
        if (stillThere) {
            return focusedOrderId.value;
        }
    }
    return defaultCurrentOrderId.value;
});

const mapOrders = computed(() => {
    const city = String(branchCity.value || "").trim();
    return sheetStops.value.map((stop) => {
        const order = stop?.order ?? null;
        const address = order?.address ?? order?.delivery?.address ?? null;
        return {
            id: Number(stop.order_id),
            title: order?.number || `Заказ #${stop.order_id}`,
            subtitle: String(order?.client?.name ?? "").trim() || `Остановка ${stop.position}`,
            street: address?.street ? String(address.street) : "",
            house: address?.house ? String(address.house) : "",
            city,
            latitude: address?.lat ?? address?.latitude ?? null,
            longitude: address?.lng ?? address?.longitude ?? null,
        };
    });
});

const sheetRoutePoints = computed(() => {
    const pool = openStops.value.length > 0 ? openStops.value : sheetStops.value;
    return pool.map(stopToRoutePoint);
});

const canOpenSheetYandex = computed(() => Boolean(routeDeepLink("yandex", sheetRoutePoints.value)));
const canOpenSheetTwoGis = computed(() => Boolean(routeDeepLink("2gis", sheetRoutePoints.value)));
const canOpenSheetRoute = computed(() => canOpenSheetYandex.value || canOpenSheetTwoGis.value);

/**
 * @param {Record<string, unknown>|null|undefined} stop
 */
function stopAddress(stop) {
    const order = stop?.order ?? null;
    return order?.address ?? order?.delivery?.address ?? null;
}

/**
 * @param {Record<string, unknown>|null|undefined} stop
 */
function stopDeliveryComment(stop) {
    return String(stopAddress(stop)?.comment ?? "").trim();
}

/**
 * @param {Record<string, unknown>|null|undefined} stop
 */
function stopStreetLine(stop) {
    const address = stopAddress(stop);
    if (!address?.street) {
        return "Адрес не указан";
    }
    return `${address.street}, ${address.house ?? ""}`.trim();
}

/**
 * @param {Record<string, unknown>|null|undefined} stop
 */
function stopAccessLine(stop) {
    const address = stopAddress(stop);
    if (!address) {
        return "";
    }
    const parts = [];
    if (address.entrance) {
        parts.push(`подъезд ${address.entrance}`);
    }
    if (address.floor) {
        parts.push(`этаж ${address.floor}`);
    }
    if (address.apartment) {
        parts.push(`кв. ${address.apartment}`);
    }
    return parts.join(" · ");
}

/**
 * @param {Record<string, unknown>|null|undefined} stop
 * @returns {{ lat: number|null, lng: number|null, addressText: string }}
 */
function stopToRoutePoint(stop) {
    const address = stopAddress(stop);
    const lat = Number(address?.lat ?? address?.latitude);
    const lng = Number(address?.lng ?? address?.longitude);
    return {
        lat: Number.isFinite(lat) ? lat : null,
        lng: Number.isFinite(lng) ? lng : null,
        addressText: formatAddress(address) || "",
    };
}

/**
 * @param {Record<string, unknown>|null|undefined} stop
 * @param {'yandex'|'2gis'} provider
 */
function canOpenStopRoute(stop, provider) {
    return Boolean(routeDeepLink(provider, [stopToRoutePoint(stop)]));
}

/**
 * @param {Record<string, unknown>|null|undefined} stop
 */
function canOpenStopAnyRoute(stop) {
    return canOpenStopRoute(stop, "yandex") || canOpenStopRoute(stop, "2gis");
}

/**
 * @param {number|string} orderId
 */
function isStopExpanded(orderId) {
    return Number(orderId) === Number(effectiveFocusedOrderId.value);
}

/**
 * @param {Record<string, unknown>|null|undefined} stop
 */
function isStopDone(stop) {
    return !stopIsOpen(stop?.outcome);
}

/**
 * @param {'yandex'|'2gis'} provider
 * @param {{ lat?: number|null, lng?: number|null, addressText?: string }[]} points
 */
function openRouteProvider(provider, points) {
    routeMenuKey.value = null;
    const url = routeDeepLink(provider, points);
    if (!url) {
        toast.error("Нет координат или адреса для маршрута", { context: "delivery" });
        return;
    }
    window.open(url, "_blank", "noopener,noreferrer");
}

function openSheetRoute(provider) {
    openRouteProvider(provider, sheetRoutePoints.value);
}

/**
 * @param {Record<string, unknown>} stop
 * @param {'yandex'|'2gis'} provider
 */
function openStopRoute(stop, provider) {
    openRouteProvider(provider, [stopToRoutePoint(stop)]);
}

/**
 * @param {string} key
 */
function toggleRouteMenu(key) {
    routeMenuKey.value = routeMenuKey.value === key ? null : key;
}

/**
 * @param {number|string} orderId
 * @param {{ scrollMap?: boolean }} [options]
 */
function selectStop(orderId, options = {}) {
    const id = Number(orderId);
    if (!Number.isFinite(id) || id < 1) {
        return;
    }
    focusedOrderId.value = id;
    mapSelectedIds.value = [id];
    routeMenuKey.value = null;
    nextTick(() => {
        if (options.scrollMap) {
            mapShell.value?.scrollIntoView?.({ behavior: "smooth", block: "nearest" });
        }
        mapRef.value?.focusSelected?.();
        mapRef.value?.refreshViewport?.();
    });
}

/**
 * @param {number|string} orderId
 */
function showStopOnMap(orderId) {
    selectStop(orderId, { scrollMap: true });
}

function clientPhoneHref(phone) {
    let digits = String(phone ?? "").replace(/\D/g, "");
    if (digits.length === 11 && (digits[0] === "8" || digits[0] === "7")) {
        digits = `7${digits.slice(1)}`;
    } else if (digits.length === 10) {
        digits = `7${digits}`;
    }
    return digits.length >= 11 ? `tel:+${digits}` : "";
}

/**
 * Soft merge sheet после Echo — без detailApi.loading.
 * @param {Record<string, unknown>} next
 */
function mergeSheet(next) {
    if (!sheet.value) {
        sheet.value = next;
        return;
    }
    const prevStops = Array.isArray(sheet.value.stops) ? sheet.value.stops : [];
    /** @type {Map<number, Record<string, unknown>>} */
    const byOrderId = new Map(
        prevStops.map((stop) => [
            Number(stop.order_id),
            /** @type {Record<string, unknown>} */ (stop),
        ]),
    );
    const nextStops = Array.isArray(next.stops) ? next.stops : [];
    const mergedStops = nextStops.map((fresh) => {
        const row = /** @type {Record<string, unknown>} */ (fresh);
        const prev = byOrderId.get(Number(row.order_id));
        if (prev) {
            Object.assign(prev, row);
            if (row.order && typeof row.order === "object" && prev.order && typeof prev.order === "object") {
                Object.assign(
                    /** @type {Record<string, unknown>} */ (prev.order),
                    /** @type {Record<string, unknown>} */ (row.order),
                );
            }
            return prev;
        }
        return row;
    });
    Object.assign(sheet.value, next);
    sheet.value.stops = mergedStops;
    syncStopSlaAnchors(mergedStops);
}

async function load() {
    if (!sheetId.value) {
        sheet.value = null;
        toast.error("Некорректный лист", { context: "delivery" });
        return;
    }
    try {
        sheet.value = await detailApi.run(() => getRouteSheet(sheetId.value));
        syncStopSlaAnchors(sheetStops.value);
        if (focusedOrderId.value == null && defaultCurrentOrderId.value != null) {
            focusedOrderId.value = defaultCurrentOrderId.value;
            mapSelectedIds.value = [defaultCurrentOrderId.value];
        }
    } catch (err) {
        sheet.value = null;
        toast.error(err instanceof Error ? err.message : "Не удалось открыть лист", { context: "delivery" });
    }
}

async function softReload() {
    if (!sheetId.value) {
        return;
    }
    try {
        const next = await getRouteSheet(sheetId.value);
        mergeSheet(next);
    } catch {
        /* soft — без toast */
    }
}

function goBack() {
    router.push({ name: "courier-deliveries" });
}

async function startRoute() {
    if (!sheetId.value || !canStartRoute.value) {
        return;
    }
    const courierId = Number(employee.value?.id);
    if (!Number.isFinite(courierId) || courierId < 1) {
        toast.error("Не удалось определить курьера смены", { context: "delivery" });
        return;
    }
    try {
        const next = await actionApi.run(() =>
            takeRouteSheet(sheetId.value, { courier_id: courierId }),
        );
        mergeSheet(next);
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось начать маршрут", {
            context: "delivery",
        });
    }
}

/**
 * @param {number|string} orderId
 */
function askDelivered(orderId) {
    const stop = sheetStops.value.find((row) => Number(row?.order_id) === Number(orderId));
    const current = String(stop?.order?.payment_method ?? stop?.order?.payment?.method ?? "cash");
    deliverOrderId.value = Number(orderId);
    deliverPaymentMethod.value = PAYMENT_OPTIONS.some((row) => row.value === current)
        ? current
        : "cash";
    deliverOpen.value = true;
}

async function confirmDelivered() {
    if (!sheetId.value || !deliverOrderId.value) {
        return;
    }
    if (!deliverPaymentMethod.value) {
        toast.error("Выбери способ оплаты", { context: "delivery" });
        return;
    }
    const orderId = deliverOrderId.value;
    deliverOpen.value = false;
    try {
        const next = await actionApi.run(() =>
            settleStop(sheetId.value, orderId, {
                outcome: "delivered",
                payment_method: deliverPaymentMethod.value,
            }),
        );
        mergeSheet(next);
        focusedOrderId.value = null;
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось закрыть остановку", { context: "delivery" });
    }
}

function askWriteOff(orderId) {
    writeOffOrderId.value = Number(orderId);
    writeOffReason.value = "";
    writeOffOpen.value = true;
}

async function confirmWriteOff() {
    if (!String(writeOffReason.value).trim()) {
        toast.error("Нужна причина списания", { context: "delivery" });
        return;
    }
    if (!sheetId.value || !writeOffOrderId.value) {
        return;
    }
    const orderId = writeOffOrderId.value;
    writeOffOpen.value = false;
    try {
        const next = await actionApi.run(() =>
            settleStop(sheetId.value, orderId, {
                outcome: "written_off",
                reason: writeOffReason.value.trim(),
            }),
        );
        mergeSheet(next);
        focusedOrderId.value = null;
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось списать заказ", { context: "delivery" });
    }
}

function syncFullscreenState() {
    const active =
        document.fullscreenElement === mapShell.value ||
        document.webkitFullscreenElement === mapShell.value;
    mapFullscreen.value = Boolean(active);
    nextTick(() => {
        mapRef.value?.refreshViewport?.();
    });
}

async function toggleMapFullscreen() {
    const el = mapShell.value;
    if (!el) {
        return;
    }

    try {
        if (mapFullscreen.value) {
            if (document.exitFullscreen) {
                await document.exitFullscreen();
            } else if (document.webkitExitFullscreen) {
                document.webkitExitFullscreen();
            }
            return;
        }

        if (el.requestFullscreen) {
            await el.requestFullscreen();
        } else if (el.webkitRequestFullscreen) {
            el.webkitRequestFullscreen();
        } else {
            toast.error("Полноэкранный режим недоступен на этом устройстве", { context: "delivery" });
        }
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось открыть карту на весь экран", {
            context: "delivery",
        });
    }
}

async function loadBranchCity() {
    if (!branchId.value) {
        branchCity.value = "";
        return;
    }
    try {
        const branch = await getBranch(branchId.value);
        branchCity.value = String(branch?.city ?? "").trim();
    } catch {
        branchCity.value = "";
    }
}

function onDocumentPointerDown(event) {
    if (routeMenuKey.value == null) {
        return;
    }
    const target = event.target;
    if (!(target instanceof Node)) {
        return;
    }
    const root = document.querySelector(`[data-route-menu="${routeMenuKey.value}"]`);
    if (root?.contains(target)) {
        return;
    }
    routeMenuKey.value = null;
}

watch(sheetId, () => {
    focusedOrderId.value = null;
    mapSelectedIds.value = [];
    load();
});

watch(branchId, () => {
    loadBranchCity();
});

watch(defaultCurrentOrderId, (id) => {
    if (focusedOrderId.value == null && id != null) {
        focusedOrderId.value = id;
        mapSelectedIds.value = [id];
    }
});

useOpsListSync({
    match: (payload) => matchCourierSheet(sheetId.value)(payload),
    onSync: () => {
        void softReload();
    },
});

function refreshSlaTick() {
    nowTick.value = Date.now();
}

onMounted(async () => {
    slaTickTimer = setInterval(refreshSlaTick, SLA_TICK_MS);
    fullscreenSupported.value = Boolean(
        document.documentElement.requestFullscreen ||
            document.documentElement.webkitRequestFullscreen,
    );
    document.addEventListener("fullscreenchange", syncFullscreenState);
    document.addEventListener("webkitfullscreenchange", syncFullscreenState);
    document.addEventListener("pointerdown", onDocumentPointerDown, true);
    if (!auth.bootstrapped) {
        await auth.bootstrap();
    }
    await load();
    await loadBranchCity();
});

onBeforeUnmount(() => {
    if (slaTickTimer) {
        clearInterval(slaTickTimer);
        slaTickTimer = null;
    }
    document.removeEventListener("fullscreenchange", syncFullscreenState);
    document.removeEventListener("webkitfullscreenchange", syncFullscreenState);
    document.removeEventListener("pointerdown", onDocumentPointerDown, true);
    if (document.fullscreenElement || document.webkitFullscreenElement) {
        try {
            document.exitFullscreen?.();
            document.webkitExitFullscreen?.();
        } catch {
            /* noop */
        }
    }
});
</script>

<template>
    <div class="bo-page flex flex-col gap-4 sm:gap-6 lg:gap-8">
        <header class="flex flex-col gap-3 sm:gap-5">
            <!-- Row 1: назад слева · старт + маршрут листа справа -->
            <div class="flex flex-wrap items-center justify-between gap-2">
                <UiButton class="!h-11 shrink-0 !bg-white/10 !text-bo-fg" @click="goBack">
                    К листам
                </UiButton>
                <div class="flex min-w-0 flex-wrap items-center justify-end gap-2">
                    <UiButton
                        v-if="canStartRoute"
                        class="!h-11 shrink-0 !bg-bo-accent"
                        :disabled="actionApi.loading || detailApi.loading"
                        @click="startRoute"
                    >
                        Начать маршрут
                    </UiButton>
                    <div class="relative shrink-0" data-route-menu="sheet">
                        <UiButton
                            class="!h-11 !bg-white/10 !text-bo-fg"
                            :disabled="!canOpenSheetRoute"
                            :title="
                                canOpenSheetRoute
                                    ? 'Маршрут по остановкам'
                                    : 'Нет координат/адреса для маршрута'
                            "
                            @click="toggleRouteMenu('sheet')"
                        >
                            Маршрут листа ▾
                        </UiButton>
                        <div
                            v-if="routeMenuKey === 'sheet'"
                            class="absolute right-0 z-40 mt-2 min-w-[11rem] border border-bo-border bg-bo-elevated py-1 shadow-bo"
                        >
                            <button
                                type="button"
                                class="flex h-11 w-full items-center px-4 text-left text-sm text-bo-fg hover:bg-white/[0.06] disabled:opacity-40"
                                :disabled="!canOpenSheetYandex"
                                @click="openSheetRoute('yandex')"
                            >
                                Яндекс
                            </button>
                            <button
                                type="button"
                                class="flex h-11 w-full items-center px-4 text-left text-sm text-bo-fg hover:bg-white/[0.06] disabled:opacity-40"
                                :disabled="!canOpenSheetTwoGis"
                                @click="openSheetRoute('2gis')"
                            >
                                2ГИС
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Метаданные с воздухом -->
            <div class="flex flex-col gap-3">
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="text-xl font-semibold tracking-tight text-bo-fg sm:text-2xl">
                        Лист #{{ sheetId || "—" }}
                    </h1>
                    <UiBadge
                        v-if="sheet"
                        :variant="sheetStatusVariant(sheet.status)"
                        :text="sheetStatusLabel(sheet.status)"
                    />
                </div>
                <p v-if="sheet && progressLabel" class="text-sm text-bo-muted">
                    {{ progressLabel }}
                </p>
                <p v-if="canStartRoute" class="text-sm leading-relaxed text-bo-muted">
                    {{ startRouteHint }}
                </p>
                <p v-else-if="sheet" class="text-sm leading-relaxed text-bo-muted">
                    {{ sheetHint(sheet) }}
                </p>
            </div>
        </header>

        <p v-if="detailApi.loading && !sheet" class="text-sm text-bo-muted">Загрузка…</p>

        <template v-else-if="sheet">
            <!-- Mobile: компактная карта сверху → стопы. Desktop: карта слева, стопы справа. -->
            <div class="flex flex-col gap-4 lg:grid lg:grid-cols-5 lg:items-start lg:gap-6">
                <div class="order-1 lg:col-span-2">
                    <div
                        ref="mapShell"
                        class="relative overflow-hidden border border-bo-border bg-bo-field"
                        :class="mapFullscreen ? 'h-full w-full' : 'h-44 sm:h-56 lg:h-[22rem]'"
                    >
                        <RouteOrdersMap
                            ref="mapRef"
                            :orders="mapOrders"
                            :selected-ids="mapSelectedIds"
                            :bias-city="branchCity"
                        />
                        <div class="absolute bottom-3 right-3 z-20 flex flex-wrap justify-end gap-2">
                            <UiButton
                                v-if="fullscreenSupported"
                                class="!h-11 !bg-bo-surface/95 !text-bo-fg shadow-bo"
                                @click="toggleMapFullscreen"
                            >
                                {{ mapFullscreen ? "Свернуть" : "На весь экран" }}
                            </UiButton>
                        </div>
                    </div>
                </div>

                <div class="order-2 space-y-4 lg:col-span-3">
                    <h2 class="text-sm font-medium text-bo-muted">Остановки</h2>

                    <article
                        v-for="stop in displayStops"
                        :key="`${stop.order_id}-${stop.position}`"
                        class="border border-bo-border transition-colors"
                        :class="[
                            isStopExpanded(stop.order_id)
                                ? 'border-bo-accent/50 bg-bo-elevated shadow-bo'
                                : isStopDone(stop)
                                  ? 'bg-bo-elevated/40 opacity-70'
                                  : 'bg-bo-elevated',
                        ]"
                    >
                        <!-- Compact header (всегда) -->
                        <button
                            type="button"
                            class="flex w-full items-start gap-3 px-4 py-3 text-left"
                            @click="selectStop(stop.order_id)"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p
                                        class="min-w-0 flex-1 text-base font-semibold tracking-tight"
                                        :class="isStopDone(stop) ? 'text-bo-muted' : 'text-bo-fg'"
                                    >
                                        {{ stop.position }}.
                                        {{ stop.order?.number || `Заказ #${stop.order_id}` }}
                                    </p>
                                    <SlaCountdownChip
                                        v-if="stopOrderSlaText(stop)"
                                        class="ml-auto shrink-0"
                                        :text="stopOrderSlaText(stop)"
                                        :tone="stopOrderSlaTone(stop)"
                                        title="Осталось по заказу"
                                    />
                                </div>
                                <div class="mt-1.5">
                                    <UiBadge
                                        :variant="stopOutcomeVariant(stop.outcome)"
                                        :text="stopOutcomeLabel(stop.outcome)"
                                    />
                                </div>
                                <p
                                    v-if="!isStopExpanded(stop.order_id)"
                                    class="mt-2 truncate text-sm"
                                    :class="isStopDone(stop) ? 'text-bo-muted' : 'text-bo-fg'"
                                >
                                    {{ stopStreetLine(stop) }}
                                </p>
                            </div>
                            <div class="shrink-0 pt-0.5" @click.stop>
                                <OrderNotesTrigger
                                    :order-id="stop.order_id"
                                    :order-status="stop.order?.status || ''"
                                    :initial-notes="stop.order?.notes ?? []"
                                    :notes-count="Number(stop.order?.notes_count ?? 0)"
                                />
                            </div>
                        </button>

                        <!-- Expanded body -->
                        <div
                            v-if="isStopExpanded(stop.order_id)"
                            class="space-y-3 border-t border-bo-border px-4 pb-4 pt-3"
                        >
                            <div>
                                <p class="text-base font-medium text-bo-fg">
                                    {{ stopStreetLine(stop) }}
                                </p>
                                <p
                                    v-if="stopAccessLine(stop)"
                                    class="mt-1 text-sm font-medium text-amber-200/90"
                                >
                                    {{ stopAccessLine(stop) }}
                                </p>
                            </div>

                            <p
                                v-if="stopDeliveryComment(stop)"
                                class="border-l-2 border-bo-accent bg-bo-accent/10 px-3 py-2 text-sm text-bo-fg"
                            >
                                {{ stopDeliveryComment(stop) }}
                            </p>

                            <p class="text-sm text-bo-muted">
                                {{ stop.order?.client?.name || "—" }}
                                <template v-if="stop.order?.client?.phone">
                                    · {{ stop.order.client.phone }}
                                </template>
                            </p>
                            <p class="text-sm text-bo-muted">
                                Оплата:
                                {{
                                    paymentMethodLabel(
                                        stop.order?.payment_method ?? stop.order?.payment?.method,
                                    )
                                }}
                            </p>
                            <p v-if="stop.reason" class="text-sm text-bo-muted">
                                Причина: {{ stop.reason }}
                            </p>

                            <!-- Primary row -->
                            <div class="flex flex-wrap gap-2 pt-1">
                                <a
                                    v-if="
                                        stop.order?.client?.phone &&
                                        clientPhoneHref(stop.order.client.phone)
                                    "
                                    :href="clientPhoneHref(stop.order.client.phone)"
                                    class="inline-flex h-11 min-w-[7rem] items-center justify-center border border-bo-border bg-white/10 px-4 text-sm font-medium text-bo-fg hover:bg-white/[0.08]"
                                >
                                    Позвонить
                                </a>

                                <div
                                    class="relative"
                                    :data-route-menu="`stop-${stop.order_id}`"
                                >
                                    <UiButton
                                        class="!h-11 !bg-white/10 !text-bo-fg"
                                        :disabled="!canOpenStopAnyRoute(stop)"
                                        @click.stop="toggleRouteMenu(`stop-${stop.order_id}`)"
                                    >
                                        Маршрут
                                    </UiButton>
                                    <div
                                        v-if="routeMenuKey === `stop-${stop.order_id}`"
                                        class="absolute left-0 z-40 mt-1 min-w-[10rem] border border-bo-border bg-bo-elevated py-1 shadow-bo"
                                    >
                                        <button
                                            type="button"
                                            class="flex h-11 w-full items-center px-4 text-left text-sm text-bo-fg hover:bg-white/[0.06] disabled:opacity-40"
                                            :disabled="!canOpenStopRoute(stop, 'yandex')"
                                            @click="openStopRoute(stop, 'yandex')"
                                        >
                                            Яндекс
                                        </button>
                                        <button
                                            type="button"
                                            class="flex h-11 w-full items-center px-4 text-left text-sm text-bo-fg hover:bg-white/[0.06] disabled:opacity-40"
                                            :disabled="!canOpenStopRoute(stop, '2gis')"
                                            @click="openStopRoute(stop, '2gis')"
                                        >
                                            2ГИС
                                        </button>
                                    </div>
                                </div>

                                <UiButton
                                    class="!h-11 !bg-white/10 !text-bo-fg"
                                    :disabled="!pointHasCoords(stopToRoutePoint(stop))"
                                    :title="
                                        pointHasCoords(stopToRoutePoint(stop))
                                            ? 'Показать точку на карте'
                                            : 'Нет координат точки'
                                    "
                                    @click="showStopOnMap(stop.order_id)"
                                >
                                    На карте
                                </UiButton>
                            </div>

                            <!-- Thumb zone: close actions -->
                            <div
                                v-if="isInDelivery && stopIsOpen(stop.outcome)"
                                class="grid grid-cols-2 gap-2 pt-2"
                            >
                                <UiButton
                                    class="!h-12 !bg-emerald-600"
                                    :disabled="actionApi.loading"
                                    @click="askDelivered(stop.order_id)"
                                >
                                    Доставлен
                                </UiButton>
                                <UiButton
                                    class="!h-12 !bg-white/10 !text-bo-fg"
                                    :disabled="actionApi.loading"
                                    @click="askWriteOff(stop.order_id)"
                                >
                                    Списать
                                </UiButton>
                            </div>
                        </div>
                    </article>
                </div>
            </div>
        </template>

        <UiModal :open="deliverOpen" title="Способ оплаты" @close="deliverOpen = false">
            <UiFormField label="Факт оплаты" required>
                <select
                    v-model="deliverPaymentMethod"
                    class="mt-1 h-11 w-full border border-bo-border bg-bo-field px-4 text-sm focus:border-bo-accent focus:outline-none"
                >
                    <option
                        v-for="option in PAYMENT_OPTIONS"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </option>
                </select>
            </UiFormField>
            <template #footer>
                <UiButton class="!h-11 !bg-white/10 !text-bo-fg" @click="deliverOpen = false">
                    Закрыть
                </UiButton>
                <UiButton
                    class="!h-11 !bg-emerald-600"
                    :disabled="actionApi.loading"
                    @click="confirmDelivered"
                >
                    Доставлен
                </UiButton>
            </template>
        </UiModal>

        <UiModal :open="writeOffOpen" title="Списать заказ" @close="writeOffOpen = false">
            <UiFormField label="Причина" required>
                <textarea
                    v-model="writeOffReason"
                    rows="4"
                    class="mt-1 w-full border border-bo-border bg-bo-field px-4 py-3 text-sm focus:border-bo-accent focus:outline-none"
                    placeholder="Почему заказ не доставлен"
                />
            </UiFormField>
            <template #footer>
                <UiButton class="!h-11 !bg-white/10 !text-bo-fg" @click="writeOffOpen = false">
                    Закрыть
                </UiButton>
                <UiButton class="!h-11" :disabled="actionApi.loading" @click="confirmWriteOff">
                    Списать
                </UiButton>
            </template>
        </UiModal>
    </div>
</template>
