# AST DriveHub — Tahap 2: Design System Navy & Coral

Tanggal: 18 November 2026. Status: **Tahap 2 selesai — Navy & Coral dipilih, contoh responsif terimplementasi, review dan dokumentasi selesai**.

Pengguna memilih gambar **nomor 2: Navy & Coral**, setelah melihat ulang Cobalt & Teal dan Navy & Coral. Pilihan eksplisit ini menggantikan putaran Safer hand. Header navy, CTA coral, latar hangat dan panel putih menjadi arah final. Dokumen ini merekam keputusan, riset, implementasi, dan bukti pemeriksaan; token final disimpan dalam `DESIGN.md`.

## Implementasi final

- Route preview Vue terpisah: `/driver/design-system`, nama `design-system-preview`, dengan tab Beranda, Login, dan Komponen. `?view=home&focus=1` dan `?view=login&focus=1` membuka contoh tanpa toolbar review.
- `resources/css/design-system.css` menyimpan token dan aturan bernamespace `.ds-preview`/`--ds-*`. Preview tidak mengubah token global atau store bisnis demo lama. `resources/js/pages/driver/DesignSystemPage.vue` menjadi halaman pengujian visual.
- Komponen bersama dalam `resources/js/components/app/`: `DesignSystemButton`, `DesignSystemBadge`, `DesignSystemDataState`, `DesignSystemLoginExample`, dan `DesignSystemHomeExample`. Memakai primitive Input/Label/Button yang ada, logo AST dan ikon Lucide.
- Login lokal: akun contoh `DRV001` / `drivehub`, tombol pengisian akun demo, validasi, fokus error, show/hide password, busy/disabled, login ke contoh beranda dan logout. Tidak ada autentikasi backend atau perubahan data pengguna.
- Beranda contoh: satu User, kendaraan aktual, jadwal standar, fase Pagi/Pulang satu sesi, status bukti, serta empat menu ringkas. Layanan/Riwayat/Akun memberi contoh navigasi visual; flow V4 lengkap dan data lintas role tetap pekerjaan Tahap 3 dan seterusnya.
- Toolbar dapat mendemonstrasikan loading skeleton, empty, error/retry dan nama panjang. Galeri menampilkan warna dari token CSS sebenarnya, tipografi, formulir, tombol, status dan feedback.
- Kontrak visual tersimpan dalam `.impeccable/surfaces/resources-js-pages-driver-designsystempage-vue.md`. Tidak ada PHP, dependency, backend, atau kemasan Android baru.
- `DESIGN.md` memuat token frontmatter dan delapan bagian panduan; `.impeccable/design.json` memakai schemaVersion 2 dengan 20 metadata warna, 13 peran tipografi dan sembilan contoh komponen. Sintaks YAML/JSON, urutan bagian, properti yang diizinkan, 60 referensi token, kesesuaian 20 warna terhadap CSS, sintaks CSS snippet, dan konsistensi narasi sudah divalidasi. Snippet dokumentasi tidak dirender terpisah dalam browser; implementasi Vue yang menjadi sumbernya sudah diperiksa pada matriks UI di bawah.
- `AGENTS.md` mengarahkan pekerjaan UI berikutnya ke Design System ini dan menegaskan batas tahap yang diotorisasi. Tahap 3 belum dimulai.

## Lingkup dan dasar

- Impeccable digunakan untuk pengembangan konsep, komposisi, hierarki, dan preview arah visual.
- UI UX Pro Max digunakan untuk riset minimalisme, pola UX, guidance Vue, ukuran kontrol, dan verifikasi pasangan warna.
- Target adalah portal kerja mobile AST DriveHub, dengan data ilustratif V4. Standar jadwal, evidence aktual, dan waktu diakui tetap berbeda.
- Semua contoh memakai kontrol aplikasi yang familiar, nama/identitas AST, font Geist, dan warna solid. Tidak memakai peta/live tracking, timer Trip, Shift, atau Security wajib.
- `PRODUCT.md` menyimpan fakta produk yang sudah diberikan/dikonfirmasi melalui percakapan, V4, dan persetujuan melanjutkan rencana tahap 2.
- Preview dibuka dan diperiksa hanya melalui browser bawaan aplikasi ChatGPT; tidak mengoperasikan Chrome pengguna.

## Riwayat putaran Safer hand (digantikan pilihan nomor 2)

Pengguna sempat memilih **Safer hand** pada halaman pilihan. Dua arah di bawah kemudian ditampilkan sebagai eksplorasi, sebelum pengguna meminta kembali contoh dengan header berwarna dan memilih Navy & Coral.

Halaman yang sama diperbarui dengan payload `.impeccable/questions/direction-options-round1.json`, tetap memakai key `0702747c`.

