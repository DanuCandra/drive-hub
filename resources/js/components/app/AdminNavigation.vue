<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import {
    LayoutDashboard,
    ClipboardList,
    CalendarDays,
    ChartColumn,
    Users,
    Car,
    Clock3,
    Settings2,
    ShieldCheck,
    History,
    ChevronRight,
    UserRound,
} from '@lucide/vue';
import AppBrand from './AppBrand.vue';
import type { DashboardRole } from '@/mocks/admin-dashboard';

const props = defineProps<{
    role: DashboardRole;
    active: string;
    pending: number;
    profileName: string;
    profileInitials: string;
    profileRole?: DashboardRole;
    operational?: boolean;
}>();

const primary = computed(() =>
    (props.role === 'ga'
        ? [
              { id: 'overview', label: 'Ringkasan', icon: LayoutDashboard },
              { id: 'attendance', label: 'Absensi', icon: ClipboardList, count: props.pending },
              { id: 'requests', label: 'Permintaan', icon: CalendarDays, count: 2 },
              { id: 'reports', label: 'Laporan', icon: ChartColumn },
          ]
        : [
              { id: 'overview', label: 'Ringkasan', icon: LayoutDashboard },
              { id: 'access', label: 'Hak akses', icon: ShieldCheck },
              { id: 'audit', label: 'Audit log', icon: History },
          ]
    ).filter((item) => !props.operational || item.id === 'overview'),
);
const secondary = computed(() => [
    { id: 'accounts', label: 'Akun', icon: Users },
    { id: 'drivers', label: 'Driver', icon: UserRound },
    { id: 'passengers', label: 'User', icon: Users },
    { id: 'vehicles', label: 'Kendaraan', icon: Car },
    { id: 'standards', label: 'Standar waktu', icon: Clock3 },
]);
function target(id: string): string | undefined {
    if (id === 'overview') return '/review/design';
    if (['accounts', 'drivers', 'passengers', 'vehicles', 'standards'].includes(id))
        return '/review/master/' + id;
    return undefined;
}
</script>

<template>
    <div class="admin-sidebar-inner">
        <div class="admin-brand">
            <AppBrand compact />
        </div>
        <nav class="admin-navigation" aria-label="Navigasi dashboard">
            <div class="admin-nav-group">
                <component
                    v-for="item in primary"
                    :is="target(item.id) ? RouterLink : 'span'"
                    :to="target(item.id)"
                    :aria-label="item.label"
                    :key="item.id"
                    class="admin-nav-link"
                    :class="{ 'is-current': active === item.id }"
                    :aria-current="active === item.id ? 'page' : undefined"
                >
                    <component :is="item.icon" aria-hidden="true" />
                    <span>{{ item.label }}</span>
                    <span v-if="'count' in item && item.count" class="admin-nav-count">{{
                        item.count
                    }}</span>
                </component>
            </div>
            <div class="admin-nav-group">
                <p class="admin-nav-label">Master data</p>
                <RouterLink
                    v-for="item in secondary"
                    :to="'/review/master/' + item.id"
                    :aria-label="item.label"
                    :key="item.id"
                    class="admin-nav-link"
                    :class="{ 'is-current': active === item.id }"
                    :aria-current="active === item.id ? 'page' : undefined"
                >
                    <component :is="item.icon" aria-hidden="true" />
                    <span>{{ item.label }}</span>
                </RouterLink>
            </div>
        </nav>
        <div class="admin-sidebar-bottom">
            <span
                v-if="!props.operational"
                class="admin-nav-link"
                :class="{ 'is-current': active === 'settings' }"
                :aria-current="active === 'settings' ? 'page' : undefined"
            >
                <Settings2 aria-hidden="true" /><span>Pengaturan</span>
            </span>
            <RouterLink to="/review/account" class="admin-profile" aria-label="Buka akun">
                <span class="admin-avatar admin-profile-avatar">{{ profileInitials }}</span>
                <span
                    ><strong>{{ profileName }}</strong
                    ><small>{{
                        (profileRole ?? role) === 'ga' ? 'General Affairs' : 'Administrator'
                    }}</small></span
                >
                <ChevronRight aria-hidden="true" />
            </RouterLink>
        </div>
    </div>
</template>
