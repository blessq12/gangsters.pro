<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from "vue";
import ShellIcon from "../../../../shell/components/ShellIcon.vue";
import UiBadge from "../../../../shell/components/ui/UiBadge.vue";
import UiButton from "../../../../shell/components/ui/UiButton.vue";
import {
    groupTicketLinesBySet,
    setPackedProgress,
} from "../../../../shell/domain/groupTicketLinesBySet.js";

const props = defineProps({
    lines: { type: Array, default: () => [] },
    loading: { type: Boolean, default: false },
    actionLoading: { type: Boolean, default: false },
    /** Сборка доступна (заказ ready) — кнопка пульсирует */
    active: { type: Boolean, default: false },
    /** false = встроенная панель без dropdown-chrome и без elevated-карточки */
    dropdown: { type: Boolean, default: true },
    /** Скрыть внутренний прогресс (родитель показывает в шапке) */
    hideProgress: { type: Boolean, default: false },
});

defineEmits(["pack"]);

const open = ref(!props.dropdown);
const rootEl = ref(/** @type {HTMLElement|null} */ (null));

/**
 * @param {Record<string, unknown>} line
 */
function canPack(line) {
    return Boolean(line?.id) && line.status === "done" && !line.packed_by;
}

/**
 * @param {Array<Record<string, unknown>>} groupLines
 */
function setProgressLabel(groupLines) {
    const progress = setPackedProgress(groupLines);
    if (progress.complete) {
        return "собрано";
    }
    return `${progress.packed}/${progress.total}`;
}

/**
 * @param {Record<string, unknown>} line
 */
function lineStatusHint(line) {
    if (line?.packed_by) {
        return "собрано";
    }
    if (line?.pack_only) {
        return "нужно положить";
    }
    if (line?.status !== "done") {
        return "ещё на кухне";
    }
    return "";
}

/**
 * @param {Record<string, unknown>} line
 */
function lineStatusClass(line) {
    if (line?.packed_by) {
        return "text-emerald-300";
    }
    if (line?.pack_only) {
        return "text-amber-300";
    }
    if (line?.status !== "done") {
        return "text-bo-muted";
    }
    return "text-bo-muted";
}

const kitchenLines = computed(() =>
    (Array.isArray(props.lines) ? props.lines : []).filter((line) => !line?.pack_only),
);

const complementLines = computed(() =>
    (Array.isArray(props.lines) ? props.lines : []).filter((line) => Boolean(line?.pack_only)),
);

const pendingCount = computed(() => props.lines.filter((line) => canPack(line)).length);

const packedCount = computed(() => props.lines.filter((line) => Boolean(line?.packed_by)).length);

const activeTotal = computed(() =>
    props.lines.filter((line) => String(line?.status) !== "cancelled").length,
);

const sections = computed(() => groupTicketLinesBySet(kitchenLines.value));

const attention = computed(() => props.active && pendingCount.value > 0);

const hasContent = computed(() => sections.value.length > 0 || complementLines.value.length > 0);

function toggle() {
    open.value = !open.value;
}

function close() {
    if (props.dropdown) {
        open.value = false;
    }
}

/**
 * @param {MouseEvent} event
 */
function onDocumentClick(event) {
    if (!props.dropdown || !open.value || !rootEl.value) {
        return;
    }
    const target = event.target;
    if (target instanceof Node && !rootEl.value.contains(target)) {
        close();
    }
}

onMounted(() => {
    document.addEventListener("click", onDocumentClick);
});

onBeforeUnmount(() => {
    document.removeEventListener("click", onDocumentClick);
});
</script>

