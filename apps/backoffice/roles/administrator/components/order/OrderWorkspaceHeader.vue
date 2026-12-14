<script setup>
import SlaCountdownChip from "../../../../shell/components/SlaCountdownChip.vue";
import UiBadge from "../../../../shell/components/ui/UiBadge.vue";
import UiButton from "../../../../shell/components/ui/UiButton.vue";

defineProps({
    title: { type: String, required: true },
    statusLabel: { type: String, default: "" },
    statusVariant: { type: String, default: "neutral" },
    /**
     * Отдельный badge «Предзаказ» — только если status уже не preorder,
     * но слот задан. Экран передаёт пустую строку при антидубле.
     */
    preorderLabel: { type: String, default: "" },
    /** Время слота рядом со status / badge */
    preorderTime: { type: String, default: "" },
    /** «через …» / «просрочен …» — только status===preorder; inline после времени */
    preorderRemaining: { type: String, default: "" },
    preorderOverdue: { type: Boolean, default: false },
    /** M:SS / MM:SS до дедлайна заказа (90 мин), из API sla */
    orderSlaText: { type: String, default: "" },
    /** @type {'ok'|'warn'|'danger'} */
    orderSlaTone: { type: String, default: "ok" },
    backLabel: { type: String, default: "Назад" },
    primaryLabel: { type: String, default: "" },
    primaryDisabled: { type: Boolean, default: false },
    secondaryLabel: { type: String, default: "" },
    commands: { type: Array, default: () => [] },
    commandsDisabled: { type: Boolean, default: false },
});

defineEmits(["back", "primary", "secondary", "command"]);
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
        <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
            <UiButton class="!bg-white/10 !text-bo-fg shrink-0" @click="$emit('back')">
                {{ backLabel }}
            </UiButton>
            <h1 class="text-lg font-semibold tracking-tight text-bo-fg">
                {{ title }}
            </h1>
            <UiBadge v-if="statusLabel" :variant="statusVariant" :text="statusLabel" />
            <span
                v-if="preorderLabel || preorderTime || preorderRemaining"
                class="inline-flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5"
            >
                <UiBadge v-if="preorderLabel" variant="warning" :text="preorderLabel" />
                <span
                    v-if="preorderTime || preorderRemaining"
                    class="inline-flex flex-wrap items-baseline gap-x-1 text-sm tabular-nums text-bo-fg"
                >
                    <span v-if="preorderTime" class="font-medium">{{ preorderTime }}</span>
                    <span
                        v-if="preorderTime && preorderRemaining"
                        class="text-bo-muted"
                        aria-hidden="true"
                        >·</span
                    >
                    <span
                        v-if="preorderRemaining"
                        class="text-xs"
                        :class="preorderOverdue ? 'text-red-300' : 'text-bo-muted'"
                    >
                        {{ preorderRemaining }}
                    </span>
                </span>
            </span>
            <SlaCountdownChip
                v-if="orderSlaText"
                :text="orderSlaText"
                :tone="orderSlaTone"
                size="lg"
                title="Осталось по заказу"
            />
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <slot name="actions" />
            <UiButton
                v-for="command in commands"
                :key="command.id"
                :disabled="commandsDisabled"
                @click="$emit('command', command.id)"
            >
                {{ command.label }}
            </UiButton>
            <UiButton
                v-if="secondaryLabel"
                class="!bg-white/10 !text-bo-fg"
                @click="$emit('secondary')"
            >
                {{ secondaryLabel }}
            </UiButton>
            <UiButton v-if="primaryLabel" :disabled="primaryDisabled" @click="$emit('primary')">
                {{ primaryLabel }}
            </UiButton>
        </div>
    </div>
</template>
