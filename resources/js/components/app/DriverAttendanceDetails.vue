<script setup lang="ts">
import { computed } from 'vue';
import DesignSystemBadge from './DesignSystemBadge.vue';
import { formatAttendanceTime, formatAttendanceDuration } from '@/lib/driver-attendance';
import type { AttendanceSession, ServicePhase } from '@/types/attendance';
const props = defineProps<{
    session: AttendanceSession;
    phase?: ServicePhase;
    compact?: boolean;
}>();
const services = computed(() =>
    props.session.services.filter((s) => !props.phase || s.phase === props.phase),
);
const time = (value: string | null) => formatAttendanceTime(value, props.session.service_date);
</script>
<template>
    <section class="driver-work-panel portal-stack">
        <div v-for="service in services" :key="service.id" class="portal-stack">
            <div class="portal-section-heading">
                <h2 class="driver-api-section-title">
                    {{ service.phase === 'departure' ? 'Berangkat' : 'Pulang' }}
                </h2>
                <DesignSystemBadge :tone="service.confirmation ? 'success' : 'pending'">{{
                    service.confirmation ? 'Tercatat' : 'Menunggu User'
                }}</DesignSystemBadge>
            </div>
            <p class="portal-phase-user">{{ service.passenger.name }}</p>
            <dl class="portal-recognized">
                <div>
                    <dt>Kendaraan</dt>
                    <dd>{{ service.vehicle.plate_number }}</dd>
                </div>
                <div>
                    <dt>{{ service.phase === 'departure' ? 'Asal kendaraan' : 'Tujuan akhir' }}</dt>
                    <dd>{{ service.origin_type ?? service.destination_type }}</dd>
                </div>
                <div v-if="service.phase === 'departure'">
                    <dt>Jemput</dt>
                    <dd>{{ time(service.standard.pickup_at) }}</dd>
                </div>
                <div>
                    <dt>{{ service.phase === 'departure' ? 'User naik' : 'User turun' }}</dt>
                    <dd>{{ time(service.confirmation?.confirmed_at ?? null) }}</dd>
                </div>
            </dl>
        </div>
        <template v-if="!phase || compact">
            <div class="portal-divider" aria-hidden="true" />
            <h2 class="driver-api-section-title">Waktu Kerja</h2>
            <dl class="portal-recognized">
                <div>
                    <dt>Masuk</dt>
                    <dd>{{ time(session.recognized.start_at) }}</dd>
                </div>
                <div>
                    <dt>Pulang</dt>
                    <dd>{{ time(session.recognized.end_at) }}</dd>
                </div>
                <div>
                    <dt>Durasi</dt>
                    <dd>{{ formatAttendanceDuration(session.recognized.duration_seconds) }}</dd>
                </div>
            </dl>
            <DesignSystemBadge v-if="session.review_status === 'verified'" tone="success"
                >Diverifikasi</DesignSystemBadge
            >
            <DesignSystemBadge v-else-if="session.review_status === 'needs_review'" tone="review"
                >Perlu pemeriksaan</DesignSystemBadge
            >
        </template>
        <details
            v-if="
                !compact &&
                (session.notes.length || session.revisions.length || session.reviews.length)
            "
            class="driver-api-disclosure"
        >
            <summary>Catatan dan perubahan</summary>
            <div class="portal-stack">
                <div
                    v-for="note in session.notes.filter(
                        (n) => !phase || n.phase === phase || n.phase === 'general',
                    )"
                    :key="'note-' + note.id"
                    class="portal-evidence"
                >
                    <strong>{{
                        note.phase === 'departure'
                            ? 'Berangkat'
                            : note.phase === 'return'
                              ? 'Pulang'
                              : 'Catatan'
                    }}</strong>
                    <p class="driver-api-preserve-lines">{{ note.body }}</p>
                    <small>{{ time(note.created_at) }}</small>
                </div>
                <div
                    v-for="revision in session.revisions"
                    :key="'revision-' + revision.id"
                    class="portal-evidence"
                >
                    <strong>Penyesuaian waktu</strong>
                    <p class="driver-api-preserve-lines">{{ revision.reason }}</p>
                    <dl class="portal-recognized">
                        <div>
                            <dt>Masuk</dt>
                            <dd>
                                {{ time(revision.before.start_at) }} →
                                {{ time(revision.after.start_at) }}
                            </dd>
                        </div>
                        <div>
                            <dt>Pulang</dt>
                            <dd>
                                {{ time(revision.before.end_at) }} →
                                {{ time(revision.after.end_at) }}
                            </dd>
                        </div>
                    </dl>
                    <small>{{ time(revision.revised_at) }}</small>
                </div>
                <div
                    v-for="review in session.reviews"
                    :key="'review-' + review.id"
                    class="portal-evidence"
                >
                    <strong>{{
                        review.action === 'verified'
                            ? 'Diverifikasi'
                            : review.action === 'reopened'
                              ? 'Dibuka kembali'
                              : review.action === 'exceptional_start_authorized'
                                ? 'Masuk disahkan'
                                : 'Catatan petugas'
                    }}</strong>
                    <p class="driver-api-preserve-lines">{{ review.reason }}</p>
                    <small>{{ time(review.reviewed_at) }}</small>
                </div>
            </div>
        </details>
        <details v-if="!compact && session.revisions.length" class="driver-api-disclosure">
            <summary>Hasil otomatis</summary>
            <dl class="portal-recognized">
                <div>
                    <dt>Masuk</dt>
                    <dd>{{ time(session.calculated.start_at) }}</dd>
                </div>
                <div>
                    <dt>Pulang</dt>
                    <dd>{{ time(session.calculated.end_at) }}</dd>
                </div>
                <div>
                    <dt>Durasi</dt>
                    <dd>{{ formatAttendanceDuration(session.calculated.duration_seconds) }}</dd>
                </div>
            </dl>
        </details>
    </section>
</template>
