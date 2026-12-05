<script setup>
defineProps({
    giftEligible: { type: Boolean, default: false },
});
</script>

<template>
    <div
        v-if="giftEligible"
        class="flex flex-wrap items-center justify-between gap-2 border-t border-bo-border pt-3"
    >
        <p class="text-sm text-bo-muted">Подарок будет на оформлении</p>
    </div>
</template>