| Pilihan terbaru | Fokus | Warna | Preview |
| --- | --- | --- | --- |
| Layanan ringkas | Siapa yang dilayani dan aksi berikutnya; satu panel layanan dengan status sesi di bawah | Biru `#2563EB`, teal `#087F8C`, latar `#F6F8FC` | `.impeccable/mocks/decision/safer-list.html` |
| Agenda harian | Jadwal vertikal sebagai petunjuk utama; identitas layanan dalam baris ringkas | Biru `#1247A5`, teal `#0B7663`, latar `#F7F9FC` | `.impeccable/mocks/decision/safer-agenda.html` |

Keduanya sudah dilihat pada browser bawaan ChatGPT dengan viewport 390×844. Screenshot: `.impeccable/review/safer-list-390.jpg` dan `.impeccable/review/safer-agenda-390.jpg`. Keduanya tetap contoh statis, bukan implementasi domain V4 atau hasil uji responsif lengkap.

Putaran ini disimpan sebagai riwayat, bukan arah aktif atau persetujuan yang masih ditunggu.

## Riwayat putaran pertama

| Arah | Ekspresi | Warna utama / aksen | Konsekuensi |
| --- | --- | --- | --- |
| Ocean & Amber | Tenang, terbuka, dengan pasangan waktu dan fase yang sejajar | `#075985`, `#0F766E`, `#A15C00`, `#F5F8FA` | Aksen amber dibatasi agar tidak terbaca sebagai warning tanpa alasan |
| Cobalt & Teal | Corporate yang lebih cerah; header biru dan area baca putih | `#1D4ED8`, `#0F766E`, `#F4F7FB`, `#FFFFFF` | Bahasa corporate familiar; komposisi dan detail yang konsisten membentuk identitasnya |
| Navy & Coral | Header navy, bidang baca hangat, pengelompokan fase yang tegas | `#183153`, `#C24132`, `#F7F4EF`, `#FFFFFF` | Coral harus dibedakan dari status error; pagi/pulang tetap satu sesi kerja |

Ketiganya adalah usulan desain, **bukan palet resmi perusahaan**. Pilihan final pengguna adalah Navy & Coral; rekomendasi perancang dan putaran eksplorasi sebelumnya tidak menggantikannya.

Preview HTML pertama untuk tiap arah:

- `.impeccable/mocks/decision/ocean-amber.html`
- `.impeccable/mocks/decision/cobalt-teal.html`
- `.impeccable/mocks/decision/navy-coral.html`

Canvas contoh arah berukuran 390×844 dan sengaja tetap untuk perbandingan komposisi. Ini bukan implementasi shell responsif final. Implementasi final harus tetap fluid pada HP dan memakai batas 430px hanya untuk preview desktop.

Screenshot hasil render 390×844 tersimpan di `.impeccable/review/{ocean-amber,cobalt-teal,navy-coral}-390.jpg`. Ini bukti contoh telah dirender pada ukuran tersebut, bukan bukti uji berbagai viewport, touch nyata, Safari, keyboard, atau Android WebView.

## Ukuran dan perilaku bersama

| Elemen | Implementasi pada contoh final |
| --- | --- |
| Teks utama / input | 16px; tidak mengecil pada breakpoint mobile |
| Teks pendukung | Umumnya 14px; metadata singkat boleh 12–13px |
| Judul halaman | 26px di beranda, 30px di login; hierarki bobot yang jelas |
| Tombol utama | Tinggi 52px; busy/disabled/focus/pressed jelas |
| Input / kontrol sekunder | Sekitar 48–52px; minimum touch target 44×44 CSS px |
| Ruang | Skala 4/8/12/16/24/32px; gutter fluid 16–24px |
| Shell | HP fluid, min-height 100dvh, safe-area empat sisi, scroll normal |
| Navigasi bawah | Ringkas, area sentuh memadai, konten diberi ruang bebas di bawah |
| Ikon | SVG/Lucide; ikon bermakna mendapat nama, dekoratif disembunyikan dari pembaca layar |
| Motion | Singkat, menjelaskan perubahan; reduced-motion tetap mempertahankan hasil/status |

State yang harus dicakup pada contoh final dan komponen bersama: default, hover bila relevan, pressed, focus, disabled, busy, error, success; serta skeleton, empty state dan error/retry untuk layar data.

## Warna status bersama

| Makna | Teks | Latar | Kontras solid |
| --- | --- | --- | ---: |
| Konfirmasi selesai | `#166534` | `#ECFDF3` | 6,76:1 |
| Perlu review / belum diputuskan | `#92400E` | `#FFFAEB` | 6,79:1 |
| Gagal | `#B42318` | `#FEF3F2` | 6,05:1 |
| Pending netral | `#475467` | `#F2F4F7` | 6,98:1 |

Makna selalu disertai label dan ikon/bentuk yang sesuai. Warna aksen teal/amber/coral tidak otomatis berarti status berhasil, warning, atau error.

Rasio teks putih pada cobalt adalah 6,70:1; pada teal 5,47:1; pada ocean 7,56:1; pada amber 5,19:1. Nilai dihitung dari luminansi relatif pasangan warna solid. Nilai tersebut tidak menggantikan pemeriksaan komposit, focus, disabled, dan hasil render final.

