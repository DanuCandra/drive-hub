import { isTimestamp } from './attendance.ts';
import { isBusinessTripActive } from './business-trip.ts';
import type { DriverOverview, TripSnapshot } from '../types/driver';
import type {
    TripCommand,
    TripConfirmationAction,
    TripEvent,
    TripEventType,
    TripWorkflow,
} from '../types/trip';

export const TRIP_TITLES = {
    'section-pickup': 'Jemput pimpinan bagian',
    'inter-office': 'Antar penumpang',
    management: 'Antar Management',
    business: 'Perjalanan dinas',
};
const isAst = (value: string) => value === 'AST 1' || value === 'AST 2';
const requiredText = (value: string, label: string, limit = 160): string => {
    if (typeof value !== 'string' || !value.trim()) throw new Error(`Isi ${label}.`);
    if (value.trim().length > limit) throw new Error(`${label} maksimal ${limit} karakter.`);
    return value.trim();
};

export function tripEvents(trip: TripSnapshot): TripEvent[] {
    if (trip.workflow) return trip.workflow.events;
    const events: TripEvent[] = [
        {
            id: `${trip.id}:created`,
            type: 'created',
            at: trip.createdAt,
            actor: 'Data contoh',
            role: 'Driver',
            location: null,
        },
    ];
    trip.startConfirmations.forEach((confirmation, index) => {
        if (confirmation.at)
            events.push({
                id: `${trip.id}:start:${index}`,
                type:
                    trip.kind === 'management' || trip.kind === 'business'
                        ? 'start-management'
                        : index === 0
                          ? 'start-security'
                          : 'start-guest',
                at: confirmation.at,
                actor: confirmation.actor,
                role:
                    trip.kind === 'management' || trip.kind === 'business'
                        ? 'Management'
                        : index === 0
                          ? 'Security'
                          : 'Guest',
                location: null,
            });
    });
    if (trip.driveInAt)
        events.push({
            id: `${trip.id}:drive`,
            type: 'drive-in',
            at: trip.driveInAt,
            actor: 'Sopir',
            role: 'Driver',
            location: null,
        });
    if (trip.dropOffAt)
        events.push({
            id: `${trip.id}:drop`,
            type: trip.kind === 'inter-office' ? 'guest-drop' : 'end-management',
            at: trip.dropOffAt,
            actor: trip.passenger,
            role: trip.kind === 'inter-office' ? 'Guest' : 'Management',
            location: null,
        });
    if (
        trip.completedAt &&
        (!trip.dropOffAt || trip.kind === 'inter-office' || trip.kind === 'section-pickup')
    )
        events.push({
            id: `${trip.id}:end`,
            type: 'end-security',
            at: trip.completedAt,
            actor: trip.endConfirmation.actor,
            role: 'Security',
            location: null,
        });
    return events.sort((a, b) => Date.parse(a.at) - Date.parse(b.at));
}

export function workflowFor(trip: TripSnapshot, overview: DriverOverview): TripWorkflow {
    return trip.workflow
        ? structuredClone(trip.workflow)
        : {
              workSessionId: overview.workSession?.id ?? '',
              vehicle: { ...overview.vehicle },
              source: 'driver',
              finalLocation: trip.endConfirmation.actor.startsWith('Security ')
                  ? trip.endConfirmation.actor.slice(9)
                  : trip.destination,
              notes: '',
              businessTripId: null,
              events: tripEvents(trip),
              review: 'pending',
          };
}

export function nextTripId(overview: DriverOverview): string {
    const maximum = overview.trips.reduce(
        (value, trip) => Math.max(value, Number(trip.id.replace(/^TRP-/, '')) || 0),
        0,
    );
    if (maximum >= 999_999) throw new Error('Data contoh penuh. Mulai kasus baru.');
    return `TRP-${String(maximum + 1).padStart(3, '0')}`;
}

export function availableTripConfirmations(trip: TripSnapshot): TripConfirmationAction[] {
    if (trip.completedAt) return [];
    if (trip.workflow?.protocol === 'simple-v2') {
        if (!trip.driveInAt)
            return trip.startConfirmations.some((item) => !item.at) ? ['start-security'] : [];
        return tripClosure(trip) === 'security' ? ['end-security'] : [];
    }
    if (!trip.driveInAt) {
        const roles =
            trip.workflow?.startRoles ??
            (trip.kind === 'management' || trip.kind === 'business'
                ? ['management']
                : trip.kind === 'section-pickup'
                  ? ['security']
                  : ['security', 'guest']);
        const index = trip.startConfirmations.findIndex((confirmation) => !confirmation.at);
        return index < 0 ? [] : [`start-${roles[index]}` as TripConfirmationAction];
    }
    const role = passengerRole(trip);
    if (role === 'management') {
        const actions: TripConfirmationAction[] = [];
        if (
            !trip.dropOffAt &&
            (trip.workflow?.returnRequired || plannedFinal(trip) !== trip.destination)
        )
            actions.push('management-drop');
        if (tripClosure(trip) === 'management') actions.push('end-management');
        else if (tripClosure(trip) === 'security' && trip.dropOffAt) actions.push('end-security');
        return actions;
    }
    if (!trip.dropOffAt && role === 'guest') return ['guest-drop'];
    return tripClosure(trip) === 'security' ? ['end-security'] : [];
}

