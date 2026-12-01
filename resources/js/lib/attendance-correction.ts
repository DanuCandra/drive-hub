const formatter = new Intl.DateTimeFormat('sv-SE', {
    timeZone: 'Asia/Jakarta',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hourCycle: 'h23',
});

export function correctionLocalTime(value: string | null): string {
    if (!value || !Number.isFinite(Date.parse(value))) return '';
    const parts = Object.fromEntries(
        formatter.formatToParts(new Date(value)).map((part) => [part.type, part.value]),
    );
    return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}:${parts.second}`;
}

export function correctionUtcTime(value: string, original: string | null): string | null {
    if (!value) return null;
    if (value.length === 16) value += ':00';
    if (original && value === correctionLocalTime(original)) return original;
    const date = new Date(value + '+07:00');
    return Number.isFinite(date.getTime()) ? date.toISOString() : null;
}

export function correctionDuration(start: string | null, end: string | null): number | null {
    if (!start || !end) return null;
    const micros = (value: string): bigint | null => {
        const millis = Date.parse(value);
        if (!Number.isFinite(millis)) return null;
        const fraction = (/\.(\d{1,6})Z$/.exec(value)?.[1] ?? '').padEnd(6, '0');
        return BigInt(millis) * 1000n + BigInt(fraction.slice(3));
    };
    const first = micros(start),
        last = micros(end);
    return first === null || last === null || last < first
        ? null
        : Number((last - first) / 60000000n);
}
