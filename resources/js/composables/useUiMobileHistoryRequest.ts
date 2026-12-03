import { onUnmounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';

export const uiMobileHistoryStateExamples = [
    { key: 'memuat', label: 'Riwayat memuat' },
    { key: 'kosong', label: 'Riwayat kosong' },
    { key: 'gagal', label: 'Riwayat gagal' },
    { key: 'offline', label: 'Riwayat offline' },
] as const;

export function useUiMobileHistoryRequest() {
    const route = useRoute();
    const state = ref<'ready' | 'loading' | 'empty' | 'error' | 'offline'>('ready');
    let request: ReturnType<typeof setTimeout>;

    function load(delay: number): void {
        clearTimeout(request);
        state.value = 'loading';
        request = setTimeout(() => {
            state.value = navigator.onLine ? 'ready' : 'offline';
        }, delay);
    }

    watch(
        () => route.query.kondisi,
        (example) => {
            clearTimeout(request);
            if (example === 'memuat') load(1_500);
            else if (example === 'kosong') state.value = 'empty';
            else if (example === 'gagal') state.value = 'error';
            else if (example === 'offline') state.value = 'offline';
            else state.value = 'ready';
        },
        { immediate: true },
    );

    onUnmounted(() => clearTimeout(request));

    return { state, retry: () => load(500) };
}
