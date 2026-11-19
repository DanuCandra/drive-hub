# AST DriveHub — Business Flow V4: Absensi Otomatis Berbasis Standar User

> **Dokumen konteks utama untuk AI Agent Codex — BACA SEBELUM MENGUBAH PROJECT**  
> **Versi:** V4 / Draft Living Document  
> **Tanggal acuan:** 17 November 2026  
> **Status:** **Rancangan kerja terbaru, bukan kebijakan final 100%**  
> **Lingkup saat ini:** **Full Web — Frontend Mockup Interaktif**  
> **Instruksi utama:** **ROMBAK TOTAL BUSINESS FLOW versi lama dalam project AST DriveHub yang sudah ada. JANGAN membuat project baru.**

---

## 0. PENTING: INSTRUKSI WAJIB UNTUK CODEX

**Konteks perubahan:** Project AST DriveHub sebelumnya sempat dikembangkan sebagai *Driver Attendance & Trip Management* dengan banyak Trip, QR approval Security, durasi menyetir, scan Passenger, Business Trip, Shift, tracking kendaraan, dan berbagai alur lain. **Mayoritas konsep tersebut TELAH DIGANTI** berdasarkan diskusi terbaru bersama GA dan manajemen.

Codex **harus melakukan refactor menyeluruh**, bukan sekadar mengganti label menu. Seluruh state, navigasi, mock data, simulasi peran, dan halaman yang tidak sesuai dengan alur V4 perlu ditinjau ulang.

### 0.1 Apa yang Codex HARUS kerjakan

1. **Audit project Laravel + Vue yang sudah ada**: pahami entrypoint, route, komponen, Pinia store, mock data, navigasi, dan workflow saat ini.
2. **Gunakan dokumen ini sebagai sumber utama aturan bisnis terbaru**, lebih tinggi daripada business flow V1/V2/V3 dan prompt lama jika isinya bertentangan.
3. **Ubah produk dari Trip Management menjadi Driver Attendance & Pickup/Drop-off Management** yang didukung standar jadwal dan konfirmasi User.
4. **Buat alur simulasi end-to-end yang koheren** untuk kendaraan AST dan Mess; pilihan User, kendaraan, jam standar, konfirmasi naik/turun, perubahan jadwal, evaluasi GA, dan rekap waktu harus terhubung.
5. **Pertahankan project dan arsitektur yang telah dipilih**: satu project Laravel, Vue 3 SPA + TypeScript, Vue Router, Pinia, pendekatan REST API-first untuk backend kelak, **tanpa Inertia**.
6. **Fokus pada frontend web dan mock data terlebih dahulu**. Jangan diam-diam membangun autentikasi sungguhan, API produksi, migrasi database bisnis, geolocation production, atau perhitungan payroll resmi kecuali mendapat instruksi baru.
7. **Pisahkan konfigurasi dan aturan bisnis dari komponen tampilan** agar perubahan GA berikutnya tidak mengharuskan refactor besar.
8. **Pertahankan jejak audit/riwayat konsep data**: jadwal standar, timestamp aksi aktual, aktor yang mengonfirmasi, GPS saat aksi, alasan pengecualian, dan koreksi GA.
9. **Rencanakan perubahan dengan aman**. Jangan lakukan penghapusan destruktif ke data yang mungkin sudah ada tanpa inventarisasi dan izin eksplisit; jika ada Git, gunakan commit/branch yang dapat dipulihkan.
10. **Sampaikan daftar perubahan modul lama → baru, serta daftar TBD** dalam ringkasan kerja Codex, tanpa menyatakan seluruh aturan GA sudah final.

### 0.2 Apa yang HARUS DIHENTIKAN / DIHAPUS DARI FLOW AKTIF

- **Tidak ada pembuatan satu `Trip` untuk setiap perjalanan/antar-jemput** sebagai proses utama.
- **Tidak ada timer durasi Trip/mengemudi per perjalanan** untuk workflow aktif.
- **Tidak ada tombol `Drive In` dan `Trip Complete` dengan pengesahan QR** seperti versi lama.
- **Tidak ada ketergantungan pada Security untuk memulai absensi, mengesahkan keberangkatan, maupun menutup absensi** menurut perubahan GA paling baru. Tidak perlu menjadikan Security aktor wajib dalam alur inti V4.
- **Tidak ada kewajiban Passenger biasa scan QR** atau Guest Scan sebagai langkah wajib.
- **Tidak ada modul Business Trip, menu Business Trip, atau simulasi Business Trip** saat ini. **DITUNDA TOTAL sampai pemilik project secara eksplisit memintanya lagi.**
- **Tidak ada modul Shift 1/Shift 2** pada flow terbaru (catatan meeting: *SHIFT di-skip*).
- **Tidak ada fleet tracking**: lokasi terakhir kendaraan, status kendaraan dipakai siapa, sedang dicuci, diservis, tersedia/tidak, live tracking, route history ala Gojek/Grab, maupun GPS terus-menerus.
- **Tidak ada fitur mulai/selesai istirahat**.
- **Tidak ada PWA, TWA, Bubblewrap, atau APK Android saat ini**; semua ditunda.

Bila fitur-fitur lama masih ada di project, **jangan biarkan alurnya menghalangi workflow V4**. Komponen lama dapat diarsipkan sementara secara aman selama refactor, tetapi jangan dianggap bagian dari sistem aktif.

### 0.3 Hierarki aturan apabila terjadi konflik

1. **Prompt terbaru pemilik project kepada Codex** setelah dokumen ini.
2. **Dokumen V4 ini** sebagai acuan bisnis saat ini.
3. **Hasil meeting 16 November 2026 dan dua file Excel** sebagai referensi master waktu dan proses, sepanjang tidak bertentangan dengan revisi 17 November.
4. Dokumen business flow V1/V2/V3 dan implementation lama **hanya referensi sejarah**.

### 0.4 Penanda kepastian

- **CURRENT**: arah keputusan terbaru pemilik project yang dipakai untuk mockup saat ini; masih bisa berubah.
- **PROPOSED**: rekomendasi agar alur dapat berjalan/diuji, **belum disetujui sebagai kebijakan GA final**.
- **TBD**: perlu diputuskan; **jangan ditetapkan diam-diam sebagai aturan payroll**.
- **SUPERSEDED**: keputusan sebelumnya yang telah diganti atau ditunda.

---

## 1. LATAR BELAKANG SISTEM

PT AST Indonesia ingin mengubah pencatatan jam kerja Driver yang sebelumnya bergantung pada laporan manual/self-report (Excel atau Google Form). Pimpinan menghendaki jam kerja yang lebih akurat, transparan, mudah diverifikasi, serta Time Card dan rekap bulanan yang lebih mudah disusun GA.

Dalam kasus nyata, waktu User selesai diantar atau diperkirakan tiba di lokasi simpan bisa berbeda jauh dari laporan Driver. Sistem baru perlu memberi **bukti independen dari User yang benar-benar dijemput/diantar**, menggunakan **standar jam operasional per User**, ditambah timestamp serta titik GPS pada aksi penting. GA/IT dapat menganalisis selisih dan menentukan durasi kerja yang diakui.

**Perubahan filosofinya:** bukan lagi men-track setiap perjalanan mobil, melainkan menyusun **satu sesi kerja Driver per hari/siklus kerja** yang mempunyai jadwal dan rangkaian bukti penjemputan/pengantaran. Perjalanan pagi dan pulang dapat menjadi beberapa event dalam satu sesi kerja yang sama, **bukan sejumlah Trip terpisah dengan timer sendiri-sendiri**.

### 1.1 Sasaran bisnis

- Jam mulai kerja **otomatis berasal dari master standar waktu keberangkatan User yang dipilih**, mempertimbangkan asal kendaraan **AST atau Mess**, bukan waktu Driver menekan tombol.
- User yang dilayani **mengonfirmasi benar-benar naik dan turun**; sistem mencatat timestamp dan lokasi tiap konfirmasi.
- Memahami **standar waktu jemput, standar pulang, estimasi waktu tempuh**, dan variasinya per User/penugasan.
- Mengurangi peluang manipulasi absen dan lembur; penyimpangan ditandai untuk **review GA**, bukan otomatis dianggap pelanggaran.
- Mendukung pengajuan jemput lebih awal oleh User/Management, dengan alasan dan otorisasi yang tercatat.
- Mendukung kendaraan yang disimpan di AST dan yang disimpan di Mess/rumah Management.
- Menyediakan **rekap sesi kerja harian/bulanan, Time Card, dan analisis overtime**.
- Memudahkan Driver dan User: **tidak perlu mencatat Trip per perjalanan, tidak perlu Security approval untuk absensi normal versi terbaru**.
- Memastikan GA dapat merevisi **jam kerja yang diakui** tanpa merusak waktu kejadian asli.

### 1.2 Bukan sasaran saat ini

Tidak mengelola live map/riwayat rute, status service/cuci kendaraan, aset armada kompleks, sistem reservasi kendaraan, durasi menyetir per Trip, Business Trip, Shift, GPS background, atau payroll nominal dalam rupiah tanpa kebijakan GA/HR.

---

## 2. REFERENSI YANG SUDAH DIBAHAS

Sumber konteks terdiri dari diskusi pemilik project dengan AI, arahan manajemen/GA, catatan meeting **16 November 2026**, dan dua spreadsheet berikut. Kedua spreadsheet adalah **referensi proses dan contoh master data**, bukan kebijakan yang tidak dapat diubah.

