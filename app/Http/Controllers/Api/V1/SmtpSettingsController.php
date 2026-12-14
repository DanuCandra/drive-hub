<?php

namespace App\Http\Controllers\Api\V1;

use App\AuditRecorder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SaveSmtpSettingsRequest;
use App\SmtpConnection;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class SmtpSettingsController extends Controller
{
    private const array CONNECTION_FIELDS = ['host', 'port', 'encryption', 'username'];

    public function show(): JsonResponse
    {
        return $this->response($this->publicSettings($this->settings()));
    }

    public function update(SaveSmtpSettingsRequest $request): JsonResponse
    {
        $settings = $this->validatedVersion($request);
        $fields = $request->safe()->only([...self::CONNECTION_FIELDS, 'from_name', 'from_address']);
        $fields['username'] ??= null;
        $fields['port'] = (int) $fields['port'];
        $password = $this->encryptedPassword($request->validated(), $settings);

        $saved = DB::transaction(function () use ($fields, $settings, $password, $request): object {
            $updated = DB::table('smtp_settings')->where('id', $settings->id)->where('revision', $settings->revision)->update([
                ...$fields,
                'encrypted_password' => $password,
                'revision' => $settings->revision + 1,
                'updated_at' => now('UTC')->format('Y-m-d H:i:s.u'),
                'updated_by_user_id' => $request->user()->id,
            ]);
            abort_unless($updated === 1, 409, 'Pengaturan SMTP telah berubah. Muat ulang sebelum menyimpan.');
            $saved = $this->settings();
            AuditRecorder::record(
                action: 'smtp_settings.updated',
                request: $request,
                actor: $request->user(),
                subjectType: 'smtp_settings',
                beforeValues: $this->auditSettings($settings),
                afterValues: $this->auditSettings($saved),
            );

            return $saved;
        }, 3);

        return $this->response($this->publicSettings($saved));
    }

    public function test(SaveSmtpSettingsRequest $request, SmtpConnection $connection): JsonResponse
    {
        $settings = $this->validatedVersion($request);
        $input = $request->validated();
        $ciphertext = $this->encryptedPassword($input, $settings);
        try {
            $password = $ciphertext === null ? null : Crypt::decryptString($ciphertext);
        } catch (DecryptException) {
            throw ValidationException::withMessages(['password' => 'Isi kembali kata sandi SMTP.']);
        }
        $username = $input['username'] ?? null;
        $failure = $connection->check($input['host'], (int) $input['port'], $input['encryption'], $username, $password);
        AuditRecorder::record(
            action: 'smtp_settings.tested',
            request: $request,
            actor: $request->user(),
            subjectType: 'smtp_settings',
            afterValues: array_filter([
                'host' => $input['host'],
                'port' => (int) $input['port'],
                'encryption' => $input['encryption'],
                'from_address' => $input['from_address'] ?? null,
                'status' => $failure === null ? 'Berhasil' : 'Gagal',
                'error_message' => $failure,
            ], static fn (mixed $value): bool => $value !== null),
        );
        if ($failure !== null) {
            return response()->json(['message' => $failure], 422)->header('Cache-Control', 'no-store, private');
        }

        return $this->response(['message' => $username === null ? 'Koneksi SMTP berhasil.' : 'Koneksi dan autentikasi SMTP berhasil.']);
    }

    private function settings(): object
    {
        return DB::table('smtp_settings')->where('id', 1)->sole();
    }

    private function validatedVersion(SaveSmtpSettingsRequest $request): object
    {
        $settings = $this->settings();
        abort_unless((int) $settings->revision === (int) $request->validated('revision'), 409, 'Pengaturan SMTP telah berubah. Muat ulang sebelum melanjutkan.');

        return $settings;
    }

    /** @param array<string, mixed> $input */
    private function encryptedPassword(#[SensitiveParameter] array $input, object $settings): ?string
    {
        $username = $input['username'] ?? null;
        $password = $input['password'] ?? null;
        if ($username === null) {
            if ($password !== null) {
                throw ValidationException::withMessages(['username' => 'Isi nama pengguna saat memakai kata sandi SMTP.']);
            }

            return null;
        }

        if ($password !== null) {
            return Crypt::encryptString($password);
        }

        if ($settings->encrypted_password !== null
            && strcasecmp($settings->host ?? '', $input['host']) === 0
            && (int) $settings->port === (int) $input['port']
            && $settings->encryption === $input['encryption']
            && $settings->username === $username) {
            return $settings->encrypted_password;
        }

        throw ValidationException::withMessages(['password' => 'Isi kata sandi untuk sambungan SMTP ini.']);
    }

    /** @return array<string, mixed> */
    private function publicSettings(object $settings): array
    {
        return $this->auditSettings($settings) + ['username' => $settings->username, 'revision' => (int) $settings->revision];
    }

    /** @return array<string, mixed> */
    private function auditSettings(object $settings): array
    {
        return [
            'host' => $settings->host, 'port' => (int) $settings->port, 'encryption' => $settings->encryption,
            'from_address' => $settings->from_address, 'from_name' => $settings->from_name,
            'has_password' => $settings->encrypted_password !== null,
        ];
    }

    /** @param array<string, mixed> $data */
    private function response(array $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store, private');
    }
}
