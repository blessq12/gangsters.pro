<script setup>
import { computed, watch } from "vue";
import UiModal from "../ui/UiModal.vue";
import { useBranchMenu } from "../../composables/useBranchMenu.js";
import BranchMenuBrowser from "./BranchMenuBrowser.vue";

const props = defineProps({
    open: { type: Boolean, default: false },
    branchId: { type: Number, default: null },
    /**
     * Shell desktop ≥1024px → sidebar.
     * Phone/tablet <1024 → chips (горизонтальные категории + list, без плиток).
     */
    isDesktop: { type: Boolean, default: true },
});

const emit = defineEmits(["update:open", "select"]);

const { menuApi, categories, loadMenu, clearMenu } = useBranchMenu();

/** sidebar только на desktop; иначе chips — без grid-плиток категорий. */
const browserLayout = computed(() => (props.isDesktop ? "sidebar" : "chips"));

watch(
    () => [props.open, props.branchId],
    async ([isOpen, branchId]) => {
        if (!isOpen) {
            return;
        }
        const id = Number(branchId);
        if (!Number.isFinite(id) || id < 1) {
            clearMenu();
            return;
        }
        await loadMenu(id);
    },
);

function close() {
    emit("update:open", false);
}

/**
 * @param {Record<string, unknown>} item
 */
function onSelect(item) {
    emit("select", item);
}
</script>

<template>
    <UiModal :open="open" title="Меню филиала" size="xl" fixed @close="close">
        <BranchMenuBrowser
            class="h-full min-h-0"
            :categories="categories"
            :loading="menuApi.loading"
            :layout="browserLayout"
            @select="onSelect"
        />
    </UiModal>
</template>
