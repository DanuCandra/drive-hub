# AST DriveHub — Alur & Rumus Absensi Otomatis Driver (AST dan MESS)

> **Dokumen konteks untuk AI Agent Codex**  
> **Versi:** V5 — pembaruan khusus perhitungan absensi, 18 November 2026  
> **Status:** LIVING DOCUMENT / keputusan operasional terbaru, masih dapat direvisi setelah diskusi GA dan IT  
> **Cakupan:** HANYA alur perhitungan absensi masuk, absensi pulang, bukti konfirmasi, pengecualian, koreksi, dan integrasinya ke sistem yang sedang dikembangkan.  
> **Prioritas:** Untuk topik rumus jam kerja AST/MESS, gunakan dokumen ini **menggantikan rumus pada dokumen bisnis versi lama** yang sudah tidak sesuai. Jangan menganggap bagian lain dalam dokumen lama tetap berlaku bila bertentangan dengan keputusan terbaru.

---

## 1. Tujuan dan instruksi penting untuk Codex

AST DriveHub sekarang difokuskan pada **absensi Driver otomatis berbasis konfirmasi User yang dilayani**, bukan sistem pencatatan setiap perjalanan (per-Trip).

**Tugas Codex saat membaca dokumen ini:**

1. Pahami **dua rumus berbeda** untuk Driver yang berasal dari **AST** dan dari **MESS**.
2. **Audit dan ubah alur simulasi/perhitungan yang lama** agar menghasilkan jam masuk, jam pulang, dan durasi kerja yang benar menurut rumus di dokumen ini.
3. Pertahankan proyek Laravel + Vue 3 SPA yang sudah ada. **Jangan membuat proyek baru.**
4. Pada tahap sekarang, **fokus full frontend web dengan mock data** dan simulasi logika yang bisa diperiksa. Backend/API nyata, database produksi, PWA/TWA/APK **jangan diimplementasikan** sampai diminta secara eksplisit.
5. Simpan konsep tiga lapis data: **kejadian aktual**, **hasil perhitungan otomatis**, dan **hasil koreksi/penetapan GA/IT**. Jangan menimpa bukti asli ketika melakukan revisi.
6. Aturan dan angka contoh di sini **bukan ketentuan yang terkunci selamanya**. Pastikan perhitungan mudah diubah apabila GA/IT menyepakati prosedur baru.
7. **Tidak ada menu Business Trip, modul per-Trip, timer Drive In Driver, atau kewajiban scan Security** dalam flow aktif ini. Business Trip sengaja ditunda.

### Inti satu kalimat

**Waktu konfirmasi aktual User menjadi sumber rumus; estimasi waktu tempuh dari master data mengoreksi awal/akhir hanya untuk kendaraan yang berangkat dari AST.**

---

## 2. Istilah dan pihak terkait

| Istilah | Arti |
|---|---|
| **Driver** | Sopir yang memilih User yang akan dilayani dan dapat menulis catatan kronologi. |
| **User** | Pihak yang dijemput/diantar (misalnya Pak Agus atau Omura); memiliki akun untuk konfirmasi **Sudah Naik** dan **Sudah Turun**. |
| **GA** | Pihak yang meninjau kejanggalan, komentar, dan merevisi jam kerja yang diakui. |
| **IT** | Super Admin yang juga berwenang meninjau dan merevisi sesuai kebijakan perusahaan. |
| **AST** | Asal operasional dari kantor/pabrik AST; perhitungan membutuhkan waktu tempuh antara AST dan lokasi User. |
| **MESS** | Nama kategori operasional untuk mobil yang disimpan di rumah/lokasi User atau Management (contoh rumah Omura), **bukan berarti wajib bangunan asrama**. |
| **Standar penjemputan** | Jadwal kesepakatan, misalnya User dijemput **06:00**. Ini referensi, bukan timestamp kejadian aktual. |
| **Standar waktu tempuh** | Estimasi durasi yang disetujui pada master data untuk AST ↔ lokasi User, misalnya **30 menit**. |
| **Konfirmasi naik** | User menekan tombol bahwa dirinya sudah masuk kendaraan; simpan timestamp aktual dan GPS yang tersedia. |
| **Konfirmasi turun** | User menekan tombol bahwa dirinya sudah turun; simpan timestamp aktual dan GPS yang tersedia. |
| **Jam otomatis** | Hasil perhitungan formula sebelum koreksi GA/IT. |
| **Jam diakui/final** | Jam efektif yang dipakai untuk rekap Time Card sesudah koreksi/verifikasi jika diperlukan. |
| **Catatan kronologi** | Penjelasan Driver tentang kondisi lapangan (User terlambat, kemacetan, dan sebagainya). |

