<script setup lang="ts">
import { CalendarDays, CloudOff } from '@lucide/vue';
import DesignSystemButton from './DesignSystemButton.vue';
defineProps<{ mode: 'loading' | 'empty' | 'error'; title?: string; message?: string }>();
defineEmits<{ retry: [] }>();
</script>
<template>
    <div v-if="mode === 'loading'" class="driver-api-skeleton" role="status" aria-busy="true">
        <span class="ds-sr-only">Memuat layanan…</span>
        <div class="ds-skeleton" aria-hidden="true" />
        <div class="ds-skeleton" aria-hidden="true" />
        <div class="ds-skeleton" aria-hidden="true" />
    </div>
    <section v-else class="ds-data-state" :role="mode === 'error' ? 'alert' : 'status'">
        <CloudOff v-if="mode === 'error'" class="ds-state-icon" aria-hidden="true" />
        <CalendarDays v-else class="ds-state-icon" aria-hidden="true" />
        <h2>{{ title ?? (mode === 'error' ? 'Data belum dapat dimuat' : 'Belum ada layanan') }}</h2>
        <p v-if="message">{{ message }}</p>
        <DesignSystemButton v-if="mode === 'error'" @click="$emit('retry')"
            >Coba lagi</DesignSystemButton
        >
        <slot />
    </section>
</template>
