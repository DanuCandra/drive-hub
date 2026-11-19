<script setup lang="ts">
import { computed, ref, watch } from 'vue';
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
import { useDriverPortalStore } from '@/stores/driver-portal';
import { demoDateTime, fromDemoDateTime } from '@/lib/attendance';
import type { DemoLocationId } from '@/types/attendance';

const emit = defineEmits<{ applied: [] }>();
const portal = useDriverPortalStore();
const time = ref('');
const location = ref<DemoLocationId>('inside');
const error = ref('');
const place = computed(() => portal.overview?.driver.location.name ?? 'AST 1');
watch(
    () => portal.overview?.asOf,
    (value) => {
        if (value) time.value = demoDateTime(value);
    },
    { immediate: true },
);
watch(
    () => portal.locationId,
    (value) => {
        location.value = value;
    },
    { immediate: true },
);
function applyContext(): void {
    error.value = '';
    try {
        portal.applyDemoContext(fromDemoDateTime(time.value), location.value);
        emit('applied');
    } catch (cause) {
        error.value =
            cause instanceof Error ? cause.message : 'Waktu atau lokasi belum dapat diubah.';
    }
}
function shortcut(nextDay: boolean): void {
    if (!portal.overview) return;
    const current = new Date(`${demoDateTime(portal.overview.asOf).slice(0, 10)}T00:00:00+07:00`);
    if (nextDay) current.setTime(current.getTime() + 86_400_000);
    time.value = `${demoDateTime(current.toISOString()).slice(0, 10)}T${nextDay ? '03:00' : '17:00'}`;
}
function advance(minutes: number): void {
    try {
        time.value = demoDateTime(
            new Date(Date.parse(fromDemoDateTime(time.value)) + minutes * 60_000).toISOString(),
        );
    } catch {
        error.value = 'Isi waktu demo yang valid.';
    }
}
</script>
<template>
    <form class="flex flex-col gap-4" @submit.prevent="applyContext">
        <div class="flex min-w-0 flex-col gap-2">
            <Label for="demo-attendance-time">Waktu demo · WIB</Label
            ><Input
                id="demo-attendance-time"
                v-model="time"
                type="datetime-local"
                required
                class="min-w-0 w-full"
            />
        </div>
        <div class="grid grid-cols-3 gap-2">
            <Button
                v-for="[minutes, label] in [
                    [5, '+5 m'],
                    [15, '+15 m'],
                    [60, '+1 j'],
                ] as const"
                :key="minutes"
                type="button"
                variant="outline"
                class="text-[13px]"
                @click="advance(minutes)"
                >{{ label }}</Button
            >
        </div>
        <div class="grid grid-cols-2 gap-2">
            <Button type="button" variant="outline" class="text-[13px]" @click="shortcut(false)"
                >Hari ini 17:00</Button
            ><Button type="button" variant="outline" class="text-[13px]" @click="shortcut(true)"
                >Besok 03:00</Button
            >
        </div>
        <div class="flex flex-col gap-2">
            <Label for="demo-attendance-location">Lokasi simulasi</Label
            ><Select v-model="location"
                ><SelectTrigger id="demo-attendance-location" class="w-full"
                    ><SelectValue /></SelectTrigger
                ><SelectContent
                    ><SelectItem value="inside">Dalam area {{ place }}</SelectItem
                    ><SelectItem v-if="place.startsWith('AST')" value="ast-2"
                        >Dalam area AST 2</SelectItem
                    ><SelectItem value="outside">{{
                        portal.overview?.businessTrip
                            ? `${portal.overview.vehicleLocation} · lokasi dinas`
                            : `Luar area ${place}`
                    }}</SelectItem
                    ><SelectItem value="unavailable"
                        >Lokasi tidak tersedia</SelectItem
                    ></SelectContent
                ></Select
            >
        </div>
        <p
            v-if="error"
            id="demo-attendance-error"
            role="alert"
            class="text-sm leading-6 text-destructive"
        >
            {{ error }}
        </p>
        <Button id="apply-attendance-context" type="submit" :disabled="portal.saving"
            >Terapkan waktu &amp; lokasi</Button
        >
        <p class="text-xs leading-5 text-muted-foreground">
            Titik lokasi adalah contoh. GPS perangkat tidak digunakan.
        </p>
    </form>
</template>