**Catatan:** Waktu Driver **memilih User** adalah event audit yang penting, tetapi **bukan** dasar jam mulai kerja. Tidak ada kewajiban Driver menekan tombol Clock IN manual untuk menghasilkan jam masuk berdasarkan rumus ini.

---

## 3. Master data minimal yang diperlukan

### 3.1 Master Driver

- Identitas dan status Driver.
- Kendaraan default, tetapi Driver dapat memilih kendaraan lain dari master kendaraan.
- Tidak perlu modul pelacakan kendaraan tersedia/dipakai siapa/servis/cuci.

### 3.2 Master kendaraan

- Identitas dan nomor plat.
- Kendaraan default yang terhubung ke Driver.
- Asal operasional dipilih pada kegiatan terkait: **AST** atau **MESS**.
- Tidak perlu fitur live tracking, rute historis kontinu, atau posisi terakhir armada.

### 3.3 Master User

- Identitas dan akun User yang dapat mengonfirmasi naik/turun.
- Lokasi penjemputan/pengantaran User jika dipakai dalam referensi operasional.
- Jadwal standar penjemputan (misalnya 06:00).
- **Standar waktu tempuh AST → lokasi User** untuk menghitung jam masuk kategori AST.
- **Standar waktu tempuh lokasi User → AST** untuk menghitung jam pulang kategori AST. Pada contoh keduanya 30 menit, tetapi sistem jangan mengunci keduanya harus sama bila kelak GA menetapkan durasi berbeda.
- Hubungan User dengan lokasi asal AST/MESS, bila dibutuhkan oleh aturan master.

### 3.4 Master standar waktu dan perubahan

- GA/IT dapat mengatur standar jadwal dan durasi menurut kombinasi User, asal, serta konfigurasi yang disetujui.
- Ketika suatu absensi dihitung, **simpan salinan/snapshot nilai standar yang dipakai pada tanggal kejadian**. Mengubah master esok hari tidak boleh diam-diam mengubah absensi bulan lalu.
- User dapat memiliki permintaan perubahan waktu penjemputan sesuai fitur yang sudah dibahas; perubahan jadwal adalah data pembanding/otorisasi, **tidak mengganti formula berbasis konfirmasi aktual** secara otomatis.

---

## 4. Flow umum, berlaku untuk AST dan MESS

### Pagi — mencatat dasar absensi masuk

1. Driver masuk ke akun Driver.
2. Driver memilih **asal: AST atau MESS**.
3. Driver memilih kendaraan (default terisi, tetap bisa diganti).
4. Driver memilih **User yang akan dijemput** dari master User.
5. Sistem merekam **siapa Driver, User, kendaraan, asal, tanggal, dan waktu saat User dipilih**.
6. Sistem menampilkan standar jadwal penjemputan dan estimasi waktu tempuh bila relevan.
7. Ketika benar-benar naik kendaraan, **User melakukan konfirmasi “Sudah Naik”** menggunakan akunnya.
8. Sistem merekam **timestamp aktual User naik dan koordinat GPS** yang berhasil diperoleh.
9. Sistem **otomatis menghitung jam masuk Driver** berdasarkan rumus AST atau MESS pada bagian berikutnya.

### Sore/malam — mencatat dasar absensi pulang

1. Driver memilih User yang akan diantar pulang (sesuai kegiatan/penugasan pada hari itu).
2. Ketika sudah sampai dan turun, **User melakukan konfirmasi “Sudah Turun”**.
3. Sistem merekam **timestamp aktual User turun dan GPS** yang berhasil diperoleh.
4. Sistem **otomatis menghitung jam pulang Driver** berdasarkan rumus AST atau MESS.
5. Jam masuk/pulang otomatis menghasilkan **durasi kerja harian awal**.
6. Jika ada kondisi khusus, Driver menambahkan **catatan kronologi**, lalu GA/IT dapat meninjau dan mengoreksi waktu yang **diakui**.

**Tidak perlu mengulang pembuatan Trip untuk perjalanan-perjalanan kecil.** Yang penting adalah catatan pemilihan User, konfirmasi User naik/turun, dan perhitungan jam kerja yang dapat diaudit.

---

## 5. RUMUS UTAMA — Driver asal AST

Contoh kategori **AST**: mobil berangkat dari kantor AST untuk menjemput User di rumah, kemudian Driver bekerja/standby di AST; sore/malam Driver mengantar User pulang dan dianggap membutuhkan waktu tempuh untuk kembali ke AST.

