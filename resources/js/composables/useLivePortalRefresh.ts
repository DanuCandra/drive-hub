import { onMounted, onUnmounted } from 'vue';
import { createWorkRefreshGuard } from '@/lib/work-refresh';
import { useMobilePortalStore } from '@/stores/mobile-portal';

export function useLivePortalRefresh(needsUpdates: () => boolean) {
    const portal = useMobilePortalStore();
    const guard = createWorkRefreshGuard(portal.refresh);
    let timer: ReturnType<typeof setInterval>;
    function refresh(): void {
        if (!document.hidden && navigator.onLine) void guard.run();
    }
    onMounted(() => {
        void portal.load();
        timer = setInterval(() => {
            if (needsUpdates()) refresh();
        }, 20000);
        document.addEventListener('visibilitychange', refresh);
    });
    onUnmounted(() => {
        clearInterval(timer);
        document.removeEventListener('visibilitychange', refresh);
    });

    return { refreshLock: guard.lock };
}
