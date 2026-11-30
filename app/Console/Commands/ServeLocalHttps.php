<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

class ServeLocalHttps extends Command
{
    protected $signature = 'drivehub:https {--host= : IPv4 LAN laptop} {--port=8443} {--cert-port=8444} {--laragon=C:/laragon} {--php-cgi=127.0.0.1:9003} {--stop}';

    protected $description = 'Jalankan HTTPS lokal DriveHub memakai Nginx dan PHP Laragon';

    public function handle(): int
    {
        if (! app()->environment('local', 'testing') || PHP_OS_FAMILY !== 'Windows') {
            $this->error('Perintah ini hanya untuk pengembangan lokal Windows.');

            return self::FAILURE;
        }
        $host = (string) ($this->option('host') ?: gethostbyname(gethostname()));
        $port = filter_var($this->option('port'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1024, 'max_range' => 65535]]);
        $certPort = filter_var($this->option('cert-port'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1024, 'max_range' => 65535]]);
        $upstream = (string) $this->option('php-cgi');
        $cgiPort = filter_var(substr($upstream, strrpos($upstream, ':') + 1), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if (! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || ! preg_match('/^(10\.|192\.168\.|172\.(1[6-9]|2[0-9]|3[01])\.|127\.)/', $host) || ! $port || ! $certPort || $port === $certPort || ! $cgiPort || ! preg_match('/^127\.0\.0\.1:[0-9]{2,5}$/', $upstream)) {
            $this->error('Gunakan IPv4 LAN/loopback, dua port berbeda (1024–65535), dan PHP CGI pada 127.0.0.1.');

            return self::FAILURE;
        }
        $root = str_replace('\\', '/', rtrim((string) $this->option('laragon'), '/\\'));
        $candidates = glob($root.'/bin/nginx/*/nginx.exe');
        usort($candidates, fn (string $left, string $right): int => version_compare(basename(dirname($right)), basename(dirname($left))));
        $nginx = $candidates[0] ?? '';
        $openssl = $root.'/bin/git/mingw64/bin/openssl.exe';
        $directory = str_replace('\\', '/', storage_path('app/private/local-https'));
        $pid = is_file($directory.'/nginx.pid') ? trim(file_get_contents($directory.'/nginx.pid')) : '';
        $running = ctype_digit($pid) && (int) $pid > 0 ? $this->ownsProcess((int) $pid, $nginx, $directory) : false;
        if (! is_file($nginx) || ! is_file($openssl)) {
            $this->error('Nginx dan OpenSSL Git Laragon belum ditemukan. Periksa --laragon.');

            return self::FAILURE;
        }
        if ($this->option('stop')) {
            if ($running) {
                $this->runProcess([$nginx, '-p', $directory.'/', '-c', $directory.'/nginx.conf', '-s', 'quit']);
            }
            $this->info('Server HTTPS lokal DriveHub dihentikan.');

            return self::SUCCESS;
        }
        if (is_file(public_path('hot')) || ! is_file(public_path('build/manifest.json'))) {
            $this->error('Hentikan npm run dev dan jalankan npm run build terlebih dahulu.');

            return self::FAILURE;
        }
        $socket = @fsockopen('127.0.0.1', (int) substr($upstream, strrpos($upstream, ':') + 1), $errorCode, $errorMessage, 2);
        if (! $socket) {
            $this->error('PHP CGI belum berjalan pada '.$upstream.'. Jalankan Laragon terlebih dahulu.');

            return self::FAILURE;
        }
        fclose($socket);
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        foreach (['logs', 'temp'] as $child) {
            if (! is_dir($directory.'/'.$child)) {
                mkdir($directory.'/'.$child, 0700, true);
            }
        }
        $opensslConfig = $directory.'/openssl.cnf';
        file_put_contents($opensslConfig, "[req]\ndistinguished_name=dn\n[dn]\n[ca]\nbasicConstraints=critical,CA:TRUE\nkeyUsage=critical,keyCertSign,cRLSign\n[server]\nbasicConstraints=critical,CA:FALSE\nkeyUsage=critical,digitalSignature,keyEncipherment\nextendedKeyUsage=serverAuth\nsubjectAltName=DNS:localhost,IP:127.0.0.1,IP:".$host."\n");
        if (! is_file($directory.'/ca.crt')) {
            $this->runProcess([$openssl, 'req', '-x509', '-newkey', 'rsa:3072', '-nodes', '-sha256', '-days', '1825', '-subj', '/CN=AST DriveHub Local Development CA', '-config', $opensslConfig, '-extensions', 'ca', '-keyout', $directory.'/ca.key', '-out', $directory.'/ca.crt']);
        }
        $this->runProcess([$openssl, 'req', '-new', '-newkey', 'rsa:2048', '-nodes', '-sha256', '-subj', '/CN=AST DriveHub Local', '-config', $opensslConfig, '-keyout', $directory.'/server.key', '-out', $directory.'/server.csr']);
        $this->runProcess([$openssl, 'x509', '-req', '-in', $directory.'/server.csr', '-CA', $directory.'/ca.crt', '-CAkey', $directory.'/ca.key', '-CAcreateserial', '-days', '365', '-sha256', '-extfile', $opensslConfig, '-extensions', 'server', '-out', $directory.'/server.crt']);
        $this->runProcess([$openssl, 'verify', '-CAfile', $directory.'/ca.crt', $directory.'/server.crt']);
        if (! is_file($directory.'/ca.mobileconfig')) {
            $this->runProcess([$openssl, 'x509', '-in', $directory.'/ca.crt', '-outform', 'DER', '-out', $directory.'/ca.der']);
            $certificate = base64_encode(file_get_contents($directory.'/ca.der'));
            $profileId = (string) Str::uuid();
            $payloadId = (string) Str::uuid();
            $profile = <<<PLIST
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0"><dict>
<key>PayloadType</key><string>Configuration</string>
<key>PayloadVersion</key><integer>1</integer>
<key>PayloadIdentifier</key><string>id.co.ast.drivehub.local</string>
<key>PayloadUUID</key><string>{$profileId}</string>
<key>PayloadDisplayName</key><string>AST DriveHub Local HTTPS</string>
<key>PayloadContent</key><array><dict>
<key>PayloadType</key><string>com.apple.security.root</string>
<key>PayloadVersion</key><integer>1</integer>
<key>PayloadIdentifier</key><string>id.co.ast.drivehub.local.ca</string>
<key>PayloadUUID</key><string>{$payloadId}</string>
<key>PayloadDisplayName</key><string>AST DriveHub Local Development CA</string>
<key>PayloadContent</key><data>{$certificate}</data>
</dict></array></dict></plist>
PLIST;
            file_put_contents($directory.'/ca.mobileconfig', $profile);
        }

        $config = <<<'NGINX'
worker_processes 1;
error_log "{dir}/error.log";
pid "{dir}/nginx.pid";
events { worker_connections 256; }
http {
    include "{nginx-dir}/conf/mime.types";
    default_type application/octet-stream;
    access_log off;
    server {
        listen {host}:{port} ssl;
        {loopback-tls}
        server_name localhost {host};
        root "{public}";
        index index.php;
        ssl_certificate "{dir}/server.crt";
        ssl_certificate_key "{dir}/server.key";
        ssl_protocols TLSv1.2 TLSv1.3;
        ssl_ciphers HIGH:!aNULL:!MD5;
        add_header Permissions-Policy "geolocation=(self)" always;
        add_header X-Content-Type-Options nosniff always;
        location / { try_files $uri $uri/ /index.php?$query_string; }
        location = /index.php {
            include "{nginx-dir}/conf/fastcgi_params";
            fastcgi_param SCRIPT_FILENAME "{public}/index.php";
            fastcgi_pass {upstream};
        }
        location ~ /\. { deny all; }
        location ~* \.(php|phtml|phar)$ { return 404; }
    }
    server {
        listen {host}:{cert-port};
        {loopback-cert}
        server_name localhost {host};
        location = /ca.crt {
            alias "{dir}/ca.crt";
            default_type application/x-x509-ca-cert;
            add_header Content-Disposition 'attachment; filename="AST-DriveHub-Local-CA.crt"';
        }
        location = /ca.mobileconfig {
            alias "{dir}/ca.mobileconfig";
            default_type application/x-apple-aspen-config;
        }
        location / { return 404; }
    }
}
NGINX;
        file_put_contents($directory.'/nginx.conf', strtr($config, [
            '{dir}' => $directory, '{nginx-dir}' => str_replace('\\', '/', dirname($nginx)),
            '{host}' => $host, '{port}' => (string) $port, '{cert-port}' => (string) $certPort,
            '{public}' => str_replace('\\', '/', public_path()), '{upstream}' => $upstream,
            '{loopback-tls}' => $host === '127.0.0.1' ? '' : 'listen 127.0.0.1:'.$port.' ssl;',
            '{loopback-cert}' => $host === '127.0.0.1' ? '' : 'listen 127.0.0.1:'.$certPort.';',
        ]));
        $this->runProcess([$nginx, '-p', $directory.'/', '-c', $directory.'/nginx.conf', '-t']);
        if ($running) {
            $this->runProcess([$nginx, '-p', $directory.'/', '-c', $directory.'/nginx.conf', '-s', 'reload']);
        } else {
            $quote = fn (string $value): string => "'".str_replace("'", "''", $value)."'";
            $arguments = '"-p",'.$quote('"'.$directory.'/"').',"-c",'.$quote('"'.$directory.'/nginx.conf"');
            $script = 'Start-Process -WindowStyle Hidden -FilePath '.$quote($nginx).' -ArgumentList @('.$arguments.') -WorkingDirectory '.$quote($directory);
            $this->runProcess(['powershell.exe', '-NoProfile', '-NonInteractive', '-Command', $script]);
        }
        if (! $this->ready($nginx, $directory, $host, (int) $port, (int) $certPort)) {
            $this->error('Server HTTPS belum siap. Periksa konflik port dan '.$directory.'/error.log.');

            return self::FAILURE;
        }
        $this->info('HTTPS: https://'.$host.':'.$port);
        $this->line('Android CA: http://'.$host.':'.$certPort.'/ca.crt');
        $this->line('iPhone profile: http://'.$host.':'.$certPort.'/ca.mobileconfig');
        $this->line('Percayai CA ini pada perangkat pengujian sebelum membuka HTTPS. Kunci privat tetap di storage/app/private/local-https.');
        $fingerprint = new Process([$openssl, 'x509', '-in', $directory.'/ca.crt', '-noout', '-fingerprint', '-sha256']);
        $fingerprint->mustRun();
        $this->line(trim($fingerprint->getOutput()));

        return self::SUCCESS;
    }

    private function ownsProcess(int $pid, string $nginx, string $directory): bool
    {
        $script = 'Get-CimInstance Win32_Process -Filter "ProcessId = '.$pid.'" | Select-Object ExecutablePath,CommandLine | ConvertTo-Json -Compress';
        $process = new Process(['powershell.exe', '-NoProfile', '-NonInteractive', '-Command', $script]);
        $process->mustRun();
        $details = json_decode(trim($process->getOutput()), true);
        if (! $details) {
            return false;
        }
        $executable = strtolower(str_replace('\\', '/', (string) ($details['ExecutablePath'] ?? '')));
        $command = strtolower(str_replace('\\', '/', (string) ($details['CommandLine'] ?? '')));
        $prefix = preg_quote(strtolower($directory), '~');
        $ownsPrefix = preg_match('~(?:^|\s)-p\s+"?'.$prefix.'/"?(?:\s|$)~', $command) === 1;
        $ownsConfig = preg_match('~(?:^|\s)-c\s+"?'.$prefix.'/nginx\.conf"?(?:\s|$)~', $command) === 1;
        if ($executable !== strtolower(str_replace('\\', '/', $nginx)) || ! $ownsPrefix || ! $ownsConfig) {
            throw new \RuntimeException('PID HTTPS mengarah ke proses lain. Perintah dihentikan tanpa mengirim sinyal.');
        }

        return true;
    }

    private function ready(string $nginx, string $directory, string $host, int $port, int $certPort): bool
    {
        $context = stream_context_create(['ssl' => ['cafile' => $directory.'/ca.crt', 'verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host, 'capture_peer_cert' => true]]);
        $expectedCertificate = openssl_x509_fingerprint(file_get_contents($directory.'/server.crt'), 'sha256');
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $pid = is_file($directory.'/nginx.pid') ? trim(file_get_contents($directory.'/nginx.pid')) : '';
            if (ctype_digit($pid) && (int) $pid > 0 && $this->ownsProcess((int) $pid, $nginx, $directory)) {
                $socket = @stream_socket_client('tls://'.$host.':'.$port, $errorCode, $errorMessage, 1, STREAM_CLIENT_CONNECT, $context);
                if ($socket) {
                    $peerCertificate = stream_context_get_params($socket)['options']['ssl']['peer_certificate'] ?? null;
                    $certificateMatches = $peerCertificate && $expectedCertificate !== false && hash_equals($expectedCertificate, openssl_x509_fingerprint($peerCertificate, 'sha256'));
                    stream_set_timeout($socket, 2);
                    fwrite($socket, "GET /up HTTP/1.1\r\nHost: ".$host.':'.$port."\r\nConnection: close\r\n\r\n");
                    $status = fgets($socket);
                    fclose($socket);
                    $certificate = @file_get_contents('http://'.$host.':'.$certPort.'/ca.crt', false, stream_context_create(['http' => ['timeout' => 2]]));
                    if ($certificateMatches && is_string($status) && str_contains($status, ' 200 ') && $certificate !== false && hash_equals(hash_file('sha256', $directory.'/ca.crt'), hash('sha256', $certificate))) {
                        return true;
                    }
                }
            }
            usleep(200000);
        }

        return false;
    }

    /** @param list<string> $arguments */
    private function runProcess(array $arguments): void
    {
        (new Process($arguments, base_path(), timeout: 30))->mustRun();
    }
}
