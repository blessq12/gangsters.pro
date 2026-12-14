<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { storeToRefs } from "pinia";
import { ensureClient } from "../../../api/clients.js";
import { getBranch } from "../../../api/company.js";
import {
    acceptOrder,
    cancelOrder,
    completePickup,
    getOrder,
    storeOrder,
    updateOrder,
    verifyPreorder,
} from "../../../api/orders.js";
import { getTicket, markTicketLinePacked } from "../../../api/production.js";
import GiftPickModal from "../components/order/GiftPickModal.vue";
import OrderCartPanel from "../components/order/OrderCartPanel.vue";
import OrderClientBlock from "../components/order/OrderClientBlock.vue";
import OrderDeliveryBlock from "../components/order/OrderDeliveryBlock.vue";
import OrderGiftBar from "../components/order/OrderGiftBar.vue";
import OrderPackChecklist from "../components/order/OrderPackChecklist.vue";
import OrderPaymentBlock from "../components/order/OrderPaymentBlock.vue";
import OrderQuoteTotals from "../components/order/OrderQuoteTotals.vue";
import OrderWorkspaceHeader from "../components/order/OrderWorkspaceHeader.vue";
import OrderWorkspacePrint from "../components/order/OrderWorkspacePrint.vue";
import { OrderNotesTrigger } from "../../../shell/modules/orderNotes/index.js";
import ShellIcon from "../../../shell/components/ShellIcon.vue";
import UiButton from "../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../shell/components/ui/UiCard.vue";
import UiConfirmDialog from "../../../shell/components/ui/UiConfirmDialog.vue";
import UiFormField from "../../../shell/components/ui/UiFormField.vue";
import UiModal from "../../../shell/components/ui/UiModal.vue";
import { useApi } from "../../../shell/composables/useApi.js";
import { useBranchMenu } from "../../../shell/composables/useBranchMenu.js";
import { mapQuoteLinesToUpdate, useOrderQuote } from "../../../shell/composables/useOrderQuote.js";
import { useToast } from "../../../shell/composables/useToast.js";
import {
    administratorCommands,
    formatPreorderRemaining,
    isClosedOrder,
    orderNumberOf,
    orderStatusLabel,
    orderStatusVariant,
} from "../../../shell/domain/orderStage.js";
import { formatSlaRemaining, slaCountdownTone, SLA_TICK_MS } from "../../../shell/domain/slaClock.js";
import { suggestAddressFromDaData } from "../../../shell/geo/dadataSuggest.js";
import { isRuPhoneComplete } from "../../../shell/phone/ruPhone.js";
import { useAuthStore } from "../../../shell/store/authStore.js";
import { useOrderWorkspaceStore } from "../../../shell/store/orderWorkspaceStore.js";

const route = useRoute();
const router = useRouter();
const toast = useToast();
const auth = useAuthStore();
const { employee } = storeToRefs(auth);
const workspace = useOrderWorkspaceStore();
const {
    form,
    cart,
    giftDecision,
    complementSelections,
    mode,
    orderId,
    sourceOrder,
    isReadonly,
} = storeToRefs(workspace);

const detailApi = useApi();
const actionApi = useApi();
const saveApi = useApi();
const ensureApi = useApi();
const ticketApi = useApi();
const { menuApi, categories, loadMenu } = useBranchMenu();

/** Плоский список меню для дропдауна в корзине. */
const menuItems = computed(() => {
    /** @type {Array<Record<string, unknown>>} */
    const flat = [];
    for (const category of categories.value) {
        for (const item of category.items || []) {
            flat.push(item);
        }
    }
    return flat;
});

const branch = ref(/** @type {Record<string, unknown>|null} */ (null));
const ticket = ref(null);
const giftModalOpen = ref(false);
/** После выбора подарка на submit — продолжить create/save без mid-edit цикла. */
const awaitingGiftSubmit = ref(false);
/** @type {import('vue').Ref<'goods'|'fiscal'|null>} */
const printMode = ref(null);
const printMenuOpen = ref(false);
const printMenuRoot = ref(/** @type {HTMLElement|null} */ (null));
const PICKUP_PAYMENT_OPTIONS = [
    { value: "cash", label: "Наличные" },
    { value: "card_courier", label: "Карта курьеру" },
    { value: "card_online", label: "Карта онлайн" },
];

const confirmOpen = ref(false);
/** Тик для SLA-счётчика заказа в шапке. */
const nowTick = ref(Date.now());
/** @type {ReturnType<typeof setInterval> | null} */
let slaTickTimer = null;
const orderSlaAnchor = ref(Date.now());
const orderSlaBaseSeconds = ref(/** @type {number|null} */ (null));
const cancelOpen = ref(false);
const pickupOpen = ref(false);
const pickupPaymentMethod = ref("cash");
const fieldErrors = reactive(/** @type {Record<string, string>} */ ({}));
let suppressWatchers = false;
const audits = computed(() => {
    const list = sourceOrder.value?.audits;
    return Array.isArray(list) ? list : [];
});

