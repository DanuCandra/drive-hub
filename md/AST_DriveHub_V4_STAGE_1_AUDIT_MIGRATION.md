# AST DriveHub — Tahap 1: Audit dan Peta Migrasi V4

Tanggal: 18 November 2026, Asia/Jakarta.

Status: **Tahap 1 selesai — audit, titik pemulihan, dan peta migrasi.** Implementasi desain baru dimulai pada Tahap 2 sesuai instruksi pengguna berikutnya.

## 1. Tujuan dan kesimpulan

Prototype akan dipakai untuk mempresentasikan dan menguji pemahaman flow bisnis V4. Seluruh lapisan visual akan diganti dengan desain minimalis berwarna menggunakan **Impeccable dan UI UX Pro Max bersama**.

Implementasi saat ini masih menggunakan Clock IN, Shift, Trip/Drive In, Business Trip, bukti Security, dan status armada. Model tersebut belum mewakili alur V4. Perombakan harus mengganti model demo dan interaksi antarperan sekaligus presentasi visualnya.

Fondasi Laravel, Vue SPA, Router, Pinia, Vite, service/mock, primitive Reka, dan Lucide masih dapat digunakan. UI aplikasi di atas fondasi tersebut akan didesain ulang seluruhnya.

Hasil Tahap 1:

- Titik pemulihan mencakup source tracked, perubahan lokal, berkas untracked, skill project, konfigurasi lokal, dan metadata Git.
- Seluruh **95 berkas `resources/js`** dipetakan: 34 fondasi, 10 penggantian UI, 31 penggantian domain V4, dan 20 pelepasan setelah pengganti siap.
- Halaman, navigasi, model data, persistence, dan ketergantungan legacy teridentifikasi.
- Peta layar target, alur antarperan, urutan migrasi, dan AC-01 sampai AC-40 disusun.
- Build/typecheck, tes frontend lama, dan tes shell Laravel lulus sebagai pembanding sebelum refactor.
- Tidak ada source aplikasi, dependensi, route, atau UI yang dihapus/diubah pada tahap ini. Aset build dibangkitkan ulang untuk pemeriksaan.

Dokumen ini merupakan keluaran audit dari Tahap 1 yang diminta pengguna. Ini bukan izin untuk mengeksekusi seluruh tahap selanjutnya.

## 2. Sumber dan batas penilaian

Urutan acuan: instruksi terbaru pengguna → `AGENTS.md` → `AST_DriveHub_BUSINESS_FLOW_V4_REFACTOR_TOTAL.md` → source aplikasi lama sebagai objek audit.

Dokumen V4 dibaca lengkap: 996 baris, bagian 0–25, skenario A–J, AC-01–AC-40, dan TBD-01–TBD-16. SHA256:

```text
3E9CAAB6C32600A886A47E5844CD6C8267319FE02F2D6A60E226BF116935607F
```

Audit menggunakan panduan teknis Impeccable, checklist UI UX Pro Max, pemeriksaan source/dependensi, detector statis, build, dan tes existing. Rekomendasi stack lokal memverifikasi pemakaian Pinia untuk shared state Vue. Temuan pencarian yang tidak sesuai konteks tidak digunakan sebagai dasar keputusan.

**Pemeriksaan visual belum terverifikasi.** Browser access host tidak tersedia. Percobaan pemeriksaan melalui Chrome dihentikan alat computer-use karena URL browser tidak dapat dipastikan dengan cukup yakin untuk menerapkan kebijakan. Tidak dilakukan percobaan browser lanjutan melalui jalur lain.

Karena itu, laporan tidak mengklaim sudah mengukur computed styles, area sentuh aktual, kontras komposit, layout shift, gesture, keyboard perangkat, Safari iOS, atau Android WebView. Tidak diberikan skor kesehatan UI keseluruhan yang memerlukan bukti rendering. Ukuran di bawah adalah temuan source atau risiko yang ditandai jelas.

## 3. Titik pemulihan

Lokasi lokal:

```text
C:\Users\danuc\.codex\backups\ast-drivehub\20261118-081739-before-v4-stage-1\
├── workspace.zip
├── manifest.json
└── evidence\
    ├── source-inventory.json
    ├── baseline-checks.json
    └── impeccable-source-scan.json
```

Snapshot `workspace.zip` dibuat sebelum laporan/perubahan tahap ini, berisi **1.246 berkas**, sekitar 10,9 MB sebelum kompresi dan 5,2 MB setelah kompresi. Metadata Git ikut disimpan; HEAD saat snapshot adalah commit awal `01fe4e8`. Snapshot juga menyimpan pekerjaan yang belum masuk Git, sehingga pemulihan tidak bergantung pada HEAD tersebut saja.

SHA256 arsip:

```text
3e23873d3deb76cb83b2e9d0f44ec157556ab929aab8d0bee3b2728587b4a636
```

