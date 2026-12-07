import { onMounted, onScopeDispose, shallowRef } from 'vue';
import { attendanceQueue, type AttendanceAttempt } from '@/lib/attendance-sync';
import { useAuthStore } from '@/stores/auth';

export function usePendingAttendance<T extends AttendanceAttempt>(action: string) {
    const actorId = useAuthStore().account?.id ?? '';
    const queue = attendanceQueue<T>(actorId, action);
    const pending = shallowRef<T | null>(queue.read());

    function restore(): T | null {
        return (pending.value = queue.read());
    }

    function clear(attempt: T): void {
        queue.clear(attempt);
        restore();
    }

    function synchronizeStorage(event: StorageEvent): void {
        if (event.key === queue.key || event.key === null) restore();
    }

    onMounted(() => window.addEventListener('storage', synchronizeStorage));
    onScopeDispose(() => window.removeEventListener('storage', synchronizeStorage));

    return { pending, restore, keep: queue.keep, clear, headers: queue.headers };
}
