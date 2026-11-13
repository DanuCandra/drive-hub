# AST DriveHub — Business Flow & Operational Rules

> **Dokumen konteks kerja untuk AI Agent Codex — Living Document / Draf Bertahap**  
> **Versi awal:** `0.3-draft`  
> **Tanggal basis pembahasan:** 13 November 2026  
> **Status:** `WORKING DRAFT — BELUM FINAL / BUKAN SOP RESMI`  
> **Pemilik keputusan operasional:** PT AST Indonesia (GA, IT, manajemen terkait)  
> **Tujuan dokumen:** Memindahkan seluruh konteks dan hasil diskusi yang tersedia ke satu referensi alur bisnis untuk pengembangan AST DriveHub. Isi dokumen dapat berubah saat meeting, pengujian, implementasi, atau deployment.

---

## 0. BACA BAGIAN INI TERLEBIH DAHULU — PANDUAN BAGI CODEX

AST DriveHub adalah sistem untuk **absensi kerja driver**, **penugasan dan histori perjalanan (Trip)**, **pencatatan posisi/ketersediaan kendaraan serta driver**, **peninjauan/verifikasi GA/IT**, dan **rekap durasi kerja untuk Time Card**.

**Jangan menganggap dokumen ini 100% final.** Alur dapat berubah selama pengembangan berdasarkan arahan atasan, GA, IT, atau keadaan operasional lapangan. Jangan menciptakan keputusan bisnis permanen hanya karena sebuah contoh muncul di dokumen.

### 0.1 Status aturan

Gunakan label berikut ketika membaca/menambah/mengubah ketentuan:

| Label | Makna |
|---|---|
| **CURRENT** | Pemahaman terbaru dari penjelasan pengguna; gunakan sebagai acuan sementara dalam mockup. Masih bisa direvisi. |
| **PROPOSED** | Usulan rancangan untuk didiskusikan, bukan keputusan GA/IT. |
| **TBD** | Belum dijelaskan atau belum disepakati; jangan kunci diam-diam di logika bisnis. |
| **SUPERSEDED** | Aturan lama yang sudah digantikan oleh diskusi lebih baru. |

### 0.2 Aturan kerja untuk AI Agent

1. **Ikuti instruksi terbaru pengguna** apabila bertentangan dengan bagian lama di file ini. Catat perubahannya di *Change Log*.
2. **Bedakan fakta operasional dan usulan teknis**. Kalau belum jelas, beri label `TBD` dan bangun struktur yang mudah diubah.
3. **Jangan menyatukan durasi kerja harian dengan durasi Trip.** Keduanya berbeda dan mempunyai kegunaan berbeda.
4. **Jangan membuat Passenger sebagai role login wajib.** Penumpang biasa memakai scan QR sebagai Guest; Management mempunyai akun.
5. **Jangan memaksa semua Trip melalui Security.** Ada Trip dari rumah Management, lokasi non-Security, dan Business Trip.
6. **Jangan memaksakan flow lama Driver → Passenger → Security.** Alur terbaru berbeda menurut skenario Trip.
7. **Jangan menghapus atau menimpa bukti asli** seperti waktu absensi, scan QR, titik GPS, siapa yang menyetujui, atau alasan revisi. Koreksi administrasi adalah data terpisah.
8. **Jangan menghitung satu Business Trip selama seminggu sebagai satu sesi kerja seminggu penuh.** Sesi absensi kerja tetap terpisah.
9. **Jangan membuat aturan upah/lembur/SMETA final sendiri.** GA/HR/manajemen yang menetapkan; sistem merekam, menampilkan, memberi tanda dan mendukung koreksi.
10. Dokumen ini memuat **alur bisnis**, bukan arahan warna, CSS, atau desain UI.

### 0.3 Scope implementasi saat ini

- **Saat ini:** project Laravel sudah direncanakan sejak awal, tetapi prioritas pengerjaan adalah **mockup frontend interaktif** dengan data simulasi.
- **Tahap berikutnya:** backend Laravel, database, API REST, autentikasi, GPS, QR yang sebenarnya, audit, dan proses verifikasi.
- Mockup sebaiknya menyimulasikan alur dengan benar, tetapi **jangan membuat seolah GPS, QR, approval, atau penggajian sudah benar-benar aktif bila masih berupa simulasi**.
- Dokumen terpisah digunakan untuk tech stack, struktur proyek, dan panduan menu; file ini adalah referensi utama **aturan dan proses operasional**.

---

## 1. LATAR BELAKANG DAN TUJUAN

Permintaan awal datang dari manajemen AST karena pencatatan jam kerja driver sebelumnya bergantung pada pengisian mandiri melalui spreadsheet/Google Form, sehingga waktu yang dilaporkan tidak selalu dapat dibandingkan dengan kegiatan nyata.

Contoh dari email manajemen: ada perbedaan antara waktu seorang penumpang/pimpinan tiba di rumah dan waktu selesai kerja yang dilaporkan driver. Perbedaan semacam itu **bukan otomatis kecurangan**; bisa saja ada tugas tambahan, perjalanan balik, menunggu, persiapan, dan sebagainya. Sistem perlu menyediakan **kronologi dan bukti** agar GA/IT dapat memeriksa kondisi sebenarnya.

Tujuan utama:

- Mengurangi ketergantungan pada *self-report* jam kerja tanpa bukti pendukung.
- Memiliki catatan absensi masuk/pulang driver yang terdokumentasi dan dapat diaudit.
- Memiliki histori **setiap Trip**, termasuk siapa yang diantar, asal/tujuan, persetujuan, GPS/waktu, serta pengakhiran Trip.
- Memantau kendaraan dan driver yang tersedia di AST 1, AST 2, rumah/mess/Management, atau sedang bertugas.
- Menghitung **durasi kerja harian** sebagai landasan Time Card, dengan koreksi oleh GA/IT bila diperlukan.
- Menghitung **durasi masing-masing Trip** dan akumulasi durasi Trip harian/bulanan untuk analisis operasional.
- Menghasilkan rekap harian dan bulanan, membantu pemeriksaan lembur dan pengecualian.
- Menyediakan mekanisme verifikasi serta riwayat koreksi yang transparan.

---

## 2. KONSEP DAN ISTILAH PENTING

### 2.1 Work Attendance / Sesi Absensi Kerja

Sesi Clock IN dan Clock OUT **pekerjaan harian driver**. Dapat melewati tengah malam. Merupakan data utama untuk **durasi kerja** dan Time Card. Bisa ada beberapa Trip dalam satu sesi kerja.

### 2.2 Trip / Tugas Perjalanan

Satu tugas pengantaran, penjemputan, atau kegiatan berkendara, dengan informasi asal, tujuan, penumpang/yang diantar, dan penanggung jawab konfirmasi. Trip dibuat/ditugaskan lalu menunggu approval yang sesuai skenario; setelah Driver menekan **Drive In**, timer Trip mulai. Trip selesai melalui konfirmasi akhir yang sesuai.

**Durasi Trip** dari Drive In sampai Trip diselesaikan belum tentu sama dengan waktu roda benar-benar bergerak. Misalnya driver sudah menurunkan penumpang, tetapi masih perlu kembali ke AST dan menunggu scan Security, timer Trip tetap berjalan. Jangan menyebut durasi Trip sebagai *pure moving time* tanpa definisi yang lebih ketat.

### 2.3 Business Trip / Penugasan Dinas Induk

Penugasan dinas yang dapat berlangsung beberapa hari, misalnya Semarang → Jakarta selama seminggu. Di dalam **satu Business Trip aktif** terdapat **banyak Trip perjalanan biasa** dan **beberapa sesi absensi kerja**. Business Trip induk aktif tidak berarti Clock IN kerja berjalan tanpa henti selama berhari-hari.

### 2.4 Work Duration

Durasi kerja dari **jam mulai kerja efektif** sampai Clock OUT, berdasarkan aturan shift/pengecualian dan koreksi GA. Durasi mentah aktual juga harus tersedia. Work Duration adalah **acuan utama Time Card/penggajian**, setelah aturan resmi dan verifikasi yang berlaku.

### 2.5 Trip Duration

Durasi satu Trip sejak Driver menekan **Drive In** hingga Trip ditutup menurut mekanisme akhir Trip. Dipakai untuk histori dan analisis aktivitas. **Tidak ditambahkan sekali lagi** ke Work Duration untuk menghitung gaji.

### 2.6 QR Scan Event