CRC ZIP dan SHA256 seluruh berkas dalam arsip telah diperiksa dan sesuai. Tidak ditemukan reparse point yang perlu dilewati. `manifest.json` memuat daftar berkas, ukuran, hash, status Git, dan pengecualian.

Yang dikecualikan: `node_modules`, `vendor`, cache PHPUnit, cache/session/view runtime Laravel, dan log runtime. Manifest/lockfile dependensi serta build saat snapshot tetap tersimpan. Bukti audit dalam folder `evidence` ditambahkan sesudah snapshot dan tidak termasuk hash arsip.

Pemulihan dilakukan dengan mengekstrak ke direktori terpisah, membandingkan manifest/source, kemudian memilih perubahan yang perlu dipulihkan. Tidak ada pemulihan otomatis, reset Git, stash, commit, atau pembersihan working tree pada tahap ini. Arsip memuat konfigurasi lokal dan disimpan lokal; jangan menjadikannya lampiran presentasi publik.

## 4. Kondisi awal yang terverifikasi

| Pemeriksaan | Hasil |
| --- | --- |
| PHP | 8.5.12 |
| Laravel | 13.42.0 |
| Vue / Vue Router / Pinia | 3.5.45 / 4.6.4 / 3.0.4 |
| Tailwind / TypeScript / Vite | 4.3.5 / 6.0.3 / 8.3.8 |
| Reka / Lucide | 2.11.0 / 1.72.0 |
| `npm run build` | Lulus; mencakup `vue-tsc --noEmit` dan Vite build |
| Berkas yang dirujuk manifest build | 40; tidak ada yang hilang |
| `npm run test:frontend` | 102 lulus, 0 gagal; menguji model legacy |
| Tes feature shell Laravel | 6 lulus, 12 assertion |
| `php artisan route:list --except-vendor --no-interaction` | 3 route GET/HEAD: `/`, `/login`, `/driver/{path?}` |
| `public/hot` setelah pemeriksaan | Tidak ada; build produksi tersedia |
| Pemeriksaan browser/perangkat | Belum terverifikasi; batas alat tercatat pada bagian 2 |

Perintah tes shell:

```text
php artisan test --compact tests/Feature/DriverPortalShellTest.php tests/Feature/ExampleTest.php
```

Tes lama yang lulus membuktikan konsistensi perilaku lama. Sebagian assertion secara sengaja menguji aturan yang berbeda dari V4; hasil tersebut **bukan bukti kelulusan acceptance V4**.

## 5. Inventaris dan keputusan migrasi

Klasifikasi adalah keputusan untuk tahap berikutnya, bukan penghapusan yang sudah dijalankan.

| Klasifikasi | Makna | Jumlah berkas JS/TS/Vue |
| --- | --- | ---: |
| `KEEP_FOUNDATION` | Pertahankan mekanisme teknis; visual primitive tetap dapat diganti | 34 |
| `REPLACE_UI` | Ganti presentasi dan komposisi seluruhnya | 10 |
| `REPLACE_V4` | Ganti kontrak/data/perilaku sekaligus UI yang terkait | 31 |
| `RETIRE_AFTER_REPLACEMENT` | Lepas setelah seluruh pemanggil beralih dan pengganti teruji | 20 |
| **Total** | Seluruh berkas di `resources/js` | **95** |

Inventaris per berkas dan impor langsung tersimpan di `evidence/source-inventory.json` pada titik pemulihan.

### 5.1 Fondasi yang dipertahankan

- `resources/js/app.ts`, `App.vue`, `env.d.ts`, dan `lib/utils.ts`.
- Primitive `components/ui/{badge,button,input,label,select,sheet}/**`. Interaksi/semantik yang tepat dapat digunakan, sementara token, styling, ukuran, dan komposisinya mengikuti desain baru.
- Entrypoint `resources/views/app.blade.php`, `routes/web.php`, Vite/TypeScript, manifest dan lockfile. Route shell akan diperluas ketika portal tambahan benar-benar diimplementasikan.
- Pemisahan service contract, mock service, store, types, dan helper murni sebagai pola arsitektur; kontrak domain lama tidak otomatis dipertahankan.
- Tes shell tanpa database, deep link, batas API, dan login mock sebagai dasar pengujian teknis.

### 5.2 Pemetaan seluruh halaman sekarang

