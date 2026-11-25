import { canChooseReturn } from '@/lib/driver-portal';
import { presentationPreset } from '@/mocks/prototype-presets';
import { confirmUserService } from '@/lib/user-portal';
import { computed, ref } from 'vue';
import { defineStore } from 'pinia';
import {
    prototypeAccounts,
    prototypeDriverDefaults,
    prototypeStandards,
    prototypeVehicles,
} from '@/mocks/prototype';
import {
    addChronology,
    confirmService,
    createWorkSession,
    demoTimestamp,
    jakartaDate,
    reviseWorkTimes,
    reviewSession,
    selectReturnService,
    createScheduleRequest,
    cancelScheduleRequest,
    validTimestamp,
} from '@/lib/prototype';
import { mockDelay, PROTOTYPE_ACCOUNT_KEY, prototypeRepository } from '@/services/prototype';
import type {
    Confirmation,
    Origin,
    PrototypeAccount,
    PrototypeData,
    WorkSession,
    WorkTimes,
    SessionNote,
    ScheduleChangeRequest,
} from '@/types/prototype';

export const usePrototypeStore = defineStore('prototype-v5', () => {
    const account = ref<PrototypeAccount | null>(null);
    try {
        account.value =
            prototypeAccounts.find((a) => a.id === sessionStorage.getItem(PROTOTYPE_ACCOUNT_KEY)) ??
            null;
    } catch {
        /* Login will explain a storage failure on the next action. */
    }
    const data = ref<PrototypeData>({ version: 5, sessions: [] });
    const status = ref<'idle' | 'loading' | 'ready' | 'error'>('idle');
    const error = ref('');
    const busy = ref(false);
    const failNext = ref(false);
    const visibleSessions = computed(() =>
        data.value.sessions.filter((s) =>
            account.value?.role === 'driver'
                ? s.driverId === account.value.id
                : account.value?.role === 'user'
                  ? s.userId === account.value.id ||
                    s.returnSelections.at(-1)?.userId === account.value.id
                  : !!account.value,
        ),
    );
    const today = ref(jakartaDate());
    async function load(): Promise<void> {
        if (busy.value || status.value === 'loading') return;
        status.value = 'loading';
        busy.value = true;
        error.value = '';
        today.value = jakartaDate();
        try {
            data.value = prototypeRepository.read();
            await mockDelay(900);
            if (failNext.value) {
                failNext.value = false;
                throw new Error('Gagal memuat. Coba lagi.');
            }
            status.value = 'ready';
        } catch {
            status.value = 'error';
            error.value = 'Data belum dapat dibaca. Coba lagi; data tersimpan tidak dihapus.';
        } finally {
            busy.value = false;
        }
    }
    async function signIn(login: string, password: string): Promise<void> {
        await mockDelay();
        const next = prototypeAccounts.find((a) => a.login === login.trim().toUpperCase());
        if (!next || password !== 'drivehub')
            throw new Error('ID akun atau kata sandi belum sesuai.');
        try {
            sessionStorage.setItem(PROTOTYPE_ACCOUNT_KEY, next.id);
        } catch {
            throw new Error('Penyimpanan browser tidak tersedia. Izinkan penyimpanan.');
        }
        account.value = next;
        status.value = 'idle';
        data.value = { version: 5, sessions: [] };
    }
    function signOut(): void {
        try {
            sessionStorage.removeItem(PROTOTYPE_ACCOUNT_KEY);
        } catch {
            throw new Error('Belum dapat keluar. Coba lagi.');
        }
        account.value = null;
        data.value = { version: 5, sessions: [] };
        status.value = 'idle';
    }
    async function transact(
        change: (sessions: WorkSession[], actor: PrototypeAccount) => WorkSession[],
        changeRequests?: (
            requests: ScheduleChangeRequest[],
            actor: PrototypeAccount,
        ) => ScheduleChangeRequest[],
    ): Promise<void> {
        if (busy.value) throw new Error('Aksi sebelumnya masih diproses.');
        if (!account.value || status.value !== 'ready')
            throw new Error('Muat data dan masuk terlebih dahulu.');
        busy.value = true;
        try {
            await mockDelay();
            if (failNext.value) {
                failNext.value = false;
                throw new Error('Gagal menyimpan. Data belum berubah; coba lagi.');
            }
            const latest = prototypeRepository.read();
            const next: PrototypeData = {
                ...latest,
                version: 5,
                sessions: change(latest.sessions, account.value),
                ...(changeRequests
                    ? { requests: changeRequests(latest.requests ?? [], account.value) }
                    : {}),
            };
            try {
                prototypeRepository.save(next);
            } catch {
                throw new Error('Penyimpanan gagal. Periksa izin/ruang browser lalu coba lagi.');
            }
            data.value = next;
        } finally {
            busy.value = false;
        }
    }
    function update(
        id: string,
        change: (session: WorkSession, actor: PrototypeAccount) => WorkSession,
    ): Promise<void> {
        return transact((sessions, actor) => {
            if (!sessions.some((s) => s.id === id))
                throw new Error('Layanan tidak ditemukan. Muat ulang data.');
            return sessions.map((s) => (s.id === id ? change(s, actor) : s));
        });
    }
    function create(input: { userId: string; vehicleId: string; origin: Origin }): Promise<void> {
        return transact((sessions, actor) => {
            const serviceDate = jakartaDate();
            today.value = serviceDate;
            const standard = prototypeStandards.find((s) => s.userId === input.userId);
            if (!standard || !prototypeVehicles.some((v) => v.id === input.vehicleId))
                throw new Error('Pilih User dan kendaraan dari master.');
            return [
                ...sessions,
                createWorkSession(
                    actor,
                    { ...input, serviceDate },
                    {
                        pickupAt: demoTimestamp(`${serviceDate}T${standard.pickupTime}`),
                        outboundMinutes: standard.outboundMinutes,
                        returnMinutes: standard.returnMinutes,
                        version: standard.version,
                    },
                    sessions,
                    new Date().toISOString(),
                    mockId(),
                ),
            ];
        });
    }
    function mockId(): string {
        return `demo-${Date.now()}-${Math.random().toString(36).slice(2)}`;
    }
    function confirm(id: string, type: Confirmation['type'], at: string): Promise<void> {
        return update(id, (s, actor) =>
            confirmUserService(
                s,
                actor,
                type,
                validTimestamp(at) ? at : demoTimestamp(at),
                mockId(),
            ),
        );
    }
    function selectReturn(id: string, userId: string, destination?: Origin): Promise<void> {
        return update(id, (s, actor) => {
            if (!canChooseReturn(s))
                throw new Error('Selesaikan layanan berangkat terlebih dahulu.');
            const standard = prototypeStandards.find((item) => item.userId === userId);
            if (!standard) throw new Error('Pilih User dari master.');
            return selectReturnService(
                s,
                actor,
                userId,
                {
                    pickupAt: demoTimestamp(`${s.serviceDate}T${standard.pickupTime}`),
                    outboundMinutes: standard.outboundMinutes,
                    returnMinutes: standard.returnMinutes,
                    version: standard.version,
                },
                new Date().toISOString(),
                destination ??
                    s.returnSelections.at(-1)?.destination ??
                    prototypeDriverDefaults[actor.id]?.returnDestination ??
                    s.origin,
            );
        });
    }
    function simulateConfirmation(
        id: string,
        type: Confirmation['type'],
        at: string,
    ): Promise<void> {
        return update(id, (session, actor) => {
            if (actor.role !== 'driver' || actor.id !== session.driverId)
                throw new Error('Kontrol ini hanya untuk sopir terkait.');
            if (type === 'DROPPED_OFF' && !canChooseReturn(session))
                throw new Error('Selesaikan layanan berangkat terlebih dahulu.');
            const userId =
                type === 'BOARDED' ? session.userId : session.returnSelections.at(-1)?.userId;
            const user = prototypeAccounts.find(
                (account) => account.id === userId && account.role === 'user',
            );
            if (!user) throw new Error('Pilih User layanan terlebih dahulu.');
            return confirmService(session, user, type, demoTimestamp(at), mockId());
        });
    }
    function note(id: string, text: string, phase: SessionNote['phase']): Promise<void> {
        return update(id, (s, actor) =>
            addChronology(s, actor, text, new Date().toISOString(), phase),
        );
    }
    function requestSchedule(input: {
        serviceDate: string;
        targetTime: string;
        reason: string;
    }): Promise<void> {
        return transact(
            (sessions) => sessions,
            (requests, actor) => {
                const standard = prototypeStandards.find((s) => s.userId === actor.id);
                if (!standard) throw new Error('Jadwal jemput belum tersedia. Hubungi GA.');
                return [
                    ...requests,
                    createScheduleRequest(
                        actor,
                        input,
                        standard.pickupTime,
                        requests,
                        new Date().toISOString(),
                        mockId(),
                    ),
                ];
            },
        );
    }
    function cancelRequest(id: string): Promise<void> {
        return transact(
            (sessions) => sessions,
            (requests, actor) => {
                if (!requests.some((r) => r.id === id && r.userId === actor.id))
                    throw new Error('Permintaan tidak tersedia.');
                return requests.map((r) =>
                    r.id === id ? cancelScheduleRequest(r, actor, new Date().toISOString()) : r,
                );
            },
        );
    }
    function revise(id: string, after: WorkTimes, reason: string): Promise<void> {
        return update(id, (s, actor) =>
            reviseWorkTimes(s, actor, after, reason, new Date().toISOString(), mockId()),
        );
    }
    function review(id: string, action: 'verified' | 'reopened', reason: string): Promise<void> {
        return update(id, (s, actor) =>
            reviewSession(s, actor, action, reason, new Date().toISOString()),
        );
    }
    async function resetDemo(): Promise<void> {
        if (busy.value) return;
        busy.value = true;
        try {
            await mockDelay();
            const empty: PrototypeData = { version: 5, sessions: [] };
            prototypeRepository.save(empty);
            data.value = empty;
            status.value = 'ready';
            error.value = '';
        } finally {
            busy.value = false;
        }
    }
    async function preparePresentation(): Promise<void> {
        if (busy.value) return;
        if (!account.value) throw new Error('Masuk terlebih dahulu.');
        busy.value = true;
        try {
            await mockDelay();
            if (failNext.value) {
                failNext.value = false;
                throw new Error('Data belum diganti. Coba lagi.');
            }
            const next = presentationPreset(jakartaDate(), new Date().toISOString());
            prototypeRepository.save(next);
            data.value = next;
            today.value = jakartaDate();
            status.value = 'ready';
            error.value = '';
        } finally {
            busy.value = false;
        }
    }
    return {
        account,
        data,
        status,
        error,
        busy,
        failNext,
        visibleSessions,
        today,
        load,
        signIn,
        signOut,
        create,
        simulateConfirmation,
        selectReturn,
        confirm,
        note,
        requestSchedule,
        cancelRequest,
        revise,
        review,
        resetDemo,
        preparePresentation,
    };
});
