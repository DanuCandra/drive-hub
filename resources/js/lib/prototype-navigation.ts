import type { PrototypeRole } from '../types/prototype';

export function roleHome(role: PrototypeRole): string {
    return role === 'driver' ? '/driver' : role === 'user' ? '/user' : '/review';
}
export function canAccessRole(role: PrototypeRole, area: string): boolean {
    return area === 'review' ? ['ga', 'it'].includes(role) : role === area;
}