| Halaman | Keputusan | Target |
| --- | --- | --- |
| `pages/auth/LoginPage.vue` | Ganti UI dan integrasi akun | Login/perpindahan akun demo yang mendukung peran |
| `pages/driver/HomePage.vue` | Ganti UI + V4 | Beranda sesi hari ini, jadwal, bukti, aksi berikutnya |
| `pages/driver/AttendancePage.vue` | Ganti UI + V4 | Sesi kerja berbasis standar User+asal, bukan Clock IN manual |
| `pages/driver/HistoryPage.vue` | Ganti UI + V4 | Riwayat sesi dan waktu diakui/pending |
| `pages/driver/AccountPage.vue` | Ganti UI + V4 | Profil/default kendaraan; tanpa panel readiness armada |
| `pages/driver/NotFoundPage.vue` | Ganti UI | Halaman tidak ditemukan yang sesuai portal baru |
| `pages/driver/TripsPage.vue` | Lepas setelah pengganti | Layanan pagi/pulang berada di sesi kerja |
| `pages/driver/TripCreatePage.vue` | Lepas setelah pengganti | Pemilihan asal, User/assignment, dan kendaraan aktual |
| `pages/driver/TripDetailPage.vue` | Lepas setelah pengganti | Detail sesi dan event berfase, tanpa QR/Drive In |
| `pages/driver/BusinessTripPage.vue` | Lepas dari flow aktif | Business Trip ditunda oleh V4 |
| `pages/driver/BusinessTripCreatePage.vue` | Lepas dari flow aktif | Tidak ada pembuatan Business Trip pada flow V4 |

### 5.3 Layout dan 18 komponen aplikasi

| Kelompok | Berkas | Keputusan |
| --- | --- | --- |
| Layout | `layouts/DriverLayout.vue` | Ganti shell, header, navigasi, dan pemanggil store/demo lama |
| Komponen UI umum | `AppBrand`, `AppSheet`, `BottomNavigation`, `EmptyState`, `LocationChoice`, `OverviewContent`, `PageHeader` | Ganti seluruh visual; pertahankan pola interaksi yang berguna dan identitas AST yang sah |
| Sesi/bukti/demo | `AttendanceDemoControls`, `DemoContextControls`, `DemoInfo`, `WorkEndDemoControls`, `WorkEvidenceCard`, `WorkSessionCard` | Ganti kontrak dan perilaku ke event, standar, review V4 |
| Legacy | `DemoTripQr`, `TripDemoControls`, `TripSnapshotCard`, `VehicleAvailabilityCard`, `VehicleDemoControls` | Lepas setelah semua pemanggil beralih |

`LocationChoice` memiliki pola pilihan/isian bebas yang berguna. Pilihan User/assignment V4 harus tetap mengikuti identitas master dan hak akun; pola teks bebas tidak boleh mengubahnya menjadi User tanpa identitas atau mengarang aturan tamu.

### 5.4 Store, service, types, mock, dan helper

| Kelompok | Pemetaan |
| --- | --- |
| Router + composable | `router/index.ts`, `composables/useDriverOverview.ts`: ganti role/redirect/route dan proyeksi data legacy |
| Dua store | `stores/demo-session.ts`, `stores/driver-portal.ts`: ganti Driver-only ke akun dan state bersama V4 |
| Tiga service | `services/index.ts`, `services/contracts/driver-portal.ts`, `services/mock/driver-portal.ts`: pertahankan pemisahan, ganti kontrak/domain |
| Empat types inti | `types/driver.ts`, `attendance.ts`, `flow.ts`, `work-evidence.ts`: ganti ke master, assignment, event, dan review V4 |
| Dua types legacy | `types/trip.ts`, `fleet.ts`: lepaskan setelah model Vehicle/default/actual dipindahkan |
| Tiga mock inti | `mocks/driver-demo.ts`, `home-scenarios.ts`, `attendance-demo.ts`: ganti schema dan skenario; contoh data yang masih relevan dapat dipakai |
| Dua mock legacy | `mocks/trip-demo.ts`, `fleet-demo.ts`: lepaskan setelah seed V4 terhubung |
| Tujuh lib yang perlu V4 | `attendance`, `driver-overview`, `flow-log`, `work-evidence`, `demo-session`, `demo-flow`, `demo-scenario` |
| Enam lib legacy | `trip-flow`, `trip-labels`, `business-trip`, `fleet`, `demo-qr`, `demo-attendance`: lepaskan setelah pemanggil dan compatibility replay diganti |
| Satu lib fondasi | `lib/utils.ts`: tetap dipakai |

### 5.5 Tes existing

- `tests/Frontend/{attendance,driver-overview,operational-revision}.test.ts`: pertahankan nilai pengujian evidence, urutan event, cross-midnight, dan validasi; ganti perilaku yang memang berubah sesuai V4 pada tahap implementasi.
- `tests/Frontend/{trip-flow,fleet}.test.ts`: cakupan legacy dipensiunkan bersama domainnya setelah acceptance pengganti tersedia. Jangan sekadar mengubah assertion untuk membuat suite hijau.
- `tests/Feature/DriverPortalShellTest.php`: pertahankan batas shell tanpa DB, deep link, API 404, login mock. Tambahkan route peran lain ketika ada.
- Tes Example/TestCase adalah scaffolding, bukan bukti domain V4.

## 6. Ketergantungan yang mengatur urutan pembersihan

