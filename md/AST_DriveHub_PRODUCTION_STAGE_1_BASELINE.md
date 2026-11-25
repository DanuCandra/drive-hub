# AST DriveHub — Tahap 1 Produksi: Acuan Implementasi

Tanggal: **22 November 2026**, Asia/Jakarta.  
Status: **Tahap 1 selesai untuk analisis dan acuan implementasi.** Fitur produksi belum diimplementasikan.  
Lingkup rilis: web absensi Driver/User serta dashboard desktop GA/IT.

Dokumen ini adalah keluaran Tahap 1 dari rencana 14 tahap produksi yang diminta pemilik project. Nomor tahap di sini berbeda dari tujuh tahap prototype sebelumnya. Penyelesaian dokumen ini tidak mengizinkan pelaksanaan tahap berikutnya, migration, seeding, atau perubahan data operasional.

## 1. Prioritas sumber dan batas pekerjaan

Urutan acuan bisnis:

1. Keputusan terbaru pemilik project, termasuk tiga jawaban pada 22 November 2026 di bagian 3.
2. [Rumus V5](AST_DriveHub_RUMUS_ABSENSI_AST_MESS_V5.md), khususnya sumber kejadian, formula, snapshot, serta koreksi.
3. [Business Flow V4](AST_DriveHub_BUSINESS_FLOW_V4_REFACTOR_TOTAL.md) pada bagian yang masih kompatibel.
4. [PRODUCT.md](../PRODUCT.md), prototype, migration, dan spreadsheet lama sebagai konteks serta bukti kondisi implementasi, bukan pengganti keputusan bisnis.

`AGENTS.md` tetap mengatur cara pengerjaan dan batas setiap tahap. Instruksi lama dalam dokumen yang membatasi pekerjaan pada prototype tidak membatalkan rencana produksi yang baru diminta; izin eksekusi saat ini tetap **hanya Tahap 1**.

Arsitektur dipertahankan: Laravel API, Vue 3 SPA dengan TypeScript, Vue Router, Pinia, Tailwind CSS, Vite, dan Microsoft SQL Server. Driver/User memakai portal mobile; GA/IT memakai dashboard desktop. Semua pekerjaan UI berikutnya wajib memakai Impeccable dan UI UX Pro Max bersama. Pemeriksaan browser hanya melalui browser bawaan ChatGPT.

Tahap ini membaca source, metadata database, dan hasil tes yang sudah tersedia. Tidak ada perubahan source aplikasi, dependency, konfigurasi koneksi, struktur tabel, atau isi database.

## 2. Kondisi awal yang terverifikasi

| Area                 | Kondisi pada audit ini                                                                                       | Implikasi                                                                                          |
| -------------------- | ------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------- |
| Runtime              | PHP 8.5.12, Laravel 13.42.0                                                                                  | Implementasi selanjutnya mengikuti versi terpasang.                                                |
| Frontend             | Vue 3.5.45, Router 4.6.4, Pinia 3.0.4, TypeScript 6.0.3, Tailwind 4.3.5, Vite 8.3.8                          | SPA yang ada dilanjutkan.                                                                          |
| Database aktif       | `sqlsrv`, database `DRIVER_HUB`                                                                              | Koneksi baca-saja berhasil; ini database lokal yang diaudit, bukan bukti kesiapan server produksi. |
| Migration tercatat   | 18 migration, batch terakhir 1                                                                               | Migration sudah tercatat sebelumnya; audit ini tidak menjalankannya.                               |
| Tabel                | 22 tabel pengguna SQL Server: 13 tabel domain dan 9 tabel fondasi termasuk `users` dan `migrations`          | Ada fondasi penyimpanan; belum berarti fitur backend tersedia.                                     |
| Constraint           | 33 foreign key `NO_ACTION`, seluruhnya aktif/trusted; 10 check constraint aktif/trusted                      | Penghapusan relasi tidak boleh menghilangkan histori berantai.                                     |
| NIK dan waktu        | `users.nik` adalah `nvarchar(50)` dengan unique index; timestamp kejadian/perhitungan memakai `datetime2(6)` | Nol awal NIK dan tanggal/waktu penuh dapat dipertahankan.                                          |
| Laravel routes       | 5 GET/HEAD aplikasi: `/`, `/login`, `/driver/{path?}`, `/user/{path?}`, `/review/{path?}`                    | Masih shell SPA; belum ada endpoint login maupun API operasional.                                  |
| Backend domain       | Model yang ada baru `User`; controller domain, policy, dan service absensi belum ada                         | Dibangun pada tahap backend yang sesuai.                                                           |
| Prototype aktif      | `services/prototype.ts` menyimpan data ke `localStorage`; role dan waktu dikelola frontend                   | Belum autentikasi produksi dan belum sinkron antarperangkat melalui server.                        |
| Dashboard GA/IT      | `DashboardPreviewPage.vue` adalah rancangan desktop statis dengan data contoh terpisah                       | Rancangan awal; bukan dashboard operasional yang sudah disetujui final.                            |
| Pemeriksaan saat ini | 163 tes frontend lulus; typecheck lulus; 4 tes SQL migration lulus, 60 assertion                             | Baseline regresi, bukan bukti seluruh acceptance produksi telah lulus.                             |

Metadata ringkas Boost menampilkan panjang beberapa `nvarchar` dalam byte dan presisi `datetime2` secara umum. Ukuran NIK 50 karakter dan skala timestamp 6 di atas diperiksa ulang melalui `sys.columns`/`sys.types`; check constraint melalui `sys.check_constraints`.

`routes/web.php` saat ini mengecualikan middleware session/CSRF untuk shell prototype. Pengaturan ini tidak boleh disalin sebagai perlindungan endpoint mutasi produksi. `User.php` juga belum memodelkan seluruh atribut NIK, role, status, dan relasi domain.

## 3. Keputusan baru yang sudah dikonfirmasi

| ID   | Keputusan pemilik project                                                                                                                            | Konsekuensi implementasi                                                                                                                                                                                          |
| ---- | ---------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| K-01 | Jika User lupa konfirmasi atau tidak ada internet, GA/IT boleh menetapkan waktu melalui koreksi beralasan; konfirmasi User tetap tercatat belum ada. | Koreksi boleh berangkat dari hasil otomatis yang `null`. Jangan membuat `BOARDED`/`DROPPED_OFF` palsu atau mengisi otomatis dari jadwal. Simpan waktu diakui, alasan, pelaku, waktu pengesahan, dan jejak revisi. |
| K-02 | GA pemeriksa utama permintaan perubahan jadwal; IT dapat menangani sebagai Super Admin.                                                              | Persetujuan/penolakan harus terotorisasi di server dan dapat diaudit. Waktu mulai berlakunya permintaan tetap mengikuti keputusan operasional pada bagian 9.                                                      |
| K-03 | Jika konfirmasi naik tidak ada tetapi GA/IT sudah mengesahkan waktu masuk sebagai pengecualian, layanan Pulang boleh dibuka.                         | Syarat pembuka Pulang menjadi **konfirmasi naik valid ATAU pengesahan pengecualian masuk oleh GA/IT**. Catatan Driver atau nilai waktu yang dikirim klien tidak cukup.                                            |

K-01 dan K-03 mengubah alur target produksi, bukan mengklaim prototype sudah mendukungnya. `reviseWorkTimes()` saat ini menolak koreksi sebelum waktu masuk/pulang lengkap; `canChooseReturn()` dan `confirmUserService()` masih menunggu bukti naik. Ketiganya perlu disesuaikan ketika tahap implementasinya dijalankan.

Pengesahan pengecualian tidak mengubah bukti menjadi lengkap. Sistem harus dapat membedakan **konfirmasi User ada/tidak ada**, **waktu sudah ditetapkan/belum**, dan **status review**. Waktu pulang yang ditetapkan GA/IT mengikuti K-01 dan tetap menyisakan penanda konfirmasi turun yang tidak ada.

## 4. Aturan bisnis yang menjadi acuan

