<script setup lang="ts">
import PortalSelect from '@/components/app/PortalSelect.vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { Check, Copy, Maximize2 } from '@lucide/vue';
import '@/../css/design-system.css';
import AppBrand from '@/components/app/AppBrand.vue';
import DesignSystemBadge from '@/components/app/DesignSystemBadge.vue';
import DesignSystemButton from '@/components/app/DesignSystemButton.vue';
import DesignSystemDataState from '@/components/app/DesignSystemDataState.vue';
import DesignSystemHomeExample from '@/components/app/DesignSystemHomeExample.vue';
import DesignSystemLoginExample from '@/components/app/DesignSystemLoginExample.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type PreviewView = 'home' | 'login' | 'components';
type DataState = 'ready' | 'loading' | 'empty' | 'error';
const route = useRoute();
const router = useRouter();
const root = ref<HTMLElement>();
const view = computed<PreviewView>(() =>
    ['login', 'components'].includes(String(route.query.view))
        ? (route.query.view as PreviewView)
        : 'home',
);
const focused = computed(() => route.query.focus === '1');
const dataState = ref<DataState>('ready');
const longText = ref(false);
const notification = ref('');
const paletteNotification = ref('');
const stateNotification = ref('');
const tokenValues = ref<Record<string, string>>({});
const previewViews = [
    { id: 'home', label: 'Beranda' },
    { id: 'login', label: 'Login' },
    { id: 'components', label: 'Komponen' },
] as const;
const palette = [
    { label: 'Navy', token: '--ds-navy' },
    { label: 'Coral', token: '--ds-coral' },
    { label: 'Latar', token: '--ds-canvas' },
    { label: 'Surface', token: '--ds-surface' },
    { label: 'Teks pendukung', token: '--ds-muted' },
    { label: 'Border input', token: '--ds-control-border' },
];
let recoveryTimer: ReturnType<typeof setTimeout> | undefined;

function setView(nextView: PreviewView): void {
    dataState.value = 'ready';
    void router.push({
        name: 'design-system-preview',
        query: { view: nextView, ...(focused.value ? { focus: '1' } : {}) },
    });
}

function recover(): void {
    clearTimeout(recoveryTimer);
    dataState.value = 'loading';
    recoveryTimer = setTimeout(() => {
        dataState.value = 'ready';
    }, 450);
}

async function copyPalette(): Promise<void> {
    try {
        await navigator.clipboard.writeText(
            palette.map((color) => `${color.label}: ${tokenValues.value[color.token]}`).join('\n'),
        );
        paletteNotification.value = 'Warna disalin.';
    } catch {
        paletteNotification.value = 'Belum dapat menyalin. Nilai warna tetap tersedia di bawah.';
    }
}

onMounted(async () => {
    await nextTick();
    if (!root.value) return;
    const styles = getComputedStyle(root.value);
    tokenValues.value = Object.fromEntries(
        palette.map((color) => [color.token, styles.getPropertyValue(color.token).trim()]),
    );
});
onBeforeUnmount(() => clearTimeout(recoveryTimer));
</script>

