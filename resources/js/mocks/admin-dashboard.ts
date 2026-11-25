export type DashboardRole = 'ga' | 'it';
export type ReviewStatus = 'pending' | 'verified' | 'attention';
export type SessionState = 'completed' | 'ongoing';

export interface AdminSession {
    id: string;
    driver: string;
    initials: string;
    user: string;
    returnUser?: string;
    vehicle: string;
    origin: 'AST' | 'MESS';
    destination: 'AST' | 'MESS';
    startAt: string;
    endAt: string | null;
    automaticMinutes: number | null;
    recognizedMinutes: number | null;
    review: ReviewStatus;
    state: SessionState;
    note: string | null;
}

export interface AdminAccount {
    id: string;
    name: string;
    initials: string;
    nik: string;
    role: 'driver' | 'user' | 'ga' | 'it';
    active: boolean;
    lastActive: string;
}

export interface AdminAudit {
    id: string;
    actor: string;
    initials: string;
    action: string;
    target: string;
    at: string;
    kind: 'account' | 'review' | 'master';
}

export const adminDashboardDate = '2026-11-20';
export const adminSnapshotAt = '2026-11-20T20:42:00+07:00';

export const adminRoleLabels: Record<AdminAccount['role'], string> = {
    driver: 'Driver',
    user: 'User',
    ga: 'GA',
    it: 'IT',
};

export const adminReviewLabels: Record<ReviewStatus, string> = {
    pending: 'Menunggu',
    verified: 'Diverifikasi',
    attention: 'Perlu ditinjau',
};

export const adminStateLabels: Record<SessionState, string> = {
    completed: 'Selesai',
    ongoing: 'Berlangsung',
};

