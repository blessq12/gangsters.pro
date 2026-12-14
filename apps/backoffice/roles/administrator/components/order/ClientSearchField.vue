<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { getClient, listClients } from "../../../../api/clients.js";
import { getOrder } from "../../../../api/orders.js";
import { useApi } from "../../../../shell/composables/useApi.js";
import { useToast } from "../../../../shell/composables/useToast.js";
import {
    formatAddress,
    orderNumberOf,
    orderStatusLabel,
    orderStatusVariant,
} from "../../../../shell/domain/orderStage.js";
import {
    formatRuPhoneCanonical,
    isRuPhoneComplete,
    normalizeRuPhoneDigits,
} from "../../../../shell/phone/ruPhone.js";
import UiBadge from "../../../../shell/components/ui/UiBadge.vue";
import UiFormField from "../../../../shell/components/ui/UiFormField.vue";
import UiInput from "../../../../shell/components/ui/UiInput.vue";

const SEARCH_MIN_DIGITS = 4;
/** Фикс высоты истории — карточка клиента не разъезжается. */
const HISTORY_MAX_PX = 220;

const props = defineProps({
    name: { type: String, default: "" },
    phone: { type: String, default: "" },
    clientId: { type: [Number, String, null], default: null },
    nameError: { type: String, default: "" },
    phoneError: { type: String, default: "" },
});

const emit = defineEmits([
    "update:name",
    "update:phone",
    "select-client",
    "clear-client",
    "apply-address",
    "apply-order",
]);

const toast = useToast();
const searchApi = useApi();
const detailApi = useApi();
const orderApi = useApi();

const hits = ref(/** @type {Array<Record<string, unknown>>} */ ([]));
const open = ref(false);
const searching = ref(false);
/** Цифры последнего поиска. */
const lastSearchedDigits = ref("");
let timer = /** @type {ReturnType<typeof setTimeout>|null} */ (null);

const addresses = ref(/** @type {Array<Record<string, unknown>>} */ ([]));
const orders = ref(/** @type {Array<Record<string, unknown>>} */ ([]));
const detailLoadedForId = ref(/** @type {number|null} */ (null));
/** @type {'addresses'|'orders'} */
const historyTab = ref("addresses");

const phoneAnchor = ref(/** @type {HTMLElement|null} */ (null));
const dropdownStyle = ref(/** @type {Record<string, string>} */ ({}));

const nameModel = computed({
    get: () => props.name,
    set: (value) => emit("update:name", value),
});

const phoneModel = computed({
    get: () => props.phone,
    set: (value) => emit("update:phone", value),
});

const selected = computed(() => props.clientId != null && props.clientId !== "");

const phoneDigits = computed(() => normalizeRuPhoneDigits(props.phone));

const phoneComplete = computed(() => isRuPhoneComplete(props.phone));

/** Полный номер искали, хитов нет — режим нового клиента. */
const showNewClient = computed(
    () =>
        !selected.value &&
        phoneComplete.value &&
        lastSearchedDigits.value === phoneDigits.value &&
        !searching.value &&
        hits.value.length === 0,
);

function updateDropdownPosition() {
    const el = phoneAnchor.value;
    if (!el || !open.value) {
        return;
    }
    const rect = el.getBoundingClientRect();
    dropdownStyle.value = {
        position: "fixed",
        top: `${Math.round(rect.bottom + 4)}px`,
        left: `${Math.round(rect.left)}px`,
        width: `${Math.round(rect.width)}px`,
        zIndex: "80",
    };
}

function closeHits() {
    open.value = false;
}

/**
 * @param {KeyboardEvent} event
 */
function onDocKeydown(event) {
    if (event.key === "Escape") {
        closeHits();
    }
}

/**
 * @param {MouseEvent} event
 */
function onDocPointerDown(event) {
    if (!open.value) {
        return;
    }
    const target = event.target;
    if (!(target instanceof Node)) {
        return;
    }
    if (phoneAnchor.value?.contains(target)) {
        return;
    }
    const panel = document.getElementById("bo-client-search-hits");
    if (panel?.contains(target)) {
        return;
    }
    closeHits();
}