const routeOrderId = computed(() => {
    if (route.name === "administrator-order-new") {
        return null;
    }
    const id = Number(route.params.id);
    return Number.isFinite(id) && id > 0 ? id : null;
});

const isCreateRoute = computed(() => route.name === "administrator-order-new");

const branchId = computed(() => {
    const fromOrder = Number(sourceOrder.value?.branch_id);
    if (Number.isFinite(fromOrder) && fromOrder > 0) {
        return fromOrder;
    }
    const raw = employee.value?.branch_id;
    const id = Number(raw);
    return Number.isFinite(id) && id > 0 ? id : null;
});

const branchCity = computed(() => String(branch.value?.city ?? form.value.city ?? "").trim());

const headerTitle = computed(() => {
    if (mode.value === "create") {
        return "Новый заказ";
    }
    if (sourceOrder.value) {
        return orderNumberOf(sourceOrder.value);
    }
    return orderId.value ? `Заказ #${orderId.value}` : "Заказ";
});

const primaryLabel = computed(() => {
    if (mode.value === "create") {
        return "Создать заказ";
    }
    if (mode.value === "edit") {
        return "Сохранить";
    }
    return "";
});

const commands = computed(() => {
    if (mode.value === "create" || !sourceOrder.value) {
        return [];
    }
    return administratorCommands(sourceOrder.value);
});

const showPack = computed(() => mode.value === "edit" && sourceOrder.value?.status === "ready");
const showNotesButton = computed(() => mode.value !== "create" && orderId.value != null);
const showPrintActions = computed(() => mode.value !== "create" && sourceOrder.value != null);
const showRepeat = computed(
    () => mode.value !== "create" && isClosedOrder(sourceOrder.value?.status),
);

/** Ошибка поля «Адрес» (street/house/coords/zone) — одно поле как на public. */
const addressError = computed(
    () => fieldErrors.street || fieldErrors.house || fieldErrors.address || "",
);

/** Геокод есть — quote может отдать итоговую доставку. */
const deliveryReady = computed(
    () => form.value.method === "courier" && form.value.lat !== "" && form.value.lng !== "",
);

/** Слот предзаказа: form или snapshot заказа. */
const scheduledAtRaw = computed(() =>
    String(form.value.scheduled_at || sourceOrder.value?.scheduled_at || "").trim(),
);

/**
 * Отдельный badge «Предзаказ» только если статус уже не preorder,
 * но слот задан (после confirm и т.п.). При status=preorder хватает status badge.
 */
const preorderLabel = computed(() => {
    if (!scheduledAtRaw.value) {
        return "";
    }
    if (sourceOrder.value?.status === "preorder") {
        return "";
    }
    return "Предзаказ";
});

const preorderTime = computed(() => {
    const raw = scheduledAtRaw.value;
    if (!raw) {
        return "";
    }
    const date = new Date(raw);
    if (Number.isNaN(date.getTime())) {
        return raw;
    }
    const now = new Date();
    const sameYear = date.getFullYear() === now.getFullYear();
    const dayMonth = date.toLocaleString("ru-RU", {
        day: "2-digit",
        month: "2-digit",
        ...(sameYear ? {} : { year: "numeric" }),
    });
    const time = date.toLocaleString("ru-RU", {
        hour: "2-digit",
        minute: "2-digit",
    });
    return `${dayMonth} ${time}`;
});

/** Статика на открытии/смене слота — без тика раз в 30с. */
const preorderRemaining = computed(() => {
    if (sourceOrder.value?.status !== "preorder") {
        return "";
    }
    return formatPreorderRemaining(scheduledAtRaw.value);
});

const preorderOverdue = computed(() => {
    const text = preorderRemaining.value;
    return text.startsWith("просрочен") || text === "слот наступил";
});

const confirmDialogTitle = computed(() =>
    sourceOrder.value?.status === "preorder" ? "Верифицировать предзаказ?" : "Подтвердить заказ?",
);

const confirmDialogMessage = computed(() =>
    sourceOrder.value?.status === "preorder"
        ? "После звонка клиенту заказ станет подтверждённым предзаказом. На кухню он уйдёт автоматически по расписанию."
        : "Филиал уже на заказе. Появятся тикет в очереди и платёж в ожидании.",
);

const orderSlaText = computed(() => {
    void nowTick.value;
    const base = orderSlaBaseSeconds.value;
    if (base === null || base === undefined) {
        return "";
    }
    const elapsed = Math.floor((Date.now() - orderSlaAnchor.value) / 1000);
    return formatSlaRemaining(base - elapsed);
});

const orderSlaTone = computed(() => {
    void nowTick.value;
    const base = orderSlaBaseSeconds.value;
    if (base === null || base === undefined) {
        return "ok";
    }
    const elapsed = Math.floor((Date.now() - orderSlaAnchor.value) / 1000);
    const remaining = base - elapsed;
    return slaCountdownTone(remaining, remaining < 0);
});

const initialNotes = computed(() => {
    const list = sourceOrder.value?.notes;
    return Array.isArray(list) ? list : [];
});

