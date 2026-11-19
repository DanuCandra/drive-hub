<script setup lang="ts">
defineProps<{ title: string; description?: string }>();
</script>

<template>
    <div class="flex flex-col items-center gap-3 px-5 py-10 text-center">
        <div class="text-muted-foreground [&_svg]:size-8 [&_svg]:stroke-[1.25]">
            <slot name="icon" />
        </div>
        <div class="flex flex-col gap-1.5">
            <h2 class="text-base font-medium">{{ title }}</h2>
            <p v-if="description" class="max-w-64 text-sm leading-6 text-muted-foreground">
                {{ description }}
            </p>
        </div>
        <slot />
    </div>
</template>
