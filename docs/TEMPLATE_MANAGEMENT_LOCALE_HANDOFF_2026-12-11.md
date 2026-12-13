# Template Management — Locale Handoff

Tanggal: 2026-12-11  
Branch: `feat/sidebar-collapse-navigation-new`  
Status: selesai dan siap uji manual lokal. Belum merge ke `main`. Tidak ada deployment.

## Tujuan

Memastikan Template Management dan GrapesJS Visual Editor mengikuti bahasa aplikasi Indonesia/English, tanpa mengubah API, data template tersimpan, permission, database, atau aturan bisnis.

## Perubahan

| Commit | Isi |
|---|---|
| `81b24bc` | E2E menerima label action `Visual Editor` dan `Editor Visual`. |
| `aa43beb` | `VisualEditorModal` memakai state `useLanguage()` untuk heading, bantuan, tombol, format notice, blok GrapesJS, dan placeholder blok. |

`VisualEditorModal` dihancurkan lalu dibuat ulang saat locale berubah. Ini diperlukan karena GrapesJS diinisialisasi secara imperatif; label blok tidak akan berubah tanpa inisialisasi ulang.

## Tidak Diubah

- Endpoint/API backend.
- Database, migration, seed production.
- Data HTML/GrapesJS yang sudah tersimpan.
- Role, permission, dan alur template.
- Branch `main`, deployment, atau folder backup user.

## Bukti Verifikasi

### Lokal

| Pemeriksaan | Hasil |
|---|---|
| `npm run lint` | PASS. Warning proyek lama saja. |
| `npm run build` | PASS. Warning bundle Vite >500 kB tetap ada. |
| SQLite `migrate:fresh --seed --force` | PASS. |
| `npx playwright test e2e/document-templates.spec.ts --reporter=list` | PASS, 3/3, sekitar 1.1 menit. |
| `git diff --check` | PASS. |

### GitHub Actions untuk `aa43beb`

| Workflow | Hasil |
|---|---|
| Sentanu Jaya CI #321 | PASS, 28 detik. |
| PHP & PostgreSQL Tests #960 | PASS, 55 detik. |
| Browser E2E #985 | PASS, 24 menit 41 detik. |

Browser E2E: https://github.com/galiiih/SentanuJaya/actions/runs/48799324504

## Cara Uji Manual Lokal

1. Dari root proyek, jalankan backend pada terminal pertama:

   ```bash
   cd backend
   php artisan serve --port=8000
   ```

2. Jalankan frontend pada terminal kedua:

   ```bash
   cd frontend
   npm run dev
   ```

3. Buka URL Vite yang tampil di terminal, biasanya `http://localhost:5173`.
4. Login memakai akun development yang tersedia.
5. Pilih bahasa **ID**, buka **Template Dokumen**, lalu buat atau pilih template format **HTML**.
6. Klik **Editor Visual**. Periksa:
   - heading `Editor Visual Drag-and-Drop`;
   - tombol `Urungkan`, `Ulangi`, dan `Simpan Template Visual`;
   - blok GrapesJS `Tata Letak`, `Dasar`, `Bisnis` dan label Indonesia;
   - placeholder blok memakai Indonesia;
   - simpan menampilkan pesan sukses Indonesia.
7. Ganti bahasa ke **EN** tanpa menutup editor. Periksa editor dimuat ulang dan menampilkan:
   - heading `Visual Drag-and-Drop Editor`;
   - `Undo`, `Redo`, `Save Visual Template`;
   - blok `Layout`, `Basic`, `Business` dan placeholder English.
8. Coba template format selain HTML. Periksa format notice dan tombol close mengikuti bahasa aktif.
9. Simpan template, buka lagi, lalu pastikan konten/template tetap ada.

## Hasil Diharapkan

- Semua label editor mengikuti bahasa aktif.
- Tombol simpan bekerja dan template tersimpan.
- Ganti bahasa tidak menyebabkan layar putih, modal macet, atau konten template hilang.
- Template non-HTML tidak membuka GrapesJS dan menampilkan notice bahasa aktif.

## Batasan dan Lanjutan

- Audit locale seluruh aplikasi belum dikerjakan. Scope ini hanya Template Management dan Visual Editor.
- Warning lint React lama dan warning ukuran bundle Vite tidak dibenahi karena di luar scope locale.
- `pdo_pgsql` lokal belum tersedia; gate PostgreSQL divalidasi lewat GitHub Actions dan PASS.
- Setelah UAT lokal diterima, langkah berikutnya perlu keputusan eksplisit: audit halaman lain, buat PR/merge, atau deploy. Tidak ada tindakan otomatis.