### 5.1 ABSENSI MASUK AST

```text
JAM_MASUK_OTOMATIS_AST = WAKTU_AKTUAL_USER_KONFIRMASI_NAIK
                         - STANDAR_WAKTU_TEMPUH_AST_KE_USER
```

**Penting:** Gunakan **waktu User benar-benar menekan konfirmasi Sudah Naik**, bukan jadwal standar 06:00, bukan waktu Driver memilih User, dan bukan waktu Driver menekan tombol Mulai Penjemputan.

#### Contoh A — User naik sesuai jadwal

| Item | Nilai |
|---|---|
| User | Pak Agus |
| Jadwal standar dijemput | 06:00 |
| Standar tempuh AST → rumah Pak Agus | 30 menit |
| Waktu aktual User konfirmasi naik | **06:00** |
| Hasil jam masuk otomatis Driver | **05:30** |

**Hitung:** 06:00 − 00:30 = **05:30**.

#### Contoh B — User naik lebih awal

| Item | Nilai |
|---|---|
| Jadwal standar dijemput | 06:00 |
| Standar tempuh | 30 menit |
| User konfirmasi naik | **05:50** |
| Hasil jam masuk otomatis | **05:20** |

**Hitung:** 05:50 − 00:30 = **05:20**.  
**Jangan otomatis membulatkan ke 05:30.** Peristiwa aktual 05:50 memang menghasilkan jam masuk 05:20 menurut formula yang telah dijelaskan. Ketidaksesuaian dengan jadwal dapat ditinjau GA sesuai kebijakan.

#### Contoh C — User terlambat naik, Driver mengaku datang tepat waktu

| Item | Nilai |
|---|---|
| Jadwal standar dijemput | 06:00 |
| Standar tempuh | 30 menit |
| Driver menyatakan sudah siap/tiba tepat waktu | 06:00 (klaim dalam catatan) |
| User baru konfirmasi naik | **06:20** |
| Hasil jam masuk otomatis | **05:50** |
| Contoh hasil setelah koreksi GA jika bukti diterima | **05:30** |

**Hitung awal:** 06:20 − 00:30 = **05:50**.

Dalam kondisi ini, Driver boleh membuat **catatan kronologi**: sudah berangkat dari AST sesuai standar dan harus menunggu User. GA/IT mengevaluasi, lalu **dapat** mengubah jam masuk yang diakui menjadi 05:30. Koreksi bukan otomatis dan bukan hak Driver untuk menyetujui sendiri.

**Pagi AST: User tidak wajib menekan “Sudah Turun” untuk dasar absensi masuk.** Event yang diwajibkan untuk rumus masuk adalah konfirmasi **Sudah Naik**.

### 5.2 ABSENSI PULANG AST

```text
JAM_PULANG_OTOMATIS_AST = WAKTU_AKTUAL_USER_KONFIRMASI_TURUN
                          + STANDAR_WAKTU_TEMPUH_USER_KE_AST
```

#### Contoh D — Pulang normal

| Item | Nilai |
|---|---|
| User | Pak Agus |
| Standar tempuh rumah Pak Agus → AST | 30 menit |
| User konfirmasi turun di rumah | **19:00** |
| Hasil jam pulang otomatis Driver | **19:30** |

**Hitung:** 19:00 + 00:30 = **19:30**.

Sistem tidak perlu menunggu scan Security/konfirmasi kendaraan benar-benar sudah kembali ke AST untuk mengeluarkan **hasil waktu pulang otomatis**.

#### Contoh E — Macet sesudah User turun

| Item | Nilai |
|---|---|
| User konfirmasi turun | **19:00** |
| Standar tempuh kembali AST | 30 menit |
| Hasil jam pulang otomatis | **19:30** |
| Driver menjelaskan baru sampai AST karena macet | 20:00 (klaim dalam catatan) |
| Contoh hasil setelah koreksi GA jika diterima | **20:00** |

Driver mengisi kronologi bahwa perjalanan kembali ke AST terhambat lalu lintas. **GA/IT dapat meninjau dan memperbaiki jam pulang yang diakui**, tanpa mengubah kejadian User turun pukul 19:00.

**Sore/malam AST: User harus mengonfirmasi “Sudah Turun”** untuk dasar perhitungan pulang. Tidak perlu menjadikan scan Security sebagai persyaratan perhitungan ini.

### 5.3 Contoh durasi kerja harian AST

```text
User naik pagi       : 06:00
Standar tempuh pergi : 30 menit
Jam masuk otomatis   : 05:30

User turun sore      : 19:00
Standar tempuh pulang: 30 menit
Jam pulang otomatis  : 19:30

DURASI KERJA OTOMATIS = 19:30 - 05:30 = 14 jam
```

