<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { CalendarDays, History } from '@lucide/vue';
const route = useRoute();
const history = computed(() => route.meta.section === 'history');
const title = computed(() =>
    history.value
        ? 'Belum ada riwayat'
        : route.meta.section === 'requests'
          ? 'Belum ada permintaan'
          : 'Data layanan belum tersedia',
);
</script>
<template>
    <section class="ds-data-state" aria-labelledby="portal-empty-title">
        <History v-if="history" class="ds-state-icon" aria-hidden="true" /><CalendarDays
            v-else
            class="ds-state-icon"
            aria-hidden="true"
        />
        <h2 id="portal-empty-title">{{ title }}</h2>
    </section>
</template>
