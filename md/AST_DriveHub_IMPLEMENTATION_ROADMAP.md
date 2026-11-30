# AST DriveHub — Tahapan Implementasi

Disepakati melalui percakapan proyek pada 26 November 2026. Dokumen ini menyimpan rencana implementasi setelah pembangunan ulang database SQL Server. Instruksi dan keputusan terbaru pemilik proyek mengungguli rumus V4/V5 yang bertentangan.

## Cara pengerjaan

- Selesaikan satu tahap yang diminta, berikan hasil dan cara mencobanya, lalu tunggu instruksi untuk melanjutkan.
- Revisi tahap berjalan dituntaskan sebelum tahap berikutnya.
- Setiap fitur yang dikerjakan mencakup UI, API, penyimpanan, hak akses, serta pengujian yang relevan dengan tahap tersebut.
- Gunakan migration tambahan untuk perubahan berikutnya. Jangan melakukan `migrate:fresh` atau menghapus hasil pengujian tanpa permintaan baru.
- Tahap yang belum dikerjakan tidak dianggap siap hanya karena tabel atau data skenarionya tersedia.

## Arsitektur dan batas lingkup

- Backend Laravel 13 API dan Microsoft SQL Server.
- Login, portal Driver, dan portal User tetap Vue 3 SPA.
- Dashboard IT/GA menggunakan Laravel Blade; data operasionalnya melalui API.
- Dashboard memakai markup, kelas CSS, komponen, dan script asli Vuexy pada `resources/views/template/full-version`. Pertahankan Public Sans, Tabler, ukuran, spacing, radius, dan perilaku komponen; sesuaikan identitas AST dan warna yang disepakati. Sidebar navy solid, menu aktif biru solid.
- Impeccable dan UI UX Pro Max diterapkan bersama pada pekerjaan UI dengan tetap mengikuti template/identitas yang dipilih pemilik proyek.
- Antarmuka ringkas berbahasa Indonesia, tanpa label dummy/demo/prototype atau petunjuk berulang. Menu/fitur yang belum terhubung tidak boleh menampilkan keberhasilan atau data operasional rekaan.
- Pemeriksaan browser hanya melalui browser bawaan ChatGPT. Gunakan viewport utama yang relevan; hindari screenshot berulang tanpa kebutuhan.
- Business Trip, pengemasan Android, serta fitur tambahan yang belum dibahas memerlukan lingkup terpisah.

## Acuan bisnis terbaru