Ini **durasi waktu kerja hasil rumus awal**, bukan otomatis besaran lembur atau nilai penggajian final. GA/IT dapat mengubah jam yang diakui berdasarkan bukti dan aturan perusahaan.

---

## 6. RUMUS UTAMA — Driver asal MESS

Pada kategori **MESS**, mobil berada di **rumah User/Management** yang dilayani. Driver datang ke lokasi tersebut; tidak ada kebutuhan menambahkan/mengurangi estimasi perjalanan dari AST untuk menghitung absensi.

### 6.1 ABSENSI MASUK MESS

```text
JAM_MASUK_OTOMATIS_MESS = WAKTU_AKTUAL_USER_KONFIRMASI_NAIK
```

#### Contoh F — User naik sesuai jadwal

| Item | Nilai |
|---|---|
| User | Bapak Omura |
| Standar penjemputan | 06:00 |
| Driver datang ke rumah User | 06:00 |
| User konfirmasi naik | **06:00** |
| Hasil jam masuk otomatis | **06:00** |

#### Contoh G — User terlambat, Driver sudah datang

| Item | Nilai |
|---|---|
| Standar penjemputan | 06:00 |
| Driver menyatakan sudah siap di lokasi | 06:00 (klaim dalam catatan) |
| User konfirmasi naik | **06:30** |
| Hasil jam masuk otomatis | **06:30** |
| Contoh hasil koreksi GA jika diterima | **06:00** |

User baru naik 06:30, sehingga sistem menghitung **06:30** terlebih dahulu. Driver dapat menulis kronologi bahwa ia sudah datang 06:00 dan menunggu User. GA/IT meninjau lalu **boleh** mengubah jam yang diakui ke 06:00 apabila bukti dan kebijakan mendukung.

**Jangan** menerapkan `User Naik − 30 menit` pada kategori MESS. **Jangan** otomatis menggunakan jadwal standar 06:00 sebagai jam masuk bila aktual naik 06:30; koreksi membutuhkan review.

### 6.2 ABSENSI PULANG MESS

```text
JAM_PULANG_OTOMATIS_MESS = WAKTU_AKTUAL_USER_KONFIRMASI_TURUN
```

#### Contoh H — User turun di rumah/lokasi kendaraan disimpan

| Item | Nilai |
|---|---|
| User | Bapak Omura |
| User konfirmasi turun | **18:30** |
| Hasil jam pulang otomatis | **18:30** |

**Tidak ditambah 15 menit secara otomatis.** Usulan toleransi 15 menit dari pembahasan lama **tidak menjadi rumus yang berlaku saat ini**. Jika ada pekerjaan tambahan yang memang sah, Driver boleh memberi catatan dan GA/IT dapat melakukan revisi.

### 6.3 Contoh durasi kerja harian MESS

```text
User naik pagi      : 06:00
Jam masuk otomatis  : 06:00

User turun sore     : 19:00
Jam pulang otomatis : 19:00

DURASI KERJA OTOMATIS = 19:00 - 06:00 = 13 jam
```

---

## 7. Matriks perbandingan AST versus MESS

| Aspek | Asal AST | Asal MESS |
|---|---|---|
| Sumber jam masuk | Konfirmasi aktual User naik | Konfirmasi aktual User naik |
| **Rumus jam masuk** | **User Naik − standar tempuh AST→User** | **User Naik** |
| Sumber jam pulang | Konfirmasi aktual User turun | Konfirmasi aktual User turun |
| **Rumus jam pulang** | **User Turun + standar tempuh User→AST** | **User Turun** |
| Jadwal penjemputan | Referensi pembanding/anomali | Referensi pembanding/anomali |
| Waktu Driver pilih User | Audit, bukan pemicu jam kerja | Audit, bukan pemicu jam kerja |
| GPS pada konfirmasi | Simpan bila berhasil | Simpan bila berhasil |
| Scan Security | Bukan syarat untuk rumus ini | Tidak diperlukan |
| Catatan kronologi Driver | Ada | Ada |
| Revisi GA/IT | Ada | Ada |
| Toleransi 15 menit otomatis | Tidak | Tidak |

---

## 8. Perhitungan durasi, sesi lintas hari, dan rekap

### 8.1 Rumus durasi kerja harian

