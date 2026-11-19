<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
    ArrowLeft,
    ArrowRight,
    Car,
    Clock3,
    History,
    House,
    LogOut,
    Sunrise,
    UserRound,
} from '@lucide/vue';
import AppBrand from './AppBrand.vue';
import DesignSystemBadge from './DesignSystemBadge.vue';
import DesignSystemButton from './DesignSystemButton.vue';
import DesignSystemDataState from './DesignSystemDataState.vue';

const props = withDefaults(
    defineProps<{ state: 'ready' | 'loading' | 'empty' | 'error'; passengerName?: string }>(),
    { passengerName: 'Omura' },
);
const emit = defineEmits<{ retry: []; start: []; signOut: [] }>();
const activeNav = ref<'home' | 'service' | 'history' | 'account'>('home');
const destinations = [
    { id: 'home', label: 'Beranda', icon: House },
    { id: 'service', label: 'Layanan', icon: Car },
    { id: 'history', label: 'Riwayat', icon: History },
    { id: 'account', label: 'Akun', icon: UserRound },
] as const;
const title = computed(
    () =>
        ({
            home: 'Selamat pagi, Budi',
            service: 'Layanan hari ini',
            history: 'Riwayat kerja',
            account: 'Akun saya',
        })[activeNav.value],
);
watch(
    () => props.state,
    () => {
        activeNav.value = 'home';
    },
);
</script>

<template>
    <div class="ds-phone ds-home">
        <header class="ds-app-header ds-home-header">
            <div class="ds-app-topbar">
                <AppBrand class="ds-brand ds-brand--inverse" compact />
                <button
                    class="ds-avatar"
                    type="button"
                    aria-label="Buka akun Budi Santoso"
                    @click="activeNav = 'account'"
                >
                    BS
                </button>
            </div>
            <h1>{{ title }}</h1>
            <div class="ds-header-meta">
                <time datetime="2026-11-18">Rabu, 18 November</time>
                <span class="ds-demo-label">Data contoh</span>
            </div>
        </header>

        <div class="ds-home-content">
            <DesignSystemDataState
                v-if="state !== 'ready'"
                :state="state"
                :passenger-name="passengerName"
                @retry="emit('retry')"
                @start="emit('start')"
            />

            <template v-else-if="activeNav === 'home'">
                <h2>Layanan hari ini</h2>
                <p class="ds-section-note">Pagi dan pulang dalam satu sesi kerja</p>
                <section class="ds-service-panel" aria-label="Layanan hari ini">
                    <div class="ds-person-row">
                        <UserRound class="ds-person-icon" aria-hidden="true" />
                        <h3 class="ds-user-name">{{ passengerName }}</h3>
                    </div>
                    <p class="ds-vehicle-note">Asal AST · H 9071 AS</p>
                    <section class="ds-phase" aria-labelledby="ds-morning-title">
                        <h4 id="ds-morning-title">
                            <Sunrise class="ds-small-icon" aria-hidden="true" />Pagi
                        </h4>
                        <dl class="ds-schedule">
                            <div>
                                <dt>Standar berangkat</dt>
                                <dd>05:30</dd>
                            </div>
                            <div>
                                <dt>Target jemput</dt>
                                <dd>06:15</dd>
                            </div>
                        </dl>
                        <DesignSystemBadge>Menunggu konfirmasi</DesignSystemBadge>
                    </section>
                    <section class="ds-phase" aria-labelledby="ds-return-title">
                        <h4 id="ds-return-title">
                            <ArrowRight class="ds-small-icon" aria-hidden="true" />Pulang
                        </h4>
                        <p class="ds-return-note">
                            <strong>Dilanjutkan pada sesi yang sama.</strong><br />Konfirmasi User
                            menjadi bukti layanan.
                        </p>
                    </section>
                </section>
                <DesignSystemButton
                    class="ds-full-width ds-main-action"
                    @click="activeNav = 'service'"
                >
                    Lihat layanan<ArrowRight class="ds-icon" aria-hidden="true" />
                </DesignSystemButton>
            </template>

            <template v-else-if="activeNav === 'service'">
                <section
                    class="ds-service-panel ds-service-detail"
                    aria-labelledby="ds-detail-title"
                >
                    <div class="ds-person-row">
                        <UserRound class="ds-person-icon" aria-hidden="true" />
                        <h2 id="ds-detail-title" class="ds-user-name">{{ passengerName }}</h2>
                    </div>
                    <p class="ds-vehicle-note">Asal AST · H 9071 AS</p>
                    <dl class="ds-detail-list">
                        <div>
                            <dt>Standar mulai</dt>
                            <dd>05:30 WIB</dd>
                        </div>
                        <div>
                            <dt>Target jemput</dt>
                            <dd>06:15 WIB</dd>
                        </div>
                        <div>
                            <dt>Konfirmasi aktual</dt>
                            <dd>Belum ada</dd>
                        </div>
                        <div>
                            <dt>Waktu diakui</dt>
                            <dd>Sementara</dd>
                        </div>
                    </dl>
                    <DesignSystemBadge>Menunggu konfirmasi User</DesignSystemBadge>
                </section>
                <div class="ds-information" role="note">
                    <Clock3 class="ds-icon" aria-hidden="true" />
                    <p>
                        Jam pulang otomatis AST dihitung dari konfirmasi turun ditambah standar
                        tempuh kembali.
                    </p>
                </div>
                <DesignSystemButton
                    tone="secondary"
                    class="ds-full-width"
                    @click="activeNav = 'home'"
                    ><ArrowLeft class="ds-icon" aria-hidden="true" />Kembali ke
                    beranda</DesignSystemButton
                >
            </template>

            <section
                v-else-if="activeNav === 'history'"
                class="ds-data-state"
                aria-labelledby="ds-history-title"
            >
                <History class="ds-state-icon" aria-hidden="true" />
                <h2 id="ds-history-title">Belum ada riwayat</h2>
                <p>Sesi kerja yang selesai akan tampil di sini.</p>
                <DesignSystemButton tone="secondary" @click="activeNav = 'service'"
                    >Lihat layanan hari ini</DesignSystemButton
                >
            </section>

            <section v-else class="ds-account" aria-labelledby="ds-account-title">
                <div class="ds-profile-avatar" aria-hidden="true">BS</div>
                <h2 id="ds-account-title">Budi Santoso</h2>
                <p class="ds-section-note">Sopir · DRV001</p>
                <dl class="ds-detail-list">
                    <div>
                        <dt>Kendaraan default</dt>
                        <dd>Toyota Avanza</dd>
                    </div>
                    <div>
                        <dt>Plat default</dt>
                        <dd>H 9071 AS</dd>
                    </div>
                </dl>
                <DesignSystemButton tone="secondary" class="ds-full-width" @click="emit('signOut')"
                    ><LogOut class="ds-icon" aria-hidden="true" />Keluar</DesignSystemButton
                >
            </section>
        </div>

        <nav class="ds-bottom-nav" aria-label="Menu sopir">
            <button
                v-for="destination in destinations"
                :key="destination.id"
                type="button"
                :aria-current="activeNav === destination.id ? 'page' : undefined"
                @click="activeNav = destination.id"
            >
                <component :is="destination.icon" class="ds-nav-icon" aria-hidden="true" />
                <span>{{ destination.label }}</span>
            </button>
        </nav>
    </div>
</template>
