<script setup lang="ts">
import { computed, ref } from 'vue';
import { History } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import EmptyState from '@/components/app/EmptyState.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import OverviewContent from '@/components/app/OverviewContent.vue';
import WorkSessionCard from '@/components/app/WorkSessionCard.vue';
import TripSnapshotCard from '@/components/app/TripSnapshotCard.vue';
import { useDriverOverview } from '@/composables/useDriverOverview';
import { formatDemoDate, formatDuration, tripDuration } from '@/lib/driver-overview';
import { workSessions } from '@/lib/business-trip';

const { portal, summary, retry } = useDriverOverview();
const selected = ref<'attendance' | 'trip'>('attendance');
const sessions = computed(() =>
    portal.overview ? [...workSessions(portal.overview)].reverse() : [],
);
const totalTripMinutes = computed(
    () =>
        portal.overview?.trips.reduce(
            (total, trip) => total + tripDuration(trip, portal.overview!.asOf),
            0,
        ) ?? 0,
);
</script>

<template>
    <div class="flex flex-col gap-6">
        <PageHeader title="Riwayat" subtitle="Aktivitas kerja Anda"
            ><Badge variant="secondary" class="mt-1 rounded-sm font-normal"
                >Pratinjau</Badge
            ></PageHeader
        >
        <div
            class="grid grid-cols-2 gap-1 rounded-lg bg-secondary p-1"
            role="group"
            aria-label="Jenis riwayat"
        >
            <button
                :class="['filter-button', { selected: selected === 'attendance' }]"
                :aria-pressed="selected === 'attendance'"
                @click="selected = 'attendance'"
            >
                Absensi</button
            ><button
                :class="['filter-button', { selected: selected === 'trip' }]"
                :aria-pressed="selected === 'trip'"
                @click="selected = 'trip'"
            >
                Trip
            </button>
        </div>
        <OverviewContent :state="portal.state" @retry="retry">
            <section
                v-if="portal.overview && summary"
                class="flex flex-col gap-4"
                :aria-label="`Riwayat ${selected === 'attendance' ? 'absensi' : 'Trip'}`"
            >
                <p class="text-xs text-muted-foreground">
                    {{ formatDemoDate(portal.overview.asOf) }}
                </p>
                <template v-if="selected === 'attendance'">
                    <p class="num text-xs text-muted-foreground">
                        {{ sessions.length }} sesi kerja
                    </p>
                    <WorkSessionCard
                        v-for="session in sessions"
                        :key="session.id"
                        :session="session"
                        :as-of="portal.overview.asOf"
                    />
                    <div v-if="!sessions.length" class="rounded-lg border border-border">
                        <EmptyState
                            title="Belum ada riwayat absensi"
                            description="Aktivitas Anda akan tersimpan di sini."
                            ><template #icon><History aria-hidden="true" /></template
                        ></EmptyState>
                    </div>
                </template>
                <template v-else>
                    <p class="num text-xs text-muted-foreground">
                        {{ portal.overview.trips.length }} Trip ·
                        {{ formatDuration(totalTripMinutes) }}
                    </p>
                    <TripSnapshotCard
                        v-for="trip in portal.overview.trips"
                        :key="trip.id"
                        :trip="trip"
                        :as-of="portal.overview.asOf"
                        compact
                        link
                    />
                    <div
                        v-if="!portal.overview.trips.length"
                        class="rounded-lg border border-border"
                    >
                        <EmptyState
                            title="Belum ada riwayat Trip"
                            description="Aktivitas Anda akan tersimpan di sini."
                            ><template #icon><History aria-hidden="true" /></template
                        ></EmptyState>
                    </div>
                </template>
            </section>
        </OverviewContent>
    </div>
</template>
