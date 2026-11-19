<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import { ArrowLeft } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import PageHeader from '@/components/app/PageHeader.vue';
import OverviewContent from '@/components/app/OverviewContent.vue';
import LocationChoice from '@/components/app/LocationChoice.vue';
import { useDriverOverview } from '@/composables/useDriverOverview';
import { jakartaDay } from '@/lib/business-trip';
import type { CreateBusinessTripInput } from '@/types/trip';
const { portal, retry } = useDriverOverview();
const router = useRouter();
const error = ref('');
const form = reactive<CreateBusinessTripInput>({
    title: '',
    origin: '',
    destination: '',
    startsOn: '',
    endsOn: '',
    vehicleId: '',
    notes: '',
});
watch(
    () => portal.overview?.scenarioId,
    () => {
        if (portal.overview) {
            form.vehicleId = portal.overview.vehicle.id;
            form.origin = portal.overview.vehicleLocation;
            form.startsOn = jakartaDay(portal.overview.asOf);
            form.endsOn = form.startsOn;
        }
    },
    { immediate: true },
);
async function submit(): Promise<void> {
    error.value = '';
    try {
        const id = await portal.createBusinessTrip(form);
        if (id) await router.push({ name: 'driver-business-trip', params: { assignmentId: id } });
    } catch (cause) {
        error.value = cause instanceof Error ? cause.message : 'Business Trip belum dapat dibuat.';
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
        <PageHeader title="Buat Business Trip" subtitle="Rencana dinas Anda" />
        <OverviewContent :state="portal.state" @retry="retry">
            <section
                v-if="portal.overview?.businessTrip?.status === 'active'"
                class="panel flex flex-col gap-4"
            >
                <h2 class="text-base font-medium">Masih ada Business Trip</h2>
                <Button as-child
                    ><RouterLink
                        :to="{
                            name: 'driver-business-trip',
                            params: { assignmentId: portal.overview.businessTrip.id },
                        }"
                        >Buka Business Trip</RouterLink
                    ></Button
                >
            </section>
            <form
                v-else-if="portal.overview"
                class="flex flex-col gap-5"
                novalidate
                @submit.prevent="submit"
            >
                <LocationChoice
                    id="business-title"
                    v-model="form.title"
                    label="Keperluan dinas"
                    :options="['Kunjungan kerja', 'Pameran', 'Pelatihan', 'Kegiatan Management']"
                />
                <LocationChoice
                    id="business-origin"
                    v-model="form.origin"
                    label="Asal"
                    :options="['AST 1', 'AST 2', 'Semarang', 'Rumah Management']"
                />
                <LocationChoice
                    id="business-destination"
                    v-model="form.destination"
                    label="Tujuan dinas"
                    :options="['Jakarta', 'Surabaya', 'Bandung', 'Yogyakarta']"
                />
                <div class="flex min-w-0 flex-col gap-2">
                    <Label for="business-start">Tanggal mulai</Label
                    ><Input
                        id="business-start"
                        v-model="form.startsOn"
                        type="date"
                        class="min-w-0 w-full"
                    />
                </div>
                <div class="flex min-w-0 flex-col gap-2">
                    <Label for="business-end">Tanggal selesai</Label
                    ><Input
                        id="business-end"
                        v-model="form.endsOn"
                        type="date"
                        class="min-w-0 w-full"
                    />
                </div>
                <div class="flex flex-col gap-2">
                    <Label for="business-vehicle">Kendaraan</Label
                    ><Input
                        id="business-vehicle"
                        :model-value="`${portal.overview.vehicle.code} · ${portal.overview.vehicle.plate}`"
                        readonly
                    />
                </div>
                <div class="flex flex-col gap-2">
                    <Label for="business-notes">Keterangan (opsional)</Label
                    ><textarea
                        id="business-notes"
                        v-model="form.notes"
                        maxlength="500"
                        rows="3"
                        class="min-h-24 w-full rounded-md border border-input bg-background px-3 py-3 text-base leading-6"
                    />
                </div>
                <p v-if="error" role="alert" class="text-sm leading-6 text-destructive">
                    {{ error }}
                </p>
                <Button id="create-business-trip" type="submit" :disabled="portal.saving">{{
                    portal.saving ? 'Membuat…' : 'Buat Business Trip'
                }}</Button>
                <p class="text-[13px] leading-6 text-muted-foreground">
                    Business Trip dibuat oleh Anda. Absensi kerja tetap dicatat per sesi.
                </p>
            </form>
        </OverviewContent>
    </div>
</template>
