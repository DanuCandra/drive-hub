<script setup lang="ts">
import { ref } from 'vue';
import DesignSystemButton from './DesignSystemButton.vue';
import { usePrototypeStore } from '@/stores/prototype';

const emit = defineEmits<{ toggle: [open: boolean] }>();
const store = usePrototypeStore();
const pending = ref<'preset' | 'reset' | null>(null);
const error = ref('');
const notice = ref('');
async function apply(): Promise<void> {
    if (store.busy || !pending.value) return;
    const action = pending.value;
    error.value = '';
    notice.value = '';
    try {
        if (action === 'preset') await store.preparePresentation();
        else await store.resetDemo();
        pending.value = null;
        notice.value = action === 'preset' ? 'Data presentasi siap.' : 'Data direset.';
    } catch {
        error.value = 'Data belum berubah. Coba lagi.';
    }
}
</script>
<template>
    <details
        class="portal-demo-details portal-demo-tools"
        @toggle="emit('toggle', ($event.target as HTMLDetailsElement).open)"
    >
        <summary>Kontrol simulasi</summary>
        <div class="portal-stack">
            <slot />
            <label class="portal-check"
                ><input v-model="store.failNext" type="checkbox" :disabled="store.busy" />Gagalkan
                aksi berikutnya</label
            >
            <DesignSystemButton tone="secondary" :disabled="store.busy" @click="store.load"
                >Muat ulang</DesignSystemButton
            >
            <template v-if="!pending">
                <DesignSystemButton
                    tone="secondary"
                    :disabled="store.busy"
                    @click="pending = 'preset'"
                    >Siapkan presentasi</DesignSystemButton
                >
                <DesignSystemButton tone="quiet" :disabled="store.busy" @click="pending = 'reset'"
                    >Reset data</DesignSystemButton
                >
            </template>
            <div v-else class="portal-stack">
                <p>
                    {{
                        pending === 'preset'
                            ? 'Ganti seluruh layanan dan permintaan dengan data presentasi?'
                            : 'Hapus seluruh layanan dan permintaan di browser ini?'
                    }}
                </p>
                <DesignSystemButton tone="danger" :busy="store.busy" @click="apply">{{
                    pending === 'preset' ? 'Ganti data' : 'Reset data'
                }}</DesignSystemButton>
                <DesignSystemButton tone="quiet" :disabled="store.busy" @click="pending = null"
                    >Batal</DesignSystemButton
                >
            </div>
            <p v-if="notice" role="status" class="portal-notice">{{ notice }}</p>
            <p v-if="error" role="alert" class="ds-form-error">{{ error }}</p>
        </div>
    </details>
</template>
