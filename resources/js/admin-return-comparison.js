import { escapeTableText as escape } from './admin-datatables';

function comparisonLabel(comparison) {
    if (comparison?.status === 'late' && comparison?.reviewed) return ['Wajar', 'success'];
    const reasons = {
        missing_clock_out: 'Absen Pulang belum tercatat',
        missing_dropoff: 'User turun belum tercatat',
        missing_location: 'Lokasi absen belum diketahui',
        missing_standard: 'Belum bisa dibandingkan',
        invalid_order: 'Urutan waktu perlu diperiksa',
    };
    const labels = {
        late: ['Lewat toleransi', 'danger'],
        pending_late: ['Belum absen pulang', 'danger'],
        within: ['Dalam toleransi', 'success'],
        unconfigured: ['Toleransi belum diatur', 'secondary'],
        pending: [
            comparison?.dropoff_at ? 'Belum absen pulang' : 'Menunggu User turun',
            'secondary',
        ],
        cancelled: ['Dibatalkan', 'secondary'],
        unavailable: [reasons[comparison?.reason] ?? 'Belum dapat dibandingkan', 'secondary'],
    };
    return labels[comparison?.status] ?? ['Belum dapat dibandingkan', 'secondary'];
}
export function comparisonSummary(comparison) {
    if (!comparison) return '';
    if (comparison.status === 'pending_late') {
        const duration =
            comparison.overdue_minutes === 0
                ? 'kurang dari 1 menit'
                : `${comparison.overdue_minutes} menit`;
        return `Lewat toleransi ${duration}`;
    }
    if (comparison.actual_minutes != null && (comparison.basis === 'MESS' || comparison.reason)) {
        return `Jeda ${comparison.actual_minutes} menit`;
    }
    if (comparison.deviation_minutes > 0) return `Selisih +${comparison.deviation_minutes} menit`;
    if (comparison.status === 'late') return 'Selisih kurang dari 1 menit';
    return '';
}
export function comparisonBadge(comparison, { showSummary = true } = {}) {
    if (!comparison || (!comparison.return_service_id && !comparison.clock_out_at))
        return '<span class="text-body-secondary">—</span>';
    const [label, tone] = comparisonLabel(comparison);
    const icon = comparison?.needs_attention
        ? '<i class="icon-base ti tabler-alert-triangle icon-16px me-1" aria-hidden="true"></i>'
        : '';
    const summary = showSummary ? comparisonSummary(comparison) : '';
    const delta = summary
        ? `<small class="text-body-secondary d-block mt-1">${escape(summary)}</small>`
        : '';
    return `<span class="badge bg-label-${tone}">${icon}${escape(label)}</span>${delta}`;
}
