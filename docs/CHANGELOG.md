# Change Log — Sentanu Jaya Web App

Catatan perubahan proyek. Waktu memakai SE Asia Standard Time (SEAST / UTC+07:00). File ini mencatat perubahan aplikasi, dokumentasi, dan verifikasi; audit perubahan data operasional user berada di `audit_logs`.

## 2026-12-15

### CI fix — audit archive and Price List Line E2E

- **Oleh:** Hermes Agent
- **Perubahan:** Test archive membaca `bytea` PostgreSQL yang dikembalikan PDO sebagai stream. E2E perubahan harga mengirim alasan wajib dan memverifikasi payload. Selector Master Data kini exact, memilih navigasi pertama, dan memfilter tabel sebelum cleanup. Posisi default Puffy desktop dipindah ke tepi kiri workspace agar tidak menutup aksi hapus tabel; tetap dapat digeser pengguna.
- **Alasan:** PostgreSQL CI mengembalikan LOB sebagai resource; validasi audit menolak perubahan harga tanpa alasan; tabel Master Data berpaginasi dan Puffy sebelumnya menutup aksi baris kanan-bawah.
- **Verifikasi:** `php artisan test --filter='ArchiveAuditLogsTest|PriceListLineAuditTest'` lulus: 2 tests, 15 assertions. `npm run lint && npm run build` lulus (warning lama tetap). Playwright Price List Line lulus: 1 test, 1.1m. `git diff --check` lulus.
- **Status:** Siap commit/push. Scheduler server tidak disentuh.

### CI fix — PostgreSQL archive payload

- **Oleh:** Hermes Agent
- **Perubahan:** Archive audit kini bind payload gzip sebagai PDO LOB agar PostgreSQL menyimpannya sebagai `bytea`, bukan parameter teks UTF-8. Test Price List membandingkan nilai numerik lintas SQLite/PostgreSQL tanpa memaksa representasi decimal driver.
- **Alasan:** CI PostgreSQL gagal pada byte gzip `0x8b`; PostgreSQL mengembalikan decimal `numeric` sebagai string terformat.
- **Verifikasi:** Reproduksi CI diperiksa dari job `PHP & PostgreSQL Tests` pada commit `422dea1`: 217 tests, 1561 assertions, 1 error archive dan 1 failure representasi decimal. Setelah patch lokal: PHP lint lulus; `ArchiveAuditLogsTest|PriceListLineAuditTest` lulus, 2 tests dan 15 assertions; `git diff --check` lulus. CI baru belum dipush.
- **Status:** Perbaikan lokal siap commit/push. Scheduler server tidak disentuh.

### Resume — Audit status dokumen stok

- **Oleh:** Hermes Agent
- **Perubahan:** Post/cancel Material Receipt dan Material Usage kini menolak request tanpa `reason`, meneruskan alasan ke audit atomik, dan menyimpan diff status minimum. UI penerimaan material sekarang meminta alasan sebelum post atau cancel.
- **Alasan:** Posting/cancel mengubah status dokumen dan dapat mengubah stok; alasan wajib untuk jejak audit sensitif.
- **Verifikasi:** PHP lint lulus. `InventoryMaterialApiTest` lulus: 10 tests, 87 assertions, termasuk request tanpa alasan tetap DRAFT dan audit post menyimpan alasan. Frontend lint/build lulus; warning lint/chunk lama tetap. `git diff --check` lulus sebelum pembaruan dokumentasi ini.
- **Status:** Selesai lokal. Scheduler server tidak disentuh. CI remote, PostgreSQL nyata, dan cakupan endpoint status lain tetap terbuka.

### 09:36 — Tasklist audit dan production readiness

- **Oleh:** Hermes Agent
- **Perubahan:** Menambah tasklist status terverifikasi di `docs/IMPLEMENTATION_PROGRESS.md`: kontrol audit yang selesai, verifikasi lokal, pekerjaan berikutnya, dan backlog produk yang tetap terbuka.
- **Alasan:** Memisahkan bukti selesai lokal dari pekerjaan production/CI/UAT yang belum memiliki bukti.
- **Verifikasi:** Status worktree dan HEAD diperiksa; `git diff --check` telah lulus pada worktree audit saat ini.
- **Status:** Dokumentasi diperbarui; tidak ada commit, push, deploy, atau perubahan data bisnis.

### Resume — Audit perubahan harga Price List Line

- **Oleh:** Hermes Agent
- **Perubahan:** `PriceListLineController` kini menolak perubahan `unit_price` tanpa `reason`, menjalankan perubahan harga dan insert audit dalam satu transaksi, serta menyimpan diff harga minimum. Form Price List Line menampilkan alasan wajib hanya saat harga berubah. Menambah test API `PriceListLineAuditTest`. Composer lokal dipasang, lalu setup Laravel Boost dijalankan sesuai `backend/AGENTS.md`; lockfile dan pedoman PHP 8.5 tersinkron.
- **Alasan:** Harga adalah aksi sensitif; perubahan harus bisa dijelaskan, atomik, dan ditelusuri tanpa membuat audit untuk edit non-harga.
- **Verifikasi:** `php artisan test --filter=PriceListLineAuditTest` lulus: 1 test, 6 assertions. Regression audit lulus: 16 tests, 153 assertions. `npm run lint` dan `npm run build` lulus; warning lint/chunk lama tetap. `git diff --check` lulus.
- **Status:** Selesai lokal. Reason wajib status dokumen lain, audit master-data lain, PostgreSQL trigger proof, scheduler server, dan CI remote masih tersisa.

