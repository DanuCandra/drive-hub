import '../css/ui-mobile-utilities.css';
import '../css/ui-mobile.css';
import { createApp } from 'vue';
import { createPinia } from 'pinia';
import UiMobileApp from './UiMobileApp.vue';
import { uiMobileRouter } from './router/ui-mobile';
import { useUiMobileStore } from './stores/ui-mobile';

const pinia = createPinia();
const preview = useUiMobileStore(pinia);

uiMobileRouter.afterEach((route) => {
    const portal = route.meta.portal;
    if (portal === 'driver' || portal === 'user') preview.selectPortal(portal);
    document.title = `${String(route.meta.title ?? 'DriveHub')} · AST DriveHub`;
});

createApp(UiMobileApp).use(pinia).use(uiMobileRouter).mount('#ui-mobile-app');
