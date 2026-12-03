export type GpsFailure =
    'insecure' | 'unsupported' | 'denied' | 'timeout' | 'unavailable' | 'cancelled';
export class GpsReadError extends Error {
    kind: GpsFailure;
    constructor(kind: GpsFailure) {
        super(kind);
        this.kind = kind;
    }
}
export interface GpsFix {
    latitude: number;
    longitude: number;
    accuracy_meters: number;
    captured_at: string;
}
export interface LocationCheck {
    clock_in_opens_at: string | null;
    clock_in_available: boolean;
    early_clock_in_available: boolean;
    status: 'inside' | 'outside' | 'uncertain' | 'unconfigured';
    location: {
        id: string;
        name: string;
        type: 'AST' | 'MESS';
        distance_meters: number;
        radius_meters: number;
        inside_radius: boolean;
        accuracy_overlaps_boundary: boolean;
    } | null;
    accuracy_meters: number;
    captured_at: string;
    checked_at: string;
    valid_for_seconds: number;
    attendance_recorded: false;
}
export function readGps(
    secure: boolean,
    geolocation: Pick<Geolocation, 'getCurrentPosition'> | undefined,
    signal: AbortSignal,
): Promise<GpsFix> {
    if (!secure) return Promise.reject(new GpsReadError('insecure'));
    if (!geolocation) return Promise.reject(new GpsReadError('unsupported'));
    if (signal.aborted) return Promise.reject(new GpsReadError('cancelled'));
    return new Promise((resolve, reject) => {
        let finished = false;
        function finish(fix?: GpsFix, error?: GpsReadError): void {
            if (finished) return;
            finished = true;
            signal.removeEventListener('abort', cancelled);
            if (error) reject(error);
            else resolve(fix!);
        }
        function cancelled(): void {
            finish(undefined, new GpsReadError('cancelled'));
        }
        signal.addEventListener('abort', cancelled, { once: true });
        try {
            geolocation.getCurrentPosition(
                (position) => {
                    const { latitude, longitude, accuracy } = position.coords;
                    if (
                        ![latitude, longitude, accuracy, position.timestamp].every(
                            Number.isFinite,
                        ) ||
                        latitude < -90 ||
                        latitude > 90 ||
                        longitude < -180 ||
                        longitude > 180 ||
                        accuracy < 0 ||
                        position.timestamp < 0
                    ) {
                        finish(undefined, new GpsReadError('unavailable'));
                        return;
                    }
                    finish({
                        latitude,
                        longitude,
                        accuracy_meters: accuracy,
                        captured_at: new Date(position.timestamp).toISOString(),
                    });
                },
                (error) =>
                    finish(
                        undefined,
                        new GpsReadError(
                            error.code === 1
                                ? 'denied'
                                : error.code === 3
                                  ? 'timeout'
                                  : 'unavailable',
                        ),
                    ),
                { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 },
            );
        } catch {
            finish(undefined, new GpsReadError('unavailable'));
        }
    });
}
export const gpsMessages: Record<GpsFailure, { title: string; message: string }> = {
    insecure: {
        title: 'GPS memerlukan HTTPS',
        message: 'Buka aplikasi melalui HTTPS untuk membaca lokasi di HP.',
    },
    unsupported: {
        title: 'GPS tidak tersedia',
        message: 'Buka aplikasi dengan browser yang mendukung lokasi.',
    },
    denied: {
        title: 'Izin lokasi ditolak',
        message: 'Aktifkan izin lokasi di browser, lalu coba lagi.',
    },
    timeout: {
        title: 'GPS belum terbaca',
        message: 'Pindah ke tempat yang lebih terbuka, lalu coba lagi.',
    },
    unavailable: { title: 'Lokasi belum ditemukan', message: 'Aktifkan lokasi HP dan coba lagi.' },
    cancelled: {
        title: 'Pemeriksaan dihentikan',
        message: 'Periksa lokasi kembali saat diperlukan.',
    },
};

export function gpsTimeToLive(
    validForSeconds: number,
    requestStarted: number,
    received: number,
): number {
    if (![validForSeconds, requestStarted, received].every(Number.isFinite)) return 0;
    return Math.max(0, validForSeconds * 1000 - Math.max(0, received - requestStarted));
}