Aktivitas pemindaian QR yang punya konteks spesifik: Security approve awal, Passenger Guest naik/turun, Management approve/konfirmasi, atau Security menyelesaikan Trip. **Satu QR dapat dipakai untuk beberapa tahap, tetapi tujuan dan jenis event setiap scan harus jelas**.

### 2.7 Operational Approval vs Payroll Verification

- **Operational approval:** Security atau Management mengizinkan keberangkatan / mengonfirmasi suatu aktivitas.
- **GA/IT verification:** pemeriksaan kebenaran data, durasi kerja final, dan koreksi untuk Time Card.

Keduanya **berbeda**. Approval operasional **tidak menjamin** seluruh durasi kerja otomatis sah untuk penggajian.

---

## 3. AKTOR, AKUN, DAN WEWENANG

| Aktor | Akun? | Tanggung jawab utama |
|---|---|---|
| **IT** | Ya | **Super Admin**, hak tertinggi atas konfigurasi, data, akun, analisis, verifikasi, revisi, audit, dan pemeliharaan sistem. |
| **GA** | Ya | Mengelola master data operasional/shift/radius, memeriksa absensi dan Trip, komentar, koreksi durasi kerja, verifikasi, Time Card dan laporan. |
| **Driver** | Ya | Clock IN/OUT kerja, membuat Trip atau menerima assignment, menampilkan QR, menekan Drive In, mengikuti proses konfirmasi perjalanan, mengisi keterangan pengecualian, melihat histori miliknya. |
| **Security** | Ya | Melihat kendaraan/driver yang tersedia, dapat memberikan penugasan, scan/approve Trip dari AST, scan penyelesaian Trip di lokasi AST, mencatat identitas petugas dan lokasi. |
| **Management** | Ya | Scan dan konfirmasi Trip tertentu saat menjadi penumpang/pihak pemberi persetujuan, termasuk konfirmasi turun. Hak tambahan masih mengikuti keputusan operasional. |
| **Passenger Guest** | **Tidak** | Orang yang diantar selain Management; dapat scan QR **tanpa akun** untuk naik/turun pada skenario yang mewajibkannya. Bukan role login reguler. |

**CURRENT:** Role autentikasi utama sekarang mencakup **IT, GA, Driver, Security, Management**. Passenger biasa adalah **aktor Guest**. Daftar awal yang hanya berisi empat role sudah berubah saat akun Management diperkenalkan.

**CURRENT:** IT memiliki kewenangan administratif tertinggi; GA memiliki hak revisi dan verifikasi; Security dapat menangani penugasan operasional termasuk perubahan pasangan Driver–kendaraan pada lingkup kewenangannya.

**TBD:** rincian izin tiap aksi, termasuk kapan GA boleh menyetujui atas nama Security/Management, pendelegasian tugas, otoritas Security lintas lokasi, dan batas akses informasi pribadi.

---

## 4. PRINSIP UMUM PROSES

1. Driver harus memiliki **sesi absensi kerja yang sesuai** agar bisa menjalankan Trip normal; hubungan detail untuk kondisi darurat menjadi aturan yang bisa dikonfigurasi (`TBD`).
2. **Satu Driver hanya boleh memiliki satu Trip yang belum selesai pada satu waktu.** Setelah Trip selesai atau dibatalkan secara sah, baru dapat membuat Trip lain.
3. Trip bisa **dibuat sendiri oleh Driver** atau **di-assign Security** untuk kondisi operasional tertentu. Jangan membatasi pembuat Trip hanya satu role.
4. Membuat Trip **belum** menjalankan timer Trip.
5. Scan dan approval diperlukan sesuai **jenis Trip dan lokasi keberangkatan**, bukan aturan seragam untuk seluruh kendaraan.
6. Driver menekan **Drive In** setelah syarat yang berlaku terpenuhi; itulah awal durasi Trip yang saat ini disepakati.
7. Konfirmasi penumpang turun **tidak selalu** berarti Trip selesai. Untuk perjalanan antar kantor, Trip baru selesai setelah konfirmasi Security di lokasi akhir.
8. Data kendaraan/driver yang standby harus berpindah mengikuti **hasil operasional aktual**, bukan hanya lokasi default master data.
9. Seluruh bukti waktu, akun pemindai, GPS, status, alasan, dan komentar harus tersedia dalam histori/audit.
10. Data yang sudah *auto-approved* atau sudah di-approve Security/Management masih dapat ditandai dan diperiksa GA/IT.

---

## 5. MASTER DATA OPERASIONAL YANG DAPAT BERUBAH

GA/IT perlu dapat mengelola parameter, tanpa *hardcode* satu kebijakan selamanya.

### 5.1 Master Shift

- Terdapat **Shift 1** dan **Shift 2**.
- Jadwal shift, penugasan Driver ke shift, dan konfigurasi yang relevan dapat dikelola **GA atau IT**.
- Contoh saat ini: driver yang absen di pabrik menggunakan jadwal mulai **05:30**, dan driver standby di rumah Management menggunakan jadwal mulai **06:00**.
- **Contoh tersebut bukan berarti semua driver/shift selalu memakai jam yang sama.** Jam Shift 2 dan jadwal lengkap masih `TBD`.

### 5.2 Master Lokasi dan Geofence

- AST 1, AST 2, rumah Management, rumah driver, mess, atau lokasi lain yang disetujui.
- Setiap lokasi dapat memiliki koordinat, radius izin Clock IN, tipe tempat, dan status aktif.
- Driver memiliki lokasi absensi yang ditetapkan menurut penempatan saat itu.
- Lokasi standar kendaraan dan posisi operasional terakhir kendaraan adalah **dua hal berbeda**.
- Koordinat rumah merupakan informasi sensitif; akses dibatasi sesuai kebutuhan.

### 5.3 Master Driver dan Kendaraan

- Data Driver dan keterkaitan kendaraan default.
- Secara umum **satu Driver biasa menggunakan satu kendaraan tetap**, tetapi Driver dan kendaraan bisa di-assign ulang sesuai kebutuhan.
- Kendaraan bisa standby di AST 1, AST 2, rumah/mess, atau rumah Management, dan dapat berpindah lokasi.
- Secara konsep, simpan terpisah: **kepemilikan/kategori kendaraan**, **lokasi penyimpanan default**, **lokasi aktual/terakhir**, **Driver default**, dan **Driver pada Trip tertentu**.
- Otoritas perubahan penugasan Driver–kendaraan: IT, GA, serta Security sesuai ruang lingkup yang nanti ditentukan.

### 5.4 Master Aturan Absensi dan Review

- Batas Clock IN normal lebih awal: contoh **20 menit sebelum jam jadwal**.
- Rentang, lokasi, dan tipe izin pengecualian Clock IN dini hari.
- Aturan pembulatan/efektif jam mulai.
- Kriteria *flag* kejanggalan (selisih terlalu lama dari Clock IN ke scan/Drive In, Clock OUT sangat malam, GPS tidak sesuai, dan lainnya).
- Perhitungan lembur dan pengaturan Time Card **berdasarkan kebijakan yang disetujui GA/HR/manajemen**, bukan asumsi otomatis.
- Perubahan master data sebaiknya tidak mengubah secara diam-diam hasil sesi lama; setiap sesi menyimpan konteks aturan yang berlaku pada waktunya.

---

## 6. ABSENSI HARIAN DRIVER — NORMAL DUTY

### 6.1 Clock IN normal

**CURRENT:** Driver Clock IN melalui aplikasi dan harus berada dalam radius GPS lokasi absensi yang ditetapkan (misalnya AST 1, AST 2, atau rumah Management).

**CURRENT:** Clock IN normal bisa dilakukan **paling awal 20 menit sebelum jam mulai shift**.

**CURRENT:** Bila Driver Clock IN sebelum jam mulai tetapi masih dalam jendela 20 menit tersebut, **jam mulai efektif dihitung pada jadwal shift**. Simpan timestamp asli secara terpisah.

**CURRENT:** Bila Driver Clock IN **setelah** jam jadwal, Driver tetap boleh absen, **tanpa label terlambat**, dan jam mulai efektif dihitung dari **Clock IN aktual**.

Contoh Shift/Lokasi pabrik dengan jadwal **05:30**:

