# AST DriveHub — Tech Stack & Arsitektur Teknis (Web-First)

> **Status:** LIVING DOCUMENT / DRAFT — dapat berubah setelah meeting, uji coba, development, dan deployment.
> **Tanggal acuan:** 13 November 2026  
> **Untuk:** AI Agent Codex / tim pengembang IT PT AST Indonesia  
> **Fokus saat ini:** **FULL WEB terlebih dahulu. Android APK/PWA/TWA DITUNDA sampai ada instruksi eksplisit dari pemilik proyek.**

---

## 1. Tujuan dokumen

Dokumen ini menjadi **panduan arsitektur dan pilihan teknologi**, bukan instruksi agar seluruh fitur langsung diimplementasikan sekaligus. Codex harus:

1. Mengembangkan **satu project/repository Laravel** sebagai rumah bagi backend Laravel dan frontend Vue.
2. Menggunakan **Vue 3 Single-Page Application (SPA)** sebagai frontend utama; **tidak menggunakan Inertia.js**.
3. Merancang aplikasi dengan prinsip **REST API-first**, agar kelak API yang sama bisa melayani klien lain (misalnya Android native atau desktop) tanpa mengubah business logic inti.
4. Untuk **fase saat ini**, mengerjakan **frontend web mockup yang interaktif menggunakan mock data**, bukan membangun backend, database bisnis, autentikasi produksi, atau GPS/QR sungguhan sebelum diminta.
5. Menjadikan dokumen business flow terbaru sebagai sumber aturan operasional. Jika ada pertentangan antara dokumen lama dan instruksi terbaru pengguna, **instruksi terbaru mengungguli dokumen ini**. Tandai keputusan yang masih perlu konfirmasi, jangan diam-diam mengunci kebijakan.

**Batasan eksplisit:** Jangan mengonfigurasi, memasang, membuat, atau build **PWA, Trusted Web Activity (TWA), Bubblewrap, Android wrapper/APK, Android Studio, Android SDK**, dan jangan memasang service worker/manifest PWA atas inisiatif sendiri. Semua itu disimpan sebagai **future consideration** saja sampai pengguna memerintahkan.

## 2. Keputusan arsitektur utama

```text
ast-drivehub/                              # SATU project Laravel
├── Backend: Laravel (future REST API)
│   ├── Authentication + Authorization
│   ├── Business logic: Attendance, Trip, Approval, Verification
│   ├── Database, Jobs, Notifications, Audit
│   └── /api/v1/*
│
├── Frontend: Vue 3 SPA di resources/js/
│   ├── Vue Router
│   ├── Pinia
│   ├── Services/Repositories
│   ├── Mock data adapter (FASE SEKARANG)
│   └── Axios/HTTP API adapter (FASE BACKEND NANTI)
│
└── Satu domain, satu deployment web
    ├── PC/Laptop browser
    ├── Android browser
    └── iPhone browser

    [DI MASA DEPAN, BELUM DIEKSEKUSI]
    └── PWA / Android APK wrapper TWA (jika diperintahkan)
```

**Prinsip:** Laravel tetap dapat me-render satu Blade *shell* untuk memuat bundle SPA Vue, tetapi **data bisnis dan aksi domain** nantinya melalui REST API JSON, bukan Inertia page props. Vue Router menangani route frontend. `routes/web.php` menyiapkan route masuk/fallback SPA dengan hati-hati agar tidak menimpa `/api/*`, endpoint auth, dan asset.

**API-first bukan berarti membuat dua proyek terpisah.** Semua source backend dan frontend tetap dalam satu repository.

## 3. Tech stack yang dipilih

### 3.1 Core

