<script setup lang="ts">
import { RouterLink, RouterView } from 'vue-router';
import AppBrand from '@/components/app/AppBrand.vue';
import BottomNavigation from '@/components/app/BottomNavigation.vue';
import DemoInfo from '@/components/app/DemoInfo.vue';
import { useDemoSessionStore } from '@/stores/demo-session';
import { useDriverPortalStore } from '@/stores/driver-portal';

const session = useDemoSessionStore();
const portal = useDriverPortalStore();
</script>

<template>
    <div class="app-shell driver-shell">
        <a class="skip-link" href="#main-content">Lewati ke konten</a>
        <header class="app-topbar">
            <AppBrand compact />
            <div class="flex items-center gap-2">
                <DemoInfo />
                <RouterLink
                    :to="{ name: 'driver-account' }"
                    class="avatar-link"
                    :aria-label="`Buka akun ${session.driver?.name ?? 'sopir'}`"
                >
                    {{ session.driver?.initials }}
                </RouterLink>
            </div>
        </header>
        <main id="main-content" class="page-content" tabindex="-1">
            <p
                v-if="!session.isPersistent || !portal.isAttendancePersistent"
                class="rounded-md bg-secondary p-3 text-sm"
                role="status"
            >
                Data demo hanya tersimpan di tab ini.
            </p>
            <RouterView />
        </main>
        <BottomNavigation />
    </div>
</template>
