<script setup lang="ts">
import { LoaderCircle } from '@lucide/vue';
import { Button } from '@/components/ui/button';

withDefaults(
    defineProps<{
        tone?: 'primary' | 'secondary' | 'quiet' | 'danger';
        busy?: boolean;
        disabled?: boolean;
        type?: 'button' | 'submit' | 'reset';
    }>(),
    { tone: 'primary', busy: false, disabled: false, type: 'button' },
);
</script>

<template>
    <Button
        :type="type"
        :disabled="disabled || busy"
        :aria-busy="busy || undefined"
        :class="['ds-button', `ds-button--${tone}`]"
    >
        <LoaderCircle v-if="busy" class="ds-icon ds-spinner" aria-hidden="true" />
        <slot />
    </Button>
</template>