### 2.1 `Flow kerja Driver rev 02.xlsx`

Workbook ini memiliki **empat sheet**:

1. `Schedule ` — jadwal perencanaan studi, master standar waktu, brainstorming HR–IT, mockup, review, pembangunan sistem, sosialisasi, trial, dan implementasi.
2. `Standar Waktu` — master contoh NOPOL, jenis kendaraan, Driver, User jemput pagi, standar jam berangkat dari AST/Mess, jam penjemputan, waktu tempuh, User antar pulang, jam standar pulang, serta catatan `MESS`.
3. `Bhe Nov` — pembanding catatan absensi Bhe dengan catatan waktu Omura, perkiraan sampai Mess, dan selisih waktu (terdapat baris yang ditandai untuk pemeriksaan).
4. `Bhe Okt` — data aktivitas/kehadiran Omura pada Oktober sebagai bahan referensi.

**Contoh dari sheet `Standar Waktu`** (nilainya dapat berubah di master aplikasi):

| Driver pada Excel | User yang tercatat | Standar berangkat | Target jemput | Referensi standar pulang | Catatan |
|---|---|---:|---:|---:|---|
| ANANG | Andreas, Yuli, Asti | 05:30 | 06:00 | 18:30 | Beberapa User dalam satu baris |
| WIDI | Aijaz | 05:45 | 06:15 | 19:30 | Standar berbeda per assignment |
| ANDHORIN / NUR | Larno, Puthut | 05:30 | 06:15 | 18:30 | Contoh AST → lokasi User |
| GHOFAR | Mr Harada | 06:00 | 06:00 | 20:00 | `MESS` |
| DARTO | Mr Khoo, Mr Tan | 06:00 | 06:00 | 18:30 | `MESS` |
| BHE | Mr Omura-Family | 06:00 | 06:00 | 21:00 | `MESS` |

**Penting:** Kolom `User (pulang)` dan `Standar Waktu by Sistem (Pulang)` dalam file sumber perlu dibedakan; angka standar pulang **bukan bukti User benar-benar turun**. Contoh nama/nomor polisi dari Excel adalah **seed referensi untuk mockup**, bukan daftar final yang harus dianggap lengkap. Baris beberapa User (`Larno, Puthut`; `Andreas, Yuli, Asti`) mengindikasikan kebutuhan penugasan bersama/lebih dari satu User; mekanisme multi-user pada satu sesi masih harus diputuskan detailnya.

### 2.2 `Flow sistem absen driver.xlsx`

Workbook ini memiliki **satu sheet flowchart** (objek drawing Excel, bukan tabel biasa). Isi tahap-tahap pada diagram antara lain:

- `Driver start clock in`
- `Pilih AST` / `Pilih Mess`
- `Pilih user` (contoh Harada/Omura/Agus dan Iwan/Danu/Eko)
- `User klik konfirmasi saat driver sampai di pool penjemputan`
- `User klik konfirmasi saat driver antar ke AST`
- `Driver antar user pulang`
- `User terakhir klik konfirmasi saat sampai rumah`
- `Driver kembali AST`
- `User klik konfirmasi saat sampai mess`
- `Driver selesai bekerja` / `Driver clock out`

**Catatan interpretasi:** Flowchart adalah artefak diskusi **sebelum klarifikasi terbaru**. Label `Driver start clock in` / `Driver clock out` tidak boleh otomatis dijadikan pemicu jam masuk, karena pemilik project kemudian menegaskan bahwa **jam masuk dihitung dari master standar berangkat User**, bukan waktu klik Driver. Formulasi akhir kerja AST/Mess tetap bisa direvisi melalui diskusi GA.

---

## 3. AKTOR DAN WEWENANG (CURRENT)

### 3.1 Driver — akun login

- Melihat penugasan/aktivitas hariannya.
- Memilih **lokasi asal operasional**: `AST` atau `MESS` (opsi lokasi spesifik dapat mengacu master lokasi bila diperlukan).
- Memilih **User yang akan dijemput**; event pemilihan tersimpan dengan timestamp.
- Melihat standar waktu keberangkatan, target penjemputan, estimasi waktu tempuh, dan standar pulang.
- Melihat **kendaraan default** dari master Driver serta **boleh memilih kendaraan lain** dari master kendaraan.
- Melihat konfirmasi User naik/turun dan status pekerjaan.
- Mengajukan alasan/keterangan ketika terjadi penyimpangan, perubahan jadwal, User tidak dapat konfirmasi, atau pekerjaan tambahan.
- Melihat histori absensi, durasi kerja, komentar/verifikasi yang berhak dilihat.
- **Tidak** mengesahkan jam kerja final sendiri.

### 3.2 User / Management yang dijemput — akun login

- Mempunyai identitas pada master User dan akun sendiri.
- Melihat jadwal penjemputannya, nama Driver, kendaraan aktual/plat, lokasi asal, standar berangkat, target jam dijemput, serta status berdasarkan event.
- **Konfirmasi `Sudah Naik` dan `Sudah Turun`** dengan pencatatan waktu dan koordinat GPS saat aksi.
- Mengajukan **request penjemputan lebih awal** dengan tanggal/waktu yang diminta dan alasan.
- Melihat riwayat penjemputan/pengantaran yang berkaitan dengan dirinya.
- Tidak boleh mengubah master standar waktu global atau mengedit catatan absensi asli.

Istilah **User** di dokumen ini berarti **orang yang dilayani/dijemput/diantar**, bukan pengguna generik sistem. User dapat berupa pimpinan bagian/Management atau orang yang didefinisikan GA/IT dalam master.

### 3.3 GA — administrator operasional

- Mengelola master User, Driver, kendaraan, lokasi, standar keberangkatan/jemput/pulang dan toleransi yang menjadi kewenangannya.
- Melihat seluruh sesi kerja dan event konfirmasi, termasuk waktu asli dan GPS.
- Meninjau request perubahan jadwal, pengecualian, selisih terhadap standar, dan dugaan overtime yang tidak wajar.
- Memberi komentar, meminta klarifikasi, menyetujui, menolak, atau mengoreksi **jam kerja yang diakui**.
- Menyusun/verifikasi Time Card dan rekap harian/bulanan.
- Membuka kembali hasil review dengan alasan dan audit log.

### 3.4 IT — Super Admin

- Memiliki seluruh hak GA ditambah kendali penuh akun, role/permission, konfigurasi teknis, audit keseluruhan, dan pengaturan sistem.
- Dapat melakukan koreksi dengan alasan, **tetapi data event waktu/GPS asli harus tetap tersimpan**.

### 3.5 Security — TIDAK WAJIB DALAM FLOW UTAMA V4

Versi sebelumnya melibatkan Security untuk scan QR, approval kendaraan keluar/masuk, dan penyelesaian Trip. **Perubahan terbaru pemilik project berdasarkan usulan GA: tidak perlu konfirmasi Security untuk jam mulai yang mengikuti standar keberangkatan User**; bahkan orientasi proses baru cukup dari pemilihan Driver dan konfirmasi User.

**CURRENT:** hilangkan ketergantungan Security dari simulasi absensi normal. Jika akun Security lama ada di project, jangan memaksa Driver menunggu Security pada alur V4. Keberadaan modul Security legacy dapat dinonaktifkan pada navigasi proses aktif. Tidak perlu menghapus data atau role Security permanen tanpa perintah eksplisit.

**TBD:** bila nanti GA meminta kembali bukti kendaraan benar-benar kembali ke AST, tentukan apakah menggunakan aksi Driver dengan GPS, Security opsional, atau standar waktu; **jangan diam-diam mengembalikan Security sebagai syarat wajib**.

### 3.6 Guest/Tamu — rincian belum final

Sheet Excel menyebut User/tamu dan pada diskusi lama pernah ada guest scan tanpa login, tetapi versi terbaru menekankan **setiap User yang dijemput mempunyai akun**. Karena itu, **jangan hidupkan Guest QR flow lama sebagai kewajiban**. Bila ada penjemputan tamu yang tidak mempunyai akun, sediakan representasi data pada master (atau demo edge case), sementara mekanisme siapa yang mengonfirmasi **ditandai TBD**.

---

## 4. MODEL BISNIS INTI: SATU SESI KERJA, BUKAN TRIP PER PERJALANAN

### 4.1 Entitas konseptual

1. **Driver**: identitas, akun, kendaraan default, konfigurasi operasional.
2. **Vehicle**: plat, tipe, identitas kendaraan; **tanpa** pelacakan posisi terakhir/status servis/cuci/occupancy.
3. **Pickup User**: orang yang dijemput/diantar, akun, lokasi penjemputan/tujuan standar yang boleh diatur.
4. **Location**: lokasi AST atau Mess, titik radius untuk validasi bila dibutuhkan; lokasi User/destination sebagai referensi.
5. **Service Time Standard**: aturan berangkat dari AST/Mess, target dijemput, estimasi perjalanan, standar pulang, dan periode efektifnya.
6. **Pickup Schedule / Daily Assignment**: relasi Driver ↔ User ↔ kendaraan ↔ tanggal ↔ asal operasi dengan snapshot standar waktu.
7. **Work Session / Daily Attendance**: satu rentang kerja Driver, bisa lintas tengah malam, dengan waktu standar dan waktu final yang diakui.
8. **Service Event**: pemilihan User, User naik, User turun, dan event pendukung lain; bukan Trip dengan timer tersendiri.
9. **Schedule Change Request**: request User untuk jemput lebih awal/lainnya, alasan, status keputusan.
10. **Review / Adjustment / Comment**: hasil analisis GA/IT dan perubahan waktu efektif/durasi yang diakui.
11. **Audit Log**: jejak aktivitas, penentu waktu, aktor, perubahan data, dan status review.

