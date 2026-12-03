<script setup lang="ts">
import { computed, ref } from 'vue';
import { Check, ChevronRight, Clock3, MessageSquare } from '@lucide/vue';
import { motion, useReducedMotion } from 'motion-v';
import { toast } from 'vue-sonner';
import UiMobileButton from './UiMobileButton.vue';
import UiMobileField from './UiMobileField.vue';
import UiMobileSheet from './UiMobileSheet.vue';
import { formatUiMobileAttendanceTime } from '@/mocks/ui-mobile-attendance';
import { uiMobileProfiles, uiMobileSchedule, uiMobileVehicle } from '@/mocks/ui-mobile';
import {
    uiMobileDepartureUsers,
    uiMobileDepartureVehicles,
    type UiMobileActiveDeparture,
} from '@/mocks/ui-mobile-departure';
import { useUiMobileStore } from '@/stores/ui-mobile';

const props = defineProps<{ record: UiMobileActiveDeparture | null; completed: boolean }>();
const preview = useUiMobileStore();
const reduced = useReducedMotion();
const notesOpen = ref(false);
const note = ref('');
const user = computed(() =>
    uiMobileDepartureUsers.find((item) => item.id === props.record?.userId),
);
const vehicle = computed(
    () =>
        uiMobileDepartureVehicles.find((item) => item.id === props.record?.vehicleId) ??
        uiMobileVehicle,
);
const completion = computed(() => props.record?.completion);
const boarded = computed(
    () => completion.value?.kind === 'boarding' || (!props.record && props.completed),
);

function saveNote(): void {
    if (!notesOpen.value || !props.record || !note.value.trim()) return;
    if (!preview.addDepartureNote(note.value)) {
        toast.error('Catatan belum tersimpan.');
        return;
    }

    note.value = '';
    notesOpen.value = false;
    toast.success('Catatan tersimpan.', { id: 'ui-mobile-departure-note' });
}
</script>

<template>
    <motion.div
        class="ui-mobile-departure-progress"
        :initial="{ opacity: 0.7, y: reduced ? 0 : 5 }"
        :animate="{ opacity: 1, y: 0 }"
        :transition="{ type: 'spring', bounce: 0, duration: 0.3 }"
    >
        <div class="ui-mobile-panel ui-mobile-departure-summary">
            <div>
                <h3>{{ user?.name ?? uiMobileProfiles.user.name }}</h3>
                <p>{{ vehicle.model }} · {{ vehicle.plateNumber }}</p>
            </div>
            <div>
                <p>Jemput</p>
                <strong>{{ user?.pickup ?? uiMobileSchedule.departureTime }}</strong>
            </div>
        </div>

        <ol class="ui-mobile-departure-events" aria-label="Progres Berangkat" aria-live="polite">
            <li>
                <span class="ui-mobile-event-mark is-done"
                    ><Check :size="16" aria-hidden="true"
                /></span>
                <strong>Drive In</strong>
                <span>{{ record ? formatUiMobileAttendanceTime(record.startedAt) : '05.30' }}</span>
            </li>
            <li>
                <span class="ui-mobile-event-mark" :class="{ 'is-done': boarded }">
                    <Check v-if="boarded" :size="16" aria-hidden="true" />
                    <Clock3 v-else :size="16" aria-hidden="true" />
                </span>
                <strong>User naik</strong>
                <span>{{
                    boarded
                        ? completion
                            ? formatUiMobileAttendanceTime(completion.at)
                            : '06.00'
                        : completion
                          ? 'Belum dikonfirmasi'
                          : 'Menunggu konfirmasi'
                }}</span>
            </li>
            <li v-if="completion?.kind === 'exception'">
                <span class="ui-mobile-event-mark is-done"
                    ><Check :size="16" aria-hidden="true"
                /></span>
                <strong>Pengecualian disahkan</strong>
                <span>{{ formatUiMobileAttendanceTime(completion.at) }}</span>
            </li>
        </ol>

        <UiMobileButton
            v-if="record"
            variant="quiet"
            class="ui-mobile-departure-note-button"
            aria-haspopup="dialog"
            :aria-expanded="notesOpen"
            @click="notesOpen = true"
        >
            <MessageSquare :size="18" aria-hidden="true" />
            <span>{{ record.notes.length ? 'Catatan Berangkat' : 'Tambah catatan' }}</span>
            <ChevronRight :size="17" aria-hidden="true" />
        </UiMobileButton>
    </motion.div>

    <UiMobileSheet
        v-model:open="notesOpen"
        title="Catatan Berangkat"
        description="Catat hal yang perlu diketahui GA."
    >
        <ul v-if="record?.notes.length" class="ui-mobile-departure-notes">
            <li v-for="(item, index) in record.notes" :key="index">
                <time :datetime="new Date(item.at).toISOString()">{{
                    formatUiMobileAttendanceTime(item.at)
                }}</time>
                <p>{{ item.body }}</p>
            </li>
        </ul>
        <form class="ui-mobile-form" @submit.prevent="saveNote">
            <UiMobileField
                v-model="note"
                label="Catatan"
                multiline
                maxlength="2000"
                placeholder="Tulis catatan"
            />
            <UiMobileButton type="submit" :disabled="!note.trim()">Simpan catatan</UiMobileButton>
        </form>
    </UiMobileSheet>
</template>