const {
    quoteApi,
    quote,
    freeComplementLines,
    giftLines,
    giftCandidates,
    giftEligible,
    complementEntitled,
    complementOffers,
    totals,
    quoteInZone,
    refreshQuote,
    scheduleQuote,
    clearQuote,
} = useOrderQuote({
    buildBody: (options) => workspace.buildCheckoutBody(branchId.value, options),
    canQuote: () => {
        if (!branchId.value || workspace.cart.length === 0) {
            return false;
        }
        if (form.value.method === "courier") {
            const hasCoords = form.value.lat !== "" && form.value.lng !== "";
            const hasStreetHouse =
                form.value.street.trim() !== "" && form.value.house.trim() !== "";
            if (!hasCoords || !hasStreetHouse) {
                return false;
            }
        }
        return true;
    },
    onError: (message) => toast.error(message, { context: "orders" }),
});

/**
 * gift/complement из снимка заказа — когда live quote null или mid-edit без gift.
 * @param {'gift'|'complement'} lineType
 */
function linesFromSourceOrder(lineType) {
    const lines = Array.isArray(sourceOrder.value?.cart?.lines)
        ? sourceOrder.value.cart.lines
        : [];
    return lines.filter((line) => String(line?.line_type ?? "") === lineType);
}

/** Live quote gift, иначе снимок (mid-edit includeGift=false → quote без gift). */
const displayGiftLines = computed(() =>
    giftLines.value.length > 0 ? giftLines.value : linesFromSourceOrder("gift"),
);

/** Live complements; при quote=null — из снимка, чтобы UI не «пустел» после create. */
const displayFreeComplementLines = computed(() => {
    if (quote.value != null) {
        return freeComplementLines.value;
    }
    return linesFromSourceOrder("complement");
});

const addressZoneStatus = computed(() => {
    if (form.value.method !== "courier") {
        return "";
    }
    if (form.value.lat === "" || form.value.lng === "") {
        return "";
    }
    if (!quote.value) {
        return quoteApi.loading ? "Проверяем зону…" : "";
    }
    if (quoteInZone.value === true) {
        return "В зоне доставки";
    }
    if (quoteInZone.value === false) {
        return "Адрес вне зоны доставки";
    }
    return "";
});

function clearErrors() {
    Object.keys(fieldErrors).forEach((key) => {
        delete fieldErrors[key];
    });
}

function validateForm() {
    clearErrors();
    if (workspace.cart.length === 0) {
        fieldErrors.lines = "Добавь позиции из меню";
    }
    if (!isRuPhoneComplete(form.value.phone)) {
        fieldErrors.phone = "Введи полный номер";
    }
    if (!String(form.value.name).trim()) {
        fieldErrors.name = "Обязательное поле";
    }
    if (form.value.method === "courier") {
        if (!String(form.value.street).trim()) {
            fieldErrors.street = "Укажи улицу";
        }
        if (!String(form.value.house).trim()) {
            fieldErrors.house = "Укажи дом";
        }
        if (
            !fieldErrors.street &&
            !fieldErrors.house &&
            (form.value.lat === "" || form.value.lng === "")
        ) {
            fieldErrors.street = "Выбери адрес из подсказок";
        }
        if (!fieldErrors.street && !fieldErrors.house && quoteInZone.value === false) {
            fieldErrors.street = "Адрес вне зоны доставки";
        }
    }
    if (!form.value.payment_method) {
        fieldErrors.payment_method = "Обязательное поле";
    }
    if (String(form.value.scheduled_at || "").trim()) {
        const slot = new Date(form.value.scheduled_at);
        if (Number.isNaN(slot.getTime())) {
            fieldErrors.scheduled_at = "Некорректная дата";
        } else if (slot.getTime() <= Date.now()) {
            fieldErrors.scheduled_at = "Слот должен быть в будущем";
        }
    }
    return Object.keys(fieldErrors).length === 0;
}

/**
 * @param {{ id: number, name: string, phone: string }} client
 */
function onSelectClient(client) {
    form.value.clientId = client.id;
    form.value.name = client.name;
    form.value.phone = client.phone;
    scheduleQuote();
}

function onClearClient() {
    form.value.clientId = null;
    form.value.name = "";
    form.value.phone = "";
    clearQuote();
}

/**
 * @param {unknown} value
 * @returns {number|null}
 */
function toCoordOrNull(value) {
    if (value === "" || value === null || value === undefined) {
        return null;
    }
    const number = Number(value);
    return Number.isFinite(number) ? number : null;
}

/**
 * Адрес из карточки клиента → только delivery.
 * Без lat/lng валидатор орёт «обязательные поля» — дотягиваем coords через ДаДату.
 * @param {Record<string, unknown>} address
 */
