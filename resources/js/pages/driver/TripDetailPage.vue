<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import { ArrowLeft, QrCode } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import PageHeader from '@/components/app/PageHeader.vue';
import OverviewContent from '@/components/app/OverviewContent.vue';
import TripSnapshotCard from '@/components/app/TripSnapshotCard.vue';
import AppSheet from '@/components/app/AppSheet.vue';
import DemoTripQr from '@/components/app/DemoTripQr.vue';
import LocationChoice from '@/components/app/LocationChoice.vue';
import { useDriverOverview } from '@/composables/useDriverOverview';
import { formatClock, formatDemoDate, tripState } from '@/lib/driver-overview';
import { tripEvents, tripClosure, plannedFinal, passengerRole } from '@/lib/trip-flow';
import { TRIP_EVENT_LABELS } from '@/lib/trip-labels';
import { isBusinessTripActive } from '@/lib/business-trip';

const route = useRoute();
const { portal, summary, retry } = useDriverOverview();
const trip = computed(() =>
    portal.overview?.trips.find((item) => item.id === String(route.params.tripId)),
);
const status = computed(() => (trip.value ? tripState(trip.value) : null));
const qrOpen = ref(false);
const error = ref('');
const success = ref('');
const journeyAction = ref<'visit' | 'finish' | null>(null);
const journeyOpen = computed({
    get: () => journeyAction.value !== null,
    set: (value) => {
        if (!value) journeyAction.value = null;
    },
});
const visit = ref('');
const journeyError = ref('');
watch(journeyAction, () => {
    visit.value = '';
    journeyError.value = '';
});
async function saveJourney(): Promise<void> {
    if (!trip.value) return;
    journeyError.value = '';
    try {
        const result =
            journeyAction.value === 'visit'
                ? await portal.recordTripVisit(trip.value.id, visit.value)
                : await portal.finishTrip(trip.value.id);
        if (result) {
            success.value =
                journeyAction.value === 'visit'
                    ? 'Kunjungan tercatat. Durasi Trip tetap berjalan.'
                    : 'Trip selesai. Kesiapan kendaraan dan akhir sesi kerja dicatat terpisah.';
            journeyAction.value = null;
        }
    } catch (cause) {
        journeyError.value = cause instanceof Error ? cause.message : 'Belum dapat dicatat.';
    }
}
const routeEditOpen = ref(false);
const newFinal = ref('');
const routeReason = ref('');
const routeError = ref('');
function editFinal(): void {
    if (trip.value) {
        newFinal.value = plannedFinal(trip.value);
        routeReason.value = '';
        routeError.value = '';
        routeEditOpen.value = true;
    }
}
async function saveFinal(): Promise<void> {
    if (!trip.value) return;
    routeError.value = '';
    try {
        if (await portal.changeTripFinal(trip.value.id, newFinal.value, routeReason.value)) {
            routeEditOpen.value = false;
            success.value = 'Rencana lokasi akhir diperbarui. Waktu Trip tetap berjalan.';
        }
    } catch (cause) {
        routeError.value =
            cause instanceof Error ? cause.message : 'Lokasi akhir belum dapat diubah.';
    }
}
const exceptionStep = ref<'start' | 'end' | null>(null);
const reason = ref('');
const finalLocation = ref('');
const exceptionOpen = computed({
    get: () => exceptionStep.value !== null,
    set: (value) => {
        if (!value) exceptionStep.value = null;
    },
});
const canExcept = computed(
    () =>
        trip.value?.kind === 'business' &&
        trip.value.workflow?.protocol !== 'simple-v2' &&
        portal.overview &&
        isBusinessTripActive(
            portal.overview.businessTrip,
            portal.overview.driver.id,
            portal.overview.asOf,
        ),
);
const events = computed(() =>
    trip.value
        ? [...tripEvents(trip.value)].sort((a, b) => Date.parse(a.at) - Date.parse(b.at))
        : [],
);
const stepNote = computed(() => {
    if (!trip.value) return '';
    if (status.value === 'waiting') return 'Tampilkan QR kepada pihak yang perlu mengonfirmasi.';
    if (status.value === 'ready') return 'Konfirmasi awal lengkap. Anda dapat menekan Drive In.';
    if (status.value === 'completed')
        return 'Trip selesai secara operasional. Data tetap dapat ditinjau GA.';
    if (trip.value.workflow?.protocol === 'simple-v2') {
        if (tripClosure(trip.value) === 'pending')
            return 'Tentukan lokasi akhir kepulangan. Kunjungan dan menunggu tetap bagian dari Trip.';
        return tripClosure(trip.value) === 'security'
            ? `Trip tetap aktif sampai Security ${plannedFinal(trip.value)} mengonfirmasi kendaraan tiba.`
            : `Catat kunjungan bila perlu. Selesaikan Trip setelah tugas berakhir dan tiba di ${plannedFinal(trip.value)}.`;
    }
    if (passengerRole(trip.value) === 'management')
        return tripClosure(trip.value) === 'pending'
            ? 'Tentukan lokasi akhir kepulangan. Turun di tujuan kunjungan tidak menutup Trip.'
            : `Trip tetap aktif saat kunjungan. Konfirmasi terakhir dilakukan di ${plannedFinal(trip.value)}.`;
    if (tripClosure(trip.value) === 'pending')
        return 'Tujuan kunjungan dapat dicatat. Aturan konfirmasi akhir untuk penumpang ini di luar AST belum ditetapkan; durasi tetap berjalan.';
    if (trip.value.kind === 'inter-office')
        return trip.value.dropOffAt
            ? `Menunggu ${trip.value.endConfirmation.actor}. Durasi Trip tetap berjalan.`
            : 'Menunggu Guest scan turun, lalu Security akhir.';
    if (trip.value.kind === 'section-pickup')
        return `Menunggu ${trip.value.endConfirmation.actor} setelah kembali. Penumpang tidak perlu scan.`;
    return 'Menunggu Management scan dan konfirmasi Turun dari Mobil.';
});
watch(exceptionStep, (value) => {
    if (value) {
        reason.value = '';
        finalLocation.value = trip.value?.workflow?.finalLocation ?? trip.value?.destination ?? '';
        error.value = '';
    }
});
watch(
    () => route.params.tripId,
    () => {
        error.value = '';
        success.value = '';
        exceptionStep.value = null;
        qrOpen.value = false;
    },
);
async function driveIn(): Promise<void> {
    if (!trip.value) return;
    error.value = '';
    try {
        if (await portal.driveIn(trip.value.id))
            success.value = 'Drive In tercatat. Durasi Trip dimulai.';
    } catch (cause) {
        error.value =
            cause instanceof Error && cause.name === 'Error'
                ? cause.message
                : 'Drive In belum dapat dicatat.';
    }
}
async function submitException(): Promise<void> {
    if (!trip.value || !exceptionStep.value) return;
    error.value = '';
    try {
        if (
            await portal.tripException(
                trip.value.id,
                exceptionStep.value,
                reason.value,
                finalLocation.value,
            )
        ) {
            exceptionStep.value = null;
            success.value = 'Pengecualian tercatat. Perlu review GA.';
        }
    } catch (cause) {
        error.value =
            cause instanceof Error && cause.name === 'Error'
                ? cause.message
                : 'Pengecualian belum dapat dicatat.';
        if (!reason.value.trim()) document.getElementById('trip-exception-reason')?.focus();
    }
}
</script>
<template>
    <div class="flex flex-col gap-5">
        <RouterLink
            :to="{ name: 'driver-trips' }"
            class="inline-flex min-h-11 items-center gap-2 self-start text-sm"
            ><ArrowLeft class="size-4" aria-hidden="true" />Daftar Trip</RouterLink
        >
        <PageHeader title="Detail Trip" :subtitle="trip ? trip.id : 'Perjalanan Anda'" />
        <OverviewContent :state="portal.state" @retry="retry">
            <template v-if="trip && portal.overview">
                <p
                    v-if="success"
                    role="status"
                    class="rounded-lg bg-secondary px-4 py-3 text-sm leading-6"
                >
                    {{ success }}
                </p>
                <TripSnapshotCard :trip="trip" :as-of="portal.overview.asOf" />
                <p
                    v-if="trip.workflow?.protocol !== 'simple-v2' && !trip.completedAt"
                    class="text-[13px] leading-6 text-muted-foreground"
                >
                    Trip dari contoh sebelumnya. Untuk alur baru, pilih Demo → Trip → Mulai kasus
                    Trip.
                </p>
                <section
                    class="flex flex-col gap-3 rounded-lg border border-border p-4"
                    aria-label="Rencana lokasi akhir"
                >
                    <p class="text-[13px] text-muted-foreground">Lokasi akhir / kepulangan</p>
                    <p class="text-sm font-medium break-words">
                        {{ plannedFinal(trip) || 'Belum ditentukan' }}
                    </p>
                    <Button
                        v-if="!trip.completedAt"
                        id="edit-trip-final"
                        variant="outline"
                        @click="editFinal"
                        >Ubah lokasi akhir</Button
                    >
                </section>
                <section class="flex flex-col gap-3" aria-label="Langkah berikutnya">
                    <p class="text-sm leading-6">{{ stepNote }}</p>
                    <p class="num text-xs text-muted-foreground">
                        Data {{ formatClock(portal.overview.asOf) }} WIB
                    </p>
                    <Button
                        v-if="
                            status === 'waiting' ||
                            (status === 'active' && tripClosure(trip) === 'security')
                        "
                        id="show-trip-qr"
                        class="w-full"
                        @click="qrOpen = true"
                        ><QrCode class="size-4" aria-hidden="true" />Tampilkan QR</Button
                    >
                    <template v-if="status === 'active' && trip.workflow?.protocol === 'simple-v2'">
                        <Button
                            id="record-trip-visit"
                            variant="outline"
                            @click="journeyAction = 'visit'"
                            >Catat kunjungan / jemput</Button
                        >
                        <Button
                            v-if="tripClosure(trip) === 'driver'"
                            id="finish-trip"
                            @click="journeyAction = 'finish'"
                            >Selesaikan Trip</Button
                        >
                    </template>
                    <Button
                        v-if="status === 'waiting' || status === 'ready'"
                        id="trip-drive-in"
                        class="w-full"
                        :disabled="status !== 'ready' || portal.saving"
                        @click="driveIn"
                        >{{ portal.saving ? 'Mencatat…' : 'Drive In' }}</Button
                    >
                    <Button
                        v-if="
                            status === 'ready' &&
                            (trip.workflow?.protocol !== 'simple-v2' ||
                                trip.startConfirmations.length > 0)
                        "
                        variant="outline"
                        class="w-full"
                        @click="qrOpen = true"
                        >Tampilkan QR</Button
                    >
                    <Button v-if="status === 'completed' && summary?.currentTrip" as-child
                        ><RouterLink
                            :to="{
                                name: 'driver-trip-detail',
                                params: { tripId: summary.currentTrip.id },
                            }"
                            >Lanjutkan Trip aktif</RouterLink
                        ></Button
                    >
                    <Button
                        v-else-if="
                            status === 'completed' &&
                            portal.overview.workSession &&
                            !portal.overview.workSession.clockOutAt
                        "
                        id="next-trip"
                        as-child
                        ><RouterLink :to="{ name: 'driver-trip-create' }"
                            >Buat Trip berikutnya</RouterLink
                        ></Button
                    >
                    <Button
                        v-if="canExcept && status === 'waiting'"
                        id="trip-without-start-scan"
                        variant="outline"
                        @click="exceptionStep = 'start'"
                        >Mulai tanpa scan</Button
                    >
                    <Button
                        v-if="canExcept && status === 'active'"
                        id="trip-without-end-scan"
                        variant="outline"
                        @click="exceptionStep = 'end'"
                        >Selesaikan tanpa scan</Button
                    >
                    <p
                        v-if="error && !exceptionOpen"
                        role="alert"
                        class="text-sm leading-6 text-destructive"
                    >
                        {{ error }}
                    </p>
                </section>
                <dl class="detail-list border-y border-border">
                    <div>
                        <dt>Kendaraan</dt>
                        <dd>
                            {{ trip.workflow?.vehicle.code ?? portal.overview.vehicle.code
                            }}<br /><span class="text-xs font-normal text-muted-foreground">{{
                                trip.workflow?.vehicle.plate ?? portal.overview.vehicle.plate
                            }}</span>
                        </dd>
                    </div>
                    <div>
                        <dt>Lokasi akhir</dt>
                        <dd class="max-w-[60%] break-words">
                            {{ plannedFinal(trip) || 'Belum ditentukan' }}
                        </dd>
                    </div>
                </dl>
                <p
                    v-if="trip.workflow?.notes"
                    class="text-sm leading-6 whitespace-pre-wrap break-words"
                >
                    {{ trip.workflow.notes }}
                </p>
                <RouterLink
                    v-if="trip.workflow?.businessTripId"
                    :to="{
                        name: 'driver-business-trip',
                        params: { assignmentId: trip.workflow.businessTripId },
                    }"
                    class="inline-flex min-h-11 items-center text-sm underline underline-offset-4"
                    >Lihat Business Trip {{ trip.workflow.businessTripId }}</RouterLink
                >
                <section class="flex flex-col gap-3" aria-labelledby="trip-events-heading">
                    <h2 id="trip-events-heading" class="section-heading">Kronologi</h2>
                    <ol class="divide-y divide-border">
                        <li
                            v-for="event in events"
                            :key="event.id"
                            class="flex flex-col gap-1.5 py-4"
                        >
                            <p class="num text-xs text-muted-foreground">
                                {{ formatDemoDate(event.at) }} · {{ formatClock(event.at) }} WIB
                            </p>
                            <h3 class="text-sm font-medium">
                                {{
                                    event.type === 'created' && event.role === 'Security'
                                        ? 'Ditugaskan Security'
                                        : TRIP_EVENT_LABELS[event.type]
                                }}
                            </h3>
                            <p
                                v-if="event.type === 'final-location-changed'"
                                class="text-[13px] leading-6 break-words"
                            >
                                {{ event.previousValue || 'Belum ditentukan' }} → {{ event.value }}
                            </p>
                            <p class="text-[13px] leading-5 break-words">
                                {{ event.actor }} · {{ event.role }}
                            </p>
                            <p
                                v-if="event.location"
                                class="num text-xs leading-5 text-muted-foreground"
                            >
                                {{ event.location.name }} ·
                                {{ event.location.latitude.toFixed(5) }},
                                {{ event.location.longitude.toFixed(5) }}
                            </p>
                            <p v-else class="text-xs text-muted-foreground">
                                Rincian lokasi tidak tersedia
                            </p>
                            <p
                                v-if="event.reason"
                                class="text-sm leading-6 whitespace-pre-wrap break-words"
                            >
                                {{ event.reason }}
                            </p>
                        </li>
                    </ol>
                </section>
            </template>
            <section v-else class="panel flex flex-col gap-4">
                <h2 class="text-base font-medium">Trip tidak ditemukan</h2>
                <Button as-child variant="outline"
                    ><RouterLink :to="{ name: 'driver-trips' }">Kembali ke Trip</RouterLink></Button
                >
            </section>
        </OverviewContent>
    </div>
    <AppSheet
        v-model:open="journeyOpen"
        :title="journeyAction === 'visit' ? 'Catat kunjungan / jemput' : 'Selesaikan Trip?'"
        :description="
            journeyAction === 'visit'
                ? 'Satu Trip dapat memuat beberapa titik dan penumpang. Durasi tetap berjalan.'
                : `Pastikan tugas selesai dan kendaraan tiba di ${trip ? plannedFinal(trip) : ''}.`
        "
    >
        <form class="flex flex-col gap-5" @submit.prevent="saveJourney">
            <LocationChoice
                v-if="journeyAction === 'visit'"
                id="trip-visit-place"
                v-model="visit"
                label="Titik / kegiatan"
                :options="[
                    'Tiba di tujuan kunjungan',
                    'Penumpang dijemput',
                    'Menunggu penumpang',
                    'Melanjutkan perjalanan pulang',
                ]"
            />
            <p v-else class="text-sm leading-6">
                Penyelesaian Trip tidak otomatis menutup absensi atau membuat kendaraan Siap
                Digunakan.
            </p>
            <p v-if="journeyError" role="alert" class="text-sm text-destructive">
                {{ journeyError }}
            </p>
            <Button id="save-journey-event" type="submit" :disabled="portal.saving">{{
                journeyAction === 'visit' ? 'Catat kegiatan' : 'Ya, Selesaikan Trip'
            }}</Button>
        </form>
    </AppSheet>
    <AppSheet
        v-model:open="routeEditOpen"
        title="Ubah lokasi akhir"
        description="Rencana dapat berubah sebelum Trip selesai. Bukti dan waktu sebelumnya tetap tersimpan."
        ><form class="flex flex-col gap-5" @submit.prevent="saveFinal">
            <LocationChoice
                id="trip-new-final"
                v-model="newFinal"
                label="Lokasi akhir kepulangan"
                :options="
                    ['Rumah Management', 'AST 1', 'AST 2', trip?.origin ?? ''].filter(Boolean)
                "
            />
            <p class="text-[13px] leading-6 text-muted-foreground">
                Untuk makan malam atau olahraga, pilih rumah tujuan kepulangan. Turun di tempat
                kegiatan tidak menutup Trip.
            </p>
            <div class="flex flex-col gap-2">
                <Label for="trip-route-reason">Keterangan (opsional)</Label
                ><Input id="trip-route-reason" v-model="routeReason" maxlength="500" />
            </div>
            <p v-if="routeError" role="alert" class="text-sm text-destructive">{{ routeError }}</p>
            <Button id="save-trip-final" type="submit" :disabled="portal.saving"
                >Simpan perubahan</Button
            >
        </form></AppSheet
    >
    <AppSheet
        v-model:open="qrOpen"
        title="QR Trip demo"
        description="Gunakan kontrol Demo → Trip untuk simulasi konfirmasi."
        ><DemoTripQr v-if="trip" :trip-id="trip.id" /><Button
            class="mt-5 w-full"
            @click="qrOpen = false"
            >Tutup</Button
        ></AppSheet
    >
    <AppSheet
        v-model:open="exceptionOpen"
        :title="exceptionStep === 'start' ? 'Mulai tanpa scan' : 'Selesaikan tanpa scan'"
        description="Pengecualian Business Trip. Alasan dan waktu asli disimpan untuk review GA."
        ><form class="flex flex-col gap-5" novalidate @submit.prevent="submitException">
            <div class="flex flex-col gap-2">
                <Label for="trip-exception-reason">Alasan scan tidak dilakukan</Label
                ><textarea
                    id="trip-exception-reason"
                    v-model="reason"
                    rows="3"
                    maxlength="500"
                    class="min-h-24 w-full rounded-md border border-input bg-background px-3 py-3 text-base leading-6"
                    :aria-invalid="!!error"
                    :aria-describedby="error ? 'trip-exception-error' : undefined"
                />
            </div>
            <div v-if="exceptionStep === 'end'" class="flex flex-col gap-2">
                <Label for="trip-exception-location">Lokasi akhir kendaraan</Label
                ><Input id="trip-exception-location" v-model="finalLocation" maxlength="160" />
            </div>
            <p
                v-if="error"
                id="trip-exception-error"
                role="alert"
                class="text-sm leading-6 text-destructive"
            >
                {{ error }}
            </p>
            <Button id="confirm-trip-exception" type="submit" :disabled="portal.saving">{{
                portal.saving
                    ? 'Mencatat…'
                    : exceptionStep === 'start'
                      ? 'Mulai & Drive In'
                      : 'Selesaikan Trip'
            }}</Button>
        </form></AppSheet
    >
</template>
