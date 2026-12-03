<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import UiMobileButton from './UiMobileButton.vue';

defineProps<{ pageCount: number }>();
const page = defineModel<number>({ required: true });
</script>

<template>
    <div
        v-if="pageCount > 1"
        class="ui-mobile-history-pagination"
        role="group"
        aria-label="Halaman riwayat"
    >
        <UiMobileButton
            variant="quiet"
            icon
            aria-label="Halaman sebelumnya"
            :disabled="page <= 1"
            @click="page--"
            ><ChevronLeft :size="20" aria-hidden="true"
        /></UiMobileButton>
        <span role="status" aria-live="polite">Halaman {{ page }} dari {{ pageCount }}</span>
        <UiMobileButton
            variant="quiet"
            icon
            aria-label="Halaman berikutnya"
            :disabled="page >= pageCount"
            @click="page++"
            ><ChevronRight :size="20" aria-hidden="true"
        /></UiMobileButton>
    </div>
</template>
