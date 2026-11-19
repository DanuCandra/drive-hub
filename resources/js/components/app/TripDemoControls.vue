<script setup lang="ts">
import { computed, ref } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import DemoContextControls from './DemoContextControls.vue';
import { useDriverPortalStore } from '@/stores/driver-portal';
import { useDemoSessionStore } from '@/stores/demo-session';
import { TRIP_CASES } from '@/mocks/trip-demo';
import { availableTripConfirmations } from '@/lib/trip-flow';
import { formatClock } from '@/lib/driver-overview';
import type { TripConfirmationAction } from '@/types/trip';

const emit = defineEmits<{ applied: [] }>();
const portal = useDriverPortalStore();
const session = useDemoSessionStore();
const router = useRouter();
const selected = ref(TRIP_CASES.find((item) => item.id === portal.scenarioId)?.id ?? 'trip-normal');
const preset = computed(() => TRIP_CASES.find((item) => item.id === selected.value));
const current = computed(() => portal.overview?.trips.find((trip) => !trip.completedAt));
const confirmations = computed(() =>
    current.value ? availableTripConfirmations(current.value) : [],
);
const error = ref('');
const busy = ref(false);
function label(action: TripConfirmationAction): string {
    if (!current.value) return '';
    const trip = current.value;
    const labels = {
        'start-security': `Security ${trip.origin}: konfirmasi keberangkatan`,
        'start-guest': 'Guest: naik mobil',
        'start-management': 'Management: setujui',
        'guest-drop': 'Guest: turun mobil',
        'end-security': `${trip.endConfirmation.actor}: selesai`,
        'management-drop': `Management: turun di ${trip.destination} (kunjungan)`,
        'end-management': `Management: turun terakhir di ${trip.workflow?.finalLocation || trip.destination}`,
    };
    return labels[action];
}
async function startCase(): Promise<void> {
    if (!session.driver) return;
    busy.value = true;
    error.value = '';
    try {
        if (await portal.startTripCase(selected.value, session.driver.id)) {
            emit('applied');
            await router.push({ name: 'driver-trips' });
        }
    } catch (cause) {
        error.value = cause instanceof Error ? cause.message : 'Kasus belum dapat dimuat.';
    } finally {
        busy.value = false;
    }
}
async function confirm(action: TripConfirmationAction): Promise<void> {
    if (!current.value) return;
    error.value = '';
    try {
        if (await portal.confirmTrip(current.value.id, action)) emit('applied');
    } catch (cause) {
        error.value = cause instanceof Error ? cause.message : 'Konfirmasi belum dapat dicatat.';
    }
}
</script>
<template>
    <div class="flex flex-col gap-6">
        <section
            v-if="current"
            class="flex flex-col gap-3"
            aria-label="Simulasi konfirmasi pihak lain"
        >
            <p class="num text-[13px] text-muted-foreground">
                {{ current.id }} ·
                {{ portal.overview ? formatClock(portal.overview.asOf) : '' }} WIB
            </p>
            <p class="text-[13px] leading-5 text-muted-foreground">
                Simulasikan pihak lain. Ini bukan kewenangan persetujuan Driver.
            </p>
            <Button
                v-for="action in confirmations"
                :key="action"
                :data-demo-confirmation="action"
                variant="outline"
                class="h-auto min-h-11 w-full whitespace-normal"
                :disabled="portal.saving || busy"
                @click="confirm(action)"
                >{{ portal.saving ? 'Mencatat…' : label(action) }}</Button
            >
            <p v-if="!confirmations.length" class="text-sm">
                {{
                    current.driveInAt
                        ? 'Lanjutkan pencatatan kunjungan atau penyelesaian pada detail Trip. Konfirmasi Passenger ada pada akhir sesi kerja.'
                        : 'Konfirmasi awal lengkap. Lanjutkan Drive In pada detail Trip.'
                }}
            </p>
        </section>
        <p v-if="error" role="alert" class="text-sm leading-6 text-destructive">{{ error }}</p>
        <DemoContextControls @applied="emit('applied')" />
        <section
            class="flex flex-col gap-3 border-t border-border pt-5"
            aria-label="Kasus Trip demo"
        >
            <Label for="trip-demo-preset">Kasus Trip</Label
            ><Select v-model="selected"
                ><SelectTrigger id="trip-demo-preset" class="w-full"><SelectValue /></SelectTrigger
                ><SelectContent
                    ><SelectItem
                        v-for="item in TRIP_CASES.filter((item) => !item.id.startsWith('vehicle-'))"
                        :key="item.id"
                        :value="item.id"
                        >{{ item.label }}</SelectItem
                    ></SelectContent
                ></Select
            >
            <p class="text-[13px] leading-5 text-muted-foreground">
                {{ preset?.description }} Memulai kasus mengulang data demo.
            </p>
            <Button
                id="start-trip-case"
                variant="outline"
                :disabled="busy || portal.saving"
                @click="startCase"
                >{{ busy ? 'Memuat…' : 'Mulai kasus Trip' }}</Button
            >
            <Button
                v-if="!portal.overview?.workSession || portal.overview.workSession.clockOutAt"
                as-child
                variant="outline"
                ><RouterLink :to="{ name: 'driver-attendance' }" @click="emit('applied')"
                    >Buka absensi</RouterLink
                ></Button
            >
        </section>
    </div>
</template>