1. Login memakai NIK dan password. Aktif/nonaktif merupakan status akun, bukan status terpisah pada profil Driver/User/kendaraan. Akun nonaktif tidak dapat login; tidak ada kewajiban mengganti password segera setelah login.
2. Kendaraan menyimpan plat nomor, brand, dan model. Driver mempunyai kendaraan default. Relasi default Driver–User bersumber pada `passengers.default_driver_id`; jangan menambah pilihan default User kedua di Driver.
3. User mempunyai kelompok asal kendaraan AST/MESS. User kelompok MESS dikaitkan dengan MESS terkait; pilihan layanan mengikuti kelompok/titik yang sesuai. Pilihan default dapat diganti sesuai kebutuhan layanan; User Berangkat dan Pulang dapat berbeda.
4. Driver melakukan Absen Masuk mandiri pada salah satu titik resmi AST/MESS, tanpa kewajiban ditetapkan ke satu titik. Di luar radius tidak dapat diterima sebagai absensi. Simpan waktu dan GPS asli.
5. Jam standar masuk AST 05:30 dan MESS 06:00. Normalnya waktu yang dihitung adalah yang lebih akhir antara klik aktual dan jam standar lokasi. Contoh AST: 05:15 menjadi 05:30; 05:45 tetap 05:45.
6. Absen lebih awal mempunyai tombol/permintaan terpisah dan menunggu verifikasi GA/IT. Pengajuan tidak langsung membuat waktu lebih awal diakui.
7. Drive In berarti Driver memilih User/kendaraan dan mulai berangkat. Catat waktu/GPS Drive In terpisah dari konfirmasi User naik. Tidak ada konfirmasi User bahwa Driver telah datang; Berangkat tidak membutuhkan konfirmasi turun.
8. Pulang dibuka setelah syarat Berangkat terpenuhi. Pengecualian dapat disahkan GA/IT jika User lupa konfirmasi; bukti konfirmasi User tetap tercatat belum ada.
9. Saat Pulang, catat waktu/GPS User turun. Driver tetap menekan Absen Pulang; lokasinya dapat berbeda dari lokasi masuk. Waktu akhir yang dihitung mengikuti klik aktual sampai ada koreksi GA/IT.
10. Bandingkan waktu dari User turun hingga Absen Pulang dengan standar User menuju lokasi Absen Pulang aktual. Simpan selisih bertanda positif/negatif dan salinan standar yang dipakai. Tidak ada rumus V5 yang otomatis menggantikan klik absensi Driver.
11. Durasi kerja harian adalah waktu akhir dikurangi waktu awal yang diakui, sampai menit, tanpa pengurangan istirahat. Rekap bulanan menjumlahkan durasi harian. Jangan menambahkan target delapan jam, upah lembur, atau aturan hari kerja yang belum disepakati.
12. Catatan Driver bersifat opsional. GA/IT meninjau kejanggalan, dapat menyatakan wajar tanpa mengubah jam, atau mengoreksi jam. Tidak semua absensi harus diverifikasi dan tidak ada alasan wajib pada setiap form admin. Waktu/GPS asli tidak diganti oleh koreksi.
13. Batas selisih diatur kemudian; nilai pada data skenario bukan keputusan kebijakan GA. Standar yang belum diatur tidak boleh dianggap nol.
14. Laporan harian mencakup data kemarin. Laporan bulanan mempunyai periode dan jadwal kirim yang ditetapkan melalui pengaturan. Penerima/jam kirim dapat diatur; penanda selisih Excel mengikuti aturan yang sama dengan web. Koreksi sesudah laporan dikirim memerlukan laporan baru, bukan perubahan diam-diam pada lampiran lama.
15. Offline menyimpan antrean lokal, waktu kejadian, GPS, dan identitas kejadian untuk pengiriman ulang. Bedakan status lokal/belum terkirim dari kejadian yang sudah diterima server. Login pertama tetap memerlukan koneksi; konflik ditangani tanpa menggandakan atau memalsukan bukti.

## Daftar tahap

