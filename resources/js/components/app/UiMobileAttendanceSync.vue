<script setup lang="ts">
import { RefreshCw } from '@lucide/vue';
import UiMobileButton from './UiMobileButton.vue';

defineProps<{ action: string; sending: boolean; message?: string }>();
defineEmits<{ retry: [] }>();
</script>

<template>
    <section class="ui-mobile-panel" :aria-busy="sending" aria-label="Sinkronisasi absensi">
        <div class="ui-mobile-work-heading" role="status">
            <h2>{{ sending ? 'Menyinkronkan…' : 'Menunggu sinkronisasi' }}</h2>
        </div>
        <p class="ui-mobile-work-location">{{ action }}</p>
        <p v-if="message" class="ui-mobile-field-message" role="alert">{{ message }}</p>
        <UiMobileButton
            variant="secondary"
            class="ui-mobile-work-action"
            :loading="sending"
            @click="$emit('retry')"
        >
            <RefreshCw v-if="!sending" :size="18" aria-hidden="true" />Kirim ulang
        </UiMobileButton>
    </section>
</template>
