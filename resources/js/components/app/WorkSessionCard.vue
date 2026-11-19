<script setup lang="ts">
import { computed, ref } from 'vue';
import { ChevronRight } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppSheet from '@/components/app/AppSheet.vue';
import { elapsedMinutes, formatClock, formatDuration, workDuration } from '@/lib/driver-overview';
import { demoDateTime } from '@/lib/attendance';
import type { WorkSessionSnapshot } from '@/types/driver';
import WorkEvidenceCard from './WorkEvidenceCard.vue';

const props = defineProps<{ session: WorkSessionSnapshot; asOf: string }>();
const detailsOpen = ref(false);
const day = (timestamp: string) =>
    new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(new Date(timestamp));
const overnight = computed(
    () =>
        demoDateTime(props.session.clockInAt).slice(0, 10) !==
        demoDateTime(props.session.clockOutAt ?? props.asOf).slice(0, 10),
);
const entries = computed(() => [
    {
        label: 'Clock IN aktual',
        at: props.session.clockInAt,
        location: props.session.attendance?.clockInLocation,
    },
    {
        label: 'Clock OUT aktual',
        at: props.session.clockOutAt,
        location: props.session.attendance?.clockOutLocation,
    },
]);
</script>

<template>
    <section class="panel flex flex-col gap-4" aria-label="Ringkasan sesi kerja">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-medium">
                {{ session.clockOutAt ? 'Sesi selesai' : 'Sesi aktif' }}
            </h2>
            <Badge variant="outline" class="rounded-sm font-normal">{{
                session.review === 'pending' ? 'Belum verifikasi' : 'Terverifikasi'
            }}</Badge>
        </div>
        <div>
            <p class="text-[13px] text-muted-foreground">Durasi kerja · efektif</p>
            <p class="num mt-2 text-[28px] leading-9" data-metric="session-work-duration">
                {{ formatDuration(workDuration(session, asOf)) }}
            </p>
            <p
                v-if="session.effectiveStartAt === null"
                class="mt-2 text-[13px] text-muted-foreground"
            >
                Jam efektif menunggu review
            </p>
        </div>
        <dl class="detail-list border-t border-border">
            <div>
                <dt>Clock IN aktual</dt>
                <dd class="flex flex-col gap-1">
                    <span>{{ formatClock(session.clockInAt) }}</span><span
                        class="text-xs font-normal text-muted-foreground"
                        >{{ day(session.clockInAt) }}</span
                    >
                </dd>
            </div>
            <div>
                <dt>Awal efektif</dt>
                <dd>
                    {{
                        session.effectiveStartAt
                            ? formatClock(session.effectiveStartAt)
                            : 'Menunggu review'
                    }}
                </dd>
            </div>
            <div>
                <dt>Clock OUT aktual</dt>
                <dd class="flex flex-col gap-1">
                    <span>{{ formatClock(session.clockOutAt) }}</span><span
                        v-if="session.clockOutAt"
                        class="text-xs font-normal text-muted-foreground"
                        >{{ day(session.clockOutAt) }}</span
                    >
                </dd>
            </div>
            <div>
                <dt>Durasi mentah</dt>
                <dd data-metric="raw-work-duration">
                    {{
                        formatDuration(
                            elapsedMinutes(session.clockInAt, session.clockOutAt ?? asOf),
                        )
                    }}
                </dd>
            </div>
            <div>
                <dt>Durasi final</dt>
                <dd>
                    {{
                        session.review === 'pending'
                            ? 'Belum diverifikasi'
                            : formatDuration(workDuration(session, asOf))
                    }}
                </dd>
            </div>
        </dl>
        <p
            v-if="
                session.clockOutAt &&
                session.effectiveStartAt &&
                Date.parse(session.clockOutAt) < Date.parse(session.effectiveStartAt)
            "
            class="text-[13px] leading-5 text-muted-foreground"
        >
            Sesi selesai sebelum awal efektif. Hasil final menunggu verifikasi.
        </p>
        <p v-if="overnight" class="text-[13px] leading-5 text-muted-foreground">
            Sesi lintas tanggal · waktu mentah belum menjadi durasi final.
        </p>
        <Button
            variant="ghost"
            class="w-full justify-between px-0 text-sm"
            @click="detailsOpen = true"
            >Detail absensi<ChevronRight class="size-4" aria-hidden="true"
        /></Button>
    </section>
    <WorkEvidenceCard :session="session" />
    <AppSheet
        v-model:open="detailsOpen"
        title="Detail absensi"
        description="Bukti dan aturan pada sesi demo ini."
    >
        <div class="flex flex-col gap-5">
            <section
                v-for="entry in entries.filter((item) => item.at)"
                :key="entry.label"
                class="flex flex-col gap-2 border-b border-border pb-4"
            >
                <h3 class="text-sm font-medium">{{ entry.label }}</h3>
                <p class="num text-sm">{{ day(entry.at!) }} · {{ formatClock(entry.at) }} WIB</p>
                <template v-if="entry.location"
                    ><p class="text-[13px]">{{ entry.location.name }}</p>
                    <p class="num text-xs leading-5 text-muted-foreground">
                        {{ entry.location.latitude.toFixed(5) }},
                        {{ entry.location.longitude.toFixed(5) }} · akurasi ±{{
                            entry.location.accuracyMeters
                        }}
                        m
                    </p></template
                >
                <p class="text-xs text-muted-foreground">
                    {{
                        entry.location
                            ? 'Metode: simulasi lokasi'
                            : 'Snapshot contoh · rincian lokasi tidak tersedia'
                    }}
                </p>
            </section>
            <p v-if="session.attendance?.kind === 'business-trip'" class="text-sm leading-6">
                Sesi dalam Business Trip aktif. Waktu dan lokasi Clock IN fleksibel.
            </p>
            <dl v-else-if="session.attendance?.rules" class="detail-list">
                <div>
                    <dt>Jadwal sesi</dt>
                    <dd>
                        {{ day(session.attendance.rules.shiftStartsAt) }}<br />{{
                            formatClock(session.attendance.rules.shiftStartsAt)
                        }}
                    </dd>
                </div>
                <div>
                    <dt>Jendela normal</dt>
                    <dd>{{ session.attendance.rules.earlyWindowMinutes }} menit sebelum shift</dd>
                </div>
                <div>
                    <dt>Radius Clock IN</dt>
                    <dd>
                        {{ session.attendance.rules.geofence.radiusMeters }} m ·
                        {{ session.attendance.rules.geofence.name }}
                    </dd>
                </div>
            </dl>
            <section v-if="session.attendance?.reason" class="flex flex-col gap-2">
                <h3 class="text-sm font-medium">
                    Alasan Clock IN{{
                        session.attendance.clockInOutside ? ' · di luar radius' : ''
                    }}
                </h3>
                <p class="text-sm leading-6 whitespace-pre-wrap break-words">
                    {{ session.attendance.reason }}
                </p>
            </section>
            <section v-if="session.attendance?.clockOutReason" class="flex flex-col gap-2">
                <h3 class="text-sm font-medium">Alasan Clock OUT · di luar radius</h3>
                <p class="text-sm leading-6 break-words">{{ session.attendance.clockOutReason }}</p>
            </section>
            <p class="text-[13px] leading-6 text-muted-foreground">
                {{
                    session.review === 'pending'
                        ? 'Belum diverifikasi GA. Waktu asli tersimpan; durasi final dan jam dibayar belum ditetapkan.'
                        : 'Review tercatat pada data demo.'
                }}
            </p>
            <Button class="w-full" @click="detailsOpen = false">Tutup</Button>
        </div>
    </AppSheet>
</template>
