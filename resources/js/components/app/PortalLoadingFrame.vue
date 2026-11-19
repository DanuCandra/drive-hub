<script setup lang="ts">
defineProps<{ loading: boolean }>();
</script>

<template>
    <div
        :class="['portal-loading-frame', { 'portal-loading-frame--busy': loading }]"
        :aria-busy="loading"
    >
        <span v-if="loading" class="ds-sr-only" role="status">Memuat data layanan…</span>
        <div
            class="portal-stack portal-loading-content"
            :inert="loading || undefined"
            :aria-hidden="loading || undefined"
        >
            <slot />
        </div>
    </div>
</template>