| Lapisan | Teknologi pilihan | Status / fungsi |
|---|---|---|
| Backend framework | **Laravel 13** | Target backend, sekarang project skeleton |
| PHP runtime | **PHP 8.5** | Target runtime; pastikan kompatibilitas dependensi |
| Frontend | **Vue 3 (Composition API) + TypeScript** | Digunakan mulai fase mockup |
| Frontend architecture | **SPA, tanpa Inertia.js** | Keputusan utama |
| Build | **Vite** + plugin Vue/Laravel | Digunakan mulai fase mockup |
| SPA routing | **Vue Router** | Dipakai untuk navigasi role dan guest |
| State | **Pinia** | State sesi demo, user/role simulasi, absensi/Trip |
| HTTP client | **Axios** | Disiapkan; real API aktif pada fase backend |
| Styling | **Tailwind CSS** | Digunakan pada frontend |
| UI components | **shadcn-vue** + komponen reusable sendiri | Pilihan UI, tidak mengikat business flow |
| Icon | **Lucide Vue Next** | Ikon antarmuka |
| Animation | **Motion for Vue** | Opsional/seperlunya, tidak menjadi syarat bisnis |

### 3.2 Backend & operasional (untuk fase berikutnya, BELUM diimplementasikan sekarang)

| Kebutuhan | Teknologi / pendekatan | Catatan |
|---|---|---|
| Database utama | **MySQL 8.x** (utamakan rilis LTS yang kompatibel, mis. 8.4) | Simpan data waktu, absensi, Trip, QR, approval, audit |
| API | **Laravel REST API** pada `/api/v1` | JSON request/response, versioning sejak awal |
| Autentikasi pengguna | **Laravel Sanctum** | SPA first-party via session/cookie + CSRF; future API client via token bila dibutuhkan |
| Hak akses | **spatie/laravel-permission** + Laravel Policies | Semua pemeriksaan hak akses tetap di server |
| Cache / Queue | **Redis** | Saat beban/fitur memerlukan; jangan dipaksakan saat mockup |
| Background task | **Laravel Queue + Scheduler** | Rekap otomatis, pekerjaan tertunda, notifikasi |
| Realtime (jika dibutuhkan) | **Laravel Reverb + Laravel Echo** | Sinkronisasi approval/status Trip; bisa mulai polling sederhana |
| Ekspor Excel | **Laravel Excel** | Rekap harian, bulanan, Time Card |
| Ekspor PDF | **Laravel DomPDF** (atau alternatif valid) | Time Card / laporan bila disepakati |
| Audit & log | Laravel events/domain audit + tabel audit | Data asli harus tetap dipertahankan |
| Server production | **Ubuntu 24.04 LTS + Nginx + PHP-FPM + aaPanel** | Target deployment, sesuaikan infrastruktur AST |
| Worker production | **Supervisor/systemd** | Untuk queue/realtime jika telah digunakan |

Jangan menambah sistem layanan terpisah/microservices, message broker baru, atau infrastruktur kompleks tanpa kebutuhan terukur dan persetujuan.

### 3.3 QR dan lokasi

| Kebutuhan | Teknologi | Perilaku |
|---|---|---|
| Pembuatan QR di frontend | **qrcode.vue** | Menampilkan QR Trip dalam mockup; token aman pada fase backend |
| Pemindaian QR | **html5-qrcode** atau satu scanner browser yang teruji | Pilih salah satu, hindari dua library scanner sekaligus |
| GPS saat tindakan | **Browser Geolocation API (`getCurrentPosition`)** | Ambil posisi ketika action: absen, scan, Drive In, konfirmasi, dll. |
| Geofence | Perhitungan jarak server + akurasi GPS | Master lokasi/radius dikelola GA/IT pada fase backend |
| Tampilan titik GPS | **MapLibre GL JS** | Marker event lokasi; opsional untuk halaman analisis |
| Data peta | Tile provider berbasis **OpenStreetMap** / penyedia sesuai lisensi | Perhatikan kebijakan kapasitas dan atribusi |

**Perubahan kebutuhan yang harus dihormati:** **Tidak ada continuous live tracking, background GPS tracking, pengumpulan koordinat tiap beberapa detik, route playback, atau polyline jejak aktual perjalanan ala Gojek/Grab.** Lokasi hanya dikumpulkan **saat pengguna mengklik aksi relevan**. Riwayat lokasi berupa **titik-titik event**, bukan bukti rute penuh.

