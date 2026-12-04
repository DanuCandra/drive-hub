<?php

namespace App;

use SensitiveParameter;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;

class SmtpConnection
{
    public function check(string $host, int $port, string $encryption, ?string $username, #[SensitiveParameter] ?string $password): ?string
    {
        $transport = $this->transport($host, $port, $encryption, $username, $password);
        try {
            $transport->start();

            return null;
        } catch (TransportExceptionInterface $e) {
            if (in_array($e->getCode(), [432, 454, 504, 530, 534, 535, 538], true) && $username !== null) {
                return 'Autentikasi SMTP gagal. Periksa nama pengguna, kata sandi, dan mode enkripsi.';
            }

            return 'Koneksi SMTP gagal. Periksa host, port, mode enkripsi, dan sertifikat server.';
        } finally {
            $transport->stop();
        }
    }

    public function transport(string $host, int $port, string $encryption, ?string $username, #[SensitiveParameter] ?string $password): EsmtpTransport
    {
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            $host = '['.$host.']';
        }

        $transport = new class($host, $port, $encryption === 'tls') extends EsmtpTransport
        {
            private bool $upgradedToTls = false;

            private bool $authenticated = false;

            public function start(): void
            {
                parent::start();
                if ($this->isAutoTls() && ! $this->upgradedToTls) {
                    $this->stop();
                    throw new TransportException('Server SMTP tidak mendukung STARTTLS.');
                }
                if ($this->getUsername() !== '' && ! $this->authenticated) {
                    $this->stop();
                    throw new TransportException('Server SMTP tidak menawarkan autentikasi.', 504);
                }
            }

            public function stop(): void
            {
                parent::stop();
                $this->upgradedToTls = false;
                $this->authenticated = false;
            }

            public function executeCommand(#[SensitiveParameter] string $command, array $codes): string
            {
                $response = parent::executeCommand($command, $codes);
                $this->upgradedToTls = $this->upgradedToTls || $command === "STARTTLS\r\n";
                $this->authenticated = $this->authenticated || $codes === [235];

                return $response;
            }
        };

        $transport->setAutoTls($encryption === 'starttls')->setRequireTls($encryption !== 'none');
        if ($username !== null && $encryption !== 'none') {
            $transport->setUsername($username)->setPassword($password ?? '');
        }
        /** @var SocketStream $stream */
        $stream = $transport->getStream();
        $stream->setTimeout(4)->setStreamOptions(['ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT,
        ]]);

        return $transport;
    }
}