watch(
    () => props.phone,
    (value) => {
        if (selected.value) {
            return;
        }
        if (timer) {
            clearTimeout(timer);
        }
        timer = setTimeout(() => runSearch(value), 280);
    },
);

watch(
    () => props.clientId,
    (id) => {
        if (!id) {
            addresses.value = [];
            orders.value = [];
            detailLoadedForId.value = null;
            historyTab.value = "addresses";
            return;
        }
        closeHits();
        hits.value = [];
        lastSearchedDigits.value = "";
        const numericId = Number(id);
        if (Number.isFinite(numericId) && numericId > 0 && detailLoadedForId.value !== numericId) {
            loadClientDetail(numericId);
        }
    },
    { immediate: true },
);

watch([phoneComplete, hits, selected], () => {
    if (selected.value) {
        return;
    }
    if (!phoneComplete.value || hits.value.length > 0) {
        if (props.name) {
            emit("update:name", "");
        }
    }
});

watch(open, async (isOpen) => {
    if (!isOpen) {
        return;
    }
    await nextTick();
    updateDropdownPosition();
});

onMounted(() => {
    document.addEventListener("keydown", onDocKeydown);
    document.addEventListener("pointerdown", onDocPointerDown, true);
    window.addEventListener("resize", updateDropdownPosition);
    window.addEventListener("scroll", updateDropdownPosition, true);
});

onBeforeUnmount(() => {
    if (timer) {
        clearTimeout(timer);
    }
    document.removeEventListener("keydown", onDocKeydown);
    document.removeEventListener("pointerdown", onDocPointerDown, true);
    window.removeEventListener("resize", updateDropdownPosition);
    window.removeEventListener("scroll", updateDropdownPosition, true);
});

/**
 * @param {string|null|undefined} value
 */
async function runSearch(value) {
    const digits = normalizeRuPhoneDigits(value);
    if (digits.length < SEARCH_MIN_DIGITS) {
        hits.value = [];
        open.value = false;
        searching.value = false;
        lastSearchedDigits.value = "";
        return;
    }

    searching.value = true;
    try {
        const payload = await searchApi.run(() => listClients({ q: digits, limit: 8, offset: 0 }));
        const items = Array.isArray(payload?.items) ? payload.items : [];
        hits.value = items;
        open.value = items.length > 0;
        lastSearchedDigits.value = digits;
        if (open.value) {
            await nextTick();
            updateDropdownPosition();
        }
    } catch {
        hits.value = [];
        open.value = false;
        lastSearchedDigits.value = digits;
    } finally {
        searching.value = false;
    }
}

/**
 * @param {number} id
 */
async function loadClientDetail(id) {
    try {
        const payload = await detailApi.run(() => getClient(id));
        const client = payload?.client ?? null;
        addresses.value = Array.isArray(client?.addresses) ? client.addresses : [];
        orders.value = (Array.isArray(payload?.orders) ? payload.orders : []).map((order) => ({
            id: order.id,
            number: orderNumberOf(order),
            status: order.status,
            total: order.total != null ? `${order.total} ₽` : "—",
            created_at: order.created_at,
            lines: Array.isArray(order.lines) ? order.lines : [],
        }));
        detailLoadedForId.value = id;
        historyTab.value = addresses.value.length > 0 ? "addresses" : "orders";
    } catch (err) {
        addresses.value = [];
        orders.value = [];
        detailLoadedForId.value = null;
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить клиента");
    }
}

/**
 * @param {Record<string, unknown>} client
 */
function pick(client) {
    const rawPhone = String(client.phone ?? "");
    const formatted = formatRuPhoneCanonical(rawPhone) || rawPhone;
    emit("select-client", {
        id: Number(client.id),
        name: String(client.name ?? ""),
        phone: formatted,
    });
    hits.value = [];
    closeHits();
    lastSearchedDigits.value = "";
}

function clearSelected() {
    emit("clear-client");
    hits.value = [];
    closeHits();
    lastSearchedDigits.value = "";
    addresses.value = [];
    orders.value = [];
    detailLoadedForId.value = null;
    historyTab.value = "addresses";
}

/**
 * @param {Record<string, unknown>} address
 */
function addressLabel(address) {
    const formatted = formatAddress(address);
    if (formatted) {
        return formatted;
    }
    return String(address?.title || address?.id || "Адрес");
}

