<script setup lang="ts">
import { RouterLink } from 'vue-router';
import { ArrowLeft } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import PageHeader from '@/components/app/PageHeader.vue';
</script>

<template>
    <div class="flex flex-col gap-6">
        <PageHeader
            title="Halaman tidak ditemukan"
            subtitle="Kembali ke portal sopir untuk melanjutkan."
        /><Button as-child
            ><RouterLink :to="{ name: 'driver-home' }"
                ><ArrowLeft class="size-4" aria-hidden="true" />Kembali ke Beranda</RouterLink
            ></Button
        >
    </div>
</template>
