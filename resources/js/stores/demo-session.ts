import { computed, ref } from 'vue';
import { defineStore } from 'pinia';
import { driverAuth } from '@/services';
import { persistDemoSession, removeDemoSession, restoreDemoSession } from '@/lib/demo-session';
import type { DemoCredentials } from '@/types/driver';

export const useDemoSessionStore = defineStore('demo-session', () => {
    const driver = ref(restoreDemoSession());
    const isPersistent = ref(true);
    const isSignedIn = computed(() => driver.value !== null);

    async function signIn(credentials: DemoCredentials): Promise<void> {
        const profile = await driverAuth.signIn(credentials);
        isPersistent.value = persistDemoSession(profile.id);
        driver.value = profile;
    }

    function signOut(): void {
        removeDemoSession();
        driver.value = null;
        isPersistent.value = true;
    }

    return { driver, isPersistent, isSignedIn, signIn, signOut };
});