<template>
    <!-- Dropdown trigger (workspace) -->
    <div v-if="dropdown" ref="rootEl" class="relative">
        <button
            type="button"
            class="pack-trigger relative inline-flex h-11 items-center gap-2 border px-3 text-bo-fg"
            :class="
                attention
                    ? 'pack-trigger--attention border-bo-accent bg-bo-accent/25'
                    : 'border-bo-border bg-white/10 hover:bg-white/[0.08]'
            "
            :aria-expanded="open"
            aria-label="Сборка позиций"
            @click.stop="toggle"
        >
            <ShellIcon name="pack" class="h-5 w-5" />
            <span
                class="inline-flex min-w-[1.25rem] items-center justify-center rounded-sm px-1.5 text-xs font-semibold"
                :class="
                    pendingCount > 0 ? 'bg-bo-accent/30 text-bo-fg' : 'bg-white/10 text-bo-muted'
                "
            >
                {{ pendingCount }}
            </span>
        </button>

        <div
            v-if="open"
            class="absolute right-0 z-40 mt-2 w-[22rem] max-w-[calc(100vw-2rem)] border border-bo-border bg-bo-elevated shadow-bo-lg sm:w-[26rem]"
            @click.stop
        >
            <div class="flex items-center justify-between gap-2 border-b border-bo-border px-3 py-2.5">
                <div>
                    <p class="text-sm font-medium text-bo-fg">Сборка</p>
                    <p class="text-xs text-bo-muted">
                        На месте: {{ packedCount }} / {{ activeTotal }}
                    </p>
                </div>
                <button
                    type="button"
                    class="text-bo-muted hover:text-bo-fg"
                    aria-label="Закрыть"
                    @click="close"
                >
                    ×
                </button>
            </div>
            <div class="max-h-80 overflow-y-auto">
                <p v-if="loading" class="px-3 py-4 text-sm text-bo-muted">Загрузка тикета…</p>
                <p v-else-if="!hasContent" class="px-3 py-4 text-sm text-bo-muted">
                    Тикет не найден.
                </p>
                <div v-else class="divide-y divide-bo-border text-sm">
                    <template v-for="section in sections" :key="section.key">
                        <template v-if="section.type === 'set'">
                            <div
                                class="flex items-center justify-between gap-2 bg-white/[0.03] px-3 py-2"
                            >
                                <div class="flex min-w-0 items-center gap-2">
                                    <UiBadge variant="warning" text="Набор" />
                                    <span class="truncate font-medium text-bo-fg">{{
                                        section.set_name
                                    }}</span>
                                </div>
                                <span
                                    class="shrink-0 text-xs"
                                    :class="
                                        setPackedProgress(section.lines).complete
                                            ? 'text-emerald-300'
                                            : 'text-bo-muted'
                                    "
                                >
                                    {{ setProgressLabel(section.lines) }}
                                </span>
                            </div>
                            <div
                                v-for="line in section.lines"
                                :key="line.id ?? `${line.product_id}-${line.name}`"
                                class="flex items-center justify-between gap-3 px-3 py-2.5 pl-5"
                            >
                                <span class="min-w-0 truncate text-bo-fg">
                                    {{ line.name || `Позиция #${line.product_id}` }}
                                    × {{ line.quantity }}
                                    <span
                                        v-if="lineStatusHint(line)"
                                        class="ml-2 text-xs"
                                        :class="lineStatusClass(line)"
                                        >{{ lineStatusHint(line) }}</span
                                    >
                                </span>
                                <UiButton
                                    v-if="canPack(line)"
                                    class="!h-8 shrink-0 !px-2.5 !text-xs"
                                    :disabled="actionLoading"
                                    @click="$emit('pack', line)"
                                >
                                    На месте
                                </UiButton>
                            </div>
                        </template>
                        <div
                            v-else
                            class="flex items-center justify-between gap-3 px-3 py-2.5"
                        >
                            <span class="min-w-0 truncate text-bo-fg">
                                {{ section.line.name || `Позиция #${section.line.product_id}` }}
                                × {{ section.line.quantity }}
                                <span
                                    v-if="lineStatusHint(section.line)"
                                    class="ml-2 text-xs"
                                    :class="lineStatusClass(section.line)"
                                    >{{ lineStatusHint(section.line) }}</span
                                >
                            </span>
                            <UiButton
                                v-if="canPack(section.line)"
                                class="!h-8 shrink-0 !px-2.5 !text-xs"
                                :disabled="actionLoading"
                                @click="$emit('pack', section.line)"
                            >
                                На месте
                            </UiButton>
                        </div>
                    </template>
                    <template v-if="complementLines.length > 0">
                        <p
                            class="bg-white/[0.03] px-3 py-2 text-[11px] font-medium uppercase tracking-wide text-bo-muted"
                        >
                            Комплектные
                        </p>
                        <div
                            v-for="line in complementLines"
                            :key="line.id ?? `c-${line.product_id}`"
                            class="flex items-center justify-between gap-3 px-3 py-2.5"
                        >
                            <span class="min-w-0 truncate text-bo-fg">
                                {{ line.name || `Позиция #${line.product_id}` }}
                                × {{ line.quantity }}
                                <span
                                    v-if="lineStatusHint(line)"
                                    class="ml-2 text-xs"
                                    :class="lineStatusClass(line)"
                                    >{{ lineStatusHint(line) }}</span
                                >
                            </span>
                            <UiButton
                                v-if="canPack(line)"
                                class="!h-8 shrink-0 !px-2.5 !text-xs"
                                :disabled="actionLoading"
                                @click="$emit('pack', line)"
                            >
                                На месте
                            </UiButton>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>

    <!-- Embedded panel (PackingScreen): секции наборов/комплектных, скролл у родителя -->
    <div v-else class="w-full text-sm">
        <p
            v-if="!hideProgress"
            class="border-b border-bo-border px-3 py-2.5 text-xs text-bo-muted sm:px-4"
        >
            На месте: {{ packedCount }} / {{ activeTotal }} · кухня после готово, комплектные сразу
        </p>
        <p v-if="loading" class="px-3 py-6 text-bo-muted sm:px-4">Загрузка тикета…</p>
        <p v-else-if="!hasContent" class="px-3 py-6 text-bo-muted sm:px-4">Тикет не найден.</p>
        <div v-else class="flex flex-col gap-5 px-3 py-4 sm:gap-6 sm:px-4">
            <template v-for="section in sections" :key="section.key">
                <!-- Набор: одна визуальная секция -->
                <div
                    v-if="section.type === 'set'"
                    class="overflow-hidden rounded-md border border-bo-border border-l-2 border-l-bo-accent bg-white/[0.05]"
                >
                    <div
                        class="flex items-center justify-between gap-3 px-3 pb-3 pt-3 sm:px-3.5"
                    >
                        <div class="flex min-w-0 items-center gap-2">
                            <UiBadge variant="warning" text="Набор" />
                            <span class="truncate font-medium text-bo-fg">{{
                                section.set_name
                            }}</span>
                        </div>
                        <span
                            class="shrink-0 text-xs"
                            :class="
                                setPackedProgress(section.lines).complete
                                    ? 'text-emerald-300'
                                    : 'text-bo-muted'
                            "
                        >
                            собрано
                            {{ setPackedProgress(section.lines).packed }}/{{
                                setPackedProgress(section.lines).total
                            }}
                        </span>
                    </div>
                    <div class="divide-y divide-bo-border/70">
                        <div
                            v-for="line in section.lines"
                            :key="line.id ?? `${line.product_id}-${line.name}`"
                            class="flex items-center justify-between gap-4 px-3 py-3 sm:px-3.5 sm:py-3.5"
                        >
                            <span class="min-w-0 truncate text-bo-fg">
                                {{ line.name || `Позиция #${line.product_id}` }}
                                × {{ line.quantity }}
                                <span
                                    v-if="lineStatusHint(line)"
                                    class="ml-2 text-xs"
                                    :class="lineStatusClass(line)"
                                    >{{ lineStatusHint(line) }}</span
                                >
                            </span>
                            <UiButton
                                v-if="canPack(line)"
                                class="!h-8 shrink-0 !px-2.5 !text-xs"
                                :disabled="actionLoading"
                                @click="$emit('pack', line)"
                            >
                                На месте
                            </UiButton>
                        </div>
                    </div>
                </div>

                <!-- Обычная позиция: плоская строка без карточки секции -->
                <div
                    v-else
                    class="flex items-center justify-between gap-4 border-b border-bo-border/60 px-1 py-3 sm:py-3.5"
                >
                    <span class="min-w-0 truncate text-bo-fg">
                        {{ section.line.name || `Позиция #${section.line.product_id}` }}
                        × {{ section.line.quantity }}
                        <span
                            v-if="lineStatusHint(section.line)"
                            class="ml-2 text-xs"
                            :class="lineStatusClass(section.line)"
                            >{{ lineStatusHint(section.line) }}</span
                        >
                    </span>
                    <UiButton
                        v-if="canPack(section.line)"
                        class="!h-8 shrink-0 !px-2.5 !text-xs"
                        :disabled="actionLoading"
                        @click="$emit('pack', section.line)"
                    >
                        На месте
                    </UiButton>
                </div>
            </template>

            <!-- Комплектные: своя секция, тот же воздух -->
            <div
                v-if="complementLines.length > 0"
                class="overflow-hidden rounded-md border border-bo-border bg-white/[0.05]"
            >
                <p
                    class="px-3 pb-3 pt-3 text-[11px] font-medium uppercase tracking-wide text-bo-muted sm:px-3.5"
                >
                    Комплектные
                </p>
                <div class="divide-y divide-bo-border/70">
                    <div
                        v-for="line in complementLines"
                        :key="line.id ?? `c-${line.product_id}`"
                        class="flex items-center justify-between gap-4 px-3 py-3 sm:px-3.5 sm:py-3.5"
                    >
                        <span class="min-w-0 truncate text-bo-fg">
                            {{ line.name || `Позиция #${line.product_id}` }}
                            × {{ line.quantity }}
                            <span
                                v-if="lineStatusHint(line)"
                                class="ml-2 text-xs"
                                :class="lineStatusClass(line)"
                                >{{ lineStatusHint(line) }}</span
                            >
                        </span>
                        <UiButton
                            v-if="canPack(line)"
                            class="!h-8 shrink-0 !px-2.5 !text-xs"
                            :disabled="actionLoading"
                            @click="$emit('pack', line)"
                        >
                            На месте
                        </UiButton>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.pack-trigger--attention {
    animation: pack-attention 1.4s ease-in-out infinite;
}

@keyframes pack-attention {
    0%,
    100% {
        box-shadow: 0 0 0 0 color-mix(in srgb, var(--bo-accent, #e11d48) 45%, transparent);
        transform: scale(1);
    }
    50% {
        box-shadow: 0 0 0 8px color-mix(in srgb, var(--bo-accent, #e11d48) 0%, transparent);
        transform: scale(1.04);
    }
}

@media (prefers-reduced-motion: reduce) {
    .pack-trigger--attention {
        animation: none;
        box-shadow: 0 0 0 2px color-mix(in srgb, var(--bo-accent, #e11d48) 55%, transparent);
    }
}
</style>