Dalam mockup, titik GPS **SIMULASI** dan tidak boleh dipresentasikan sebagai koordinat aktual. Setelah integrasi backend, simpan minimal waktu server, lokasi, tingkat akurasi, user/aktor, jenis aksi, dan referensi Trip/Attendance.

## 4. Role dan perangkat yang dilayani web

Aplikasi tetap **satu frontend Vue** dengan *layout berdasarkan role*, bukan hanya berdasarkan lebar layar.

| Aktor | Akses | Orientasi web |
|---|---|---|
| **Driver** | Login | Mobile-only, juga ketika dibuka di desktop |
| **Management** | Login | Mobile-only, untuk scan/konfirmasi dan aktivitas yang ditetapkan |
| **Passenger Guest** | Tanpa akun | Mobile-only untuk scan naik/turun sesuai jenis Trip |
| **Security** | Login | Dashboard operasional PC/desktop di pos; pemindaian QR harus tetap bisa diakses dari perangkat berkamera yang disetujui |
| **GA** | Login | Dashboard desktop/admin |
| **IT** | Login / Super Admin | Dashboard desktop/admin, hak akses tertinggi |

Passenger Guest adalah **alur akses**, bukan role akun tetap. Detail alur tiap jenis Trip berbeda (misal penjemputan pimpinan bagian tidak memerlukan scan Passenger). Referensi detail ada di business flow living document.

**Website yang sama harus bisa diakses dari** desktop browser, Android browser, dan Safari iPhone. Android APK **belum dikerjakan**.

## 5. Struktur kode yang direkomendasikan

Struktur boleh disesuaikan Codex bila ada alasan jelas, namun tanggung jawab modul harus tetap terpisah.

```text
ast-drivehub/
├── app/                                 # Laravel, digunakan penuh nanti
│   ├── Http/
│   │   ├── Controllers/Api/V1/         # Endpoint API ketika fase backend
│   │   ├── Requests/                    # Form Request validation
│   │   └── Resources/                   # JSON API Resource
│   ├── Models/
│   ├── Policies/
│   ├── Services/                       # Domain/business services
│   └── Jobs/
├── routes/
│   ├── web.php                          # SPA shell, auth web bila perlu
│   └── api.php                          # Endpoint /api/v1 (NANTI)
├── resources/
│   ├── views/app.blade.php              # Vue SPA entry shell
│   ├── css/
│   └── js/
│       ├── app.ts
│       ├── router/
│       ├── layouts/
│       ├── pages/
│       │   ├── auth/
│       │   ├── driver/
│       │   ├── management/
│       │   ├── passenger-guest/
│       │   ├── security/
│       │   ├── ga/
│       │   └── it/
│       ├── components/
│       │   ├── ui/
│       │   ├── attendance/
│       │   ├── trip/
│       │   ├── qr/
│       │   └── map/
│       ├── stores/
│       ├── services/
│       │   ├── contracts/              # Abstraksi service/repository
│       │   ├── mock/                   # FASE SEKARANG
│       │   └── api/                    # FASE BERIKUTNYA
│       ├── mocks/
│       ├── types/
│       ├── composables/
│       └── utils/
├── tests/                                # Unit + feature test nantinya
├── package.json
├── composer.json
└── vite.config.ts
```

Direktori contoh `app/Services`, `services/api`, dan `routes/api.php` **tidak berarti harus dibangun sekarang**. Boleh dibuat setelah implementasi backend dimulai.

## 6. Kontrak antara frontend dan backend

