<script setup>
import { computed } from "vue";
import {
    formatAddress,
    formatKopecks,
    formatLineRubles,
    orderNumberOf,
    paymentMethodLabel,
} from "../../../../shell/domain/orderStage.js";

const props = defineProps({
    /** @type {'goods'|'fiscal'|null} */
    mode: { type: String, default: null },
    /** @type {Record<string, unknown>|null} */
    order: { type: Object, default: null },
    /** @type {Record<string, unknown>|null} */
    branch: { type: Object, default: null },
});

const isGoods = computed(() => props.mode === "goods");
const isFiscal = computed(() => props.mode === "fiscal");
const visible = computed(() => isGoods.value || isFiscal.value);

const orderNumber = computed(() => orderNumberOf(props.order));

const clientName = computed(() => String(props.order?.client?.name ?? "—"));
const clientPhone = computed(() => String(props.order?.client?.phone ?? "—"));

const delivery = computed(() => {
    const raw = props.order?.delivery;
    return raw && typeof raw === "object" ? raw : null;
});

const isCourier = computed(() => delivery.value?.method === "courier");

const addressText = computed(() => {
    if (!isCourier.value) {
        return "Самовывоз";
    }
    const address = delivery.value?.address;
    return formatAddress(address) || "—";
});

const lines = computed(() => {
    const cartLines = props.order?.cart?.lines;
    if (Array.isArray(cartLines)) {
        return cartLines;
    }
    return Array.isArray(props.order?.lines) ? props.order.lines : [];
});

const printedAt = computed(() => new Date().toLocaleString("ru-RU"));

const createdAt = computed(() => {
    const raw = props.order?.created_at;
    if (!raw) {
        return "—";
    }
    try {
        return new Date(raw).toLocaleString("ru-RU");
    } catch {
        return String(raw);
    }
});

const branchTitle = computed(() => {
    const name = String(props.branch?.name ?? "").trim();
    if (name) {
        return name;
    }
    const id = Number(props.order?.branch_id);
    return Number.isFinite(id) && id > 0 ? `Филиал #${id}` : "Gangsta Sushi";
});

const paymentLabel = computed(() =>
    paymentMethodLabel(String(props.order?.payment_method ?? props.order?.payment?.method ?? "")),
);

const itemsTotal = computed(() => {
    const rubles = props.order?.totals?.items_total_rubles;
    if (rubles != null && !Number.isNaN(Number(rubles))) {
        return `${Number(rubles)} ₽`;
    }
    return formatKopecks(props.order?.totals?.items_total);
});

const deliveryTotal = computed(() => {
    const rubles = props.order?.totals?.delivery_fee_rubles;
    if (rubles != null && !Number.isNaN(Number(rubles))) {
        const n = Number(rubles);
        return n <= 0 ? "Бесплатно" : `${n} ₽`;
    }
    const kopecks = Number(props.order?.totals?.delivery_fee ?? delivery.value?.fee_kopecks ?? 0);
    if (!Number.isFinite(kopecks) || kopecks <= 0) {
        return "Бесплатно";
    }
    return formatKopecks(kopecks);
});

const grandTotal = computed(() => {
    const rubles = props.order?.totals?.grand_total_rubles;
    if (rubles != null && !Number.isNaN(Number(rubles))) {
        return `${Number(rubles)} ₽`;
    }
    return formatKopecks(props.order?.totals?.grand_total);
});

/**
 * @param {Record<string, unknown>} line
 */
function lineName(line) {
    return String(line.product_name ?? line.name ?? "Позиция");
}

/**
 * @param {Record<string, unknown>} line
 */
function lineQty(line) {
    return Math.max(1, Number(line.quantity) || 1);
}

/**
 * @param {Record<string, unknown>} line
 */
function lineSum(line) {
    if (line.line_total_rubles != null) {
        return `${Number(line.line_total_rubles)} ₽`;
    }
    return formatLineRubles(line);
}
</script>