| ID   | Aturan                                                                                                                                                                                                                                         |
| ---- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| B-01 | Login menggunakan **NIK dan password**. NIK adalah teks unik; email opsional dan bukan pengganti wajib NIK.                                                                                                                                    |
| B-02 | Empat peran aktif: Driver, User, GA, IT. User berarti penumpang/orang yang dilayani, sedangkan tabel `users` menyimpan seluruh akun.                                                                                                           |
| B-03 | Driver mempunyai kendaraan default, **satu default User untuk Berangkat dan Pulang**, asal kendaraan default, dan tujuan pulang default. Default adalah isian awal, bukan pembatas mutlak atau pasangan eksklusif dua arah.                    |
| B-04 | Driver boleh memilih kendaraan/User lain yang aktif dan sesuai layanan. Pemilihan tidak mengubah default master. Default Driver pada User merupakan relasi terpisah; tidak wajib saling eksklusif dengan default User Driver.                  |
| B-05 | AST/MESS pagi adalah **asal kendaraan**, bukan semata lokasi penumpang dijemput. Mobil dari MESS stay di tempat User; tidak ada tambahan perjalanan dari AST pada rumus masuk MESS.                                                            |
| B-06 | Pembaruan 23 November: daftar User mengikuti kelompok layanan AST/MESS. Penyiapan titik peta dan referensi lokasi MESS tertentu tidak wajib; konfigurasi cukup memakai kelompok User dan standar durasi. Referensi lokasi lama tetap dipertahankan sebagai data opsional. |
| B-07 | User Berangkat dan User Pulang boleh berbeda. Fase pulang memakai User dan standar fasenya sendiri, bukan otomatis standar User pagi.                                                                                                          |
| B-08 | Tujuan akhir pulang **AST atau MESS independen dari asal pagi**, terisi default, dan dapat diganti sebelum konfirmasi turun. Riwayat pergantiannya harus tersedia.                                                                             |
| B-09 | Tanggal layanan otomatis mengikuti hari pembuatan layanan di `Asia/Jakarta`; Driver tidak memilih tanggal. Sesi terbuka dilanjutkan melewati tengah malam, bukan ditutup otomatis atau diganti oleh sesi kosong hari berikutnya.               |
| B-10 | Model rilis awal mengikuti satu sesi harian per Driver dan satu User acuan per fase yang ada pada prototype/schema. Ini belum menetapkan aturan beberapa event acuan atau beberapa sesi terpisah pada hari yang sama.                          |
| B-11 | Memilih User mencatat aktor, waktu, kendaraan, lokasi, dan snapshot standar; menampilkan jadwal serta rencana berangkat. Aksi memilih bukan bukti mulai bekerja atau bukti Driver sudah tiba/berangkat.                                        |
| B-12 | Berangkat normal membutuhkan **Sudah naik** dari akun User yang dilayani. Tidak memerlukan konfirmasi Driver tiba atau konfirmasi User turun di AST pada pagi hari.                                                                            |
| B-13 | Pulang normal membutuhkan **Sudah turun** dari akun User pulang. Tidak menambahkan konfirmasi naik pulang, konfirmasi Driver kembali AST, atau persetujuan Security sebagai syarat baru.                                                       |
| B-14 | Pulang dibuka setelah B-12 terpenuhi atau K-03 disahkan GA/IT. Kedua jalur harus berlaku konsisten pada halaman, API, pemilihan User, dan penerimaan konfirmasi pulang.                                                                        |
| B-15 | Driver dapat menulis catatan opsional terpisah untuk Berangkat dan Pulang. Catatan tidak mengubah jam otomatis atau menyetujui pengecualian dengan sendirinya.                                                                                 |
| B-16 | Standar pergi/pulang dapat berbeda dan disimpan sebagai snapshot per fase, beserta versi dan masa berlaku. Perubahan master tidak menghitung ulang histori diam-diam.                                                                          |
| B-17 | Kejadian asli, hasil otomatis, dan waktu diakui/revisi merupakan tiga lapisan data berbeda. GA/IT boleh merevisi atau membuka kembali review dengan alasan dan histori sebelum/sesudah.                                                        |
| B-18 | User hanya melihat fase layanan miliknya dan permintaan miliknya. User pagi tidak mendapat akses fase pulang milik orang lain atau catatan internal Driver/GA.                                                                                 |
| B-19 | Konfirmasi berhasil setelah server menerima dan menyimpan aksi valid. Klik ganda, retry jaringan, request bersamaan, dan pergantian pilihan bersamaan dengan konfirmasi tidak boleh menghasilkan dua kejadian atau aktor yang salah.           |
| B-20 | GPS dicatat pada aksi jika tersedia; kegagalan/penolakan izin dicatat apa adanya. Tidak membuat koordinat palsu, tracking kontinu, atau aturan Clock IN radius dari flow lama. Proses review GPS gagal masih perlu kebijakan GA.               |
| B-21 | Permintaan jemput lebih awal menyimpan pemohon, tanggal, waktu referensi, waktu usulan, alasan, dan keputusan. Persetujuan GA/IT tidak mengganti formula berbasis kejadian aktual.                                                             |
| B-22 | Hasil belum tersedia memakai `null`, bukan nol atau jadwal yang dianggap sebagai kejadian. Durasi negatif/kejadian tidak konsisten ditolak atau ditandai untuk pemeriksaan, tanpa pemotongan diam-diam.                                        |

Penerapan filter pada fase pulang harus tetap menghormati B-07/B-08. Jangan menggunakan asal pagi sebagai penentu rumus pulang atau memaksa User pulang sama dengan User pagi. Detail perpindahan MESS dan pemilihan rute di tengah sesi tetap masuk keputusan terbuka.

### 4.1 Rumus dan contoh acuan

| Bagian          | Kondisi fase terkait          | Perhitungan                                                     |
| --------------- | ----------------------------- | --------------------------------------------------------------- |
| Masuk           | Asal pagi AST                 | Konfirmasi naik aktual − snapshot standar AST → User Berangkat  |
| Masuk           | Asal pagi MESS                | Konfirmasi naik aktual                                          |
| Pulang          | Tujuan akhir AST              | Konfirmasi turun aktual + snapshot standar User Pulang → AST    |
| Pulang          | Tujuan akhir MESS             | Konfirmasi turun aktual, **tanpa tambahan 15 menit**            |
| Durasi otomatis | Kedua hasil otomatis tersedia | Pulang otomatis − masuk otomatis                                |
| Durasi diakui   | Kedua waktu diakui tersedia   | Pulang diakui − masuk diakui; termasuk penetapan beralasan K-01 |

Contoh: jadwal 06:00, User naik **05:55**, standar pergi 30 menit → masuk AST **05:25**. Jadwal tidak membulatkan hasil menjadi 05:30. Pulang User lain turun **19:00** dengan standar kembali 45 menit → pulang AST **19:45**, atau **19:00** jika tujuan akhir MESS.

Gunakan tanggal/waktu utuh. Masuk Kamis 06:00 dan pulang Jumat 03:00 menghasilkan 21 jam, bukan −3 jam. Durasi tersebut belum otomatis merupakan lembur, gaji, atau durasi setelah potongan istirahat.

### 4.2 Alur utama dan pengecualian

```mermaid
flowchart TD
    A[Driver menyimpan layanan hari ini] --> B{Konfirmasi naik ada?}
    B -->|Ya| C[Hitung masuk AST atau MESS]
    B -->|Tidak| D[Menunggu konfirmasi masuk]
    D --> E{GA/IT mengesahkan pengecualian?}
    E -->|Belum| D
    E -->|Ya, dengan alasan| F[Tetapkan masuk diakui; konfirmasi tetap tidak ada]
    C --> G[Driver dapat memilih layanan Pulang]
    F --> G
    G --> H{Konfirmasi turun ada?}
    H -->|Ya| I[Hitung pulang sesuai tujuan akhir AST/MESS]
    H -->|Tidak| J[Menunggu konfirmasi atau penetapan GA/IT]
    J --> K[Tetapkan pulang diakui dengan alasan; bukti tetap tidak ada]
    I --> L[GA/IT meninjau hasil dan catatan]
    K --> L
    L --> M[Rekap waktu diakui dengan jejak audit]
```

Jalur J → K hanya terjadi setelah tindakan pengesahan GA/IT, bukan otomatis. Jika hasil otomatis masih sebagian `null`, penetapan diakui tidak mengisi lapisan otomatis tersebut. Membuka sesi Pulang bukan berarti absensi sudah diverifikasi final.

## 5. Matriks hak akses target

