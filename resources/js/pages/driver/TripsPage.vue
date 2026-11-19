<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import { ArrowRight, BriefcaseBusiness, ChevronRight, Plus, Route } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import EmptyState from '@/components/app/EmptyState.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import OverviewContent from '@/components/app/OverviewContent.vue';
import TripSnapshotCard from '@/components/app/TripSnapshotCard.vue';
import { useDriverOverview } from '@/composables/useDriverOverview';
import { formatDuration, tripDuration } from '@/lib/driver-overview';
const { portal, summary, retry } = useDriverOverview();
const totalMinutes = computed(
    () =>
        portal.overview?.trips.reduce(
            (total, trip) => total + tripDuration(trip, portal.overview!.asOf),
            0,
        ) ?? 0,
);
const completed = computed(
    () =>
        portal.overview?.trips
            .filter((trip) => trip.completedAt)
            .slice()
            .reverse() ?? [],
);
const hasSession = computed(
    () => portal.overview?.workSession && !portal.overview.workSession.clockOutAt,
);
</script>
<template>
    <div class="flex flex-col gap-6">
        <PageHeader title="Trip" subtitle="Tugas perjalanan Anda" />
        <OverviewContent :state="portal.state" @retry="retry">
            <template v-if="portal.overview && summary">
                <TripSnapshotCard
                    v-if="summary.currentTrip"
                    :trip="summary.currentTrip"
                    :as-of="portal.overview.asOf"
                    link
                />
                <section v-else-if="!hasSession" class="panel flex flex-col gap-4">
                    <h2 class="text-base font-medium">Mulai sesi kerja dahulu</h2>
                    <p class="text-sm leading-6 text-muted-foreground">
                        Clock IN diperlukan sebelum menjalankan Trip.
                    </p>
                    <Button as-child class="w-full justify-between"
                        ><RouterLink :to="{ name: 'driver-attendance' }"
                            >Buka absensi<ArrowRight
                                class="size-4"
                                aria-hidden="true" /></RouterLink
                    ></Button>
                </section>
                <section v-else class="rounded-lg border border-border">
                    <EmptyState
                        title="Siap untuk perjalanan"
                        description="Rencanakan perjalanan Anda."
                        ><template #icon><Route aria-hidden="true" /></template
                    ></EmptyState>
                    <div class="px-5 pb-5">
                        <Button as-child class="w-full"
                            ><RouterLink id="new-trip" :to="{ name: 'driver-trip-create' }"
                                ><Plus class="size-4" aria-hidden="true" />Buat Trip</RouterLink
                            ></Button
                        >
                    </div>
                </section>
                <section class="flex flex-col gap-3" aria-labelledby="business-trip-heading">
                    <h2 id="business-trip-heading" class="section-heading">Business Trip</h2>
                    <RouterLink
                        v-if="portal.overview.businessTrip"
                        :to="{
                            name: 'driver-business-trip',
                            params: { assignmentId: portal.overview.businessTrip.id },
                        }"
                        class="menu-row rounded-lg border border-border"
                        ><BriefcaseBusiness
                            class="size-5 shrink-0 stroke-[1.5]"
                            aria-hidden="true" /><span class="flex flex-1 flex-col gap-1"
                            ><span>{{ portal.overview.businessTrip.title }}</span
                            ><span class="text-xs text-muted-foreground"
                                >{{ portal.overview.businessTrip.id }} ·
                                {{
                                    portal.overview.businessTrip.status === 'completed'
                                        ? 'Selesai'
                                        : 'Dinas beberapa hari'
                                }}</span
                            ></span
                        ><ChevronRight class="size-4" aria-hidden="true"
                    /></RouterLink>
                    <p v-else class="text-[13px] leading-6 text-muted-foreground">
                        Belum ada Business Trip. Anda dapat membuatnya sendiri.
                    </p>
                    <Button
                        v-if="
                            !portal.overview.businessTrip ||
                            portal.overview.businessTrip.status === 'completed'
                        "
                        id="new-business-trip"
                        as-child
                        variant="outline"
                        ><RouterLink :to="{ name: 'driver-business-create' }"
                            >Buat Business Trip</RouterLink
                        ></Button
                    >
                </section>
                <section
                    v-if="completed.length"
                    class="flex flex-col gap-4"
                    aria-labelledby="completed-heading"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 id="completed-heading" class="section-heading">Trip selesai</h2>
                        <p class="num text-xs text-muted-foreground">
                            {{ portal.overview.trips.length }} Trip ·
                            {{ formatDuration(totalMinutes) }}
                        </p>
                    </div>
                    <TripSnapshotCard
                        v-for="trip in completed"
                        :key="trip.id"
                        :trip="trip"
                        :as-of="portal.overview.asOf"
                        compact
                        link
                    />
                </section>
            </template>
        </OverviewContent>
    </div>
</template>
