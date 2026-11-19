<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ArrowRight, Clock3, MapPin } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import PageHeader from '@/components/app/PageHeader.vue';
import OverviewContent from '@/components/app/OverviewContent.vue';
import WorkSessionCard from '@/components/app/WorkSessionCard.vue';
import AppSheet from '@/components/app/AppSheet.vue';
import { useDriverOverview } from '@/composables/useDriverOverview';
import { assessClockIn, distanceMeters, insideAttendanceArea } from '@/lib/attendance';
import { formatClock, formatDemoDate } from '@/lib/driver-overview';
import { demoAttendanceRules, locationFor } from '@/mocks/attendance-demo';
import { isBusinessTripActive } from '@/lib/business-trip';

const { portal, summary, retry } = useDriverOverview();
const open = ref(false);
const reason = ref('');
const error = ref('');
const success = ref('');
const businessActive = computed(
    () =>
        portal.overview &&
        isBusinessTripActive(
            portal.overview.businessTrip,
            portal.overview.driver.id,
            portal.overview.asOf,
        ),
);
const canClockIn = computed(
    () =>
        !portal.overview?.workSession ||
        (!!portal.overview.workSession.clockOutAt && businessActive.value),
);
const rules = computed(() =>
    portal.overview
        ? canClockIn.value
            ? demoAttendanceRules(portal.overview)
            : (portal.overview.workSession?.attendance?.rules ??
              demoAttendanceRules(portal.overview))
        : null,
);
const location = computed(() => locationFor(portal.locationId, portal.overview ?? undefined));
const isClosed = computed(() => !!portal.overview?.workSession?.clockOutAt);
const action = computed(() => (canClockIn.value ? 'Clock IN' : 'Clock OUT'));
const assessment = computed(() => {
    if (!portal.overview || !rules.value || !canClockIn.value) return null;
    try {
        return {
            ...assessClockIn(
                portal.overview.asOf,
                rules.value,
                location.value,
                businessActive.value ? portal.overview.businessTrip : null,
            ),
            error: '',
        };
    } catch (cause) {
        return {
            kind: null,
            effectiveStartAt: null,
            error: cause instanceof Error ? cause.message : 'Lokasi belum tersedia.',
        };
    }
});
const contextError = computed(() => {
    if (!location.value) return 'Lokasi simulasi belum tersedia. Atur lokasi melalui Demo.';
    if (canClockIn.value) return assessment.value?.error ?? '';
    if (summary.value?.currentTrip) return 'Clock OUT saat Trip belum selesai belum disimulasikan.';
    return '';
});
const distance = computed(() =>
    location.value && rules.value
        ? Math.round(distanceMeters(location.value, rules.value.geofence))
        : null,
);
const inside = computed(
    () => location.value && rules.value && insideAttendanceArea(location.value, rules.value),
);
const needsReason = computed(() => !inside.value || assessment.value?.kind === 'early-exception');
const futureEffective = computed(
    () =>
        portal.overview?.workSession?.effectiveStartAt &&
        Date.parse(portal.overview.workSession.effectiveStartAt) > Date.parse(portal.overview.asOf),
);
const status = computed(() =>
    isClosed.value && canClockIn.value
        ? 'Mulai sesi kerja berikutnya'
        : isClosed.value
          ? 'Sesi kerja selesai'
          : portal.overview?.workSession
            ? 'Sesi kerja aktif'
            : 'Mulai sesi kerja',
);
const nextTimeNote = computed(() =>
    futureEffective.value
        ? `Durasi efektif mulai ${formatClock(portal.overview!.workSession!.effectiveStartAt)}.`
        : 'Ubah waktu contoh melalui Demo untuk melanjutkan simulasi.',
);

watch(
    () => portal.overview?.scenarioId,
    () => {
        success.value = '';
    },
);
watch(open, (value) => {
    if (value) {
        reason.value = '';
        error.value = '';
    }
});
watch(
    () => portal.overview?.workSession?.id,
    (id) => {
        if (!id) success.value = '';
    },
);

