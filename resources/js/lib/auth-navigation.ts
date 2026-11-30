import type { AccountRole } from '../types/api';
export function authHome(role: AccountRole): string {
    return role === 'driver' ? '/driver' : role === 'user' ? '/user' : '/admin/' + role;
}
export function accountPath(role: AccountRole): string {
    return role === 'driver'
        ? '/driver/account'
        : role === 'user'
          ? '/user/account'
          : '/admin/' + role + '/account';
}
export function allowedRedirect(
    value: unknown,
    role: AccountRole,
    fallback = authHome(role),
): string {
    const prefix = authHome(role);
    if (typeof value !== 'string' || /[\\\u0000-\u0020]/.test(value)) return fallback;
    const path = value.split(/[?#]/, 1)[0] ?? '';
    if (
        path.includes('%') ||
        path.split('/').some((segment) => segment === '.' || segment === '..')
    )
        return fallback;
    if (role === 'it' || role === 'ga') {
        if (path === '/review/account') return accountPath(role);
        if (path === '/review' || path.startsWith('/review/')) return authHome(role);
    }
    return path === prefix || path.startsWith(prefix + '/') ? value : fallback;
}

export function signInDestination(value: unknown, role: AccountRole): string {
    return allowedRedirect(value, role, authHome(role));
}

export function isAdminDestination(path: string): boolean {
    return /^\/admin\/(?:it|ga)(?:[/?#]|$)/.test(path);
}