## 2026-12-13

### 23:35 — Local development pause handoff

- **Oleh:** Hermes Agent
- **Perubahan:** Menghentikan listener Vite `127.0.0.1:5173` dan Laravel `127.0.0.1:8000`; menambah `docs/LOCAL_PAUSE_HANDOFF_2026-12-13.md` dan indeks dokumen.
- **Alasan:** User meminta aplikasi lokal dihentikan dan status kerja tersimpan untuk dilanjutkan kemudian.
- **Verifikasi:** `taskkill` berhasil menghentikan PID listener `23472` dan `19128`; pemeriksaan port pasca-stop tidak menemukan listener pada port 5173 atau 8000.
- **Status:** Paused. Perubahan audit masih uncommitted; tidak ada commit, push, merge, deploy, atau perubahan folder backup.

### 23:25 — Append-only audit hardening

- **Oleh:** Hermes Agent
- **Perubahan:** Menambah redaksi rekursif snapshot audit untuk key rahasia; audit create/update/deactivate akun; alasan wajib saat role berubah; migration trigger append-only PostgreSQL. Command archive kini mengaktifkan flag transaksi lokal hanya sesudah payload archive tersimpan.
- **Alasan:** Mencegah credential/hash/token masuk audit, memberi jejak perubahan hak akses, dan menolak mutasi langsung audit di PostgreSQL tanpa mengganggu archive atomik.
- **Verifikasi:** PHP lint lulus. `SecurityAndTaxEngineTest`, `UserManagementSecurityTest`, dan `ArchiveAuditLogsTest` lulus: 16 tests, 153 assertions. Frontend lint/build lulus; warning lama tetap. PostgreSQL trigger belum dapat dieksekusi lokal karena test DB SQLite.
- **Status:** Selesai lokal. Reason wajib untuk harga serta status dokumen lain belum ditambahkan; perlu fase endpoint/UI per modul dan PostgreSQL CI final.

### 23:05 — Physical audit archive

- **Oleh:** Hermes Agent
- **Perubahan:** Menambah tabel `audit_log_archives`, command `audit:archive`, dan schedule bulanan. Batch data lebih dari satu tahun dikompresi gzip, diberi checksum SHA-256, lalu source dihapus dalam transaksi database yang sama.
- **Alasan:** Menjaga audit online maksimal satu tahun tanpa kehilangan riwayat lama dan tanpa package baru.
- **Verifikasi:** `ArchiveAuditLogsTest` lulus: 1 test, 9 assertions. `php artisan schedule:list` menampilkan `audit:archive --execute` setiap tanggal 1 pukul 00:00. PHP lint lulus.
- **Status:** Selesai lokal. Scheduler server perlu menjalankan `php artisan schedule:run` tiap menit agar job bulanan aktif.

### 22:25 — Audit history filtered export

- **Oleh:** Hermes Agent
- **Perubahan:** Menambah API riwayat audit Owner-only, filter waktu/aksi/modul/pencarian, export CSV hasil filter, serta cetak browser ke PDF dari hasil filter yang sama.
- **Alasan:** CSV perlu untuk analisis/bukti operasional; print-to-PDF cukup untuk dokumen tanpa menambah package PDF server. Retensi online ditetapkan 1 tahun per tahun kalender.
- **Verifikasi:** `php artisan test --filter=AuditLogApiTest` lulus: 2 tests, 9 assertions. Route API terdaftar.
- **Status:** Selesai lokal. Admin branch-scope dan arsip UI/restore data lebih dari satu tahun belum tersedia.

### 22:00 — Customer Return local database repair

- **Oleh:** Hermes Agent
- **Perubahan:** Menjalankan migration existing `2026_11_16_000002_create_customer_returns_tables` pada `backend/database/database.sqlite`; memperbarui keputusan Owner dalam PRD audit log.
- **Alasan:** Halaman Retur Customer gagal karena tabel `customer_returns` belum dibuat di database SQLite lokal.
- **Verifikasi:** `php artisan test --filter=CustomerReturnApiTest` lulus: 2 tests, 13 assertions. `Schema::hasTable` mengonfirmasi `customer_returns` dan `customer_return_lines` tersedia; count query menghasilkan `0` tanpa error.
- **Status:** Selesai lokal. Migration lain yang pending sengaja tidak dijalankan karena di luar error ini.

### 21:48 — PRD audit log

- **Oleh:** Hermes Agent
- **Perubahan:** Menambah `docs/PRD_AUDIT_LOG_HISTORY.md` dan indeks dokumen.
- **Alasan:** Menetapkan kebutuhan, batas scope, keamanan, retensi, dampak DB, dan acceptance criteria sebelum implementasi riwayat perubahan aplikasi.
- **Verifikasi:** `git diff --check` lulus.
- **Status:** Draft menunggu keputusan Owner pada retensi, branch scope Admin, export, alasan wajib, dan visibilitas Staff.

### Sebelumnya — Material Receipt display

- **Oleh:** Hermes Agent
- **Perubahan:** Format quantity non-harga tanpa nol pecahan tidak bermakna; tanggal transaksi ditampilkan lokal pada Material Receipt dan stock movement.
- **Alasan:** `15.000` terbaca ambigu sebagai lima belas ribu, bukan 15 LTR; tanggal ISO mentah sulit dibaca user.
- **Verifikasi:** `npm run lint`, `npm run build`, dan `git diff --check` lulus. Lint/build memiliki warning lama di luar scope.
- **Status:** Perubahan frontend belum di-commit; menunggu UAT lokal.