**Tidak diperlukan** tabel bisnis `trips` sebagai agregat utama V4 bila bukan kebutuhan integrasi kode existing. Bila project lama terlanjur mempunyai tabel atau mock `trips`, jangan langsung hapus secara destruktif; petakan atau arsipkan dan rancang model baru yang sesuai.

### 4.2 Prinsip pemisahan jam

Jangan campur tiga jenis waktu:

- **Standar jadwal** (misalnya `scheduled_departure=05:30`, `scheduled_pickup=06:15`).
- **Waktu kejadian aktual** (misalnya Driver memilih User 05:10, User konfirmasi naik 06:17, User konfirmasi turun 07:05).
- **Waktu kerja yang diakui GA / sistem** (misalnya `recognized_work_start=05:30`, `recognized_work_end` sesuai aturan yang disetujui, dapat direvisi dengan audit).

Timestamp kejadian **tidak boleh ditimpa** demi menyesuaikan jam standar. Standar juga harus disimpan sebagai **snapshot pada tanggal layanan** agar perubahan master besok tidak mengubah histori kemarin.

---

## 5. MASTER DATA DAN KONFIGURASI

### 5.1 Master Driver (CURRENT)

Field konseptual: ID/nomor karyawan, nama, akun, status aktif, satu **kendaraan default**, dan referensi penugasan User/lokasi yang biasa dilayani. Driver boleh memilih kendaraan lain per aktivitas tanpa mengubah default permanen.

### 5.2 Master Kendaraan (CURRENT)

Minimal: ID, nomor plat/NOPOL, jenis/model, status aktif pilihan master, dan keterangan. Kendaraan dapat dipilih dari daftar oleh Driver.

**Jangan buat** `current_gps`, `current_location`, `currently_used_by`, `maintenance_state`, `washing_state`, `availability_live` atau fleet dispatch hanya karena kode versi lama memilikinya. Ini di luar lingkup aktif.

### 5.3 Master User yang dijemput (CURRENT)

Minimal: ID, nama User, akun login, lokasi jemput default atau lokasi layanan terkait, apakah aktif, kemungkinan kelompok penjemputan, dan relasi standar waktu yang berlaku. User dapat mengajukan perubahan jadwal untuk tanggal tertentu, bukan sembarang menimpa master.

### 5.4 Master lokasi AST / Mess / destination (CURRENT)

- Kategori asal operasi: **AST** atau **MESS**.
- Jika dibutuhkan lebih spesifik, AST 1/AST 2 atau Mess tertentu dapat menjadi entri master lokasi dengan koordinat dan radius terpisah.
- Lokasi User (rumah/pool penjemputan) dan tujuan (AST/rumah/mess/dll.) dapat menjadi master destination bila perlu.
- **GPS diambil saat aksi**, bukan live tracking.

### 5.5 Master Standar Waktu (CURRENT)

Harus fleksibel dan dapat diedit oleh GA/IT. Rekomendasi kunci konfigurasi: **User / kelompok User + asal AST/Mess + lokasi tujuan atau rute standar + periode tanggal berlaku**, dengan Driver/Vehicle override bila disepakati. Minimal menyimpan:

- Standar waktu Driver **berangkat dari asal** untuk menjemput User.
- **Target waktu penjemputan** User.
- Estimasi **waktu tempuh** (misalnya 30/45 menit).
- Standar jam **antar pulang**, perkiraan tiba di lokasi akhir, atau standar waktu pulang yang relevan.
- Status/versi aturan, tanggal efektif, keterangan.
- Toleransi/threshold review yang bisa diubah (jika GA setuju).

**Jangan hardcode `05:30` atau `06:00` untuk semua Driver.** Sheet Excel memperlihatkan standar yang bervariasi, misalnya 05:45 untuk WIDI. Standar Mess juga bisa 06:00, tetapi tetap mengikuti master relevan.

### 5.6 Master konfigurasi pengecualian (TBD/PROPOSED)

- Batas selisih pemilihan User terhadap standar berangkat untuk memicu review.
- Toleransi jam selesai kendaraan Mess, misalnya 15 menit setelah konfirmasi User turun (usulan, **bukan default payroll final**).
- Cara menetapkan jam kerja akhir untuk kendaraan AST setelah User terakhir turun.
- Aturan User request lebih awal disetujui User sendiri vs tetap membutuhkan pemeriksaan GA.
- Penanganan jadwal multi-User/multi lokasi dan pemilihan kendaraan yang berubah.
- Dasar perhitungan overtime, istirahat yang diakui, dan penguncian Time Card.

---

## 6. ATURAN UTAMA JAM MASUK ABSENSI OTOMATIS — SANGAT PENTING

### 6.1 Keputusan terbaru (CURRENT)

**Jam masuk kerja Driver dihitung dari `standar keberangkatan dari AST/Mess` untuk User yang dipilih berdasarkan master jadwal.**

**BUKAN** dihitung dari:

- Waktu Driver menekan `Clock IN`.
- Waktu Driver menekan `Mulai Penjemputan`.
- Waktu Driver memilih User dari dropdown.
- Waktu Security approve kendaraan keluar.
- Waktu User menekan `Sudah Naik`.

Driver **memilih User**, dan aplikasi **menentukan jam mulai kerja standar untuk tanggal pelayanan tersebut**. Waktu aksi tetap direkam sebagai bukti, tidak menjadi pemicu jam efektif.

### 6.2 Contoh konkret

User **Pak Larno** (atau penugasan Larno/Puthut), lokasi asal **AST**, standar berangkat **05:30**, target dijemput **06:15**.

- Driver memilih User pukul **05:15**.
- `selected_user_at = 05:15` (bukti aktual).
- `scheduled_departure_at = 05:30`.
- `recognized_start_at = 05:30` sebagai **perhitungan awal sementara**.
- User mengonfirmasi naik pukul **06:15**; simpan timestamp dan GPS.
- User mengonfirmasi turun di AST pukul **07:00**; simpan timestamp dan GPS.
- **Jam mulai di Time Card tetap 05:30**, kecuali terdapat permintaan jadwal sah atau koreksi GA/IT.

**Contoh Pak Agus** yang pernah digunakan dalam diskusi: standar berangkat AST **05:30**, target dijemput **06:00**. Jam masuk otomatis **05:30**. Angka ini contoh diskusi, bukan harus identik dengan entri Excel.

### 6.3 Perlindungan terhadap backdating / manipulasi (PROPOSED)

Meskipun jam efektif berasal dari master, **Driver tidak boleh bebas memilih User pada siang hari lalu mengklaim otomatis mulai 05:30 tanpa diperiksa**. Rekomendasi:

1. Simpan timestamp server saat Driver memilih User.
2. Tampilkan dan tandai selisih pemilihan terhadap standar berangkat.
3. Korelasikan dengan konfirmasi User `Sudah Naik` dan `Sudah Turun` serta GPS.
4. Jika pilihan terlambat secara tidak wajar atau konfirmasi tidak sesuai, beri label `NEEDS_GA_REVIEW`.
5. Biarkan jam standar tetap tercatat sebagai **usulan awal perhitungan**, tetapi jangan otomatis mengesahkannya sebagai payroll final pada kasus tersebut.
6. GA/IT dapat merevisi jam efektif dengan alasan tanpa mengganti timestamp aslinya.

Ambang waktu dan kebijakan apakah pemilihan User yang sangat terlambat harus ditolak, ditandai, atau otomatis disesuaikan adalah **TBD**, bukan boleh ditentukan sendiri oleh Codex.

### 6.4 Tidak ada status "terlambat" (CURRENT)

Jangan memberi label `LATE` kepada Driver hanya karena event terjadi setelah standar. Perbedaan jadwal boleh diberi indikator **selisih/perlu pemeriksaan**, bukan otomatis menyatakan pelanggaran kehadiran.

---

## 7. WORKFLOW PAGI — KENDARAAN ASAL AST

### 7.1 Skenario utama (CURRENT)

1. Driver login.
2. Pilih **asal operasi = AST** (bila ada AST 1/2, bisa memilih entri yang tepat).
3. Kendaraan default otomatis terisi; Driver bisa memilih kendaraan lain.
4. Driver pilih **User / penugasan User yang dijemput** dari dropdown master.
5. Sistem memuat standar berangkat dari AST, target jam jemput, estimasi tempuh, dan standar pulang. Tanggal aktivitas serta waktu pemilihan User dicatat.
6. **Sesi kerja mulai diperhitungkan secara otomatis dari jam berangkat standar User** untuk hari tersebut (contoh 05:30), bukan dari tombol Driver.
7. Driver menuju lokasi penjemputan. **Tidak ada Security approval wajib**; tidak perlu QR approval Trip.
8. User yang dijemput masuk ke akun sendiri dan menekan **`Sudah Naik`**. Simpan waktu server + GPS dan User yang melakukan konfirmasi.
9. Driver mengantar User ke AST.
10. User menekan **`Sudah Turun`** saat tiba di AST. Simpan waktu server + GPS.
11. Driver kembali standby/bekerja sesuai kebutuhan perusahaan. **Jam kerja harian BELUM berakhir hanya karena User turun di AST pada pagi hari**.
12. Sore hari ada fase antar pulang. Tidak perlu membuat Trip baru; sistem merekam fase/event layanan pulang pada sesi kerja yang sama.

