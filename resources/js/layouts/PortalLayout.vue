<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { RouterLink, RouterView, useRoute } from 'vue-router';
import { House, Car, History, UserRound, ClipboardCheck } from '@lucide/vue';
import AppBrand from '@/components/app/AppBrand.vue';
import DesignSystemButton from '@/components/app/DesignSystemButton.vue';
import { usePrototypeStore } from '@/stores/prototype';
import { roleHome } from '@/lib/prototype-navigation';
import { PROTOTYPE_DATA_KEY } from '@/services/prototype';

const store = usePrototypeStore();
const route = useRoute();
const home = computed(() => roleHome(store.account?.role ?? 'driver'));
const isReviewer = computed(() => ['ga', 'it'].includes(store.account?.role ?? ''));
const tabs = computed(() => [
    { label: 'Beranda', path: home.value, icon: House },
    {
        label: isReviewer.value ? 'Review' : 'Layanan',
        path: `${home.value}/service`,
        icon: isReviewer.value ? ClipboardCheck : Car,
    },
    { label: 'Riwayat', path: `${home.value}/history`, icon: History },
    { label: 'Akun', path: `${home.value}/account`, icon: UserRound },
]);
const resetOpen = ref(false);
const resetError = ref('');
function sync(event: StorageEvent): void {
    if (event.key === PROTOTYPE_DATA_KEY && !store.busy) void store.load();
}
async function resetDemo(): Promise<void> {
    if (store.busy) return;
    try {
        await store.resetDemo();
        resetOpen.value = false;
    } catch {
        resetError.value = 'Data belum dapat direset. Coba lagi.';
    }
}
onMounted(() => {
    void store.load();
    window.addEventListener('storage', sync);
});
onUnmounted(() => window.removeEventListener('storage', sync));
</script>

<template>
    <div class="ds-preview portal-root">
        <a class="skip-link" href="#main-content">Lewati ke konten</a>
        <div class="ds-phone ds-home">
            <header class="ds-app-header ds-home-header">
                <div class="ds-app-topbar">
                    <AppBrand class="ds-brand ds-brand--inverse" compact /><RouterLink
                        :to="`${home}/account`"
                        class="ds-avatar portal-avatar"
                        aria-label="Buka akun"
                        ><UserRound class="ds-icon" aria-hidden="true"
                    /></RouterLink>
                </div>
                <h1>{{ route.meta.title }}</h1>
                <div class="ds-header-meta">
                    <span>{{ store.account?.name }}</span><span class="ds-demo-label">{{
                        store.account?.role.toUpperCase()
                    }}</span>
                </div>
            </header>
            <main id="main-content" tabindex="-1" class="ds-home-content portal-content">
                <RouterView />
                <details
                    v-if="route.meta.section !== 'account'"
                    class="portal-demo-details portal-demo-tools"
                >
                    <summary>Kontrol simulasi</summary>
                    <div class="portal-stack">
                        <p class="ds-section-note">Data tersimpan di browser ini.</p>
                        <label class="portal-check"
                            ><input v-model="store.failNext" type="checkbox" />Simulasikan kegagalan
                            aksi berikutnya</label
                        >
                        <DesignSystemButton
                            tone="secondary"
                            :disabled="store.busy || store.status === 'loading'"
                            @click="store.load"
                            >Muat ulang data</DesignSystemButton
                        >
                        <DesignSystemButton
                            v-if="!resetOpen"
                            tone="quiet"
                            :disabled="store.busy"
                            @click="resetOpen = true"
                            >Reset data</DesignSystemButton
                        >
                        <div v-else class="portal-stack">
                            <p>Hapus semua sesi layanan di browser ini?</p>
                            <DesignSystemButton tone="danger" :busy="store.busy" @click="resetDemo"
                                >Ya, reset data</DesignSystemButton
                            ><DesignSystemButton
                                tone="quiet"
                                :disabled="store.busy"
                                @click="resetOpen = false"
                                >Batal</DesignSystemButton
                            >
                        </div>
                        <p v-if="resetError" role="alert" class="ds-form-error">{{ resetError }}</p>
                    </div>
                </details>
            </main>
            <nav class="ds-bottom-nav" aria-label="Menu portal">
                <RouterLink
                    v-for="tab in tabs"
                    :key="tab.path"
                    :to="tab.path"
                    :aria-current="
                        route.path === tab.path ||
                        (tab.path !== home && route.path.startsWith(`${tab.path}/`))
                            ? 'page'
                            : undefined
                    "
                    class="portal-nav-link"
                    ><component :is="tab.icon" class="ds-nav-icon" aria-hidden="true" /><span>{{
                        tab.label
                    }}</span></RouterLink
                >
            </nav>
        </div>
    </div>
</template>