<template>
    <div
        v-if="visible"
        class="bo-print-root"
        :class="{
            'bo-print-root--goods': isGoods,
            'bo-print-root--fiscal': isFiscal,
        }"
        aria-hidden="true"
    >
        <div v-if="isGoods" class="bo-print-sheet bo-print-sheet--goods">
            <header class="bo-print-sheet__head">
                <div class="bo-print-sheet__brand">{{ branchTitle }}</div>
                <div class="bo-print-sheet__title">Товарный чек</div>
                <div class="bo-print-sheet__meta">Заказ {{ orderNumber }}</div>
                <div class="bo-print-sheet__meta">Создан: {{ createdAt }}</div>
                <div class="bo-print-sheet__meta">Печать: {{ printedAt }}</div>
            </header>

            <section class="bo-print-sheet__block">
                <div><strong>Клиент:</strong> {{ clientName }}</div>
                <div><strong>Телефон:</strong> {{ clientPhone }}</div>
                <div><strong>Получение:</strong> {{ addressText }}</div>
                <div><strong>Оплата:</strong> {{ paymentLabel }}</div>
            </section>

            <table class="bo-print-sheet__table">
                <thead>
                    <tr>
                        <th>Позиция</th>
                        <th class="num">Кол-во</th>
                        <th class="num">Сумма</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(line, idx) in lines" :key="`g-${idx}`">
                        <td>{{ lineName(line) }}</td>
                        <td class="num">{{ lineQty(line) }}</td>
                        <td class="num">{{ lineSum(line) }}</td>
                    </tr>
                </tbody>
            </table>

            <section class="bo-print-sheet__totals">
                <div class="row"><span>Товары</span><span>{{ itemsTotal }}</span></div>
                <div v-if="isCourier" class="row">
                    <span>Доставка</span><span>{{ deliveryTotal }}</span>
                </div>
                <div class="row row--grand"><span>Итого</span><span>{{ grandTotal }}</span></div>
            </section>
        </div>

        <div v-else-if="isFiscal" class="bo-print-sheet bo-print-sheet--fiscal">
            <div class="bo-print-sheet__brand">{{ branchTitle }}</div>
            <div class="bo-print-sheet__title">Кассовый чек</div>
            <div class="bo-print-sheet__muted">Нефискальный бланк</div>
            <div class="bo-print-sheet__rule" />

            <div class="bo-print-sheet__meta">{{ orderNumber }}</div>
            <div class="bo-print-sheet__meta">{{ createdAt }}</div>
            <div class="bo-print-sheet__meta">{{ clientName }}</div>
            <div class="bo-print-sheet__meta">{{ clientPhone }}</div>
            <div class="bo-print-sheet__meta">{{ addressText }}</div>
            <div class="bo-print-sheet__rule" />

            <div v-for="(line, idx) in lines" :key="`f-${idx}`" class="bo-print-sheet__line">
                <div class="bo-print-sheet__line-name">{{ lineName(line) }}</div>
                <div class="bo-print-sheet__line-row">
                    <span>× {{ lineQty(line) }}</span>
                    <span>{{ lineSum(line) }}</span>
                </div>
            </div>

            <div class="bo-print-sheet__rule" />
            <div v-if="isCourier" class="bo-print-sheet__line-row">
                <span>Доставка</span>
                <span>{{ deliveryTotal }}</span>
            </div>
            <div class="bo-print-sheet__line-row bo-print-sheet__line-row--grand">
                <span>ИТОГО</span>
                <span>{{ grandTotal }}</span>
            </div>
            <div class="bo-print-sheet__line-row">
                <span>Оплата</span>
                <span>{{ paymentLabel }}</span>
            </div>
            <div class="bo-print-sheet__rule" />
            <div class="bo-print-sheet__muted">Печать {{ printedAt }}</div>
            <div class="bo-print-sheet__muted">Без ККТ · 80 мм</div>
        </div>
    </div>
</template>

<style>
@media screen {
    .bo-print-root {
        position: absolute;
        left: -10000px;
        top: 0;
        width: 1px;
        height: 1px;
        overflow: hidden;
        opacity: 0;
        pointer-events: none;
    }
}

@media print {
    body * {
        visibility: hidden !important;
    }

    .bo-print-root,
    .bo-print-root * {
        visibility: visible !important;
    }

    .bo-print-root {
        position: absolute !important;
        left: 0 !important;
        top: 0 !important;
        width: 100% !important;
        height: auto !important;
        overflow: visible !important;
        opacity: 1 !important;
        pointer-events: auto !important;
        background: #fff !important;
        color: #000 !important;
    }

    .bo-print-root--fiscal {
        width: 80mm !important;
        max-width: 80mm !important;
    }

    .bo-print-root--goods {
        width: 100% !important;
        max-width: 180mm !important;
        padding: 8mm !important;
    }

    .bo-print-sheet {
        font-family: "PT Mono", "Courier New", monospace;
        font-size: 12px;
        line-height: 1.35;
        color: #000;
    }

    .bo-print-sheet--fiscal {
        width: 72mm;
        margin: 0 auto;
        font-size: 11px;
    }

    .bo-print-sheet__brand {
        font-weight: 700;
        text-align: center;
        font-size: 14px;
    }

    .bo-print-sheet__title {
        text-align: center;
        font-weight: 700;
        margin-top: 4px;
        text-transform: uppercase;
        letter-spacing: 0.04em;
    }

    .bo-print-sheet__muted {
        text-align: center;
        font-size: 10px;
        margin-top: 2px;
    }

    .bo-print-sheet__meta {
        margin-top: 2px;
    }

    .bo-print-sheet__head {
        margin-bottom: 10px;
    }

    .bo-print-sheet__block {
        margin: 10px 0;
    }

    .bo-print-sheet__table {
        width: 100%;
        border-collapse: collapse;
        margin: 10px 0;
    }

    .bo-print-sheet__table th,
    .bo-print-sheet__table td {
        border-bottom: 1px solid #ccc;
        padding: 4px 0;
        text-align: left;
        vertical-align: top;
    }

    .bo-print-sheet__table .num {
        text-align: right;
        white-space: nowrap;
        padding-left: 8px;
    }

    .bo-print-sheet__totals .row {
        display: flex;
        justify-content: space-between;
        gap: 12px;
        margin-top: 4px;
    }

    .bo-print-sheet__totals .row--grand {
        font-weight: 700;
        margin-top: 8px;
        border-top: 1px solid #000;
        padding-top: 6px;
    }

    .bo-print-sheet__rule {
        border-top: 1px dashed #000;
        margin: 8px 0;
    }

    .bo-print-sheet__line {
        margin: 6px 0;
    }

    .bo-print-sheet__line-name {
        word-break: break-word;
    }

    .bo-print-sheet__line-row {
        display: flex;
        justify-content: space-between;
        gap: 8px;
        margin-top: 2px;
    }

    .bo-print-sheet__line-row--grand {
        font-weight: 700;
        font-size: 13px;
        margin-top: 6px;
    }

    @page {
        margin: 4mm;
    }
}
</style>

