import { escapeTableText as escape } from './admin-datatables';

export function comparisonLabel(comparison) {
    if (comparison?.status === 'late' && comparison?.reviewed) return ['Wajar', 'success'];
    const reasons = {
        missing_clock_out: 'Absen Pulang belum tercatat',
        missing_dropoff: 'Konfirmasi turun belum ada',
        missing_location: 'Lokasi pulang belum pasti',
        missing_standard: 'Standar belum tersedia',
        invalid_order: 'Urutan waktu perlu diperiksa',
    };
    const labels = {
        late: ['Lebih lambat', 'warning'],
        within: [comparison?.deviation_minutes === 0 ? 'Sesuai standar' : 'Dalam batas', 'success'],
        unconfigured: ['Batas belum diatur', 'secondary'],
        pending: ['Belum Absen Pulang', 'secondary'],
        cancelled: ['Dibatalkan', 'secondary'],
        unavailable: [reasons[comparison?.reason] ?? 'Belum dapat dibandingkan', 'secondary'],
    };
    return labels[comparison?.status] ?? ['Belum dapat dibandingkan', 'secondary'];
}
export function signedMinutes(value) {
    return value === null || value === undefined ? '—' : `${value > 0 ? '+' : ''}${value} menit`;
}
export function comparisonBadge(comparison) {
    const [label, tone] = comparisonLabel(comparison);
    const icon = comparison?.needs_attention
        ? '<i class="icon-base ti tabler-alert-triangle icon-16px me-1" aria-hidden="true"></i>'
        : '';
    const delta =
        comparison?.deviation_minutes == null
            ? ''
            : `<small class="text-body-secondary d-block mt-1">${escape(signedMinutes(comparison.deviation_minutes))}</small>`;
    return `<span class="badge bg-label-${tone}">${icon}${escape(label)}</span>${delta}`;
}
