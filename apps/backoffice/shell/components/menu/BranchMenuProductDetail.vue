<script setup>
import { computed, ref, watch } from "vue";
import UiButton from "../ui/UiButton.vue";

const props = defineProps({
    /** @type {import('vue').PropType<Record<string, unknown>>} */
    item: { type: Object, required: true },
});

/**
 * @typedef {import('../../composables/useBranchMenu.js').BranchMenuSelectPayload} BranchMenuSelectPayload
 */
const emit = defineEmits(["back", "confirm"]);

const kindLabel = computed(() => (props.item?.kind === "set" ? "Набор" : "Товар"));
const hasSizes = computed(
    () => Boolean(props.item?.has_sizes) && Array.isArray(props.item?.sizes) && props.item.sizes.length > 0,
);

/** @type {import('vue').Ref<string>} */
const selectedSizeCode = ref("");

watch(
    () => props.item?.key,
    () => {
        selectedSizeCode.value = hasSizes.value ? String(props.item.sizes[0]?.code || "") : "";
    },
    { immediate: true },
);

const selectedSize = computed(() => {
    if (!hasSizes.value) {
        return null;
    }
    return (
        props.item.sizes.find((size) => String(size.code) === selectedSizeCode.value) || null
    );
});

const priceLabel = computed(() => {
    if (hasSizes.value) {
        const price = selectedSize.value?.price_rubles;
        return price != null ? `${price} ₽` : "—";
    }
    const price = props.item?.price_rubles;
    return price != null && price !== "" ? `${price} ₽` : "—";
});

const imageUrl = computed(() => String(props.item?.image_url || "").trim());

const objectPosition = computed(() => {
    const x = Number(props.item?.image_focus_x);
    const y = Number(props.item?.image_focus_y);
    const fx = Number.isFinite(x) ? x : 50;
    const fy = Number.isFinite(y) ? y : 50;
    return `${fx}% ${fy}%`;
});

const ingredients = computed(() => {
    const rows = Array.isArray(props.item?.ingredients) ? props.item.ingredients : [];
    return rows.map((row) => String(row || "").trim()).filter(Boolean);
});

const techCardParts = computed(() => {
    const raw = String(props.item?.tech_card_text || "").trim();
    if (!raw) {
        return [];
    }
    return raw.split(/\s+/).filter(Boolean);
});

const description = computed(() => String(props.item?.description || "").trim());

const weightLabel = computed(() => {
    if (hasSizes.value && selectedSize.value) {
        const amount = selectedSize.value.amount;
        const unit = selectedSize.value.unit || "";
        if (amount != null && unit) {
            return `${amount} ${unit}`;
        }
        return selectedSize.value.label || "";
    }
    const weight = props.item?.weight;
    if (weight == null || weight === "") {
        return "";
    }
    return `${weight} г`;
});

const composition = computed(() =>
    Array.isArray(props.item?.composition) ? props.item.composition : [],
);

const canConfirm = computed(() => {
    if (props.item?.kind === "set") {
        return true;
    }
    if (hasSizes.value) {
        return Boolean(selectedSize.value?.available !== false && selectedSize.value?.code);
    }
    return true;
});

function onConfirm() {
    if (!canConfirm.value) {
        return;
    }
    /** @type {BranchMenuSelectPayload} */
    const payload =
        props.item.kind === "set"
            ? {
                  kind: "set",
                  id: Number(props.item.id),
                  product_id: Number(props.item.id),
                  name: String(props.item.name || ""),
                  size_code: null,
                  size_label: null,
                  price_rubles: props.item.price_rubles ?? null,
                  price_kopecks: props.item.price_kopecks ?? null,
                  composition: Array.isArray(props.item.composition)
                      ? props.item.composition
                      : [],
              }
            : hasSizes.value
              ? {
                    kind: "product",
                    id: Number(props.item.id),
                    product_id: Number(props.item.id),
                    name: `${props.item.name} · ${selectedSize.value.label}`,
                    size_code: String(selectedSize.value.code),
                    size_label: String(selectedSize.value.label),
                    price_rubles: selectedSize.value.price_rubles ?? null,
                    price_kopecks: selectedSize.value.price_kopecks ?? null,
                }
              : {
                    kind: "product",
                    id: Number(props.item.id),
                    product_id: Number(props.item.id),
                    name: String(props.item.name || ""),
                    size_code: null,
                    size_label: null,
                    price_rubles: props.item.price_rubles ?? null,
                    price_kopecks: props.item.price_kopecks ?? null,
                };
    emit("confirm", payload);
}
</script>

