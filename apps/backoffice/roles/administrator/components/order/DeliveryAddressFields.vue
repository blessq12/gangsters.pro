<script setup>
import { computed, ref, watch } from "vue";
import {
    deliveryAddressFromDaDataHit,
    formatAddressSearchLabel,
    toCoordOrNull,
} from "../../../../shell/geo/addressContract.js";
import AddressSuggestField from "../../../../shell/components/address/AddressSuggestField.vue";
import { useToast } from "../../../../shell/composables/useToast.js";
import UiFormField from "../../../../shell/components/ui/UiFormField.vue";
import UiInput from "../../../../shell/components/ui/UiInput.vue";

const props = defineProps({
    street: { type: String, default: "" },
    house: { type: String, default: "" },
    entrance: { type: String, default: "" },
    floor: { type: String, default: "" },
    apartment: { type: String, default: "" },
    latitude: { type: [String, Number], default: "" },
    longitude: { type: [String, Number], default: "" },
    /** Город филиала — единственный источник города + bias ДаДата. */
    branchCity: { type: String, default: "" },
    /** Ошибка поля «Адрес» (street/house/coords/zone). */
    addressError: { type: String, default: "" },
    /** Статус зоны из quote после выбора адреса. */
    zoneStatus: { type: String, default: "" },
});

const emit = defineEmits(["update"]);

const toast = useToast();
const suggestDraft = ref("");

/**
 * @param {'entrance'|'floor'|'apartment'} key
 */
function fieldModel(key) {
    return computed({
        get: () => props[key],
        set: (value) => patchManual({ [key]: String(value ?? "") }),
    });
}

const entranceModel = fieldModel("entrance");
const floorModel = fieldModel("floor");
const apartmentModel = fieldModel("apartment");

const hasCoordinates = computed(() => {
    const lat = toCoordOrNull(props.latitude);
    const lng = toCoordOrNull(props.longitude);
    return lat !== null && lng !== null;
});

const searchLabel = computed(() => {
    const street = String(props.street || "").trim();
    const house = String(props.house || "").trim();
    if (!street && !house) {
        return "";
    }
    return formatAddressSearchLabel({
        city: props.branchCity,
        street,
        house,
    });
});

const suggestModel = computed(() => {
    if (hasCoordinates.value) {
        return searchLabel.value;
    }
    return suggestDraft.value;
});

const coordsStatus = computed(() => {
    if (hasCoordinates.value) {
        return "Координаты получены";
    }
    if (String(props.street).trim() && String(props.house).trim()) {
        return "Нет координат — выбери адрес из подсказок";
    }
    return "Адрес не выбран";
});

/**
 * @param {Record<string, unknown>} patch
 */
function emitAddress(patch) {
    emit("update", {
        city: props.branchCity,
        street: patch.street !== undefined ? String(patch.street ?? "") : props.street,
        house: patch.house !== undefined ? String(patch.house ?? "") : props.house,
        entrance: patch.entrance !== undefined ? String(patch.entrance ?? "") : props.entrance,
        floor: patch.floor !== undefined ? String(patch.floor ?? "") : props.floor,
        apartment: patch.apartment !== undefined ? String(patch.apartment ?? "") : props.apartment,
        latitude: patch.latitude === undefined ? props.latitude : patch.latitude,
        longitude: patch.longitude === undefined ? props.longitude : patch.longitude,
    });
}

/**
 * @param {Record<string, string>} patch
 */
function patchManual(patch) {
    emitAddress(patch);
}

/**
 * Ручной ввод в suggest без выбора hit — сбрасываем coords и street/house.
 * @param {string} value
 */
function onSuggestInput(value) {
    const next = String(value ?? "");
    suggestDraft.value = next;
    if (next.trim() === searchLabel.value.trim() && hasCoordinates.value) {
        return;
    }
    if (hasCoordinates.value || props.street || props.house) {
        emitAddress({
            street: "",
            house: "",
            latitude: "",
            longitude: "",
        });
    }
}

/**
 * @param {Record<string, unknown>} hit
 */
function onSelectSuggestion(hit) {
    const address = deliveryAddressFromDaDataHit(hit, props.branchCity);
    const payload = {
        street: address.street,
        house: address.house,
        entrance: address.entrance || props.entrance || "",
        floor: address.floor || props.floor || "",
        apartment: address.apartment || props.apartment || "",
        latitude: address.latitude === null ? "" : address.latitude,
        longitude: address.longitude === null ? "" : address.longitude,
    };

    if (!address.street || !address.house) {
        toast.error("В подсказке нет улицы или дома — уточни запрос");
        emitAddress(payload);
        return;
    }

    if (address.latitude === null || address.longitude === null) {
        toast.error("У этой подсказки нет координат — выбери другую");
        emitAddress(payload);
        return;
    }

    suggestDraft.value = formatAddressSearchLabel(hit);
    emitAddress(payload);
}

watch(
    () => [props.branchCity, props.street, props.house, props.latitude, props.longitude],
    () => {
        if (hasCoordinates.value) {
            suggestDraft.value = searchLabel.value;
        }
    },
    { immediate: true },
);
</script>

<template>
    <div class="space-y-3">
        <p v-if="branchCity" class="text-xs text-bo-muted">Город: {{ branchCity }}</p>

        <div>
            <AddressSuggestField
                :model-value="suggestModel"
                :city="branchCity"
                label="Адрес"
                placeholder="Улица, дом"
                @update:model-value="onSuggestInput"
                @select="onSelectSuggestion"
            />
            <p v-if="addressError" class="mt-1 text-xs text-red-300">{{ addressError }}</p>
        </div>

        <div class="grid gap-3 sm:grid-cols-3">
            <UiFormField label="Подъезд">
                <UiInput v-model="entranceModel" placeholder="1" />
            </UiFormField>
            <UiFormField label="Этаж">
                <UiInput v-model="floorModel" placeholder="3" />
            </UiFormField>
            <UiFormField label="Кв.">
                <UiInput v-model="apartmentModel" placeholder="45" />
            </UiFormField>
        </div>

        <div class="flex items-center justify-between gap-3 text-xs">
            <span class="min-w-0 truncate text-bo-muted">{{ coordsStatus }}</span>
            <span
                v-if="zoneStatus"
                class="shrink-0 text-right"
                :class="zoneStatus.includes('вне') ? 'text-red-300' : 'text-bo-muted'"
            >
                {{ zoneStatus }}
            </span>
        </div>
    </div>
</template>
