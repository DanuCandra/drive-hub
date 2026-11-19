<script setup lang="ts">
import { House, Clock3, Route, History, UserRound } from '@lucide/vue';
import { RouterLink, useRoute } from 'vue-router';

const route = useRoute();
const isActive = (name: string): boolean =>
    route.name === name ||
    (name === 'driver-trips' &&
        (String(route.name).startsWith('driver-trip-') || route.name === 'driver-business-trip'));
const destinations = [
    { name: 'driver-home', label: 'Beranda', icon: House },
    { name: 'driver-attendance', label: 'Absensi', icon: Clock3 },
    { name: 'driver-trips', label: 'Trip', icon: Route },
    { name: 'driver-history', label: 'Riwayat', icon: History },
    { name: 'driver-account', label: 'Akun', icon: UserRound },
];
</script>

<template>
    <nav class="bottom-navigation" aria-label="Menu sopir">
        <RouterLink
            v-for="item in destinations"
            :key="item.name"
            :to="{ name: item.name }"
            :class="['nav-destination', { 'is-active': isActive(item.name) }]"
            :aria-current="isActive(item.name) ? 'page' : undefined"
        >
            <component
                :is="item.icon"
                class="size-5"
                :stroke-width="isActive(item.name) ? 2 : 1.6"
                aria-hidden="true"
            />
            <span>{{ item.label }}</span>
        </RouterLink>
    </nav>
</template>