| Clock IN aktual | Hasil | Awal durasi kerja yang dihitung |
|---|---|---|
| 05:00 | Tidak memenuhi aturan normal; lihat pengecualian | Menunggu review jika pengecualian sah |
| 05:09 | Tidak memenuhi aturan normal | — |
| 05:10 | Diterima | 05:30 |
| 05:20 | Diterima | 05:30 |
| 05:30 | Diterima | 05:30 |
| 06:00 | Diterima, **bukan terlambat** | 06:00 |
| 07:00 | Diterima, **bukan terlambat** | 07:00 |

Contoh rumah Management jadwal **06:00**:

| Clock IN aktual | Hasil normal | Awal durasi kerja yang dihitung |
|---|---|---|
| 05:30 | Di luar jendela normal | — |
| 05:40 | Diterima | 06:00 |
| 05:55 | Diterima | 06:00 |
| 06:00 | Diterima | 06:00 |
| 06:20 | Diterima, bukan terlambat | 06:20 |

Semua waktu di atas adalah **contoh master data**, bukan satu-satunya konfigurasi permanen.

### 6.2 Clock IN jauh lebih awal — pengecualian dengan alasan

**CURRENT:** Bila ada penugasan khusus, Driver **boleh melakukan Clock IN lebih awal dari jendela normal**, misalnya **04:00**, dengan **alasan/keterangan wajib**.

Persyaratan utama:

- **Tetap wajib berada dalam geofence lokasi absensi** yang ditentukan. Pengecualian waktu **bukan** pengecualian radius.
- Catat jam dan koordinat Clock IN aktual.
- Minta alasan konkret, misalnya menjemput Management untuk kegiatan pagi.
- Driver dapat melanjutkan pekerjaan/Trip meskipun peninjauan durasi belum selesai.
- **Waktu ekstra awal tidak otomatis disahkan menjadi durasi kerja final untuk gaji.** GA/IT harus bisa meninjau dan merevisi.
- Bandingkan dengan peristiwa setelahnya: waktu scan penumpang/Management, Security approve, Drive In, GPS, lokasi penjemputan, dan perjalanan.

**Contoh review:**

- Driver Clock IN 04:00 dengan alasan menjemput Management.
- Management baru melakukan scan pukul 06:00.
- Selisih 2 jam **ditandai untuk analisis**, tetapi **tidak otomatis dianggap kecurangan**; mungkin ada pekerjaan persiapan atau perjalanan ke titik jemput.
- GA dapat menerima waktu awal, mengubah jam mulai efektif, meminta keterangan tambahan, dan memberikan komentar.

**TBD:** rumus awal efektif sementara untuk Clock IN sebelum jadwal **di luar jendela 20 menit** sampai GA menyetujuinya, termasuk apakah otomatis dihitung aktual atau jadwal untuk *preview*. Yang pasti: **waktu asli tidak hilang; hasil untuk penggajian belum final sebelum review yang diwajibkan**.

### 6.3 Clock OUT / Absensi Pulang

**CURRENT:** Driver boleh melakukan Clock OUT **dari lokasi mana saja**; tidak dibatasi harus di kantor atau rumah.

**CURRENT:** Clock OUT dapat terjadi **di tanggal berbeda** dari Clock IN karena bekerja hingga dini hari.

**CURRENT:** Tidak ada penutupan otomatis saat pukul 00:00. Satu sesi absensi kerja dapat melewati tengah malam.

**CURRENT:** Jika jam pulang jauh lebih malam atau total durasi tampak tidak wajar, sistem memberi *flag* untuk review GA/IT, menggunakan antara lain kronologi Trip terakhir, waktu penumpang turun, dan kapan Trip diselesaikan.

**Contoh:** Kamis 06:00 Clock IN → Jumat 03:00 Clock OUT = **21 jam elapsed/mentah** sebelum pengurangan/penyesuaian yang secara resmi ditetapkan. Angka 21 jam bukan otomatis 21 jam dibayar atau lembur yang sah.

**TBD:** batas kewajaran, perlakuan sesi sangat panjang, Clock OUT ketika Trip masih aktif, serta metode koreksi ketika Driver lupa Clock OUT.

### 6.4 Tidak ada konsep 'Terlambat' untuk Driver

Clock IN 06:00 atau 07:00 pada jadwal 05:30 **tidak diberi label Late/Terlambat**. Jam kerja efektif dimulai dari saat benar-benar Clock IN, kecuali ada koreksi dan aturan lain yang secara resmi disetujui.

### 6.5 Data absensi yang dibutuhkan

Minimal konsep informasinya:

- Driver, penugasan shift, jadwal dan lokasi absensi terkait.
- Clock IN aktual lengkap dengan tanggal, waktu, GPS, akurasi, metode, dan konteks aturan.
- Clock OUT aktual lengkap dengan tanggal, waktu, GPS, akurasi, dan metode.
- Jam mulai kerja efektif dan jam selesai efektif/hasil koreksi.
- Durasi mentah dan durasi final yang diakui.
- Tipe exception, alasan, status review, verifikator, komentar, dan histori revisi.
- Hubungan ke Trip yang berlangsung selama sesi kerja tersebut.

---

## 7. WORK DURATION, TRIP DURATION, TIME CARD DAN REKAP

**ATURAN INTI:**

- **Work Duration** = durasi sesi kerja harian berdasarkan Clock IN–OUT dengan jam efektif dan koreksi sesuai kebijakan.
- **Trip Duration** = durasi setiap tugas perjalanan dari **Drive In** sampai **konfirmasi akhir Trip**.
- Beberapa Trip dalam satu sesi kerja **tidak menambah** Work Duration lagi; jangan melakukan *double counting*.
- Time Card/gaji terutama memakai **Work Duration final**, bukan total Trip Duration.

Contoh ilustrasi:

| Aktivitas | Waktu |
|---|---|
| Clock IN kerja | 07:00 |
| Trip 1 | 08:00–09:00 |
| Trip 2 | 10:00–11:30 |
| Trip 3 | 13:00–15:00 |
| Clock OUT kerja | 17:00 |

Hasil *elapsed* contoh: **durasi kerja 10 jam**, **total durasi Trip 4 jam 30 menit**, **3 Trip**. Hasil jam dibayar/lembur masih dapat berubah sesuai aturan istirahat/penggajian dan koreksi GA.

### 7.1 Rekap harian

Per Driver, tampilkan data seperti:

- Tanggal/sesi kerja, jam Clock IN–OUT aktual dan efektif.
- Durasi kerja mentah, revisi, dan final.
- Jumlah Trip.
- Total durasi Trip.
- Ringkasan tujuan, penumpang, lokasi, dan keterangan penting.
- Status verifikasi/exception.
- Keterkaitan dengan Business Trip induk bila ada.

### 7.2 Rekap bulanan

Per Driver dan periode, agregasi:

- Total durasi kerja final.
- Total durasi kerja mentah (sebagai referensi audit).
- Total durasi Trip.
- Jumlah Trip, hari/sesi kerja.
- Sesi lintas hari, exception, penyesuaian GA, dan potensi lembur.
- Rincian yang dapat diperiksa kembali (*drill-down*) hingga tiap event asli.

**TBD:** bagaimana memetakan sesi lintas tengah malam atau lintas akhir bulan ke tanggal penggajian, pengurangan waktu istirahat jika diperlukan menurut ketentuan resmi, aturan lembur, hari libur, dan pembulatan. Jangan membuat rumus payroll final secara sepihak.

---

## 8. STRUKTUR UMUM TRIP

### 8.1 Informasi saat membuat Trip

Driver atau pihak yang diberi kewenangan membuat Trip dengan informasi yang relevan, misalnya:

- Driver dan kendaraan.
- Jenis/skema perjalanan (*pickup pimpinan bagian*, pengantaran karyawan antar kantor, pengantaran Management, perjalanan Management lainnya, Trip dalam Business Trip, dll.).
- Asal/rencana jemput dan tujuan awal.
- Nama penumpang/yang diantar (dapat lebih dari satu), jumlah penumpang jika dibutuhkan.
- Keterangan/tujuan tugas dan detail penjemputan.
- Lokasi akhir/opsi standby kendaraan jika sudah diketahui.
- Hubungan ke Business Trip induk bila berlaku.
- Skema pihak yang wajib melakukan approval awal, scan naik/turun, dan konfirmasi akhir.

**CURRENT:** Trip dapat dibuat **Driver sendiri**, dan untuk beberapa kegiatan Security juga dapat **meng-assign tugas**. Ketentuan siapa yang boleh mengisi/mengubah setiap kolom masih dapat disesuaikan.

### 8.2 Perjalanan bukan langsung aktif ketika dibuat