**Pembaruan pemilik project — 23 November 2026:** IT memegang seluruh kendali aplikasi sebagai Super Admin dan mengatur pemberian hak akses. Akses GA ditentukan per fitur dan tindakan (lihat, tambah, ubah, hapus sesuai kebutuhan modul). Akses GA pada matriks berikut merupakan kemampuan yang dapat diberikan, bukan izin otomatis untuk setiap akun GA. Menu/halaman dan kontrol mengikuti izin tersebut; server wajib memeriksa izin yang sama meskipun URL atau request dipanggil langsung. GA tidak dapat memberikan izin kepada dirinya sendiri. Tahap 5 menambahkan izin server attendance.view/edit/review melalui role_permissions tanpa izin GA bawaan. Panel/API pengelolaan izin dan penerapan ke modul lain masih tahap berikutnya; role tetap pada master lama belum dimigrasikan seluruhnya.

Matriks ini merupakan kontrak implementasi yang harus ditegakkan server, bukan gambaran keamanan prototype saat ini.

| Kemampuan                                           | Driver                                       | User                                         | GA                                                  | IT                                                  |
| --------------------------------------------------- | -------------------------------------------- | -------------------------------------------- | --------------------------------------------------- | --------------------------------------------------- |
| Login/logout dan mengganti password sendiri         | Sendiri                                      | Sendiri                                      | Sendiri                                             | Sendiri                                             |
| Menyiapkan/mengubah layanan dalam batas fase        | Sesi sendiri                                 | Tidak                                        | Melihat operasional; bukan bertindak sebagai Driver | Melihat operasional; bukan bertindak sebagai Driver |
| Mengonfirmasi naik/turun normal                     | Tidak                                        | Fase milik sendiri                           | Tidak menyamar sebagai User                         | Tidak menyamar sebagai User                         |
| Membaca histori                                     | Sesi sendiri                                 | Fase milik sendiri                           | Seluruh operasional absensi                         | Seluruh operasional absensi                         |
| Menulis kronologi Driver                            | Sesi sendiri                                 | Tidak                                        | Membaca/komentar review terpisah                    | Membaca/komentar review terpisah                    |
| Koreksi waktu diakui, termasuk bukti yang tidak ada | Tidak                                        | Tidak                                        | Ya, alasan dan audit wajib                          | Ya, alasan dan audit wajib                          |
| Mengesahkan pengecualian masuk untuk membuka Pulang | Tidak                                        | Tidak                                        | Ya                                                  | Ya                                                  |
| Verifikasi/membuka kembali review                   | Tidak                                        | Tidak                                        | Ya                                                  | Ya                                                  |
| Membuat/membatalkan permintaan jadwal               | Tidak                                        | Permintaan sendiri, sesuai batas status      | Meninjau                                            | Meninjau sebagai Super Admin                        |
| Menyetujui/menolak permintaan jadwal                | Tidak                                        | Tidak                                        | Pemeriksa utama                                     | Dapat menangani                                     |
| Master kendaraan, lokasi, Driver/User dan standar   | Membaca pilihan yang relevan                 | Membaca referensi milik sendiri              | Mengelola operasional                               | Mengelola                                           |
| Membuat akun Driver/User operasional                | Tidak                                        | Tidak                                        | Ya, sesuai proses pendataan yang diminta pemilik    | Ya                                                  |
| Memberikan role GA/IT atau konfigurasi teknis       | Tidak                                        | Tidak                                        | Tidak                                               | Ya                                                  |
| Membaca audit                                       | Hasil/koreksi yang relevan pada sesi sendiri | Informasi fase sendiri, tanpa audit internal | Audit operasional yang diperlukan                   | Audit keseluruhan                                   |
| Rekap/ekspor seluruh Driver                         | Tidak                                        | Tidak                                        | Ya                                                  | Ya                                                  |
| Mengubah/menghapus bukti asli agar sesuai hasil     | Tidak                                        | Tidak                                        | Tidak                                               | Tidak                                               |

Pemberian akses operasional kepada GA tidak mengizinkan peningkatan role akun menjadi GA/IT. Prosedur reset password oleh petugas, pembagian akses bila ada beberapa unit perusahaan, serta retensi histori perlu ditetapkan sebelum fitur terkait dirilis.

## 6. Pemetaan relasi dan kontrak data

### 6.1 Entitas yang sudah tersedia

| Entitas                    | Relasi utama dan kegunaan                                                                                                                                                      |
| -------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `users`                    | Semua akun; NIK, password, role, status aktif. Satu akun dapat direferensikan profil `drivers` atau `passengers` sesuai role. Konsistensi role/profil perlu validasi aplikasi. |
| `drivers`                  | `user_id` unik; default kendaraan, asal, tujuan pulang, dan `default_passenger_id`.                                                                                            |
| `passengers`               | Profil orang yang dilayani; `user_id` unik, default Driver, kelompok asal, dan lokasi penjemputan.                                                                             |
| `vehicles`                 | Identitas/plat unik dan status aktif; bukan tabel status ready/cuci/servis.                                                                                                    |
| `locations`                | Lokasi AST/MESS dan referensi koordinat. Keberadaan `radius_meters` tidak mengaktifkan kembali geofence Clock IN.                                                              |
| `service_standards`        | Milik Passenger; kelompok asal, lokasi AST, jadwal, durasi pergi/pulang, versi, dan tanggal berlaku.                                                                           |
| `work_sessions`            | Milik Driver; tanggal layanan, status proses/review, hasil otomatis, hasil diakui, versi formula, dan `lock_version`. Unik per Driver/tanggal layanan.                         |
| `work_session_services`    | Dua fase anak sesi: `departure`/`return`; masing-masing membawa Passenger, kendaraan, lokasi, standar dan snapshot. Unik per sesi/fase.                                        |
| `service_confirmations`    | Anak fase layanan; aktor User, jenis konfirmasi, waktu, status/koordinat GPS. Unik per fase/jenis; `idempotency_key` unik.                                                     |
| `attendance_notes`         | Catatan per sesi/fase dan penulis, terpisah dari hasil perhitungan.                                                                                                            |
| `attendance_revisions`     | Riwayat waktu diakui sebelum/sesudah, nomor revisi, alasan, bukti, aktor dan waktu. Kolom waktu boleh `null`, sehingga mendukung penetapan dari bukti yang tidak ada.          |
| `attendance_reviews`       | Riwayat aksi pemeriksaan dan perubahan status; dapat menjadi bagian kontrak pengesahan pengecualian. Semantik aksinya harus ditetapkan di backend.                             |
| `schedule_change_requests` | Passenger/pemohon, tanggal, snapshot jadwal referensi, usulan, status, pembatalan dan pemeriksa.                                                                               |
| `audit_logs`               | Aktor/role, aksi, objek, perubahan sebelum/sesudah dan waktu. Tidak menyimpan password atau rahasia autentikasi.                                                               |

`drivers.default_passenger_id` dan `passengers.default_driver_id` adalah dua preferensi terpisah. Jangan menambahkan unique pasangan atau menyamakan keduanya otomatis. Hubungan default membentuk siklus nullable; urutan penyimpanan profil/default perlu diperhatikan pada Tahap 2/4.

### 6.2 Pemetaan prototype ke produksi

| Prototype                                    | Target produksi                                                                                                                           |
| -------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| ID string akun seperti `driver-budi`         | ID akun autentikasi dan relasi profil; role/aktor berasal dari session server.                                                            |
| `WorkSession.userId`, `origin`, `standard`   | Baris fase Berangkat pada `work_session_services`, dengan snapshot tersimpan.                                                             |
| `returnSelections[]`                         | Pilihan efektif fase Pulang dan histori perubahan yang dapat direkonstruksi melalui audit. Bukan hanya menimpa satu baris tanpa histori.  |
| `confirmations[]`                            | `service_confirmations` pada fase yang benar dan aktor User yang sah.                                                                     |
| `session.calculated`                         | Hasil otomatis di `work_sessions`; dihitung server dari kejadian dan snapshot.                                                            |
| `recognizedTimes()`/`revisions[]`            | Waktu diakui terkini dengan riwayat `attendance_revisions`; mendukung K-01/K-03 meskipun hasil otomatis belum lengkap.                    |
| `notes[]`/`reviews[]`                        | `attendance_notes`/`attendance_reviews`, dengan aktor dan waktu server.                                                                   |
| Request `pending`/`cancelled`                | `schedule_change_requests` dengan siklus pemeriksaan GA/IT dan audit; status produksi perlu dilengkapi.                                   |
| `localStorage`, mock clock, kontrol simulasi | Diganti API pada tahap integrasi. Tidak boleh diimpor otomatis sebagai absensi resmi atau tersedia untuk memalsukan aktor/waktu produksi. |

### 6.3 Batas konsistensi yang perlu diwujudkan

