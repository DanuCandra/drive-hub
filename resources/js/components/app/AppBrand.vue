<script setup lang="ts">
import { useId } from 'vue';
import astLogoUrl from './ast-logo.png';

withDefaults(defineProps<{ compact?: boolean; stacked?: boolean; companyName?: string }>(), {
    companyName: 'AST Indonesia',
});

const logoMaskId = `ast-logo-${useId()}`;
</script>

<template>
    <div class="flex items-center gap-3" :class="{ 'flex-col': stacked }" aria-label="AST DriveHub">
        <svg
            :class="compact ? 'size-8' : 'size-10'"
            class="shrink-0"
            viewBox="0 0 500 500"
            fill="currentColor"
            aria-hidden="true"
        >
            <defs>
                <mask
                    :id="logoMaskId"
                    maskUnits="userSpaceOnUse"
                    x="0"
                    y="0"
                    width="500"
                    height="500"
                    style="mask-type: alpha"
                >
                    <image :href="astLogoUrl" width="500" height="500" />
                </mask>
            </defs>
            <rect width="500" height="500" :mask="`url(#${logoMaskId})`" />
        </svg>
        <div class="flex flex-col" :class="stacked ? 'items-center gap-2' : 'gap-0.5'">
            <span
                :class="stacked ? 'text-3xl' : compact ? 'text-lg' : 'text-2xl'"
                class="font-medium leading-none tracking-tight"
                >DriveHub</span
            >
            <span class="text-xs text-muted-foreground">{{ companyName }}</span>
        </div>
    </div>
</template>
