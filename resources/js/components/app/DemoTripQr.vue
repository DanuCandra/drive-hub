<script setup lang="ts">
import { computed } from 'vue';
import { demoQrModules } from '@/lib/demo-qr';
const props = defineProps<{ tripId: string }>();
const payload = computed(() => `DEMO:${props.tripId}`);
const path = computed(() =>
    demoQrModules(payload.value)
        .flatMap((row, y) => row.flatMap((dark, x) => (dark ? [`M${x + 4} ${y + 4}h1v1h-1z`] : [])))
        .join(''),
);
</script>

<template>
    <figure class="flex flex-col items-center gap-4">
        <svg
            class="aspect-square w-60 max-w-full"
            viewBox="0 0 29 29"
            role="img"
            :aria-label="`QR simulasi ${tripId}`"
            shape-rendering="crispEdges"
        >
            <rect width="29" height="29" fill="white" />
            <path :d="path" fill="#141414" />
        </svg>
        <figcaption class="num text-sm">{{ payload }}</figcaption>
        <p class="text-center text-[13px] leading-6 text-muted-foreground">
            QR demo. Konfirmasi dilakukan melalui kontrol Demo; tidak mengirim data operasional.
        </p>
    </figure>
</template>
