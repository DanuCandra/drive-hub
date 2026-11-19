<script setup lang="ts">
defineProps<{ compact?: boolean }>();
</script>

<template>
    <div class="flex items-center gap-3" aria-label="AST DriveHub">
        <svg
            :class="compact ? 'size-8' : 'size-10'"
            class="shrink-0"
            viewBox="0 0 48 48"
            fill="currentColor"
            aria-hidden="true"
        >
            <path d="M4 41 21 7h10l6 12-16 9-7 13Z" />
            <path d="m32 24 13 17H33l-9-11Z" />
        </svg>
        <div class="flex flex-col gap-0.5">
            <span
                :class="compact ? 'text-lg' : 'text-2xl'"
                class="font-medium leading-none tracking-tight"
                >DriveHub</span
            >
            <span class="text-xs text-muted-foreground">AST Indonesia</span>
        </div>
    </div>
</template>
