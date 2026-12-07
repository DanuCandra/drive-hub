export function portalTime(value: string | null | undefined): string {
    if (!value) return '—';
    return new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    })
        .format(new Date(value))
        .replace('.', ':');
}

export function portalDuration(minutes: number | null | undefined): string {
    if (minutes === null || minutes === undefined) return '—';
    return `${Math.floor(minutes / 60)} jam ${minutes % 60} menit`;
}
