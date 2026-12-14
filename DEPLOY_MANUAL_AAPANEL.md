# Panduan Deploy & Update Manual AST DriveHub (aaPanel)

> Ganti `/www/wwwroot/drivehub.domainanda.com` dengan path folder website Anda di aaPanel.

---

## Bagian 1 — Deploy Pertama Kali (Dari Kosong)

### 1. Buat Website di aaPanel
- Buka **Website → PHP Project → Add site**, isi domain, pilih **PHP 8.5**, Database: **No database**.
- Masuk **Settings** website tersebut:
  - **Site directory → Running directory**: ubah ke **`/public`**, lalu **Save**.
  - **URL rewrite**: pilih **`laravel5`**, lalu **Save**.
  - **Config**: tambahkan blok ini agar `.env` dan `.git` tidak bisa diakses lewat browser:
    ```nginx
    location ~ /\.(?!well-known).* {
        deny all;
    }
    ```

### 2. Masuk Folder Website & Bersihkan File Bawaan aaPanel
Menghapus file default aaPanel (`index.html`, `404.html`, `.user.ini`) supaya folder siap di-clone.

```bash
cd /www/wwwroot/drivehub.domainanda.com
chattr -i .user.ini
rm -rf index.html 404.html .htaccess .user.ini
```

### 3. Clone Kode dari GitHub
Mengunduh seluruh source code project dari branch `main` ke folder website.

```bash
git clone -b main https://github.com/DanuCandra/drive-hub.git .
```

Tandai folder ini aman untuk Git dan abaikan perubahan permission file agar nanti tidak konflik saat update:

```bash
git config --global --add safe.directory /www/wwwroot/drivehub.domainanda.com
git config core.fileMode false
```

### 4. Buat & Isi File `.env`
Menyalin template konfigurasi lalu mengeditnya sesuai domain dan database server.

```bash
cp .env.example .env
nano .env
```

Isi bagian penting berikut di `.env`:

**Untuk Produksi (SQL Server PT AST):**
```dotenv
APP_NAME="AST DriveHub"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://drivehub.domainanda.com
TRUSTED_PROXIES=*

APP_LOCALE=id
APP_FALLBACK_LOCALE=en
APP_MAINTENANCE_DRIVER=file
BCRYPT_ROUNDS=12

LOG_CHANNEL=stack
LOG_STACK=single
LOG_LEVEL=warning

DB_CONNECTION=sqlsrv
DB_HOST=192.168.x.x
DB_PORT=1433
DB_DATABASE=DRIVER_HUB
DB_USERNAME=isi_username_sqlsrv
DB_PASSWORD="isi_password_sqlsrv"
DB_ENCRYPT=true
DB_TRUST_SERVER_CERTIFICATE=true
DB_LOGIN_TIMEOUT=15

SESSION_DRIVER=file
SESSION_LIFETIME=720
SESSION_ENCRYPT=true
SESSION_PATH=/
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

BROADCAST_CONNECTION=log
FILESYSTEM_DISK=local
QUEUE_CONNECTION=sync
CACHE_STORE=file

MAIL_MAILER=log
MAIL_FROM_NAME="${APP_NAME}"
VITE_APP_NAME="${APP_NAME}"
```

*(Jika memakai **SQLite**, ganti bagian `DB_*` menjadi ini lalu buat file kosongnya:)*
```dotenv
DB_CONNECTION=sqlite
DB_DATABASE=/www/wwwroot/drivehub.domainanda.com/database/drivehub.sqlite
DB_FOREIGN_KEYS=true
```
```bash
touch /www/wwwroot/drivehub.domainanda.com/database/drivehub.sqlite
```

### 5. Install Library PHP (Composer)
Mengunduh semua library backend Laravel versi produksi (tanpa paket dev).

```bash
composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist
```

### 6. Generate `APP_KEY`
Membuat kunci enkripsi aplikasi (cukup dijalankan **sekali saja** saat pertama kali deploy).

```bash
/www/server/php/85/bin/php artisan key:generate --force
```

### 7. Install Library JS & Build Tampilan Frontend
Mengunduh paket frontend lalu mengompilasi CSS/JS produksi ke folder `public/build`.

```bash
npm ci --no-audit --no-fund
npm run build
```

### 8. Migrasi Database & Buat Akun Admin IT Pertama
Membuat seluruh tabel di database, lalu membuat akun Admin IT pertama dengan password aman.

```bash
/www/server/php/85/bin/php artisan migrate --force
/www/server/php/85/bin/php artisan drivehub:create-admin
```

### 9. Siapkan Folder Storage & Atur Permission Keamanan
Mengubah pemilik file ke user web server (`www`) dan membatasi hak akses file agar aman.

Buat folder runtime jika belum ada:
```bash
mkdir -p storage/app/private/attendance-reports storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
```

Ubah pemilik folder aplikasi ke `www:www`:
```bash
chown -R www:www app bootstrap config database public resources routes storage vendor .env artisan
```

Atur permission standar file & folder kode (hanya dibaca web server):
```bash
find app bootstrap config database public resources routes vendor -type d -exec chmod 755 {} +
find app bootstrap config database public resources routes vendor -type f -exec chmod 644 {} +
chmod 755 artisan
chmod -R 755 vendor/bin
```

Kunci ketat `.env` dan `.git` (tidak boleh dibaca user lain):
```bash
chmod 600 .env
chmod -R go-rwx .git
```