```mermaid
flowchart TD
    Pages[Halaman Driver] --> Overview[useDriverOverview]
    Overview --> Session[demo-session store]
    Overview --> Portal[driver-portal store]
    Portal --> Service[Mock service]
    Service --> Reducer[flow-log reducer]
    Reducer --> Attendance[Attendance / Shift]
    Reducer --> Trip[Trip / Business Trip]
    Reducer --> Fleet[Fleet / readiness]
    Reducer --> Evidence[Security / work evidence]
    Login[Login dan DriverLayout] --> DemoInfo[DemoInfo]
    DemoInfo --> LegacyControls[Kontrol Trip dan kendaraan]
    LegacyControls --> Portal
```

Bukti penting:

- `stores/driver-portal.ts:7`, `:20`, dan `:24` mengimpor tipe/helper subdomain lama; mock service masih memakai reducer yang sama.
- `DemoInfo.vue:6` membawa kontrol legacy ke login dan layout. Menghilangkan menu Trip saja masih menyisakan jalur tersebut.
- `HomePage.vue:10` dan `AccountPage.vue:9` masih mencapai fleet melalui komponen/store.
- `types/driver.ts:1` mengimpor subdomain lama; tipe attendance/Trip/fleet kembali mengimpor tipe Driver. Pemisahan model perlu mendahului penghapusan file.
- `lib/demo-flow.ts:13` mereplay log lama; `:17` memuat fallback compatibility attendance. Baris 7 mendefinisikan namespace persistence-nya.

Namespace persistence yang aktif:

```text
ast-drivehub.demo-session.v1
ast-drivehub.demo-flow.v1
ast-drivehub.demo-attendance.v1
ast-drivehub.demo-scenario.v1
```

Mock V4 harus memiliki schema/namespace baru yang jelas. Data lama tidak boleh direplay sebagai event V4. Tidak menghapus simpanan browser pengguna pada Tahap 1; mekanisme reset demo V4 dibuat terarah pada implementasi nanti.

## 7. Gap bisnis prioritas

P0 di bagian ini berarti **menghalangi demo yang benar-benar mewakili V4**, bukan klaim aplikasi legacy mengalami crash.

| ID | Prioritas | Temuan dan bukti | Keputusan migrasi |
| --- | --- | --- | --- |
| B01 | P0 | `lib/attendance.ts:103` memakai maksimum waktu klik dan shift sebagai start efektif; mock `attendance-demo.ts:53` menyimpan shift/early window | Resolver standar berdasarkan User + asal + tanggal; pisahkan standar, event aktual, waktu diakui |
| B02 | P0 | `lib/work-evidence.ts:6`, `:24`, `:37`, `:52` memakai Security untuk AST | Security tidak wajib; start dari standar, akhir AST tetap pending/proposed sampai kebijakan jelas |
| B03 | P0 | `lib/trip-flow.ts:203` mensyaratkan Clock IN dan rantai Trip/Drive In; `flow-log.ts:154` menjalankan model itu | Satu WorkSession dengan event layanan pagi/pulang; lepas timer/per-Trip sebagai pengendali sesi |
| B04 | P0 | `types/driver.ts:18` hanya role Driver; mock service hanya akun Driver | Akun Driver/User/GA/IT dan assignment terkait dalam satu state demo |
| B05 | P0 | `types/flow.ts:7` belum memuat request jadwal, review GA, adjustment, atau reopen | Model request satu tanggal, review, audit, dan rekap waktu diakui |
| B06 | P1 | `types/trip.ts:41` dan `types/work-evidence.ts:3` belum memiliki UserID dan fase MORNING/RETURN_HOME | ServiceEvent beridentitas, fase, timestamp bertanggal, GPS/sumber bukti |
| B07 | P1 | `lib/attendance.ts:191` menetapkan effectiveEndAt dari Clock OUT | Akhir kerja provisional/pending terpisah; finalisasi mengikuti kebijakan/review yang sah |
| B08 | P1 | `lib/fleet.ts:66` dan `:92` mengatur occupancy/readiness/cuci/servis sebagai guard | Pertahankan master/default/aktual Vehicle; lepas locking dan tracking armada |
| B09 | P1 | `types/driver.ts:21`, `mocks/driver-demo.ts:16`, `stores/driver-portal.ts:264` masih mengaktifkan Shift/Business Trip | Keluarkan dari flow aktif V4 |
| B10 | P1 | Persistence `.v1` memulihkan command dan snapshot legacy | Pisahkan seed/schema V4, hindari kontaminasi state lama |
| B11 | P1 | `HistoryPage.vue:15`, `:45`, `:95` masih memakai absensi lama/agregat Trip | Riwayat sesi dan rekap harian/bulanan dari waktu diakui/pending |

Fondasi domain yang layak diekstrak: master kendaraan ringkas/defaultVehicleId, pemisahan kendaraan aktual dari default, timestamp Jakarta bertanggal, validasi tanggal, perhitungan lintas tengah malam, snapshot evidence, penolakan duplikasi, dan nullable GPS demo. Ini reuse parsial; aturan perhitungannya tetap harus diperiksa kembali terhadap V4.

