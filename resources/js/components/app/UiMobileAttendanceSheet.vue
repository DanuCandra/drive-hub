<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue';
import { LocateFixed, MapPin, RotateCw } from '@lucide/vue';
import { motion, useReducedMotion } from 'motion-v';
import UiMobileButton from './UiMobileButton.vue';
import UiMobileField from './UiMobileField.vue';
import UiMobileSheet from './UiMobileSheet.vue';
import UiMobileStatus from './UiMobileStatus.vue';
import {
    getUiMobileLocationExample,
    getUiMobileClockOutLocationExample,
    formatUiMobileAttendanceTime,
    uiMobileStandardStart,
    type UiMobileClockInLocation,
} from '@/mocks/ui-mobile-attendance';

const props = defineProps<{ example: unknown; saving: boolean; now: number; mode: 'in' | 'out' }>();
const emit = defineEmits<{
    confirm: [location: UiMobileClockInLocation, request: { note: string } | null];
}>();
const open = defineModel<boolean>('open', { default: false });
const result = ref<ReturnType<typeof getUiMobileLocationExample> | null>(null);
const earlyOpen = ref(false);
const note = ref('');
const reduced = useReducedMotion();
let checkTimer: ReturnType<typeof setTimeout>;
const location = computed(() => (result.value?.kind === 'inside' ? result.value.location : null));
const title = computed(() => (props.mode === 'out' ? 'Absen Pulang' : 'Absen Masuk'));
const canRequestEarly = computed(
    () =>
        props.mode === 'in' &&
        location.value !== null &&
        props.now < uiMobileStandardStart(location.value, props.now),
);

const locationMessages = {
    outside: {
        title: 'Di luar radius',
        description: 'Dekati titik absensi AST atau MESS.',
        tone: 'danger',
    },
    inaccurate: {
        title: 'Lokasi belum akurat',
        description: 'Pindah ke area terbuka, lalu cek ulang.',
        tone: 'warning',
    },
    permission: {
        title: 'Izin lokasi ditolak',
        description: 'Izinkan akses lokasi di pengaturan browser.',
        tone: 'warning',
    },
    unavailable: {
        title: 'Lokasi tidak ditemukan',
        description: 'Pastikan lokasi perangkat aktif, lalu cek ulang.',
        tone: 'warning',
    },
} as const;
const message = computed(() => {
    if (!result.value)
        return { title: 'Mengecek lokasi', description: '', tone: 'neutral' } as const;
    if (result.value.kind === 'inside') {
        return { title: result.value.location.name, description: '', tone: 'success' } as const;
    }
    return locationMessages[result.value.kind];
});

function checkLocation(): void {
    clearTimeout(checkTimer);
    result.value = null;
    checkTimer = setTimeout(() => {
        result.value =
            props.mode === 'out'
                ? getUiMobileClockOutLocationExample(props.example)
                : getUiMobileLocationExample(props.example);
    }, 400);
}

watch([open, () => props.example], ([isOpen]) => {
    clearTimeout(checkTimer);
    if (isOpen && !props.saving) {
        earlyOpen.value = false;
        note.value = '';
        checkLocation();
    }
});
onUnmounted(() => clearTimeout(checkTimer));

function confirm(): void {
    if (!open.value || !location.value || props.saving) return;
    if (earlyOpen.value && !canRequestEarly.value) return;
    emit('confirm', location.value, earlyOpen.value ? { note: note.value.trim() } : null);
}
</script>

<template>
    <UiMobileSheet
        v-model:open="open"
        :title="earlyOpen ? 'Absen Lebih Awal' : title"
        description="Cek apakah lokasi berada di titik absensi resmi."
    >
        <div class="ui-mobile-location-result" role="status" :aria-busy="!result">
            <span
                class="ui-mobile-location-icon"
                :class="`ui-mobile-location-icon--${message.tone}`"
                aria-hidden="true"
            >
                <MapPin v-if="result" :size="22" />
                <LocateFixed v-else :size="22" />
            </span>
            <div>
                <h3>{{ message.title }}</h3>
                <p v-if="message.description">{{ message.description }}</p>
                <p v-else-if="location && mode === 'in'">
                    Jam standar {{ location.standardTime.replace(':', '.') }}
                </p>
            </div>
            <UiMobileStatus v-if="location" tone="success">Dalam radius</UiMobileStatus>
        </div>
        <motion.div
            v-if="earlyOpen && location"
            class="ui-mobile-early-form"
            :initial="{ opacity: 0, y: reduced ? 0 : 5 }"
            :animate="{ opacity: 1, y: 0 }"
        >
            <p v-if="canRequestEarly" class="ui-mobile-early-copy">
                Ajukan jam masuk <strong>{{ formatUiMobileAttendanceTime(now) }}</strong>. Jam
                standar berlaku sampai diverifikasi GA.
            </p>
            <p v-else class="ui-mobile-early-copy" role="status">
                Jam standar sudah dimulai. Gunakan Absen Masuk.
            </p>
            <UiMobileField
                v-model="note"
                label="Catatan (opsional)"
                multiline
                maxlength="1000"
                :disabled="saving || !canRequestEarly"
            />
        </motion.div>
        <div class="ui-mobile-location-actions">
            <UiMobileButton v-if="!result" loading>{{ title }}</UiMobileButton>
            <template v-else-if="location">
                <UiMobileButton
                    :loading="saving"
                    :disabled="earlyOpen && !canRequestEarly"
                    @click="confirm"
                >
                    {{ saving ? 'Menyimpan…' : earlyOpen ? 'Ajukan' : title }}
                </UiMobileButton>
                <UiMobileButton
                    v-if="canRequestEarly || earlyOpen"
                    variant="quiet"
                    class="ui-mobile-early-toggle"
                    :disabled="saving"
                    :aria-expanded="earlyOpen"
                    @click="earlyOpen = !earlyOpen"
                >
                    {{ earlyOpen ? 'Kembali ke Absen Masuk' : 'Absen Lebih Awal' }}
                </UiMobileButton>
            </template>
            <UiMobileButton v-else variant="secondary" @click="checkLocation">
                <RotateCw :size="17" aria-hidden="true" />Cek ulang lokasi
            </UiMobileButton>
        </div>
    </UiMobileSheet>
</template>
