<script setup lang="ts">
import { Check, CircleAlert, Clock3, Info } from '@lucide/vue';

withDefaults(defineProps<{ tone?: 'pending' | 'success' | 'review' | 'error' | 'info' }>(), {
    tone: 'pending',
});

const icons = {
    pending: Clock3,
    success: Check,
    review: CircleAlert,
    error: CircleAlert,
    info: Info,
};
</script>

<template>
    <span :class="['ds-badge', `ds-badge--${tone}`]">
        <component :is="icons[tone]" class="ds-small-icon" aria-hidden="true" />
        <slot />
    </span>
</template>
