import { nextTick } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import {
    allowedRedirect,
    authHome,
    isAdminDestination,
    signInDestination,
} from '@/lib/auth-navigation';
import type { AccountRole } from '@/types/api';
export function safeDriverRedirect(value: unknown): string {
    return allowedRedirect(value, 'driver');
}
const portalChildren = [
    { path: '', section: 'home', title: 'Beranda' },
    { path: 'attendance', section: 'attendance', title: 'Absensi' },
    { path: 'service', section: 'service', title: 'Layanan' },
    { path: 'history', section: 'history', title: 'Riwayat' },
];
const router = createRouter({
    history: createWebHistory(),
    scrollBehavior: () => ({ top: 0 }),
    routes: [
        { path: '/', redirect: '/login' },
        {
            path: '/login',
            name: 'login',
            component: () => import('@/pages/auth/PrototypeLoginPage.vue'),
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
        ...(['driver', 'user'] as const).map((role) => ({
            path: '/' + role,
            component: () => import('@/layouts/AuthenticatedLayout.vue'),
            meta: { roles: [role] },
            children: [
                ...portalChildren
                    .filter(
                        (item) =>
                            role === 'driver' || !['service', 'attendance'].includes(item.path),
                    )
                    .map((item) =>
                        role === 'driver' && item.path === 'service'
                            ? { path: item.path, redirect: '/driver' }
                            : {
                                  path: item.path,
                                  component: () => import('@/pages/driver/MobilePortalPage.vue'),
                                  meta: { section: item.section, title: item.title },
                              },
                    ),
                ...(role === 'driver'
                    ? [
                          {
                              path: 'history/:sessionId',
                              name: 'driver-history-detail',
                              component: () => import('@/pages/driver/MobilePortalPage.vue'),
                              meta: { section: 'history-detail', title: 'Detail layanan' },
                          },
                      ]
                    : [
                          {
                              path: 'history/:serviceId',
                              name: 'user-history-detail',
                              component: () => import('@/pages/driver/MobilePortalPage.vue'),
                              meta: { section: 'history-detail', title: 'Detail layanan' },
                          },
                      ]),
                {
                    path: 'account',
                    component: () => import('@/pages/auth/AccountSettingsPage.vue'),
                    meta: { section: 'account', title: 'Akun' },
                },
                { path: ':pathMatch(.*)*', redirect: '/' + role },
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
    void nextTick(() => document.getElementById('main-content')?.focus({ preventScroll: true }));
});
export default router;