| Tahap | Pekerjaan | Hasil yang bisa dicoba | Status |
| --- | --- | --- | --- |
| 0 | Seeder dan data pengujian | Data master lengkap tanpa riwayat; skenario historis dapat ditambahkan terpisah. | Selesai |
| 1 | Fondasi akun dan login | Model/relasi akun dan profil sesuai skema; login/logout empat role, NIK, akun nonaktif, session, dan password. | Selesai |
| 2 | Kerangka admin Vuexy | Dashboard baru terhubung login/identitas; akses IT/GA, sidebar, navbar, navigasi asli template; menu belum siap belum diaktifkan. | Belum |
| 3 | Master akun | CRUD NIK, nama, role, password, aktif/nonaktif. | Belum |
| 4 | Hak akses GA | IT mengatur menu serta lihat/tambah/edit/hapus; pembatasan juga berlaku pada API. | Belum |
| 5 | Master kendaraan | CRUD plat nomor, brand, model. | Belum |
| 6 | Master Driver | Hubungkan akun Driver ke kendaraan default; informasi User diturunkan dari pengaturan User. | Belum |
| 7 | Lokasi absensi | Titik AST/MESS, pin peta, radius, dan jam standar masuk; tanpa pengikatan Driver ke satu titik. | Belum |
| 8 | Master User | Akun User, Driver default, kelompok AST/MESS, dan MESS terkait. | Belum |
| 9 | Standar waktu User | Standar durasi pulang diedit pada User, menurut lokasi Absen Pulang. | Belum |
| 10 | Penyesuaian portal mobile | Beranda/menu Driver dan User sesuai alur baru; bersihkan logika V5, data palsu, dan kontrol simulasi. | Belum |
| 11 | GPS dan pengujian HP | Akses HTTPS, izin GPS, pembacaan titik/radius, kondisi gagal/luar radius. | Belum |
| 12 | Absen Masuk | Klik Driver, validasi radius server, waktu/GPS asli, serta waktu yang dihitung sesuai standar AST/MESS. | Belum |
| 13 | Drive In Berangkat | Pilih/ganti User dan kendaraan; catat waktu/GPS keberangkatan. | Belum |
| 14 | User konfirmasi naik | Konfirmasi User terpilih dan bukti waktu/GPS terpisah dari Drive In. | Belum |
| 15 | Catatan Driver | Catatan opsional Berangkat/Pulang, termasuk menunggu User. | Belum |
| 16 | Drive In Pulang | Pembukaan Pulang mengikuti penyelesaian Berangkat; User Pulang dapat berbeda. | Belum |
| 17 | User konfirmasi turun | Bukti waktu/GPS User turun menjadi awal pembanding perjalanan kembali. | Belum |
| 18 | Absen Pulang | Klik Driver di lokasi yang dapat berbeda; waktu akhir aktual dan durasi sampai menit tanpa potongan istirahat. | Belum |
| 19 | Daftar absensi admin | Tabel database dengan filter tanggal, Driver, dan status. | Belum |
| 20 | Detail absensi | Timeline kejadian, GPS, catatan, waktu asli dan hasil koreksi dalam satu detail. | Belum |
| 21 | Perbandingan/penanda selisih | Durasi aktual versus standar lokasi pulang aktual; batas menit dapat diatur. | Belum |
| 22 | Pemeriksaan kejanggalan | GA/IT menandai wajar tanpa perubahan jam; absensi normal tidak perlu disetujui satu per satu. | Belum |
| 23 | Koreksi absensi | Ubah waktu yang diakui, perbarui durasi, simpan sebelum/sesudah dan bukti asli. | Belum |
| 24 | Absen lebih awal | Pengajuan Driver, menunggu verifikasi, keputusan GA/IT. | Belum |
| 25 | Pengecualian konfirmasi User | Pengesahan GA/IT tanpa membuat konfirmasi palsu; kelanjutan layanan mengikuti keputusan. | Belum |
| 26 | Riwayat dan akun mobile | Riwayat Driver/User, detail, status koreksi, profil, perubahan password. | Belum |
| 27 | Ringkasan dashboard nyata | Card/chart/daftar perhatian Vuexy memakai data operasional sesungguhnya. | Belum |
| 28 | Rekap harian/bulanan | Rincian waktu per hari dan jumlah jam/menit per Driver per bulan, termasuk total di atas 24 jam. | Belum |
| 29 | Ekspor Excel | Harian/bulanan sesuai filter dan perhitungan web, dengan penanda baris menurut selisih. | Belum |
| 30 | Pengaturan email laporan | Penerima, jam, jadwal harian/bulanan, serta pengiriman aktif/nonaktif. | Belum |
| 31 | Pengiriman laporan | Kirim manual ke alamat pengujian lalu otomatis; catat hasil, retry, cegah duplikasi. | Belum |
| 32 | Halaman audit | Filter siapa mengubah apa/kapan pada akun, master, izin, koreksi, dan pengaturan. Pencatatan audit dimulai sejak fitur CRUD dibuat. | Belum |
| 33 | Membuka aplikasi offline | Cache aplikasi dan data yang diperlukan, terpisah per akun; login awal memerlukan internet. | Belum |
| 34 | Antrean/sinkronisasi offline | Simpan tindakan lokal, status belum terkirim, retry/urutan/konflik, tanpa data ganda. | Belum |
| 35 | Uji bersama dan perapian | Rangkaian empat role, hak akses, rumus, laporan, kegagalan, tombol ganda, tampilan utama desktop/mobile. | Belum |
| 36 | Persiapan penggunaan nyata | Produksi, HTTPS, SQL Server, email, queue, scheduler, backup/pemulihan, uji sebelum operasional. | Belum |