## Riset yang diterapkan dan yang tidak dipakai

UI UX Pro Max memberi arah Minimalism & Swiss Style yang sesuai untuk hierarki informasi operasional. Pola Hero + Features + CTA, parallax, dan saran font marketing dari keluaran generator tidak diterapkan. Pencarian kategori produk khusus workforce attendance dan retry enterprise dashboard tidak menghasilkan match; keputusan palet di atas adalah pertimbangan desain sesuai brief, bukan klaim kecocokan katalog absensi.

Geist lokal yang sudah ada dapat digunakan pada implementasi final tanpa menambah dependensi. HTML perbandingan memakai Google Fonts Geist sesuai batas mekanisme sketsa Impeccable; contoh final akan memakai aset lokal project.

## Verifikasi implementasi

Build produksi dan typecheck Vue/TypeScript berhasil. Suite frontend existing: **102 lulus, 0 gagal**; hasil ini menjaga perilaku legacy, bukan menyatakan model V4 sudah dimigrasi. Browser IAB tidak mencatat warning/error pada halaman preview.

Pemeriksaan render dan DOM dilakukan melalui browser bawaan ChatGPT pada 320×568, 360×640, 375×812, 390×844, 414×896, 430×932, 480×800, 844×390 dan 1280×900. Shell/nav desktop tepat 430px; pada viewport 480px shell mengikuti lebar tersedia (464,8px setelah gutter scrollbar Windows), sehingga tidak terpotong batas 430px. Tidak ada horizontal overflow yang ditemukan. Nama panjang reflow; jadwal tetap sejajar saat label membungkus. Layar pendek memakai scroll dan CTA tetap terjangkau di atas navigasi.

Login, validasi, fokus, show/hide password, busy/disabled, login demo, logout, empat menu, state loading/empty/error, retry, palette copy, dan feedback galeri dicoba melalui kontrol UI. Input terukur 16px/52px, password toggle dan avatar 44×44px, tab navigasi tinggi 56px, CTA 52px. Screenshot final bernama `stage2-*.jpg` dalam `.impeccable/review/`; detail metrik ada pada `stage2-dom-metrics.json`.

Detector manual Impeccable dijalankan sekali dengan `detect --json --changed`. Hasil `stage2-detector.json`: satu warning `overused-font` untuk Geist pada `resources/css/app.css:5`. Dipertahankan karena font operasional lokal yang sudah ada, cocok dengan referensi yang dipilih, dan tidak memerlukan dependensi baru; bukan pelanggaran kontras atau aksesibilitas.

Review independen awal memberi satu perbaikan material: skeleton belum mencakup fase Pulang, sehingga geometri bergeser saat loading selesai. Skeleton kini memakai struktur dan kelas layout yang sama dengan isi final, termasuk nama User yang membungkus. Perbandingan DOM pada 320/390/480px menunjukkan selisih tinggi panel dan posisi CTA **0px**, juga untuk nama panjang pada 320px. Bukti ada di `stage2-skeleton-fix-metrics.json` dan `stage2-loading-fix-{320,390,480}.jpg`. Kontras solid putih/navy 13,10:1, putih/coral 5,13:1, teks pendukung/latar 5,54:1, teks header sekunder/navy 8,91:1, border input/putih 3,51:1.

Verdict reviewer: **ship** untuk satu perbaikan geometri yang dinilai pada putaran ulang, seluruhnya resolved. Review penuh awal berada di `stage2-finish-review.md`; verdict perbaikan ada di `stage2-finish-verdict.md`. Ini tidak merupakan sertifikasi perangkat asli. Browser preview final dibuka pada ukuran panel pengguna 382×554 (lebar konten 366px setelah scrollbar), tanpa horizontal overflow; bukti `user-382.jpg`.

Catatan setup Impeccable: context dokumenter menyebut `config-build-path-unset` pada `.impeccable/config.json` (severity mention). Pilihan jalur code/comp untuk pekerjaan Persuade/Experience belum disimpan. Preview Operate ini memakai jalur kode dan tidak terhambat; konfigurasi tersebut tidak diubah di luar lingkup tahap ini.

Batas verifikasi: browser IAB di Windows menggunakan pointer desktop; landscape 844px mengaktifkan shell desktop. CSS menyediakan full width pada pointer coarse, safe-area empat sisi, `100dvh`, reduced-motion dan padding navigasi, tetapi Safari iOS, keyboard software asli, inset notch nonzero, Android WebView dan landscape pointer coarse belum diuji di perangkat asli. Viewport pendek 390×420 dan fokus input dicoba sebagai pemeriksaan tambahan, bukan pengganti uji keyboard asli.

Model bisnis V4 bersama dan migrasi seluruh portal tetap mengikuti Tahap 3 dan seterusnya. Seluruh aturan V4 yang belum diputuskan tetap pending.
