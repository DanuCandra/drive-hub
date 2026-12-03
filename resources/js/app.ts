import '../css/app.css';
import '../css/design-system.css';
import '../css/portal.css';
import '../css/auth.css';
import '../css/ui-mobile.css';
import { createApp } from 'vue';
import { createPinia } from 'pinia';
import App from './App.vue';
import router from './router';

createApp(App).use(createPinia()).use(router).mount('#app');
