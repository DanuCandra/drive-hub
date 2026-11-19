<script setup lang="ts">
import { computed, ref } from 'vue';
import AppSheet from '@/components/app/AppSheet.vue';
import { RouterLink, useRoute } from 'vue-router';
import { ArrowLeft } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import PageHeader from '@/components/app/PageHeader.vue';
import OverviewContent from '@/components/app/OverviewContent.vue';
import WorkSessionCard from '@/components/app/WorkSessionCard.vue';
import TripSnapshotCard from '@/components/app/TripSnapshotCard.vue';
import { useDriverOverview } from '@/composables/useDriverOverview';
import { isBusinessTripActive, workSessions } from '@/lib/business-trip';
import { elapsedMinutes, formatDuration, tripDuration, workDuration } from '@/lib/driver-overview';
const route = useRoute();
const { portal, summary, retry } = useDriverOverview();
const assignment = computed(
    () =>
        [portal.overview?.businessTrip, ...(portal.overview?.previousBusinessTrips ?? [])].find(
            (item) => item?.id === String(route.params.assignmentId),
        ) ?? null,
);
const completeOpen = ref(false);
const completeError = ref('');
async function finish(): Promise<void> {
    if (!assignment.value) return;
    try {
        if (await portal.completeBusinessTrip(assignment.value.id)) completeOpen.value = false;
    } catch (cause) {
        completeError.value =
            cause instanceof Error ? cause.message : 'Business Trip belum dapat diselesaikan.';
    }
}
const active = computed(
    () =>
        portal.overview &&
        isBusinessTripActive(assignment.value, portal.overview.driver.id, portal.overview.asOf),
);
const sessions = computed(() =>
    portal.overview
        ? workSessions(portal.overview)
              .filter((session) => session.businessTripId === assignment.value?.id)
              .slice()
              .reverse()
        : [],
);
const trips = computed(
    () =>
        portal.overview?.trips.filter(
            (trip) => trip.workflow?.businessTripId === assignment.value?.id,
        ) ?? [],
);
const workMinutes = computed(() =>
    sessions.value.reduce<number | null>((total, session) => {
        const duration = workDuration(session, portal.overview!.asOf);
        return total === null || duration === null ? null : total + duration;
    }, 0),
);
const rawMinutes = computed(() =>
    sessions.value.reduce(
        (total, session) =>
            total + elapsedMinutes(session.clockInAt, session.clockOutAt ?? portal.overview!.asOf),
        0,
    ),
);
const tripMinutes = computed(() =>
    trips.value.reduce((total, trip) => total + tripDuration(trip, portal.overview!.asOf), 0),
);
const hasSession = computed(
    () => portal.overview?.workSession && !portal.overview.workSession.clockOutAt,
);
const day = (value: string) =>
    new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(new Date(`${value}T00:00:00+07:00`));