export function passengerRole(trip: TripSnapshot): 'guest' | 'management' | 'none' {
    return (
        trip.workflow?.passengerRole ??
        (trip.kind === 'section-pickup'
            ? 'none'
            : trip.kind === 'management' || trip.kind === 'business'
              ? 'management'
              : 'guest')
    );
}
export function plannedFinal(trip: TripSnapshot): string {
    return (
        trip.workflow?.finalLocation ??
        (trip.endConfirmation.actor.startsWith('Security ')
            ? trip.endConfirmation.actor.slice(9)
            : trip.destination)
    );
}
export function tripClosure(trip: TripSnapshot): 'management' | 'security' | 'driver' | 'pending' {
    const final = plannedFinal(trip);
    if (trip.workflow?.protocol === 'simple-v2') {
        if (!final || (trip.workflow.returnRequired && final === trip.destination))
            return 'pending';
        return isAst(final) ? 'security' : 'driver';
    }
    if (trip.workflow?.returnRequired && (final === trip.destination || isAst(final)))
        return 'pending';
    if (
        passengerRole(trip) === 'management' &&
        final &&
        (final === trip.destination || !isAst(final))
    )
        return 'management';
    return isAst(final) ? 'security' : 'pending';
}
function finalActor(trip: TripSnapshot): string {
    const closure = tripClosure(trip);
    return closure === 'management'
        ? 'Management'
        : closure === 'security'
          ? `Security ${plannedFinal(trip)}`
          : closure === 'driver'
            ? 'Sopir'
            : 'Belum ditetapkan';
}

