<script setup lang="ts">
import { computed } from 'vue';
import { CarFront } from '@lucide/vue';
import DesignSystemBadge from './DesignSystemBadge.vue';
import { calculateSessionWorkTimes, plannedDepartureAt, recognizedTimes } from '@/lib/prototype';
import { prototypeAccounts, prototypeVehicles } from '@/mocks/prototype';
import { formatPrototypeTime, formatPrototypeDuration } from '@/lib/prototype-format';
import type { WorkSession } from '@/types/prototype';
const props = defineProps<{ session: WorkSession }>();
const auto = computed(() => calculateSessionWorkTimes(props.session));
const recognized = computed(() => recognizedTimes(props.session));
const user = computed(() => prototypeAccounts.find((a) => a.id === props.session.userId));
const returnSelection = computed(() => props.session.returnSelections.at(-1));
const returnUser = computed(() =>
    prototypeAccounts.find((a) => a.id === returnSelection.value?.userId),
);
const vehicle = computed(() => prototypeVehicles.find((v) => v.id === props.session.vehicleId));
const driver = computed(() => prototypeAccounts.find((a) => a.id === props.session.driverId));
</script>

<template>
    <section class="ds-service-panel portal-session" aria-label="Ringkasan sesi">
        <div class="ds-person-row">
            <CarFront class="ds-person-icon" aria-hidden="true" />
            <h2 class="ds-user-name">{{ session.origin }} · {{ vehicle?.plate }}</h2>
        </div>
        <p class="ds-vehicle-note">{{ vehicle?.name }}</p>
        <p class="portal-session-meta">{{ driver?.name }} · {{ session.serviceDate }}</p>
        <div class="ds-phase">
            <h3>Berangkat</h3>
            <p class="portal-phase-user">{{ user?.name }}</p>
            <dl class="portal-recognized">
                <div>
                    <dt>Jadwal jemput</dt>
                    <dd>
                        {{ formatPrototypeTime(session.standard.pickupAt, session.serviceDate) }}
                        WIB
                    </dd>
                </div>
                <div>
                    <dt>Berangkat dari {{ session.origin }}</dt>
                    <dd>
                        {{
                            formatPrototypeTime(
                                plannedDepartureAt(session.origin, session.standard),
                                session.serviceDate,
                            )
                        }}
                        WIB
                    </dd>
                </div>
                <div>
                    <dt>User naik</dt>
                    <dd>
                        {{
                            formatPrototypeTime(
                                session.confirmations.find((e) => e.type === 'BOARDED')
                                    ?.confirmedAt ?? null,
                                session.serviceDate,
                            )
                        }}
                    </dd>
                </div>
            </dl>
            <p v-if="session.revisions.length" class="portal-automatic">
                <span>Masuk otomatis</span
                ><strong>{{ formatPrototypeTime(auto.startAt, session.serviceDate) }}</strong>
            </p>
            <DesignSystemBadge v-if="!auto.startAt">Menunggu konfirmasi User</DesignSystemBadge>
        </div>
        <div class="ds-phase">
            <h3>Pulang</h3>
            <p class="portal-phase-user">{{ returnUser?.name ?? 'Belum dipilih' }}</p>
            <template v-if="returnSelection">
                <dl class="portal-recognized">
                    <div>
                        <dt>Tujuan akhir</dt>
                        <dd>{{ returnSelection.destination ?? session.origin }}</dd>
                    </div>
                    <div>
                        <dt>User turun</dt>
                        <dd>
                            {{
                                formatPrototypeTime(
                                    session.confirmations.find((e) => e.type === 'DROPPED_OFF')
                                        ?.confirmedAt ?? null,
                                    session.serviceDate,
                                )
                            }}
                        </dd>
                    </div>
                    <div v-if="(returnSelection.destination ?? session.origin) === 'AST'">
                        <dt>Standar kembali AST</dt>
                        <dd>{{ returnSelection.standard.returnMinutes }} menit</dd>
                    </div>
                </dl>
                <p v-if="session.revisions.length" class="portal-automatic">
                    <span>Pulang otomatis</span
                    ><strong>{{ formatPrototypeTime(auto.endAt, session.serviceDate) }}</strong>
                </p>
                <DesignSystemBadge v-if="!auto.endAt">Menunggu User turun</DesignSystemBadge>
            </template>
        </div>
        <div class="ds-phase">
            <h3>Waktu Kerja</h3>
            <dl class="portal-recognized">
                <div>
                    <dt>Masuk</dt>
                    <dd>{{ formatPrototypeTime(recognized.startAt, session.serviceDate) }}</dd>
                </div>
                <div>
                    <dt>Pulang</dt>
                    <dd>{{ formatPrototypeTime(recognized.endAt, session.serviceDate) }}</dd>
                </div>
                <div>
                    <dt>Durasi</dt>
                    <dd>{{ formatPrototypeDuration(recognized.durationMinutes) }}</dd>
                </div>
            </dl>
        </div>
    </section>
</template>
