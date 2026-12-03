<script setup lang="ts">
import { motion, useReducedMotion } from 'motion-v';

defineProps<{ area: 'greeting' | 'content' }>();
const reduced = useReducedMotion();
</script>

<template>
    <motion.div
        :initial="{
            opacity: area === 'greeting' ? 0.78 : 0.65,
            y: reduced ? 0 : area === 'greeting' ? 5 : 10,
        }"
        :animate="{ opacity: 1, y: 0 }"
        :transition="
            reduced
                ? { type: 'tween', duration: 0.15, ease: 'easeOut' }
                : { type: 'spring', bounce: 0, duration: area === 'greeting' ? 0.32 : 0.4 }
        "
    >
        <slot />
    </motion.div>
</template>
