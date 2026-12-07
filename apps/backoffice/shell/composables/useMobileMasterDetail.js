import { ref } from "vue";

/**
 * Mobile master–detail (list | detail) — эталон Packing.
 * На lg+ оба слота видны; на <lg — взаимоисключающе.
 */
export function useMobileMasterDetail() {
    const detailOpen = ref(false);

    function openDetail() {
        detailOpen.value = true;
    }

    function closeDetail() {
        detailOpen.value = false;
    }

    return {
        detailOpen,
        openDetail,
        closeDetail,
    };
}