Setelah dibuat, Trip masuk status persiapan/menunggu konfirmasi. **Timer belum berjalan.** Driver menunjukkan QR Code Trip untuk pemeriksaan pihak terkait jika dibutuhkan.

### 8.3 Pemulai Trip

**CURRENT:** Setelah seluruh syarat approval/boarding sesuai skenario terpenuhi, **Driver menekan `Drive In`**. Timestamp Drive In menjadi awal timer durasi Trip.

### 8.4 Pencatatan penumpang turun

Jika skenario mewajibkan penumpang scan turun, catat timestamp, identitas/sesi Guest atau Management, dan GPS yang tersedia. Beberapa Trip dapat mencatat drop-off melalui aksi khusus Driver/konfirmasi pihak lain menurut aturan skenario.

### 8.5 Penyelesaian Trip

Trip diselesaikan melalui pihak/aksi yang berwenang berdasarkan kondisi operasional:

- Security AST ketika kendaraan kembali atau standby di AST.
- Management melakukan scan dan konfirmasi `Turun dari Mobil` pada skenario Management.
- Pada Business Trip tanpa scan, pengecualian dengan alasan dan review GA.
- Skenario tanpa Security yang tidak tercakup di atas masih dapat dikembangkan dan harus diberi label `TBD` bila aturan belum disepakati.

Setelah selesai, timer Trip berhenti, histori lengkap tersedia, lokasi kendaraan diperbarui jika dikonfirmasi, dan Driver bisa membuat Trip berikutnya.

### 8.6 Status Trip vs status verifikasi

**PROPOSED:** Pisahkan:

- **Operational status:** `DRAFT / WAITING_APPROVAL / READY / IN_PROGRESS / COMPLETED / CANCELLED`.
- **Review status:** `NOT_REQUIRED / AUTO_ACCEPTED / PENDING_GA_REVIEW / VERIFIED / REOPENED / ADJUSTED`.

Nama kode status belum final; yang penting adalah **Trip selesai secara operasional tidak sama dengan durasi telah diverifikasi GA**.

---

## 9. QR CODE, SCAN, DAN OTORITAS PENGONFIRMASI

### 9.1 Prinsip dasar QR

- Driver dapat menampilkan QR Code yang terkait dengan Trip tertentu.
- Pihak pemindai scan sesuai perannya: Security, Management, atau Passenger Guest.
- Tiap pemindaian menyimpan **event apa**, **Trip apa**, **kapan**, **di mana (GPS bila tersedia)**, dan **siapa yang memindai/menyetujui** bila pengguna login.
- Security bisa scan lebih dari satu kali untuk satu Trip: **approval awal** dan **penutupan akhir**.
- QR bukan otomatis bukti final pembayaran; seluruh data dapat dianalisis GA/IT.

### 9.2 Security scan

Security login menggunakan akunnya. Ketika scan, sistem mencatat petugas Security, lokasi/pos AST, event dan hasil approval/konfirmasi. Untuk skenario antar kantor, Security tujuan boleh berbeda dengan Security asal.

### 9.3 Management scan

Management memiliki akun sendiri untuk proses scan/approval/konfirmasi pada Trip terkait. Contohnya scan sebelum berangkat dari rumah Management dan scan lagi saat turun dari mobil di AST.

### 9.4 Passenger Guest scan tanpa akun

- **Passenger biasa tidak memiliki akun login.**
- Pada skenario yang memang membutuhkan scan Passenger, penumpang memilih **`Scan Tanpa Akun`**.
- Sistem menautkan event Guest ke Trip dan informasi identitas yang diperlukan (misalnya nama yang dimasukkan/ditentukan, jumlah, atau konfirmasi yang sesuai).
- Guest dapat scan **Naik Mobil** dan **Turun Mobil** tanpa registrasi.
- Tidak semua skenario Trip memerlukan scan Passenger: khusus **penjemputan pimpinan bagian**, Passenger **tidak perlu scan sama sekali**.

**TBD:** validasi identitas Guest dan cara menghubungkan scan naik/turun untuk penumpang/rombongan, proteksi QR yang dibagikan, metode pengecekan bahwa Guest benar berada di mobil, serta skenario beberapa penumpang naik/turun di tempat berbeda.

### 9.5 Mekanisme QR sebagai usulan teknis, bukan keputusan operasional final

**PROPOSED:** gunakan QR dengan token yang aman/terbatas konteks, verifikasi status Trip di server, pembatasan event agar tidak terduplikasi, dan *audit trail*. Jangan menaruh informasi pribadi sensitif secara langsung di QR statis.

---

## 10. SKENARIO A — PENJEMPUTAN PIMPINAN BAGIAN (KHUSUS)

**CURRENT — Ini flow khusus dan berbeda dari pengantaran karyawan antar kantor.**

Contoh: Driver standby di AST 1, berangkat menjemput pimpinan bagian, kemudian kembali ke AST.

1. Driver sudah Clock IN kerja di lokasi AST yang ditetapkan.
2. Tugas penjemputan pimpinan bagian dapat **dibuat Driver** atau **di-assign Security**.
3. Driver mengisi rencana tujuan jemput, nama orang yang dijemput, dan keterangan.
4. Trip dibuat; **timer Trip belum berjalan**.
5. Driver menunjukkan QR Trip kepada **Security AST**.
6. Security **scan, meninjau, dan approve** keberangkatan; identitas petugas dicatat.
7. Driver menekan **Drive In**; **timer Trip mulai**.
8. Driver berangkat menjemput pimpinan bagian dan kembali ke AST.
9. **Penumpang/pimpinan bagian tidak perlu melakukan scan QR saat naik maupun turun.**
10. Setiba di AST, Driver menunjukkan QR Trip lagi ke Security.
11. Security melakukan **scan akhir** untuk mengonfirmasi kendaraan sudah kembali; identitas pemindai dan timestamp dicatat.
12. **Timer Trip berhenti**, status `COMPLETED`, riwayat dapat dianalisis, Driver bebas membuat Trip berikutnya.

**Penting:** Jangan memaksa scan Guest/Management pada jenis Trip ini. Persyaratan scanner adalah **Security awal dan Security akhir**.

**TBD:** penjemputan pimpinan bagian yang berakhir di lokasi AST berbeda, beberapa titik jemput, atau tidak dapat kembali karena tugas lanjutan.

---

## 11. SKENARIO B — NORMAL DUTY: ANTAR KARYAWAN AST 1 ↔ AST 2

**CURRENT — Ini flow yang melibatkan Security dan Passenger Guest.** Driver bisa merupakan driver AST yang standby di pabrik, atau driver Management yang kebetulan sedang berada di AST.

1. Driver sudah mempunyai sesi absensi kerja yang berlaku.
2. Driver **membuat Trip** dengan asal (misalnya AST 1), tujuan (AST 2), informasi penumpang, dan keterangan.
3. Trip dibuat, **timer belum berjalan**.
4. Driver menunjukkan QR kepada **Security AST 1**.
5. Security **scan dan approve** keberangkatan; identitas Security dicatat.
6. **Passenger melakukan scan QR** melalui opsi **Tanpa Akun / Guest** untuk menyatakan **Naik Mobil**.
7. Setelah syarat Security dan boarding yang berlaku terpenuhi, Driver menekan **Drive In**.
8. **Timer Trip mulai** ketika Drive In ditekan.
9. Kendaraan berangkat menuju AST 2.
10. Setiba di AST 2, Passenger **scan QR Turun Mobil**; sistem mencatat timestamp/GPS yang tersedia.
11. **Timer Trip TETAP BERJALAN** setelah Passenger turun. Driver masih memiliki tugas membawa kendaraan ke tempat akhir yang ditetapkan.
12. Pilih salah satu lokasi akhir:
    - **B1 — Standby AST 2:** Security AST 2 melakukan **scan akhir**. Timer berhenti; lokasi terakhir kendaraan dan driver menjadi **AST 2 / standby**.
    - **B2 — Kembali AST 1:** Driver kembali ke AST 1. Security AST 1 melakukan **scan akhir**. Timer berhenti; lokasi terakhir menjadi **AST 1 / standby**.
13. Data event, siapa yang scan, waktu, GPS yang tersedia, dan lama Trip tersimpan di histori.

### Contoh waktu B1

| Event | Waktu |
|---|---|
| Driver membuat Trip | 08:00 |
| Security AST 1 approve | 08:05 |
| Passenger Guest scan naik | 08:10 |
| Driver Drive In | 08:15 |
| Passenger Guest scan turun AST 2 | 09:00 |
| Security AST 2 scan selesai | 09:10 |
| **Durasi Trip** | **55 menit** |

