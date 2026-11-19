import type { TripEventType } from '@/types/trip';
export const TRIP_EVENT_LABELS: Record<TripEventType, string> = {
    visit: 'Titik / kegiatan perjalanan',
    'end-driver': 'Sopir menyelesaikan Trip',
    'management-drop': 'Management turun di tujuan kunjungan',
    'final-location-changed': 'Rencana lokasi akhir diubah',
    created: 'Trip dibuat',
    'start-security': 'Security mengonfirmasi keberangkatan',
    'start-guest': 'Guest naik mobil',
    'start-management': 'Management menyetujui',
    'drive-in': 'Drive In',
    'guest-drop': 'Guest turun mobil',
    'end-security': 'Security mengakhiri Trip',
    'end-management': 'Management turun terakhir · Trip selesai',
    'exception-start': 'Drive In tanpa scan',
    'exception-end': 'Selesai tanpa scan',
};
