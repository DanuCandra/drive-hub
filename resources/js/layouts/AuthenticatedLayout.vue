<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink, RouterView, useRoute } from 'vue-router';
import { House, History, UserRound, ArrowLeft } from '@lucide/vue';
import AppBrand from '@/components/app/AppBrand.vue';
import { useAuthStore } from '@/stores/auth';
import { accountPath, authHome } from '@/lib/auth-navigation';
const auth = useAuthStore();
const route = useRoute();
const home = computed(() => authHome(auth.account?.role ?? 'driver'));
const account = computed(() => accountPath(auth.account?.role ?? 'driver'));
const desktop = computed(() => ['ga', 'it'].includes(auth.account?.role ?? ''));
const tabs = computed(() => [
    { label: 'Beranda', path: home.value, icon: House },
    { label: 'Riwayat', path: home.value + '/history', icon: History },
    { label: 'Akun', path: account.value, icon: UserRound },
]);
</script>
<template>
    <div
        class="ds-preview portal-root"
        :class="{
            'auth-desktop-root': desktop,
            'auth-without-nav': desktop,
            'portal-driver-home': auth.account?.role === 'driver' && route.meta.section === 'home',
            'portal-user-home': auth.account?.role === 'user' && route.meta.section === 'home',
        }"
    >
        <a class="skip-link" href="#main-content">Lewati ke konten</a>
        <div class="ds-phone ds-home" :class="{ 'auth-desktop-shell': desktop }">
            <header class="ds-app-header portal-header">
                <div class="ds-app-topbar">
                    <AppBrand class="ds-brand ds-brand--inverse" compact />
                    <RouterLink
                        v-if="desktop"
                        :to="home"
                        class="ds-icon-button auth-inverse-link"
                        aria-label="Kembali ke dashboard"
                        ><ArrowLeft class="ds-icon" aria-hidden="true"
                    /></RouterLink>
                    <RouterLink
                        v-else-if="!desktop"
                        :to="account"
                        class="ds-avatar portal-avatar"
                        aria-label="Buka akun"
                        ><UserRound class="ds-icon" aria-hidden="true"
                    /></RouterLink>
                </div>
            </header>
            <main id="main-content" class="ds-home-content portal-content" tabindex="-1">
                <h1 v-if="!(!desktop && route.meta.section === 'home')" class="portal-page-title">
                    {{ route.meta.title }}
                </h1>
                <RouterView />
            </main>
            <nav
                v-if="!desktop"
                class="ds-bottom-nav"
                :style="{ gridTemplateColumns: `repeat(${tabs.length}, minmax(0, 1fr))` }"
                aria-label="Menu portal"
            >
                <RouterLink
                    v-for="tab in tabs"
                    :key="tab.path"
                    :to="tab.path"
                    class="portal-nav-link"
                    :aria-current="
                        route.path === tab.path ||
                        (auth.account?.role === 'driver' &&
                            tab.path === home &&
                            ['attendance', 'service'].includes(String(route.meta.section))) ||
                        (tab.path.endsWith('/history') && route.path.startsWith(tab.path + '/'))
                            ? 'page'
                            : undefined
                    "
                >
                    <component :is="tab.icon" class="ds-nav-icon" aria-hidden="true" /><span>{{
                        tab.label
                    }}</span>
                </RouterLink>
            </nav>
        </div>
    </div>
</template>