## 8. Temuan UI dan hasil detector

| ID | Prioritas | Bukti source | Dampak / arah penggantian |
| --- | --- | --- | --- |
| U01 | P1, persyaratan project | `app.css:51`, `:91`, `:207`, `:305`: batas 440px universal | Shell HP harus fluid termasuk viewport di atas 430px; preview desktop 430px |
| U02 | P2 | `app.css:328`: bingkai desktop aktif pada min-width 600px | Berpotensi berlaku pada HP landscape; perlu aturan dan pengujian orientasi yang tepat |
| U03 | P2 | `app.css:105`, `:208`, `:310`: safe area atas/bawah, tanpa kiri/kanan | Tambahkan perlindungan cutout horizontal pada shell baru; belum ada bukti perangkat terpotong |
| U04 | P2 | `AccountPage.vue:17`: fetch overview tanpa wrapper loading/error/retry | Halaman Akun baru perlu state data dan retry yang jelas |
| U05 | P2, spesifikasi | `app.css:92`, `:330`: 100svh | `svh` valid; fondasi baru mengikuti ketentuan min-height 100dvh dan diuji dengan browser chrome/keyboard |
| U06 | Kebutuhan desain | `app.css:40`, `:43`, `:45`: palet utama/aksen monokrom | Tahap 2 menentukan palet brand, aksen, dan status yang harmonis; ini permintaan desain, bukan pelanggaran aksesibilitas |

Risiko source yang perlu pembuktian rendering pada tahap berikutnya:

- `SelectScrollUpButton.vue:20` dan `SelectScrollDownButton.vue:20`: ikon 16px + `py-1` tanpa min-height; kontrol overflow berpotensi di bawah touch target project 44px. Belum diukur.
- `SelectTrigger.vue:27`: nowrap/line-clamp perlu diuji untuk nilai panjang dan text scaling. Belum terbukti kehilangan informasi.
- `app.css:347`: pengurangan semua animasi menjadi 0,01ms perlu ditinjau agar feedback dan lifecycle dialog tetap benar.
- Skeleton `OverviewContent.vue:15` menggunakan blok generik; sesuaikan bentuk dengan konten pada UI baru dan ukur layout shift kemudian.

Hal yang sudah baik dan perlu dibawa ke desain baru:

- Input mempunyai override 16px dan tinggi 48px (`app.css:285`); textarea aktif memakai `text-base`.
- Banyak kontrol utama mempunyai min-height 44px, avatar 44×44px, navigasi min-height 56px, dan close Sheet `size-11`. Ini belum membuktikan semua hit area memenuhi standar.
- `OverviewContent.vue:10` sudah menyediakan skeleton/error/retry; EmptyState dipakai pada daftar. Jangan mengklaim seluruh state belum ada.
- Login memiliki label, autocomplete, error semantics, busy guard, dan fokus field gagal.
- Skip link/main landmark, nama navigasi/aria-current, ikon dekoratif, dan primitive dialog Reka sudah ada.
- Meta viewport `viewport-fit=cover`, `lang="id"`, dan kemampuan zoom sudah tepat.

Scan Impeccable:

```text
impeccable.cmd detect --json resources/js resources/css/app.css resources/views/app.blade.php
```

Scan selesai dengan exit 2 dan **satu warning `overused-font`** pada deklarasi Geist di `app.css:5`. Triage: rekomendasi karakter tipografi untuk Tahap 2, bukan kegagalan fungsi atau aksesibilitas. Tidak mengganti font otomatis dari warning tersebut. JSON mentah tersimpan di folder evidence.

Penilaian lima dimensi: aksesibilitas mempunyai fondasi semantik dan risiko source; performa mempunyai build sukses tetapi belum pengukuran runtime; theming mempunyai token tetapi belum palet yang diminta; responsif mempunyai gap spesifikasi teridentifikasi; integritas implementasi masih mengikuti produk legacy. **Skor 0–20 tidak diberikan karena pemeriksaan rendering belum tersedia.**

## 9. Peta layar target V4

Nama route berikut adalah **usulan struktur**, belum dibuat dan dapat diselaraskan pada fondasi Tahap 3. Nama/navigasi final ditetapkan melalui Design System dan kebutuhan layar; tidak mengunci kebijakan bisnis TBD.