async function onApplyClientAddress(address) {
    form.value.method = "courier";

    const street = String(address.street ?? "").trim();
    const house = String(address.house ?? "").trim();
    const city = branchCity.value;
    let lat = toCoordOrNull(address.latitude ?? address.lat);
    let lng = toCoordOrNull(address.longitude ?? address.lng);

    if ((lat === null || lng === null) && street && house && city) {
        try {
            const hits = await suggestAddressFromDaData({
                query: [city, street, house].filter(Boolean).join(", "),
                city,
                limit: 8,
            });
            const hit =
                hits.find(
                    (row) =>
                        row.lat != null &&
                        row.lng != null &&
                        String(row.street || "").trim() &&
                        String(row.house || "").trim(),
                ) ?? hits.find((row) => row.lat != null && row.lng != null);
            if (hit) {
                lat = hit.lat;
                lng = hit.lng;
            }
        } catch (err) {
            toast.error(
                err instanceof Error ? err.message : "Не удалось уточнить координаты адреса",
                { context: "orders" },
            );
        }
    } else if ((lat === null || lng === null) && street && house && !city) {
        toast.error("Нет города филиала — не удалось уточнить координаты адреса", { context: "orders" });
    }

    onAddressUpdate({
        city,
        street,
        house,
        entrance: String(address.entrance ?? ""),
        floor: String(address.floor ?? ""),
        apartment: String(address.apartment ?? ""),
        latitude: lat === null ? "" : lat,
        longitude: lng === null ? "" : lng,
    });

    if (form.value.lat === "" || form.value.lng === "") {
        toast.error("У адреса нет координат — выбери адрес из подсказок", { context: "orders" });
    }
}

/**
 * Прошлый заказ → корзина + delivery + payment, клиент сохраняется.
 * @param {Record<string, unknown>} order
 */
function onApplyClientOrder(order) {
    if (!order || typeof order !== "object") {
        return;
    }
    workspace.applyOrderSnapshot(order, { keepClient: true });
    scheduleQuote();
}

/**
 * @param {Record<string, unknown>} address
 */
function onAddressUpdate(address) {
    form.value.city = branchCity.value;
    if (address.street !== undefined) {
        form.value.street = address.street || "";
        delete fieldErrors.street;
    }
    if (address.house !== undefined) {
        form.value.house = address.house || "";
        delete fieldErrors.house;
    }
    if (address.entrance !== undefined) {
        form.value.entrance = address.entrance || "";
    }
    if (address.floor !== undefined) {
        form.value.floor = address.floor || "";
    }
    if (address.apartment !== undefined) {
        form.value.apartment = address.apartment || "";
    }
    if (address.latitude !== undefined) {
        form.value.lat =
            address.latitude === "" || address.latitude === null ? "" : String(address.latitude);
        delete fieldErrors.street;
    }
    if (address.longitude !== undefined) {
        form.value.lng =
            address.longitude === "" || address.longitude === null ? "" : String(address.longitude);
        delete fieldErrors.street;
    }
    scheduleQuote();
}

async function ensureClientRecord() {
    if (!validateForm() && (fieldErrors.name || fieldErrors.phone)) {
        toast.error("Проверьте клиента", { context: "orders" });
        return false;
    }
    try {
        const result = await ensureApi.run(() =>
            ensureClient({
                name: form.value.name.trim(),
                phone: form.value.phone.trim(),
            }),
        );
        const client = result?.client;
        if (!client?.id) {
            throw new Error("Клиент не получен");
        }
        form.value.clientId = Number(client.id);
        form.value.name = String(client.name ?? form.value.name);
        form.value.phone = String(client.phone ?? form.value.phone);
        return true;
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось сохранить клиента", { context: "orders" });
        return false;
    }
}

async function loadTicket() {
    if (!orderId.value || sourceOrder.value?.status !== "ready") {
        ticket.value = null;
        return;
    }
    try {
        ticket.value = await ticketApi.run(() => getTicket(orderId.value));
    } catch {
        ticket.value = null;
    }
}

async function loadBranch() {
    if (!branchId.value) {
        branch.value = null;
        return;
    }
    try {
        branch.value = await getBranch(branchId.value);
        const city = String(branch.value?.city ?? "").trim();
        if (city) {
            form.value.city = city;
        }
    } catch {
        branch.value = null;
    }
}

async function bootstrapCreate() {
    suppressWatchers = true;
    if (!workspace.active || workspace.mode !== "create") {
        // hydrateRepeat уже выставил create — не сбрасываем
        if (!(workspace.active && workspace.mode === "create" && workspace.cart.length > 0)) {
            workspace.activateCreate();
        }
    } else if (workspace.cart.length === 0) {
        workspace.mode = "create";
        workspace.orderId = null;
        workspace.sourceOrder = null;
    }
    clearQuote();
    ticket.value = null;
    await Promise.all([
        loadBranch(),
        loadMenu(branchId.value).catch((err) => {
            toast.error(err instanceof Error ? err.message : "Не удалось загрузить меню", { context: "orders" });
        }),
    ]);
    workspace.enrichSetCompositionFromMenu(menuItems.value);
    queueMicrotask(() => {
        suppressWatchers = false;
        scheduleQuote();
    });
}

