<script setup lang="ts">
defineProps<{ title: string; subtitle?: string }>();
</script>

<template>
    <header class="flex items-start justify-between gap-3">
        <div class="flex min-w-0 flex-col gap-1.5">
            <h1 class="text-2xl font-medium leading-8 tracking-tight">{{ title }}</h1>
            <p v-if="subtitle" class="text-sm leading-5 text-muted-foreground">{{ subtitle }}</p>
        </div>
        <slot />
    </header>
</template>