/**
 * @param {Record<string, unknown>} address
 */
function onPickAddress(address) {
    emit("apply-address", {
        street: String(address.street ?? ""),
        house: String(address.house ?? ""),
        entrance: String(address.entrance ?? ""),
        floor: String(address.floor ?? ""),
        apartment: String(address.apartment ?? ""),
        latitude: address.lat != null && address.lat !== "" ? address.lat : "",
        longitude: address.lng != null && address.lng !== "" ? address.lng : "",
    });
}

/**
 * @param {{ id: number|string }} row
 */
async function onPickOrder(row) {
    if (!row?.id) {
        return;
    }
    try {
        const order = await orderApi.run(() => getOrder(row.id));
        emit("apply-order", order);
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить заказ");
    }
}

function formatOrderDate(value) {
    if (!value) {
        return "—";
    }
    try {
        return new Date(value).toLocaleString("ru-RU");
    } catch {
        return String(value);
    }
}

/**
 * @param {{ name?: string, quantity?: number, line_type?: string }} line
 */
function lineTitle(line) {
    const name = String(line?.name || "").trim() || "Позиция";
    const qty = Math.max(1, Number(line?.quantity) || 1);
    const type = String(line?.line_type || "regular");
    const suffix =
        type === "gift" ? " · подарок" : type === "complement" ? " · комплект" : type === "set" ? " · набор" : "";
    return `${name} × ${qty}${suffix}`;
}
</script>

