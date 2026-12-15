# PRD — Riwayat Perubahan & Audit Log

**Status:** Draft untuk persetujuan Owner
**Tanggal:** 13 Desember 2026
**Produk:** Sentanu Jaya ERP
**Ruang lingkup:** Riwayat perubahan data aplikasi. Bukan riwayat perubahan source code Git.

---

## 1. Latar belakang

Sentanu Jaya ERP sudah memiliki tabel `audit_logs` dan `SecurityAuditLogger`, tetapi pencatatan baru mencakup sebagian transaksi sensitif. Perubahan master data, pengelolaan pengguna, serta beberapa dokumen belum mempunyai riwayat yang lengkap dan mudah dibaca dari UI.

Akibatnya, Owner atau Admin sulit menjawab:

- siapa yang mengubah data;
- kapan perubahan dilakukan;
- data atau dokumen mana yang terdampak;
- nilai sebelum dan sesudah perubahan;
- alasan perubahan;
- apakah aksi berhasil atau ditolak.

## 2. Tujuan

Menyediakan audit trail aplikasi yang append-only, dapat dicari, dan dapat dibaca manusia untuk semua perubahan data bisnis yang relevan.

## 3. Sasaran keberhasilan

1. Owner dapat menelusuri perubahan sebuah dokumen atau master data tanpa membuka database.
2. Admin dapat menemukan aktivitas berdasarkan tanggal, pengguna, modul, aksi, atau nomor dokumen.
3. Perubahan nilai penting dapat dibandingkan sebelum dan sesudah perubahan.
4. Audit record tidak dapat dibuat, diubah, atau dihapus melalui UI.
5. Pencatatan audit tidak mengubah state transaksi bila pencatatan gagal; perubahan bisnis dan audit harus atomik pada aksi wajib audit.

## 4. Keputusan produk

| Keputusan | Pilihan |
|---|---|
| Penyimpanan | Perluas tabel `audit_logs` yang ada. Jangan buat tabel history duplikat. |
| Jenis log | Audit perubahan data, bukan application debug log dan bukan Git history. |
| Cakupan awal | CREATE, UPDATE, DELETE, SUBMIT, APPROVE, REJECT, POST, CANCEL, REVERSAL, EXPORT, LOGIN, LOGIN_FAILED, LOGOUT, PASSWORD_RESET, ROLE_CHANGE, dan perubahan konfigurasi. |
| Aktivitas yang tidak dicatat | GET/list/search, render UI, refresh halaman, dan request teknis rutin tanpa nilai audit. |
| Sifat data | Append-only dan read-only di UI. |
| Cakupan Admin | Admin hanya melihat audit log pada branch yang ditugaskan. |
| Alasan perubahan | Wajib untuk harga, stok, role/permission, status dokumen, dan perubahan lain yang ditandai sensitif; tidak wajib untuk edit administratif rutin. |
| Visibilitas Staff | Staff dapat melihat actor lain pada riwayat dokumen yang sama bila memiliki akses ke dokumen tersebut. |
| Bahasa UI | Indonesia dan Inggris mengikuti language setting aplikasi. |

## 5. Pengguna dan kebutuhan

| Peran | Kebutuhan |
|---|---|
| Owner | Melihat seluruh log, detail perubahan, dan aktivitas sensitif lintas modul. |
| Admin | Melihat log modul yang menjadi kewenangannya; tidak dapat edit/hapus log. |
| Staff operasional | Melihat riwayat dokumen sendiri bila diizinkan modul, tanpa nilai sensitif yang tidak berhak dilihat. |
| System | Mencatat aksi otomatis dengan actor `System` bila tidak ada user terautentikasi. |

## 6. Template satu entri audit

| Field tampilan | Sumber | Contoh |
|---|---|---|
| Waktu | `created_at` | 13 Des 2026, 21.10 WIB |
| Pengguna | relasi `actor_id` ke user | Galih / Admin |
| Modul | `entity_type` dipetakan ke label UI | Penerimaan Material |
| Dokumen/Data | nomor dokumen atau nama record | MR-20261213-TKCG |
| Aksi | `action` dipetakan ke label | Posting Penerimaan |
| Hasil | outcome aksi | Berhasil / Ditolak |
| Perubahan | diff `old_value` dan `new_value` | status: DRAFT → POSTED |
| Alasan | `reason` | Koreksi stok fisik |
| Konteks | IP, user agent, correlation/request ID | hanya detail Owner/Admin |

