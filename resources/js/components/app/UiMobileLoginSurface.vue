<script setup lang="ts">
import { useId } from 'vue';
import AppBrand from './AppBrand.vue';

const heading = useId();
</script>

<template>
    <section class="ui-mobile-login" :aria-labelledby="heading">
        <div class="ui-mobile-login-brand">
            <AppBrand stacked company-name="PT AST INDONESIA" />
        </div>
        <div class="ui-mobile-login-content">
            <h1 :id="heading" class="ui-mobile-sr-only">Masuk</h1>
            <slot />
        </div>
    </section>
</template>
