<script setup lang="ts">
import { computed, onMounted, onScopeDispose, ref } from 'vue';
import { useRouter } from 'vue-router';
import { CarFront, ChevronRight, LockKeyhole, LogOut, UserRound } from '@lucide/vue';
import { toast } from 'vue-sonner';
import UiMobileButton from '@/components/app/UiMobileButton.vue';
import UiMobilePasswordSheet from '@/components/app/UiMobilePasswordSheet.vue';
import UiMobileSheet from '@/components/app/UiMobileSheet.vue';
import UiMobileState from '@/components/app/UiMobileState.vue';
import { useAuthStore } from '@/stores/auth';
import { useUiMobileStore } from '@/stores/ui-mobile';
import { uiMobileDepartureOrigins, uiMobileDepartureUsers } from '@/mocks/ui-mobile-departure';
import type { UiMobileRole } from '@/lib/ui-mobile-storage';
import { apiMessage, http } from '@/services/http';
import type { AccountProfile, ApiResponse } from '@/types/api';

const props = defineProps<{ portal: UiMobileRole; live?: boolean }>();
const router = useRouter();
const auth = props.live ? useAuthStore() : null;
const preview = props.live ? null : useUiMobileStore();
const profile = computed(() => (props.live ? auth?.account : preview?.profiles[props.portal]));
const assignments = ref<AccountProfile | null>(null);
const assignmentState = ref<'loading' | 'ready' | 'error'>(props.live ? 'loading' : 'ready');
const assignmentError = ref('');
let request: AbortController | null = null;
const assignment = computed(() => {
    if (preview) {
        const vehicle = preview.vehicle;
        const originId = uiMobileDepartureUsers.find(
            (user) => user.id === profile.value?.id,
        )?.originId;
        const origin = uiMobileDepartureOrigins.find((item) => item.id === originId);
        return props.portal === 'driver'
            ? { name: `${vehicle.brand} ${vehicle.model}`, vehicle: vehicle.plateNumber }
            : {
                  name: preview.profiles.driver.name,
                  vehicle: `${vehicle.model} · ${vehicle.plateNumber}`,
                  origin: origin?.label,
              };
    }
    if (props.portal === 'driver') {
        const driver = assignments.value?.driver;
        if (!driver) return null;
        const vehicle = driver.default_vehicle;
        return {
            name: vehicle ? `${vehicle.brand} ${vehicle.model}` : 'Belum diatur',
            vehicle: vehicle?.plate_number,
        };
    }
    const passenger = assignments.value?.passenger;
    if (!passenger) return null;
    const driver = passenger.default_driver;
    const vehicle = driver?.default_vehicle;
    return {
        name: driver?.name ?? 'Belum diatur',
        vehicle: vehicle ? `${vehicle.model} · ${vehicle.plate_number}` : undefined,
        origin: passenger.mess?.name ?? passenger.origin_type,
    };
});
const initials = computed(() =>
    profile.value?.name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((word) => word[0])
        .join(''),
);
const passwordOpen = ref(false);
const exitOpen = ref(false);
const exiting = ref(false);

async function loadAssignment(): Promise<void> {
    request?.abort();
    const current = new AbortController();
    request = current;
    assignmentState.value = 'loading';
    assignmentError.value = '';
    try {
        const { data } = await http.get<ApiResponse<AccountProfile>>('/auth/profile', {
            signal: current.signal,
        });
        if (current.signal.aborted) return;
        assignments.value = data.data;
        assignmentState.value = 'ready';
    } catch (reason) {
        if (current.signal.aborted) return;
        assignmentError.value = apiMessage(reason);
        assignmentState.value = 'error';
    }
}
onMounted(() => {
    if (props.live) void loadAssignment();
});
onScopeDispose(() => request?.abort());