Contoh daftar:

| Waktu | Pengguna | Modul | Dokumen/Data | Aksi | Perubahan |
|---|---|---|---|---|---|
| 13 Des 2026, 21.10 WIB | Admin | Penerimaan Material | MR-20261213-TKCG | POST | status: DRAFT → POSTED |
| 13 Des 2026, 21.05 WIB | Admin | Master Material | CAT-HITAM | UPDATE | minimum_stock: 10 → 15 |

## 7. Kebutuhan fungsional

### FR-01 — Pencatatan otomatis

Setiap aksi dalam cakupan wajib menghasilkan satu audit entry setelah validasi bisnis sukses. Aksi yang ditolak karena validasi, permission, atau state machine juga dicatat untuk aksi sensitif, dengan outcome `DENIED` dan alasan aman bagi audit.

### FR-02 — Snapshot minimal

`old_value` dan `new_value` hanya berisi field yang berubah atau field yang diperlukan untuk merekonstruksi transisi status. Jangan salin seluruh record bila tidak perlu.

`SecurityAuditLogger` harus menyaring rekursif key rahasia sebelum serialisasi, tanpa bergantung pada tiap caller. Key yang mengandung `password`, `hash`, `token`, `session`, `credential`, `secret`, `authorization`, `cookie`, atau `api_key` diganti `[REDACTED]`; key lain tetap utuh. Test eksplisit harus menjaga kontrak ini.

### FR-02a — Alasan aksi sensitif

Aksi yang mengubah stok, harga, role/permission, atau status dokumen wajib membawa `reason` non-kosong dari request pengguna. Service menolak aksi sensitif tanpa alasan sebelum perubahan bisnis dijalankan. Saat ini mencakup post/cancel Material Receipt dan Material Usage, Stock Adjustment, perubahan role User, serta perubahan `unit_price` Price List Line; modul lain mengikuti saat endpoint/UI-nya diubah.

### FR-02b — Database append-only

Pada PostgreSQL, trigger `audit_logs` menolak `UPDATE` dan `DELETE`. Command archive diberi jalur transaksi terkontrol melalui flag koneksi lokal khusus archive; operasi aplikasi biasa tetap ditolak. SQLite tidak mendukung kontrak trigger PostgreSQL ini, sehingga test lokal memverifikasi logger dan test PostgreSQL CI memverifikasi migration.

### FR-03 — Nomor dokumen ramah baca

Halaman riwayat menampilkan nomor dokumen/nama record. UUID internal tetap tersedia di detail untuk penelusuran teknis, tidak menjadi label utama.

### FR-04 — Halaman Riwayat Perubahan

Buat halaman global `Riwayat Perubahan` dengan:

- tabel terurut waktu terbaru;
- pagination server-side;
- filter rentang tanggal, pengguna, modul, aksi, outcome, dan nomor dokumen/teks;
- panel detail untuk diff sebelum/sesudah;
- tautan ke dokumen asal bila user memiliki izin;
- empty state dan error state;
- tanpa tombol edit/hapus.

### FR-05 — Riwayat pada detail dokumen

Dokumen transaksi utama menampilkan tab atau panel `Riwayat` yang difilter dengan `entity_type` dan `entity_id` dokumen saat ini.

Tahap awal prioritas: Material Receipt, Material Usage, Stock Adjustment, Goods Receipt, Delivery Order, Acceptance, Invoice, Payment, Customer Return, Customer PO, dan Work Order bila modul tersedia.

### FR-06 — Cakupan master data

Catat create/update/deactivate/reactivate/delete untuk: material, UOM, gudang, supplier, customer, customer item, price list, pengguna, role, permission, cabang, dan company settings.

### FR-07 — Otorisasi

- Owner: akses semua log dan detail audit.
- Admin: akses sesuai permission `audit_logs.view`, branch scope, dan tanpa kemampuan edit/hapus.
- Staff: tidak mendapat halaman global secara default, tetapi dapat melihat actor lain dalam riwayat dokumen yang sama bila memiliki izin melihat dokumen tersebut.
- Detail `old_value`/`new_value` harus memakai masking yang sama dengan data sumber, terutama harga, margin, dan data pengguna.

