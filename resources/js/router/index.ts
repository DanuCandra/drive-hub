import { nextTick } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import { usePrototypeStore } from '@/stores/prototype';
import { canAccessRole, roleHome } from '@/lib/prototype-navigation';

export function safeDriverRedirect(value: unknown): string {
    return typeof value === 'string' && /^\/driver(?:\/|$)/.test(value) ? value : '/driver';
}
const areas = ['driver', 'user', 'review'] as const;
const router = createRouter({
    history: createWebHistory(),
    scrollBehavior: () => ({ top: 0 }),
    routes: [
        { path: '/', redirect: '/login' },
        {
            path: '/login',
            name: 'demo-login',
            component: () => import('@/pages/auth/PrototypeLoginPage.vue'),
            meta: { title: 'Masuk' },
        },
        {
            path: '/driver/design-system',
            name: 'design-system-preview',
            component: () => import('@/pages/driver/DesignSystemPage.vue'),
            meta: { title: 'Preview desain' },
        },
        ...areas.map((area) => ({
            path: `/${area}`,
            component: () => import('@/layouts/PortalLayout.vue'),
            meta: { area },
            children: [
                {
                    path: '',
                    name: `${area}-home`,
                    component:
                        area === 'driver'
                            ? () => import('@/pages/driver/DriverPortalPage.vue')
                            : () => import('@/pages/driver/PortalPage.vue'),
                    meta: {
                        section: 'home',
                        title:
                            area === 'driver'
                                ? 'Layanan sopir'
                                : area === 'user'
                                  ? 'Layanan untuk Anda'
                                  : 'Simulasi review',
                    },
                },
                {
                    path: 'service',
                    name: `${area}-service`,
                    component:
                        area === 'driver'
                            ? () => import('@/pages/driver/DriverPortalPage.vue')
                            : () => import('@/pages/driver/PortalPage.vue'),
                    meta: {
                        section: 'service',
                        title: area === 'review' ? 'Review sesi' : 'Layanan hari ini',
                    },
                },
                {
                    path: 'history',
                    name: `${area}-history`,
                    component:
                        area === 'driver'
                            ? () => import('@/pages/driver/DriverPortalPage.vue')
                            : () => import('@/pages/driver/PortalPage.vue'),
                    meta: { section: 'history', title: 'Riwayat kerja' },
                },
                {
                    path: 'account',
                    name: `${area}-account`,
                    component:
                        area === 'driver'
                            ? () => import('@/pages/driver/DriverPortalPage.vue')
                            : () => import('@/pages/driver/PortalPage.vue'),
                    meta: { section: 'account', title: 'Akun saya' },
                },
                ...(area === 'driver'
                    ? [
                          {
                              path: 'history/:sessionId',
                              name: 'driver-history-detail',
                              component: () => import('@/pages/driver/DriverPortalPage.vue'),
                              meta: { section: 'history-detail', title: 'Detail sesi' },
                          },
                      ]
                    : []),
                { path: ':pathMatch(.*)*', redirect: `/${area}` },
            ],
        })),
        { path: '/:pathMatch(.*)*', redirect: '/login' },
    ],
});
router.beforeEach((to) => {
    const store = usePrototypeStore();
    if (typeof to.meta.area === 'string') {
        if (!store.account) return { name: 'demo-login' };
        if (!canAccessRole(store.account.role, to.meta.area)) return roleHome(store.account.role);
    }
    if (to.name === 'demo-login' && store.account) return roleHome(store.account.role);
});
router.afterEach((to) => {
    document.title = `${to.meta.title ?? 'DriveHub'} · AST DriveHub`;
    void nextTick(() => document.getElementById('main-content')?.focus({ preventScroll: true }));
});
export default router;