Jika kendaraan kembali dan baru di-scan Security AST 1 pukul 10:00, durasi Trip menjadi **1 jam 45 menit** sejak Drive In 08:15.

### Dampak operasional

- Setelah B1, kendaraan dan driver dapat tersedia di AST 2, bukan otomatis tetap di AST 1.
- Setelah B2, kendaraan kembali tersedia di AST 1.
- Security perlu melihat driver dan kendaraan yang berada di masing-masing lokasi atau sedang aktif dalam perjalanan.
- **Trip tidak boleh selesai hanya karena penumpang turun.**

**TBD:** aturan beberapa Guest scan, passenger lupa scan, mengubah rute di tengah jalan, penumpang turun di lebih dari satu lokasi, dan persyaratan approval ulang bila tujuan berubah.

---

## 12. SKENARIO C — DRIVER DAN MOBIL STANDBY DI RUMAH MANAGEMENT

**CURRENT — Management mempunyai akun; lokasi absensi berada di rumah Management dan terikat radius.**

Contoh: mobil tersimpan di rumah Management, Driver mengantar Management ke AST 1.

1. Driver melakukan Clock IN di **geofence rumah Management**, mengikuti shift/jam yang ditetapkan untuk lokasi tersebut (contoh mulai normal 06:00, jendela 20 menit; ada pengecualian lebih awal dengan alasan).
2. Driver membuat Trip dan melengkapi asal/tujuan, nama Management, dan keterangan.
3. Trip dibuat; **timer belum berjalan**.
4. Driver menunjukkan QR Trip kepada **Management**.
5. **Management login, scan QR, dan memberikan approval** perjalanan; identitas Management dan timestamp dicatat.
6. Driver menekan **Drive In**, durasi Trip mulai berjalan.
7. Driver membawa Management ke AST 1.
8. Sesampainya di tujuan, Driver menunjukkan QR lagi.
9. **Management scan QR dan menekan `Turun dari Mobil`**.
10. **Trip ini selesai** sesuai skenario Management; timer berhenti dan histori tersimpan.
11. Kendaraan dapat **standby di AST 1** untuk tugas antar karyawan berikutnya.
12. **Jika Trip berikutnya berangkat dari AST, harus melalui approval scan Security AST**, meskipun kendaraan sebelumnya berasal dari rumah Management.

**Penting:** lokasi penyimpanan default kendaraan di rumah Management tidak melarang mobil digunakan pada skenario Security setelah berpindah/standby di AST.

**TBD:** kapan tepatnya Driver/Vehicle dianggap `standby AST 1` setelah Management turun, apakah membutuhkan konfirmasi Security untuk serah-terima posisi fisik, dan prosedur jika Management turun di lokasi lain.

---

## 13. SKENARIO D — MANAGEMENT PERGI KE LOKASI LAIN / PENUMPANG NON-MANAGEMENT

Contoh: Management pergi ke mall, makan malam, acara tertentu, atau membawa penumpang lain.

**CURRENT:** Driver tetap membuat Trip dan menggunakan konsep QR. Pihak yang menjadi penumpang menentukan jenis scan:

- **Management:** menggunakan **akun Management** untuk scan/konfirmasi.
- **Bukan Management:** scan sebagai **Passenger Guest tanpa akun**, jika jenis Trip mensyaratkan scan penumpang.

**CURRENT:** Mekanisme awal/akhir Trip mengikuti skenario operasional dan lokasi; jangan mengasumsikan semua perjalanan selesai hanya ketika penumpang turun jika kendaraan masih perlu kembali atau dikonfirmasi di AST.

**TBD:** daftar subjenis Trip yang membutuhkan scan Security selain Management/Guest, kondisi penutupan di mall/restoran/rumah vs kembali ke AST, dan kondisi jika tidak ada pihak yang dapat memindai pada akhir perjalanan. Jangan mengarang alur wajib yang belum disetujui.

---

## 14. SKENARIO E — BUSINESS TRIP MULTI-HARI

### 14.1 Business Trip induk

**CURRENT:** Driver dapat memiliki **satu Business Trip yang sedang aktif**, misalnya Semarang → Jakarta selama 7 hari. Di dalamnya ada **banyak Trip** seperti hotel → pameran, pameran → restoran, restoran → hotel, dan sebagainya.

- Penugasan Business Trip mempunyai periode, rute/tujuan umum, driver, kendaraan, dan data administratif.
- Beberapa sesi absensi harian dan beberapa Trip ditautkan ke Business Trip induk yang sama.
- Business Trip yang masih aktif **tidak** membuat durasi kerja berjalan terus sepanjang minggu.

### 14.2 Absensi pada Business Trip aktif

**CURRENT:** Driver yang sedang **dalam Business Trip aktif** dapat Clock IN kerja **kapan pun dan dari mana pun**. Misalnya pukul 04:00 atau 07:00 di hotel atau lokasi perjalanan.

- Batas jadwal shift normal dan lokasi geofence absensi normal **tidak dipaksakan** pada Business Trip aktif.
- Setiap sesi Clock IN–Clock OUT kerja tetap dicatat dan dihitung terpisah.
- Absensi bisa lintas tengah malam, tetapi tidak otomatis satu sesi sepanjang tujuh hari.
- Tidak ada tombol/fitur khusus `Mulai Istirahat` / `Selesai Istirahat` dalam kesepakatan saat ini.
- Waktu menunggu penumpang di pameran, misalnya 5 jam, **tidak berarti driver sedang mengemudi**, tetapi juga **tidak otomatis boleh dikurangi sebagai waktu istirahat dari jam kerja**. GA/HR menentukan perlakuannya menurut kondisi kerja dan kebijakan yang berlaku.

### 14.3 Alur Trip dalam Business Trip

1. Driver Clock IN sesi kerja (jika belum aktif) di lokasi saat itu.
2. Driver membuat Trip baru yang terhubung ke Business Trip induk, misalnya **Hotel → Pameran**.
3. Driver menunjukkan QR kepada **Management atau pihak lain yang berwenang** untuk scan sesuai kasus; rincian pihak lain belum seluruhnya ditetapkan.
4. Driver menjalankan Trip sesuai mekanisme Drive In dan pencatatan yang berlaku.
5. Drop-off dan penyelesaian Trip dicatat; selanjutnya Driver dapat membuat Trip lagi selama Business Trip aktif dan tidak ada Trip sebelumnya yang belum selesai.
6. Setelah pekerjaan hari itu selesai, Driver melakukan Clock OUT sesi kerja. Business Trip induk tetap aktif sampai tanggal penyelesaian penugasan.

### 14.4 Pengecualian tanpa QR pada Business Trip

**CURRENT:** Jika penumpang/Management tidak bisa scan QR (misalnya sedang sibuk), **Driver boleh memulai dan/atau menyelesaikan Trip tanpa scan** melalui **jalur pengecualian**.

Syarat:

- **Keterangan/alasan wajib** menjelaskan scan yang tidak dilakukan dan keadaan operasionalnya.
- Sistem menyimpan timestamp dan koordinat GPS yang tersedia serta kronologi aktivitas.
- Trip/kejadian diberi status **perlu review GA**; tidak otomatis sah untuk semua perhitungan.
- GA/IT dapat meminta keterangan, komentar, verifikasi, dan koreksi bila perlu.

**TBD:** kategori pengecualian, metode pembuktian, pihak lain yang boleh menggantikan scan, apakah pengecualian dapat dipakai di luar Business Trip, dan batas maksimal/eskalasi kasus tanpa konfirmasi.

### 14.5 Business Trip seminggu bukan jam kerja seminggu

Contoh konsep:

- Business Trip induk: 16–22 November 2026.
- Sesi kerja Senin, Selasa, Rabu, Jumat, Sabtu, Minggu bisa dicatat terpisah; Kamis bisa menjadi hari tanpa sesi kerja jika benar-benar tidak bekerja.
- Setiap sesi kerja dapat memiliki beberapa Trip.
- GA/HR menentukan perlakuan pekerjaan, standby, hari istirahat, dan lembur.

**Jangan otomatis menghitung 7 × 24 jam sebagai durasi kerja.**

---

## 15. KENDARAAN DAN DRIVER: LOKASI, STATUS, SERTA PERPINDAHAN

### 15.1 Tempat standby dan penyimpanan