- Menyimpan konfirmasi, hasil hitung, dan audit sebagai satu transaksi. Tidak boleh ada notifikasi sukses jika penyimpanan gagal.
- Memvalidasi aktor, profil aktif, pilihan per fase, lokasi MESS, versi standar, status sesi dan hak akses di server. Foreign key saja tidak cukup.
- Menangani request bersamaan untuk satu sesi/Driver, konfirmasi ulang, penggantian User saat konfirmasi, dan dua koreksi GA/IT. Unique per tanggal belum mencegah sesi terbuka lintas dua tanggal; perlu penjagaan transaksional.
- Sumber jam online harus mempunyai kontrak server yang jelas; jangan menerima waktu arbitrer dari kontrol simulasi/browser sebagai waktu resmi. Pertahankan `confirmed_at`, `received_at`, dan waktu pengambilan GPS sebagai hal terpisah. Penetapan waktu kejadian yang terlewat mengikuti K-01, bukan backdate konfirmasi User.
- UTC untuk penyimpanan kejadian dan `Asia/Jakarta` untuk tanggal layanan/presentasi. Gunakan datetime penuh saat pergantian tanggal dan bulan.
- `null` standar AST berarti belum dikonfigurasi, bukan 0 menit. Jangan mengarang standar jika tidak ada versi yang sah atau ada masa berlaku yang tumpang tindih.
- Penetapan diakui harus menyimpan pengesahan pengecualian yang dapat dibuktikan server. Jangan membuka Pulang hanya karena field `recognized_start_at` berisi nilai tanpa aktor/otorisasi yang sah.
- Master historis dinonaktifkan atau diganti versinya sesuai kebutuhan; relasi transaksi dan snapshot tidak dihapus berantai. Jejak histori tidak boleh hilang akibat edit master.

## 7. Kesenjangan yang perlu ditangani pada tahap berikutnya

| ID   | Temuan berbasis source/schema                                                                                                                  | Tindak lanjut dan tahap                                                                                                                                                |
| ---- | ---------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| G-01 | Belum ada autentikasi NIK server, policy, atau API domain; guard saat ini di frontend.                                                         | Fondasi API dan otorisasi server, Tahap 2–3.                                                                                                                           |
| G-02 | Model profil/domain belum ada; `User` masih atribut fondasi.                                                                                   | Model/relasi/cast dan kontrak data, Tahap 2; jangan menambah role ke payload publik tanpa pengamanan.                                                                  |
| G-03 | Master mock tidak memuat kelompok asal/lokasi MESS dan tanggal berlaku standar secara lengkap.                                                 | Master dan validasi filter sebenarnya, Tahap 4.                                                                                                                        |
| G-04 | Rumus aktif sudah mencerminkan V5 dan tujuan pulang independen, tetapi hasil hanya tersimpan lokal.                                            | Implementasi dan pengujian ulang rumus di server, Tahap 5.                                                                                                             |
| G-05 | Koreksi prototype mensyaratkan konfirmasi lengkap; gate Pulang belum mendukung K-01/K-03.                                                      | Penetapan sebagian/null, pengesahan pengecualian, gate konsisten, Tahap 5–8.                                                                                           |
| G-06 | Konfirmasi mock memakai waktu frontend dan `simulated_unavailable`; tidak ada GPS nyata atau perlindungan antarperangkat.                      | Timestamp/aksi resmi, GPS, idempotensi dan kepemilikan, Tahap 5–7.                                                                                                     |
| G-07 | Fase Pulang hanya satu baris efektif pada schema, sedangkan prototype menyimpan urutan pilihan.                                                | Pertahankan histori pemilihan melalui audit yang mencukupi, Tahap 2/5.                                                                                                 |
| G-08 | Unique sesi per tanggal belum mencegah dua sesi terbuka lintas tanggal; index request belum menjamin satu request pending saat aksi bersamaan. | Tetapkan strategi transaksi/locking dan kebutuhan constraint tambahan setelah pemeriksaan schema, Tahap 2/5/9. Tidak mengubah migration yang sudah tercatat diam-diam. |
| G-09 | Kolom durasi dalam menit berupa integer, tetapi timestamp/prototype dapat mengandung detik dan pecahan menit.                                  | Pertahankan presisi waktu; putuskan representasi durasi/pembulatan sebelum penyimpanan hasil dan rekap, Tahap 2/5/11.                                                  |
| G-10 | Review lama berupa simulasi; dashboard desktop memakai dataset contoh lain.                                                                    | Hubungkan dashboard/review ke data sesi yang sama, Tahap 8/10. Jangan menjumlahkan mock sebagai data operasional.                                                      |
| G-11 | Request prototype hanya pending/cancelled; schema punya pemeriksa tetapi belum implementasi keputusan.                                         | Approval GA/IT, penolakan, audit, dan aturan mulai berlaku, Tahap 9.                                                                                                   |
| G-12 | Laporan Time Card, lingkungan uji SQL Server, backup/restore dan deployment produksi belum merupakan fitur yang selesai.                       | Tahap 11–14, dengan uji DB terpisah; database lokal tidak dijadikan target tes mutasi.                                                                                 |

Temuan ini adalah pekerjaan lanjutan, bukan perintah memperbaiki seluruh source pada Tahap 1.

## 8. Skenario penerimaan produksi

Daftar berikut adalah **kontrak pengujian yang akan diimplementasikan**, bukan 40 tes produksi yang sudah dijalankan. Kelulusan tes prototype/kompilasi pada bagian 2 tidak menggantikan tes HTTP, otorisasi, transaksi, dan SQL Server nyata.

