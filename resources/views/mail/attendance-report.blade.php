<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $reportTitle }}</title>
</head>
<body style="margin:0;background:#f3f5f7;color:#263342;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f3f5f7;">
    <tr><td align="center" style="padding:24px 12px;">
        <!--[if mso]><table role="presentation" width="600" align="center"><tr><td><![endif]-->
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background:#ffffff;border:1px solid #dde4eb;">
            <tr><td style="padding:20px 24px;background:#183153;color:#ffffff;">
                <strong style="font-size:20px;line-height:1.2;">DriveHub</strong><br>
                <span style="font-size:12px;color:#d7e3f0;letter-spacing:1px;">PT AST INDONESIA</span>
            </td></tr>
            <tr><td style="padding:24px;">
                <h1 style="margin:0 0 4px;color:#183153;font-size:23px;line-height:1.25;">{{ $reportTitle }}</h1>
                <p style="margin:0 0 24px;color:#47576a;">{{ $reportDate }}{{ $monthly ? '' : ' · WIB' }}</p>
                @if ($reportSummary['total'] > 0)
                    <table width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;font-size:14px;">
                        @if ($monthly)
                            <tr><th scope="row" align="left" style="padding:10px 0;border-top:1px solid #dde4eb;font-weight:normal;">Driver tercatat</th><td align="right" style="padding:10px 0 10px 12px;border-top:1px solid #dde4eb;font-weight:bold;">{{ $reportSummary['driver_count'] }}</td></tr>
                        @endif
                        <tr><th scope="row" align="left" style="padding:10px 0;border-top:1px solid #dde4eb;font-weight:normal;">Absensi selesai</th><td align="right" style="padding:10px 0 10px 12px;border-top:1px solid #dde4eb;font-weight:bold;">{{ $reportSummary['completed'] }}</td></tr>
                        <tr><th scope="row" align="left" style="padding:10px 0;border-top:1px solid #dde4eb;font-weight:normal;">Belum absen pulang</th><td align="right" style="padding:10px 0 10px 12px;border-top:1px solid #dde4eb;font-weight:bold;">{{ $reportSummary['open'] }}</td></tr>
                        <tr><th scope="row" align="left" style="padding:10px 0;border-top:1px solid #dde4eb;font-weight:normal;">Perlu ditinjau</th><td align="right" style="padding:10px 0 10px 12px;border-top:1px solid #dde4eb;font-weight:bold;">{{ $reportSummary['flagged'] }}</td></tr>
                        <tr><th scope="row" align="left" style="padding:10px 0;border-top:1px solid #dde4eb;border-bottom:1px solid #dde4eb;font-weight:normal;">Total waktu kerja</th><td align="right" style="padding:10px 0 10px 12px;border-top:1px solid #dde4eb;border-bottom:1px solid #dde4eb;color:#183153;font-weight:bold;">{{ $totalWork }}</td></tr>
                    </table>
                @else
                    <p style="margin:0;color:#47576a;">Belum ada absensi tercatat pada {{ $monthly ? 'periode' : 'tanggal' }} laporan.</p>
                @endif
                <h2 style="margin:24px 0 4px;color:#183153;font-size:15px;">Lampiran Excel</h2>
                <p style="margin:0;font-size:13px;color:#47576a;overflow-wrap:anywhere;word-break:break-word;">{{ $filename }}</p>
                @if ($monthly)
                    <p style="margin:8px 0 0;font-size:13px;color:#47576a;">Setiap lembar driver memuat rincian harian dan total waktu kerja tiap bulan.</p>
                @endif
                @if ($reportSummary['flagged'] > 0)
                    <p style="margin:8px 0 0;font-size:13px;color:#47576a;">Baris merah menandai selisih pulang yang perlu ditinjau.</p>
                @endif
            </td></tr>
            <tr><td style="padding:14px 24px;border-top:1px solid #dde4eb;background:#fafbfc;color:#47576a;font-size:12px;">Dikirim otomatis oleh AST DriveHub.</td></tr>
        </table>
        <!--[if mso]></td></tr></table><![endif]-->
    </td></tr>
</table>
</body>
</html>
