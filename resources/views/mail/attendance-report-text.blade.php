DriveHub · PT AST INDONESIA

{{ $reportTitle }}
{{ $reportDate }}{{ $monthly ? '' : ' (WIB)' }}

@if ($reportSummary['total'] > 0)
@if ($monthly)
Driver tercatat {{ $reportSummary['driver_count'] }}
@endif
Absensi selesai {{ $reportSummary['completed'] }}
Belum absen pulang {{ $reportSummary['open'] }}
Total waktu kerja {{ $totalWork }}
@else
Belum ada absensi tercatat pada {{ $monthly ? 'periode' : 'tanggal' }} laporan.
@endif

Lampiran Excel
{{ $filename }}

Dikirim otomatis oleh AST DriveHub.