Sistem harus mendukung setidaknya:

- AST 1.
- AST 2.
- Rumah Management.
- Rumah Driver / mess (bila berlaku).
- Lokasi lainnya menurut penugasan dinas.
- Status sedang keluar / sedang Trip / perpindahan lokasi.

### 15.2 Lokasi default bukan lokasi aktual

Contoh: kendaraan default tersimpan di rumah Management, tetapi hari ini sudah mengantar Management ke AST 1 lalu standby di AST 1. Trip berikutnya dari AST 1 **menggunakan konfirmasi Security**, bukan otomatis mengikuti aturan lokasi rumah Management.

**PROPOSED:** simpan kejadian perpindahan lokasi (*location handover*) sebagai histori agar posisi operasional bisa diaudit.

### 15.3 Ketersediaan driver dan kendaraan

Security, GA, dan IT perlu mengetahui:

- Driver yang tersedia / sedang dalam Trip / berada pada lokasi standby tertentu.
- Kendaraan yang tersedia / sedang digunakan / berada di AST 1 / AST 2 / lokasi lain.
- Siapa yang sedang mengendarai kendaraan dan siapa Driver default-nya.
- Trip aktif serta lokasi akhir yang terakhir dikonfirmasi.

**TBD:** standar status yang dianggap “tersedia” bila driver sedang Clock IN tetapi tidak sedang Trip, standby di lokasi lain, atau belum memulai sesi absensi.

---

## 16. GPS, GEOFENCE, HISTORI RUTE, DAN ANALISIS

### 16.1 GPS untuk absensi

- Clock IN normal harus berada dalam geofence lokasi yang ditentukan.
- Pengecualian Clock IN lebih awal **tetap wajib dalam radius** lokasi terdaftar.
- Business Trip aktif boleh Clock IN di mana saja sesuai pengecualian yang telah dijelaskan.
- Clock OUT kerja boleh dilakukan di mana saja.
- Catat timestamp, koordinat, akurasi, dan status lokasi yang tersedia.

### 16.2 GPS untuk event Trip

Event penting yang sebaiknya menyimpan bukti waktu dan GPS bila perangkat mengizinkan:

- Pembuatan/penugasan Trip dan konfirmasi lokasi awal yang tersedia.
- Security approve atau Management approve.
- Passenger Guest naik/turun bila diwajibkan.
- Driver Drive In.
- Penumpang diturunkan atau Management `Turun dari Mobil`.
- Security akhir atau penutupan melalui pengecualian.
- Pergantian rute/lokasi tujuan dan alasan.

### 16.3 Histori rute di peta

Target produk jangka panjang: histori Trip dapat memperlihatkan **jejak perjalanan aktual** di peta, titik peristiwa, serta kemungkinan *playback* rute seperti aplikasi transportasi.

Untuk rute aktual, aplikasi harus merekam **serangkaian titik GPS selama perjalanan**. Titik absensi/scan saja **tidak cukup** untuk menggambar jalur jalan yang sebenarnya.

Jika ada segmen tanpa GPS, tampilkan sebagai data tidak tersedia; jangan mengklaim garis estimasi sebagai rekaman aktual.

### 16.4 Batasan website

**Penting:** website/mobile browser atau PWA tidak menjamin pembacaan GPS berkesinambungan saat halaman ditutup, aplikasi di latar belakang, atau layar terkunci. Jangan menjanjikan *background location tracking* atau geofence otomatis yang andal tanpa mekanisme mobile native atau dukungan platform khusus.

**TBD:** frekuensi GPS, penyimpanan dan retensi titik lokasi, kebijakan privasi, toleransi akurasi, pengukuran jarak, serta strategi ketika GPS dimatikan/koneksi hilang.

---

## 17. GA/IT: REVIEW, FLAG, KOMENTAR, KOREKSI, APPROVAL

### 17.1 Prinsip

**CURRENT:** GA/IT dapat membuka dan menganalisis absensi, Trip, GPS, serta kronologi. GA/IT dapat memberi komentar dan melakukan revisi durasi yang diakui.

**CURRENT:** Data yang **sudah Approved**, termasuk approval Security/Management atau **Auto-Approved**, **masih boleh diperiksa, ditandai mencurigakan, dibuka kembali, dan direvisi GA**. IT memiliki kewenangan administratif tertinggi.

**CURRENT:** Flag mencurigakan adalah **indikator untuk analisis**, bukan vonis kecurangan.

### 17.2 Contoh flag otomatis untuk bahan review (parameter TBD)

- Clock IN lebih awal dari jendela normal, disertai alasan.
- Selisih panjang antara Clock IN dan peristiwa Trip pertama (scan, Drive In, dll.).
- Driver Clock OUT sangat malam atau durasi kerja tidak biasa.
- Selisih panjang antara titik penurunan penumpang terakhir, Trip selesai, dan Clock OUT kerja.
- GPS berada di luar radius yang seharusnya (jika bukan Business Trip atau pengecualian sah).
- QR scan hilang, terlambat, atau aktor pemindai tidak sesuai.
- Trip lama dengan sedikit rekaman GPS, rute berubah, atau waktu-waktu yang tidak cocok.
- Aktivitas Trip dan absensi yang saling bertentangan.

**TBD:** ambang numerik dan tingkatan prioritas flag; buat bisa dikelola GA/IT.

### 17.3 Koreksi durasi kerja

GA/IT dapat, sesuai kewenangan:

- Menyetujui atau menolak alasan Clock IN lebih awal.
- Mengoreksi jam mulai efektif / jam selesai efektif.
- Menambah/mengurangi durasi kerja yang diakui berdasarkan bukti dan kebijakan.
- Memberikan komentar, alasan, lampiran pendukung bila nanti diperlukan.
- Membatalkan verifikasi atau membuka kembali item yang sudah diverifikasi untuk ditinjau ulang.

**HARUS dipisahkan:**

1. **Timestamp asli** Clock IN/OUT/Drive In/Scan/GPS (jangan ditimpa).
2. **Perhitungan otomatis** atau usulan sistem.
3. **Nilai hasil revisi** + petugas, waktu, alasan, nilai sebelum/sesudah.
4. **Durasi final yang diakui** untuk Time Card.

### 17.4 Audit trail

Setiap tindakan penting sebaiknya mencatat: aktor/role, event, data yang disentuh, nilai sebelum/sesudah, alasan perubahan, timestamp server, serta bukti pendukung relevan. Riwayat revisi harus dapat ditelusuri meskipun revisi dilakukan berulang.

### 17.5 Contoh review 04:00 vs scan 06:00

- Driver Clock IN 04:00 dalam geofence dengan alasan tugas Management.
- Scan Management/boarding baru terjadi sekitar 06:00; Drive In misalnya 06:05.
- Sistem menyimpan selisih, memberi flag, mengizinkan proses operasional berjalan, dan menampilkan kronologi kepada GA.
- GA memutuskan secara faktual apakah waktu persiapan/perjalanan sebelum 06:00 termasuk durasi kerja yang diakui.
- Jika revisi diperlukan, simpan Clock IN 04:00 sebagai data asli, beserta jam efektif hasil koreksi.

### 17.6 Approval operasional bukan akhir pengawasan

Security/Management menyetujui **peristiwa perjalanan**; GA/IT memverifikasi **kelayakan data dan jam kerja**. Status operasional `COMPLETED` atau `APPROVED` tidak boleh menghalangi pemeriksaan ulang.

---

## 18. DAFTAR STUDI KASUS DAN HASIL YANG DIHARAPKAN

Daftar berikut membantu Codex menyiapkan mock flow dan tes; detail yang belum final jangan dianggap keputusan bisnis baru.