async function bootstrapExisting(id) {
    suppressWatchers = true;
    try {
        const order = await detailApi.run(() => getOrder(id));
        const nextMode = order?.status === "delivered" ? "view" : "edit";
        workspace.hydrateFromOrder(order, nextMode);
        clearQuote();
        await Promise.all([
            loadBranch(),
            loadMenu(branchId.value).catch((err) => {
                toast.error(err instanceof Error ? err.message : "Не удалось загрузить меню", { context: "orders" });
            }),
            loadTicket(),
        ]);
        workspace.enrichSetCompositionFromMenu(menuItems.value);
        queueMicrotask(() => {
            suppressWatchers = false;
            scheduleQuote();
        });
    } catch (err) {
        suppressWatchers = false;
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить заказ", { context: "orders" });
        router.push({ name: "administrator-live-orders" });
    }
}

async function bootstrap() {
    if (!auth.bootstrapped) {
        await auth.bootstrap();
    }
    if (isCreateRoute.value) {
        await bootstrapCreate();
        return;
    }
    if (!routeOrderId.value) {
        toast.error("Некорректный заказ", { context: "orders" });
        router.push({ name: "administrator-live-orders" });
        return;
    }
    await bootstrapExisting(routeOrderId.value);
}

async function submitPrimary() {
    if (mode.value === "view") {
        return;
    }
    if (!validateForm()) {
        toast.error("Проверьте обязательные поля", { context: "orders" });
        return;
    }
    const clientOk = await ensureClientRecord();
    if (!clientOk) {
        return;
    }

    try {
        // Финальная корзина без подарка — eligibility для модалки.
        const preview = await refreshQuote({ includeGift: false });
        if (!preview) {
            toast.error("Не удалось рассчитать заказ", { context: "orders" });
            return;
        }

        const eligible = Boolean(preview?.benefits?.gift_eligible);
        if (!eligible) {
            giftDecision.value = null;
        } else if (giftDecision.value === null) {
            awaitingGiftSubmit.value = true;
            giftModalOpen.value = true;
            return;
        }

        await commitOrderAfterGift();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось сохранить", { context: "orders" });
    }
}

/** Quote/store уже с gift_product_id (number | null при decline). */
async function commitOrderAfterGift() {
    const fresh = await refreshQuote({ includeGift: true });
    if (!fresh) {
        toast.error("Не удалось рассчитать заказ", { context: "orders" });
        return;
    }

    if (mode.value === "create") {
        const body = {
            ...workspace.buildCheckoutBody(branchId.value, { includeGift: true }),
            client_request_id: workspace.clientRequestId,
        };
        const created = await saveApi.run(() => storeOrder(body));
        workspace.reset();
        awaitingGiftSubmit.value = false;
        const id = created?.id ?? created?.order?.id;
        if (id) {
            router.push({ name: "administrator-order", params: { id: String(id) } });
            return;
        }
        router.push({ name: "administrator-live-orders" });
        return;
    }

    const quoteCartLines = Array.isArray(fresh?.cart?.lines) ? fresh.cart.lines : [];
    const lines = mapQuoteLinesToUpdate(quoteCartLines);
    if (lines.length === 0) {
        toast.error("Не удалось пересчитать состав заказа", { context: "orders" });
        return;
    }

    /** @type {Record<string, unknown>} */
    const payload = {
        client: {
            id: form.value.clientId,
            name: form.value.name.trim(),
            phone: form.value.phone.trim(),
        },
        payment_method: form.value.payment_method,
        change_from_rubles: null,
        scheduled_at: form.value.scheduled_at.trim() || null,
        lines,
    };

    if (form.value.method === "courier") {
        payload.delivery = {
            method: "courier",
            zone_id: fresh?.delivery?.zone_id ?? sourceOrder.value?.delivery?.zone_id ?? null,
            fee_kopecks: Number(
                fresh?.totals?.delivery_fee ??
                    fresh?.delivery?.delivery_fee_kopecks ??
                    sourceOrder.value?.delivery?.fee_kopecks ??
                    0,
            ),
            address: {
                street: form.value.street.trim(),
                house: form.value.house.trim(),
                entrance: form.value.entrance.trim() || null,
                floor: form.value.floor.trim() || null,
                apartment: form.value.apartment.trim() || null,
                comment: null,
                lat: form.value.lat === "" ? null : Number(form.value.lat),
                lng: form.value.lng === "" ? null : Number(form.value.lng),
            },
        };
    } else {
        payload.delivery = { method: "pickup", fee_kopecks: 0, address: null };
    }

    const updated = await saveApi.run(() => updateOrder(orderId.value, payload));
    const nextMode = updated?.status === "delivered" ? "view" : "edit";
    suppressWatchers = true;
    workspace.hydrateFromOrder(updated, nextMode);
    awaitingGiftSubmit.value = false;
    await loadTicket();
    queueMicrotask(() => {
        suppressWatchers = false;
        scheduleQuote();
    });
}

/**
 * @param {'goods'|'fiscal'} mode
 */
function printReceipt(mode) {
    printMenuOpen.value = false;
    if (!sourceOrder.value) {
        toast.error("Сохрани заказ перед печатью", { context: "orders" });
        return;
    }
    printMode.value = mode;
    const clear = () => {
        printMode.value = null;
        window.removeEventListener("afterprint", clear);
    };
    window.addEventListener("afterprint", clear);
    requestAnimationFrame(() => {
        window.print();
        window.setTimeout(clear, 1000);
    });
}

