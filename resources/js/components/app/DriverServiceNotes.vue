<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { MessageSquarePlus } from '@lucide/vue';
import axios from 'axios';
import DesignSystemButton from './DesignSystemButton.vue';
import { useAuthStore } from '@/stores/auth';
import { http, apiErrors, apiMessage } from '@/services/http';
import { createUuid } from '@/lib/uuid';
import { createDriverNoteAction, driverNoteState, normalizeDriverNote } from '@/lib/driver-notes';
import type { DriverServiceNote } from '@/types/mobile-portal';
import type { ApiResponse } from '@/types/api';
const props = defineProps<{
    sessionId: string;
    phase: 'departure' | 'return';
    notes: DriverServiceNote[];
    available: boolean;
}>();
const emit = defineEmits<{
    refresh: [];
    saved: [note: DriverServiceNote];
    lock: [active: boolean];
}>();
const auth = useAuthStore();
const state = reactive(driverNoteState());
const expanded = ref(false);
const notice = ref('');
const saved = ref<DriverServiceNote[]>([]);
const input = ref<HTMLTextAreaElement | null>(null);
const trigger = ref<InstanceType<typeof DesignSystemButton> | null>(null);
const notes = computed(() => [
    ...props.notes,
    ...saved.value.filter((note) => !props.notes.some((existing) => existing.id === note.id)),
]);
const locked = computed(() => state.busy || state.pending !== null);
watch(
    () => locked.value || (expanded.value && !!state.body.trim()),
    (active) => emit('lock', active),
    { immediate: true, flush: 'sync' },
);
let refreshNeeded = false;
const action = createDriverNoteAction(
    state,
    () => ({
        owner: auth.account?.role === 'driver' ? auth.account.id : null,
        session: props.sessionId,
        phase: props.phase,
        available: props.available,
    }),
    {
        csrf: async (signal) => {
            await http.get('/auth/csrf-cookie', { signal });
        },
        send: async (session, body, signal) =>
            (
                await http.post<ApiResponse<DriverServiceNote>>(
                    `/portal/sessions/${encodeURIComponent(session)}/notes`,
                    body,
                    { signal },
                )
            ).data.data,
    },
    createUuid,
    (reason) => {
        const status = axios.isAxiosError(reason) ? reason.response?.status : undefined;
        refreshNeeded = status === 404 || status === 409;
        return {
            status,
            message: Object.values(apiErrors(reason)).flat()[0] ?? apiMessage(reason),
        };
    },
);
function reset(): void {
    action.clear();
    expanded.value = false;
    notice.value = '';
    saved.value = [];
}
watch(() => [auth.account?.id, props.sessionId, props.phase, props.available], reset, {
    flush: 'sync',
});
onBeforeUnmount(() => {
    action.clear();
    emit('lock', false);
});
async function open(): Promise<void> {
    notice.value = '';
    expanded.value = true;
    await nextTick();
    input.value?.focus();
}
async function cancel(): Promise<void> {
    if (locked.value) return;
    action.clear();
    expanded.value = false;
    await nextTick();
    trigger.value?.$el?.focus();
}
async function save(): Promise<void> {
    refreshNeeded = false;
    const owner = auth.account?.id;
    const result = await action.save();
    if (owner !== auth.account?.id) return;
    if (result) {
        emit('saved', result);
        if (!notes.value.some((note) => note.id === result.id)) saved.value.push(result);
        expanded.value = false;
        notice.value = 'Catatan tersimpan.';
        await nextTick();
        trigger.value?.$el?.focus();
    } else if (refreshNeeded) emit('refresh');
}
function time(value: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'Asia/Jakarta',
    }).format(new Date(value));
}
</script>
<template>
    <section
        v-if="available || notes.length || notice"
        class="portal-stack"
        :aria-label="`Catatan ${phase === 'departure' ? 'Berangkat' : 'Pulang'}`"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <DesignSystemButton
                v-if="!expanded && available"
                ref="trigger"
                tone="quiet"
                @click="open"
                ><MessageSquarePlus class="ds-icon" aria-hidden="true" />Tambah
                catatan</DesignSystemButton
            >
        </div>
        <details v-if="notes.length" class="driver-api-disclosure">
            <summary>Catatan ({{ notes.length }})</summary>
            <ol class="portal-stack">
                <li v-for="note in notes" :key="note.id" class="portal-stack gap-1">
                    <p class="whitespace-pre-wrap">{{ note.body }}</p>
                    <time :datetime="note.created_at" class="mobile-support">{{
                        time(note.created_at)
                    }}</time>
                </li>
            </ol>
        </details>
        <p v-if="notice" class="mobile-support" role="status">{{ notice }}</p>
        <form
            v-if="expanded && available"
            class="mobile-work-panel portal-stack"
            :aria-busy="state.busy"
            @submit.prevent="save"
        >
            <div class="ds-field">
                <label :for="`driver-note-${phase}`" class="ds-label">Catatan (opsional)</label
                ><textarea
                    :id="`driver-note-${phase}`"
                    ref="input"
                    v-model="state.body"
                    :disabled="locked"
                    maxlength="2000"
                    rows="3"
                    class="mobile-note-input"
                    :aria-invalid="!!state.error || undefined"
                    :aria-describedby="state.error ? `note-error-${phase}` : undefined"
                />
            </div>
            <p v-if="state.error" :id="`note-error-${phase}`" class="ds-form-error" role="alert">
                {{ state.error }}
            </p>
            <DesignSystemButton
                type="submit"
                class="ds-full-width"
                :busy="state.busy"
                :disabled="!state.pending && !normalizeDriverNote(state.body)"
                >{{
                    state.busy
                        ? 'Menyimpan…'
                        : state.pending
                          ? 'Kirim ulang catatan'
                          : 'Simpan catatan'
                }}</DesignSystemButton
            >
            <DesignSystemButton tone="quiet" :disabled="locked" @click="cancel"
                >Batal</DesignSystemButton
            >
        </form>
    </section>
</template>