```text
JAM_MASUK_DIAKUI  = hasil otomatis, atau hasil revisi GA/IT jika ada
JAM_PULANG_DIAKUI = hasil otomatis, atau hasil revisi GA/IT jika ada

DURASI_KERJA_DIAKUI = JAM_PULANG_DIAKUI - JAM_MASUK_DIAKUI
```

Simpan dua hasil:

- **Durasi otomatis:** dari `jam_masuk_otomatis` ke `jam_pulang_otomatis`.
- **Durasi diakui:** dari `jam_masuk_diakui` ke `jam_pulang_diakui` setelah penyesuaian bila ada.

Total durasi **bukan** penjumlahan semua durasi perjalanan kecil. Per-Trip dan timer menyetir sudah tidak menjadi fitur aktif sistem.

### 8.2 Absensi lintas hari tetap berlaku

Contoh, jam mulai yang diakui Kamis **06:00** dan jam pulang yang diakui Jumat **03:00** menghasilkan durasi waktu **21 jam** sebelum pemeriksaan/penyesuaian lain.

- Gunakan **datetime lengkap** (tanggal, jam, menit, timezone), bukan hanya string `HH:mm`.
- Sesi kerja tidak otomatis berhenti pukul 00:00.
- Tampilkan tanggal secara eksplisit jika jam pulang berbeda hari.
- Pengelompokan rekap awal bisa mengikuti tanggal awal sesi; pembagian ke periode payroll merupakan kebijakan GA yang masih dapat ditetapkan.
- Durasi sangat panjang harus ditandai untuk pemeriksaan, **bukan dipotong diam-diam**.

### 8.3 Rekap harian dan bulanan

Per Driver, sediakan sekurang-kurangnya: tanggal/sesi kerja, asal AST/MESS, User terkait, waktu User naik dan turun, standar tempuh yang dipakai, jam masuk otomatis, jam pulang otomatis, jam masuk diakui, jam pulang diakui, durasi otomatis, durasi diakui, status review, dan alasan revisi bila ada.

Rekap bulanan menjumlahkan durasi kerja yang diakui berdasarkan aturan pengelompokan perusahaan, dengan kemampuan menelusuri setiap sesi. **Formula lembur, potongan istirahat, dan payroll final masih mengikuti keputusan GA/HR**, jangan mengarang aturan tersebut.

---

## 9. Catatan kronologi dan koreksi GA/IT

### 9.1 Siapa melakukan apa

**Driver:**

- Memilih AST/MESS, kendaraan dan User sesuai alur.
- Melihat hasil hitung jam masuk/pulang otomatis.
- Menambahkan catatan kronologi untuk hari/sesi tersebut, misalnya User terlambat, kondisi jalan, kemacetan, perubahan jadwal, atau pekerjaan tambahan.
- **Tidak dapat mengubah timestamp konfirmasi User maupun menyetujui jam kerja sendiri.**

**User:**

- Login menggunakan akun User terkait.
- Melakukan konfirmasi **Sudah Naik** saat benar-benar naik, serta **Sudah Turun** saat benar-benar turun sesuai kebutuhan flow.
- Konfirmasi mencatat timestamp aktual dan GPS yang tersedia.

**GA / IT:**

- Melihat data mentah dan hasil rumus, standar jadwal, catatan Driver, GPS, serta selisih/anomali.
- Menambahkan komentar/verifikasi dan melakukan koreksi **jam masuk yang diakui**, **jam pulang yang diakui**, atau durasi sesuai kebijakan.
- Dapat membuka kembali data yang telah diverifikasi, dengan jejak audit.

### 9.2 Data mentah harus dipertahankan

**Jangan pernah mengubah** kejadian asli User naik/turun hanya agar sesuai perhitungan payroll. Contoh:

```text
User konfirmasi naik MESS  : 06:30  (RAW, tetap)
Jam masuk otomatis        : 06:30  (hasil formula, tetap tercatat)
Jam masuk setelah koreksi : 06:00  (recognized/approved)
Alasan koreksi            : Driver telah hadir pukul 06:00; bukti diperiksa GA
Petugas koreksi           : identitas GA / IT
Waktu koreksi             : timestamp aksi verifikasi
```

Untuk setiap koreksi, simpan nilai lama, nilai baru, pelaku, waktu, alasan, dan sumber bukti yang digunakan. Status `Approved` otomatis maupun manual **tetap dapat ditinjau ulang** jika ada kejanggalan.

### 9.3 Anomali yang relevan untuk review, bukan vonis otomatis

