<?php

namespace App;

use App\Mail\AttendanceReportMail;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\View\Factory;
use Illuminate\Mail\Mailer;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class ReportEmailSender
{
    public function __construct(private SmtpConnection $connection, private Factory $views, private Dispatcher $events) {}

    public function configured(): bool
    {
        return DB::table('smtp_settings')->where('id', 1)->whereNotNull(['host', 'from_address'])->exists();
    }

    /** @return array{message_id: ?string, error: ?string, retryable: bool} */
    public function send(object $delivery): array
    {
        $settings = DB::table('smtp_settings')->find(1);
        if (! $settings?->host || ! $settings?->from_address) {
            return $this->failure('Server SMTP belum dikonfigurasi.', true);
        }
        if (! Storage::disk('local')->exists($delivery->file_path)) {
            return $this->failure('Lampiran Excel tidak tersedia.');
        }
        try {
            $password = $settings->encrypted_password === null ? null : Crypt::decryptString($settings->encrypted_password);
        } catch (DecryptException) {
            return $this->failure('Kata sandi SMTP tersimpan tidak dapat dibaca.');
        }

        $mail = new AttendanceReportMail(
            substr($delivery->period_start, 0, 10),
            json_decode($delivery->parameters, true, flags: JSON_THROW_ON_ERROR)['summary'],
            basename($delivery->file_path),
            $delivery->file_path,
            $delivery->report_type === 'monthly' ? substr($delivery->period_end, 0, 10) : null,
            $delivery->requested_by_user_id !== null,
        );
        $transport = $this->connection->transport($settings->host, (int) $settings->port, $settings->encryption, $settings->username, $password);
        $connected = false;
        try {
            $transport->start();
            $connected = true;
            $mailer = new Mailer('drivehub-'.$delivery->report_type.'-report', $this->views, $transport, $this->events);
            $mailer->alwaysFrom($settings->from_address, $settings->from_name);
            $sent = $mailer->to($delivery->email)->send($mail);

            return $sent ? ['message_id' => mb_substr($sent->getMessageId(), 0, 255), 'error' => null, 'retryable' => false]
                : $this->failure('Pengiriman dibatalkan sebelum diteruskan ke SMTP.');
        } catch (TransportExceptionInterface $exception) {
            $code = (int) $exception->getCode();
            $temporary = ($code >= 400 && $code < 500) || (! $connected && $code === 0);
            if ($connected && $code === 0) {
                return $this->failure('Status penerimaan SMTP tidak dapat dipastikan. Periksa server email.');
            }

            return $this->failure($connected ? 'Server SMTP menolak pengiriman laporan.' : 'Sambungan SMTP gagal.', $temporary);
        } finally {
            $transport->stop();
        }
    }

    /** @return array{message_id: null, error: string, retryable: bool} */
    private function failure(string $message, bool $retryable = false): array
    {
        return ['message_id' => null, 'error' => $message, 'retryable' => $retryable];
    }
}
