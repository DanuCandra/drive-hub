<script setup lang="ts">
withDefaults(defineProps<{ tone?: 'neutral' | 'success' | 'warning' | 'danger' }>(), {
    tone: 'neutral',
});
</script>

<template>
    <span class="ui-mobile-status" :class="`ui-mobile-status--${tone}`"
        ><span aria-hidden="true" /><slot
    /></span>
</template>
