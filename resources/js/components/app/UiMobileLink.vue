<script setup lang="ts">
import { motion, useReducedMotion } from 'motion-v';
import { RouterLink, type RouteLocationRaw } from 'vue-router';

defineOptions({ inheritAttrs: false });
defineProps<{ to: RouteLocationRaw }>();
const reduced = useReducedMotion();
</script>

<template>
    <RouterLink v-slot="{ href, navigate }" :to="to" custom>
        <motion.a
            :href="href"
            v-bind="$attrs"
            :while-press="reduced ? undefined : { scale: 0.97 }"
            :transition="{ type: 'spring', bounce: 0, duration: 0.25 }"
            @click="navigate"
            ><slot
        /></motion.a>
    </RouterLink>
</template>
