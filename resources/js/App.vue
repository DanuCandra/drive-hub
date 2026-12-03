<script setup lang="ts">
import { computed, watch } from 'vue';
import { RouterView, useRoute, useRouter } from 'vue-router';
import { CloudOff } from '@lucide/vue';
import AppBrand from '@/components/app/AppBrand.vue';
import DesignSystemButton from '@/components/app/DesignSystemButton.vue';
import UiMobileLoginSurface from '@/components/app/UiMobileLoginSurface.vue';
import UiMobileState from '@/components/app/UiMobileState.vue';
import { useAuthStore } from '@/stores/auth';
import { authHome, isAdminDestination, signInDestination } from '@/lib/auth-navigation';
import type { AccountRole } from '@/types/api';
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
function openHome(role: AccountRole): void {
    const destination =
        route.name === 'login' ? signInDestination(route.query.next, role) : authHome(role);
    if (isAdminDestination(destination)) window.location.replace(destination);
    else void router.replace(destination);
}
const allowed = computed(() => {
    const roles = route.meta.roles as AccountRole[] | undefined;
    return !roles || (auth.account && roles.includes(auth.account.role));
});
const login = computed(
    () =>
        route.name === 'login' ||
        (route.matched.length === 0 && ['/', '/login'].includes(window.location.pathname)),
);
const pendingIdentity = computed(
    () =>
        auth.status === 'error' ||
        auth.status === 'idle' ||
        (auth.status === 'loading' && !auth.account) ||
        !allowed.value,
);
watch(
    () => auth.account,
    (account, previous) => {
        if (previous && !account && route.meta.roles) {
            void router.replace({ name: 'login', query: auth.expired ? { expired: '1' } : {} });
        } else if (account && !allowed.value) {
            openHome(account.role);
        }
    },
);
async function retry(): Promise<void> {
    await auth.load(true);
    if (auth.status === 'ready') {
        if (auth.account) {
            if (!route.meta.livePortal || !allowed.value) openHome(auth.account.role);
        } else await router.replace('/login');
    }
}
</script>
<template>
    <div v-if="login" class="ui-mobile-body ui-mobile-login-screen">
        <div class="ui-mobile">
            <a class="ui-mobile-skip" href="#main-content">Lewati ke konten</a>
            <main id="main-content" class="ui-mobile-content" tabindex="-1">
                <UiMobileLoginSurface>
                    <UiMobileState
                        v-if="pendingIdentity"
                        :state="auth.status === 'error' ? 'error' : 'loading'"
                        title="Sesi belum dapat dimuat"
                        :description="auth.error"
                        @retry="retry"
                    />
                    <RouterView v-else />
                </UiMobileLoginSurface>
            </main>
        </div>
    </div>
    <div v-else-if="pendingIdentity" class="ds-preview portal-root">
        <main id="main-content" class="ds-phone ds-login" tabindex="-1">
            <header class="ds-app-header ds-login-header">
                <AppBrand class="ds-brand ds-brand--inverse" compact />
                <h1>DriveHub</h1>
            </header>
            <section v-if="auth.status === 'error'" class="ds-data-state" role="alert">
                <CloudOff class="ds-state-icon" aria-hidden="true" />
                <h2>Akun belum dapat dimuat</h2>
                <p>{{ auth.error }}</p>
                <DesignSystemButton @click="retry">Coba lagi</DesignSystemButton>
            </section>
            <div
                v-else
                class="ds-login-content auth-loading"
                role="status"
                aria-label="Memuat akun"
            >
                <span class="ds-sr-only">Memuat akun…</span>
                <div class="ds-skeleton auth-loading-field" aria-hidden="true" />
                <div class="ds-skeleton auth-loading-field" aria-hidden="true" />
                <div class="ds-skeleton auth-loading-field" aria-hidden="true" />
            </div>
        </main>
    </div>
    <RouterView v-else />
</template>