### 7.2 Contoh angka

| Kegiatan | Contoh waktu | Sumber |
|---|---:|---|
| Driver memilih Larno | 05:15 | Aksi Driver |
| Standar berangkat AST | 05:30 | Master User + asal |
| Target jemput | 06:15 | Master standar |
| User konfirmasi naik | 06:17 | Aksi User + GPS |
| User konfirmasi turun di AST | 07:05 | Aksi User + GPS |
| Driver standby/tugas lain | Sesudah 07:05 | Di dalam sesi kerja yang sama |

**Akibat bisnis:** konfirmasi turun pagi **bukan** Clock OUT kerja. Bila satu User memiliki beberapa konfirmasi penjemputan/pengantaran, masing-masing event disimpan dengan fase dan tanggal-waktu yang jelas.

---

## 8. WORKFLOW SORE — KENDARAAN ASAL AST

1. Sistem mengetahui User yang dijadwalkan diantar pulang dan standar jam pulangnya dari master.
2. Ketika User **naik untuk pulang**, User mengonfirmasi `Sudah Naik` (jika aturan ini digunakan untuk fase pulang; usulan konsisten dengan pencatatan naik/turun — lihat status di bawah).
3. Driver mengantar User ke rumah / lokasi tujuan akhir.
4. User menekan **`Sudah Turun`** setelah benar-benar sampai; waktu + GPS tercatat.
5. Kendaraan yang disimpan di AST **masih harus kembali ke AST** setelah User turun.
6. **Jam kerja tidak boleh dipaksa berhenti otomatis pada waktu User turun di rumah jika Driver masih wajib mengembalikan kendaraan ke AST.**
7. **Tidak ada konfirmasi Security wajib** menurut keputusan terbaru. Mekanisme final mengakui kembalinya Driver ke AST adalah **TBD** (lihat §8.1).
8. GA dapat memeriksa standar pulang, waktu User turun, estimasi kembali AST, dan kejadian tambahan untuk menetapkan durasi akhir.

### 8.1 Cara akhir kerja mobil AST: belum disepakati final (TBD)

Ada dua pendekatan yang dapat disimulasikan sebagai opsi konfigurasi agar mudah diputuskan setelah meeting GA:

- **Opsi A — PROPOSED:** Driver melakukan aksi sederhana `Selesai Bekerja / Kembali AST` ketika kendaraan kembali ke AST, dengan timestamp + GPS/geofence. **Bukan** timestamp untuk jam mulai, dan **tidak perlu Security**. Ini memberi bukti pulang aktual, tetapi menambah satu aksi Driver.
- **Opsi B — PROPOSED:** Sistem mengambil **waktu User terakhir turun + standar durasi kembali ke AST** dari master sebagai estimasi jam selesai, dengan penandaan bila tidak ada bukti kembalinya kendaraan. GA melakukan review/koreksi. Ini lebih otomatis tetapi bukti lokasi kendaraan kembali lebih lemah.

**CURRENT yang pasti:** kendaraan AST harus dikembalikan ke AST; User konfirmasi turun menyimpan bukti aktual; **Security tidak diwajibkan**; waktu kerja akhir yang diakui mesti mempertimbangkan kewajiban kembali AST. **JANGAN diam-diam memilih A atau B sebagai keputusan final payroll.**

### 8.2 Contoh risiko

Jika User turun rumah pukul 17:30 dan estimasi kembali AST 30 menit, waktu perkiraan selesai adalah 18:00. Bila Driver melaporkan pekerjaan sampai 19:30, data itu perlu diperiksa. Namun, **19:30 bukan otomatis kecurangan**, sebab bisa ada kemacetan, perubahan tugas, atau kondisi kerja lainnya; GA harus punya fasilitas klarifikasi dan koreksi.

---

## 9. WORKFLOW KENDARAAN ASAL MESS / RUMAH MANAGEMENT

### 9.1 Prinsip utama (CURRENT)

- Driver memilih **MESS** sebagai asal operasi (lokasi penyimpanan yang terkait User/Management).
- Tidak perlu Security.
- Standar berangkat/jemput **mengikuti master User dan asal MESS**, bukan otomatis satu jam sama untuk semuanya.
- User yang dilayani mengonfirmasi naik dan turun.
- Kendaraan biasanya kembali ke Mess/rumah Management pada akhir tugas.
- Jam kerja akhir **berkaitan erat dengan konfirmasi User turun di lokasi akhir**, berbeda dengan mobil AST yang masih perlu kembali ke AST.

### 9.2 Alur pagi

1. Driver memilih MESS, kendaraan default/alternatif, dan User yang dilayani.
2. Sistem menetapkan jam mulai kerja standar dari master (contoh 06:00, bila sesuai assignment).
3. User melakukan konfirmasi naik ketika dijemput.
4. Driver mengantar User ke AST.
5. User melakukan konfirmasi turun di AST, waktu dan GPS tercatat.
6. **Absensi/sesi kerja tidak otomatis selesai**, karena Driver umumnya masih akan mengantar pulang pada sore hari.

### 9.3 Alur pulang

1. User dijadwalkan pulang, dapat mengajukan perubahan waktu bila perlu.
2. User naik mobil (konfirmasi naik bila digunakan).
3. Driver mengantar kembali ke Mess/rumah Management.
4. User melakukan konfirmasi **`Sudah Turun`** di Mess/rumah Management. Sistem merekam GPS + timestamp.
5. Ini adalah **bukti utama akhir pelayanan** bagi mobil MESS.
6. Ada **usulan** allowance tambahan setelah User turun, misalnya **15 menit** untuk parkir/merapikan kendaraan. **TBD** apakah allowance diberikan otomatis, perlu geofence, berbeda per User, atau memerlukan verifikasi GA.
7. Jika User turun tetapi Driver masih benar-benar mempunyai tugas lain, GA/IT dapat mengevaluasi waktu tambahan dengan alasan/bukti; jangan langsung meniadakan kerja aktual.

### 9.4 Layanan keluarga (CURRENT konteks, aturan lanjut TBD)

Pada catatan meeting, kendaraan MESS dapat **melayani keluarga Management atau tidak melayani keluarga**. Ini perlu tercatat dalam master/penugasan supaya standar layanan dan jam pulang bisa berbeda; **jangan otomatis memberi jam tambahan** hanya dari label `Family`, karena aktivitas dan kebijakan pengakuannya masih perlu arahan GA.

---

## 10. USER/MANAGEMENT — KONFIRMASI NAIK/TURUN

### 10.1 Informasi penjemputan yang terlihat pada akun User (CURRENT)

- Nama Driver yang bertugas.
- Nama/identitas kendaraan dan **plat aktual yang dipilih Driver**.
- Asal kendaraan/operasi: AST atau Mess.
- User/penugasan yang terkait.
- Standar jam berangkat dan target waktu dijemput.
- Perubahan jadwal satu hari bila disetujui.
- Status yang dipicu oleh event yang benar-benar tercatat, misalnya `Dijadwalkan`, `Driver sudah memilih penjemputan`, `Sudah Naik`, `Sudah Turun`.
- Status `Driver menuju lokasi Anda` **hanya jika ada event yang benar-benar membuktikan keberangkatan**. Karena versi V4 tidak mewajibkan aksi `Mulai Penjemputan` atau Security, jangan menjadikan pemilihan User semata-mata sebagai bukti Driver sudah di jalan. Alternatif label yang tidak menyesatkan adalah `Penjemputan disiapkan`, kecuali GA kelak menyepakati event awal tambahan.

**Tidak ada ETA real-time** berdasarkan GPS kontinu. `Target jam jemput` berasal dari master standar.

### 10.2 Aksi User yang diperlukan

- **`Konfirmasi Sudah Naik`** — simpan event boarding dengan waktu server, lokasi GPS, User, Driver/sesi kerja, status, dan sumber konfirmasi.
- **`Konfirmasi Sudah Turun`** — simpan event drop-off dengan waktu server, lokasi GPS, User, Driver/sesi kerja, fase pagi/pulang, dan tujuan aktual jika relevan.

Konfirmasi naik/turun dari User **tidak mengubah jam standar berangkat ke timestamp konfirmasi**. Data tersebut menjadi **bukti pembanding** atas standar dan menjadi dasar review jam akhir.

### 10.3 Kejadian yang belum jelas (TBD)

- User tidak memiliki HP, baterai habis, atau sinyal tidak tersedia.
- User keliru melakukan konfirmasi; cara pembatalan/koreksi dengan audit.
- Satu mobil membawa beberapa User dengan jam naik/turun berbeda.
- User tidak dapat login dan dijemput sebagai tamu.
- Bentuk bukti pengganti jika User tidak melakukan konfirmasi.

Sebaiknya disiapkan **jalan pengecualian yang tidak mengarang timestamp User**. Jika Driver menginput kejadian pengganti, catat sebagai **klaim Driver**, bukan `CONFIRMED_BY_USER`, dan kirim ke review GA. Ini PROPOSED, belum kebijakan final.

---

## 11. REQUEST JEMPUT LEBIH AWAL / PERUBAHAN JADWAL

### 11.1 Prinsip (CURRENT)

