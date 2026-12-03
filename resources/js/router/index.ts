import { nextTick } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import {
    accountPath,
    allowedRedirect,
    authHome,
    isAdminDestination,
    signInDestination,
} from '@/lib/auth-navigation';
import type { AccountRole } from '@/types/api';
export function safeDriverRedirect(value: unknown): string {
    return allowedRedirect(value, 'driver');
}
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
        {
            path: '/review/design',
            name: 'admin-dashboard-preview',
            component: () => import('@/pages/admin/DashboardPreviewPage.vue'),
            meta: { title: 'Dashboard', roles: ['ga', 'it'] },
        },
        { path: '/review', redirect: '/review/design' },
        {
            path: '/review/master/:entity(accounts|drivers|passengers|vehicles|standards)',
            component: () => import('@/pages/admin/MasterDataPage.vue'),
            meta: { title: 'Master data', roles: ['ga', 'it'] },
        },
        {
            path: '/review/account',
            component: () => import('@/layouts/AuthenticatedLayout.vue'),
            meta: { roles: ['ga', 'it'] },
            children: [
                {
                    path: '',
                    component: () => import('@/pages/auth/AccountSettingsPage.vue'),
                    meta: { title: 'Akun', section: 'account' },
                },
            ],
        },
        ...(['driver', 'user'] as const).map((portal) => ({
            path: authHome(portal),
            component: () => import('@/UiMobileApp.vue'),
            meta: { roles: [portal], portal, livePortal: true },
            children: [
                {
                    path: '',
                    name: `${portal}-live-home`,
                    component:
                        portal === 'driver'
                            ? () => import('@/pages/ui-mobile/UiMobileDriverLiveHome.vue')
                            : () => import('@/pages/ui-mobile/UiMobileUserLiveHome.vue'),
                    meta: { section: 'home', title: 'Beranda' },
                },
                ...(portal === 'driver'
                    ? [
                          {
                              path: 'layanan',
                              name: 'driver-live-service',
                              component: () =>
                                  import('@/pages/ui-mobile/UiMobileDriverLiveService.vue'),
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
    if (auth.account && (to.path === '/review' || to.path.startsWith('/review/')))
        return navigate(allowedRedirect(to.fullPath, auth.account.role));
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