- Definisikan **TypeScript types/interfaces** untuk AttendanceSession, Trip, BusinessTrip, Vehicle, Location, QRApproval, PassengerConfirmation, GPSActionPoint, Verification, Adjustment, dan TimeCard. Ini **kontrak data awal**, bukan skema database final.
- Frontend menggunakan **service/repository interface** agar halaman tidak tahu apakah data berasal dari mock JSON atau HTTP API.
- Data service mock menyimulasikan latensi ringan, loading, error, role permission, dan transisi status.
- Ketika backend dibangun, ganti implementasi adapter ke Axios tanpa menulis ulang halaman.
- REST API versioning: `/api/v1`, format JSON, respons validation error konsisten, pagination/filter untuk daftar yang besar.
- Operasi penting (Clock IN, Drive In, QR approval, Trip complete, GA adjustment) dibuat **idempotent/anti-duplikasi** jika perlu pada backend.
- Waktu final dan otorisasi tindakan diperiksa **server**, tidak mempercayai jam HP, data GPS klaim mentah, atau state Vue.
- Gunakan transaksi database dan *state-transition validation* untuk menghindari dua Trip aktif sekaligus atau approval scan yang dipakai berulang.

**Autentikasi saat backend:** browser first-party memakai **Sanctum SPA cookie + CSRF**, bukan menyimpan token login sensitif di `localStorage`. Kalau kelak benar-benar membuat klien native lain, gunakan strategi token yang sesuai dan tetap server-side authorization. Akun Management dan Guest QR memiliki aturan akses yang berbeda.

## 7. Ruang lingkup Phase 1 — Frontend WEB Mockup (SEKARANG)

**HARUS dilakukan:**

1. Setup project Laravel yang sudah ada/akan dibuat dengan Vue 3 + TypeScript + Vite + Vue Router + Pinia.
2. Buat frontend web fungsional untuk seluruh role/alur saat ini berdasarkan business flow terbaru.
3. Gunakan **mock user, mock trip, mock attendance, mock vehicle, mock shift/location**, dan simulasi QR/GPS.
4. Sediakan **role switcher/demo login** agar stakeholder dapat mendemonstrasikan alur end-to-end tanpa database.
5. Semua tombol utama dalam mockup harus menunjukkan perubahan status/hasil simulasi (bukan hanya dekorasi).
6. Tampilkan data riwayat, durasi kerja harian/bulanan, durasi Trip, rekap, alasan pengecualian, review GA/IT, dan audit simulasi sesuai kebutuhan.
7. Sediakan simulasi kasus Normal Duty, penjemputan pimpinan bagian, pengantaran antar AST, Management, Business Trip dengan banyak sub-Trip, scan Guest, exception tanpa scan, dan absensi lintas hari.
8. Buat komponen web yang nantinya tetap dapat digunakan setelah REST API aktif.

**JANGAN dilakukan dalam fase ini tanpa izin:**

- Migrasi database bisnis, models produksi, controllers REST API produksi, autentikasi nyata, akses kamera/QR asli, atau pemanggilan geolocation perangkat tanpa kebutuhan eksplisit.
- Menyatakan data demo sebagai absensi/approval sungguhan.
- Membuat APK, mengonfigurasi PWA/TWA, memasang Bubblewrap/service worker/manifest, atau build Android.
- Membuat live tracking GPS atau histori rute kontinu.
- Menganggap aturan HR/GA sebagai final jika belum disetujui.

Untuk presentasi mockup, data simulasi boleh disimpan sementara pada state browser atau mekanisme persistensi demo lokal jika membantu; jangan simpan rahasia pengguna, dan beri kemampuan reset data demo.

## 8. Ruang lingkup Phase 2 — Backend + REST API (NANTI)

Fase ini **baru dimulai atas instruksi pengguna setelah frontend disetujui**.

Urutan implementasi yang masuk akal:

1. Database, relasi inti, master lokasi/geofence, shift, kendaraan, user, role/permission.
2. Login, session, autentikasi SPA, otorisasi backend; mekanisme Guest QR terpisah.
3. Absensi Driver, aturan efektif mulai kerja, pengecualian, lintas hari, rekap.
4. Business Trip induk + Trip operasional; QR start/end dan scan aktor yang tepat.
5. GPS event-based/geofence saat action, validasi akurasi, exception handling.
6. Analisis GA/IT, komentar, approval, koreksi jam, audit log immutable.
7. Time Card, ekspor, rekap harian/bulanan, monitoring/real-time bila diperlukan.
8. Hardening keamanan, automated testing, staging, deployment production.

Jangan menganggap semua poin sebagai keputusan kebijakan yang sudah final: implementasi harus mengikuti revisi business flow terbaru.

## 9. Testing & kualitas kode

| Area | Pilihan |
|---|---|
| Frontend unit tests | **Vitest + Vue Test Utils** (saat diperlukan) |
| Backend tests | **Pest** atau PHPUnit, gunakan satu standar secara konsisten |
| Type checking | **TypeScript strict** + `vue-tsc` |
| Lint / format | **ESLint + Prettier** (konfigurasi kompatibel) |
| PHP code style | **Laravel Pint** |
| Static analysis PHP | **Larastan/PHPStan** saat backend mulai berkembang |
| End-to-end | **Playwright** untuk alur kritis (fase berikutnya) |

Alur kritis yang wajib diuji setelah implementasi: Clock IN sesuai shift/geofence, Clock IN dini hari dengan alasan, approval Security, scan Management/Guest, status Trip, blok Trip aktif ganda, Clock OUT lintas hari, perhitungan kerja vs Trip, koreksi GA dan audit, serta Business Trip multi-hari. Pastikan jam efektif dan data timestamp asli tidak tertukar.

## 10. Keamanan, privasi, dan audit

- Semua production endpoint melalui **HTTPS**; jangan kirim GPS/QR token melalui koneksi tidak aman.
- QR Trip nantinya memakai identifier/token acak yang tak mudah ditebak dan dibatasi masa aktif/scope/aksi; validasi anti-replay di server. Jangan menyimpan identitas pribadi sensitif secara terbuka dalam payload QR.
- Guest scanning hanya boleh mengakses aksi Trip yang disetujui, bukan histori Trip lain.
- Role/permission di server; tidak cukup menyembunyikan tombol di Vue.
- Koordinat rumah management/driver adalah informasi sensitif: batasi akses per role, tampilkan seperlunya, terapkan retensi sesuai kebijakan AST.
- Simpan **timestamp mentah**, koordinat saat action, aktor, dan approval asli; revisi GA/IT dibuat sebagai **nilai terpisah dengan reason + audit trail**, tidak menimpa bukti awal.
- Rekap gaji/Time Card berdasarkan **durasi kerja yang diakui** dan verifikasi, **bukan total durasi Trip**.
- Status approval operasional QR berbeda dengan status verifikasi administratif GA.

## 11. Deployment web yang dituju

Ketika menuju staging/production (bukan keharusan di tahap mockup):

- **Ubuntu 24.04 LTS + aaPanel + Nginx + PHP-FPM**.
- Laravel dan Vue SPA di-deploy sebagai **satu aplikasi web/domain**.
- Root Nginx mengarah ke folder `public/` Laravel, bukan root repository.
- `APP_DEBUG=false` dan rahasia environment tidak dimasukkan ke source control.
- Build aset Vite saat pipeline deployment.
- MySQL dan Redis dapat berada di server yang sama maupun terpisah, tergantung operasional.
- Queue worker, scheduler, Reverb dipasang **hanya ketika fitur memerlukannya**.
- Backup database, observability, dan rollback perlu dibuat sebelum produksi.

**Tidak perlu menginstal Java/JDK, Android SDK, Bubblewrap, Android Studio, atau mengatur TWA saat deployment web biasa.**

## 12. PWA + TWA / APK Android — DEFERRED, JANGAN EKSEKUSI