## Seeder

- Utama: `php artisan db:seed`. Memanggil `DevelopmentSeeder`; akun/master/pengaturan tersedia, riwayat tidak ditambahkan.
- Opsional: `php artisan db:seed --class=ScenarioSeeder`. Memanggil data utama lalu skenario absensi dan laporan. Hari ini tidak sengaja diisi dengan absensi contoh.
- Data awal: 39 akun, 15 Driver, 22 User, 16 kendaraan, 7 lokasi, 52 standar waktu, 21 izin GA, serta jadwal/penerima laporan.
- Akun awal: `IT001`, `GA001`, `DRV001`–`DRV015`, `USR001`–`USR022`; password awal `123`. Seeders pengembangan ditolak pada produksi.
- Koordinat/radius dan durasi contoh harus dikalibrasi oleh IT/GA. Kebijakan `DEFAULT` tidak menetapkan batas selisih yang belum disepakati; kebijakan skenario terpisah dipakai hanya untuk contoh penanda.
- Jadwal email contoh nonaktif, alamat memakai `example.test`, tidak ada email dikirim dan tidak ada path file Excel palsu.
- Seeder mengikuti perkembangan tiap tahap; tidak menimpa password/master yang sudah diedit pada identitas yang sama atau menggandakan skenario yang sudah ada.

## Catatan pengerjaan Tahap 1

- Halaman Akun menjadi tujuan awal setelah login untuk menguji fondasi tanpa bergantung pada API absensi V5.
- Dashboard Blade Vuexy baru dan migrasi alur operasional dikerjakan sesuai tahap berikutnya; status Tahap 1 tidak berarti absensi/master CRUD sudah siap.
- Tidak melakukan reset database atau memasukkan riwayat skenario pada pengerjaan Tahap 1.
- Diselesaikan pada 26 November 2026: model/factory Driver, User, kendaraan, lokasi, dan standar pulang diselaraskan; API profil akun sendiri tersedia di `GET /api/v1/auth/profile`.
- Halaman Akun Driver menampilkan kendaraan dan daftar User yang default ke Driver tersebut. Akun User menampilkan Driver, kendaraan, kelompok, dan MESS terkait. Akun yang belum mempunyai profil mendapat hasil kosong yang eksplisit.
- NIK ditrim pada server tanpa kehilangan nol awal; role/status akun berasal dari server. Session diakhiri jika akun nonaktif atau role berubah. Password awal seeder tetap `123`, perubahan password melalui aplikasi minimal 8 karakter, tanpa wajib mengganti password segera setelah login.
- Verifikasi: 86 pengujian PHP (745 assertions) dan 3 pengujian navigasi frontend lulus; typecheck, build, serta Pint lulus. Login/logout Driver, User MESS, GA, dan IT dicoba melalui browser bawaan ChatGPT pada viewport utama mobile 390×844 serta desktop 1440×900. Reload session IT tetap valid; tidak ditemukan alert error atau overflow horizontal pada halaman yang diperiksa. GPS, keyboard perangkat fisik, dan alur absensi belum menjadi pengujian Tahap 1.
- Pemeriksaan statis UI tidak menemukan masalah utama pada perubahan Tahap 1. Advisory ukuran font pada chart admin yang sudah ada dipertahankan mengikuti komponen asli Vuexy.

### Cara mencoba Tahap 1

1. Buka halaman `/login` pada aplikasi yang berjalan.
2. Gunakan `IT001`, `GA001`, `DRV001`, atau `USR005` dengan password awal `123` (selama belum diubah).
3. Setelah login tanpa tujuan khusus, halaman Akun terbuka. Periksa identitas/role dan default layanan bagi Driver/User; tidak ada permintaan wajib mengganti password.
4. Tekan Keluar, lalu masuk dengan role lain. Jangan menganggap menu operasional V5 atau dashboard preview sudah terhubung ke alur baru; itu mengikuti tahap berikutnya.
