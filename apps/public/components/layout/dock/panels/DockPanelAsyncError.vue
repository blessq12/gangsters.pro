<script setup>
import { useAppDesign } from "../../../../design/useAppDesign";

defineProps({
    error: {
        type: [Object, Error],
        default: null,
    },
});

const s = useAppDesign().components.dockPanels.shared;
</script>

<template>
    <div :class="s.layout.root" data-dock-panel-async="error" role="alert">
        <div :class="s.emptyFill">
            <i class="mdi mdi-alert-circle-outline text-3xl leading-none text-app-muted/80" aria-hidden="true" />
            <p :class="s.emptyFillText">
                Не удалось загрузить панель. Закрой док и открой снова — или обнови страницу.
            </p>
        </div>
    </div>
</template>