</script>
<template>
    <div class="flex flex-col gap-5">
        <RouterLink
            :to="{ name: 'driver-trips' }"
            class="inline-flex min-h-11 items-center gap-2 self-start text-sm"
            ><ArrowLeft class="size-4" aria-hidden="true" />Daftar Trip</RouterLink
        >
        <PageHeader title="Business Trip" :subtitle="assignment?.id ?? 'Dinas Anda'" />
        <OverviewContent :state="portal.state" @retry="retry">
            <template v-if="assignment && portal.overview">
                <section class="panel flex flex-col gap-4" aria-label="Business Trip">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-lg font-medium">{{ assignment.title }}</h2>
                        <Badge variant="secondary" class="rounded-sm font-normal">{{
                            assignment.status === 'completed'
                                ? 'Selesai'
                                : active
                                  ? 'Aktif'
                                  : 'Di luar periode'
                        }}</Badge>
                    </div>
                    <p class="text-sm">{{ assignment.origin }} → {{ assignment.destination }}</p>
                    <p class="num text-[13px] text-muted-foreground">
                        {{ day(assignment.startsOn) }} – {{ day(assignment.endsOn) }}
                    </p>
                    <p class="text-[13px] text-muted-foreground">
                        {{ portal.overview.vehicle.code }} · {{ portal.overview.vehicle.plate }}
                    </p>
                    <p class="text-sm leading-6">
                        Sesi kerja tetap dicatat terpisah sepanjang dinas.
                    </p>
                    <p v-if="assignment.createdBy" class="text-[13px] text-muted-foreground">
                        Dibuat oleh {{ assignment.createdBy }}
                    </p>
                    <Button v-if="summary?.currentTrip" as-child
                        ><RouterLink
                            :to="{
                                name: 'driver-trip-detail',
                                params: { tripId: summary.currentTrip.id },
                            }"
                            >Lanjutkan Trip</RouterLink
                        ></Button
                    ><Button v-else-if="active" as-child
                        ><RouterLink
                            :to="{ name: hasSession ? 'driver-trip-create' : 'driver-attendance' }"
                            >{{ hasSession ? 'Buat Trip dinas' : 'Buka absensi' }}</RouterLink
                        ></Button
                    >
                </section>
                <section
                    class="rounded-lg border border-border px-5"
                    aria-label="Ringkasan sesi dalam dinas"
                >
                    <dl class="detail-list">
                        <div>
                            <dt>Jumlah sesi kerja</dt>
                            <dd data-metric="business-session-count">{{ sessions.length }}</dd>
                        </div>
                        <div>
                            <dt>Durasi kerja efektif</dt>
                            <dd data-metric="business-work-duration">
                                {{ formatDuration(workMinutes) }}
                            </dd>
                        </div>
                        <div>
                            <dt>Durasi mentah</dt>
                            <dd>{{ formatDuration(rawMinutes) }}</dd>
                        </div>
                        <div>
                            <dt>Jumlah Trip</dt>
                            <dd data-metric="business-trip-count">{{ trips.length }}</dd>
                        </div>
                        <div>
                            <dt>Durasi Trip</dt>
                            <dd data-metric="business-trip-duration">
                                {{ formatDuration(tripMinutes) }}
                            </dd>
                        </div>
                    </dl>
                    <p class="pb-4 text-xs leading-5 text-muted-foreground">
                        Ringkasan sementara · belum menjadi durasi final penggajian.
                    </p>
                </section>
                <section class="flex flex-col gap-4" aria-labelledby="business-sessions-heading">
                    <h2 id="business-sessions-heading" class="section-heading">
                        Sesi kerja dalam dinas
                    </h2>
                    <WorkSessionCard
                        v-for="session in sessions"
                        :key="session.id"
                        :session="session"
                        :as-of="portal.overview.asOf"
                    />
                </section>
                <section class="flex flex-col gap-4" aria-labelledby="business-trips-heading">
                    <h2 id="business-trips-heading" class="section-heading">Trip dalam dinas</h2>
                    <TripSnapshotCard
                        v-for="trip in trips"
                        :key="trip.id"
                        :trip="trip"
                        :as-of="portal.overview.asOf"
                        compact
                        link
                    />
                    <p v-if="!trips.length" class="text-sm text-muted-foreground">
                        Belum ada perjalanan dalam Business Trip ini.
                    </p>
                </section>
            </template>
            <section v-else class="panel flex flex-col gap-4">
                <h2 class="text-base font-medium">Business Trip tidak ditemukan</h2>
                <Button as-child variant="outline"
                    ><RouterLink :to="{ name: 'driver-trips' }">Kembali ke Trip</RouterLink></Button
                >
            </section>
        </OverviewContent>
    </div>
    <div
        v-if="
            assignment?.status === 'active' && portal.overview?.businessTrip?.id === assignment.id
        "
        class="mt-5"
    >
        <Button
            id="finish-business-trip"
            variant="outline"
            class="w-full"
            @click="completeOpen = true"
            >Selesaikan Business Trip</Button
        >
    </div>
    <AppSheet
        v-model:open="completeOpen"
        title="Selesaikan Business Trip?"
        description="Sesi kerja dan Trip yang sudah tercatat tetap tersimpan. Selesaikan Trip aktif dan Clock OUT terlebih dahulu."
        ><p v-if="completeError" role="alert" class="mb-4 text-sm text-destructive">
            {{ completeError }}
        </p>
        <Button
            id="confirm-business-complete"
            class="w-full"
            :disabled="portal.saving"
            @click="finish"
            >Selesaikan</Button
        ></AppSheet
    >
</template>