| Peran | Layar / kelompok | Usulan route | Tahap |
| --- | --- | --- | --- |
| Umum | Login dan pemilihan akun demo | `/login` | 3 |
| Driver | Beranda/sesi hari ini | `/driver` | 4 |
| Driver | Pilih asal, User/assignment, kendaraan aktual | `/driver/service/setup` | 4 |
| Driver | Layanan hari ini: pagi/pulang dan bukti | `/driver/service` | 4 |
| Driver | Riwayat kerja | `/driver/history` | 4 |
| Driver | Detail sesi, waktu, evidence dan review | `/driver/sessions/:sessionId` | 4 |
| Driver | Keterangan/pengecualian terkait sesi | Sheet/form pada detail sesi | 4 |
| Driver | Akun dan kendaraan default | `/driver/account` | 4 |
| User | Jadwal saya, Driver, plat aktual, status | `/user` | 5 |
| User | Detail layanan dan konfirmasi berfase | `/user/services/:assignmentId` | 5 |
| User | Permintaan perubahan jadwal + detail/form | `/user/requests` | 5 |
| User | Riwayat layanan sendiri | `/user/history` | 5 |
| User | Akun | `/user/account` | 5 |
| GA | Overview sesi dan exception | `/ga` | 6 |
| GA | Detail bukti, komentar, adjustment, verify/reopen | `/ga/sessions/:sessionId` | 6 |
| GA | Request perubahan jadwal | `/ga/requests` | 6 |
| GA | Time Card/rekap harian dan bulanan | `/ga/time-cards` | 6 |
| GA | Master Driver, Vehicle, User, Location, standar jadwal | `/ga/masters/*` | 6 |
| IT | Akses permukaan GA sesuai role | Kelompok route GA dengan proyeksi izin demo | 6 |
| IT | Akun/role, pengaturan, audit log | `/it/accounts`, `/it/settings`, `/it/audit` | 6 |
| Umum | Halaman tidak ditemukan/akses tidak sesuai | Fallback sesuai portal | 3–6 |

Usulan navigasi mobile: Driver **Beranda / Layanan / Riwayat / Akun**; User **Beranda / Permintaan / Riwayat / Akun**, dengan jadwal dan konfirmasi melalui Beranda/detail layanan. Ini usulan UX, bukan UI yang sudah dibangun.

Driver dan User memakai layout mobile, termasuk preview di laptop. Pada HP, lebar mengikuti viewport; 430px menjadi batas preview desktop. Dashboard GA/IT tetap desktop dan mengikuti template pengguna. Jika template belum tersedia pada Tahap 6, review dapat didemokan melalui kontrol simulasi sementara; dashboard final menunggu template tersebut.

Setiap layar data harus mempunyai loading skeleton, empty state, error/retry, serta state aksi busy/sukses/gagal yang sesuai. Mock menyediakan skenario untuk memperlihatkan state tersebut. Navigasi, dialog, tombol, ikon, tipografi, warna, dan seluruh komponen app akan memakai desain baru bersama.

## 10. Model dan alur demo target

Entitas konseptual: `Driver`, `Vehicle`, `PickupUser`, `Location`, `ServiceTimeStandard`, `DailyAssignment`, `WorkSession`, `ServiceEvent`, `ScheduleChangeRequest`, `AttendanceReview`, `Adjustment`, `Comment`, `AuditLog`. Ini peta domain frontend, bukan schema database final.

Satu state demo bersama diproyeksikan berdasarkan akun/peran. Aksi User yang sah harus terlihat pada sesi Driver yang sama dan bukti yang dibaca GA. Demo tidak sekadar mengganti label aktor pada tombol di akun Driver.

Tiga kelompok waktu wajib terpisah:

1. **Standar/snapshot jadwal:** User, asal AST/Mess, tanggal, versi standar dan override yang sah.
2. **Event aktual:** pemilihan, fase, naik/turun, aktor, timestamp bertanggal, GPS demo/sumber lokasi.
3. **Waktu diakui:** provisional, adjusted, verified; akhir dapat null/pending dan memiliki alasan/review.

```mermaid
flowchart TD
    D[Driver memilih asal, User dan kendaraan aktual] --> S[Snapshot standar User + asal + tanggal]
    S --> W[Sesi kerja dan waktu diakui sementara]
    W --> M[User konfirmasi naik dan turun pagi]
    M --> A[Sesi hari itu tetap aktif]
    A --> R[Layanan pulang dan event terkait]
    R --> Drop[User turun di rumah atau Mess]
    Drop --> Origin{Asal kendaraan}
    Origin -->|AST| Ast[Kewajiban kembali AST; metode jam akhir TBD]
    Origin -->|Mess| Mess[Bukti drop terakhir; tambahan 15 menit masih usulan]
    Ast --> Review[Evaluasi sistem; review GA sesuai kebutuhan]
    Mess --> Review
    Review --> Card[Rekap dan Time Card sesuai status hasil review]
    Request[User meminta jadwal lebih awal dengan alasan] --> Auth[Otorisasi sesuai aturan; detail TBD]
    Auth -->|Hanya tanggal terkait| S
    Review -->|Koreksi atau reopen dengan audit| Review
```

