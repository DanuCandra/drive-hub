import type { AccountRole } from '../types/api';
export function authHome(role: AccountRole): string {
    return role === 'driver' ? '/driver' : role === 'user' ? '/user' : '/review/design';
}
export function accountPath(role: AccountRole): string {
    return role === 'driver'
        ? '/driver/account'
        : role === 'user'
          ? '/user/account'
          : '/review/account';
}
export function allowedRedirect(value: unknown, role: AccountRole): string {
    const prefix = role === 'driver' ? '/driver' : role === 'user' ? '/user' : '/review';
    if (typeof value !== 'string' || /[\\\u0000-\u0020]/.test(value)) return authHome(role);
    const path = value.split(/[?#]/, 1)[0] ?? '';
    if (
        path.includes('%') ||
        path.split('/').some((segment) => segment === '.' || segment === '..')
    )
        return authHome(role);
    return path === prefix || path.startsWith(prefix + '/') ? value : authHome(role);
}
