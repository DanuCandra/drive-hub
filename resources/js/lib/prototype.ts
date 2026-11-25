import type {
    Confirmation,
    Origin,
    PrototypeAccount,
    PrototypeData,
    StandardSnapshot,
    SessionNote,
    WorkSession,
    WorkTimes,
    ScheduleChangeRequest,
} from '../types/prototype';

export function validTimestamp(value: unknown): value is string {
    const valid =
        typeof value === 'string' &&
        /^\d{4}-\d\d-\d\dT\d\d:\d\d(?::\d\d(?:\.\d+)?)?(?:Z|[+-]\d\d:\d\d)$/.test(value) &&
        Number.isFinite(Date.parse(value));
    if (!valid || typeof value !== 'string') return false;
    const date = value.slice(0, 10);
    const calendarDate = new Date(`${date}T00:00:00Z`);
    return (
        Number.isFinite(calendarDate.getTime()) && calendarDate.toISOString().slice(0, 10) === date
    );
}
export function jakartaDate(): string {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Jakarta',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).formatToParts(new Date());
    return `${parts.find((p) => p.type === 'year')!.value}-${parts.find((p) => p.type === 'month')!.value}-${parts.find((p) => p.type === 'day')!.value}`;
}
export function demoTimestamp(value: string): string {
    const result = `${value.length === 16 ? `${value}:00` : value}+07:00`;
    if (!validTimestamp(result)) throw new Error('Tanggal dan waktu belum valid.');
    return result;
}
export function calculateWorkTimes(
    origin: Origin,
    standard: StandardSnapshot,
    confirmations: Confirmation[],
): WorkTimes {
    if (!['AST', 'MESS'].includes(origin)) throw new Error('Asal layanan tidak valid.');
    for (const minutes of [standard.outboundMinutes, standard.returnMinutes]) {
        if (!Number.isFinite(minutes) || minutes < 0)
            throw new Error('Standar tempuh belum valid.');
    }
    const boarded = confirmations.filter((e) => e.type === 'BOARDED');
    const dropped = confirmations.filter((e) => e.type === 'DROPPED_OFF');
    if (boarded.length > 1 || dropped.length > 1)
        throw new Error('Pemilihan beberapa event acuan masih menunggu kebijakan GA.');
    if (confirmations.some((e) => !validTimestamp(e.confirmedAt)))
        throw new Error('Waktu konfirmasi tidak valid.');
    const startAt = boarded[0]
        ? new Date(
              Date.parse(boarded[0].confirmedAt) -
                  (origin === 'AST' ? standard.outboundMinutes * 60_000 : 0),
          ).toISOString()
        : null;
    const endAt = dropped[0]
        ? new Date(
              Date.parse(dropped[0].confirmedAt) +
                  (origin === 'AST' ? standard.returnMinutes * 60_000 : 0),
          ).toISOString()
        : null;
    if (
        boarded[0] &&
        dropped[0] &&
        Date.parse(dropped[0].confirmedAt) < Date.parse(boarded[0].confirmedAt)
    )
        throw new Error('Konfirmasi pulang mendahului konfirmasi pagi. Periksa tanggalnya.');
    return checkedTimes(startAt, endAt);
}
export function checkedTimes(startAt: string | null, endAt: string | null): WorkTimes {
    if (
        (startAt !== null && !validTimestamp(startAt)) ||
        (endAt !== null && !validTimestamp(endAt))
    )
        throw new Error('Waktu belum valid.');
    const durationMinutes =
        startAt && endAt ? (Date.parse(endAt) - Date.parse(startAt)) / 60_000 : null;
    if (durationMinutes !== null && durationMinutes < 0)
        throw new Error('Waktu pulang tidak boleh mendahului waktu masuk.');
    return { startAt, endAt, durationMinutes };
}
export function recognizedTimes(session: WorkSession): WorkTimes {
    return session.revisions.at(-1)?.after ?? session.calculated;
}
export function plannedDepartureAt(origin: Origin, standard: StandardSnapshot): string {
    return new Date(
        Date.parse(standard.pickupAt) - (origin === 'AST' ? standard.outboundMinutes * 60_000 : 0),
    ).toISOString();
}
export function calculateSessionWorkTimes(session: WorkSession): WorkTimes {
    const original = calculateWorkTimes(
        session.origin,
        {
            ...session.standard,
            returnMinutes:
                session.returnSelections.at(-1)?.standard.returnMinutes ??
                session.standard.returnMinutes,
        },
        session.confirmations,
    );
    const selection = session.returnSelections.at(-1);
    const end = calculateWorkTimes(
        selection?.destination ?? session.origin,
        selection?.standard ?? session.standard,
        session.confirmations.filter((event) => event.type === 'DROPPED_OFF'),
    );
    return checkedTimes(original.startAt, end.endAt);
}
export function selectReturnService(
    session: WorkSession,
    actor: PrototypeAccount,
    userId: string,
    standard: StandardSnapshot,
    now: string,
    destination: Origin = session.origin,
): WorkSession {
    if (actor.role !== 'driver' || actor.id !== session.driverId)
        throw new Error('Hanya Driver terkait yang dapat memilih layanan pulang.');
    if (session.confirmations.some((e) => e.type === 'DROPPED_OFF'))
        throw new Error('User pulang tidak dapat diganti setelah konfirmasi turun tersimpan.');
    if (
        !['AST', 'MESS'].includes(destination) ||
        !userId ||
        !validTimestamp(now) ||
        !validTimestamp(standard.pickupAt)
    )
        throw new Error('Pilihan layanan pulang belum valid.');
    calculateWorkTimes(session.origin, standard, []);
    return {
        ...session,
        returnSelections: [
            ...session.returnSelections,
            { userId, destination, selectedAt: now, standard: { ...standard } },
        ],
    };
}
export function createWorkSession(
    actor: PrototypeAccount,
    input: { userId: string; vehicleId: string; origin: Origin; serviceDate: string },
    standard: StandardSnapshot,
    sessions: WorkSession[],
    now: string,
    id: string,
): WorkSession {
    if (actor.role !== 'driver') throw new Error('Hanya Driver yang dapat menyiapkan layanan.');
    if (
        !['AST', 'MESS'].includes(input.origin) ||
        !/^\d{4}-\d\d-\d\d$/.test(input.serviceDate) ||
        !validTimestamp(now) ||
        !validTimestamp(standard.pickupAt)
    )
        throw new Error('Data layanan belum valid.');
    if (
        sessions.some(
            (s) =>
                s.driverId === actor.id &&
                (s.serviceDate === input.serviceDate || !calculateSessionWorkTimes(s).endAt),
        )
    )
        throw new Error('Layanan tanggal ini atau layanan yang belum selesai sudah tersedia.');
    return {
        ...input,
        id,
        driverId: actor.id,
        selectedAt: now,
        standard: { ...standard },
        returnSelections: [],
        confirmations: [],
        calculated: { startAt: null, endAt: null, durationMinutes: null },
        revisions: [],
        notes: [],
        reviews: [],
    };
}
export function confirmService(
    session: WorkSession,
    actor: PrototypeAccount,
    type: Confirmation['type'],
    confirmedAt: string,
    id: string,
): WorkSession {
    if (!['BOARDED', 'DROPPED_OFF'].includes(type))
        throw new Error('Jenis konfirmasi tidak valid.');
    const expectedUserId =
        type === 'BOARDED' ? session.userId : session.returnSelections.at(-1)?.userId;
    if (!expectedUserId) throw new Error('Driver perlu memilih layanan pulang terlebih dahulu.');
    if (actor.role !== 'user' || actor.id !== expectedUserId)
        throw new Error('Konfirmasi harus dilakukan User yang dilayani pada fase ini.');
    if (session.confirmations.some((e) => e.type === type))
        throw new Error('Konfirmasi ini sudah tersimpan.');

    const confirmations = [
        ...session.confirmations,
        {
            id,
            type,
            confirmedAt,
            actorId: actor.id,
            locationStatus: 'simulated_unavailable' as const,
        },
    ];
    const calculated = calculateSessionWorkTimes({ ...session, confirmations });
    return { ...session, confirmations, calculated };
}
export function reviseWorkTimes(
    session: WorkSession,
    actor: PrototypeAccount,
    after: WorkTimes,
    reason: string,
    now: string,
    id: string,
): WorkSession {
    if (!['ga', 'it'].includes(actor.role)) throw new Error('Koreksi hanya dapat dilakukan GA/IT.');
    if (!reason.trim() || !validTimestamp(now))
        throw new Error('Alasan dan waktu koreksi wajib tersedia.');
    const before = recognizedTimes(session);
    if (!before.startAt || !before.endAt || !after.startAt || !after.endAt)
        throw new Error('Lengkapi konfirmasi sebelum koreksi.');
    const checked = checkedTimes(after.startAt, after.endAt);
    return {
        ...session,
        revisions: [
            ...session.revisions,
            {
                id,
                actorId: actor.id,
                at: now,
                reason: reason.trim(),
                before: { ...before },
                after: checked,
            },
        ],
        reviews:
            session.reviews.at(-1)?.action === 'verified'
                ? [
                      ...session.reviews,
                      {
                          actorId: actor.id,
                          at: now,
                          action: 'reopened',
                          reason: 'Koreksi baru: ' + reason.trim(),
                      },
                  ]
                : session.reviews,
    };
}
export function addChronology(
    session: WorkSession,
    actor: PrototypeAccount,
    text: string,
    now: string,
    phase: SessionNote['phase'] = 'general',
): WorkSession {
    if (actor.role !== 'driver' || actor.id !== session.driverId || !text.trim())
        throw new Error('Catatan wajib diisi oleh Driver terkait.');
    if (!['departure', 'return', 'general'].includes(phase) || !validTimestamp(now))
        throw new Error('Fase dan waktu catatan belum valid.');
    return {
        ...session,
        notes: [...session.notes, { actorId: actor.id, at: now, text: text.trim(), phase }],
    };
}
export function reviewSession(
    session: WorkSession,
    actor: PrototypeAccount,
    action: 'verified' | 'reopened',
    reason: string,
    now: string,
): WorkSession {
    if (!['ga', 'it'].includes(actor.role) || !reason.trim() || !validTimestamp(now))
        throw new Error('Review memerlukan akun GA/IT dan alasan.');
    if (recognizedTimes(session).durationMinutes === null)
        throw new Error('Lengkapi bukti sebelum verifikasi.');
    if (action === 'reopened' && session.reviews.at(-1)?.action !== 'verified')
        throw new Error('Data belum diverifikasi.');
    return {
        ...session,
        reviews: [
            ...session.reviews,
            { actorId: actor.id, at: now, action, reason: reason.trim() },
        ],
    };
}
export function createScheduleRequest(
    actor: PrototypeAccount,
    input: { serviceDate: string; targetTime: string; reason: string },
    referencePickupTime: string,
    requests: ScheduleChangeRequest[],
    now: string,
    id: string,
): ScheduleChangeRequest {
    if (actor.role !== 'user') throw new Error('Permintaan hanya dapat dibuat oleh User.');
    const request: ScheduleChangeRequest = {
        ...input,
        reason: input.reason.trim(),
        referencePickupTime,
        id,
        userId: actor.id,
        createdAt: now,
        status: 'pending',
    };
    validateScheduleRequest(request);
    const today = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Jakarta',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(new Date(now));
    if (
        input.serviceDate < today ||
        Date.parse(`${input.serviceDate}T${input.targetTime}:00+07:00`) <= Date.parse(now)
    )
        throw new Error('Pilih tanggal dan waktu jemput yang belum lewat.');
    if (
        requests.some(
            (r) =>
                r.userId === actor.id &&
                r.serviceDate === input.serviceDate &&
                r.status === 'pending',
        )
    )
        throw new Error(
            'Masih ada permintaan untuk tanggal ini. Batalkan terlebih dahulu jika ingin mengganti.',
        );
    return request;
}
export function cancelScheduleRequest(
    request: ScheduleChangeRequest,
    actor: PrototypeAccount,
    now: string,
): ScheduleChangeRequest {
    if (actor.role !== 'user' || request.userId !== actor.id)
        throw new Error('Permintaan tidak tersedia.');
    if (request.status !== 'pending') throw new Error('Permintaan sudah dibatalkan.');
    if (!validTimestamp(now) || Date.parse(now) < Date.parse(request.createdAt))
        throw new Error('Waktu pembatalan tidak valid.');
    return { ...request, status: 'cancelled', cancelledAt: now };
}
function validateScheduleRequest(request: ScheduleChangeRequest): void {
    const time = /^([01]\d|2[0-3]):[0-5]\d$/;
    if (
        !request ||
        typeof request.id !== 'string' ||
        !request.id ||
        typeof request.userId !== 'string' ||
        !validTimestamp(`${request.serviceDate}T00:00:00+07:00`) ||
        !time.test(request.targetTime) ||
        !time.test(request.referencePickupTime) ||
        request.targetTime >= request.referencePickupTime ||
        typeof request.reason !== 'string' ||
        !request.reason.trim() ||
        request.reason.length > 500 ||
        !validTimestamp(request.createdAt) ||
        !['pending', 'cancelled'].includes(request.status) ||
        (request.status === 'cancelled' &&
            (!validTimestamp(request.cancelledAt) ||
                Date.parse(request.cancelledAt) < Date.parse(request.createdAt)))
    )
        throw new Error(
            'Isi tanggal, waktu lebih awal dari jadwal, dan alasan maksimal 500 karakter.',
        );
}
export function parsePrototypeData(raw: string | null): PrototypeData {
    if (raw === null) return { version: 5, sessions: [] };
    const data: unknown = JSON.parse(raw);
    if (
        !data ||
        typeof data !== 'object' ||
        !('version' in data) ||
        data.version !== 5 ||
        !('sessions' in data) ||
        !Array.isArray(data.sessions)
    )
        throw new Error('Data tidak kompatibel.');
    for (const session of data.sessions) {
        if (
            !session ||
            !Array.isArray(session.confirmations) ||
            !Array.isArray(session.notes) ||
            !Array.isArray(session.revisions) ||
            !Array.isArray(session.reviews) ||
            !validTimestamp(session.selectedAt) ||
            typeof session.id !== 'string' ||
            typeof session.driverId !== 'string' ||
            typeof session.userId !== 'string' ||
            typeof session.vehicleId !== 'string' ||
            typeof session.serviceDate !== 'string' ||
            !session.standard ||
            typeof session.standard.version !== 'string' ||
            !validTimestamp(session.standard.pickupAt)
        )
            throw new Error('Data rusak.');
        // Earlier V5 demos used the morning User and snapshot for return evidence too.
        if (session.returnSelections === undefined) {
            session.returnSelections = session.confirmations.some(
                (e: Confirmation) => e.type === 'DROPPED_OFF',
            )
                ? [
                      {
                          userId: session.userId,
                          selectedAt: session.selectedAt,
                          standard: { ...session.standard },
                      },
                  ]
                : [];
        }
        if (!Array.isArray(session.returnSelections))
            throw new Error('Pilihan pulang tidak valid.');
        for (const selection of session.returnSelections) {
            if (!selection) throw new Error('Pilihan pulang tidak valid.');
            selection.destination ??= session.origin;
            if (!['AST', 'MESS'].includes(selection.destination))
                throw new Error('Tujuan pulang tidak valid.');
            if (
                !selection ||
                typeof selection.userId !== 'string' ||
                !validTimestamp(selection.selectedAt) ||
                !selection.standard ||
                typeof selection.standard.version !== 'string' ||
                !validTimestamp(selection.standard.pickupAt)
            )
                throw new Error('Pilihan pulang tidak valid.');
            calculateWorkTimes(session.origin, selection.standard, []);
        }
        for (const event of session.confirmations) {
            if (
                !event ||
                !['BOARDED', 'DROPPED_OFF'].includes(event.type) ||
                typeof event.id !== 'string' ||
                event.actorId !==
                    (event.type === 'BOARDED'
                        ? session.userId
                        : session.returnSelections.at(-1)?.userId) ||
                event.locationStatus !== 'simulated_unavailable'
            )
                throw new Error('Bukti konfirmasi tidak valid.');
        }
        const calculated = calculateSessionWorkTimes(session);
        if (
            session.calculated &&
            (session.calculated.startAt !== calculated.startAt ||
                session.calculated.endAt !== calculated.endAt ||
                session.calculated.durationMinutes !== calculated.durationMinutes)
        )
            throw new Error('Hasil perhitungan tersimpan tidak konsisten.');
        session.calculated ??= calculated;
        for (const note of session.notes) {
            if (note && note.phase === undefined) note.phase = 'general';
            if (
                !note ||
                typeof note.text !== 'string' ||
                typeof note.actorId !== 'string' ||
                !['departure', 'return', 'general'].includes(note.phase) ||
                !validTimestamp(note.at)
            )
                throw new Error('Catatan tersimpan tidak valid.');
        }
        for (const review of session.reviews) {
            if (
                !review ||
                !['verified', 'reopened'].includes(review.action) ||
                typeof review.actorId !== 'string' ||
                typeof review.reason !== 'string' ||
                !validTimestamp(review.at)
            )
                throw new Error('Review tersimpan tidak valid.');
        }
        for (const revision of session.revisions) {
            if (
                !revision.after ||
                !revision.before ||
                !validTimestamp(revision.at) ||
                typeof revision.actorId !== 'string' ||
                typeof revision.reason !== 'string'
            )
                throw new Error('Riwayat koreksi tidak valid.');
            checkedTimes(revision.after.startAt, revision.after.endAt);
        }
    }
    if ('requests' in data) {
        if (!Array.isArray(data.requests)) throw new Error('Data permintaan tidak valid.');
        const ids = new Set<string>();
        for (const request of data.requests) {
            validateScheduleRequest(request);
            if (ids.has(request.id)) throw new Error('Permintaan duplikat.');
            ids.add(request.id);
        }
    }
    return data as PrototypeData;
}
