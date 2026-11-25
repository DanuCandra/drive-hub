<script setup lang="ts">
import { Database, CloudOff } from '@lucide/vue';
import DesignSystemButton from './DesignSystemButton.vue';
defineProps<{ status: 'loading' | 'error' | 'empty'; message?: string }>();
defineEmits<{ retry: [] }>();
</script>
<template>
    <div v-if="status === 'loading'" class="master-skeleton" role="status" aria-label="Memuat data">
        <span class="ds-sr-only">Memuat data…</span>
        <div v-for="i in 5" :key="i" class="ds-skeleton" aria-hidden="true" />
    </div>
    <div v-else class="master-data-state" :role="status === 'error' ? 'alert' : 'status'">
        <component :is="status === 'error' ? CloudOff : Database" aria-hidden="true" />
        <h2>{{ status === 'error' ? 'Data belum dapat dimuat' : 'Belum ada data' }}</h2>
        <p>{{ message }}</p>
        <DesignSystemButton v-if="status === 'error'" @click="$emit('retry')"
            >Coba lagi</DesignSystemButton
        >
    </div>
</template>
