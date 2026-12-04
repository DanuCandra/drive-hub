DriveHub · PT AST INDONESIA

{{ $reportTitle }}
{{ $reportDate }}{{ $monthly ? '' : ' (WIB)' }}

@if ($reportSummary['total'] > 0)
@if ($monthly)
Driver tercatat {{ $reportSummary['driver_count'] }}
@endif
Absensi selesai {{ $reportSummary['completed'] }}
Belum absen pulang {{ $reportSummary['open'] }}
Perlu ditinjau {{ $reportSummary['flagged'] }}
Total waktu kerja {{ $totalWork }}
@else
Belum ada absensi tercatat pada {{ $monthly ? 'periode' : 'tanggal' }} laporan.
@endif

Lampiran Excel
{{ $filename }}
@if ($monthly)
Setiap lembar driver memuat rincian harian dan total waktu kerja tiap bulan.
@endif
@if ($reportSummary['flagged'] > 0)
Baris merah menandai selisih pulang yang perlu ditinjau.
@endif

Dikirim otomatis oleh AST DriveHub.