| ID    | Skenario                                                                 | Hasil yang harus dapat diamati                                                                                                           | Tahap   |
| ----- | ------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------- | ------- |
| AC-01 | Login NIK dengan nol awal dan password benar/salah                       | Identitas teks utuh; akun valid dapat masuk, kredensial salah ditolak.                                                                   | 3       |
| AC-02 | Akun nonaktif, role tidak sah, atau belum login                          | Endpoint terlindungi menolak akses meskipun URL/payload dipaksa.                                                                         | 3       |
| AC-03 | Driver/User mengakses ID layanan milik orang lain                        | Data/aksi ditolak server; User hanya menerima proyeksi fase miliknya.                                                                    | 3/6/7   |
| AC-04 | GA mencoba memberi role IT/GA atau mengubah konfigurasi teknis           | Ditolak; GA tetap dapat mengelola pendataan operasional sesuai matriks.                                                                  | 3/4/10  |
| AC-05 | Driver membuka form dengan default lengkap                               | Kendaraan/User terisi; satu default User dipakai kedua fase dan boleh diganti per fase tanpa mengubah master.                            | 4/6     |
| AC-06 | Pilihan asal kendaraan AST atau MESS                                    | User Berangkat harus sesuai kelompok AST/MESS yang dipilih; tidak memerlukan titik atau lokasi MESS tertentu. User Pulang dan tujuan akhir dihitung secara independen. | 4/5/6 |
| AC-07 | Default, status aktif atau standar belum valid                           | Tidak memilih data sembarang atau mengubah standar null menjadi nol; ada pemulihan yang jelas.                                           | 4/6     |
| AC-08 | Driver membuat layanan tanpa memilih tanggal                             | Tanggal server/Jakarta digunakan, walaupun tanggal/jam perangkat berbeda.                                                                | 5/6     |
| AC-09 | Dua pembuatan bersamaan atau sesi kemarin masih terbuka                  | Tidak membuat sesi ganda/tumpang tindih; sesi lama tetap dapat dilanjutkan.                                                              | 5       |
| AC-10 | Pilih User jam 05:00 untuk jemput 06:00, belum ada konfirmasi            | Hanya snapshot/jadwal tersimpan; jam masuk otomatis tetap null.                                                                          | 5/6     |
| AC-11 | AST, naik 06:00, standar pergi 30 menit                                  | Masuk otomatis 05:30.                                                                                                                    | 5       |
| AC-12 | AST, naik 05:55 atau 05:50, standar pergi 30 menit                       | Masuk 05:25 atau 05:20; tidak dibulatkan ke jadwal.                                                                                      | 5       |
| AC-13 | AST, naik 06:20, standar 30 menit                                        | Otomatis 05:50; GA boleh menetapkan 05:30 dengan alasan tanpa mengubah event 06:20.                                                      | 5/8     |
| AC-14 | MESS, naik 06:30 dengan jadwal 06:00                                     | Otomatis 06:30, bukan 06:00 atau 06:00 hasil pengurangan perjalanan AST.                                                                 | 5       |
| AC-15 | Tujuan pulang AST, turun 19:00, standar kembali 30 menit                 | Pulang otomatis 19:30 tanpa konfirmasi Driver tiba AST/Security.                                                                         | 5       |
| AC-16 | Tujuan pulang MESS, turun 18:30                                          | Pulang otomatis 18:30, tanpa tambahan 15 menit.                                                                                          | 5       |
| AC-17 | Empat kombinasi asal/tujuan AST→AST, AST→MESS, MESS→AST, MESS→MESS       | Rumus masuk memakai asal; rumus pulang memakai tujuan akhir secara independen.                                                           | 5/6     |
| AC-18 | User pagi A, User pulang B dengan standar kembali 45 menit               | Hanya B dapat konfirmasi pulang; perhitungan memakai snapshot B.                                                                         | 5/7     |
| AC-19 | Ganti tujuan/User pulang sebelum atau setelah konfirmasi turun           | Sebelum: boleh dan diaudit; sesudah: tidak menimpa pilihan/bukti, gunakan proses koreksi yang sah.                                       | 5/6     |
| AC-20 | Belum ada konfirmasi naik maupun pengesahan pengecualian                 | Pemilihan dan konfirmasi Pulang ditolak konsisten di UI serta API.                                                                       | 5/6/7   |
| AC-21 | User lupa naik; GA/IT mengesahkan masuk dengan alasan                    | Waktu diakui tersedia; event naik dan masuk otomatis tetap null; Pulang dapat dibuka.                                                    | 5/8     |
| AC-22 | Catatan Driver, klien memalsukan flag pengecualian, atau GA tanpa alasan | Tidak membuka gate Pulang dan tidak menghasilkan koreksi sah.                                                                            | 3/5/8   |
| AC-23 | Setelah AC-21, User pulang benar mengonfirmasi turun                     | Pulang dapat dihitung normal; durasi diakui memakai masuk yang disahkan; durasi otomatis tetap null jika masuk otomatis null.            | 5/7/8   |
| AC-24 | User lupa turun; GA/IT menetapkan pulang                                 | Pulang/durasi diakui dapat ditetapkan; event turun yang tidak ada tidak dibuat palsu.                                                    | 5/8     |
| AC-25 | Retry klik konfirmasi yang sudah tersimpan                               | Hanya satu event/hitung/audit efektif; balasan konsisten dan tidak mencatat User lain.                                                   | 5/7     |
| AC-26 | Penggantian User dan konfirmasi, atau dua koreksi, terjadi bersamaan     | Tidak ada kombinasi snapshot/aktor campuran atau revisi hilang; konflik ditangani eksplisit.                                             | 5/8     |
| AC-27 | GPS tersedia, izin ditolak, timeout, atau tidak tersedia                 | Simpan hasil akuisisi apa adanya; tidak ada koordinat rekaan. Tindak lanjut review mengikuti keputusan GPS.                              | 7/8     |
| AC-28 | Tidak ada internet atau server menolak/rollback penyimpanan              | Tidak menampilkan sukses palsu atau menganggap payload lokal sebagai event resmi; penetapan pengganti mengikuti K-01.                    | 5/6/7/8 |
| AC-29 | Masuk Kamis 06:00, pulang Jumat 03:00                                    | 21 jam; sesi tidak berhenti tengah malam; tanggal layanan tetap dapat ditelusuri.                                                        | 5/11    |
| AC-30 | Urutan konfirmasi/datetime salah atau durasi negatif                     | Ditolak/masuk pemeriksaan tanpa pemotongan atau angka palsu.                                                                             | 5       |
| AC-31 | Master berubah setelah snapshot fase dibuat                              | Histori tetap memakai snapshot asli; standar pergi/pulang dapat berbeda.                                                                 | 4/5     |
| AC-32 | Driver menambah catatan opsional atau membiarkannya kosong               | Catatan tersimpan pada fase benar; waktu tidak berubah dan fase tidak terhalang karena catatan kosong.                                   | 6       |
| AC-33 | GA/IT merevisi dan membuka kembali hasil yang diverifikasi               | Simpan nilai sebelum/sesudah, alasan, aktor/waktu; raw dan hasil otomatis tetap.                                                         | 8       |
| AC-34 | User melihat layanan dengan User pagi/pulang berbeda                     | Tidak bocor fase orang lain, catatan Driver atau audit internal.                                                                         | 7       |
| AC-35 | User membuat/membatalkan permintaan jemput lebih awal                    | Milik sendiri, alasan dan referensi jadwal dipertahankan; tidak mengubah absensi atau master diam-diam.                                  | 9       |
| AC-36 | GA atau IT menyetujui/menolak; Driver/User mencoba melakukannya          | Hanya GA/IT sah; keputusan tercatat dan terlihat pihak terkait sesuai haknya.                                                            | 9       |
| AC-37 | Dua request pending User/tanggal yang sama dikirim bersamaan             | Terapkan aturan satu pending yang ada pada baseline prototype tanpa duplikasi; kebijakan mulai berlaku diselesaikan sebelum rilis fitur. | 9       |
| AC-38 | Rekap bulan berisi sesi lengkap, pengecualian, dan data belum lengkap    | Total sesuai waktu diakui; missing tidak menjadi nol; dapat ditelusuri ke raw/snapshot/revisi; lintas periode mengikuti kebijakan GA.    | 11      |
| AC-39 | Refresh/perangkat lain, loading, data kosong, dan kegagalan request      | Data server konsisten; ada loading/empty/error/retry dan input berguna tetap terjaga. Kontrol simulasi tidak memalsukan produksi.        | 6–10/12 |
| AC-40 | Portal HP dan dashboard desktop diuji bersama pengguna                   | Portal responsif, safe area/keyboard/touch dapat digunakan; dashboard desktop terbaca; hasil cocok dengan kasus GA pada staging.         | 12/13   |

Kasus detik/pembulatan, perubahan rute, serta penguncian rekap ditambahkan sesuai keputusan D-04/D-06/D-07, bukan diberi hasil harapan rekaan.

## 9. Keputusan yang masih terbuka

Daftar ini tidak menunda pekerjaan fondasi yang independen. Fitur terkait belum boleh dianggap siap produksi sebelum keputusan yang memengaruhinya selesai.

| ID   | Hal yang perlu diputuskan                                                                               | Batas sementara yang aman                                                                                                                                                | Pemilik / sebelum tahap                       |
| ---- | ------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------- |
| D-01 | Beberapa penumpang/acuan dalam satu fase atau beberapa sesi kerja sehari                                | Rilis awal tetap satu akun User acuan per fase/sesi harian seperti schema; jangan pilih event pertama/terakhir otomatis.                                                 | GA/pemilik, sebelum memperluas Tahap 5/7      |
| D-02 | Bukti tambahan dan prosedur operasional koreksi ketika konfirmasi tidak ada                             | Kewenangan dan pembukaan Pulang **sudah diputuskan K-01/K-03**. Alasan wajib; kebutuhan foto/saksi/lampiran belum ditetapkan.                                            | GA, sebelum rilis koreksi Tahap 8             |
| D-03 | GPS gagal/di luar lokasi: flag, alasan dan syarat pemeriksaan                                           | Simpan fakta kegagalan/akurasi; tidak memalsukan GPS atau menerapkan blokir radius dari flow lama. Jangan mengklaim GPS gagal otomatis disetujui.                        | GA/IT, sebelum rilis Tahap 7/8                |
| D-04 | Presisi durasi, pembulatan detik, tampilan/ekspor menit                                                 | Simpan timestamp utuh; jangan membulatkan jam otomatis ke jadwal. Kecocokan kolom durasi integer perlu diselesaikan pada fondasi.                                        | GA/IT, sebelum hasil Tahap 5/11               |
| D-05 | Permintaan hari yang sama, batas waktu pengajuan/persetujuan, mulai berlaku jika layanan sudah disimpan | Approver **sudah diputuskan K-02**. Prototype hanya menerima waktu mendatang dan satu pending per tanggal; itu baseline uji, bukan keputusan final semua kasus produksi. | GA/pemilik, sebelum rilis Tahap 9             |
| D-06 | Ganti kendaraan/asal/lokasi MESS atau rute saat sesi berjalan dan kebutuhan standar berbeda             | Tujuan pulang independen dan boleh berubah sebelum turun **sudah diputuskan**. Jangan memperluas izin itu menjadi perubahan seluruh bukti/snapshot.                      | GA/pemilik, sebelum fitur perubahan Tahap 5/6 |
| D-07 | Rekap lintas akhir bulan, finalisasi periode dan buka kembali setelah diserahkan                        | Tanggal layanan dan datetime asli dipertahankan; jangan membagi durasi lintas bulan atau mengunci payroll diam-diam.                                                     | GA/HR, sebelum final Time Card Tahap 11       |
| D-08 | Ambang selisih waktu, durasi ekstrem, approval otomatis dan pembatasan anomali                          | Flag bukan vonis keterlambatan/curang; tidak ada auto-approval atau pemotongan waktu yang diada-adakan.                                                                  | GA, sebelum aturan otomatis Tahap 8           |
| D-09 | Lembur, potongan istirahat, standby dan payroll                                                         | Rilis absensi menghasilkan waktu kerja; belum menghitung nilai upah/lembur dari durasi semata.                                                                           | GA/HR, pekerjaan terpisah jika diminta        |
| D-10 | Reset password petugas, retensi GPS/audit, dan cakupan unit organisasi                                  | Role teknis dan data dibatasi; prosedur final ditetapkan sebelum fungsi terkait digunakan.                                                                               | GA/IT, sebelum rilis Tahap 3/10/14            |

