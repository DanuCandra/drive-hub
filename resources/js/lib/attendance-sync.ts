export interface AttendanceAttempt {
    idempotency_key: string;
}

// Keep one unconfirmed action per account and workflow. The server still validates every replay.
export function attendanceQueue<T extends AttendanceAttempt>(
    actorId: string,
    action: string,
    storage: () => Storage = () => window.localStorage,
) {
    const key = `drivehub:attendance:v1:${actorId}:${action}`;
    const headers = { 'X-DriveHub-Actor': actorId };
    let fallback: T | null = null;

    function read(): T | null {
        if (fallback) return fallback;
        try {
            const saved = storage().getItem(key);
            const attempt = saved ? JSON.parse(saved) : null;
            return typeof attempt?.idempotency_key === 'string' ? attempt : null;
        } catch {
            return null;
        }
    }

    function keep(attempt: T): T {
        const existing = read();
        if (existing) return existing;
        try {
            storage().setItem(key, JSON.stringify(attempt));
        } catch {
            fallback = attempt;
        }
        return attempt;
    }

    function clear(attempt: T): void {
        if (fallback?.idempotency_key === attempt.idempotency_key) fallback = null;
        try {
            if (read()?.idempotency_key === attempt.idempotency_key) storage().removeItem(key);
        } catch {
            // A storage-disabled browser can only retain the action while this page is open.
        }
    }

    return { key, headers, read, keep, clear };
}

export function isAttendanceRetryable(status: number | undefined): boolean {
    return status === undefined || status >= 500 || [401, 408, 412, 419, 429].includes(status);
}