export function applyTripCommand(overview: DriverOverview, command: TripCommand): DriverOverview {
    if (!isTimestamp(command.at) || Date.parse(command.at) < Date.parse(overview.asOf))
        throw new Error('Waktu Trip tidak boleh mendahului kondisi demo.');
    if (!/^TRP-\d{3,6}$/.test(command.id)) throw new Error('ID Trip tidak valid.');
    const session = overview.workSession;
    if (!session || session.clockOutAt)
        throw new Error('Clock IN diperlukan sebelum menjalankan Trip.');

    if (command.type === 'trip-create') {
        if (overview.trips.some((trip) => !trip.completedAt))
            throw new Error('Selesaikan Trip sebelumnya terlebih dahulu.');
        if (overview.trips.some((trip) => trip.id === command.id))
            throw new Error('Trip sudah tercatat.');
        const input = command.input;
        if (!Object.hasOwn(TRIP_TITLES, input.kind)) throw new Error('Jenis Trip tidak tersedia.');
        if (input.vehicleId !== overview.vehicle.id)
            throw new Error('Pilih kendaraan yang ditugaskan kepada Anda.');
        const origin = requiredText(input.origin, 'asal');
        const destination = requiredText(input.destination, 'tujuan');
        if (typeof input.finalLocation !== 'string' || input.finalLocation.trim().length > 160)
            throw new Error('Lokasi akhir maksimal 160 karakter.');
        const finalLocation = input.finalLocation.trim();
        const passenger = requiredText(input.passenger, 'nama penumpang');
        if (origin === destination) throw new Error('Asal dan tujuan harus berbeda.');
        if (typeof input.notes !== 'string' || input.notes.length > 500)
            throw new Error('Keterangan maksimal 500 karakter.');
        const businessActive = isBusinessTripActive(
            overview.businessTrip,
            overview.driver.id,
            command.at,
        );
        if (
            input.kind === 'business' &&
            (!businessActive || session.businessTripId !== overview.businessTrip?.id)
        )
            throw new Error('Gunakan sesi kerja dalam Business Trip aktif.');
        if (input.kind === 'section-pickup' && !isAst(origin))
            throw new Error('Penjemputan khusus ini memerlukan Security di AST asal.');
        if (command.source === 'security' && input.kind !== 'section-pickup')
            throw new Error('Assignment demo ini memakai penjemputan pimpinan bagian.');
        const role =
            input.kind === 'section-pickup'
                ? 'none'
                : input.kind === 'management'
                  ? 'management'
                  : (input.passengerRole ?? (input.kind === 'business' ? 'management' : 'guest'));
        if (
            !['management', 'guest', 'none'].includes(role) ||
            (role === 'none' && input.kind !== 'section-pickup')
        )
            throw new Error('Pilih tipe penumpang yang sesuai.');
        const purpose = input.purpose?.trim() ?? '';
        const returnRequired =
            role === 'management' &&
            (input.returnRequired === true || /makan|olahraga/i.test(purpose));
        if (purpose.length > 160) throw new Error('Keperluan maksimal 160 karakter.');
        const startRoles: ('security' | 'management' | 'guest')[] =
            input.protocol === 'simple-v2'
                ? isAst(origin)
                    ? ['security']
                    : []
                : role === 'none'
                  ? ['security']
                  : [...(isAst(origin) ? ['security' as const] : []), role];
        const actor =
            command.source === 'security'
                ? `Petugas demo · Security ${origin}`
                : overview.driver.name;
        const trip: TripSnapshot = {
            id: command.id,
            driverId: overview.driver.id,
            kind: input.kind,
            title: purpose || TRIP_TITLES[input.kind],
            origin,
            destination,
            passenger,
            workType: input.kind === 'business' ? 'Business Trip' : 'Normal Duty',
            createdAt: command.at,
            driveInAt: null,
            dropOffAt: null,
            completedAt: null,
            startConfirmations: startRoles.map((role) => ({
                actor:
                    role === 'security'
                        ? `Security ${origin}`
                        : role === 'management'
                          ? 'Management'
                          : 'Penumpang naik',
                at: null,
            })),
            endConfirmation: {
                actor: '',
                at: null,
            },
            workflow: {
                workSessionId: session.id,
                vehicle: { ...overview.vehicle },
                source: command.source,
                finalLocation,
                initialFinalLocation: finalLocation,
                startRoles,
                passengerRole: role,
                purpose,
                returnRequired,
                ...(input.protocol ? { protocol: input.protocol } : {}),
                notes: input.notes.trim(),
                businessTripId: input.kind === 'business' ? overview.businessTrip!.id : null,
                review: 'pending',
                events: [
                    {
                        id: `${command.id}:0:created`,
                        type: 'created',
                        at: command.at,
                        actor,
                        role: command.source === 'security' ? 'Security' : 'Driver',
                        location: command.location ? { ...command.location } : null,
                    },
                ],
            },
        };
        trip.endConfirmation.actor = finalActor(trip);
        return {
            ...overview,
            asOf: command.at,
            trips: [...overview.trips, trip],
            workSession: { ...session, endRequestedAt: undefined },
        };
    }

    const original = overview.trips.find(
        (trip) => trip.id === command.id && trip.driverId === overview.driver.id,
    );
    if (!original) throw new Error('Trip tidak ditemukan pada akun ini.');
    if (original.completedAt) throw new Error('Trip sudah selesai.');
    const trip = structuredClone(original);
    const workflow = workflowFor(trip, overview);
    trip.workflow = workflow;
    let vehicleLocation = overview.vehicleLocation;
    let vehicleLocationNote = overview.vehicleLocationNote;
    const addEvent = (
        type: TripEventType,
        actor: string,
        role: TripEvent['role'],
        reason?: string,
    ) =>
        workflow.events.push({
            id: `${trip.id}:${workflow.events.length}:${type}`,
            type,
            at: command.at,
            actor,
            role,
            location: command.location ? { ...command.location } : null,
            ...(reason ? { reason } : {}),
        });

    if (command.type === 'trip-visit') {
        if (workflow.protocol !== 'simple-v2' || !trip.driveInAt)
            throw new Error('Mulai Trip sebelum mencatat titik kunjungan.');
        const description = requiredText(command.description, 'kegiatan/titik kunjungan');
        trip.dropOffAt ??= command.at;
        addEvent('visit', overview.driver.name, 'Driver', description);
    } else if (command.type === 'trip-finish') {
        if (workflow.protocol !== 'simple-v2' || !trip.driveInAt || tripClosure(trip) !== 'driver')
            throw new Error(
                'Trip ini memerlukan lokasi akhir yang sah atau konfirmasi Security di AST.',
            );
        trip.completedAt = command.at;
        trip.endConfirmation = { actor: overview.driver.name, at: command.at };
        vehicleLocation = workflow.finalLocation;
        vehicleLocationNote = 'Penyelesaian dan lokasi akhir dilaporkan sopir.';
        addEvent('end-driver', overview.driver.name, 'Driver');
    } else if (command.type === 'trip-change-final') {
        const next = requiredText(command.finalLocation, 'lokasi akhir');
        if (next === workflow.finalLocation) throw new Error('Lokasi akhir belum berubah.');
        if (command.reason.length > 500) throw new Error('Keterangan maksimal 500 karakter.');
        const before = workflow.finalLocation;
        workflow.initialFinalLocation ??= before;
        workflow.finalLocation = next;
        trip.endConfirmation.actor = finalActor(trip);
        addEvent('final-location-changed', overview.driver.name, 'Driver', command.reason.trim());
        Object.assign(workflow.events.at(-1)!, { previousValue: before, value: next });
    } else if (command.type === 'trip-drive-in') {
        if (trip.driveInAt) throw new Error('Drive In sudah tercatat.');
        if (
            (!trip.startConfirmations.length && workflow.protocol !== 'simple-v2') ||
            trip.startConfirmations.some((confirmation) => !confirmation.at)
        )
            throw new Error('Lengkapi konfirmasi sebelum Drive In.');
        trip.driveInAt = command.at;
        addEvent('drive-in', overview.driver.name, 'Driver');
    } else if (command.type === 'trip-confirm') {
        if (!availableTripConfirmations(trip).includes(command.action))
            throw new Error('Konfirmasi belum sesuai tahap Trip atau sudah tercatat.');
        if (command.action.startsWith('start-')) {
            const index = trip.startConfirmations.findIndex((item) => !item.at);
            trip.startConfirmations[index]!.at = command.at;
        }
        if (command.action === 'start-security') {
            addEvent(command.action, `Petugas demo · Security ${trip.origin}`, 'Security');
        } else if (command.action === 'start-guest') {
            addEvent(command.action, `${trip.passenger} · tanpa akun`, 'Guest');
        } else if (command.action === 'start-management') {
            addEvent(command.action, trip.passenger, 'Management');
        } else if (command.action === 'guest-drop' || command.action === 'management-drop') {
            trip.dropOffAt = command.at;
            addEvent(
                command.action,
                command.action === 'guest-drop' ? `${trip.passenger} · tanpa akun` : trip.passenger,
                command.action === 'guest-drop' ? 'Guest' : 'Management',
            );
        } else {
            trip.completedAt = command.at;
            trip.endConfirmation.at = command.at;
            if (command.action === 'end-management') {
                trip.dropOffAt ??= command.at;
                vehicleLocation = workflow.finalLocation;
                vehicleLocationNote =
                    trip.kind === 'management' && isAst(workflow.finalLocation)
                        ? 'Kedatangan Management tercatat; serah-terima Security belum ditetapkan.'
                        : 'Kedatangan dikonfirmasi Management.';
                addEvent(command.action, trip.passenger, 'Management');
            } else {
                vehicleLocation = workflow.finalLocation;
                vehicleLocationNote = undefined;
                addEvent(
                    command.action,
                    `Petugas demo · Security ${workflow.finalLocation}`,
                    'Security',
                );
            }
        }
    } else {
        if (
            trip.kind !== 'business' ||
            !workflow.businessTripId ||
            workflow.businessTripId !== overview.businessTrip?.id ||
            !isBusinessTripActive(overview.businessTrip, overview.driver.id, command.at)
        )
            throw new Error('Pengecualian tanpa scan hanya tersedia pada Business Trip aktif.');
        const reason = requiredText(command.reason, 'alasan tanpa scan', 500);
        workflow.review = 'pending-ga';
        if (command.type === 'trip-exception-start') {
            if (trip.driveInAt) throw new Error('Trip sudah dimulai.');
            if (trip.startConfirmations.every((confirmation) => confirmation.at))
                throw new Error('Konfirmasi lengkap. Gunakan Drive In.');
            trip.driveInAt = command.at;
            addEvent('exception-start', overview.driver.name, 'Driver', reason);
        } else {
            if (!trip.driveInAt) throw new Error('Trip belum dimulai.');
            workflow.finalLocation = requiredText(command.finalLocation, 'lokasi akhir');
            trip.completedAt = command.at;
            vehicleLocation = workflow.finalLocation;
            vehicleLocationNote = 'Lokasi dilaporkan Driver; perlu review GA.';
            addEvent('exception-end', overview.driver.name, 'Driver', reason);
        }
    }
    return {
        ...overview,
        asOf: command.at,
        trips: overview.trips.map((item) => (item.id === trip.id ? trip : item)),
        vehicleLocation,
        vehicleLocationNote,
        workSession:
            overview.workSession &&
            command.type === 'trip-confirm' &&
            (command.action === 'start-security' || command.action === 'end-security')
                ? {
                      ...overview.workSession,
                      workEvidence: [
                          ...(overview.workSession.workEvidence ?? []),
                          {
                              at: command.at,
                              role: 'Security',
                              actor:
                                  command.action === 'start-security'
                                      ? `Security ${trip.origin}`
                                      : `Security ${workflow.finalLocation}`,
                              kind: command.action === 'start-security' ? 'departure' : 'arrival',
                              tripId: trip.id,
                              location: command.location ? { ...command.location } : null,
                          },
                      ],
                  }
                : overview.workSession,
    };
}