## 10. Urutan tahap produksi dan hasil yang diharapkan

| Tahap                    | Hasil                                                                                                                                                                                                |
| ------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **1 — Acuan**            | Dokumen ini: sumber, keputusan, hak akses, alur, relasi, gap, dan acceptance.                                                                                                                        |
| 2 — Fondasi data/backend | Periksa schema aktual, model/relasi, kontrak API dan konsistensi; usulkan migration tambahan hanya jika diperlukan. Jangan mengubah migration yang telah applied untuk menyamarkan perubahan schema. |
| 3 — Autentikasi          | NIK/password, sesi, status aktif, otorisasi dan perlindungan endpoint.                                                                                                                               |
| 4 — Master               | Akun/profil operasional, kendaraan/lokasi/default, jadwal dan versi standar.                                                                                                                         |
| 5 — Mesin absensi        | Perhitungan V5, sesi/fase, bukti, pengesahan pengecualian, transaksi dan audit.                                                                                                                      |
| 6 — Driver               | Portal Driver terhubung server.                                                                                                                                                                      |
| 7 — User                 | Proyeksi fase dan konfirmasi nyata terhubung server.                                                                                                                                                 |
| 8 — GA                   | Dashboard/review/revisi operasional termasuk K-01/K-03.                                                                                                                                              |
| 9 — Jadwal               | Permintaan dan keputusan GA/IT termasuk K-02.                                                                                                                                                        |
| 10 — IT                  | Administrasi akun/hak akses/konfigurasi dan audit desktop.                                                                                                                                           |
| 11 — Rekap               | Time Card dan ekspor yang cocok dengan keputusan GA.                                                                                                                                                 |
| 12 — QA/staging          | Tes otomatis dan integrasi SQL Server pada DB terpisah, keamanan serta perangkat.                                                                                                                    |
| 13 — UAT                 | Perbandingan kasus nyata dengan GA, Driver, User dan IT; koreksi temuan.                                                                                                                             |
| 14 — Production          | Server/HTTPS, backup dan uji restore, master resmi, prosedur pembaruan/pemulihan, peluncuran dan serah terima.                                                                                       |

Setiap tahap fitur mencakup validasi, tes perilaku yang relevan, dan loading/empty/error/retry; kualitas tidak ditunda seluruhnya sampai Tahap 12. Keamanan server dimulai pada fondasi/autentikasi, bukan ditambahkan setelah portal selesai.

**Di luar rilis absensi ini:** per-Trip/Drive In, Business Trip, QR atau Security wajib, status ready/cuci/servis, fleet/live tracking/ETA, shift/late otomatis, payroll nominal, serta Android wrapper. Source/test legacy yang tersisa tidak otomatis menjadi lingkup aktif dan tidak dihapus pada audit ini.

## 11. Pemeriksaan, batas bukti, dan penyelesaian Tahap 1

Pemeriksaan yang dilakukan pada 22 November 2026:

- Membaca aturan project, V5, bagian V4 yang relevan, PRODUCT, source alur aktif, migration dan kontrak prototype; direktori `.ai/rules` tidak tersedia.
- Mengambil daftar route, versi dependency, ringkasan schema, metadata NIK/timestamp, jumlah migration, foreign key dan check constraint melalui pembacaan saja. Tidak mengambil password maupun isi pribadi akun.
- `npm run test:frontend`: **163 lulus, 0 gagal**. Suite mencakup tes legacy Trip/fleet/Clock IN yang masih tersimpan; kelulusannya bukan pernyataan flow tersebut aktif.
- `npm run typecheck`: **lulus**.
- `vendor/bin/phpunit tests/Unit/SqlServerMigrationSqlTest.php`: **4 lulus, 60 assertion**. Tes ini mengompilasi SQL melalui `pretend` tanpa membuka koneksi DB; bukan menjalankan migration atau rollback.
- Tidak melakukan pengujian tulis pada `DRIVER_HUB`. Tes endpoint bisnis, concurrency SQL Server, UAT dan perangkat nyata masih menjadi pekerjaan tahap selanjutnya.
- Tidak mengubah UI dan tidak melakukan browser inspection pada tahap ini. Tidak ada verifikasi visual baru yang diklaim.

Kriteria penyelesaian tahap ini:

- [x] Sumber dan batas rilis produksi dibedakan dari tahapan prototype.
- [x] Kondisi database/source diperiksa dan gap dicatat.
- [x] Rumus, default, dua fase, tujuan pulang independen dan snapshot terdokumentasi.
- [x] Tiga keputusan baru pemilik project dicatat sebagai aturan target produksi.
- [x] Hak akses empat peran dan pemisahan bukti/hasil otomatis/revisi ditetapkan dalam acuan.
- [x] Skenario penerimaan dan keputusan terbuka dipetakan ke tahap terkait.
- [x] PRODUCT diperbarui sebagai penunjuk konteks produksi, dengan histori prototype tetap dipertahankan.

**Tahap 1 selesai pada batas analisis/acuan. Tahap 2 belum dieksekusi.**

## 12. Pembaruan setelah penutupan Tahap 1

Bagian 1–11 mencatat hasil Tahap 1 pada saat ditutup. Instruksi berikutnya dari pemilik project memperbarui izin dan target tanpa menghapus histori audit tersebut.

| ID   | Keputusan lanjutan                                                               | Penerapan                                                                                                                                                                                                                                                                                                                                      |
| ---- | -------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| K-04 | Pencatatan offline di HP dan sinkronisasi setelah koneksi kembali disetujui.     | Aksi yang tersimpan lokal berstatus menunggu pengiriman/pemeriksaan, bukan otomatis dianggap tidak ada. Waktu pencatatan perangkat dipisahkan dari waktu penerimaan server; waktu perangkat tidak otomatis dianggap bukti terpercaya. Koreksi K-01 tetap berlaku untuk bukti yang benar-benar tidak ada atau kasus yang perlu penetapan GA/IT. |
| K-05 | Migration baru yang diperlukan selanjutnya boleh dijalankan langsung oleh agent. | Tetap mengikuti batas tahap yang diminta dan pemeriksaan sebelum penerapan. Ini menggantikan ketentuan lama bahwa pemilik menjalankan sendiri migration; bukan izin mereset database atau menyisipkan data contoh.                                                                                                                             |

Pada instruksi **lanjut Tahap 2**, fondasi berikut sudah dibuat:

- Model/relasi untuk 13 entitas absensi, pembaruan User, factory serta seeder khusus SQLite memori untuk pengujian. Data contoh tidak dimasukkan ke database operasional.
- Penyimpanan transport `sync_events`, model dan relasi ke bukti konfirmasi, UUID kejadian, dependensi, `base_version`, status pemrosesan, waktu perangkat, waktu penerimaan server, dan hash payload untuk kontrak retry mendatang.
- Kontrak request PHP dan tipe TypeScript. Field aktor, waktu resmi dan hasil diakui tidak diterima sebagai isian bebas dari klien. Validasi bentuk/role ini belum menggantikan pemeriksaan kepemilikan sesi, penerimaan jam offline atau transaksi handler bisnis yang akan dibuat kemudian.
- Endpoint metadata baca-saja `/api/v1/status`; belum ada endpoint login atau penulisan/sinkronisasi absensi.
- Tiga migration baru diterapkan pada `DRIVER_HUB`, batch 2: **21 migration tercatat, 23 tabel**. Presisi `created_at`/`updated_at` delapan tabel domain diselaraskan ke `datetime2(6)` agar cocok dengan model dan tidak mengurangi presisi bukti. Rollback migration presisi sengaja tidak menurunkan tipe kembali ke `datetime`.
- Pemeriksaan: **88 tes PHP / 425 assertion**, **163 tes frontend**, typecheck, dan Pint lulus. Tes penyimpanan memakai SQLite memori dengan extension lokal yang diaktifkan hanya per proses pengujian. Metadata SQL Server dan index tersaring diverifikasi sesudah migration; jumlah baris tabel lama tidak berubah kecuali catatan migration bertambah.