<template>
    <form class="min-w-0 space-y-3" autocomplete="off" @submit.prevent>
        <div
            v-if="selected"
            class="flex min-w-0 items-center justify-between gap-2 border border-bo-border bg-bo-field px-3 py-2 text-sm"
        >
            <div class="min-w-0">
                <div class="truncate text-bo-fg">
                    {{ name || "Клиент" }}
                </div>
                <div class="truncate text-xs text-bo-muted">{{ phone || "—" }} · выбранный клиент</div>
            </div>
            <button
                type="button"
                class="shrink-0 text-sm text-bo-muted underline-offset-2 hover:text-bo-fg hover:underline"
                @click="clearSelected"
            >
                Сбросить
            </button>
        </div>

        <template v-else>
            <UiFormField label="Телефон" required :error="phoneError">
                <div ref="phoneAnchor">
                    <UiInput
                        v-model="phoneModel"
                        type="tel"
                        name="bo-client-phone"
                        autocomplete="off"
                        placeholder="Начни вводить номер…"
                    />
                </div>
            </UiFormField>

            <Teleport to="body">
                <div
                    v-if="open && hits.length > 0"
                    id="bo-client-search-hits"
                    :style="dropdownStyle"
                    class="max-h-56 overflow-auto border border-bo-border bg-bo-elevated shadow-bo"
                >
                    <button
                        v-for="client in hits"
                        :key="String(client.id)"
                        type="button"
                        class="flex w-full min-w-0 flex-col gap-0.5 overflow-hidden px-3 py-2.5 text-left text-sm transition-colors hover:bg-white/[0.06]"
                        @click="pick(client)"
                    >
                        <span class="truncate text-bo-fg">{{ client.name || "Без имени" }}</span>
                        <span class="truncate text-xs text-bo-muted">{{ client.phone || "—" }}</span>
                    </button>
                </div>
            </Teleport>

            <p
                v-if="searching && phoneDigits.length >= SEARCH_MIN_DIGITS"
                class="text-xs text-bo-muted"
            >
                Ищем клиента…
            </p>

            <template v-if="showNewClient">
                <p class="text-xs text-bo-muted">Клиент не найден — оформим заказ на нового.</p>
                <UiFormField label="Имя" required :error="nameError">
                    <UiInput v-model="nameModel" name="bo-client-name" autocomplete="off" />
                </UiFormField>
            </template>
        </template>

        <template v-if="selected">
            <p v-if="detailApi.loading" class="text-xs text-bo-muted">Загрузка истории…</p>

            <div v-else class="min-w-0 border border-bo-border bg-black/10">
                <div class="flex border-b border-bo-border">
                    <button
                        type="button"
                        class="flex-1 px-3 py-1.5 text-xs font-medium uppercase tracking-wide"
                        :class="
                            historyTab === 'addresses'
                                ? 'bg-white/[0.06] text-bo-fg'
                                : 'text-bo-muted hover:text-bo-fg'
                        "
                        @click="historyTab = 'addresses'"
                    >
                        Адреса
                        <span class="normal-case tracking-normal text-bo-muted">
                            ({{ addresses.length }})
                        </span>
                    </button>
                    <button
                        type="button"
                        class="flex-1 px-3 py-1.5 text-xs font-medium uppercase tracking-wide"
                        :class="
                            historyTab === 'orders'
                                ? 'bg-white/[0.06] text-bo-fg'
                                : 'text-bo-muted hover:text-bo-fg'
                        "
                        @click="historyTab = 'orders'"
                    >
                        Заказы
                        <span class="normal-case tracking-normal text-bo-muted">
                            ({{ orders.length }})
                        </span>
                    </button>
                </div>

                <div class="overflow-y-auto" :style="{ maxHeight: `${HISTORY_MAX_PX}px` }">
                    <template v-if="historyTab === 'addresses'">
                        <ul v-if="addresses.length" class="space-y-1 p-2">
                            <li v-for="address in addresses" :key="String(address.id)" class="min-w-0">
                                <button
                                    type="button"
                                    class="flex w-full min-w-0 items-baseline gap-2 overflow-hidden border border-bo-border bg-black/20 px-3 py-2 text-left text-sm transition-colors hover:border-bo-accent hover:bg-white/[0.04]"
                                    @click="onPickAddress(address)"
                                >
                                    <span class="min-w-0 flex-1 truncate text-bo-fg">{{
                                        addressLabel(address)
                                    }}</span>
                                    <span
                                        v-if="address.is_default"
                                        class="shrink-0 text-xs text-emerald-300"
                                    >
                                        основной
                                    </span>
                                </button>
                            </li>
                        </ul>
                        <p v-else class="px-3 py-3 text-xs text-bo-muted">Сохранённых адресов нет</p>
                    </template>

                    <template v-else>
                        <ul v-if="orders.length" class="space-y-1 p-2">
                            <li v-for="order in orders" :key="String(order.id)" class="min-w-0">
                                <button
                                    type="button"
                                    class="flex w-full min-w-0 flex-col gap-1.5 overflow-hidden border border-bo-border bg-black/20 px-3 py-2 text-left text-sm transition-colors hover:border-bo-accent hover:bg-white/[0.04] disabled:opacity-50"
                                    :disabled="orderApi.loading"
                                    @click="onPickOrder(order)"
                                >
                                    <span class="flex w-full min-w-0 items-center justify-between gap-2">
                                        <span class="min-w-0 truncate text-bo-fg">{{
                                            order.number
                                        }}</span>
                                        <UiBadge
                                            :variant="orderStatusVariant(order.status)"
                                            :text="orderStatusLabel(order.status)"
                                        />
                                    </span>
                                    <span class="flex justify-between gap-2 text-xs text-bo-muted">
                                        <span class="truncate">{{
                                            formatOrderDate(order.created_at)
                                        }}</span>
                                        <span class="shrink-0">{{ order.total }}</span>
                                    </span>
                                    <ul
                                        v-if="order.lines?.length"
                                        class="min-w-0 space-y-0.5 border-t border-bo-border/60 pt-1.5 text-xs text-bo-muted"
                                    >
                                        <li
                                            v-for="(line, idx) in order.lines"
                                            :key="`${order.id}-${idx}`"
                                            class="truncate"
                                            :title="lineTitle(line)"
                                        >
                                            {{ lineTitle(line) }}
                                        </li>
                                    </ul>
                                    <p v-else class="text-xs text-bo-muted">Без позиций</p>
                                </button>
                            </li>
                        </ul>
                        <p v-else class="px-3 py-3 text-xs text-bo-muted">Заказов пока нет</p>
                        <p v-if="orders.length" class="border-t border-bo-border px-3 py-1.5 text-[0.7rem] text-bo-muted">
                            Клик подставит корзину, доставку и оплату
                        </p>
                    </template>
                </div>
            </div>
        </template>
    </form>
</template>