- User konfirmasi naik jauh setelah standar penjemputan.
- User konfirmasi naik lebih awal dibanding jadwal biasa.
- Driver memilih User setelah jadwal yang seharusnya, tetapi menghasilkan perhitungan mundur.
- User turun sangat malam atau durasi kerja ekstrem.
- Titik GPS konfirmasi berada di luar lokasi yang diharapkan atau GPS tidak tersedia.
- Catatan Driver menyatakan tiba tepat waktu tetapi konfirmasi User baru dilakukan jauh setelahnya.
- Keterlambatan perjalanan kembali ke AST dibanding master waktu tempuh.
- Jadwal penjemputan berubah atas permintaan User.

Sistem boleh memberikan flag untuk GA, tetapi **tidak boleh langsung menuduh Driver curang atau secara otomatis mengubah data tanpa kebijakan eksplisit**.

---

## 10. Data event yang disarankan untuk mock frontend dan API kelak

> Ini adalah **kontrak konseptual**, bukan perintah membuat tabel atau API pada fase frontend saat ini. Nama field dapat berubah ketika backend dirancang.

### 10.1 Driver memilih User

```text
selection_id
service_date / work_session_id
driver_id
user_id
vehicle_id
origin_type: AST | MESS
selected_at              # waktu aktual Driver memilih User
standard_pickup_at        # jadwal acuan pada hari tersebut
standard_outbound_minutes # AST -> User (jika AST)
standard_return_minutes   # User -> AST (jika AST)
standard_snapshot_version
```

### 10.2 Konfirmasi User

```text
confirmation_id
work_session_id
user_id
confirmation_type: BOARDED | DROPPED_OFF
confirmed_at             # timestamp asli kejadian
latitude, longitude
accuracy_m
location_status          # available / unavailable / permission_denied / ...
confirmed_by_user_id
```

### 10.3 Hasil perhitungan & review

```text
work_session_id
origin_type
calculated_start_at
calculated_end_at
calculated_duration_minutes
recognized_start_at
recognized_end_at
recognized_duration_minutes
review_status
review_notes
driver_chronology
revisions[]               # before, after, reason, actor, timestamp
```

**Konfirmasi hanya dianggap berhasil ketika server nantinya menerima dan menyimpan data yang valid.** Saat masih mock, simulasikan penerimaan event dan berbagai status kegagalan secara jelas. Jangan mengarang koordinat seolah-olah GPS nyata.

---

## 11. Aturan validasi dan kasus tepi untuk Codex

1. **Harus ada identitas Driver dan User yang terhubung dengan sesi** agar hasil jam kerja tidak tertukar.
2. Jangan hitung jam masuk sebelum event **User naik** tersedia; jika belum, tampilkan status **Menunggu Konfirmasi User**.
3. Jangan hitung jam pulang sebelum event **User turun** yang relevan tersedia; jika belum, tampilkan status **Menunggu Konfirmasi Pulang**.
4. **Asal AST/MESS memutuskan rumus**. Jangan memakai satu rumus sama untuk semua User.
5. Gunakan durasi standar yang di-snapshot per sesi; master yang berubah tidak memengaruhi histori tanpa proses koreksi tercatat.
6. Jadwal standar **bukan** waktu konfirmasi. Jangan substitusi tanpa proses pengecualian/otorisasi.
7. Timestamp pilih User **bukan jam absensi masuk**, baik AST maupun MESS.
8. User terlambat: simpan waktu aktual dan beri ruang Driver menulis catatan, lalu review GA.
9. User lebih awal: hasil otomatis dapat lebih awal dari standar; jangan dibulatkan diam-diam.
10. Driver AST mengalami macet setelah User turun: jam pulang otomatis tetap rumus; koreksi hanya lewat GA/IT.
11. Driver MESS: **tidak ada otomatis +15 menit** saat User turun.
12. Tidak ada konfirmasi Security yang menjadi prasyarat jam masuk/pulang dalam flow ini.
13. Jika User lupa konfirmasi atau GPS gagal: tandai data belum lengkap/perlu pemeriksaan. Jangan buat timestamp/GPS palsu; mekanisme penggantian bukti menunggu kebijakan GA.
14. Cegah duplikasi konfirmasi yang sama untuk sesi/aksi yang sama; jika diperlukan perbaikan, gunakan mekanisme koreksi tercatat.
15. Jika satu Driver menjemput **lebih dari satu User**, atau terdapat lebih dari satu konfirmasi naik/turun dalam satu hari, **aturan pemilihan event sebagai dasar jam masuk/pulang masih TBD**. Jangan otomatis pilih yang pertama/terakhir tanpa kebijakan yang dinyatakan.
16. Jika User mengganti lokasi/rute dan membutuhkan standar tempuh berbeda, keputusan pemilihan standar baru dan otorisasinya tetap perlu disetujui GA.
17. Durasi boleh melintasi tengah malam dan tanggal akhir bulan; hitung menggunakan tanggal/waktu penuh.
18. Jangan menghitung durasi negatif; jika event tidak konsisten, beri status perlu perbaikan/review.
19. Data akhir yang sudah diakui dapat ditinjau ulang; jangan hilangkan audit trail.
20. Overtime/lembur **belum ditentukan secara final** dari durasi otomatis saja.