| ID | Kasus | Hasil yang diharapkan |
|---|---|---|
| C01 | Driver jadwal 05:30 Clock IN 05:10 di geofence | Diterima; jam efektif 05:30. |
| C02 | Driver jadwal 05:30 Clock IN 05:05 tanpa alasan/pengecualian | Tidak memenuhi jalur normal. |
| C03 | Driver Clock IN 04:00 karena jemput Management, dalam geofence + alasan | Catat sebagai pengecualian; aktivitas dapat berlanjut; GA review. |
| C04 | Driver mencoba Clock IN 04:00 dari luar geofence pada Normal Duty | Tidak memenuhi syarat lokasi; penanganan khusus di luar radius masih TBD. |
| C05 | Driver jadwal 05:30 Clock IN 07:00 | Diterima; bukan status terlambat; efektif 07:00. |
| C06 | Driver rumah Management jadwal 06:00 Clock IN 05:45 | Diterima; efektif 06:00. |
| C07 | Driver Clock IN Kamis 06:00 dan Clock OUT Jumat 03:00 | Satu sesi lintas hari; elapsed mentah 21 jam; review sesuai aturan. |
| C08 | Driver Clock OUT di luar kantor | Diizinkan; GPS/timestamp dicatat untuk analisis. |
| C09 | Driver punya satu sesi kerja dengan 3 Trip | Work Duration dan jumlah/total Trip Duration direkap terpisah. |
| C10 | Driver membuat Trip penjemputan pimpinan bagian | Security approve → Driver Drive In → Security scan akhir; tanpa scan penumpang. |
| C11 | Driver membuat Trip antar karyawan AST 1 ke AST 2 | Security AST 1 approve → Guest scan naik → Drive In → Guest scan turun. |
| C12 | Kendaraan dari AST 1 standby di AST 2 | Security AST 2 scan akhir; Trip selesai dan lokasi standby AST 2. |
| C13 | Kendaraan dari AST 1 kembali ke AST 1 | Security AST 1 scan akhir; Trip selesai dan standby AST 1. |
| C14 | Passenger Guest scan turun di AST 2 sementara mobil belum di-scan Security | Timer Trip masih berjalan. |
| C15 | Driver mencoba membuat Trip baru saat Trip lama belum selesai | Tidak diperbolehkan; harus tuntaskan/batalkan secara sah dulu. |
| C16 | Driver rumah Management mengantar Management ke AST 1 | Management scan awal, Driver Drive In, Management scan + Turun dari Mobil, Trip selesai. |
| C17 | Mobil Management setelahnya standby di AST 1 dan akan antar karyawan | Trip berikutnya dari AST memakai scan/approval Security. |
| C18 | Trip Management ke mall/makan malam | Driver membuat Trip; Management scan dengan akun; penutupan menurut skenario yang berlaku. |
| C19 | Penumpang bukan Management pada Trip yang mewajibkan QR penumpang | Opsi scan Guest tanpa akun. |
| C20 | Driver Business Trip aktif Clock IN pukul 04:00 di hotel | Diizinkan pada mode Business Trip; lokasi/jam fleksibel. |
| C21 | Business Trip seminggu berisi banyak Trip | Satu penugasan induk; banyak sub-Trip dan sesi kerja; bukan durasi kerja 168 jam. |
| C22 | Penumpang sibuk, tidak bisa scan selama Business Trip | Driver isi alasan; waktu/GPS tercatat; review GA. |
| C23 | Driver menunggu 5 jam di pameran | Tidak ada tombol Break; tidak sama dengan 5 jam driving; jam kerja ditinjau berdasar kebijakan. |
| C24 | Clock IN 04:00, scan Management 06:00 | Flag selisih untuk analisis, bukan otomatis vonis curang. |
| C25 | Security/Management sudah approve tetapi muncul kejanggalan | GA tetap boleh review dan koreksi. |
| C26 | GA mengubah jam efektif | Timestamp awal tidak ditimpa; revisi dan alasan tersimpan. |
| C27 | Trip GPS hanya memiliki titik awal dan akhir | Jangan klaim punya rute GPS aktual lengkap. |
| C28 | Driver/Vehicle default AST 1 sedang standby AST 2 | Status/posisi operasional mengikuti hasil serah terima terbaru. |
| C29 | Driver lupa Clock OUT / scan akhir tidak tersedia | Buat exception/review; prosedur final belum disepakati. |
| C30 | Sesi kerja lintas akhir bulan | Data asli dan relasi sesi utuh; atribusi payroll ditentukan GA/HR. |

---

## 19. VALIDASI DAN KONSISTENSI PROSES

**CURRENT:** aturan alur harus dapat divalidasi di masa depan oleh backend, bukan hanya mematikan tombol pada mockup.

Prinsip validasi yang perlu dipertahankan:

- Clock IN kerja normal harus memeriksa shift, jam minimal, dan geofence, dengan jalur pengecualian resmi.
- Driver tidak memiliki dua sesi absensi kerja aktif yang bertentangan, kecuali nanti ada kebijakan khusus.
- Trip tidak otomatis mulai saat dibuat/di-assign.
- Sebelum Drive In, cek semua approval/boarding yang **wajib untuk skenario tersebut**.
- Tidak semua Trip perlu Guest scan (khusus pimpinan bagian tidak perlu).
- Trip yang sedang berjalan tidak boleh ditutup sembarang role; gunakan event penyelesaian yang benar atau jalur pengecualian yang terdokumentasi.
- Driver tidak boleh memiliki dua Trip terbuka sekaligus.
- Penumpang turun dan Trip selesai bisa merupakan dua event yang berbeda.
- Revisi administratif harus terpisah dari catatan asli dan ditelusuri.
- Clock OUT kerja tidak sama dengan Trip Complete.
- Business Trip aktif bukan sesi absensi kerja aktif secara otomatis.

**TBD:** aturan konflik apabila ada dua pemindai hampir bersamaan, lokasi salah, QR kedaluwarsa, pembatalan penugasan, ketiadaan sinyal, GPS gagal, dan pendelegasian approval.

---

## 20. DATA KONSEPTUAL (BUKAN DESAIN DATABASE FINAL)

Untuk membantu Codex memahami hubungan tanpa mengunci nama tabel:

```text
Driver
  ├─ assigned shift / attendance location (berubah sesuai penempatan)
  ├─ default vehicle (dapat berubah)
  ├─ many Work Attendance Sessions
  ├─ many Trips
  └─ optional active Business Trip assignment

Vehicle
  ├─ ownership/category
  ├─ default storage location
  ├─ current operational location/status
  ├─ default/assigned driver
  └─ many Trips / location handovers

Work Attendance Session
  ├─ actual clock-in/out + GPS
  ├─ scheduled start snapshot
  ├─ effective start/end
  ├─ raw / proposed / approved duration
  ├─ exception reason(s)
  ├─ GA/IT reviews and revisions
  └─ linked Trips

Business Trip Assignment
  ├─ date range + purpose + itinerary
  ├─ Driver and Vehicle
  ├─ many Work Attendance Sessions
  └─ many Trips

Trip
  ├─ type + origin + destinations + notes
  ├─ assigned driver + vehicle + optional business trip
  ├─ passengers / management / guests (as appropriate)
  ├─ QR approval events
  ├─ Drive In start timestamp
  ├─ boarding / drop-off / route change events
  ├─ completion confirmation / exception
  ├─ optional GPS points + route history
  ├─ duration + end location
  └─ comments / reviews / audit history

Audit / Review
  ├─ reviewer + decision + timestamp
  ├─ before/after values + reason
  └─ retained original evidence
```

Sebaiknya semua event memiliki ID unik dan timestamp server. Detail tabel, relasi SQL, API, dan algoritme disusun nanti saat tahap backend, bukan dianggap final oleh dokumen ini.

---

## 21. HAL YANG MASIH TERBUKA UNTUK DISKUSI GA / IT / MANAJEMEN

Bagian ini **sengaja tidak difinalkan** agar Codex tidak mengunci hal yang mungkin berubah pada meeting/deployment.

### Prioritas tinggi

1. **Shift 1 & Shift 2:** jam lengkap, distribusi driver, hari kerja, perubahan shift mendadak.
2. **Aturan absensi khusus 04:00:** apakah jam mulai efektif sementara mengikuti aktual atau jadwal, dan kapan perubahan menjadi final.
3. **Ambang review kejanggalan:** berapa menit/jam selisih Clock IN–Trip atau Drop-off–Clock OUT yang memicu flag; jangan langsung menyamakan selisih dengan kecurangan.
4. **Clock OUT kerja saat Trip masih aktif:** diizinkan dengan flag, ditolak, atau ada jalur koreksi?
5. **Durasi kerja dibayar, lembur, waktu menunggu, jam istirahat yang diwajibkan, dan aturan SMETA:** memerlukan kebijakan GA/HR/manajemen yang selaras hukum; tidak ada fitur tombol Break dalam alur saat ini.
6. **Mekanisme penutupan Trip non-Security** di luar kasus Management yang sudah dijelaskan, termasuk kendaraan rumah/mess ketika tidak ada Management yang dapat scan.
7. **Otoritas dan identitas 'pihak lainnya'** yang dapat scan pada Business Trip.
8. **Status kendaraan dan driver setelah Management turun di AST:** apakah wajib serah terima tambahan dengan Security untuk mencatat posisi kendaraan atau cukup event Management.
9. **Trip dengan beberapa Passenger Guest**, lokasi naik/turun berbeda, penumpang yang lupa scan, dan pengubahan tujuan.
10. **Prosedur QR gagal / tidak sempat scan di Normal Duty:** apakah jalur exception seperti Business Trip juga diperbolehkan, siapa yang bisa memverifikasi.