Pemilihan User tidak otomatis membuktikan Driver sudah berangkat/menuju lokasi. GPS hanya bukti saat aksi, tanpa continuous tracking. Koreksi GA tidak menimpa raw evidence atau snapshot sejarah. Hasil otomatis/auto-approved tetap dapat ditinjau dan dibuka kembali; diagram tidak mewajibkan review manual untuk setiap sesi. Aturan akhir yang masih TBD tidak boleh difinalkan oleh jalur otomatis. Tidak menambahkan label otomatis terlambat.

## 11. Pemetaan AC-01–AC-40

**Gap:** belum tersedia atau perilaku bertentangan. **Parsial:** ada fondasi legacy, belum memenuhi alur V4. **Dasar sesuai:** perilaku dasar sudah ada melalui source/tes existing; bukan kelulusan end-to-end V4 baru.

| AC | Status | Kondisi awal / kebutuhan migrasi |
| --- | --- | --- |
| 01 | Gap | Belum resolver User+AST; start masih klik/shift |
| 02 | Gap | Belum resolver User+Mess |
| 03 | Parsial | Start 05:30 dari klik 05:15 dapat terjadi karena window shift, bukan assignment User |
| 04 | Gap | Klik 07:00 menjadi start 07:00, bukan perbandingan standar dengan review V4 |
| 05 | Parsial | Konfirmasi bertimestamp/GPS ada pada Trip; belum akun User dan fase |
| 06 | Parsial | Drop-off legacy ada; belum ServiceEvent V4 |
| 07 | Parsial | Selesai Trip tidak otomatis Clock OUT; belum fase pagi/pulang V4 |
| 08 | Gap | Akhir AST masih Security, bukan pending/proposed metode kembali |
| 09 | Gap | Belum model User drop Mess sebagai bukti V4 |
| 10 | Gap | Belum simulasi usulan 15 menit dengan label PROPOSED |
| 11 | Parsial | Kendaraan aktual tersimpan pada Trip; belum portal User yang sama |
| 12 | Dasar sesuai | Pemilihan kendaraan aktual tidak mengubah default Driver |
| 13 | Gap | Belum ScheduleChangeRequest |
| 14 | Gap | Belum otorisasi override satu tanggal |
| 15 | Gap | Belum guard izin mulai lebih awal menurut V4 |
| 16 | Gap | Belum standar pulang dan analisis selisih GA |
| 17 | Parsial | Sebagian evidence kosong tidak dipalsukan; belum exception review V4 |
| 18 | Parsial | Nullable GPS ada pada Trip; belum fallback V4 lintas event/review |
| 19 | Parsial | Guard saving/duplikasi ada; belum event User berfase V4 |
| 20 | Gap | Belum hak akun User/assignment terkait |
| 21 | Gap | Belum portal User dengan Driver/plat/asal/jadwal yang sama |
| 22 | Parsial | Aktivitas legacy berdasarkan Drive In; belum status User V4 yang tidak mengarang keberangkatan |
| 23 | Gap | Belum rekap harian recognized/pending V4 |
| 24 | Gap | Belum Time Card bulanan V4; agregat Trip masih ada |
| 25 | Dasar sesuai | Timestamp bertanggal, cross-midnight, tanpa auto-close 00:00 |
| 26 | Gap | Belum adjustment GA dan audit before/after |
| 27 | Gap | Belum reopen review |
| 28 | Gap | Belum role dan permukaan IT Super Admin |
| 29 | Gap | Security masih wajib pada flow/bukti AST lama |
| 30 | Gap | Business Trip masih aktif |
| 31 | Gap | Shift masih aktif |
| 32 | Gap | Clock IN/Trip/Drive In/QR masih terkait flow lama |
| 33 | Dasar sesuai | Tidak ditemukan continuous GPS/map/live route pada source yang diaudit |
| 34 | Dasar sesuai | Tidak ada label LATE otomatis |
| 35 | Gap | Teks penumpang bebas belum master User/kelompok beridentitas; multi-User tetap TBD |
| 36 | Parsial | Snapshot rules attendance ada; belum snapshot standar User+asal+tanggal |
| 37 | Gap | Klik sangat dini belum memakai standar dan exception otorisasi V4 |
| 38 | Parsial | Guard urutan legacy ada; belum boarding/drop per fase V4 |
| 39 | Gap | Clock OUT mengisi end langsung; belum end pending menurut aturan AST/Mess |
| 40 | Dasar sesuai | Belum wrapper/PWA/TWA/APK; target WebView tetap pekerjaan mendatang |

Ringkasan: **24 Gap, 11 Parsial, 5 Dasar sesuai**. Tidak menyatakan 40 acceptance V4 sudah dijalankan sebagai tes otomatis atau demo end-to-end.

## 12. Keputusan bisnis yang tetap terbuka

