export function portalClock(date: Date): { greeting: string; date: string; time: string } {
    const options = { timeZone: 'Asia/Jakarta' };
    const hour = Number(
        new Intl.DateTimeFormat('en-GB', { ...options, hour: '2-digit', hourCycle: 'h23' }).format(
            date,
        ),
    );
    const greeting =
        hour >= 5 && hour < 11
            ? 'Selamat pagi'
            : hour >= 11 && hour < 15
              ? 'Selamat siang'
              : hour >= 15 && hour < 18
                ? 'Selamat sore'
                : 'Selamat malam';
    return {
        greeting,
        date: new Intl.DateTimeFormat('id-ID', {
            ...options,
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        }).format(date),
        time: new Intl.DateTimeFormat('en-GB', {
            ...options,
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hourCycle: 'h23',
        }).format(date),
    };
}
