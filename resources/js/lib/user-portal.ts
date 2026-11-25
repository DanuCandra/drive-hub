import { confirmService } from './prototype.ts';
import type { Confirmation, PrototypeAccount, WorkSession } from '../types/prototype';

export type UserServicePhase = 'departure' | 'return';
export interface UserService {
    session: WorkSession;
    phase: UserServicePhase;
}
export const userEventType = (phase: UserServicePhase): Confirmation['type'] =>
    phase === 'departure' ? 'BOARDED' : 'DROPPED_OFF';
export function userServices(sessions: WorkSession[], userId: string): UserService[] {
    return sessions
        .flatMap((session) => {
            const own: UserService[] = [];
            if (session.userId === userId) own.push({ session, phase: 'departure' });
            if (session.returnSelections.at(-1)?.userId === userId)
                own.push({ session, phase: 'return' });
            return own;
        })
        .sort(
            (a, b) =>
                b.session.serviceDate.localeCompare(a.session.serviceDate) ||
                b.session.selectedAt.localeCompare(a.session.selectedAt) ||
                a.phase.localeCompare(b.phase),
        );
}
export function currentUserServices(services: UserService[], today: string): UserService[] {
    return services
        .filter(
            ({ session, phase }) =>
                session.serviceDate === today ||
                !session.confirmations.some((e) => e.type === userEventType(phase)),
        )
        .sort(
            (a, b) =>
                Number(a.session.confirmations.some((e) => e.type === userEventType(a.phase))) -
                Number(b.session.confirmations.some((e) => e.type === userEventType(b.phase))),
        );
}
export function userServiceStatus({ session, phase }: UserService): string {
    if (session.confirmations.some((e) => e.type === userEventType(phase)))
        return 'Konfirmasi tersimpan';
    if (phase === 'return' && !session.confirmations.some((e) => e.type === 'BOARDED'))
        return 'Menunggu layanan berangkat';
    return phase === 'departure' ? 'Menunggu Anda naik' : 'Menunggu Anda turun';
}
export function confirmUserService(
    session: WorkSession,
    actor: PrototypeAccount,
    type: Confirmation['type'],
    at: string,
    id: string,
): WorkSession {
    if (type === 'DROPPED_OFF' && !session.confirmations.some((e) => e.type === 'BOARDED'))
        throw new Error('Layanan berangkat belum selesai. Muat ulang untuk memeriksa.');
    return confirmService(session, actor, type, at, id);
}