Keinginan jangka panjang: website yang sama dapat dibuka oleh browser Android atau dibungkus sebagai APK, sementara iPhone menggunakan browser. Teknologi yang **dipertimbangkan untuk masa depan** adalah PWA + Trusted Web Activity dengan Bubblewrap, tetapi **belum menjadi pekerjaan saat ini**.

> **BLOCKER EKSEKUSI:** Harus menunggu instruksi langsung pemilik proyek. Sampai ada perintah baru, Codex **tidak boleh** menambahkan Web App Manifest, service worker, offline caching PWA, Android project, Bubblewrap, signing key, Digital Asset Links, maupun paket APK/AAB.

Frontend web dan REST API-first yang dibangun sekarang sengaja dibuat tetap kompatibel dengan rencana masa depan, **tanpa perlu mengerjakan rencana itu hari ini**.

## 13. Kebijakan perubahan dokumen (Living Document)

- Semua pilihan stack ini adalah **rekomendasi kerja saat ini**, bukan keputusan permanen 100%.
- Jika pengguna mengubah teknologi atau prioritas saat development/meeting GA/IT, **perbarui dokumen ini beserta alasan, tanggal, dan komponen yang terpengaruh**.
- Jangan membuang kebutuhan baru hanya karena berbeda dari arsitektur yang tertulis sebelumnya.
- Pisahkan label keputusan: `CURRENT` (dipakai sekarang), `PLANNED` (fase berikutnya), `OPTIONAL`, `DEFERRED`, `TBD`, `SUPERSEDED`.
- Bila instruksi baru meniadakan keputusan lama, tandai keputusan lama sebagai `SUPERSEDED` dan jangan implementasikan lagi.
- Jangan membuat backend produksi, GPS kontinu, atau APK berdasarkan asumsi tanpa instruksi tegas.

### Ringkasan keputusan yang berlaku

| Keputusan | Status |
|---|---|
| Satu project Laravel + frontend Vue 3 SPA | `CURRENT` |
| Full web terlebih dahulu | `CURRENT` |
| Frontend mockup dengan mock data sebelum backend | `CURRENT` |
| Tidak memakai Inertia.js | `CURRENT` |
| REST API-first `/api/v1` untuk backend nantinya | `PLANNED` |
| GPS hanya saat action, tanpa continuous tracking | `CURRENT` |
| Laravel Sanctum, MySQL, Redis, Reverb, Queue sesuai fase | `PLANNED` |
| APK Android / PWA / TWA / Bubblewrap | `DEFERRED — NO EXECUTION` |
| Aturan bisnis, kebijakan GA, detail skema data | `LIVING / dapat berubah` |

## 14. Referensi resmi untuk verifikasi kompatibilitas

- Laravel 13 release notes: https://laravel.com/framework/docs/13.x/releases
- Laravel 13 deployment: https://laravel.com/framework/docs/13.x/deployment
- Laravel Sanctum: https://laravel.com/framework/docs/sanctum
- Vue: https://vuejs.org/
- Vue Router: https://router.vuejs.org/
- Pinia: https://pinia.vuejs.org/
- MapLibre GL JS: https://maplibre.org/maplibre-gl-js/docs/

> Saat menjalankan instalasi, baca dokumentasi paket terkini dan cek kompatibilitas Composer/NPM terhadap versi yang terpasang. Hindari mengunci versi patch hanya berdasarkan dokumen ini.

---

**Petunjuk singkat untuk Codex:**

> Baca dokumen business flow living terbaru sebelum mengerjakan fitur. Gunakan dokumen ini sebagai referensi teknologi. Bangun **web-only frontend Vue 3 SPA di dalam satu project Laravel**, gunakan mock data terlebih dahulu, dan rancang abstraksi untuk REST API Laravel yang baru akan dibuat pada fase selanjutnya. **Jangan gunakan Inertia.js. Jangan mengerjakan APK/PWA/TWA sampai pengguna memerintahkan.** Jika ada revisi dari pemilik proyek atau meeting GA, ikuti keputusan terbaru dan perbarui dokumen ini, bukan memaksakan keputusan lama.
