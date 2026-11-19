export function formatPrototypeTime(value: string | null, date?: string): string {
    if (!value) return '—';
    const local = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Jakarta',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(new Date(value));
    const time = new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    })
        .format(new Date(value))
        .replace('.', ':');
    return date && local === date
        ? time
        : `${time} · ${new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(value))}`;
}
export function formatPrototypeDuration(minutes: number | null): string {
    return minutes === null
        ? 'Belum lengkap'
        : `${Math.floor(minutes / 60)} jam ${Math.round(minutes % 60)} menit`;
}
export function toJakartaInput(value: string | null): string {
    return value ? new Date(Date.parse(value) + 7 * 3600_000).toISOString().slice(0, 16) : '';
}
