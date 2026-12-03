<script setup lang="ts">
import { History, WifiOff, RotateCw, CircleAlert } from '@lucide/vue';
import UiMobileButton from './UiMobileButton.vue';

withDefaults(
    defineProps<{
        state: 'loading' | 'empty' | 'error' | 'offline';
        title?: string;
        description?: string;
        retrying?: boolean;
        skeleton?: 'summary' | 'history';
    }>(),
    { title: '', description: '', retrying: false, skeleton: 'summary' },
);
defineEmits<{ retry: [] }>();
</script>

<template>
    <div
        v-if="state === 'loading'"
        class="ui-mobile-loading"
        role="status"
        aria-live="polite"
        aria-busy="true"
    >
        <span class="ui-mobile-sr-only">Memuat data</span>
        <div v-if="skeleton === 'history'" class="ui-mobile-history-skeleton" aria-hidden="true">
            <div v-for="row in 4" :key="row">
                <span class="ui-mobile-skeleton ui-mobile-history-skeleton-day" />
                <div>
                    <span class="ui-mobile-skeleton" /><span
                        class="ui-mobile-skeleton ui-mobile-skeleton--short"
                    />
                </div>
            </div>
        </div>
        <div v-else class="ui-mobile-loading-content" aria-hidden="true">
            <span class="ui-mobile-skeleton ui-mobile-skeleton--short" /><span
                class="ui-mobile-skeleton ui-mobile-skeleton--title"
            /><span class="ui-mobile-skeleton" />
            <div>
                <span class="ui-mobile-skeleton" /><span
                    class="ui-mobile-skeleton ui-mobile-skeleton--short"
                />
            </div>
        </div>
    </div>
    <div
        v-else
        class="ui-mobile-state"
        :class="`ui-mobile-state--${state}`"
        role="status"
        aria-live="polite"
    >
        <span class="ui-mobile-state-symbol" aria-hidden="true"
            ><History v-if="state === 'empty'" :size="26" :stroke-width="1.6" /><WifiOff
                v-else-if="state === 'offline'"
                :size="26"
                :stroke-width="1.6" /><CircleAlert v-else :size="26" :stroke-width="1.6"
        /></span>
        <h2>
            {{
                title ||
                (state === 'empty'
                    ? 'Belum ada riwayat'
                    : state === 'offline'
                      ? 'Tidak ada koneksi'
                      : 'Data belum dapat dimuat')
            }}
        </h2>
        <p v-if="description">{{ description }}</p>
        <UiMobileButton
            v-if="state !== 'empty'"
            variant="secondary"
            :loading="retrying"
            @click="$emit('retry')"
            ><RotateCw v-if="!retrying" :size="17" aria-hidden="true" />Coba lagi</UiMobileButton
        >
        <slot />
    </div>
</template>
