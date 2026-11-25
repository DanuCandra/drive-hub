<script setup lang="ts" generic="T extends string | number">
import { ChevronDown } from '@lucide/vue';

defineOptions({ inheritAttrs: false });
const model = defineModel<T>({ required: true });
</script>

<template>
    <span class="portal-select-wrap">
        <select v-bind="$attrs" v-model="model" class="portal-select">
            <slot />
        </select>
        <ChevronDown class="portal-select-arrow" aria-hidden="true" focusable="false" />
    </span>
</template>