async function signOut(): Promise<void> {
    if (!exitOpen.value || exiting.value) return;
    exiting.value = true;
    try {
        if (auth) {
            await auth.signOut();
            await router.replace({ name: 'login' });
        } else {
            if (await router.replace({ name: 'ui-mobile-entry' })) {
                toast.error('Belum bisa keluar. Coba lagi.');
                return;
            }
            preview?.clearPortal();
            toast('Anda sudah keluar.', { id: 'ui-mobile-sign-out' });
        }
        exitOpen.value = false;
    } catch (reason) {
        toast.error(auth ? apiMessage(reason) : 'Belum bisa keluar. Coba lagi.', {
            id: 'ui-mobile-sign-out',
        });
    } finally {
        exiting.value = false;
    }
}
</script>

<template>
    <section
        class="ui-mobile-standard ui-mobile-account-page"
        aria-labelledby="ui-mobile-account-title"
    >
        <h1 id="ui-mobile-account-title" class="ui-mobile-sr-only">Akun</h1>

        <div v-if="profile" class="ui-mobile-account-identity">
            <span class="ui-mobile-profile-mark" aria-hidden="true">{{ initials }}</span>
            <div>
                <h2>{{ profile.name }}</h2>
                <p>
                    {{ portal === 'driver' ? 'Driver' : 'User' }} <span aria-hidden="true">·</span>
                    {{ profile.nik }}
                </p>
            </div>
        </div>

        <UiMobileState
            v-if="assignmentState !== 'ready'"
            :state="assignmentState"
            :description="assignmentError"
            @retry="loadAssignment"
        />
        <UiMobileState v-else-if="!assignment" state="empty" title="Profil layanan belum diatur" />
        <section
            v-else
            class="ui-mobile-panel ui-mobile-account-vehicle"
            aria-labelledby="ui-mobile-account-assignment-title"
        >
            <span class="ui-mobile-phase-icon">
                <CarFront v-if="portal === 'driver'" :size="21" aria-hidden="true" />
                <UserRound v-else :size="21" aria-hidden="true" />
            </span>
            <div>
                <h2 id="ui-mobile-account-assignment-title">
                    {{ portal === 'driver' ? 'Kendaraan default' : 'Driver default' }}
                </h2>
                <p>{{ assignment.name }}</p>
                <span v-if="assignment.vehicle">{{ assignment.vehicle }}</span>
                <span v-if="assignment.origin">Kelompok {{ assignment.origin }}</span>
            </div>
        </section>

        <div class="ui-mobile-account-actions" role="group" aria-label="Pengaturan akun">
            <UiMobileButton
                variant="quiet"
                class="ui-mobile-account-action"
                aria-haspopup="dialog"
                :aria-expanded="passwordOpen"
                @click="passwordOpen = true"
            >
                <LockKeyhole :size="19" aria-hidden="true" />
                <span>Ganti kata sandi</span>
                <ChevronRight :size="18" aria-hidden="true" />
            </UiMobileButton>
            <UiMobileButton
                variant="quiet"
                class="ui-mobile-account-action ui-mobile-account-exit"
                aria-haspopup="dialog"
                :aria-expanded="exitOpen"
                @click="exitOpen = true"
            >
                <LogOut :size="19" aria-hidden="true" />
                <span>Keluar</span>
                <ChevronRight :size="18" aria-hidden="true" />
            </UiMobileButton>
        </div>
    </section>

    <UiMobilePasswordSheet v-model:open="passwordOpen" :role="portal" :live="live" />
    <UiMobileSheet
        v-model:open="exitOpen"
        title="Keluar dari akun?"
        description="Kembali ke halaman masuk."
    >
        <div class="ui-mobile-account-confirm">
            <UiMobileButton variant="danger" :loading="exiting" @click="signOut"
                >Keluar</UiMobileButton
            >
            <UiMobileButton variant="quiet" :disabled="exiting" @click="exitOpen = false"
                >Batal</UiMobileButton
            >
        </div>
    </UiMobileSheet>
</template>
