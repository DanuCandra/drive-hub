export type UiMobileClockInLocation = {
    name: string;
    standardTime: string;
};

type LocationResult =
    | { kind: 'inside'; location: UiMobileClockInLocation }
    | { kind: 'outside' | 'inaccurate' | 'permission' | 'unavailable' };

export const uiMobileLocationExamples: readonly {
    key: string;
    label: string;
    result: LocationResult;
}[] = [
    {
        key: 'ast',
        label: 'Dalam radius AST',
        result: { kind: 'inside', location: { name: 'AST 1', standardTime: '05:30' } },
    },
    {
        key: 'mess',
        label: 'Dalam radius MESS',
        result: { kind: 'inside', location: { name: 'MESS Andreas', standardTime: '06:00' } },
    },
    { key: 'di-luar-radius', label: 'Di luar radius', result: { kind: 'outside' } },
    { key: 'tidak-akurat', label: 'Lokasi belum akurat', result: { kind: 'inaccurate' } },
    { key: 'izin-ditolak', label: 'Izin lokasi ditolak', result: { kind: 'permission' } },
    { key: 'tidak-terbaca', label: 'Lokasi tidak ditemukan', result: { kind: 'unavailable' } },
];

export function getUiMobileLocationExample(key: unknown): LocationResult {
    return (
        uiMobileLocationExamples.find((example) => example.key === key) ??
        uiMobileLocationExamples[0]!
    ).result;
}

const businessTime = new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Asia/Jakarta',
    hourCycle: 'h23',
    hour: '2-digit',
    minute: '2-digit',
});

export function uiMobileTimeOnDay(time: string, dayAt: number): number {
    const minutesOfDay = (time: string) => Number(time.slice(0, 2)) * 60 + Number(time.slice(3));
    const difference = minutesOfDay(time) - minutesOfDay(businessTime.format(dayAt));
    return Math.floor(dayAt / 60_000) * 60_000 + difference * 60_000;
}

export function uiMobileStandardStart(location: UiMobileClockInLocation, dayAt: number): number {
    return uiMobileTimeOnDay(location.standardTime, dayAt);
}

export function getUiMobileClockOutLocationExample(key: unknown): LocationResult {
    if (key == null || key === 'ast-2') {
        return { kind: 'inside', location: { name: 'AST 2', standardTime: '05:30' } };
    }
    return getUiMobileLocationExample(key);
}

export function formatUiMobileAttendanceTime(time: number): string {
    return businessTime.format(time).replace(':', '.');
}

export function createUiMobileClockIn(location: UiMobileClockInLocation, actualAt: number) {
    const effectiveAt = Math.max(actualAt, uiMobileStandardStart(location, actualAt));

    return {
        actualAt,
        effectiveAt,
        time: formatUiMobileAttendanceTime(effectiveAt),
        location: location.name,
    };
}
