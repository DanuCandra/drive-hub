export type UiMobileRole = 'driver' | 'user';

export const UI_MOBILE_STORAGE_KEY = 'ast-drivehub:ui-mobile:v1:portal';

type PreviewStorage = Pick<Storage, 'getItem' | 'setItem' | 'removeItem'>;

export function readUiMobileRole(storage: PreviewStorage | null): UiMobileRole | null {
    try {
        const raw = storage?.getItem(UI_MOBILE_STORAGE_KEY);
        if (!raw) return null;
        const saved: unknown = JSON.parse(raw);
        if (
            typeof saved !== 'object' ||
            saved === null ||
            !('version' in saved) ||
            saved.version !== 1 ||
            !('role' in saved)
        )
            return null;
        return saved.role === 'driver' || saved.role === 'user' ? saved.role : null;
    } catch {
        return null;
    }
}

export function writeUiMobileRole(
    storage: PreviewStorage | null,
    role: UiMobileRole | null,
): boolean {
    if (!storage) return false;
    try {
        if (role === null) storage.removeItem(UI_MOBILE_STORAGE_KEY);
        else storage.setItem(UI_MOBILE_STORAGE_KEY, JSON.stringify({ version: 1, role }));
        return true;
    } catch {
        return false;
    }
}