function togglePrintMenu() {
    printMenuOpen.value = !printMenuOpen.value;
}

/**
 * @param {MouseEvent} event
 */
function onPrintMenuDocumentClick(event) {
    if (!printMenuOpen.value) {
        return;
    }
    const target = event.target;
    if (!(target instanceof Node)) {
        return;
    }
    if (printMenuRoot.value?.contains(target)) {
        return;
    }
    printMenuOpen.value = false;
}

function goBack() {
    if (mode.value === "create") {
        workspace.reset();
    }
    router.push({ name: "administrator-live-orders" });
}

function repeatOrder() {
    if (!sourceOrder.value) {
        return;
    }
    workspace.hydrateRepeat(sourceOrder.value);
    router.push({ name: "administrator-order-new" });
}

function onCommand(id) {
    if (id === "confirm") {
        confirmOpen.value = true;
        return;
    }
    if (id === "pickup") {
        const current = String(form.value.payment_method ?? "cash");
        pickupPaymentMethod.value = PICKUP_PAYMENT_OPTIONS.some((option) => option.value === current)
            ? current
            : "cash";
        pickupOpen.value = true;
        return;
    }
    if (id === "toRoute") {
        router.push({ name: "administrator-logistics" });
        return;
    }
    if (id === "cancel") {
        cancelOpen.value = true;
    }
}

async function submitConfirm() {
    confirmOpen.value = false;
    const verify = sourceOrder.value?.status === "preorder";
    try {
        const updated = await actionApi.run(() =>
            verify ? verifyPreorder(orderId.value) : acceptOrder(orderId.value),
        );
        workspace.hydrateFromOrder(updated, updated?.status === "delivered" ? "view" : "edit");
        if (!verify) {
            await loadTicket();
        } else {
            ticket.value = null;
        }
    } catch (err) {
        toast.error(
            err instanceof Error
                ? err.message
                : verify
                  ? "Не удалось верифицировать"
                  : "Не удалось подтвердить",
            { context: "orders" },
        );
    }
}

async function submitCancel() {
    cancelOpen.value = false;
    try {
        const updated = await actionApi.run(() => cancelOrder(orderId.value));
        workspace.hydrateFromOrder(updated, "view");
        ticket.value = null;
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось отменить", { context: "orders" });
    }
}

async function submitPickup() {
    if (!pickupPaymentMethod.value) {
        toast.error("Выбери способ оплаты", { context: "orders" });
        return;
    }
    const method = pickupPaymentMethod.value;
    pickupOpen.value = false;
    try {
        const updated = await actionApi.run(() =>
            completePickup(orderId.value, {
                payment_method: method,
            }),
        );
        workspace.hydrateFromOrder(updated, "view");
        ticket.value = null;
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось выдать", { context: "orders" });
    }
}

async function onPackLine(line) {
    if (!line?.id || !orderId.value) {
        return;
    }
    try {
        ticket.value = await actionApi.run(() => markTicketLinePacked(orderId.value, line.id));
        const updated = await detailApi.run(() => getOrder(orderId.value));
        workspace.hydrateFromOrder(updated, updated?.status === "delivered" ? "view" : "edit");
        if (updated?.status !== "ready") {
            ticket.value = null;
        }
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось отметить сборку", { context: "orders" });
    }
}

function onGiftPick(productId) {
    giftDecision.value = Number(productId);
    giftModalOpen.value = false;
    if (awaitingGiftSubmit.value) {
        awaitingGiftSubmit.value = false;
        commitOrderAfterGift().catch((err) => {
            toast.error(err instanceof Error ? err.message : "Не удалось сохранить", { context: "orders" });
        });
    }
}

function onGiftDecline() {
    giftDecision.value = "declined";
    giftModalOpen.value = false;
    if (awaitingGiftSubmit.value) {
        awaitingGiftSubmit.value = false;
        commitOrderAfterGift().catch((err) => {
            toast.error(err instanceof Error ? err.message : "Не удалось сохранить", { context: "orders" });
        });
    }
}

function onGiftModalClose() {
    giftModalOpen.value = false;
    awaitingGiftSubmit.value = false;
}

function onAddToCart(item) {
    if (isReadonly.value) {
        return;
    }
    workspace.addToCart(item);
}

function onChangeQty(key, delta) {
    if (isReadonly.value) {
        return;
    }
    workspace.changeQty(key, delta);
}

function onRemoveLine(key) {
    if (isReadonly.value) {
        return;
    }
    workspace.removeLine(key);
}

function onChangeComplementQty(productId, quantity) {
    if (isReadonly.value) {
        return;
    }
    workspace.setComplementSelection(productId, quantity, complementEntitled.value);
    scheduleQuote();
}

watch(
    () => [route.name, route.params.id],
    () => {
        bootstrap();
    },
);

watch(
    () => workspace.cartSignature,
    () => {
        if (suppressWatchers || isReadonly.value) {
            return;
        }
        scheduleQuote();
    },
);

