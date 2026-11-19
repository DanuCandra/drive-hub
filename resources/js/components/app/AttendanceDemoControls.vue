<script setup lang="ts">
import { computed, ref } from 'vue';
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
import WorkEndDemoControls from './WorkEndDemoControls.vue';
import { useDriverPortalStore } from '@/stores/driver-portal';
import { useDemoSessionStore } from '@/stores/demo-session';
import { ATTENDANCE_PRESETS } from '@/mocks/attendance-demo';
const emit = defineEmits<{ applied: [] }>();
const portal = useDriverPortalStore();
const session = useDemoSessionStore();
const presetId = ref('normal');
const preset = computed(() => ATTENDANCE_PRESETS.find((item) => item.id === presetId.value));
const busy = ref(false);
const error = ref('');
async function startCase(): Promise<void> {
    if (!session.driver) return;
    busy.value = true;
    error.value = '';
    try {
        if (await portal.startAttendanceCase(presetId.value, session.driver.id)) emit('applied');
    } catch (cause) {
        error.value = cause instanceof Error ? cause.message : 'Kasus belum dapat dimuat.';
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <div class="flex flex-col gap-6">
        <WorkEndDemoControls @applied="emit('applied')" />
        <section class="flex flex-col gap-3" aria-label="Kasus absensi demo">
            <Label for="attendance-preset">Kasus absensi</Label
            ><Select v-model="presetId"
                ><SelectTrigger id="attendance-preset" class="w-full"><SelectValue /></SelectTrigger
                ><SelectContent
                    ><SelectItem
                        v-for="item in ATTENDANCE_PRESETS"
                        :key="item.id"
                        :value="item.id"
                        >{{ item.label }}</SelectItem
                    ></SelectContent
                ></Select
            >
            <p class="text-[13px] leading-5 text-muted-foreground">
                {{ preset?.description }} Memulai kasus akan mengulang data demo.
            </p>
            <Button
                id="start-attendance-case"
                variant="outline"
                :disabled="busy || portal.saving"
                @click="startCase"
                >{{ busy ? 'Memuat…' : 'Mulai kasus' }}</Button
            >
            <p v-if="error" role="alert" class="text-sm text-destructive">{{ error }}</p>
        </section>
        <div class="border-t border-border pt-5">
            <DemoContextControls @applied="emit('applied')" />
        </div>
    </div>
</template>
