<script setup lang="ts">
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { useDriverPortalStore } from '@/stores/driver-portal';
import { expectedEndRole, workComparison } from '@/lib/work-evidence';
import { formatClock, formatDuration } from '@/lib/driver-overview';
import type { WorkSessionSnapshot } from '@/types/driver';
const props = defineProps<{ session: WorkSessionSnapshot }>();
const portal = useDriverPortalStore();
const comparison = computed(() =>
    portal.overview ? workComparison(portal.overview, props.session) : null,
);
const current = computed(() => props.session.id === portal.overview?.workSession?.id);
const unfinished = computed(() => portal.overview?.trips.some((trip) => !trip.completedAt));
const error = ref('');
const activities = computed(() =>
    (portal.overview?.fleetEvents ?? []).filter(
        (event) => event.workSessionId === props.session.id,
    ),
);
async function request(): Promise<void> {
    error.value = '';
    try {
        await portal.requestWorkEnd();
    } catch (cause) {
        error.value = cause instanceof Error ? cause.message : 'Permintaan belum tercatat.';
    }
}
</script>
<template>
    <section
        v-if="comparison && portal.overview"
        class="panel flex flex-col gap-4"
        aria-label="Bukti pembanding sesi kerja"
    >
        <h2 class="text-sm font-medium">Bukti pembanding kerja</h2>
        <dl class="detail-list border-y border-border">
            <div>
                <dt>Mulai · {{ comparison.startActor }}</dt>
                <dd>{{ formatClock(comparison.startAt) }}</dd>
            </div>
            <div>
                <dt>Akhir · {{ comparison.end?.role ?? comparison.endRole }}</dt>
                <dd data-work-proof>{{ formatClock(comparison.endAt) }}</dd>
            </div>
            <div>
                <dt>Durasi acuan</dt>
                <dd>{{ formatDuration(comparison.referenceMinutes) }}</dd>
            </div>
            <div v-if="comparison.differenceMinutes !== null">
                <dt>Selisih Clock OUT</dt>
                <dd>{{ comparison.differenceMinutes }} m</dd>
            </div>
        </dl>
        <p v-if="comparison.end" class="text-[13px] leading-6">
            {{ comparison.end.actor }} ·
            {{ comparison.end.location?.name ?? 'Titik GPS tidak tersedia' }}
        </p>
        <template v-else-if="current">
            <p class="text-[13px] leading-6">
                {{
                    expectedEndRole(portal.overview) === 'Passenger'
                        ? 'Cukup satu perwakilan Passenger/Management mengonfirmasi akhir sesi kerja.'
                        : 'Konfirmasi Security di lokasi akhir menjadi bukti pembanding.'
                }}
            </p>
            <Button
                v-if="!session.endRequestedAt"
                id="request-work-end"
                variant="outline"
                :disabled="unfinished || portal.saving"
                @click="request"
                >Minta konfirmasi akhir sesi</Button
            >
            <p v-else class="text-[13px] leading-6" data-work-request>
                Menunggu {{ expectedEndRole(portal.overview) }} · simulasi melalui Demo → Absensi.
            </p>
        </template>
        <div v-if="activities.length" class="flex flex-col gap-2 border-t border-border pt-3">
            <p class="text-xs text-muted-foreground">Kegiatan pendukung pada sesi ini</p>
            <p
                v-for="(event, index) in activities"
                :key="index"
                class="text-[13px] leading-5 break-words"
            >
                <span class="num">{{ formatClock(event.at) }}</span> · {{ event.label }}<br />{{
                    event.detail
                }}
            </p>
        </div>
        <p class="text-xs leading-5 text-muted-foreground">
            Rekap sementara · hasil Time Card menunggu verifikasi GA. Kegiatan setelah pengantaran
            tetap dapat dicatat.
        </p>
        <p v-if="error" role="alert" class="text-sm text-destructive">{{ error }}</p>
    </section>
</template>