### FR-08 — Integritas

Untuk aksi wajib audit, perubahan data bisnis dan insert audit dijalankan dalam `DB::transaction()`. Jika insert audit gagal, transaksi bisnis ikut rollback.

Database production PostgreSQL harus menolak `UPDATE` dan `DELETE` terhadap `audit_logs` untuk role aplikasi. SQLite lokal dapat memverifikasi perilaku aplikasi, tetapi bukan pengganti enforcement PostgreSQL.

## 8. Kontrak data

Gunakan kolom yang sudah tersedia:

```text
id, actor_id, action, entity_type, entity_id,
old_value, new_value, reason, ip_address, user_agent, created_at
```

Tambahan schema hanya dipertimbangkan bila hasil audit menunjukkan kebutuhan nyata:

| Kolom calon | Tujuan | Keputusan awal |
|---|---|---|
| `outcome` | SUCCESS / DENIED / FAILED | Tambahkan bila log penolakan mulai diimplementasikan. |
| `request_id` | Menghubungkan beberapa log dalam satu request | Tambahkan bila ada transaksi lintas dokumen sulit ditelusuri. |
| `company_id`, `branch_id` | Filter aman dan cepat | Tambahkan bila query branch scope tidak dapat dipenuhi dari entity/document. |

Tambahan schema archive yang disetujui:

| Tabel | Tujuan | Kontrak |
|---|---|---|
| `audit_log_archives` | Menyimpan batch audit lebih dari satu tahun di DB yang sama, terkompresi dan terverifikasi | payload JSON gzip, jumlah entry, checksum SHA-256, timestamp arsip; tidak tersedia di UI online |

Job `audit:archive --execute` memindahkan batch audit lebih lama dari satu tahun dalam satu transaksi DB. Mode tanpa `--execute` hanya preview; schedule bulanan menjalankan mode eksekusi. Data tidak dihapus tanpa salinan archive terverifikasi.

Tidak ada app dependency baru pada fase PRD.

## 9. Non-functional requirements

| Area | Target |
|---|---|
| Kinerja daftar | halaman pertama ≤ 2 detik pada 100.000 audit entry dengan index dan pagination |
| Kinerja insert | tambahan audit tidak menambah lebih dari 100 ms pada aksi normal, diukur di environment uji |
| Penyimpanan | snapshot field-only; tidak log request/response penuh |
| Retensi online | 1 tahun berjalan per tahun kalender; data lebih lama keluar dari query online default dan masuk arsip terkontrol |
| Retensi pajak/dokumen | mengikuti kebijakan retensi dokumen perusahaan; target desain 10 tahun bila diwajibkan |
| Akses | UI read-only; seluruh akses memakai authentication, permission, dan branch scope |
| Data sensitif | tidak ada secret, password, token, atau password hash di audit snapshot |

### Dampak ukuran database

Ukuran bertambah linear dengan jumlah perubahan, bukan jumlah halaman dibuka. Estimasi awal 1–3 KB per entry termasuk payload JSON dan index:

| Volume | Estimasi tahunan |
|---|---|
| 100 perubahan/hari | sekitar 36–110 MB/tahun |
| 1.000 perubahan/hari | sekitar 0,36–1,1 GB/tahun |

Untuk volume Sentanu saat ini, dampak awal kecil. Mitigasi wajib: index, pagination, retensi, dan archive job setelah kebutuhan retensi disetujui.

## 10. Batasan dan non-goals

Tidak termasuk fase pertama:

- menggantikan Git commit history atau GitHub audit trail;
- merekam setiap view/read/search;
- full database statement logging atau pgAudit;
- external SIEM/log server;
- export seluruh audit log tanpa policy akses dan masking;
- CSV untuk analisis dan bukti operasional hanya memuat hasil filter aktif;
- PDF memakai dialog cetak browser dari hasil filter aktif, tanpa dependency generator PDF server;
- mengubah data historis yang sudah tercatat.

## 11. Acceptance criteria

### AC-01 — Update master data

**Diberikan** Admin mengubah `minimum_stock` Material dari 10 menjadi 15
**Ketika** simpan berhasil
**Maka** satu audit entry `UPDATE` tercatat dengan actor, waktu, entity, `old_value.minimum_stock = 10`, dan `new_value.minimum_stock = 15`.