watch(
    () => workspace.complementSelectionsSignature,
    () => {
        if (suppressWatchers || isReadonly.value) {
            return;
        }
        scheduleQuote();
    },
);

watch(
    [complementEntitled, complementOffers],
    ([entitled, offers]) => {
        if (suppressWatchers || isReadonly.value) {
            return;
        }
        const ids = (Array.isArray(offers) ? offers : [])
            .map((row) => Number(row.product_id ?? row.id))
            .filter((id) => Number.isFinite(id) && id > 0);
        workspace.syncComplementSelections(entitled, ids);
    },
    { deep: true },
);

watch(
    () => [
        form.value.method,
        form.value.payment_method,
        form.value.scheduled_at,
        form.value.clientId,
    ],
    () => {
        if (!suppressWatchers && !isReadonly.value) {
            scheduleQuote();
        }
    },
);

watch(
    sourceOrder,
    (order) => {
        const sla = /** @type {{ order_remaining_seconds?: number|null }} */ (order?.sla ?? {});
        const secs = sla.order_remaining_seconds ?? null;
        orderSlaBaseSeconds.value =
            secs === null || secs === undefined ? null : Number(secs);
        orderSlaAnchor.value = Date.now();
        nowTick.value = Date.now();
    },
    { immediate: true },
);

onMounted(() => {
    bootstrap();
    slaTickTimer = setInterval(() => {
        nowTick.value = Date.now();
    }, SLA_TICK_MS);
    document.addEventListener("click", onPrintMenuDocumentClick);
});
onUnmounted(() => {
    if (slaTickTimer) {
        clearInterval(slaTickTimer);
        slaTickTimer = null;
    }
    document.removeEventListener("click", onPrintMenuDocumentClick);
});
</script>

