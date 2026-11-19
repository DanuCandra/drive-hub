<script setup lang="ts">
import { Button } from '@/components/ui/button';

defineProps<{ state: 'idle' | 'loading' | 'ready' | 'error' }>();
defineEmits<{ retry: [] }>();
</script>

<template>
    <div
        v-if="state === 'idle' || state === 'loading'"
        class="flex flex-col gap-3"
        role="status"
        aria-label="Memuat ringkasan"
    >
        <div class="h-56 rounded-lg bg-secondary" />
        <div class="h-28 rounded-lg bg-secondary" />
    </div>
    <section v-else-if="state === 'error'" class="panel flex flex-col gap-4" role="alert">
        <h2 class="text-base font-medium">Ringkasan belum dapat dimuat</h2>
        <Button variant="outline" @click="$emit('retry')">Coba lagi</Button>
    </section>
    <slot v-else />
</template>