- Standard pickup time milik master User/penugasan **tidak boleh diubah Driver sesuka hati**.
- Driver **tidak boleh mengubah jam berangkat menjadi lebih awal** dari standar biasa kecuali ada **konfirmasi/otorisasi dari User terkait atau GA**.
- User dapat membuat **request jemput lebih awal** untuk tanggal tertentu disertai alasan; misalnya ada meeting mendadak.
- Sistem dapat menghitung **usulan jam berangkat baru** dari target waktu jemput baru dikurangi estimasi perjalanan.
- Request dan keputusan yang terjadi harus terlacak, dan **tidak menghapus master standar default**.

### 11.2 Contoh

Standar Pak Agus dari AST: berangkat **05:30**, dijemput **06:00**; estimasi perjalanan 30 menit.

- Pak Agus meminta dijemput **05:30** dengan alasan meeting lebih pagi.
- Sistem mengusulkan jam berangkat AST **05:00** berdasarkan estimasi 30 menit.
- Jadwal khusus satu tanggal diizinkan jika ada otorisasi User atau GA sesuai aturan operasional.
- Sesi kerja dapat memiliki standar awal **05:00** khusus tanggal itu, disertai alasan, pemohon, approver, dan waktu persetujuan.
- **GA tetap dapat memeriksa dan merevisi durasi kerja yang diakui**, meskipun User telah meminta/menyetujui jadwal lebih awal.

### 11.3 Status request yang disarankan (PROPOSED)

`DRAFT → REQUESTED → AUTHORIZED / REJECTED → APPLIED`, dengan tambahan `CANCELLED` jika perlu. Otorisasi User/GA jangan disamakan dengan approval payroll final.

**TBD:** apakah permintaan User sendiri secara otomatis cukup untuk mengizinkan jam lebih awal atau perlu persetujuan kedua; apakah GA perlu diberi notifikasi; dan bagaimana jika User mengajukan request setelah jadwal layanan terjadi. Dalam mockup, skenario bisa disimulasikan tetapi **jangan mengklaim kebijakan ini final**.

---

## 12. JAM KERJA, REKAP HARIAN/BULANAN, DAN OVERTIME

### 12.1 Fokus hanya **durasi kerja**, bukan durasi Trip (CURRENT)

Basis Time Card adalah **durasi kerja Driver dari jam mulai yang diakui hingga jam selesai yang diakui**, dengan penyesuaian sesuai kebijakan GA. **Tidak ada akumulasi timer Trip** karena modul per-Trip telah di-skip.

Sistem perlu mempertahankan minimal:

- `scheduled_start_at` — jam standar berangkat dari master User/asal.
- `actual_event_times` — timestamp pemilihan User, konfirmasi naik/turun, dan aksi akhir lain bila ada.
- `provisional_recognized_start_at` — jam mulai yang dihitung dari master/override sah.
- `provisional_recognized_end_at` — jam akhir sesuai aturan AST/Mess yang disetujui (untuk sementara bisa status *pending*).
- `adjusted_start_at` / `adjusted_end_at` — jika diubah GA/IT.
- `recognized_duration_minutes` — durasi final Time Card.
- `verification_status` dan audit/catatan.

### 12.2 Sesi kerja dapat lintas hari (CURRENT dari pembahasan terdahulu)

Driver boleh memulai Kamis dan baru selesai Jumat dini hari jika benar-benar bekerja. Jangan otomatis membuat Clock OUT pukul 23:59. Simpan timestamp lengkap dengan tanggal dan zona waktu, bukan hanya `HH:mm`.

**TBD:** atribusi jam lintas hari ke rekap per tanggal mulai vs pemisahan kalender, serta formula overtime yang berlaku.

### 12.3 Tidak ada label terlambat (CURRENT)

Jam User/Driver yang berbeda dari standar dipakai untuk analisis. Jangan otomatis menyebut Driver `Terlambat` atau menghukum berdasarkan satu event tanpa investigasi.

### 12.4 Rekap

**Harian per Driver:** tanggal kerja, User/penugasan, asal AST/Mess, kendaraan aktual, standar jam berangkat, event konfirmasi naik/turun, standar pulang, waktu akhir yang diakui, total jam kerja dan status review, penyesuaian jika ada.

**Bulanan per Driver:** jumlah sesi/hari kerja, total durasi kerja yang diakui, total overtime yang disetujui jika kebijakannya tersedia, jumlah anomali, status review, dan laporan Time Card.

Jika jam akhir belum dapat dihitung karena event hilang atau kebijakan masih `TBD`, **jangan tampilkan durasi final palsu**. Gunakan status `PERLU_VERIFIKASI` atau label `ESTIMASI` yang jelas.

---

## 13. VERIFIKASI GA/IT, KOREKSI, DAN AUDIT

### 13.1 Bukti untuk GA

GA bisa membandingkan:

- Standar jam berangkat berdasarkan User dan asal.
- Waktu Driver memilih User dibanding jam standar (untuk mencegah klaim mundur/backdating).
- Waktu `Sudah Naik` dan `Sudah Turun` dari User.
- Koordinat GPS masing-masing event dan kualitas akurasinya.
- Standar tempuh, standar pulang, serta permintaan jadwal khusus.
- Pengakuan waktu akhir AST/Mess dan alasan/kejadian luar biasa.
- Histori keputusan, komentar, koreksi, dan siapa yang melakukannya.

### 13.2 Contoh kejanggalan tanpa otomatis menyalahkan Driver

- Driver memilih User pukul 07:00 padahal jam standar berangkat 05:30.
- User konfirmasi naik jauh setelah target jemput.
- User konfirmasi turun jauh sebelum/lebih lama dari standar pulang.
- Kendaraan Mess: waktu kerja yang diajukan jauh melewati konfirmasi User terakhir turun di rumah/Mess.
- Kendaraan AST: perkiraan sampai kembali AST tidak sesuai dengan waktu akhir yang diakui.
- User melakukan konfirmasi dari koordinat yang jauh dari lokasi yang semestinya.
- User meminta perubahan jadwal terlalu terlambat atau setelah kejadian.
- User dan Driver berbeda pendapat mengenai waktu kegiatan.

Setiap kasus adalah **indikator review**, bukan bukti otomatis kecurangan. Sistem menyediakan alasan, komentar, dan revisi manual.

### 13.3 Hak GA/IT

- Lihat seluruh catatan dan bukti terkait.
- Memberi komentar / meminta klarifikasi Driver atau User.
- Menetapkan `PROVISIONAL`, `NEEDS_REVIEW`, `VERIFIED`, `REOPENED` sesuai desain status.
- Mengubah jam mulai/jam selesai **yang diakui** atau jumlah durasi kerja, dengan alasan wajib.
- Menyetujui atau menolak klaim overtime.
- Memverifikasi, membuka kembali, dan meninjau ulang hasil yang sudah auto-approved sekalipun.
- Audit setiap perubahan: **nilai sebelum, sesudah, alasan, aktor, waktu perubahan**.

**Penting:** Data konfirmasi asli User, waktu Driver memilih User, dan GPS event tidak ditimpa walaupun GA/IT merevisi jam kerja yang diperhitungkan.

### 13.4 Auto-approved tetap bisa direvisi (CURRENT)

Status otomatis tidak berarti final selamanya. Perubahan/kejanggalan yang ditemukan belakangan harus dapat membuka kembali review. Jangan gabungkan status "User sudah mengonfirmasi" dengan "jam kerja sudah disahkan GA".

---

## 14. GPS, GEOFENCE, DAN REALTIME

### 14.1 GPS hanya saat aksi (CURRENT)

Pengambilan koordinat terjadi **hanya pada aksi penting**, terutama:

- User menekan `Sudah Naik`.
- User menekan `Sudah Turun`.
- Aksi Driver yang menjadi bukti pendukung (bila disepakati, misalnya `Kembali AST`).
- Pengecualian/koreksi lapangan bila memang memerlukan koordinat.

**Tidak ada** pengiriman lokasi setiap 5–10 detik; **tidak ada** pelacakan rute, playback, atau ETA GPS real-time. Pada mockup, lokasi GPS adalah contoh simulasi dan harus berlabel demikian.

### 14.2 Geofence

Lokasi AST/Mess/User dapat memiliki koordinat dan radius konfigurasi master jika GA memerlukan validasi. **Bukan** berarti Driver harus Clock IN manual pada radius untuk menjadi acuan jam masuk; aturan jam mulai **tetap berdasarkan standar keberangkatan User**. GPS berfungsi sebagai bukti/validasi aksi yang relevan.

**TBD:** titik mana yang wajib berada di dalam radius, berapa radius yang digunakan, serta bagaimana jika GPS akurasi rendah/tidak tersedia.

### 14.3 Realtime

Notifikasi/status User dapat diperbarui dari event yang benar-benar terjadi. Jangan menyimpulkan Driver sudah dalam perjalanan hanya dari jadwal atau pilihan User bila tidak ada event yang membuktikan keberangkatan. Pada fase mockup gunakan perubahan state lokal; Reverb/Echo belum harus dipasang jika belum diminta.

---

## 15. ALUR STATUS DAN EVENT — REFERENSI CODING

### 15.1 Work Session (konseptual; nama status dapat berubah)