<template>
    <div class="bo-page space-y-3 lg:space-y-4">
        <OrderWorkspaceHeader
            :title="headerTitle"
            :status-label="sourceOrder ? orderStatusLabel(sourceOrder.status) : ''"
            :status-variant="sourceOrder ? orderStatusVariant(sourceOrder.status) : 'neutral'"
            :preorder-label="preorderLabel"
            :preorder-time="preorderTime"
            :preorder-remaining="preorderRemaining"
            :preorder-overdue="preorderOverdue"
            :order-sla-text="orderSlaText"
            :order-sla-tone="orderSlaTone"
            back-label="К списку"
            :primary-label="primaryLabel"
            :primary-disabled="saveApi.loading || quoteApi.loading || ensureApi.loading"
            :secondary-label="showRepeat ? 'Повторить' : ''"
            :commands="commands"
            :commands-disabled="actionApi.loading"
            @back="goBack"
            @primary="submitPrimary"
            @secondary="repeatOrder"
            @command="onCommand"
        >
            <template v-if="showPack || showNotesButton || showPrintActions" #actions>
                <OrderPackChecklist
                    v-if="showPack"
                    :lines="ticket?.lines ?? []"
                    :loading="ticketApi.loading"
                    :action-loading="actionApi.loading"
                    :active="showPack"
                    @pack="onPackLine"
                />
                <OrderNotesTrigger
                    v-if="showNotesButton"
                    :order-id="orderId"
                    :order-status="sourceOrder?.status || ''"
                    :initial-notes="initialNotes"
                    :notes-count="initialNotes.length"
                />
                <div v-if="showPrintActions" ref="printMenuRoot" class="relative">
                    <button
                        type="button"
                        class="inline-flex h-11 w-11 items-center justify-center border border-bo-border bg-white/10 text-bo-fg hover:bg-white/[0.08]"
                        :aria-expanded="printMenuOpen"
                        aria-haspopup="menu"
                        aria-label="Печать"
                        @click.stop="togglePrintMenu"
                    >
                        <ShellIcon name="printer" class="h-5 w-5" />
                    </button>
                    <div
                        v-if="printMenuOpen"
                        class="absolute right-0 z-40 mt-2 w-52 border border-bo-border bg-bo-elevated py-1 shadow-bo-lg"
                        role="menu"
                        @click.stop
                    >
                        <button
                            type="button"
                            class="block w-full px-3 py-2.5 text-left text-sm text-bo-fg hover:bg-white/[0.06]"
                            role="menuitem"
                            @click="printReceipt('goods')"
                        >
                            Товарный чек
                        </button>
                        <button
                            type="button"
                            class="block w-full px-3 py-2.5 text-left text-sm text-bo-fg hover:bg-white/[0.06]"
                            role="menuitem"
                            @click="printReceipt('fiscal')"
                        >
                            Кассовый бланк
                        </button>
                    </div>
                </div>
            </template>
        </OrderWorkspaceHeader>

        <OrderWorkspacePrint :mode="printMode" :order="sourceOrder" :branch="branch" />

        <p
            v-if="detailApi.loading && mode !== 'create' && !sourceOrder"
            class="text-sm text-bo-muted"
        >
            Загрузка…
        </p>

        <template v-else>
            <div class="grid gap-4 lg:grid-cols-3">
                <div class="space-y-4 lg:col-span-1">
                    <OrderClientBlock
                        :name="form.name"
                        :phone="form.phone"
                        :client-id="form.clientId"
                        :name-error="fieldErrors.name || ''"
                        :phone-error="fieldErrors.phone || ''"
                        :readonly="isReadonly"
                        @update:name="form.name = $event"
                        @update:phone="form.phone = $event"
                        @select-client="onSelectClient"
                        @clear-client="onClearClient"
                        @apply-address="onApplyClientAddress"
                        @apply-order="onApplyClientOrder"
                    />
                    <OrderDeliveryBlock
                        :method="form.method"
                        :street="form.street"
                        :house="form.house"
                        :entrance="form.entrance"
                        :floor="form.floor"
                        :apartment="form.apartment"
                        :latitude="form.lat"
                        :longitude="form.lng"
                        :branch-city="branchCity"
                        :address-error="addressError"
                        :zone-status="addressZoneStatus"
                        :readonly="isReadonly"
                        @update:method="
                            form.method = $event;
                            scheduleQuote();
                        "
                        @address-update="onAddressUpdate"
                    />
                    <UiCard v-if="audits.length" title="Аудит">
                        <ul class="space-y-2 text-xs text-bo-muted">
                            <li v-for="audit in audits" :key="audit.id">
                                {{ audit.created_at }}
                                · правки: {{ (audit.changes ?? []).map((c) => c.field).join(", ") }}
                            </li>
                        </ul>
                    </UiCard>
                </div>

                <div class="space-y-4 lg:col-span-2">
                    <OrderPaymentBlock
                        :payment-method="form.payment_method"
                        :scheduled-at="form.scheduled_at"
                        :payment-error="fieldErrors.payment_method || ''"
                        :schedule-error="fieldErrors.scheduled_at || ''"
                        :readonly="isReadonly"
                        @update:payment-method="form.payment_method = $event"
                        @update:scheduled-at="
                            form.scheduled_at = $event;
                            delete fieldErrors.scheduled_at;
                        "
                    />
                    <UiCard title="Корзина">
                        <p v-if="fieldErrors.lines" class="mb-2 text-xs text-red-300">
                            {{ fieldErrors.lines }}
                        </p>
                        <OrderCartPanel
                            :cart="cart"
                            :free-complement-lines="displayFreeComplementLines"
                            :gift-lines="displayGiftLines"
                            :complement-offers="complementOffers"
                            :complement-selections="complementSelections"
                            :complement-entitled="complementEntitled"
                            :categories="categories"
                            :menu-items="menuItems"
                            :menu-loading="menuApi.loading"
                            :readonly="isReadonly"
                            @add="onAddToCart"
                            @change-qty="onChangeQty"
                            @remove="onRemoveLine"
                            @change-complement-qty="onChangeComplementQty"
                        />
                        <OrderGiftBar
                            class="mt-3"
                            :gift-eligible="giftEligible"
                        />
                        <OrderQuoteTotals
                            class="mt-3"
                            :cart-count="workspace.cartCount"
                            :items-rubles="totals.items"
                            :delivery-rubles="totals.delivery"
                            :grand-rubles="totals.grand"
                            :loading="quoteApi.loading"
                            :show-delivery="form.method === 'courier'"
                            :delivery-ready="deliveryReady && quote != null"
                        />
                    </UiCard>
                </div>
            </div>
        </template>

        <GiftPickModal
            :open="giftModalOpen"
            :candidates="giftCandidates"
            @close="onGiftModalClose"
            @pick="onGiftPick"
            @decline="onGiftDecline"
        />

        <UiConfirmDialog
            :open="confirmOpen"
            :title="confirmDialogTitle"
            :message="confirmDialogMessage"
            @confirm="submitConfirm"
            @cancel="confirmOpen = false"
        />
        <UiModal :open="pickupOpen" title="Способ оплаты" @close="pickupOpen = false">
            <p class="mb-3 text-sm text-bo-muted">
                Заказ станет выданным, платёж — оплаченным.
            </p>
            <UiFormField label="Факт оплаты" required>
                <select
                    v-model="pickupPaymentMethod"
                    class="mt-1 h-11 w-full border border-bo-border bg-bo-field px-4 text-sm focus:border-bo-accent focus:outline-none"
                >
                    <option
                        v-for="option in PICKUP_PAYMENT_OPTIONS"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </option>
                </select>
            </UiFormField>
            <template #footer>
                <UiButton class="!h-11 !bg-white/10 !text-bo-fg" @click="pickupOpen = false">
                    Закрыть
                </UiButton>
                <UiButton
                    class="!h-11 !bg-emerald-600"
                    :disabled="actionApi.loading"
                    @click="submitPickup"
                >
                    Выдать
                </UiButton>
            </template>
        </UiModal>
        <UiConfirmDialog
            :open="cancelOpen"
            title="Отменить заказ?"
            message="Отмена закроет тикет, остановку маршрутного листа и платёж."
            @confirm="submitCancel"
            @cancel="cancelOpen = false"
        />
    </div>
</template>
