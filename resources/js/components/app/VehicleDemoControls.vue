<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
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
const emit = defineEmits<{ applied: [] }>();
const portal = useDriverPortalStore();
const session = useDemoSessionStore();
const router = useRouter();
const cases = [
    {
        id: 'trip-normal' as const,
        label: 'Kendaraan sendiri',
        description:
            'Budi memakai AST-01. Peragakan kegiatan, standby, kesiapan atau laporkan kendala.',
    },
    ...TRIP_CASES.filter((item) => item.id.startsWith('vehicle-')),
];
const selected = ref(cases.find((item) => item.id === portal.scenarioId)?.id ?? 'vehicle-pool');
const preset = computed(() => cases.find((item) => item.id === selected.value));
const busy = ref(false);
const error = ref('');
async function startCase(): Promise<void> {
    if (!session.driver || !preset.value) return;
    error.value = '';
    busy.value = true;
    try {
        await portal.selectScenario(preset.value.id, session.driver.id);
        if (portal.state !== 'ready') throw new Error('Kasus kendaraan belum siap. Coba lagi.');
        await router.push({ name: 'driver-account' });
        emit('applied');
    } catch (cause) {
        error.value = cause instanceof Error ? cause.message : 'Kasus belum dapat dimuat.';
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <div class="flex flex-col gap-5">
        <section class="flex flex-col gap-3" aria-label="Kasus kendaraan demo">
            <Label for="vehicle-demo-preset">Kondisi kendaraan</Label>
            <Select v-model="selected"
                ><SelectTrigger id="vehicle-demo-preset" class="w-full"
                    ><SelectValue /></SelectTrigger
                ><SelectContent
                    ><SelectItem v-for="item in cases" :key="item.id" :value="item.id">{{
                        item.label
                    }}</SelectItem></SelectContent
                ></Select
            >
            <p class="text-[13px] leading-6 text-muted-foreground">
                {{ preset?.description }} Memulai kasus mengulang seluruh data demo.
            </p>
            <Button
                id="start-vehicle-case"
                variant="outline"
                :disabled="busy || portal.saving"
                @click="startCase"
                >{{ busy ? 'Memuat…' : 'Mulai kasus kendaraan' }}</Button
            >
            <p v-if="error" role="alert" class="text-sm text-destructive">{{ error }}</p>
        </section>
        <div class="border-t border-border pt-5">
            <DemoContextControls @applied="emit('applied')" />
        </div>
    </div>
</template>
