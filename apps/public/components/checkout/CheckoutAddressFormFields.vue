<script setup>
import { computed, onBeforeUnmount, ref, watch } from "vue";
import { useAppDesign } from "../../design/useAppDesign";
import { suggestAddressFromDaData } from "../../geo/dadataSuggest.js";
import FormField from "../ui/FormField.vue";

const props = defineProps({
    street: { type: String, default: "" },
    house: { type: String, default: "" },
    entrance: { type: String, default: "" },
    floor: { type: String, default: "" },
    apartment: { type: String, default: "" },
    latitude: { type: [String, Number], default: null },
    longitude: { type: [String, Number], default: null },
    branchCity: { type: String, default: "" },
    streetError: { type: String, default: null },
    houseError: { type: String, default: null },
    showTitle: { type: Boolean, default: false },
    title: { type: String, default: "" },
    showDefaultCheckbox: { type: Boolean, default: false },
    makeDefault: { type: Boolean, default: false },
});

const emit = defineEmits([
    "update:street",
    "update:house",
    "update:entrance",
    "update:floor",
    "update:apartment",
    "update:title",
    "update:makeDefault",
    "apply-suggestion",
    "clear-coords",
]);

const s = useAppDesign().components.checkout.shared;

/**
 * @param {string} street
 * @param {string} house
 */
function formatStreetHouseLine(street, house) {
    const streetPart = String(street ?? "").trim();
    const housePart = String(house ?? "").trim();
    if (streetPart && housePart) {
        return `${streetPart}, ${housePart}`;
    }
    return streetPart || housePart;
}

const addressLine = ref(formatStreetHouseLine(props.street, props.house));
const hits = ref(/** @type {Array<Record<string, unknown>>} */ ([]));
const open = ref(false);
const searching = ref(false);
const suggestError = ref("");
/** @type {ReturnType<typeof setTimeout>|null} */
let timer = null;
let requestToken = 0;
let suppressSuggest = false;
let suppressPropsSync = false;

const hasCoordinates = computed(() => {
    const lat = Number(props.latitude);
    const lng = Number(props.longitude);
    return Number.isFinite(lat) && Number.isFinite(lng);
});

const addressError = computed(() => {
    const street = String(props.streetError || "").trim();
    const house = String(props.houseError || "").trim();
    if (street && house && street !== house) {
        return `${street} ${house}`;
    }
    return street || house || null;
});

const coordsHint = computed(() => {
    if (hasCoordinates.value) {
        return "Адрес выбран";
    }
    if (String(props.street).trim() && String(props.house).trim()) {
        return "Выбери адрес из подсказок — нужны координаты";
    }
    return "Начни вводить — выбери подсказку";
});

/**
 * Ручной ввод: последняя часть после запятой → house, остальное → street.
 * @param {string} value
 */
function splitAddressLine(value) {
    const raw = String(value ?? "").trim();
    if (!raw) {
        return { street: "", house: "" };
    }
    const parts = raw
        .split(",")
        .map((part) => part.trim())
        .filter(Boolean);
    if (parts.length >= 2) {
        return {
            street: parts.slice(0, -1).join(", "),
            house: parts[parts.length - 1],
        };
    }
    return { street: raw, house: "" };
}

function onAddressLineInput(value) {
    const next = String(value ?? "");
    addressLine.value = next;
    emit("clear-coords");
    const split = splitAddressLine(next);
    emit("update:street", split.street);
    emit("update:house", split.house);
    scheduleSuggest(next);
}

async function runSuggest(query) {
    const text = String(query ?? "").trim();
    const city = String(props.branchCity ?? "").trim();
    if (text.length < 2) {
        hits.value = [];
        open.value = false;
        searching.value = false;
        suggestError.value = "";
        return;
    }

    if (!city) {
        hits.value = [];
        open.value = false;
        searching.value = false;
        suggestError.value = "Нет города филиала — подсказки недоступны";
        return;
    }

    const token = ++requestToken;
    searching.value = true;
    suggestError.value = "";
    try {
        const rows = await suggestAddressFromDaData({
            query: text,
            city,
            limit: 8,
        });
        if (token !== requestToken) {
            return;
        }
        hits.value = rows;
        open.value = rows.length > 0;
    } catch (err) {
        if (token !== requestToken) {
            return;
        }
        hits.value = [];
        open.value = false;
        suggestError.value = err instanceof Error ? err.message : "Подсказки недоступны";
    } finally {
        if (token === requestToken) {
            searching.value = false;
        }
    }
}

