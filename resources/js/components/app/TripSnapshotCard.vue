<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import { Check, Clock3 } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatClock, formatDuration, tripDuration, tripState } from '@/lib/driver-overview';
import { passengerRole, tripClosure } from '@/lib/trip-flow';
import type { TripSnapshot } from '@/types/driver';

const props = defineProps<{
    trip: TripSnapshot;
    asOf: string;
    compact?: boolean;
    link?: boolean;
}>();
const status = computed(
    () =>
        ({
            waiting: 'Menunggu',
            ready: 'Siap Drive In',
            active: 'Berlangsung',
            completed: 'Selesai',
        })[tripState(props.trip)],
);
</script>

<template>
    <article class="panel flex flex-col gap-4" :aria-label="`Trip ${trip.id}`">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="num text-[13px] text-muted-foreground">{{ trip.id }}</span>
            <Badge variant="secondary" class="rounded-sm font-normal">{{ status }}</Badge>
        </div>
        <div>
            <h2 class="text-base font-medium">{{ trip.title }}</h2>
            <p class="mt-1 text-sm break-words">
                {{ trip.origin }} <span class="px-1 text-muted-foreground" aria-label="ke">→</span>
                {{ trip.destination }}
            </p>
            <p class="mt-2 text-[13px] break-words text-muted-foreground">
                {{ trip.passenger }} · {{ trip.workType }}
            </p>
        </div>
        <dl class="grid grid-cols-2 gap-4 border-y border-border py-4 text-[13px]">
            <div>
                <dt class="text-muted-foreground">Drive In</dt>
                <dd class="num mt-2 text-sm">{{ formatClock(trip.driveInAt) }}</dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Durasi Trip</dt>
                <dd class="num mt-2 text-sm">{{ formatDuration(tripDuration(trip, asOf)) }}</dd>
            </div>
        </dl>
        <ul v-if="!compact" class="flex flex-col gap-3 text-[13px]" aria-label="Konfirmasi Trip">
            <li
                v-for="(event, index) in trip.startConfirmations"
                :key="index"
                class="flex items-center gap-2"
            >
                <Check
                    v-if="event.at"
                    class="size-3.5 shrink-0"
                    aria-label="Sudah dikonfirmasi"
                /><Clock3
                    v-else
                    class="size-3.5 shrink-0 text-muted-foreground"
                    :aria-label="trip.driveInAt ? 'Scan tidak tercatat' : 'Menunggu konfirmasi'"
                />
                <span class="flex-1">{{ event.actor }}</span><span
                    class="num text-muted-foreground"
                    >{{
                        event.at
                            ? formatClock(event.at)
                            : trip.driveInAt && trip.workflow?.review === 'pending-ga'
                              ? 'Tanpa scan'
                              : 'Menunggu'
                    }}</span
                >
            </li>
            <li
                v-if="
                    trip.dropOffAt &&
                    trip.workflow?.protocol !== 'simple-v2' &&
                    (passengerRole(trip) === 'guest' ||
                        trip.workflow?.events.some((event) => event.type === 'management-drop'))
                "
                class="flex items-center gap-2"
            >
                <Check class="size-3.5 shrink-0" aria-hidden="true" /><span class="flex-1">{{
                    passengerRole(trip) === 'management'
                        ? 'Turun di tujuan kunjungan'
                        : 'Penumpang turun'
                }}</span
                ><span class="num text-muted-foreground">{{ formatClock(trip.dropOffAt) }}</span>
            </li>
            <li v-if="trip.driveInAt" class="flex items-center gap-2">
                <Check
                    v-if="trip.endConfirmation.at"
                    class="size-3.5 shrink-0"
                    aria-label="Sudah dikonfirmasi"
                /><Clock3
                    v-else
                    class="size-3.5 shrink-0 text-muted-foreground"
                    :aria-label="trip.completedAt ? 'Scan tidak tercatat' : 'Menunggu konfirmasi'"
                />
                <span class="flex-1">{{
                    trip.endConfirmation.actor === 'Management'
                        ? 'Management · turun terakhir'
                        : `${trip.endConfirmation.actor} · akhir`
                }}</span><span class="num text-muted-foreground">{{
                    trip.endConfirmation.at
                        ? formatClock(trip.endConfirmation.at)
                        : trip.completedAt
                          ? 'Tanpa scan'
                          : 'Menunggu'
                }}</span>
            </li>
        </ul>
        <p v-if="!compact && !trip.driveInAt" class="text-[13px] leading-5 text-muted-foreground">
            Durasi dimulai saat Drive In.
        </p>
        <p
            v-if="trip.workflow?.protocol === 'simple-v2'"
            class="text-xs leading-5 text-muted-foreground"
        >
            Penumpang tidak perlu scan pada setiap Trip. Konfirmasi perwakilan dilakukan pada akhir
            sesi kerja di luar AST.
        </p>
        <p
            v-else-if="
                !compact && trip.kind === 'inter-office' && trip.dropOffAt && !trip.completedAt
            "
            class="text-[13px] leading-5 text-muted-foreground"
        >
            {{
                tripClosure(trip) === 'pending'
                    ? 'Konfirmasi akhir di luar AST untuk penumpang ini belum ditetapkan.'
                    : 'Trip tetap aktif hingga konfirmasi akhir.'
            }}
        </p>
        <p v-if="trip.workflow?.source === 'security'" class="text-[13px] text-muted-foreground">
            Ditugaskan Security
        </p>
        <p
            v-if="trip.completedAt || trip.workflow?.review === 'pending-ga'"
            class="text-[13px] text-muted-foreground"
        >
            {{
                trip.workflow?.review === 'pending-ga'
                    ? 'Perlu review GA · ada konfirmasi tanpa scan'
                    : 'Selesai operasional · belum verifikasi GA'
            }}
        </p>
        <Button v-if="link" as-child variant="outline" class="w-full"
            ><RouterLink :to="{ name: 'driver-trip-detail', params: { tripId: trip.id } }"
                >Lihat detail Trip</RouterLink
            ></Button
        >
    </article>
</template>
