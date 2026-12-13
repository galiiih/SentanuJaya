# Change Log — Sentanu Jaya Web App

Catatan perubahan proyek. Waktu memakai SE Asia Standard Time (SEAST / UTC+07:00). File ini mencatat perubahan aplikasi, dokumentasi, dan verifikasi; audit perubahan data operasional user berada di `audit_logs`.

## 2026-12-13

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