Beri izin tulis untuk `storage` dan `bootstrap/cache` (wajib untuk log, session, cache, dan ekspor laporan):
```bash
find storage bootstrap/cache -type d -exec chmod 775 {} +
find storage bootstrap/cache -type f -exec chmod 664 {} +
```

*(Khusus jika memakai **SQLite**, beri izin tulis juga pada folder & file database-nya:)*
```bash
chmod 775 database
chmod 660 database/drivehub.sqlite
```

### 10. Optimasi Cache Laravel
Membuat cache konfigurasi, route, dan view supaya aplikasi berjalan cepat.

```bash
/www/server/php/85/bin/php artisan optimize:clear
/www/server/php/85/bin/php artisan optimize
```

### 11. Pasang Supervisor di aaPanel (Jadwal Email Laporan)
Agar pengiriman email laporan harian & bulanan berjalan otomatis di latar belakang.

Buka **aaPanel → App Store → Supervisor Manager → Add Daemon**, isi:
- **Name**: `drivehub-report-scheduler`
- **Run User**: `www`
- **Processes**: `1`
- **Process directory**: `/www/wwwroot/drivehub.domainanda.com`
- **Start command**: `/www/server/php/85/bin/php artisan schedule:work`

Pastikan statusnya **`RUNNING`**.

---

## Bagian 2 — Cara Update Manual Saat Ada Perubahan di GitHub

Jalankan langkah berikut berurutan lewat Terminal/SSH server.

### 1. Masuk Folder Website
```bash
cd /www/wwwroot/drivehub.domainanda.com
```

### 2. Aktifkan Mode Maintenance Singkat
Menampilkan halaman maintenance sementara selama proses update berlangsung.

```bash
/www/server/php/85/bin/php artisan down --retry=60 --refresh=15
```

### 3. Tarik Kode Terbaru dari GitHub
Mengambil perubahan terbaru dari branch `main` (file `.env`, `storage`, dan database lokal tetap aman tidak terhapus).

```bash
git fetch origin main
git reset --hard origin/main
```

### 4. Update Library PHP
- **Jika ada perubahan paket di `composer.lock`** (menambah/update library PHP):
  ```bash
  composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist
  ```
- **Jika TIDAK ada perubahan paket PHP** (cukup perbarui daftar class agar cepat):
  ```bash
  composer dump-autoload --optimize --no-dev --no-interaction
  ```

### 5. Update & Build Tampilan Frontend
- **Hanya jalankan ini jika `package.json` / `package-lock.json` berubah** (atau folder `node_modules` belum ada):
  ```bash
  npm ci --no-audit --no-fund
  ```
- **Build ulang CSS/JS produksi** (jalankan setiap ada perubahan tampilan, Blade, JS, atau CSS):
  ```bash
  npm run build
  ```

### 6. Jalankan Migrasi Database (Jika Ada Tabel/Kolom Baru)
Aman dijalankan berulang kali; jika tidak ada migrasi baru, data tetap aman.

```bash
/www/server/php/85/bin/php artisan migrate --force
```

> **Jangan** jalankan `migrate:fresh` di server produksi karena akan menghapus semua data!

### 7. Segarkan Cache Laravel
Memastikan konfigurasi, route, dan view memakai versi kode terbaru.

```bash
/www/server/php/85/bin/php artisan optimize:clear
/www/server/php/85/bin/php artisan optimize
```

### 8. Rapikan Kepemilikan & Permission File Baru
Memastikan file baru hasil update dan hasil build tetap bisa dibaca web server `www`.

```bash
chown -R www:www app bootstrap/cache config database public resources routes storage vendor
chmod 600 .env
```

### 9. Hidupkan Web Kembali & Restart Supervisor
Membuka kembali akses web dan memuat ulang scheduler agar memakai kode PHP terbaru.

```bash
/www/server/php/85/bin/php artisan up
/www/server/php/85/bin/php artisan queue:restart
supervisorctl restart drivehub-report-scheduler:*
supervisorctl status drivehub-report-scheduler:*
```

*(Jika `supervisorctl` gagal karena path config, restart langsung lewat tombol **Restart** di **aaPanel → Supervisor Manager**.)*

---

## Troubleshooting Cepat

- **Error `Unable to locate file in Vite manifest`** → jalankan `npm run build` lalu `/www/server/php/85/bin/php artisan view:clear`.
- **Error `Permission denied` di `storage/logs`** → jalankan:
  ```bash
  chown -R www:www storage bootstrap/cache
  find storage bootstrap/cache -type d -exec chmod 775 {} +
  find storage bootstrap/cache -type f -exec chmod 664 {} +
  ```
- **Error `419 Page Expired` saat login (di balik Nginx Proxy Manager)** → pastikan di `.env` ada `TRUSTED_PROXIES=*`, `APP_URL=https://...`, `SESSION_SECURE_COOKIE=true`, lalu jalankan:
  ```bash
  /www/server/php/85/bin/php artisan optimize:clear
  /www/server/php/85/bin/php artisan optimize
  ```
- **Error `The HOME or COMPOSER_HOME environment variable must be set`** → jalankan `export HOME=/root COMPOSER_HOME=/root/.composer COMPOSER_ALLOW_SUPERUSER=1` lalu ulangi perintah `composer`.
