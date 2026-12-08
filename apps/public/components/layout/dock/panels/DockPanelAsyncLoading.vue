<script setup>
import { useAppDesign } from "../../../../design/useAppDesign";

const s = useAppDesign().components.dockPanels.shared;
</script>

<template>
    <div :class="s.layout.root" data-dock-panel-async="loading" aria-busy="true">
        <div :class="s.emptyFill">
            <i class="mdi mdi-loading animate-spin text-3xl leading-none text-app-muted/80" aria-hidden="true" />
            <p :class="s.emptyFillText">Загрузка панели…</p>
        </div>
    </div>
</template>