<template>
    <main
        id="main-content"
        ref="root"
        :class="['ds-preview', { 'ds-preview--focused': focused }]"
        tabindex="-1"
    >
        <header v-if="!focused" class="ds-review-toolbar">
            <div class="ds-review-heading">
                <strong>Navy & Coral</strong><span>Preview desain</span>
            </div>
            <nav class="ds-view-tabs" aria-label="Contoh desain">
                <button
                    v-for="item in previewViews"
                    :key="item.id"
                    type="button"
                    :aria-current="view === item.id ? 'page' : undefined"
                    @click="setView(item.id)"
                >
                    {{ item.label }}
                </button>
            </nav>
            <div v-if="view === 'home'" class="ds-preview-controls">
                <label for="ds-data-state">Tampilan data</label>
                <PortalSelect id="ds-data-state" v-model="dataState">
                    <option value="ready">Terisi</option>
                    <option value="loading">Loading</option>
                    <option value="empty">Kosong</option>
                    <option value="error">Gagal</option>
                </PortalSelect>
                <label class="ds-check-control"
                    ><input v-model="longText" type="checkbox" />Teks panjang</label
                >
            </div>
            <button
                v-if="view !== 'components'"
                type="button"
                class="ds-focus-preview"
                @click="router.push({ name: 'design-system-preview', query: { view, focus: '1' } })"
            >
                <Maximize2 class="ds-small-icon" aria-hidden="true" />Fokus layar
            </button>
        </header>

        <DesignSystemLoginExample v-if="view === 'login'" @signed-in="setView('home')" />
        <DesignSystemHomeExample
            v-else-if="view === 'home'"
            :state="dataState"
            :passenger-name="
                longText ? 'Management AST Indonesia — contoh nama User yang panjang' : 'Omura'
            "
            @retry="recover"
            @start="dataState = 'ready'"
            @sign-out="setView('login')"
        />

        <div v-else class="ds-guide">
            <header class="ds-guide-intro">
                <AppBrand class="ds-brand" compact />
                <h1>Sederhana, jelas, konsisten.</h1>
                <p>Satu bahasa visual untuk layanan sopir AST DriveHub.</p>
            </header>
            <section class="ds-guide-section" aria-labelledby="ds-colors-title">
                <div class="ds-guide-section-heading">
                    <h2 id="ds-colors-title">Warna</h2>
                    <DesignSystemButton tone="quiet" @click="copyPalette"
                        ><Copy class="ds-small-icon" aria-hidden="true" />Salin
                        warna</DesignSystemButton
                    >
                </div>
                <div class="ds-palette">
                    <div v-for="color in palette" :key="color.token" class="ds-color">
                        <span
                            class="ds-color-swatch"
                            :style="{ background: `var(${color.token})` }"
                        /><strong>{{ color.label }}</strong
                        ><span>{{ tokenValues[color.token] }}</span>
                    </div>
                </div>
                <p v-if="paletteNotification" class="ds-inline-feedback" role="status">
                    {{ paletteNotification }}
                </p>
            </section>
            <section class="ds-guide-section" aria-labelledby="ds-type-title">
                <h2 id="ds-type-title">Tipografi</h2>
                <p class="ds-type-display">Layanan yang tertata.</p>
                <h3>Jadwal hari ini</h3>
                <p>Informasi utama mudah dibaca, dengan teks 16px dan jarak yang lapang.</p>
                <p class="ds-section-note">Teks pendukung menjelaskan hal yang perlu diketahui.</p>
            </section>
            <section class="ds-guide-section" aria-labelledby="ds-buttons-title">
                <h2 id="ds-buttons-title">Tombol dan feedback</h2>
                <div class="ds-component-row">
                    <DesignSystemButton @click="notification = 'Aksi contoh berhasil.'"
                        ><Check class="ds-small-icon" aria-hidden="true" />Aksi
                        utama</DesignSystemButton
                    ><DesignSystemButton
                        tone="secondary"
                        @click="notification = 'Aksi sekunder dipilih.'"
                        >Sekunder</DesignSystemButton
                    ><DesignSystemButton disabled>Nonaktif</DesignSystemButton
                    ><DesignSystemButton busy>Memproses</DesignSystemButton>
                </div>
                <p v-if="notification" role="status" class="ds-inline-feedback">
                    {{ notification }}
                </p>
            </section>
            <section class="ds-guide-section" aria-labelledby="ds-fields-title">
                <h2 id="ds-fields-title">Formulir</h2>
                <div class="ds-guide-fields">
                    <div class="ds-field">
                        <Label class="ds-label" for="ds-example-field">NIK</Label
                        ><Input
                            id="ds-example-field"
                            class="ds-input"
                            placeholder="Masukkan NIK"
                            autocomplete="off"
                        />
                    </div>
                    <div class="ds-field">
                        <Label class="ds-label" for="ds-example-invalid">NIK dengan error</Label
                        ><Input
                            id="ds-example-invalid"
                            class="ds-input"
                            model-value="DRV"
                            aria-invalid="true"
                            aria-describedby="ds-example-field-error"
                        />
                        <p id="ds-example-field-error" class="ds-form-error">
                            Periksa kembali NIK yang dimasukkan.
                        </p>
                    </div>
                </div>
            </section>
            <section class="ds-guide-section" aria-labelledby="ds-status-title">
                <h2 id="ds-status-title">Status</h2>
                <div class="ds-component-row">
                    <DesignSystemBadge>Menunggu konfirmasi</DesignSystemBadge
                    ><DesignSystemBadge tone="success">Sudah dikonfirmasi</DesignSystemBadge
                    ><DesignSystemBadge tone="review">Perlu review</DesignSystemBadge
                    ><DesignSystemBadge tone="error">Gagal disimpan</DesignSystemBadge
                    ><DesignSystemBadge tone="info">Data contoh</DesignSystemBadge>
                </div>
            </section>
            <section class="ds-guide-section" aria-labelledby="ds-states-title">
                <h2 id="ds-states-title">State halaman</h2>
                <div class="ds-component-row ds-state-tabs">
                    <button
                        v-for="item in [
                            { id: 'loading', label: 'Loading' },
                            { id: 'empty', label: 'Kosong' },
                            { id: 'error', label: 'Gagal' },
                        ]"
                        :key="item.id"
                        type="button"
                        :aria-pressed="dataState === item.id"
                        @click="dataState = item.id as DataState"
                    >
                        {{ item.label }}
                    </button>
                </div>
                <div class="ds-state-example">
                    <DesignSystemDataState
                        v-if="dataState !== 'ready'"
                        :state="dataState"
                        @retry="stateNotification = 'Retry dipilih pada contoh komponen.'"
                        @start="stateNotification = 'Aksi empty state dipilih.'"
                    />
                    <p v-else class="ds-section-note">Pilih state untuk melihat contohnya.</p>
                </div>
                <p v-if="stateNotification" role="status" class="ds-inline-feedback">
                    {{ stateNotification }}
                </p>
            </section>
            <footer class="ds-guide-footer">
                Contoh visual dengan data simulasi. Flow V4 terhubung dilanjutkan pada tahap
                berikutnya.
            </footer>
        </div>
    </main>
</template>
