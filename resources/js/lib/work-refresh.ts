export function createWorkRefreshGuard(refresh: () => Promise<void>) {
    const locks = new Set<string>();
    let refreshing = false;
    function lock(key: string, active: boolean): boolean {
        if (active) locks.add(key);
        else locks.delete(key);
        return locks.size > 0;
    }
    async function run(): Promise<boolean> {
        if (locks.size || refreshing) return false;
        refreshing = true;
        try {
            await refresh();
            return true;
        } finally {
            refreshing = false;
        }
    }
    function clear(): void {
        locks.clear();
    }
    return { lock, run, clear };
}