---

## 12. Checklist skenario simulasi frontend (minimal)

| ID | Kondisi | Hasil yang diharapkan |
|---|---|---|
| AST-01 | Pak Agus naik 06:00; tempuh 30 menit | Masuk 05:30 |
| AST-02 | Pak Agus naik 05:50; tempuh 30 menit | Masuk 05:20 |
| AST-03 | Pak Agus naik 06:20; tempuh 30 menit | Masuk otomatis 05:50; Driver bisa menulis kronologi; GA bisa revisi 05:30 |
| AST-04 | Pak Agus turun 19:00; kembali AST 30 menit | Pulang 19:30 |
| AST-05 | User turun 19:00, driver mengaku tiba AST 20:00 akibat macet | Pulang otomatis 19:30; dapat diajukan koreksi GA menjadi 20:00 |
| AST-06 | Naik 06:00 dan turun 19:00, masing-masing tempuh 30 menit | Masuk 05:30; pulang 19:30; durasi otomatis 14 jam |
| MESS-01 | Omura naik 06:00 | Masuk 06:00 |
| MESS-02 | Omura naik 06:30; standar 06:00 | Masuk otomatis 06:30; Driver dapat mengajukan koreksi 06:00 |
| MESS-03 | Omura turun 18:30 | Pulang 18:30, tanpa +15 menit |
| MESS-04 | Omura naik 06:00 dan turun 19:00 | Durasi otomatis 13 jam |
| BOTH-01 | Driver memilih User jauh sebelum atau sesudah jadwal | Timestamp pemilihan dicatat, tidak dipakai langsung sebagai jam masuk |
| BOTH-02 | User belum konfirmasi naik | Absensi masuk belum dapat dihitung dari formula |
| BOTH-03 | User belum konfirmasi turun | Jam pulang belum dapat dihitung |
| BOTH-04 | GA merevisi jam masuk atau pulang | Hasil diakui berubah, data konfirmasi asli tetap |
| BOTH-05 | Sesi kerja melintasi tengah malam | Durasi dihitung dengan datetime yang benar |
| BOTH-06 | Master durasi diubah setelah sesi lama selesai | Sesi lama tetap menggunakan snapshot standar historis |
| BOTH-07 | Ada catatan/anomali pada sesi yang telah Approved | GA/IT masih bisa meninjau dan merevisi dengan audit |
| BOTH-08 | User request perubahan jadwal penjemputan | Jadwal baru tercatat; konfirmasi aktual tetap dasar perhitungan |

---

## 13. Hal yang sudah diputuskan versus yang masih terbuka

### CURRENT — acuan terbaru yang harus diterapkan

- Ada dua rumus, AST dan MESS, persis seperti pada bagian 5–7.
- Jam masuk otomatis **menunggu konfirmasi User naik**; jam pulang otomatis **menunggu konfirmasi User turun**.
- Driver memilih User, tetapi aksi memilih **bukan** timestamp jam kerja.
- Master standar tempuh untuk kendaraan AST memengaruhi hasil hitung.
- Ada catatan kronologi Driver dan koreksi GA/IT.
- Waktu konfirmasi User serta GPS yang tersedia harus dipertahankan sebagai bukti mentah.
- Durasi kerja harian dan rekap bulanan tetap penting sebagai acuan Time Card.
- Tidak perlu per-Trip, tracking perjalanan kontinu, atau Business Trip pada lingkup saat ini.
- Tidak ada syarat scan Security untuk menetapkan jam masuk/pulang menurut rumus terbaru.

### TBD — jangan diputuskan sendiri oleh AI Agent

