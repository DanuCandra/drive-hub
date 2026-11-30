<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import PortalRequestState from './PortalRequestState.vue';
import { http, apiMessage } from '@/services/http';
import type { AccountProfile, ApiResponse } from '@/types/api';
import '../../../css/driver-attendance.css';

const profile = ref<AccountProfile | null>(null);
const status = ref<'idle' | 'loading' | 'ready' | 'error'>('idle');
const error = ref('');
let controller: AbortController | null = null;

async function load(): Promise<void> {
    if (status.value === 'loading') return;
    status.value = 'loading';
    error.value = '';
    const request = new AbortController();
    controller = request;
    try {
        const response = await http.get<ApiResponse<AccountProfile>>('/auth/profile', {
            signal: request.signal,
        });
        if (request.signal.aborted) return;
        profile.value = response.data.data;
        status.value = 'ready';
    } catch (reason) {
        if (request.signal.aborted) return;
        error.value = apiMessage(reason);
        status.value = 'error';
    }
}

onMounted(() => void load());
onBeforeUnmount(() => controller?.abort());
</script>
<template>
    <PortalRequestState v-if="['idle', 'loading'].includes(status)" mode="loading" />
    <PortalRequestState
        v-else-if="status === 'error'"
        mode="error"
        :message="error"
        @retry="load"
    />
    <PortalRequestState
        v-else-if="!profile?.driver && !profile?.passenger"
        mode="empty"
        title="Layanan belum diatur"
    />
    <section v-else class="driver-work-panel">
        <h2 class="driver-api-section-title">Default layanan</h2>
        <dl v-if="profile?.driver" class="auth-details">
            <div>
                <dt>Kendaraan</dt>
                <dd>{{ profile.driver.default_vehicle?.plate_number ?? 'Belum diatur' }}</dd>
            </div>
            <div>
                <dt>User</dt>
                <dd>
                    {{
                        profile.driver.default_passengers
                            .map((passenger) => passenger.name)
                            .join(', ') || 'Belum diatur'
                    }}
                </dd>
            </div>
        </dl>
        <dl v-else-if="profile?.passenger" class="auth-details">
            <div>
                <dt>Driver</dt>
                <dd>{{ profile.passenger.default_driver?.name ?? 'Belum diatur' }}</dd>
            </div>
            <div>
                <dt>Kendaraan</dt>
                <dd>
                    {{
                        profile.passenger.default_driver?.default_vehicle?.plate_number ??
                        'Belum diatur'
                    }}
                </dd>
            </div>
            <div>
                <dt>Kelompok</dt>
                <dd>{{ profile.passenger.origin_type }}</dd>
            </div>
            <div v-if="profile.passenger.origin_type === 'MESS'">
                <dt>MESS</dt>
                <dd>{{ profile.passenger.mess?.name ?? 'Belum diatur' }}</dd>
            </div>
        </dl>
    </section>
</template>