function scheduleSuggest(query) {
    if (suppressSuggest) {
        suppressSuggest = false;
        return;
    }
    if (timer) {
        clearTimeout(timer);
    }
    timer = setTimeout(() => {
        timer = null;
        runSuggest(query);
    }, 280);
}

/**
 * @param {Record<string, unknown>} hit
 */
function pickSuggestion(hit) {
    if (timer) {
        clearTimeout(timer);
        timer = null;
    }
    requestToken += 1;
    searching.value = false;
    open.value = false;
    hits.value = [];
    suppressSuggest = true;
    suppressPropsSync = true;

    const street = String(hit.street ?? "").trim();
    const house = String(hit.house ?? "").trim();
    const normalized = formatStreetHouseLine(street, house) || String(hit.value ?? "").trim();
    addressLine.value = normalized;

    const city = String(props.branchCity ?? "").trim();
    emit("apply-suggestion", {
        ...hit,
        city: city || String(hit.city ?? ""),
    });

    queueMicrotask(() => {
        suppressPropsSync = false;
    });
}

watch(
    () => [props.street, props.house],
    ([street, house]) => {
        if (suppressPropsSync) {
            return;
        }
        const next = formatStreetHouseLine(street, house);
        if (next !== addressLine.value.trim()) {
            addressLine.value = next;
        }
    },
);

onBeforeUnmount(() => {
    if (timer) {
        clearTimeout(timer);
    }
    requestToken += 1;
});
</script>

<template>
    <FormField v-if="showTitle" label="Название">
        <template #default="{ id, invalidClass }">
            <input
                :id="id"
                :value="title"
                type="text"
                placeholder="Дом, работа"
                :class="[s.secondaryField, invalidClass]"
                @input="emit('update:title', $event.target.value)"
            />
        </template>
    </FormField>

    <FormField label="Адрес" :error="addressError">
        <template #default="{ id, invalid, invalidClass, describedBy, ariaInvalid }">
            <div class="relative">
                <input
                    :id="id"
                    :value="addressLine"
                    type="text"
                    autocomplete="off"
                    placeholder="Улица, дом"
                    :class="[s.primaryField, invalid && invalidClass]"
                    :aria-invalid="ariaInvalid"
                    :aria-describedby="describedBy"
                    @input="onAddressLineInput($event.target.value)"
                    @focus="open = hits.length > 0"
                />
                <ul
                    v-if="open && hits.length > 0"
                    class="absolute z-20 mt-1 max-h-56 w-full overflow-auto border border-white/10 bg-zinc-950 py-1 text-sm shadow-lg"
                >
                    <li v-for="(hit, idx) in hits" :key="`${hit.value}-${idx}`">
                        <button
                            type="button"
                            class="block w-full px-3 py-2 text-left hover:bg-white/10"
                            @mousedown.prevent="pickSuggestion(hit)"
                        >
                            {{ hit.value }}
                        </button>
                    </li>
                </ul>
            </div>
            <p
                v-if="!String(branchCity || '').trim()"
                class="mt-1 text-[11px] leading-snug text-red-300"
            >
                Нет города филиала — подсказки недоступны
            </p>
            <p v-else-if="searching" :class="s.fieldHintMuted">Ищем…</p>
            <p v-else-if="suggestError" class="mt-1 text-[11px] text-red-300">
                {{ suggestError }}
            </p>
            <p v-else :class="s.fieldHintMuted">
                {{ coordsHint }}
            </p>
        </template>
    </FormField>

    <div :class="s.grid3">
        <FormField label="Подъезд">
            <template #default="{ id }">
                <input
                    :id="id"
                    :value="entrance"
                    type="text"
                    placeholder="1"
                    :class="s.secondaryField"
                    @input="emit('update:entrance', $event.target.value)"
                />
            </template>
        </FormField>

        <FormField label="Этаж">
            <template #default="{ id }">
                <input
                    :id="id"
                    :value="floor"
                    type="text"
                    placeholder="3"
                    :class="s.secondaryField"
                    @input="emit('update:floor', $event.target.value)"
                />
            </template>
        </FormField>

        <FormField label="Кв.">
            <template #default="{ id }">
                <input
                    :id="id"
                    :value="apartment"
                    type="text"
                    placeholder="45"
                    :class="s.secondaryField"
                    @input="emit('update:apartment', $event.target.value)"
                />
            </template>
        </FormField>
    </div>

    <label v-if="showDefaultCheckbox" :class="s.checkboxLabelRow">
        <AppCheckbox
            :model-value="makeDefault"
            size="sm"
            @update:model-value="emit('update:makeDefault', $event)"
        />
        <span>Сделать основным адресом</span>
    </label>
</template>