- Bagaimana memilih User/event acuan apabila Driver melayani beberapa User pada satu hari atau beberapa penjemputan/pengantaran.
- Cara penanganan User lupa konfirmasi, tidak memiliki akses internet, atau GPS gagal.
- Ambang batas penyimpangan waktu yang otomatis memunculkan anomali.
- Aturan permintaan User mengubah jadwal untuk hari yang sama dan siapa yang harus menyetujui setiap jenis perubahan.
- Kapan sebuah sesi dinyatakan final bagi payroll dan bagaimana prosedur revisi setelah periode penggajian dikunci.
- Detail kebijakan lembur, waktu standby, dan penghitungan waktu kerja yang diakui sesuai aturan perusahaan.
- Pemisahan durasi master perjalanan pergi dan pulang apabila rute/lokasi berbeda.
- Aturan saat penggantian kendaraan atau perpindahan AST/MESS dalam satu sesi kerja.
- Kebutuhan bukti tambahan untuk catatan Driver yang mengklaim tiba lebih awal atau mengalami kemacetan.

### SUPERSEDED — jangan digunakan untuk rumus aktif

- Jam masuk otomatis selalu sama dengan standar jam berangkat, tanpa mempertimbangkan kapan User benar-benar naik.
- Jam masuk ditentukan oleh Driver klik “Mulai Penjemputan”.
- Jam kerja dimulai oleh scan Security kendaraan keluar.
- Penghitungan setiap Trip beserta timer Drive In/Trip Completed.
- User harus scan/konfirmasi turun **setiap penjemputan pagi AST** untuk membentuk absensi masuk.
- Absensi MESS pulang otomatis ditambah 15 menit setelah User turun.
- Business Trip menjadi bagian menu/flow aktif (ditunda sampai instruksi baru).
- Kewajiban shift dan status terlambat otomatis yang pernah dibahas pada versi lama.

---

## 14. Cara memigrasikan implementasi lama pada frontend

**Instruksi untuk Codex:**

1. Baca implementasi saat ini; temukan halaman, store, composable, mock service, dan simulasi rumus absensi lama.
2. Identifikasi bagian yang masih bergantung pada timer Trip, konfirmasi Security, jadwal standar sebagai jam masuk mutlak, atau tindakan Driver sebagai jam mulai.
3. Ganti sumber perhitungan dengan **event User naik/turun** dan **snapshot master waktu tempuh** berdasarkan origin AST/MESS.
4. Pertahankan pemisahan data mentah, hasil otomatis, dan koreksi GA/IT dalam state dan demo data.
5. Buat skenario simulasi yang menguji contoh pada bagian 12. Pastikan hasil perhitungan dan transisi status konsisten jika halaman di-refresh sesuai kemampuan mock yang dipilih.
6. Jangan membangun REST API sungguhan, autentikasi produksi, database, atau PWA/TWA/APK pada fase frontend mockup ini.
7. Jika ada konflik dengan dokumen V4 atau dokumen lama, **dokumen rumus V5 ini menang khusus untuk aturan perhitungan absensi AST/MESS**. Bagian lain yang tidak bertentangan dapat dipakai sebagai konteks sementara.
8. Bila detail masih TBD, tuliskan asumsi demo secara jelas dan modular; jangan mengklaim asumsi tersebut sebagai keputusan GA final.

### Acceptance criteria yang mudah dicek

- [ ] AST naik 06:00, tempuh 30 → masuk 05:30.
- [ ] AST naik 05:50, tempuh 30 → masuk 05:20.
- [ ] AST naik 06:20, tempuh 30 → masuk 05:50; GA dapat revisi tanpa mengubah event 06:20.
- [ ] AST turun 19:00, tempuh kembali 30 → pulang 19:30.
- [ ] MESS naik 06:30 → masuk 06:30, meski jadwal 06:00; GA dapat revisi.
- [ ] MESS turun 18:30 → pulang 18:30 (bukan 18:45).
- [ ] Waktu Driver memilih User disimpan untuk histori, **tetapi tidak dipakai sebagai waktu absensi**.
- [ ] Sesi lintas hari dan rekap durasi kerja benar.
- [ ] Catatan Driver, komentar GA/IT, dan audit revisi dapat disimulasikan.
- [ ] Tidak ada modul per-Trip, Business Trip, atau syarat konfirmasi Security yang kembali diperkenalkan tanpa instruksi baru.

---

## 15. Change log

| Tanggal | Versi | Perubahan |
|---|---|---|
| 18 Nov 2026 | V5 | Mengganti penentuan jam masuk berbasis standar keberangkatan langsung menjadi rumus berbasis **User naik aktual**. AST: naik − tempuh, turun + tempuh. MESS: naik = masuk, turun = pulang. Catatan Driver + koreksi GA/IT. Business Trip tetap ditunda. |

**Status akhir dokumen:** Ini adalah **Living Document**. Jika user atau GA mengubah aturan, lakukan pembaruan terarah pada rumus, skenario, dan change log. Jangan menganggap detail TBD sudah final dan jangan menghidupkan kembali flow lama secara otomatis.