| ID | Keputusan yang belum boleh dikunci oleh UI/mock |
| --- | --- |
| TBD-01 | Metode akhir AST: aksi kembali+GPS atau estimasi standar |
| TBD-02 | Tambahan 15 menit Mess: allowance otomatis atau ambang review |
| TBD-03 | Kewajiban boarding pada fase pulang |
| TBD-04 | Beberapa User/kelompok dengan jadwal berbeda |
| TBD-05 | Konfirmasi sah User/tamu tanpa akun |
| TBD-06 | Detail otorisasi request dan keterlibatan GA |
| TBD-07 | Threshold selisih untuk review |
| TBD-08 | Fallback User/GPS/sinyal tidak tersedia |
| TBD-09 | Event/lokasi yang wajib geofence |
| TBD-10 | Formula lembur, istirahat, pembulatan, hari libur |
| TBD-11 | Atribusi lintas hari/akhir bulan |
| TBD-12 | Tugas tambahan sesudah drop terakhir |
| TBD-13 | Perubahan assignment saat hari berjalan |
| TBD-14 | Akun per orang, perwakilan, keluarga/rombongan |
| TBD-15 | Akhir sesi ketika drop tidak terjadi |
| TBD-16 | Klaim mulai sebelum standar tanpa request sebelumnya |

Demo dapat menunjukkan opsi PROPOSED yang jelas dan mudah diganti. Jangan membawa early window 20 menit, radius 100m, satu perwakilan, Security akhir AST, atau Clock OUT langsung dari prototype lama sebagai keputusan V4. Durasi/payroll final tidak dibuat ketika aturannya masih pending.

## 13. Urutan migrasi dan pelepasan

1. **Tahap 1 selesai:** simpan snapshot, inventaris, pembanding tes, dan peta ini. Tidak melakukan penghapusan prematur.
2. **Tahap 2:** tetapkan Design System minimalis berwarna, palet brand/aksen/status, tipografi, spacing, hierarki, dan contoh login/beranda dengan kedua skill. Warna/font belum dipilih final oleh laporan audit ini.
3. **Tahap 3:** siapkan schema/seed/persistence V4 terpisah, session multirole, shared mock, shell/login/navigation dan komponen baru. Ekstrak helper murni yang benar-benar dipakai. Pasang state loading/empty/error.
4. **Tahap 4:** pindahkan seluruh portal Driver ke kontrak V4; hilangkan jalur legacy dari Home, Account, History, router, navigasi, dan panel demo yang sudah diganti.
5. **Tahap 5:** hubungkan akun/portal User pada assignment dan event yang sama, dengan guard fase/duplikasi/hak data.
6. **Tahap 6:** hubungkan review/master/rekap GA/IT; gunakan template dashboard pengguna. Jika template belum tersedia, kontrol simulasi review harus memakai model data yang sama.
7. Setelah tidak ada pemanggil aktif, lepaskan halaman dan komponen Trip/Business Trip/fleet/QR. Periksa impor dan type graph sebelum melepas reducer, mock, types, dan compatibility replay-nya. Cakupan tes lama dipindahkan mengikuti perilaku pengganti, bukan dihapus untuk menghindari kegagalan.
8. **Tahap 7:** uji skenario A–J dan AC-01–40, audit visual kedua skill, bersihkan sisa legacy, siapkan reset/preset demo dan alur presentasi.

Urutan pemeriksaan desain yang relevan: `$impeccable shape` untuk keputusan layar, `$impeccable colorize` untuk palet, `$impeccable adapt` untuk viewport/safe area, `$impeccable harden` untuk state/exception, `$impeccable audit` setelah implementasi, lalu `$impeccable polish` pada hasil akhir. Seluruhnya tetap dipakai bersama guidance UI UX Pro Max dan konteks Vue/Tailwind project.

Gate sebelum menyatakan migrasi siap presentasi:

- Tidak ada route/menu/panel demo aktif yang kembali memakai Trip/Shift/Security wajib/fleet readiness.
- Waktu standar, aktual, dan diakui terpisah serta terlihat konsisten antarperan.
- Plat aktual sama di Driver, User, histori, dan review; default tidak berubah diam-diam.
- Pagi turun AST tidak menutup sesi; akhir AST/Mess dan aturan lain yang TBD ditampilkan jujur.
- Override tanggal tidak mengubah master/histori; adjustment mempertahankan evidence dan audit.
- Build/typecheck, tes perilaku V4 dan shell lulus; matriks viewport diuji pada 320/360/375/390/414/430/480px serta ukuran di antaranya, layar pendek/tinggi, landscape, keyboard, dan preview desktop.
- Touch target minimal 44×44 CSS px, input minimal 16px, safe area empat sisi, dan scrolling tidak tertutup navigasi bawah.
- Semua layar data mempunyai state loading/empty/error yang dapat didemokan.
- Perilaku Safari iOS/Android WebView yang belum diuji pada perangkat nyata disebutkan dengan jelas.

**Status akhir Tahap 1:** persiapan dan audit lengkap; siap melanjutkan Tahap 2 ketika diminta pengguna. Tampilan baru dan model V4 belum diimplementasikan pada tahap ini.