Untuk AC-28, hasil yang diharapkan diperluas: aksi offline yang berhasil disimpan di HP dipertahankan dalam antrean dan diberi status lokal; jangan menampilkan penerimaan server palsu. Ketika tersambung, sinkronisasi harus memeriksa kepemilikan, urutan/dependensi, versi, duplikasi, waktu perangkat, dan konflik sebelum menetapkan hasil bisnis. Jika satu perangkat belum mengirim layanan/konfirmasi, perangkat lain belum mengetahui aksi tersebut. Pengecualian K-01/K-03 tidak boleh disahkan sendiri oleh antrean lokal.

Implementasi IndexedDB/service worker, login nyata, mesin absensi dan handler sinkronisasi **belum dikerjakan pada Tahap 2**. Ini tetap pekerjaan tahapan berikutnya. Aturan pembulatan durasi, GPS/anomali dan keputusan operasional lain pada bagian 9 tidak dianggap selesai hanya karena model/tabel tersedia.

### Tahap 3 — autentikasi

Pada instruksi lanjut Tahap 3, autentikasi nyata sudah diterapkan: login NIK/password, logout, akun saat ini, ganti password, pembatasan sesi/status aktif dan akses peran Driver/User/GA/IT. API autentikasi memakai cookie sesi Laravel dan CSRF dalam origin yang sama, rate limit dan audit tanpa password/hash. Role dari localStorage, query dan pilihan prototype tidak memberikan hak akses. Pergantian password membuat sesi lain ditolak saat digunakan berikutnya.

Keputusan K-06 pemilik: akun IT awal boleh contoh, password awal **123**, sedangkan password baru minimal **8 karakter**. Seeder lokal menghasilkan **Admin IT / IT001**, mewajibkan ganti password sebelum membuka area lain, tidak menimpa akun/password yang sudah ada dan menolak environment production. Bootstrap production tersedia melalui `drivehub:create-admin` dengan input password tersembunyi. Batas atas password **72 byte** mengikuti bcrypt yang digunakan.

Migration `must_change_password` dan seeder awal sudah dijalankan pada SQL Server lokal. Tercatat **22 migration, 23 tabel**; hanya akun awal dan audit yang ditambahkan, tanpa data absensi contoh. Password awal masih 123 untuk diganti sendiri oleh pemilik saat masuk.

Portal terautentikasi menggunakan identitas server. Source prototype dipertahankan tetapi tidak dipasang pada route produksi; halaman bisnis Driver/User menampilkan kondisi kosong sampai integrasi tahap terkait. Dashboard GA/IT masih desain contoh. Tahap ini tidak mengerjakan master, mesin absensi, reset password oleh petugas, IndexedDB/service worker atau handler sinkronisasi.

Pemeriksaan: **121 tes PHP / 616 assertion**, **165 tes frontend**, build/typecheck dan Pint lulus. Setelah perapian terakhir, **33 tes autentikasi/bootstrap / 197 assertion** lulus lagi. Pengujian tulis otomatis terisolasi di SQLite memori. Browser bawaan ChatGPT memverifikasi login/logout SQL Server, kredensial salah, validasi kosong, tombol lihat password dan pembatasan penggantian password awal. Perubahan password dan pencabutan sesi lain diuji otomatis; password akun lokal tidak diganti oleh agent. Layout diperiksa pada lebar 320–480px, landscape, desktop dan lebar browser aktual; keyboard, notch dan WebView perangkat fisik belum diverifikasi.

**Tahap 3 selesai dalam lingkup autentikasi. Tahap 4 belum dieksekusi.**

### Tahap 4 — master data operasional

Penyelesaian dilanjutkan pada 23 November 2026. Pemilik meminta verifikasi visual cukup ukuran utama desktop dan mobile. Dua temuan review (sidebar pada layar pendek dan navigasi pesan validasi) sudah diperbaiki serta dinilai selesai pada pemeriksaan source. Build/typecheck dan 16 tes master / 164 assertion lulus. Uji visual ulang kedua perbaikan belum tersedia karena host browser bawaan tidak terhubung; tangkapan layar sebelumnya tetap menjadi bukti tampilan sebelum koreksi, bukan bukti pengujian setelah koreksi.

Instruksi lanjut Tahap 4 dilaksanakan dengan API `/api/v1/master/{entity}` dan halaman `/review/master/{entity}` untuk akun, Driver, User, kendaraan, lokasi, serta standar waktu. Profil Driver/User dibuat dalam transaksi yang sama dengan akun; GA hanya boleh membuat/mengelola akun operasional, sedangkan akun GA/IT hanya oleh IT. Role akun yang sudah dibuat tidak diganti melalui master; reset password petugas tetap tahap terpisah. Password baru minimal 8 karakter, tanpa kewajiban ganti setelah login.

Default Driver/User independen; Driver MESS mengikuti lokasi User default yang harus MESS aktif tertentu. Referensi nonaktif tidak diterima sebagai pilihan baru, tetapi histori/default lama dipertahankan dan tidak diganti sembarang. Penonaktifan menggantikan hard-delete, dan tipe lokasi yang sudah digunakan dipertahankan. Filter User mendukung kelompok asal dan lokasi MESS persis; pemeriksaan pemilihan layanan milik Driver tetap dikerjakan pada tahap mesin/integrasi.

Standar baru diberi versi server per User/asal. Penerus wajib mulai setelah versi terakhir dan tidak sebelum hari ini di Jakarta; tanggal awal versi pertama boleh untuk konfigurasi awal. Akhir periode lama disesuaikan ke sehari sebelum penerus bila bertumpang tindih, dengan audit terpisah; angka standar dan snapshot layanan lama tidak ditulis ulang. Durasi kosong tetap null, bukan nol. Form meminta alasan perubahan; audit dan perubahan disimpan atomik, konflik edit ditolak 409, serta CSRF/hak akses ditegakkan server.

Tabel yang sudah ada mencukupi sehingga tidak ada migration tambahan. Database operasional tidak diisi master contoh. Pemeriksaan tulis otomatis memakai SQLite memori: **138 tes PHP / 784 assertion**, termasuk **16 kasus master / 164 assertion**; **168 tes frontend**, build/typecheck dan Pint lulus. Verifikasi browser bawaan ChatGPT mencakup pembacaan/form/validasi pada SQL Server lokal, bukan sertifikasi concurrency SQL Server atau Safari/WebView perangkat fisik. Catatan rinci dan batas implementasi tercantum pada bagian Production Stage 4 di PRODUCT.md.

Revisi K-07, 22 November 2026: pemilik meminta tidak ada kewajiban ganti kata sandi setelah login. Pengalihan/blokir pada server dan SPA serta pesan wajib ganti sudah dihapus; pengguna langsung masuk sesuai peran. Ganti kata sandi menjadi pilihan di Akun, formulir tertutup sampai dibuka, dengan minimal 8 karakter untuk password baru. Ini menggantikan kewajiban penggantian pertama dalam catatan Tahap 3 di atas. Kolom/field historis `must_change_password` dipertahankan untuk kompatibilitas tetapi tidak lagi mengendalikan akses, termasuk akun lama berpenanda true; seeder baru tidak mengaktifkannya. Password akun awal tidak diubah dan tidak perlu migration. Tes autentikasi/bootstrap yang direvisi: **34 lulus / 201 assertion**; build/typecheck dan Pint lulus.


### Tahap 5 — mesin absensi V5