<template>
    <div class="flex h-full min-h-0 flex-col gap-4">
        <button
            type="button"
            class="inline-flex h-9 w-fit items-center px-2 text-sm text-bo-muted transition-colors hover:bg-white/[0.06] hover:text-bo-fg"
            @click="emit('back')"
        >
            ← Назад к списку
        </button>

        <div class="min-h-0 flex-1 overflow-auto">
            <div class="grid gap-5 sm:grid-cols-[minmax(0,14rem)_minmax(0,1fr)]">
                <div class="aspect-square overflow-hidden border border-bo-border bg-bo-field">
                    <img
                        v-if="imageUrl"
                        :src="imageUrl"
                        :alt="String(item.name || '')"
                        class="h-full w-full object-cover"
                        :style="{ objectPosition }"
                    />
                    <div
                        v-else
                        class="flex h-full w-full items-center justify-center text-sm text-bo-muted"
                    >
                        Нет фото
                    </div>
                </div>

                <div class="space-y-4">
                    <div>
                        <h4 class="text-base font-semibold text-bo-fg">
                            {{ item.name }}
                        </h4>
                        <p class="mt-1 text-sm text-bo-muted">
                            {{ kindLabel }} · {{ priceLabel }}
                            <template v-if="weightLabel">· {{ weightLabel }}</template>
                        </p>
                    </div>

                    <div v-if="hasSizes" class="space-y-2">
                        <p class="text-[11px] font-medium uppercase tracking-wide text-bo-muted">
                            Размер порции
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="size in item.sizes"
                                :key="size.code"
                                type="button"
                                class="border px-3 py-2 text-sm transition-colors"
                                :class="
                                    selectedSizeCode === size.code
                                        ? 'border-bo-accent bg-bo-accent/15 text-bo-fg'
                                        : size.available === false
                                          ? 'cursor-not-allowed border-bo-border opacity-40'
                                          : 'border-bo-border text-bo-muted hover:text-bo-fg'
                                "
                                :disabled="size.available === false"
                                @click="selectedSizeCode = size.code"
                            >
                                <span class="font-medium">{{ size.label }}</span>
                                <span class="ml-2 text-bo-muted">{{ size.price_rubles }} ₽</span>
                            </button>
                        </div>
                    </div>

                    <div v-if="description">
                        <p class="text-[11px] font-medium uppercase tracking-wide text-bo-muted">
                            Описание
                        </p>
                        <p class="mt-1 whitespace-pre-wrap text-sm text-bo-fg">
                            {{ description }}
                        </p>
                    </div>

                    <div v-if="composition.length > 0">
                        <p class="text-[11px] font-medium uppercase tracking-wide text-bo-muted">
                            Состав набора
                        </p>
                        <ul class="mt-1 space-y-1 text-sm text-bo-fg">
                            <li v-for="(line, index) in composition" :key="`${line.product_id}-${index}`">
                                {{ line.name || `Товар #${line.product_id}` }}
                                <template v-if="line.size_label"> · {{ line.size_label }}</template>
                                × {{ line.quantity }}
                            </li>
                        </ul>
                    </div>

                    <div v-if="ingredients.length > 0">
                        <p class="text-[11px] font-medium uppercase tracking-wide text-bo-muted">
                            Состав
                        </p>
                        <p class="mt-1 text-sm text-bo-fg">
                            {{ ingredients.join(", ") }}
                        </p>
                    </div>

                    <div v-if="techCardParts.length > 0">
                        <p class="text-[11px] font-medium uppercase tracking-wide text-bo-muted">
                            Техкарта
                            <template v-if="hasSizes && selectedSize">
                                · {{ selectedSize.label }}
                            </template>
                        </p>
                        <p class="mt-1 text-sm text-bo-fg">
                            {{ techCardParts.join(", ") }}
                        </p>
                    </div>

                    <UiButton :disabled="!canConfirm" @click="onConfirm">Выбрать</UiButton>
                </div>
            </div>
        </div>
    </div>
</template>
