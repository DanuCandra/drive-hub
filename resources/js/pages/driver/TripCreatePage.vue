<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import { ArrowLeft } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import LocationChoice from '@/components/app/LocationChoice.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import OverviewContent from '@/components/app/OverviewContent.vue';
import { useDriverOverview } from '@/composables/useDriverOverview';
import { isBusinessTripActive } from '@/lib/business-trip';
import { TRIP_TITLES } from '@/lib/trip-flow';
import type { CreateTripInput, TripKind } from '@/types/trip';
const { portal, summary, retry } = useDriverOverview();
const router = useRouter();
const form = reactive<CreateTripInput>({
    protocol: 'simple-v2',
    kind: 'inter-office',
    purpose: '',
    passengerRole: 'guest',
    vehicleId: '',
    origin: '',
    destination: '',
    passenger: '',
    finalLocation: '',
    notes: '',
});
const error = ref('');
const businessActive = computed(
    () =>
        portal.overview &&
        isBusinessTripActive(
            portal.overview.businessTrip,
            portal.overview.driver.id,
            portal.overview.asOf,
        ),
);
const kinds: TripKind[] = ['inter-office', 'management', 'section-pickup', 'business'];
const canCreate = computed(
    () =>
        portal.overview?.workSession &&
        !portal.overview.workSession.clockOutAt &&
        !summary.value?.currentTrip,
);
const places = computed(() =>
    [
        ...new Set([
            portal.overview?.vehicleLocation ?? '',
            'AST 1',
            'AST 2',
            'Rumah Management',
            'Restoran',
            'Tempat olahraga',
            'Hotel',
            'Pameran',
        ]),
    ].filter(Boolean),
);
function defaults(): void {
    if (!portal.overview) return;
    form.kind = businessActive.value
        ? 'business'
        : portal.overview.vehicleLocation === 'Rumah Management'
          ? 'management'
          : 'inter-office';
    form.vehicleId = portal.overview.vehicle.id;
    form.origin = portal.overview.vehicleLocation;
    form.destination = '';
    form.finalLocation = '';
    form.purpose = '';
    form.passenger = '';
    form.notes = '';
    form.passengerRole =
        form.kind === 'management' || form.kind === 'business' ? 'management' : 'guest';
}
watch(() => portal.overview?.scenarioId, defaults, { immediate: true });
watch(
    () => form.kind,
    (kind) => {
        form.passengerRole =
            kind === 'management' || kind === 'business'
                ? 'management'
                : kind === 'section-pickup'
                  ? 'none'
                  : 'guest';
    },
);
watch(
    () => [form.purpose, form.passengerRole],
    () => {
        if (
            !form.finalLocation &&
            /makan|olahraga/i.test(form.purpose ?? '') &&
            form.passengerRole === 'management'
        )
            form.finalLocation = 'Rumah Management';
    },
);
async function submit(): Promise<void> {
    error.value = '';
    try {
        const id = await portal.createTrip(form);
        if (id) await router.push({ name: 'driver-trip-detail', params: { tripId: id } });
    } catch (cause) {
        error.value =
            cause instanceof Error && cause.name === 'Error'
                ? cause.message
                : 'Trip belum dapat dibuat. Coba lagi.';
    }
}
</script>
<template>
    <div class="flex flex-col gap-5">
        <RouterLink
            :to="{ name: 'driver-trips' }"
            class="inline-flex min-h-11 items-center gap-2 self-start text-sm"
            ><ArrowLeft class="size-4" aria-hidden="true" />Kembali</RouterLink
        >
        <PageHeader title="Buat Trip" subtitle="Rencana perjalanan Anda" />
        <OverviewContent :state="portal.state" @retry="retry">
            <section v-if="summary?.currentTrip" class="panel flex flex-col gap-4">
                <h2 class="text-base font-medium">Masih ada Trip belum selesai</h2>
                <Button as-child
                    ><RouterLink
                        :to="{
                            name: 'driver-trip-detail',
                            params: { tripId: summary.currentTrip.id },
                        }"
                        >Lanjutkan Trip</RouterLink
                    ></Button
                >
            </section>
            <section v-else-if="!canCreate" class="panel flex flex-col gap-4">
                <h2 class="text-base font-medium">Mulai sesi kerja dahulu</h2>
                <Button as-child
                    ><RouterLink :to="{ name: 'driver-attendance' }"
                        >Buka absensi</RouterLink
                    ></Button
                >
            </section>
            <form
                v-else-if="portal.overview"
                class="flex flex-col gap-5"
                novalidate
                @submit.prevent="submit"
            >
                <div class="flex flex-col gap-2">
                    <Label for="trip-kind">Alur perjalanan</Label
                    ><Select v-model="form.kind"
                        ><SelectTrigger id="trip-kind" class="w-full"><SelectValue /></SelectTrigger
                        ><SelectContent
                            ><SelectItem v-for="kind in kinds" :key="kind" :value="kind">{{
                                TRIP_TITLES[kind]
                            }}</SelectItem></SelectContent
                        ></Select
                    >
                </div>
                <section
                    v-if="form.kind === 'business' && !businessActive"
                    class="rounded-lg bg-secondary p-4 text-sm leading-6"
                >
                    <p>Buat Business Trip Anda untuk menghubungkan perjalanan dinas.</p>
                    <Button as-child variant="outline" class="mt-3 w-full"
                        ><RouterLink :to="{ name: 'driver-business-create' }"
                            >Buat Business Trip</RouterLink
                        ></Button
                    >
                </section>
                <LocationChoice
                    id="trip-purpose"
                    v-model="form.purpose!"
                    label="Keperluan"
                    :options="[
                        'Antar karyawan',
                        'Jemput pimpinan bagian',
                        'Jemput tamu bandara',
                        'Jemput tamu terminal',
                        'Makan siang',
                        'Makan malam',
                        'Olahraga',
                        'Kunjungan kerja',
                    ]"
                    optional
                    empty-label="Pilih atau tulis keperluan"
                />
                <div class="flex flex-col gap-2">
                    <Label for="trip-vehicle">Kendaraan</Label
                    ><Input
                        id="trip-vehicle"
                        :model-value="`${portal.overview.vehicle.code} · ${portal.overview.vehicle.plate}`"
                        readonly
                    />
                    <RouterLink
                        :to="{ name: 'driver-account' }"
                        class="inline-flex min-h-11 items-center text-sm underline underline-offset-4"
                        >Pilih kendaraan lain</RouterLink
                    >
                </div>
                <LocationChoice
                    id="trip-origin"
                    v-model="form.origin"
                    label="Asal"
                    :options="places"
                />
                <LocationChoice
                    id="trip-destination"
                    v-model="form.destination"
                    label="Tujuan kunjungan"
                    :options="places"
                />
                <div
                    v-if="form.kind === 'business' || form.kind === 'inter-office'"
                    class="flex flex-col gap-2"
                >
                    <Label for="trip-passenger-role">Tipe penumpang</Label
                    ><Select v-model="form.passengerRole"
                        ><SelectTrigger id="trip-passenger-role" class="w-full"
                            ><SelectValue /></SelectTrigger
                        ><SelectContent
                            ><SelectItem value="guest">Penumpang · tanpa akun</SelectItem
                            ><SelectItem value="management">Management</SelectItem></SelectContent
                        ></Select
                    >
                </div>
                <div class="flex flex-col gap-2">
                    <Label for="trip-passenger">Penumpang / rombongan</Label
                    ><Input
                        id="trip-passenger"
                        v-model="form.passenger"
                        required
                        maxlength="160"
                        autocomplete="off"
                        placeholder="Contoh: Pak Adi, Bu Sari · 3 orang"
                    />
                </div>
                <LocationChoice
                    id="trip-final-location"
                    v-model="form.finalLocation"
                    label="Rencana lokasi akhir kendaraan"
                    :options="places"
                    optional
                />
                <p class="text-[13px] leading-6 text-muted-foreground">
                    Lokasi akhir dapat ditentukan atau diubah saat Trip berjalan. Turun di tujuan
                    kunjungan bukan otomatis akhir Trip.
                </p>
                <div class="flex flex-col gap-2">
                    <Label for="trip-notes"
                        >Keterangan
                        <span class="font-normal text-muted-foreground">(opsional)</span></Label
                    ><textarea
                        id="trip-notes"
                        v-model="form.notes"
                        maxlength="500"
                        rows="3"
                        class="min-h-24 w-full rounded-md border border-input bg-background px-3 py-3 text-base leading-6"
                    />
                </div>
                <p
                    v-if="error"
                    id="trip-create-error"
                    role="alert"
                    class="text-sm leading-6 text-destructive"
                >
                    {{ error }}
                </p>
                <Button
                    id="create-trip"
                    type="submit"
                    :disabled="portal.saving || (form.kind === 'business' && !businessActive)"
                    >{{ portal.saving ? 'Membuat…' : 'Buat Trip' }}</Button
                >
                <p class="text-center text-[13px] leading-5 text-muted-foreground">
                    Durasi dimulai setelah Anda menekan Drive In.
                </p>
            </form>
        </OverviewContent>
    </div>
</template>
