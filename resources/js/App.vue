<script setup lang="ts">
import { computed, watch } from 'vue';
import { RouterView, useRoute, useRouter } from 'vue-router';
import AppBrand from '@/components/app/AppBrand.vue';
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
        route.matched.length === 0 ||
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
    <div v-if="login" class="ui-mobile-login-screen">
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
    <div v-else-if="pendingIdentity" class="ui-mobile">
        <header class="ui-mobile-header">
            <AppBrand compact company-name="PT AST INDONESIA" class="ui-mobile-brand" />
        </header>
        <main id="main-content" class="ui-mobile-content ui-mobile-standard" tabindex="-1">
            <UiMobileState
                :state="auth.status === 'error' ? 'error' : 'loading'"
                title="Sesi belum dapat dimuat"
                :description="auth.error"
                @retry="retry"
            />
        </main>
    </div>
    <RouterView v-else />
</template>