Diselesaikan pada 23 November 2026. Mesin backend dan sembilan API absensi mencakup sesi harian Jakarta, pilihan User/kendaraan per fase, konfirmasi online dengan waktu server, rumus AST/MESS independen, snapshot standar, catatan Driver, koreksi waktu diakui, pengesahan masuk tanpa bukti naik, serta verifikasi/buka kembali. Bukti User tetap append-only dan tidak dibuat oleh koreksi petugas. Pulang membutuhkan bukti naik atau keputusan pengesahan yang tercatat; koreksi pulang juga membutuhkan fase Pulang yang sudah dipilih.

Pembaruan kelompok AST/MESS dari pemilik menggantikan kewajiban lokasi MESS spesifik: master User/Driver dan standar dapat diatur tanpa lokasi tetap. Referensi lama yang diisi masih diperiksa dan dipertahankan. Standar Pulang mengikuti User Pulang serta kelompok User tersebut, lalu rumus mengikuti tujuan akhir kendaraan; perubahan master tidak menimpa snapshot.

Perhitungan mempertahankan mikrodetik. API menyajikan durasi detik dari timestamp tersimpan; kolom menit hanya diisi untuk menit utuh, selain itu null. Ini menjaga keputusan pembulatan tetap terbuka. Standar bertumpang tindih, durasi negatif, waktu di luar rentang SQL Server, request versi lama dan identitas konfirmasi yang berkonflik ditolak. Konfirmasi dengan UUID/payload sama aman diulang.

Transaksi mencakup bukti, proyeksi sesi dan audit sebelum/sesudah. Penguncian mengikuti urutan master/IT, Driver dan sesi; akun/izin diperiksa lagi di transaksi. IT memiliki kemampuan petugas; GA hanya mendapat izin absensi yang secara eksplisit tercatat. Izin lihat diperlukan untuk respons revisi/review, dan pengesahan masuk memerlukan izin edit serta review. Panel pengaturan izin tetap Tahap 10.

Verifikasi: 189 tes PHP / 1195 assertion lulus, termasuk 25 kasus API absensi, 20 kalkulator dan 22 master; Pint lulus. Migration create_role_permissions_table diterapkan pada SQL Server lokal, dengan indeks unik role/ability dan tanpa grant bawaan. Tidak ada sesi/konfirmasi operasional yang ditambahkan. Tes tulis menggunakan SQLite memory; pengujian konkurensi SQL Server nyata, offline/sinkronisasi kejadian, integrasi portal Driver/User dan dashboard/review GA masih tahapan berikutnya.

### Tahap 6 — portal Driver

Diselesaikan pada 23 November 2026 dalam lingkup integrasi portal Driver. Beranda, pilihan layanan Berangkat/Pulang, catatan per fase, riwayat/detail dan default pada Akun memakai API autentikasi serta mesin V5. Tidak ada kontrol simulasi pada route produksi. Portal User tetap pekerjaan Tahap 7.

API konteks Driver mengembalikan default, pilihan aktif, standar sesuai tanggal sesi, serta sesi terbuka tertua sebelum sesi selesai hari ini. Tidak memilih User/kendaraan pertama sebagai pengganti default yang kosong/nonaktif. User pagi difilter kelompok AST/MESS; User pulang dan tujuan akhir kendaraan independen. Satu default User mengisi kedua fase sebelum diganti manual. Snapshot layanan tersimpan tidak diganti oleh perubahan standar master.

Pulang mengikuti izin server: bukti User naik atau pengesahan GA/IT. Fase terkonfirmasi dan sesi selesai/diverifikasi tampil baca-saja untuk perubahan pilihan. Driver tetap dapat menambah catatan sampai verifikasi sesuai aturan backend. Versi saat form dibuka ikut dikirim; konflik meminta muat ulang eksplisit sebelum mencoba kembali. Data akun lama maupun respons baca terlambat tidak boleh menimpa data akun/versi baru. Pengalihan login karena sesi berakhir tetap diizinkan saat penyimpanan berjalan.

Riwayat milik Driver dipaginasi dan difilter bulan/status pada server. Detail menggunakan tanggal layanan asli; status perlu pemeriksaan tetap terlihat meskipun sesi sudah selesai. Kejadian User, hasil otomatis dan Waktu Kerja diakui dibedakan, termasuk alasan dan jejak koreksi. Loading skeleton, kosong, gagal/retry dan proses penyimpanan menggunakan keadaan request nyata.

Draf pilihan dan catatan disimpan di perangkat per akun/sesi/fase, dipulihkan setelah muat ulang, serta dipertahankan saat koneksi gagal. Keberhasilan hanya ditampilkan setelah server menyimpan. **Antrean offline penuh belum aktif:** IndexedDB, service worker, sinkronisasi otomatis dan penerimaan waktu kejadian offline masih perlu implementasi lanjutan; draf lokal belum menjadi layanan/absensi resmi. Identitas Driver yang sudah terbuka dapat dipertahankan di memori saat jaringan gagal, tetapi respons 401/419 tetap mengakhiri sesi.

Verifikasi: **231 tes PHP / 1444 assertion**, **191 tes frontend**, build/typecheck dan Pint lulus; 67 kasus terkait / 573 assertion lulus kembali setelah format. Tes tulis dan pemeriksaan browser menggunakan SQLite terisolasi di direktori sementara dengan seeder berpagar; SQL Server operasional tidak diisi contoh dan tidak membutuhkan migration baru. Browser bawaan ChatGPT memeriksa ukuran utama 390×844 serta 1280×900 dengan shell desktop 430px, perubahan tujuan/User, catatan, filter/detail, default, fase terkunci, pemulihan draf dan kegagalan koneksi nyata diikuti retry berhasil. Tombol akhir terjangkau di atas navigasi; input 16px dan target kontrol minimal 44px. Safari/WebView fisik, keyboard/notch perangkat dan konkurensi SQL Server tetap pemeriksaan staging/perangkat.

### Tahap 7 — portal User

Integrasi pada 24 November 2026 menghubungkan Beranda, riwayat/detail fase milik sendiri serta konfirmasi naik/turun ke API nyata. User Berangkat dan Pulang dapat berbeda; daftar/detail tidak membuka fase orang lain, catatan Driver, hasil Waktu Kerja Driver maupun koreksi/review internal. Akun tetap memakai identitas server dan ganti password opsional. Permintaan jadwal tetap Tahap 9.

Beranda mendahulukan fase terbuka yang belum dikonfirmasi termasuk lintas hari, serta layanan hari ini. Fase lama yang ditutup/diverifikasi tanpa bukti User tidak dipaksa menjadi tugas konfirmasi selamanya; tetap dapat ditelusuri pada riwayat sendiri. Filter bulan/status konfirmasi dan paginasi dikerjakan server; akses detail User lain menghasilkan 404. Status pending/menunggu Berangkat/ditutup/tercatat mengikuti server.

Sudah naik hanya untuk Berangkat; Sudah turun hanya untuk Pulang. Gate mengikuti can_confirm dari mesin V5, termasuk pengesahan pengecualian dan status sesi. Waktu konfirmasi resmi berasal dari server online, bukan jam frontend. GPS diminta pada aksi, dengan timeout serta hasil izin ditolak/tidak tersedia/tidak didukung apa adanya; tidak mengarang koordinat atau memakai radius lama.

Sebelum pengiriman, identitas percobaan tersimpan per akun/fase layanan: fingerprint pilihan, versi saat aksi, UUID dan GPS. Balasan jaringan yang tidak pasti dapat dicoba ulang dengan payload/UUID sama setelah muat ulang. Pilihan Driver yang berubah menghasilkan percobaan baru; 409 menuntut muat ulang eksplisit yang berhasil. Polling tidak mengesahkan konflik. Klik ganda, pergantian akun, respons lama dan kegagalan penyimpanan perangkat ditangani tanpa sukses palsu. Envelope ini bukan bukti resmi atau antrean offline otomatis; service worker, outbox dan penerimaan waktu offline tetap pekerjaan lanjutan.

Verifikasi: **242 tes PHP / 1544 assertion**, **204 tes frontend**, build/typecheck serta Pint lulus. Browser bawaan ChatGPT memakai SQLite baru terisolasi, tanpa menulis absensi contoh ke SQL Server. Ukuran utama 390×844 dan 1280×900, empty/error/retry, filter/reset, detail, perpindahan akun serta batas fase diperiksa. Boarding MESS04:14:58, User Pulang berbeda turun04:17:15 dengan tujuan AST dan standar45 menit menghasilkan pulang Driver05:02:15. GPS browser benar-benar timeout dan dicatat demikian. Safari/WebView fisik, GPS perangkat dan konkurensi SQL Server tetap verifikasi staging/perangkat.
