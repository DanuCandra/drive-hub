<script setup lang="ts">
import { ArrowLeft } from '@lucide/vue';
import UiMobileLink from '@/components/app/UiMobileLink.vue';
</script>

<template>
    <section class="ui-mobile-standard ui-mobile-empty-page">
        <h1>Halaman tidak ditemukan</h1>
        <UiMobileLink :to="{ name: 'ui-mobile-entry' }" class="ui-mobile-action">
            <ArrowLeft :size="18" aria-hidden="true" />Halaman masuk
        </UiMobileLink>
    </section>
</template>
