<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import AppSheet from './AppSheet.vue';
import LocationChoice from './LocationChoice.vue';
import { useDriverPortalStore } from '@/stores/driver-portal';
import { currentFleetVehicle } from '@/lib/fleet';
import { formatClock, formatDemoDate, formatDuration } from '@/lib/driver-overview';
import type { FleetVehicle } from '@/types/fleet';
const portal = useDriverPortalStore();
const current = computed(() =>
    portal.overview ? currentFleetVehicle(portal.overview) : undefined,
);
const unfinished = computed(() => portal.overview?.trips.some((trip) => !trip.completedAt));
const mine = computed(
    () =>
        !!current.value &&
        current.value.status === 'held' &&
        current.value.usedById === portal.overview?.driver.id,
);
const mode = ref<
    'vehicles' | 'standby' | 'activity' | 'end-activity' | 'ready' | 'unavailable' | null
>(null);
const open = computed({
    get: () => mode.value !== null,
    set: (value) => {
        if (!value) mode.value = null;
    },
});
const place = ref('');
const activity = ref('');
const error = ref('');
const success = ref('');
const title = computed(
    () =>
        ({
            vehicles: 'Pilih kendaraan',
            standby: 'Lokasi standby',
            activity: 'Kegiatan kendaraan',
            'end-activity': 'Selesaikan kegiatan?',
            ready: 'Siap Digunakan',
            unavailable: 'Kendaraan tidak dapat dipakai',
        })[mode.value ?? 'vehicles'],
);
function status(vehicle: FleetVehicle): string {
    if (vehicle.status === 'unavailable') return 'Tidak dapat dipakai';
    if (vehicle.status === 'available') return 'Tersedia';
    if (vehicle.id === current.value?.id && unfinished.value) return 'Dalam Trip';
    return vehicle.usedById === portal.overview?.driver.id
        ? 'Belum Siap'
        : `Digunakan ${vehicle.usedByName}`;
}
watch(mode, () => {
    error.value = '';
    place.value = current.value?.standbyLocation ?? '';
    activity.value = '';
});
watch(
    () => portal.scenarioId,
    () => {
        mode.value = null;
        success.value = '';
        error.value = '';
    },
);
const activityMinutes = computed(() =>
    current.value?.activityStartedAt && portal.overview
        ? Math.max(
              0,
              Math.floor(
                  (Date.parse(portal.overview.asOf) - Date.parse(current.value.activityStartedAt)) /
                      60_000,
              ),
          )
        : null,
);
async function useVehicle(id: string): Promise<void> {
    error.value = '';
    try {
        if (await portal.vehicleAction('vehicle-use', id)) {
            mode.value = null;
            success.value = 'Kendaraan dipilih.';
        }
    } catch (cause) {
        error.value = cause instanceof Error ? cause.message : 'Kendaraan belum dapat dipilih.';
    }
}
async function save(): Promise<void> {
    if (!current.value) return;
    const selectedMode = mode.value;
    const vehicleId = current.value.id;
    error.value = '';
    try {
        let recorded = false;
        if (selectedMode === 'standby')
            recorded = await portal.vehicleAction('vehicle-standby', vehicleId, place.value);
        if (selectedMode === 'activity')
            recorded = await portal.vehicleAction('vehicle-activity', vehicleId, activity.value);
        if (selectedMode === 'end-activity')
            recorded = await portal.vehicleAction('vehicle-activity-end', vehicleId);
        if (selectedMode === 'ready')
            recorded = await portal.vehicleAction('vehicle-ready', vehicleId, '', place.value);
        if (selectedMode === 'unavailable')
            recorded = await portal.vehicleAction(
                'vehicle-unavailable',
                vehicleId,
                activity.value,
                place.value,
            );
        if (!recorded) return;
        success.value =
            selectedMode === 'ready'
                ? 'Kendaraan tersedia untuk dipilih sopir lain.'
                : selectedMode === 'unavailable'
                  ? 'Kendaraan tidak dapat dipakai. Pilih kendaraan pengganti.'
                  : selectedMode === 'end-activity'
                    ? 'Kegiatan selesai. Kendaraan masih dipegang Anda.'
                    : 'Data kendaraan diperbarui.';
        mode.value = null;
    } catch (cause) {
        error.value = cause instanceof Error ? cause.message : 'Perubahan belum dapat disimpan.';
    }
}
</script>
<template>
    <section
        v-if="current && portal.overview"
        class="panel flex flex-col gap-4"
        aria-label="Kesiapan kendaraan"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-medium">
                {{ mine ? 'Kendaraan dipakai' : 'Pilihan kendaraan' }}
            </h2>
            <span
                class="max-w-full text-xs text-muted-foreground break-words"
                data-vehicle-status
                >{{ status(current) }}</span
            >
        </div>
        <div>
            <p class="text-xl font-medium">
                {{ current.code
                }}<span
                    v-if="current.id === portal.overview.driver.defaultVehicleId"
                    class="ml-2 text-xs font-normal text-muted-foreground"
                    >Default Anda</span
                >
            </p>
            <p class="mt-1 text-[13px] text-muted-foreground">
                {{ current.plate }} · {{ current.model }}
            </p>
        </div>
        <dl class="detail-list border-t border-border">
            <div>
                <dt>Standby</dt>
                <dd class="max-w-[60%] break-words">{{ current.standbyLocation }}</dd>
            </div>
            <div>
                <dt>Driver default</dt>
                <dd>{{ current.defaultDriverName }}</dd>
            </div>
            <div v-if="current.usedByName">
                <dt>Sedang dipakai</dt>
                <dd>{{ current.usedByName }}</dd>
            </div>
            <div v-if="current.activity">
                <dt>{{ current.status === 'unavailable' ? 'Alasan' : 'Kegiatan' }}</dt>
                <dd class="max-w-[60%] break-words">{{ current.activity }}</dd>
            </div>
        </dl>
        <p
            v-if="mine && current.activityStartedAt"
            class="num text-xs leading-5 text-muted-foreground"
        >
            Mulai {{ formatClock(current.activityStartedAt) }} ·
            {{ formatDuration(activityMinutes) }}
        </p>
        <p v-if="success" role="status" class="text-[13px] leading-5">{{ success }}</p>
        <template v-if="mine && !unfinished">
            <Button id="vehicle-ready" @click="mode = 'ready'">Siap Digunakan</Button>
            <div class="grid grid-cols-2 gap-2">
                <Button
                    v-if="!current.activity"
                    id="vehicle-activity"
                    variant="outline"
                    @click="mode = 'activity'"
                    >Kegiatan</Button
                >
                <Button
                    v-else
                    id="vehicle-activity-end"
                    variant="outline"
                    @click="mode = 'end-activity'"
                    >Selesai kegiatan</Button
                >
                <Button id="vehicle-standby" variant="outline" @click="mode = 'standby'"
                    >Ubah standby</Button
                >
            </div>
        </template>
        <Button
            id="choose-vehicle"
            variant="outline"
            :disabled="unfinished"
            @click="mode = 'vehicles'"
            >{{ mine ? 'Lihat kendaraan' : 'Pilih kendaraan' }}</Button
        >
        <p v-if="unfinished" class="text-xs leading-5 text-muted-foreground">
            Selesaikan Trip sebelum mengubah pemakaian kendaraan.
        </p>
        <div
            v-if="portal.overview.fleetEvents?.length"
            class="flex flex-col gap-2 border-t border-border pt-3"
        >
            <p class="text-xs text-muted-foreground">Aktivitas kendaraan terakhir</p>
            <p
                v-for="(event, index) in portal.overview.fleetEvents.slice(-3).reverse()"
                :key="index"
                class="text-[13px] leading-5 break-words"
            >
                <span class="num">{{ formatClock(event.at) }}</span> ·
                {{ portal.overview.fleet?.find((vehicle) => vehicle.id === event.vehicleId)?.code }}
                · {{ event.label }}<br />{{ event.detail
                }}<span v-if="event.durationMinutes !== undefined">
                    · {{ formatDuration(event.durationMinutes) }}</span
                ><span class="block text-xs text-muted-foreground">{{
                    formatDemoDate(event.at)
                }}</span>
            </p>
        </div>
    </section>
    <AppSheet
        v-model:open="open"
        :title="title"
        :description="
            mode === 'vehicles'
                ? 'Kendaraan default tetap tersimpan saat memakai kendaraan pengganti.'
                : 'Perbarui kondisi kendaraan yang sedang Anda pakai.'
        "
    >
        <div v-if="mode === 'vehicles'" class="flex flex-col gap-3">
            <p v-if="mine" class="text-[13px] leading-6 text-muted-foreground">
                Nyatakan kendaraan saat ini Siap Digunakan sebelum berganti. Jika kendaraan
                bermasalah, laporkan melalui Kegiatan.
            </p>
            <div
                v-for="vehicle in portal.overview?.fleet"
                :key="vehicle.id"
                class="flex flex-col gap-3 rounded-lg border border-border p-4"
            >
                <p class="text-sm font-medium">{{ vehicle.code }} · {{ vehicle.plate }}</p>
                <p class="text-[13px] leading-5 text-muted-foreground break-words">
                    {{ vehicle.model }}<br />Default {{ vehicle.defaultDriverName }} ·
                    {{ vehicle.standbyLocation }}
                </p>
                <p class="text-[13px] break-words">
                    {{ status(vehicle) }}{{ vehicle.activity ? ` · ${vehicle.activity}` : '' }}
                </p>
                <Button
                    :id="`use-${vehicle.code}`"
                    variant="outline"
                    :disabled="vehicle.status !== 'available' || portal.saving || mine"
                    @click="useVehicle(vehicle.id)"
                    >Gunakan {{ vehicle.code }}</Button
                >
            </div>
        </div>
        <form v-else class="flex flex-col gap-5" @submit.prevent="save">
            <LocationChoice
                v-if="mode === 'standby' || mode === 'ready' || mode === 'unavailable'"
                id="vehicle-place"
                v-model="place"
                label="Lokasi standby"
            />
            <LocationChoice
                v-if="mode === 'activity'"
                id="vehicle-task"
                v-model="activity"
                label="Kegiatan"
                :options="['Cuci mobil', 'Isi BBM', 'Persiapan kendaraan', 'Pemeriksaan kendaraan']"
            />
            <LocationChoice
                v-if="mode === 'unavailable'"
                id="vehicle-issue"
                v-model="activity"
                label="Alasan tidak dapat dipakai"
                :options="['Servis/perbaikan', 'Kerusakan kendaraan', 'Ban bermasalah']"
            />
            <p v-if="mode === 'end-activity'" class="text-sm leading-6 break-words">
                Selesaikan {{ current?.activity }}. Kendaraan tetap dipegang Anda sampai dinyatakan
                Siap Digunakan.
            </p>
            <p v-if="mode === 'ready'" class="text-sm leading-6">
                Kendaraan dapat dipilih sopir lain setelah Anda menyatakan siap.
                <span v-if="current?.activity">
                    Kegiatan {{ current.activity }} juga dinyatakan selesai.</span
                >
            </p>
            <p v-if="mode === 'unavailable'" class="text-sm leading-6">
                Kendaraan tetap tidak tersedia. Anda dapat memilih pengganti tanpa mengubah
                kendaraan default.
            </p>
            <Button id="save-vehicle-state" type="submit" :disabled="portal.saving">{{
                mode === 'ready'
                    ? 'Ya, Siap Digunakan'
                    : mode === 'end-activity'
                      ? 'Ya, Selesai Kegiatan'
                      : mode === 'unavailable'
                        ? 'Tandai Tidak Dapat Dipakai'
                        : 'Simpan'
            }}</Button>
            <Button
                v-if="mode === 'activity' || mode === 'end-activity'"
                id="report-vehicle-issue"
                type="button"
                variant="outline"
                :disabled="portal.saving"
                @click="mode = 'unavailable'"
                >Kendaraan tidak dapat dipakai</Button
            >
        </form>
        <p v-if="error" role="alert" class="mt-3 text-sm leading-6 text-destructive">{{ error }}</p>
    </AppSheet>
</template>