async function submit(): Promise<void> {
    error.value = '';
    const recordedAction = action.value;
    try {
        const recorded = await portal.recordAttendance(
            canClockIn.value ? 'clock-in' : 'clock-out',
            reason.value,
        );
        if (!recorded) return;
        success.value = `${recordedAction} tercatat pada data demo.`;
        open.value = false;
    } catch (cause) {
        error.value =
            cause instanceof Error && cause.name === 'Error'
                ? cause.message
                : 'Absensi belum dapat dicatat. Coba lagi.';
        if (assessment.value?.kind === 'early-exception' && !reason.value.trim())
            document.getElementById('early-attendance-reason')?.focus();
    }
}
</script>

<template>
    <div class="flex flex-col gap-6">
        <PageHeader
            title="Absensi"
            :subtitle="portal.overview ? formatDemoDate(portal.overview.asOf) : 'Sesi kerja Anda'"
        />
        <OverviewContent :state="portal.state" @retry="retry">
            <template v-if="portal.overview && rules">
                <p
                    v-if="success"
                    role="status"
                    class="rounded-lg bg-secondary px-4 py-3 text-sm leading-6"
                >
                    {{ success }}
                </p>
                <section class="panel flex flex-col gap-5" aria-labelledby="attendance-heading">
                    <div class="flex items-center justify-between gap-3">
                        <h2 id="attendance-heading" class="text-sm font-medium">{{ status }}</h2>
                        <span class="text-xs text-muted-foreground">Demo</span>
                    </div>
                    <div>
                        <p
                            class="num text-[36px] leading-10 tracking-tight"
                            id="attendance-current-time"
                        >
                            {{ formatClock(portal.overview.asOf) }}
                        </p>
                        <p class="mt-2 text-[13px] text-muted-foreground">
                            {{ formatDemoDate(portal.overview.asOf) }} · WIB
                        </p>
                    </div>
                    <div class="assignment-slip border-y border-border py-4">
                        <div class="flex flex-col gap-1.5">
                            <span class="text-[13px] text-muted-foreground">{{
                                businessActive ? 'Mode kerja' : portal.overview.driver.shift.name
                            }}</span><span class="num text-lg">{{
                                businessActive ? 'Dinas' : portal.overview.driver.shift.startsAt
                            }}</span>
                        </div>
                        <div class="flex flex-col items-end gap-1.5 border-l border-border pl-4">
                            <span class="text-[13px] text-muted-foreground">{{
                                businessActive ? 'Penugasan' : 'Lokasi absensi'
                            }}</span><span class="text-sm font-medium">{{
                                businessActive
                                    ? portal.overview.businessTrip?.title
                                    : rules.geofence.name
                            }}</span>
                        </div>
                    </div>
                    <div
                        v-if="!isClosed || canClockIn"
                        class="flex items-start gap-2.5 text-[13px] leading-5"
                    >
                        <MapPin class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                        <div>
                            <p class="font-medium">
                                {{ location?.name ?? 'Lokasi belum tersedia' }}
                            </p>
                            <p class="mt-1 text-muted-foreground">
                                {{
                                    businessActive
                                        ? 'Dinas aktif · waktu dan lokasi fleksibel.'
                                        : distance !== null
                                          ? `${distance} m dari titik absensi · radius ${rules.geofence.radiusMeters} m`
                                          : 'Pilih lokasi contoh melalui Demo.'
                                }}
                            </p>
                            <p v-if="location && !inside" class="mt-1 text-muted-foreground">
                                Di luar radius · alasan wajib untuk Clock IN/OUT.
                            </p>
                        </div>
                    </div>
                    <Button
                        v-if="!isClosed || canClockIn"
                        id="attendance-action"
                        class="w-full justify-between"
                        :disabled="portal.saving || !!summary?.currentTrip"
                        :aria-describedby="
                            summary?.currentTrip ? 'attendance-trip-limit' : 'attendance-demo-note'
                        "
                        @click="open = true"
                        ><span class="flex items-center gap-2"
                            ><Clock3 class="size-4" aria-hidden="true" />{{ action }}</span
                        ><ArrowRight class="size-4" aria-hidden="true"
                    /></Button>
                    <p class="text-xs leading-5 text-muted-foreground">
                        Area terdaftar:
                        {{
                            [rules.geofence, ...(rules.additionalGeofences ?? [])]
                                .map((area) => area.name)
                                .join(' · ')
                        }}
                    </p>
                    <p
                        v-if="summary?.currentTrip && !isClosed"
                        id="attendance-trip-limit"
                        class="text-[13px] leading-5 text-muted-foreground"
                    >
                        Clock OUT saat Trip belum selesai belum disimulasikan.
                    </p>
                    <p
                        id="attendance-demo-note"
                        class="text-[13px] leading-5 text-muted-foreground"
                    >
                        {{
                            isClosed && !canClockIn
                                ? 'Sesi tersimpan. Mulai kasus baru dari Demo untuk mengulang.'
                                : nextTimeNote
                        }}
                    </p>
                </section>
                <WorkSessionCard
                    v-if="portal.overview.workSession"
                    :session="portal.overview.workSession"
                    :as-of="portal.overview.asOf"
                />
                <section v-else class="flex flex-col gap-3" aria-label="Ketentuan Clock IN">
                    <p v-if="businessActive" class="text-[13px] leading-6 text-muted-foreground">
                        Business Trip aktif memakai sesi kerja terpisah. Clock IN dapat dilakukan
                        kapan pun dan dari mana pun.
                    </p>
                    <p v-else class="text-[13px] leading-6 text-muted-foreground">
                        Clock IN normal mulai
                        {{
                            formatClock(
                                new Date(
                                    Date.parse(rules.shiftStartsAt) -
                                        rules.earlyWindowMinutes * 60_000,
                                ).toISOString(),
                            )
                        }}
                        di dalam area {{ rules.geofence.name }}. Lebih awal memerlukan alasan.
                    </p>
                </section>
            </template>
        </OverviewContent>
    </div>
    <AppSheet
        v-model:open="open"
        :title="`Konfirmasi ${action}`"
        :description="
            portal.overview
                ? `${formatDemoDate(portal.overview.asOf)} · ${formatClock(portal.overview.asOf)} WIB`
                : 'Absensi simulasi'
        "
    >
        <form v-if="portal.overview" class="flex flex-col gap-5" @submit.prevent="submit">
            <dl class="detail-list">
                <div>
                    <dt>Lokasi simulasi</dt>
                    <dd>{{ location?.name ?? 'Tidak tersedia' }}</dd>
                </div>
                <div v-if="canClockIn">
                    <dt>Awal efektif</dt>
                    <dd>
                        {{
                            assessment?.kind === 'early-exception'
                                ? 'Menunggu review'
                                : formatClock(assessment?.effectiveStartAt ?? null)
                        }}
                    </dd>
                </div>
            </dl>
            <template v-if="needsReason">
                <div class="flex flex-col gap-2">
                    <Label for="early-attendance-reason">{{
                        !inside ? 'Alasan absensi di luar radius' : 'Alasan masuk lebih awal'
                    }}</Label><textarea
                        id="early-attendance-reason"
                        v-model="reason"
                        maxlength="500"
                        rows="3"
                        class="min-h-24 w-full rounded-md border border-input bg-background px-3 py-3 text-base leading-6"
                        :aria-invalid="!!error"
                        :aria-describedby="error ? 'attendance-submit-error' : 'early-review-note'"
                        placeholder="Jelaskan keperluan atau kondisi di lokasi ini"
                    />
                </div>
                <p id="early-review-note" class="text-[13px] leading-6 text-muted-foreground">
                    Waktu, lokasi dan alasan tersimpan untuk peninjauan GA. Anda dapat melanjutkan
                    pekerjaan.
                </p>
            </template>
            <p v-if="contextError" role="alert" class="text-sm leading-6 text-destructive">
                {{ contextError }}
            </p>
            <p
                v-if="error"
                id="attendance-submit-error"
                role="alert"
                class="text-sm leading-6 text-destructive"
            >
                {{ error }}
            </p>
            <Button
                id="confirm-attendance"
                type="submit"
                :disabled="portal.saving || !!contextError"
                >{{ portal.saving ? 'Mencatat…' : `Konfirmasi ${action}` }}</Button
            >
            <p class="text-center text-xs leading-5 text-muted-foreground">
                Data simulasi · GPS perangkat tidak digunakan
            </p>
        </form>
    </AppSheet>
</template>