```text
NOT_CREATED
   |
   v
USER_SELECTED / SCHEDULE_ASSIGNED
   |
   v
WORK_DAY_IN_PROGRESS (recognized start berasal dari master)
   |
   +--> PICKUP_USER_CONFIRMED (User naik)
   |
   +--> MORNING_DROP_CONFIRMED (User turun di AST)
   |
   +--> AFTERNOON_PICKUP_CONFIRMED (User naik untuk pulang, jika dipakai)
   |
   +--> FINAL_USER_DROP_CONFIRMED (User turun di rumah/Mess)
   |
   v
END_TIME_PROVISIONAL_OR_PENDING
   |
   +--> NEEDS_GA_REVIEW
   |
   v
VERIFIED / ADJUSTED
   |
   v
TIME_CARD_INCLUDED
```

**Bukan** state machine Trip lama `DRAFT → SECURITY_APPROVED → DRIVE_IN → PASSENGER_SCANNED → COMPLETED`.

### 15.2 Event log minimum

| Event | Aktor | Bukti | Mengubah jam efektif? |
|---|---|---|---|
| `USER_SELECTED` | Driver | User, kendaraan, asal, timestamp | Mencari standar jam mulai; bukan jam aktual klik |
| `USER_BOARDED` | User | Waktu + GPS | Tidak menggeser standar jam mulai |
| `USER_DROPPED_OFF` | User | Waktu + GPS | Bukti selesai pelayanan; tidak selalu akhir sesi kerja |
| `PICKUP_SCHEDULE_CHANGE_REQUESTED` | User | Tanggal, target baru, alasan | Belum sampai diotorisasi |
| `SCHEDULE_CHANGE_AUTHORIZED` | User terkait/GA | Siapa, kapan, alasan | Bisa mengubah standar tanggal tersebut |
| `AST_RETURN_RECORDED` | Driver (usulan) | Waktu + GPS/geofence | Bukti akhir AST, kebijakan TBD |
| `ATTENDANCE_ADJUSTED` | GA/IT | Sebelum/sesudah, alasan | Ya, untuk Time Card |
| `ATTENDANCE_VERIFIED` | GA/IT | Identitas, waktu | Mengesahkan nilai yang diakui |

Event dapat mencakup konteks `MORNING`/`RETURN_HOME` (fase layanan), agar satu User dapat melakukan konfirmasi pada pagi dan sore dalam hari yang sama tanpa dianggap duplikat.

### 15.3 Kondisi guard minimum (simulasi)

- Tidak boleh ada dua sesi kerja aktif yang saling bertabrakan untuk Driver yang sama tanpa penanganan khusus.
- User hanya dapat mengonfirmasi kegiatan yang berkaitan dengan penugasannya, bukan seluruh Driver.
- Satu aksi tidak boleh memproses dua konfirmasi identik karena double-click/retry.
- `Sudah Turun` normalnya harus mengikuti konteks `Sudah Naik`, kecuali masuk jalur pengecualian yang ditandai review.
- Kendaraan yang dipilih Driver untuk aktivitas hari itu harus menjadi plat yang dilihat User, tidak selalu plat default.
- Perubahan jadwal satu hari tidak boleh mengubah master global atau histori sebelumnya.
- Jam akhir tidak boleh lebih awal dari jam mulai efektif tanpa ditandai masalah.
- Data asli harus tersedia ketika GA mengoreksi.

---

## 16. SIMULASI END-TO-END UNTUK MOCKUP

Codex harus menghubungkan aksi lintas role dalam **satu state mock yang konsisten**. Bukan halaman yang cantik tetapi tombolnya tidak saling memengaruhi.

### SKENARIO A — AST: Jemput pagi lalu pulang sore

**Data contoh:** Driver A, asal AST, User Larno, standar berangkat 05:30, target jemput 06:15, kendaraan default dapat diganti.

1. Driver memilih AST, User Larno, kendaraan.
2. Sistem mengisi standar jam masuk **05:30** dan merekam waktu Driver memilih.
3. User Larno melihat Driver, plat kendaraan aktual, jadwal target, status.
4. User mengonfirmasi naik pada waktu contoh 06:15, GPS contoh tercatat.
5. User mengonfirmasi turun di AST pada 07:00, GPS contoh tercatat.
6. Sesi kerja Driver **masih aktif** meskipun proses jemput pagi selesai.
7. Sore User naik untuk pulang, mengonfirmasi bila aturan mock memakai dua konfirmasi.
8. User turun di rumah pada 17:30, GPS contoh tercatat.
9. Kendaraan perlu kembali ke AST; **jam akhir memakai simulasi metode PROPOSED yang diberi label**, bukan angka yang diakui secara palsu.
10. GA dapat melihat jadwal, semua event, selisih dan mengesahkan/merevisi jam kerja.

### SKENARIO B — MESS: Jemput pagi dan antar pulang

1. Driver memilih MESS, User yang dilayani, kendaraan.
2. Jam mulai kerja dari master, misalnya **06:00** bila berlaku.
3. User mengonfirmasi naik dan turun di AST.
4. Sesi kerja tetap aktif hingga fase antar pulang.
5. Sore User naik, lalu turun di Mess/rumah Management.
6. Waktu User terakhir turun menjadi **bukti utama pekerjaan selesai**.
7. Tampilkan opsi **toleransi 15 menit hanya sebagai PROPOSED/TBD**, bukan payroll final otomatis.
8. GA meninjau atau menyetujui hasil.

### SKENARIO C — User minta jemput lebih awal

1. Jadwal default AST berangkat 05:30, jemput 06:00.
2. User meminta dijemput 05:30 dengan alasan yang diisi.
3. Sistem menunjukkan usulan berangkat 05:00 berdasarkan estimasi 30 menit.
4. Otorisasi User/GA tercatat.
5. Hanya **jadwal tanggal tersebut** yang berubah; standar master tetap.
6. GA masih dapat meninjau pengakuan durasi kerja.

### SKENARIO D — Driver memilih User terlambat

1. Master menunjukkan standar berangkat 05:30.
2. Waktu pemilihan User tercatat 07:00.
3. Sistem tidak mengubah fakta jadwal 05:30, tetapi memberi tanda **perlu review**, bukan otomatis mengesahkan seluruh interval.
4. GA dapat memeriksa event User dan merevisi jam yang diakui.

### SKENARIO E — Kendaraan diganti dari default

1. Driver memiliki mobil default dari master.
2. Driver memilih mobil lain pada aktivitas hari ini.
3. User melihat nomor plat **mobil aktual**.
4. Histori hari tersebut menyimpan mobil aktual, sedangkan default Driver tidak berubah.

### SKENARIO F — User pulang jauh lebih lama dari standar

1. Master menunjukkan jam standar pulang tertentu.
2. User ternyata turun lebih malam dan konfirmasinya tercatat bersama GPS.
3. Sistem menandai selisih untuk review, bukan otomatis menuduh Driver.
4. GA mengevaluasi kemungkinan perubahan kebutuhan User/lembur.

### SKENARIO G — Mobil AST masih harus kembali

1. User pulang turun pukul 17:30.
2. Mobil harus dikembalikan ke AST.
3. Sesi kerja **tidak otomatis diakhiri pukul 17:30** hanya karena User turun.
4. Sistem menampilkan bahwa metode akhir waktu AST masih memerlukan aturan (event Driver + GPS atau standard return allowance) dan memungkinkan verifikasi GA.

### SKENARIO H — User lupa konfirmasi

1. User tidak melakukan `Sudah Naik` atau `Sudah Turun`.
2. Sistem tidak mengarang konfirmasi atas nama User.
3. Sesi masuk jalur **pengecualian/needs review**, dengan keterangan Driver dan pemeriksaan GA (PROPOSED).

### SKENARIO I — Lintas tengah malam

1. Sesi kerja dimulai pada tanggal X.
2. Selesai pada tanggal X+1 setelah dini hari.
3. Hitung selisih timestamp sebenarnya tanpa reset pukul 00:00.
4. Atribusi ke rekap harian/bulanan mengikuti aturan TBD yang dikendalikan GA.

### SKENARIO J — Yang sudah disetujui tetap dapat direvisi

1. Sesi normal otomatis dianggap tidak bermasalah.
2. GA kemudian menemukan perbedaan bukti User/standar.
3. GA membuka kembali review, memasukkan alasan dan waktu yang diakui baru.
4. Jam asli, bukti User, dan revisi terdahulu tetap dapat dilihat.

---

## 17. MATRIKS UJI / ACCEPTANCE CASES

