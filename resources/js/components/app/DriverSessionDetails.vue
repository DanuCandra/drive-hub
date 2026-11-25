<script setup lang="ts">
import PortalSessionSummary from './PortalSessionSummary.vue';
import { prototypeAccounts } from '@/mocks/prototype';
import { formatPrototypeTime } from '@/lib/prototype-format';
import type { WorkSession } from '@/types/prototype';
defineProps<{ session: WorkSession }>();
</script>
<template>
    <PortalSessionSummary :session="session" />
    <details class="portal-demo-details">
        <summary>Bukti konfirmasi</summary>
        <div class="portal-stack">
            <p v-if="!session.confirmations.length" class="ds-section-note">
                Belum ada konfirmasi.
            </p>
            <div v-for="event in session.confirmations" :key="event.id" class="portal-evidence">
                <strong>{{
                    event.type === 'BOARDED' ? 'Naik · Berangkat' : 'Turun · Pulang'
                }}</strong>
                <span>{{ prototypeAccounts.find((a) => a.id === event.actorId)?.name }}</span>
                <small>{{ formatPrototypeTime(event.confirmedAt) }}</small>
            </div>
        </div>
    </details>
    <section v-if="session.notes.length" class="portal-section portal-stack">
        <h2>Catatan absensi</h2>
        <div v-for="(note, index) in session.notes" :key="index" class="portal-evidence">
            <strong>{{
                note.phase === 'departure'
                    ? 'Berangkat'
                    : note.phase === 'return'
                      ? 'Pulang'
                      : 'Umum'
            }}</strong>
            <p>{{ note.text }}</p>
            <small>{{ formatPrototypeTime(note.at) }}</small>
        </div>
    </section>
    <details v-if="session.revisions.length || session.reviews.length" class="portal-demo-details">
        <summary>Riwayat peninjauan</summary>
        <div class="portal-stack">
            <div v-for="revision in session.revisions" :key="revision.id" class="portal-evidence">
                <strong>{{
                    prototypeAccounts.find((a) => a.id === revision.actorId)?.name
                }}</strong>
                <p>{{ revision.reason }}</p>
                <small
                    >Masuk {{ formatPrototypeTime(revision.before.startAt) }} →
                    {{ formatPrototypeTime(revision.after.startAt) }}<br />Pulang
                    {{ formatPrototypeTime(revision.before.endAt) }} →
                    {{ formatPrototypeTime(revision.after.endAt) }}<br />{{
                        formatPrototypeTime(revision.at)
                    }}</small
                >
            </div>
            <div v-for="(review, index) in session.reviews" :key="index" class="portal-evidence">
                <strong
                    >{{ review.action === 'verified' ? 'Diverifikasi' : 'Dibuka kembali' }} ·
                    {{ prototypeAccounts.find((a) => a.id === review.actorId)?.name }}</strong
                >
                <p>{{ review.reason }}</p>
                <small>{{ formatPrototypeTime(review.at) }}</small>
            </div>
        </div>
    </details>
</template>