### AC-02 — Posting transaksi

**Diberikan** Material Receipt berstatus DRAFT
**Ketika** user berwenang mem-posting receipt
**Maka** status berubah ke POSTED dan audit entry `POST_MATERIAL_RECEIPT` tercatat dalam transaksi database yang sama.

### AC-03 — Akses riwayat

**Diberikan** Owner membuka Riwayat Perubahan
**Ketika** memfilter nomor receipt `MR-20261213-TKCG`
**Maka** hanya audit entry terkait receipt tersebut ditampilkan dengan waktu, pengguna, aksi, perubahan, dan alasan.

### AC-04 — Immutability UI

**Diberikan** Owner atau Admin melihat audit entry
**Ketika** membuka detail audit
**Maka** tidak ada aksi edit atau hapus.

### AC-05 — Data rahasia

**Diberikan** perubahan User atau autentikasi dicatat
**Ketika** Owner melihat detail audit
**Maka** password, password hash, token, dan credential tidak muncul pada snapshot.

### AC-06 — Batas akses

**Diberikan** user tanpa permission `audit_logs.view`
**Ketika** memanggil endpoint atau membuka route riwayat
**Maka** sistem menolak akses.

### AC-07 — Kinerja

**Diberikan** 100.000 audit entry pada environment uji
**Ketika** Owner membuka halaman pertama dengan filter dasar
**Maka** API memberi respons paginated dan UI selesai tampil dalam target non-functional requirement.

## 12. Tahapan implementasi usulan

1. Audit gap semua controller/service terhadap aksi wajib audit.
2. Definisikan action enum, naming, payload masking, dan policy authorization.
3. Tambah coverage audit untuk Material dan Master Data sebagai pilot.
4. Buat endpoint read-only dengan filter, pagination, dan branch scope.
5. Buat halaman global Riwayat Perubahan serta panel riwayat per dokumen pilot.
6. Tambah coverage modul transaksi lain secara bertahap.
7. Tambah PostgreSQL grants/trigger append-only sebelum production deployment.
8. Uji feature, authorization, masking, atomicity, pagination, dan PostgreSQL immutability.
9. Dokumentasikan retention/archive policy, lalu jalankan UAT Owner.

## 13. Risiko dan mitigasi

| Risiko | Mitigasi |
|---|---|
| DB membesar cepat | log perubahan penting saja, diff field-only, index, pagination, retention dan archive. |
| Payload membocorkan data sensitif | central masking allowlist/denylist dan test eksplisit. |
| Developer lupa menulis audit | central helper/event pattern, audit gap checklist, feature test per aksi. |
| Audit terpisah dari perubahan bisnis | insert audit berada dalam transaction yang sama. |
| Log sulit dipakai | label modul/aksi manusiawi, nomor dokumen, filter, dan deep link. |
| SQLite lokal tidak menegakkan immutability DB | test aplikasi lokal + test PostgreSQL di CI/production-preflight. |

## 14. Keputusan Owner dan pertanyaan tersisa

| Topik | Keputusan |
|---|---|
| Scope Admin | Hanya branch yang ditugaskan. |
| Alasan perubahan | Wajib untuk harga, stok, role/permission, status dokumen, dan perubahan sensitif lain. |
| Visibilitas Staff | Boleh melihat actor lain pada dokumen sama, jika boleh melihat dokumennya. |

Masih membutuhkan keputusan:

1. Retensi online: diputuskan 1 tahun per tahun kalender; data lebih lama diarsipkan terkontrol.
2. Export fase pertama: CSV berisi hasil filter aktif; PDF memakai cetak browser dari hasil filter aktif.

## 15. Referensi

- `docs/PRD.md` — AC-12 Audit trail.
- `docs/05_SECURITY.md` — audit append-only, masking, PostgreSQL trigger/grant.
- `docs/07_SECURITY_AND_TESTING_WORKFLOW.md` — audit wajib dan transaksi atomik.
- `docs/DATABASE_SCHEMA.md` — kontrak `audit_logs`.
- OWASP Logging Cheat Sheet — prinsip `when, where, who, what`, action, object, outcome, dan reason.
