<script setup lang="ts">
import { motion, useReducedMotion } from 'motion-v';
import { LoaderCircle } from '@lucide/vue';

withDefaults(
    defineProps<{
        variant?: 'primary' | 'secondary' | 'quiet' | 'danger';
        type?: 'button' | 'submit' | 'reset';
        disabled?: boolean;
        loading?: boolean;
        icon?: boolean;
    }>(),
    { variant: 'primary', type: 'button', disabled: false, loading: false, icon: false },
);
const reduced = useReducedMotion();
</script>

<template>
    <motion.button
        :type="type"
        class="ui-mobile-button"
        :class="[`ui-mobile-button--${variant}`, { 'ui-mobile-button--icon': icon }]"
        :disabled="disabled || loading"
        :aria-busy="loading || undefined"
        :while-press="disabled || loading || reduced ? undefined : { scale: icon ? 0.92 : 0.97 }"
        :transition="{ type: 'spring', bounce: 0, duration: 0.25 }"
    >
        <motion.span
            v-if="loading"
            class="ui-mobile-button-spinner"
            aria-hidden="true"
            :animate="{ rotate: reduced ? 0 : 360 }"
            :transition="{ duration: 0.85, ease: 'linear', repeat: reduced ? 0 : Infinity }"
            ><LoaderCircle :size="18"
        /></motion.span>
        <slot />
    </motion.button>
</template>
