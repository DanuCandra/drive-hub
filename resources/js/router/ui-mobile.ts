import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router';
import UiMobileEntryPage from '@/pages/ui-mobile/UiMobileEntryPage.vue';
import UiMobilePortalPage from '@/pages/ui-mobile/UiMobilePortalPage.vue';
import UiMobileComponentsPage from '@/pages/ui-mobile/UiMobileComponentsPage.vue';
import UiMobileDriverHome from '@/pages/ui-mobile/UiMobileDriverHome.vue';
import UiMobileDriverServicePage from '@/pages/ui-mobile/UiMobileDriverServicePage.vue';
import UiMobileDriverHistoryPage from '@/pages/ui-mobile/UiMobileDriverHistoryPage.vue';
import UiMobileAccountPage from '@/pages/ui-mobile/UiMobileAccountPage.vue';
import UiMobileUserHome from '@/pages/ui-mobile/UiMobileUserHome.vue';
import UiMobileUserHistoryPage from '@/pages/ui-mobile/UiMobileUserHistoryPage.vue';

const portalRoutes: RouteRecordRaw[] = (['driver', 'user'] as const).flatMap((portal) => [
    {
        path: `/${portal}`,
        name: `ui-mobile-${portal}`,
        component: portal === 'driver' ? UiMobileDriverHome : UiMobileUserHome,
        meta: { portal, section: 'home', title: 'Beranda' },
    },
    ...(portal === 'driver'
        ? [
              {
                  path: '/driver/service',
                  name: 'ui-mobile-driver-service',
                  component: UiMobileDriverServicePage,
                  meta: { portal, section: 'service', title: 'Layanan' },
              },
          ]
        : []),
    {
        path: `/${portal}/history`,
        name: `ui-mobile-${portal}-history`,
        component: portal === 'driver' ? UiMobileDriverHistoryPage : UiMobileUserHistoryPage,
        meta: { portal, section: 'history', title: 'Riwayat' },
    },
    {
        path: `/${portal}/account`,
        name: `ui-mobile-${portal}-account`,
        component: UiMobileAccountPage,
        props: { portal },
        meta: { portal, section: 'account', title: 'Akun' },
    },
]);

export const uiMobileRouter = createRouter({
    history: createWebHistory('/ui-mobile/'),
    scrollBehavior: () => ({ top: 0 }),
    routes: [
        { path: '/', redirect: { name: 'ui-mobile-entry' } },
        {
            path: '/login',
            name: 'ui-mobile-entry',
            component: UiMobileEntryPage,
            meta: { section: 'login', title: 'Masuk' },
        },
        {
            path: '/components',
            name: 'ui-mobile-components',
            component: UiMobileComponentsPage,
            meta: { title: 'Komponen' },
        },
        ...portalRoutes,
        {
            path: '/:pathMatch(.*)*',
            name: 'ui-mobile-not-found',
            component: UiMobilePortalPage,
            meta: { section: 'not-found', title: 'Halaman tidak ditemukan' },
        },
    ],
});