export const adminSessions: AdminSession[] = [
    {
        id: 'AST-2011-001',
        driver: 'Anang Pratama',
        initials: 'AP',
        user: 'Pak Andreas',
        vehicle: 'H 1699 PQ',
        origin: 'AST',
        destination: 'AST',
        startAt: '05:30',
        endAt: '18:30',
        automaticMinutes: 780,
        recognizedMinutes: 780,
        review: 'verified',
        state: 'completed',
        note: null,
    },
    {
        id: 'AST-2011-002',
        driver: 'Ghofar Riyadi',
        initials: 'GR',
        user: 'Mr Harada',
        vehicle: 'H 1391 CW',
        origin: 'MESS',
        destination: 'MESS',
        startAt: '06:00',
        endAt: '19:15',
        automaticMinutes: 795,
        recognizedMinutes: null,
        review: 'pending',
        state: 'completed',
        note: null,
    },
    {
        id: 'AST-2011-003',
        driver: 'Bhe Wibowo',
        initials: 'BW',
        user: 'Bapak Omura',
        vehicle: 'H 1213 DY',
        origin: 'MESS',
        destination: 'MESS',
        startAt: '06:05',
        endAt: '20:10',
        automaticMinutes: 845,
        recognizedMinutes: null,
        review: 'attention',
        state: 'completed',
        note: 'Menunggu User saat penjemputan.',
    },
    {
        id: 'AST-2011-004',
        driver: 'Widi Santoso',
        initials: 'WS',
        user: 'Pak Aijaz',
        vehicle: 'H 1132 EY',
        origin: 'AST',
        destination: 'AST',
        startAt: '05:45',
        endAt: '19:30',
        automaticMinutes: 825,
        recognizedMinutes: 810,
        review: 'verified',
        state: 'completed',
        note: 'Waktu pulang disesuaikan setelah pemeriksaan.',
    },
    {
        id: 'AST-2011-005',
        driver: 'Darto Setiawan',
        initials: 'DS',
        user: 'Mr Khoo',
        vehicle: 'H 1545 VY',
        origin: 'MESS',
        destination: 'MESS',
        startAt: '06:00',
        endAt: '18:45',
        automaticMinutes: 765,
        recognizedMinutes: 765,
        review: 'verified',
        state: 'completed',
        note: null,
    },
    {
        id: 'AST-2011-006',
        driver: 'Dirman Hidayat',
        initials: 'DH',
        user: 'Pak Agus',
        vehicle: 'H 1002 UQ',
        origin: 'AST',
        destination: 'AST',
        startAt: '05:30',
        endAt: '18:15',
        automaticMinutes: 765,
        recognizedMinutes: null,
        review: 'pending',
        state: 'completed',
        note: null,
    },
    {
        id: 'AST-2011-007',
        driver: 'Ayub Saputra',
        initials: 'AS',
        user: 'Pak Ari',
        vehicle: 'H 1455 UQ',
        origin: 'AST',
        destination: 'MESS',
        startAt: '05:50',
        endAt: '18:10',
        automaticMinutes: 740,
        recognizedMinutes: 740,
        review: 'verified',
        state: 'completed',
        note: null,
    },
    {
        id: 'AST-2011-008',
        driver: 'Andhorin Nugroho',
        initials: 'AN',
        user: 'Pak Puthut',
        vehicle: 'H 1185 HY',
        origin: 'AST',
        destination: 'AST',
        startAt: '05:30',
        endAt: '18:45',
        automaticMinutes: 795,
        recognizedMinutes: 810,
        review: 'verified',
        state: 'completed',
        note: 'Perjalanan kembali ke AST lebih lama.',
    },
    {
        id: 'AST-2011-009',
        driver: 'Anton Wijaya',
        initials: 'AW',
        user: 'Pak Yungyun',
        vehicle: 'H 1187 HY',
        origin: 'AST',
        destination: 'AST',
        startAt: '05:30',
        endAt: '18:15',
        automaticMinutes: 765,
        recognizedMinutes: 765,
        review: 'verified',
        state: 'completed',
        note: null,
    },
    {
        id: 'AST-2011-010',
        driver: 'Indra Prasetyo',
        initials: 'IP',
        user: 'Mr Ito',
        vehicle: 'H 1275 CY',
        origin: 'MESS',
        destination: 'MESS',
        startAt: '06:00',
        endAt: null,
        automaticMinutes: null,
        recognizedMinutes: null,
        review: 'pending',
        state: 'ongoing',
        note: null,
    },
    {
        id: 'AST-2011-011',
        driver: 'Sidik Kurniawan',
        initials: 'SK',
        user: 'Mr Hibino',
        vehicle: 'H 1003 VY',
        origin: 'MESS',
        destination: 'MESS',
        startAt: '06:00',
        endAt: null,
        automaticMinutes: null,
        recognizedMinutes: null,
        review: 'pending',
        state: 'ongoing',
        note: null,
    },
    {
        id: 'AST-2011-012',
        driver: 'Samuri Utomo',
        initials: 'SU',
        user: 'Bu Endang',
        vehicle: 'H 1231 WX',
        origin: 'AST',
        destination: 'AST',
        startAt: '05:35',
        endAt: '18:00',
        automaticMinutes: 745,
        recognizedMinutes: null,
        review: 'attention',
        state: 'completed',
        note: 'Catatan pengantaran pulang perlu diperiksa.',
    },
];

const passengerInitials = ['PA', 'MH', 'BO', 'PA', 'MK', 'PA', 'PA', 'PP', 'PY', 'MI', 'MH', 'BE'];

export const adminAccounts: AdminAccount[] = [
    ...adminSessions.map((session, index) => ({
        id: `driver-${index + 1}`,
        name: session.driver,
        initials: session.initials,
        nik: `0100${String(index + 1).padStart(3, '0')}`,
        role: 'driver' as const,
        active: index !== 11,
        lastActive: session.endAt ?? '20:40',
    })),
    ...adminSessions.map((session, index) => ({
        id: `user-${index + 1}`,
        name: session.user,
        initials: passengerInitials[index]!,
        nik: `0200${String(index + 1).padStart(3, '0')}`,
        role: 'user' as const,
        active: index !== 11,
        lastActive: session.endAt ?? '20:37',
    })),
    {
        id: 'ga-rina',
        name: 'Rina Puspita',
        initials: 'RP',
        nik: '0300001',
        role: 'ga',
        active: true,
        lastActive: '20:42',
    },
    {
        id: 'it-aditya',
        name: 'Aditya Pramana',
        initials: 'AP',
        nik: '0400001',
        role: 'it',
        active: true,
        lastActive: '20:40',
    },
];