### Prioritas lanjutan

11. Cakupan hak Security mengubah driver, mobil, jadwal, dan tugas lintas AST 1/2.
12. Pengelolaan perubahan kendaraan default/rumah Management dan perpindahan standby di luar dua kantor.
13. Definisi Business Trip induk, pembukaan/penutupan penugasan, perubahan tanggal, dan tugas mendadak.
14. Apakah satu driver boleh memiliki lebih dari satu Business Trip aktif (asumsi saat ini: satu); penanganan overlap.
15. Toleransi ketidakakuratan GPS, radius tiap lokasi, anti-spoofing, dan langkah jika izin GPS tidak tersedia.
16. Kebijakan histori lokasi GPS: frekuensi sampling, retensi, privasi, siapa yang boleh melihat peta/koordinat rumah.
17. Bagaimana penomoran Trip, Time Card, Business Trip dan cara ekspor resmi.
18. Atribusi laporan jika Clock IN/OUT berbeda tanggal, melintasi minggu/bulan, serta periode cut-off payroll.
19. Sistem notifikasi dan eskalasi review yang tertunda.
20. Pembatalan Trip dan koreksi untuk Trip yang sudah `COMPLETED` tetapi operasional harus dilanjutkan.
21. Aturan kerja ketika koneksi internet terputus atau scan ganda.
22. Definisi ketersediaan driver/kendaraan selama menunggu Trip/Management atau saat tidak Clock IN.
23. Pemilihan apakah GA atau IT boleh mengonfirmasi penyelesaian sebagai *fallback*, beserta syarat auditnya.

Setiap poin yang sudah diputuskan nantinya dipindahkan dari `TBD` ke `CURRENT`, ditambahkan tanggal, sumber keputusan (meeting/atasan/GA/IT), serta catatan perubahan.

---

## 22. YANG SUDAH DIGANTI DARI KONSEP AWAL (SUPERSEDED)

Berikut hal-hal yang **tidak boleh dianggap sebagai flow universal terbaru**:

| Konsep lama | Status terbaru |
|---|---|
| Semua Trip **wajib dibuat Security** | **SUPERSEDED** — Driver bisa membuat Trip, Security bisa assign untuk kasus tertentu. |
| Semua Trip berurutan `Driver Clock IN → Passenger Clock IN → Security Clock OUT` | **SUPERSEDED** — urutan QR tergantung jenis Trip; Passenger Guest tidak selalu wajib scan. |
| Semua timer Trip baru mulai ketika Security kendaraan keluar | **SUPERSEDED** — timer dimulai saat Driver menekan **Drive In** setelah syarat terpenuhi. |
| Semua penumpang memiliki akun Passenger | **SUPERSEDED** — Guest tanpa akun; Management mempunyai akun. |
| Semua akhir Trip harus di-scan Security | **SUPERSEDED** — Management dapat menyelesaikan Trip tertentu; Business Trip punya jalur tanpa scan dengan review. |
| Security hanya tampilan operasional mobile | **SUPERSEDED** — Security juga menggunakan dashboard pos/komputer untuk operasional. |
| Absensi tidak boleh dilakukan sebelum jendela 20 menit sama sekali | **SUPERSEDED SEBAGAI ATURAN MUTLAK** — ada exception 04:00 dengan alasan + geofence + review GA. |
| Driver Clock IN setelah jadwal diberi status terlambat | **SUPERSEDED** — tidak ada status terlambat untuk driver. |
| Business Trip adalah satu timer kerja sepanjang perjalanan beberapa hari | **SUPERSEDED** — Work Attendance harian/sesi terpisah dari Business Trip induk. |
| Ada fitur Mulai/Selesai Istirahat | **TIDAK DIPAKAI saat ini** — tidak diminta; waktu menunggu tetap dapat dianalisis GA. |
| Scan Passenger wajib saat penjemputan pimpinan bagian | **SUPERSEDED** — hanya Security approve sebelum berangkat dan Security konfirmasi setelah kembali. |

Jika dokumen lama berkonflik dengan bagian ini, **ikuti alur terbaru di dokumen ini**, lalu sesuaikan secara eksplisit jika muncul hasil meeting yang lebih baru.

---

## 23. PANDUAN PEMBARUAN DOKUMEN (LIVING DOCUMENT)

Dokumen ini **bukan kontrak logika yang beku**. Setelah diskusi dengan GA, IT, atasan, atau ketika uji coba operasional mengungkap skenario baru:

1. Temukan bagian yang terdampak.
2. Catat **aturan lama** dan **aturan baru**, serta **alasan perubahan**.
3. Perbarui label `CURRENT / PROPOSED / TBD / SUPERSEDED`.
4. Perbarui skenario, contoh, dan acceptance case yang terdampak.
5. Pastikan alur Clock IN kerja, Trip, GPS/QR, verification, dan Time Card tetap konsisten satu sama lain.
6. Jangan hapus sejarah keputusan penting tanpa catatan; tuliskan ringkasan pada *Change Log*.
7. Jangan membangun validasi yang menghalangi kebutuhan operasional baru tanpa jalur perubahan/pengecualian yang jelas.
8. Jika penerapan aturan baru akan mengubah data historis yang sudah disetujui, perlukan kebijakan migrasi dan audit; jangan diam-diam menghitung ulang masa lalu.
9. Hindari menambah role atau mengubah otoritas approval hanya berdasarkan dugaan.
10. Bila pengguna memberi perintah terbaru di Codex, gunakan perintah tersebut sebagai konteks teratas dan **usulkan sinkronisasi file ini**, bukan sekadar menerapkan perubahan pada satu halaman.

### Change Log

| Versi | Tanggal | Perubahan |
|---|---|---|
| `0.3-draft` | 13 Nov 2026 | Konsolidasi flow terbaru: shift/radius, exception Clock IN 04:00, 5 role login + Guest Passenger, QR sesuai jenis Trip, penjemputan pimpinan bagian tanpa scan penumpang, antar AST, Management, Business Trip multi-sesi, review GA/IT, work vs trip duration, histori dan TBD. |

Tambahkan entri berikutnya setiap kali terjadi perubahan penting, misalnya:

```text
Versi: 0.4-draft
Tanggal: YYYY-MM-DD
Sumber: Meeting GA / keputusan manajemen / pengujian operasional
Bagian terdampak: ...
Sebelumnya: ...
Sesudahnya: ...
Alasan: ...
Dampak: ...
Status: CURRENT atau TBD
```

---

## 24. RINGKASAN KONTEKS UNTUK CODEX

**AST DriveHub** adalah aplikasi absensi kerja dan histori Trip driver PT AST Indonesia. **Work Attendance** mencatat Clock IN/OUT driver, jam efektif berdasarkan shift/geofence, exception absensi sangat awal, Clock OUT fleksibel termasuk lintas hari, dan menjadi basis durasi kerja untuk Time Card. **Trip** mencatat penugasan/penjemputan/pengantaran yang dapat dibuat Driver atau di-assign Security, QR approval sesuai skenario, Driver **Drive In** untuk memulai timer, pencatatan naik/turun penumpang jika diwajibkan, serta konfirmasi penyelesaian oleh Security/Management atau jalur pengecualian Business Trip. Satu Driver tidak boleh membuka dua Trip sekaligus. **Business Trip induk** dapat berlangsung beberapa hari dan memuat banyak Trip serta beberapa sesi kerja yang terpisah. **GA/IT** dapat meninjau kejanggalan, merevisi durasi kerja, membuka kembali item yang sebelumnya sudah approved, dan melihat audit trail; **IT** adalah Super Admin. Bukti waktu asli dan GPS harus dipertahankan. Dashboard operasional harus mengetahui Driver/kendaraan standby di AST 1, AST 2, rumah Management atau lokasi lain, maupun sedang bertugas. Aturan ini adalah **draf hidup** yang dapat berubah menurut diskusi selanjutnya, sehingga jangan mengunci TBD sebagai keputusan final.

**Akhir dokumen.**