| ID | Kondisi | Hasil yang diharapkan |
|---|---|---|
| AC-01 | Driver memilih User asal AST | Jam mulai otomatis mengikuti master User+AST, bukan waktu klik |
| AC-02 | Driver memilih User asal MESS | Jam mulai mengikuti master User+MESS |
| AC-03 | Standar Larno 05:30, Driver pilih 05:15 | Jam mulai yang diperhitungkan 05:30 |
| AC-04 | Standar 05:30, Driver pilih 07:00 | Selisih dicatat/flag review, tidak langsung diakui final tanpa review |
| AC-05 | User konfirmasi naik | Timestamp, aktor, GPS contoh tersimpan |
| AC-06 | User konfirmasi turun | Timestamp, aktor, GPS contoh tersimpan |
| AC-07 | User turun di AST pagi | Sesi kerja Driver **tidak otomatis berakhir** |
| AC-08 | User turun di rumah sore, kendaraan AST | Sistem menghormati kewajiban kembali AST, end rule masih TBD |
| AC-09 | User turun di Mess sore | Konfirmasi menjadi bukti utama akhir pelayanan |
| AC-10 | Usulan toleransi 15 menit Mess | Jelas diberi label PROPOSED sampai disetujui GA |
| AC-11 | Driver pilih plat selain default | User dan histori melihat plat aktual |
| AC-12 | Driver pilih mobil lain | Default driver tidak berubah tanpa edit master |
| AC-13 | User request jemput awal dengan alasan | Tercatat tanggal, target baru, alasan, status |
| AC-14 | Request khusus disetujui | Berpengaruh hanya pada jadwal tanggal terkait |
| AC-15 | Tidak ada izin jadwal awal | Driver tidak dapat menetapkan start awal sendiri |
| AC-16 | Selesai User lebih malam dari standar | Ada analisis selisih untuk GA |
| AC-17 | User lupa konfirmasi | Pengecualian, tidak dipalsukan sebagai konfirmasi User |
| AC-18 | GPS tidak tersedia | Ditandai sumber lokasi tidak tersedia; bukan koordinat palsu |
| AC-19 | Dua konfirmasi identik akibat double-click | Tidak menghasilkan event ganda |
| AC-20 | Driver memilih User tidak terkait | Tidak otomatis diberi hak melihat/mengubah riwayat orang lain |
| AC-21 | User melihat penjemputan | Nama Driver, plat aktual, asal, jadwal, status tersedia |
| AC-22 | User melihat status "menuju" tanpa bukti keberangkatan | Jangan tampilkan klaim real-time yang tidak terbukti |
| AC-23 | Rekap harian | Menampilkan durasi kerja yang diakui/pending secara benar |
| AC-24 | Rekap bulanan | Menjumlah durasi kerja, tidak menjumlah timer Trip |
| AC-25 | Sesi lintas tanggal | Timestamp & durasi tidak terpotong tengah malam |
| AC-26 | GA revisi waktu | Waktu raw tidak berubah, alasan dan audit tersimpan |
| AC-27 | GA review yang auto-approved | Tetap bisa dibuka kembali |
| AC-28 | IT Super Admin | Dapat mengelola master, koreksi, pengaturan, audit |
| AC-29 | Security legacy | Bukan syarat wajib absensi Driver V4 |
| AC-30 | Modul Business Trip lama | Tidak tersedia pada flow/menu aktif |
| AC-31 | Modul Shift lama | Tidak aktif pada flow terbaru |
| AC-32 | Tombol per-Trip / QR lama | Tidak memblokir aktivitas absensi V4 |
| AC-33 | Tidak ada GPS kontinu | Tidak ada simulasi peta rute/live tracking |
| AC-34 | Tidak ada status terlambat | Tidak ada label terlambat otomatis |
| AC-35 | Ada beberapa User dalam master | UI/model bisa merepresentasikan kelompok penugasan atau daftar User tanpa mengarang rule final |
| AC-36 | Pengaturan standar diubah GA | Histori tanggal lampau tetap memakai snapshot standar saat itu |
| AC-37 | Driver memilih User jam sangat dini | Waktu standar tetap jadi referensi, pengecualian butuh dasar User/GA |
| AC-38 | User konfirmasi turun pada tahap yang salah | Guard urutan atau exception yang diberi label jelas |
| AC-39 | Hari kerja belum punya data akhir | Status pending, jangan fabrikasi jam pulang final |
| AC-40 | PWA/TWA/APK diminta? | **Tidak dikerjakan** sampai instruksi baru eksplisit |

---

## 18. MODUL / MENU FUNGSIONAL YANG PERLU DITINJAU ULANG

**Dokumen ini bukan instruksi desain warna/CSS.** Codex boleh berimprovisasi pada visual dan komponen selama **alurnya tetap benar**.

### 18.1 Driver (mobile-only, termasuk jika dibuka di laptop)

- Beranda/sesi kerja hari ini.
- Pilih asal AST/Mess, pilih User, kendaraan default/alternatif.
- Jadwal standar dan informasi konfirmasi.
- Riwayat absensi kerja.
- Keterangan/pengecualian dan komentar bila relevan.
- Akun.

Tidak ada menu Business Trip, per-Trip, timer menyetir, live tracking, atau QR approval Security yang diwajibkan.

### 18.2 User / Management (mobile-only)

- Jadwal Penjemputan Saya.
- Informasi Driver dan kendaraan/plat aktual.
- Konfirmasi Sudah Naik / Sudah Turun (terkait fase pagi/pulang).
- Request penjemputan lebih awal/perubahan jadwal.
- Riwayat layanan terkait dirinya.
- Akun.

### 18.3 GA (desktop dashboard)

- Overview sesi Driver dan exception.
- Absensi/Time Card/review overtime.
- Master Driver, Kendaraan, User, AST/Mess, standar jadwal/destination.
- Request perubahan jadwal dan histori konfirmasi.
- Verifikasi/revisi/komentar dan rekap harian/bulanan.

### 18.4 IT (desktop Super Admin)

Semua menu GA serta user/role management, system settings, audit log, dan kontrol teknis.

### 18.5 Security

**Tidak menjadi aktor wajib untuk flow aktif V4.** Jika dashboard Security sudah terlanjur dibuat, Codex harus mengidentifikasi dependensi serta mengusulkan deaktivasi/penyederhanaan, bukan mempertahankan Security sebagai langkah wajib untuk keberangkatan/akhir kerja.

---

## 19. BATAS TEKNIS YANG TETAP DIPERTAHANKAN

Dari dokumen `AST_DriveHub_TECH_STACK_WEB_FIRST.md`, prinsip berikut tetap berlaku:

- **Satu repository/project Laravel** dengan **Vue 3 + TypeScript SPA** di project yang sama.
- **Tanpa Inertia.js**.
- Vue Router, Pinia, Vite; UI library sesuai setup project, jangan reinstall tanpa alasan.
- Backend kelak menggunakan **Laravel REST API versioned (`/api/v1`)** agar layanan dapat dipakai klien lain.
- Sekarang **frontend prototype dengan mock data**, state lintas role yang berfungsi, termasuk simulasi perpindahan akun.
- **Jangan langsung mengimplementasikan backend, database bisnis, Sanctum login sungguhan, Redis, Reverb, worker, atau queue** tanpa instruksi.
- GPS **hanya saat action**, rute kendaraan tidak dilacak terus-menerus.
- **PWA + TWA + APK Android ditunda**; tetap versi full web untuk Android/iPhone browser dan desktop.

**Prinsip desain kode:** `mockService` / `repository` / `types` / `domainRules` terpisah dari Vue pages. Jangan tempatkan semua ketentuan jam kerja di dalam komponen UI. Siapkan `TimeStandardResolver`, `AttendanceCalculator` (belum final payroll), dan `ReviewFlagEvaluator` sebagai modul logika simulasi yang nanti dapat diganti backend API dengan kontrak yang tetap.

---

## 20. RENCANA REFAC​TOR PROJECT LAMA UNTUK CODEX

### Tahap 1 — Audit (tidak langsung hapus)

- Inventarisasi semua menu, route, komponen, store, mock schema, dan perhitungan `Trip`/QR/Security/Shift/Business Trip.
- Catat modul yang masih bermanfaat, misalnya master data kendaraan, akun, komentar, histori event, review GA, komponen laporan.
- Catat bagian yang sudah *superseded* dan penyesuaian dependensinya.

### Tahap 2 — Model bisnis V4

- Definisikan tipe `Driver`, `Vehicle`, `PickupUser`, `Location`, `ServiceTimeStandard`, `DailyAssignment`, `WorkSession`, `ServiceEvent`, `ScheduleChangeRequest`, `AttendanceReview`.
- Masukkan seed referensi jadwal bervariasi dari Excel.
- Pastikan satu `WorkSession` dapat memiliki event pagi/sore dan lintas tengah malam.
- Pisahkan `scheduled` / `actual event` / `recognized`.

### Tahap 3 — Refactor frontend terhubung

- Bangun/ubah workflow Driver: pilih AST/Mess → User → kendaraan → standar jam masuk otomatis.
- Bangun/ubah workflow User: informasi penjemputan → konfirmasi naik/turun → request awal.
- Bangun/ubah workflow GA/IT: master standar jadwal, histori absensi, exception, koreksi, verifikasi.
- Sediakan **state demo lintas role**: User yang sama harus melihat assignment yang Driver pilih, GA melihat log yang sama.
- Hilangkan menu maupun guard lama yang mengharuskan `Trip DRAFT → Security Approve → Drive In → End`.

### Tahap 4 — Simulasi dan verifikasi

- Jalankan skenario A–J dan acceptance test di §17.
- Pastikan seluruh status berdasarkan event yang benar-benar ada, bukan status hasil asumsi.
- Jangan sebut nilai `estimasi` sebagai `durasi final verified`.
- Pastikan konfirmasi naik/turun mencatat identitas User dan waktu serta titik GPS simulasi.

### Tahap 5 — Review bisnis

- Tampilkan kepada pemilik project hasil perombakan dan daftar keputusan TBD.
- Ikuti perubahan hasil meeting berikutnya melalui dokumen ini; revisi hanya bagian yang berubah.
- **Jangan memulai backend/PWA/TWA tanpa permintaan eksplisit.**

---

## 21. OPEN DECISIONS / TBD (WAJIB TETAP TERBUKA)

