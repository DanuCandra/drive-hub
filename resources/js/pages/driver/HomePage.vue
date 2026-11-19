<script setup lang="ts">
import { computed, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { ArrowRight, CarFront, ChevronRight, MapPin } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import PageHeader from '@/components/app/PageHeader.vue';
import AppSheet from '@/components/app/AppSheet.vue';
import OverviewContent from '@/components/app/OverviewContent.vue';
import VehicleAvailabilityCard from '@/components/app/VehicleAvailabilityCard.vue';
import { useDriverOverview } from '@/composables/useDriverOverview';
import { formatClock, formatDemoDate, formatDuration } from '@/lib/driver-overview';
import { demoDateTime } from '@/lib/attendance';

const { session, portal, summary, retry } = useDriverOverview();
const vehicleOpen = ref(false);
const firstName = computed(() => session.driver?.name.split(' ')[0] ?? 'Sopir');
const nextActionTarget = computed(() =>
    summary.value?.currentTrip
        ? { name: 'driver-trip-detail', params: { tripId: summary.value.currentTrip.id } }
        : {
              name:
                  summary.value?.nextAction.state === 'working'
                      ? 'driver-trip-create'
                      : (summary.value?.nextAction.route ?? 'driver-attendance'),
          },
);
const overnight = computed(
    () =>
        portal.overview?.workSession &&
        demoDateTime(portal.overview.workSession.clockInAt).slice(0, 10) !==
            demoDateTime(portal.overview.workSession.clockOutAt ?? portal.overview.asOf).slice(
                0,
                10,
            ),
);
</script>

<template>
    <div class="flex flex-col gap-6">
        <PageHeader
            title="Beranda"
            :subtitle="
                portal.overview ? formatDemoDate(portal.overview.asOf) : 'Ringkasan hari ini'
            "
        />
        <OverviewContent :state="portal.state" @retry="retry">
            <template v-if="portal.overview && summary">
                <section
                    class="panel flex flex-col gap-5"
                    aria-labelledby="today-heading"
                    :data-condition="summary.nextAction.state"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-[13px] text-muted-foreground">Hari ini, {{ firstName }}</p>
                        <Badge variant="secondary" class="rounded-sm font-normal">{{
                            summary.nextAction.status
                        }}</Badge>
                    </div>
                    <div>
                        <h2
                            id="today-heading"
                            class="text-[22px] font-medium leading-7 tracking-tight"
                        >
                            {{ summary.nextAction.title }}
                        </h2>
                        <p class="mt-2 text-sm leading-6 text-muted-foreground">
                            {{ summary.nextAction.description }}
                        </p>
                    </div>
                    <div
                        v-if="summary.currentTrip"
                        class="flex flex-col gap-1.5 border-t border-border pt-4"
                    >
                        <span class="num text-[13px] text-muted-foreground"
                            >{{ summary.currentTrip.id }} · {{ summary.currentTrip.title }}</span
                        >
                        <p class="text-sm font-medium break-words">
                            {{ summary.currentTrip.origin }}
                            <span class="px-1 text-muted-foreground" aria-label="ke">→</span>
                            {{ summary.currentTrip.destination }}
                        </p>
                    </div>
                    <div
                        v-else-if="!portal.overview.workSession"
                        class="assignment-slip border-t border-border pt-4"
                    >
                        <div class="flex flex-col gap-1.5">
                            <span class="text-[13px] text-muted-foreground">{{
                                portal.overview.driver.shift.name
                            }}</span><span class="num text-xl">{{
                                portal.overview.driver.shift.startsAt
                            }}</span>
                        </div>
                        <div class="flex flex-col items-end gap-2 border-l border-border pl-4">
                            <span class="text-[13px] text-muted-foreground">Lokasi absensi</span
                            ><span class="flex items-center gap-1.5 text-sm font-medium"
                                ><MapPin class="size-4" aria-hidden="true" />{{
                                    portal.overview.driver.location.name
                                }}</span
                            >
                        </div>
                    </div>
                    <Button as-child class="w-full justify-between"
                        ><RouterLink id="home-next-action" :to="nextActionTarget"
                            >{{ summary.nextAction.label
                            }}<ArrowRight class="size-4" aria-hidden="true" /></RouterLink
                    ></Button>
                </section>
                <section
                    class="overflow-hidden rounded-lg border border-border"
                    aria-labelledby="summary-heading"
                >
                    <div class="flex flex-col gap-2 px-5 pt-5 pb-4">
                        <div class="flex items-center justify-between gap-2">
                            <h2 id="summary-heading" class="text-sm font-medium">
                                {{
                                    overnight || portal.overview.businessTrip
                                        ? 'Ringkasan sesi kerja'
                                        : 'Ringkasan hari ini'
                                }}
                            </h2>
                            <span class="num text-[13px] text-muted-foreground"
                                >{{ formatClock(portal.overview.asOf) }} WIB</span
                            >
                        </div>
                        <p class="mt-1 text-[13px] text-muted-foreground">
                            {{
                                portal.overview.businessTrip
                                    ? 'Durasi kerja · sesi ini'
                                    : 'Durasi kerja · efektif'
                            }}
                        </p>
                        <p class="num text-[30px] leading-9" data-metric="work-duration">
                            {{ formatDuration(summary.workMinutes) }}
                        </p>
                        <p class="text-[13px] text-muted-foreground">
                            {{
                                summary.workMinutes === null
                                    ? 'Jam efektif menunggu review'
                                    : portal.overview.workSession?.review === 'verified'
                                      ? 'Terverifikasi'
                                      : portal.overview.workSession
                                        ? 'Sementara · belum verifikasi'
                                        : 'Belum ada sesi kerja'
                            }}
                        </p>
                    </div>
                    <dl class="grid grid-cols-2 border-t border-border text-[13px]">
                        <div class="px-5 py-4">
                            <dt class="text-muted-foreground">Jumlah Trip</dt>
                            <dd class="num mt-2 text-xl" data-metric="trip-count">
                                <span>{{ summary.tripCount }}</span>
                            </dd>
                            <dd v-if="summary.tripCount" class="mt-1 text-muted-foreground">
                                {{ summary.completedTrips }} selesai
                            </dd>
                        </div>
                        <div class="border-l border-border px-5 py-4">
                            <dt class="text-muted-foreground">Durasi Trip</dt>
                            <dd class="num mt-2 text-xl" data-metric="trip-duration">
                                {{ formatDuration(summary.tripMinutes) }}
                            </dd>
                            <dd class="mt-1 text-muted-foreground">Sejak Drive In</dd>
                        </div>
                    </dl>
                </section>
                <VehicleAvailabilityCard />
                <section
                    v-if="!portal.overview.fleet"
                    class="flex flex-col gap-3"
                    aria-labelledby="vehicle-heading"
                >
                    <h2 id="vehicle-heading" class="section-heading">Kendaraan Anda</h2>
                    <button
                        class="vehicle-row"
                        :aria-label="`Lihat detail kendaraan ${portal.overview.vehicle.code}`"
                        @click="vehicleOpen = true"
                    >
                        <CarFront class="size-7 shrink-0 stroke-[1.3]" aria-hidden="true" />
                        <span class="flex min-w-0 flex-1 flex-col gap-1 text-left"
                            ><span class="text-sm font-medium">{{
                                portal.overview.vehicle.code
                            }}</span
                            ><span class="num text-[13px] text-muted-foreground">{{
                                portal.overview.vehicle.plate
                            }}</span></span
                        >
                        <ChevronRight
                            class="size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </button>
                    <p class="flex items-start gap-1.5 text-[13px] leading-5 text-muted-foreground">
                        <MapPin class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" /><span
                            class="min-w-0 break-words"
                            >{{
                                portal.overview.vehicleLocationNote
                                    ? 'Lokasi tercatat di'
                                    : 'Terakhir dikonfirmasi di'
                            }}
                            {{ portal.overview.vehicleLocation }}</span
                        >
                    </p>
                    <p
                        v-if="portal.overview.vehicleLocationNote"
                        class="text-xs leading-5 text-muted-foreground"
                    >
                        {{ portal.overview.vehicleLocationNote }}
                    </p>
                </section>
                <section
                    v-if="summary.events.length"
                    class="flex flex-col gap-1"
                    aria-labelledby="activity-heading"
                >
                    <div class="flex items-center justify-between gap-3">
                        <h2 id="activity-heading" class="section-heading">Aktivitas terakhir</h2>
                        <RouterLink
                            :to="{ name: 'driver-history' }"
                            class="inline-flex min-h-11 items-center gap-1 text-[13px]"
                            >Riwayat<ChevronRight class="size-3.5" aria-hidden="true"
                        /></RouterLink>
                    </div>
                    <ul class="divide-y divide-border">
                        <li
                            v-for="event in summary.events.slice(0, 2)"
                            :key="event.id"
                            class="flex items-start gap-4 py-3"
                        >
                            <span class="num pt-0.5 text-[13px] text-muted-foreground">{{
                                formatClock(event.at)
                            }}</span>
                            <div class="flex min-w-0 flex-col gap-1">
                                <span class="text-sm">{{ event.label }}</span><span
                                    class="text-[13px] leading-5 text-muted-foreground"
                                    >{{ event.detail }}</span
                                >
                            </div>
                        </li>
                    </ul>
                </section>
            </template>
        </OverviewContent>
    </div>
    <AppSheet
        v-model:open="vehicleOpen"
        title="Kendaraan Anda"
        description="Kendaraan default pada akun demo ini."
    >
        <dl v-if="portal.overview" class="detail-list">
            <div>
                <dt>Kode kendaraan</dt>
                <dd>{{ portal.overview.vehicle.code }}</dd>
            </div>
            <div>
                <dt>Nomor polisi</dt>
                <dd>{{ portal.overview.vehicle.plate }}</dd>
            </div>
            <div>
                <dt>Model</dt>
                <dd>{{ portal.overview.vehicle.model }}</dd>
            </div>
            <div>
                <dt>
                    {{
                        portal.overview.vehicleLocationNote
                            ? 'Lokasi tercatat'
                            : 'Konfirmasi lokasi terakhir'
                    }}
                </dt>
                <dd class="max-w-[60%] break-words">{{ portal.overview.vehicleLocation }}</dd>
            </div>
        </dl>
        <Button class="mt-5 w-full" @click="vehicleOpen = false">Tutup</Button>
    </AppSheet>
</template>
