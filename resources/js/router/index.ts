import { nextTick } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import {
    accountPath,
    authHome,
    isAdminDestination,
    signInDestination,
} from '@/lib/auth-navigation';
import type { AccountRole } from '@/types/api';
const portalEntry = () => import('@/pages/ui-mobile/UiMobilePortalEntry.vue');
const router = createRouter({
    history: createWebHistory(),
    scrollBehavior: () => ({ top: 0 }),
    routes: [
        { path: '/', redirect: '/login' },
        {
            path: '/login',
            name: 'login',
            component: () => import('@/pages/auth/DriveHubLoginPage.vue'),
            meta: { title: 'Masuk' },
        },
        ...(['driver', 'user'] as const).map((portal) => ({
            path: authHome(portal),
            component: () => import('@/UiMobileApp.vue'),
            meta: { roles: [portal], portal, livePortal: true },
            children: [
                {
                    path: '',
                    name: `${portal}-live-home`,
                    component: portalEntry,
                    props: { section: 'home', portal },
                    meta: { section: 'home', title: 'Beranda' },
                },
                ...(portal === 'driver'
                    ? [
                          {
                              path: 'layanan',
                              name: 'driver-live-service',
                              component: portalEntry,
                              props: { section: 'service', portal },
                              meta: { section: 'service', title: 'Layanan' },
                          },
                          { path: 'attendance', redirect: authHome('driver') },
                          { path: 'service', redirect: '/driver/layanan' },
                      ]
                    : []),
                {
                    path: 'riwayat',
                    name: `${portal}-live-history`,
                    component: () => import('@/pages/ui-mobile/UiMobileLiveHistoryPage.vue'),
                    props: { portal },
                    meta: { section: 'history', title: 'Riwayat' },
                },
                {
                    path: 'akun',
                    name: `${portal}-live-account`,
                    component: () => import('@/pages/ui-mobile/UiMobileAccountPage.vue'),
                    props: { portal, live: true },
                    meta: { section: 'account', title: 'Akun' },
                },
                { path: 'beranda', redirect: authHome(portal) },
                { path: 'account', redirect: accountPath(portal) },
                {
                    path: portal === 'driver' ? 'history/:sessionId?' : 'history/:serviceId?',
                    name: `${portal}-history-detail`,
                    redirect: `/${portal}/riwayat`,
                },
                { path: ':pathMatch(.*)*', redirect: authHome(portal) },
            ],
        })),
        { path: '/:pathMatch(.*)*', redirect: '/login' },
    ],
});
router.beforeEach(async (to) => {
    const auth = useAuthStore();
    const roles = to.meta.roles as AccountRole[] | undefined;
    await auth.load(roles !== undefined);
    if (auth.status === 'error') return true;
    function navigate(destination: string): string | false {
        if (isAdminDestination(destination)) {
            window.location.replace(destination);
            return false;
        }
        return destination;
    }
    if (roles) {
        if (!auth.account) return { name: 'login', query: { next: to.fullPath } };
        if (!roles.includes(auth.account.role)) return navigate(authHome(auth.account.role));
    }
    if (to.name === 'login' && auth.account)
        return navigate(signInDestination(to.query.next, auth.account.role));
});
router.afterEach((to) => {
    document.title = String(to.meta.title ?? 'DriveHub') + ' · AST DriveHub';
    document
        .querySelector('meta[name="theme-color"]')
        ?.setAttribute(
            'content',
            to.name === 'login' || to.meta.livePortal ? '#164e4a' : '#183153',
        );
    void nextTick(() => document.getElementById('main-content')?.focus({ preventScroll: true }));
});
export default router;