| ID | Pertanyaan kebijakan | Status |
|---|---|---|
| TBD-01 | Akhir jam kerja AST: aksi Driver kembali dengan GPS atau estimasi standar dari User terakhir turun? | **TBD** |
| TBD-02 | Apakah Mess otomatis mendapat +15 menit setelah User terakhir turun, atau sekadar ambang review? | **TBD** |
| TBD-03 | Apakah konfirmasi `Sudah Naik` pada fase pulang selalu wajib? | **TBD** |
| TBD-04 | Bagaimana menangani beberapa User/kelompok penjemputan pada satu hari dengan jam berbeda? | **TBD** |
| TBD-05 | Bagaimana User tanpa akun/tamu melakukan konfirmasi sah? | **TBD** |
| TBD-06 | Syarat approval perubahan jadwal: User terkait atau GA, serta kapan GA harus ikut mengesahkan? | **TBD detail** |
| TBD-07 | Batas toleransi/threshold selisih untuk flag GA review? | **TBD** |
| TBD-08 | Mekanisme fallback jika User/GPS tidak tersedia atau sinyal lemah? | **TBD** |
| TBD-09 | Lokasi AST/Mess mana yang wajib geofence untuk event tertentu? | **TBD** |
| TBD-10 | Formula lembur/payroll: standar harian/mingguan, jam istirahat yang diakui, pembulatan, hari libur? | **TBD** |
| TBD-11 | Rekap lintas tengah malam/akhir bulan diatribusikan ke tanggal mana? | **TBD** |
| TBD-12 | Bagaimana mencatat tugas tambahan Driver setelah User terakhir turun? | **TBD** |
| TBD-13 | Bagaimana mengubah jadwal/pemilihan User pada hari yang sudah berjalan? | **TBD** |
| TBD-14 | Apakah User hanya satu akun per orang atau mendukung konfirmasi rombongan/keluarga? | **TBD** |
| TBD-15 | Kebijakan kapan sesi kerja dianggap selesai jika aksi User turun tidak terjadi? | **TBD** |
| TBD-16 | Detail izin tambahan/pengecualian jika Driver diklaim bekerja lebih awal dari standar tanpa request User sebelumnya? | **TBD** |

**Dilarang menyelesaikan TBD dengan mengarang kebijakan lalu mengklaim telah disepakati GA.** Untuk kebutuhan demo, pilih asumsi **PROPOSED** yang jelas labelnya dan mudah diganti.

---

## 22. CONTOH DATA KONSEPTUAL (BUKAN SCHEMA DATABASE FINAL)

```json
{
  "serviceDate": "2026-11-17",
  "driverId": "driver-demo-01",
  "operationOrigin": "AST",
  "vehicleId": "vehicle-demo-01",
  "vehiclePlate": "H 1185 HY",
  "pickupUsers": ["Larno", "Puthut"],
  "standardSnapshot": {
    "departureFromOrigin": "05:30",
    "pickupTarget": "06:15",
    "returnHomeTarget": "18:30"
  },
  "selectionEvent": {
    "type": "USER_SELECTED",
    "at": "2026-11-17T05:15:00+07:00",
    "actor": "driver-demo-01"
  },
  "workAttendance": {
    "provisionalRecognizedStartAt": "2026-11-17T05:30:00+07:00",
    "provisionalRecognizedEndAt": null,
    "verificationStatus": "PENDING_END_RULE"
  },
  "events": [
    {
      "type": "USER_BOARDED",
      "phase": "MORNING",
      "at": "2026-11-17T06:17:00+07:00",
      "confirmedByUserId": "user-larno",
      "gps": { "lat": null, "lng": null, "accuracyMeters": null },
      "gpsEvidence": "SIMULATED_IN_MOCKUP"
    },
    {
      "type": "USER_DROPPED_OFF",
      "phase": "MORNING",
      "at": "2026-11-17T07:05:00+07:00",
      "confirmedByUserId": "user-larno",
      "gps": { "lat": null, "lng": null, "accuracyMeters": null },
      "gpsEvidence": "SIMULATED_IN_MOCKUP"
    }
  ],
  "review": {
    "requiresGaReview": false,
    "flags": [],
    "recognizedMinutes": null
  }
}
```

**Sifat data contoh:** Nama/plat/waktu berasal dari referensi meeting/Excel, sedangkan struktur JSON dan identitas demo adalah rekomendasi konseptual. `gps` sengaja `null` karena dalam mockup tidak ada GPS asli; gunakan seed titik contoh yang diberi label simulasi jika diperlukan untuk presentasi.

---

## 23. CHECKLIST PENYELESAIAN TAHAP FRONTEND V4

- [ ] Audit project lama selesai; daftar modul lama dan rencana refactor tersedia.
- [ ] Tidak ada lagi dependency workflow per-Trip, QR Security, dan Business Trip pada navigasi aktif.
- [ ] Driver dapat memilih asal AST/Mess, User, dan plat aktual.
- [ ] Jam masuk efektif otomatis berasal dari master jadwal User+asal, **bukan** timestamp klik Driver.
- [ ] Waktu Driver memilih User tersimpan untuk analisis.
- [ ] User login dapat melihat informasi penjemputan dan kendaraan/Driver aktual.
- [ ] User bisa konfirmasi naik dan turun dengan waktu dan data GPS simulasi.
- [ ] Sesi kerja pagi tidak otomatis selesai saat User turun di AST.
- [ ] Penanganan akhir kerja AST/Mess memiliki state yang eksplisit, tanpa mengarang keputusan TBD.
- [ ] User dapat request jemput lebih awal disertai alasan.
- [ ] Standar master tetap aman saat ada override satu tanggal.
- [ ] GA/IT dapat mengelola standar User, Driver dan kendaraan, serta menganalisis data.
- [ ] GA/IT dapat memberi komentar, meninjau, dan revisi waktu yang diakui dengan audit.
- [ ] Riwayat sesi kerja harian dan rekap bulanan tersedia sebagai simulasi.
- [ ] Tidak ada label otomatis `terlambat`.
- [ ] Tidak ada GPS tracking kontinu, live route map, status armada dipakai/servis/cuci.
- [ ] Tidak ada PWA/TWA/APK dan tidak ada backend produksi yang dibuat tanpa diminta.
- [ ] Semua tombol penting pada mockup saling mengubah state sesuai role.
- [ ] Semua `TBD` tetap tertulis dan mudah diubah setelah meeting GA berikutnya.

---

## 24. CHANGE LOG / CARA MEMPERBARUI LIVING DOCUMENT

| Versi | Tanggal | Ringkasan perubahan |
|---|---|---|
| V1–V2 | Sebelumnya | Konsep Attendance + banyak Trip, QR Security, Passenger, Business Trip, dan tracking; kini superseded |
| V3 | 17 Nov 2026 | Absensi otomatis mulai diarahkan oleh master User, masih mempertimbangkan konfirmasi Security |
| **V4** | **17 Nov 2026** | **Jam masuk = standar keberangkatan User+asal; Driver memilih User, User konfirmasi naik/turun; Security tidak wajib; tanpa per-Trip, Business Trip, Shift, atau fleet tracking** |

Saat GA, HR, atau Management meminta perubahan lagi:

1. Tambahkan item baru ke tabel `Change Log` (tanggal, siapa menyetujui, perubahan).
2. Perbarui status aturan yang berubah: `CURRENT / PROPOSED / TBD / SUPERSEDED`.
3. Sesuaikan skenario simulasi, event model, dan acceptance tests yang terdampak.
4. Pertahankan jejak keputusan lama pada change log; **jangan diam-diam menghapus konteks mengapa berubah**.
5. Utamakan instruksi pemilik project terbaru daripada bagian dokumen ini yang sudah tidak berlaku.
6. Jangan menganggap keputusan di dalam dokumen ini sebagai ketetapan payroll permanen sebelum GA/HR menetapkannya.

---

## 25. SATU PARAGRAF INTI UNTUK CODEX

> **AST DriveHub sekarang adalah sistem absensi kerja Driver berbasis standar jadwal penjemputan User, bukan sistem Trip Management.** Driver login lalu memilih asal kendaraan **AST atau Mess**, memilih User yang akan dijemput dan kendaraan aktual (default dapat diganti). **Jam masuk kerja otomatis dihitung dari standar waktu berangkat berdasarkan User dan asal**, bukan dari tombol Clock IN atau waktu pemilihan User. User yang mempunyai akun melakukan **konfirmasi sudah naik dan sudah turun**, dan masing-masing peristiwa menyimpan waktu serta GPS saat tindakan. Pagi hari User yang turun di AST **tidak** otomatis mengakhiri sesi kerja; sore hari User turun di rumah/Mess memberikan bukti aktivitas terakhir. Untuk kendaraan AST, kewajiban mengembalikan kendaraan ke AST perlu diperhitungkan, tetapi mekanisme jam akhir tanpa Security masih **TBD**. Untuk Mess, ada **usulan** toleransi 15 menit, belum final. User dapat meminta penjemputan lebih awal dengan alasan dan otorisasi sesuai aturan; GA/IT mengelola master jadwal, menganalisis selisih, memberikan komentar, mengubah jam kerja yang diakui, dan menghasilkan rekap/Time Card. **Tidak ada Security approval wajib, Trip per perjalanan, Business Trip, Shift, continuous tracking, atau APK pada fase sekarang.** Codex harus **merombak flow lama**, tetap berada dalam **satu project Laravel + Vue SPA**, dan untuk saat ini mengerjakan **frontend web mockup dengan data simulasi** yang dapat disesuaikan saat GA mengubah kebijakan.