export const adminAudit: AdminAudit[] = [
    {
        id: 'audit-01',
        actor: 'Rina Puspita',
        initials: 'RP',
        action: 'Verifikasi absensi',
        target: 'Anton Wijaya',
        at: '20:38',
        kind: 'review',
    },
    {
        id: 'audit-02',
        actor: 'Aditya Pramana',
        initials: 'AP',
        action: 'Nonaktifkan akun',
        target: 'Samuri Utomo',
        at: '20:35',
        kind: 'account',
    },
    {
        id: 'audit-03',
        actor: 'Aditya Pramana',
        initials: 'AP',
        action: 'Nonaktifkan akun',
        target: 'Bu Endang',
        at: '20:34',
        kind: 'account',
    },
    {
        id: 'audit-04',
        actor: 'Rina Puspita',
        initials: 'RP',
        action: 'Revisi waktu kerja',
        target: 'Andhorin Nugroho',
        at: '20:30',
        kind: 'review',
    },
    {
        id: 'audit-05',
        actor: 'Rina Puspita',
        initials: 'RP',
        action: 'Perbarui standar waktu',
        target: 'Pak Andreas',
        at: '20:24',
        kind: 'master',
    },
    {
        id: 'audit-06',
        actor: 'Rina Puspita',
        initials: 'RP',
        action: 'Verifikasi absensi',
        target: 'Ayub Saputra',
        at: '20:20',
        kind: 'review',
    },
    {
        id: 'audit-07',
        actor: 'Aditya Pramana',
        initials: 'AP',
        action: 'Reset password',
        target: 'Ghofar Riyadi',
        at: '20:16',
        kind: 'account',
    },
    {
        id: 'audit-08',
        actor: 'Rina Puspita',
        initials: 'RP',
        action: 'Revisi waktu kerja',
        target: 'Widi Santoso',
        at: '20:08',
        kind: 'review',
    },
];

export const workweekTrend = [
    { label: 'Sen', automatic: 168, recognized: 166.5 },
    { label: 'Sel', automatic: 176, recognized: 174 },
    { label: 'Rab', automatic: 164, recognized: 161.75 },
    { label: 'Kam', automatic: 181, recognized: 183 },
    {
        label: 'Jum',
        automatic:
            adminSessions.reduce((total, session) => total + (session.automaticMinutes ?? 0), 0) /
            60,
        recognized:
            adminSessions.reduce((total, session) => total + (session.recognizedMinutes ?? 0), 0) /
            60,
    },
];

export const activityTrend = [
    { label: 'Sen', activity: 92, changes: 7 },
    { label: 'Sel', activity: 108, changes: 10 },
    { label: 'Rab', activity: 96, changes: 6 },
    { label: 'Kam', activity: 122, changes: 12 },
    { label: 'Jum', activity: 104, changes: 8 },
];

function normalizedSearch(value: string): string {
    return value.trim().toLocaleLowerCase('id-ID').replace(/\s+/g, ' ');
}

export function filterAdminSessions(
    rows: readonly AdminSession[],
    search: string,
    status: 'all' | ReviewStatus = 'all',
): AdminSession[] {
    const terms = normalizedSearch(search).split(' ').filter(Boolean);

    return rows.filter((session) => {
        const searchable = normalizedSearch(
            [
                session.driver,
                session.user,
                session.returnUser ?? '',
                session.vehicle,
                session.origin,
                session.destination,
            ].join(' '),
        );

        return (
            (status === 'all' || session.review === status) &&
            terms.every((term) => searchable.includes(term))
        );
    });
}

export function filterAdminAccounts(
    rows: readonly AdminAccount[],
    search: string,
    role: 'all' | AdminAccount['role'] = 'all',
): AdminAccount[] {
    const terms = normalizedSearch(search).split(' ').filter(Boolean);

    return rows.filter((account) => {
        const searchable = normalizedSearch(
            `${account.name} ${account.nik} ${adminRoleLabels[account.role]}`,
        );

        return (
            (role === 'all' || account.role === role) &&
            terms.every((term) => searchable.includes(term))
        );
    });
}

export function formatMinutes(minutes: number | null): string {
    if (minutes === null || !Number.isFinite(minutes) || minutes < 0) return '—';

    const rounded = Math.round(minutes);

    return `${Math.floor(rounded / 60)}j ${String(rounded % 60).padStart(2, '0')}m`;
}
