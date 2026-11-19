<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { Info } from '@lucide/vue';
import AppSheet from './AppSheet.vue';
import AttendanceDemoControls from './AttendanceDemoControls.vue';
import TripDemoControls from './TripDemoControls.vue';
import VehicleDemoControls from './VehicleDemoControls.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useDemoSessionStore } from '@/stores/demo-session';
import { useDriverPortalStore } from '@/stores/driver-portal';
import { HOME_SCENARIOS } from '@/mocks/home-scenarios';
import { formatClock, formatDemoDate } from '@/lib/driver-overview';

const open = ref(false);
const session = useDemoSessionStore();
const portal = useDriverPortalStore();
const selected = ref(portal.scenarioId);
const scenario = computed(() => HOME_SCENARIOS.find((item) => item.id === selected.value));
const applying = ref(false);
const route = useRoute();
const view = ref<'scenario' | 'attendance' | 'trip' | 'vehicle'>('scenario');
const error = ref('');

watch(open, (value) => {
    if (value) {
        selected.value = HOME_SCENARIOS.some((item) => item.id === portal.scenarioId)
            ? portal.scenarioId
            : 'working';
        view.value =
            route.name === 'driver-account'
                ? 'vehicle'
                : route.name === 'driver-attendance'
                  ? 'attendance'
                  : String(route.name).startsWith('driver-trip') ||
                      route.name === 'driver-business-trip'
                    ? 'trip'
                    : 'scenario';
        error.value = '';
    }
});

async function applyScenario(): Promise<void> {
    if (!session.driver || !scenario.value) return;
    applying.value = true;
    try {
        await portal.selectScenario(scenario.value.id, session.driver.id);
        open.value = false;
    } catch (cause) {
        error.value = cause instanceof Error ? cause.message : 'Kondisi demo belum dapat dimuat.';
    } finally {
        applying.value = false;
    }
}
</script>

<template>
    <Button
        variant="ghost"
        class="h-11 gap-1.5 px-2.5 text-xs text-muted-foreground"
        aria-label="Tentang mode demo"
        @click="open = true"
    >
        <Info class="size-3.5" aria-hidden="true" /> Demo
    </Button>
    <AppSheet
        v-model:open="open"
        title="Mode demo"
        :description="
            session.driver
                ? 'Atur data contoh untuk presentasi.'
                : 'Prototype portal sopir AST DriveHub.'
        "
    >
        <div
            v-if="session.driver"
            class="mb-5 grid grid-cols-2 gap-1 rounded-lg bg-secondary p-1"
            role="group"
            aria-label="Pengaturan demo"
        >
            <button
                :class="['filter-button', { selected: view === 'scenario' }]"
                :aria-pressed="view === 'scenario'"
                @click="view = 'scenario'"
            >
                Kondisi sopir
            </button>
            <button
                :class="['filter-button', { selected: view === 'attendance' }]"
                :aria-pressed="view === 'attendance'"
                @click="view = 'attendance'"
            >
                Absensi
            </button>
            <button
                :class="['filter-button', { selected: view === 'trip' }]"
                :aria-pressed="view === 'trip'"
                @click="view = 'trip'"
            >
                Trip
            </button>
            <button
                :class="['filter-button', { selected: view === 'vehicle' }]"
                :aria-pressed="view === 'vehicle'"
                @click="view = 'vehicle'"
            >
                Kendaraan
            </button>
        </div>
        <AttendanceDemoControls
            v-if="session.driver && view === 'attendance'"
            @applied="open = false"
        />
        <TripDemoControls v-else-if="session.driver && view === 'trip'" @applied="open = false" />
        <VehicleDemoControls
            v-else-if="session.driver && view === 'vehicle'"
            @applied="open = false"
        />
        <div v-else-if="session.driver" class="flex flex-col gap-5">
            <div class="flex flex-col gap-2">
                <Label for="demo-scenario">Kondisi sopir</Label>
                <Select v-model="selected">
                    <SelectTrigger id="demo-scenario" class="w-full"><SelectValue /></SelectTrigger>
                    <SelectContent
                        ><SelectItem
                            v-for="item in HOME_SCENARIOS"
                            :key="item.id"
                            :value="item.id"
                            >{{ item.label }}</SelectItem
                        ></SelectContent
                    >
                </Select>
            </div>
            <div v-if="scenario" class="rounded-lg bg-secondary/60 p-4 text-sm leading-6">
                <p>{{ scenario.description }}</p>
                <p class="num mt-2 text-xs text-muted-foreground">
                    {{ formatDemoDate(scenario.asOf) }} · {{ formatClock(scenario.asOf) }} WIB
                </p>
            </div>
            <p class="text-xs leading-5 text-muted-foreground">
                Pilihan ini mengulang data contoh di semua menu. Konfirmasi pihak lain disimulasikan
                melalui tab Trip; konfirmasi akhir sesi melalui tab Absensi.
            </p>
            <p v-if="error" role="alert" class="text-sm text-destructive">{{ error }}</p>
            <Button
                id="apply-demo-scenario"
                :disabled="applying || portal.saving"
                @click="applyScenario"
                >{{ applying ? 'Memuat…' : 'Tampilkan kondisi' }}</Button
            >
        </div>
        <div v-else class="flex flex-col gap-4 text-sm leading-6">
            <p>Semua data merupakan simulasi dan tersimpan di browser ini.</p>
            <p class="text-muted-foreground">
                Absensi dan Trip memakai simulasi waktu, lokasi, dan konfirmasi. GPS perangkat serta
                QR operasional belum aktif.
            </p>
            <Button class="mt-2 w-full" @click="open = false">Mengerti</Button>
        </div>
    </AppSheet>
</template>
