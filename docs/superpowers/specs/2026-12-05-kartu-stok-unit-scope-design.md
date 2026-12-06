# Design — Scope unit Kartu Stok (`/kartu_stok`)

**Tanggal:** 2026-12-05
**Issue:** #275
**Status:** disetujui (pendekatan dan desain)

## Intent

Membatasi akses baca dan tulis Kartu Stok ke unit yang benar-benar menjadi hak akun yang login. Tim cabang hanya unitnya sendiri; SPV hanya unit binaannya; Finance/Admin root/Direktur/Manager tetap melihat seluruh unit.

## Goals

- Dropdown unit, ringkasan, tabel DataTables, dan export mengikuti scope yang sama.
- Endpoint tulis (`kartu_stok/hpp`, `/harga-jual`, `/status`) menolak `id_unit` di luar scope dengan 403.
- Satu sumber aturan peran, bukan daftar hardcode baru.

## Non-goals

- Tidak mengubah schema, data historis, nilai HPP/harga/status yang sudah tersimpan, atau alur transaksi modul lain.
- Tidak menambah role, menu, atau service baru.
- Tidak mengubah aturan `bolehKelolaProdukUnit` (0, 1, 34, 35, 41, 47) — itu mengatur **boleh tidaknya mengubah**, desain ini mengatur **unit mana yang boleh diubah**.

## Constraints

- `AuthFilter` hanya autentikasi; otorisasi harus diverifikasi server-side (guardrail `AGENTS.md`).
- Endpoint tulis memakai `['auth', 'csrf']` — dipertahankan.
- Parameter `unit` dari GET/POST tidak dipercaya.
- `unit-scope.md`: jangan hardcode ID unit; role lintas unit bersifat konsolidasi dan tidak boleh disaring ke unit operasional tanpa instruksi.
- `FinanceScopeService::allowedUnitIds()` sudah dipakai riwayat pembelian dan menjadi bukti aturan peran yang ada.

## Approaches

1. **Pakai ulang `FinanceScopeService` (dipilih).** Role lintas = `[0, 1, 2, 34]` → semua unit; SPV (40) → `spv_units`, fallback unit akun; selainnya → unit akun. Kelebihan: konsisten dengan riwayat pembelian/Finance, tanpa duplikasi konstanta. Kekurangan: Direktur (2) otomatis ikut "semua unit" (disetujui user lewat konfirmasi pendekatan).
2. **Service scope khusus Kartu Stok.** Bisa merinci aturan sendiri, tapi menduplikasi daftar peran dan berisiko drift dengan modul lain. Ditolak.
3. **Sembunyikan opsi di view saja.** Tidak menutup kebocoran lewat ringkasan, export, dan POST `id_unit`. Ditolak karena gagal pada otorisasi server-side.

## Desain

### Resolusi scope (controller `Kartu_Stok`)

- `scopeUnitIds(): array` → `(new FinanceScopeService())->allowedUnitIds()`.
- `isLintasUnit(): bool` → hanya bila `scopeInfo()['me'] !== null` **dan** role masuk `FinanceScopeService::inputRoles()` (`[0, 1, 2, 34]`). `FinanceScopeService` memberi `myRole = 0` saat akun tidak ditemukan; tanpa guard ini akun yatim akan dianggap Finance dan melihat semua unit. Akun yatim dikunci ke `session('ID_UNIT')`.
- `resolveScopeUnitIds($requestUnit): array`:
  - unit diminta valid dan termasuk scope → `[$id]`;
  - tidak valid/kosong dan role lintas → `[]` (artinya tanpa filter unit);
  - tidak valid/kosong dan role terbatas → seluruh `scopeUnitIds()` (satu unit untuk tim cabang, beberapa unit untuk SPV).

`[]` adalah penanda "tanpa pembatasan tambahan", bukan "semua unit yang tidak dikenal".

### Alur baca

- `index()`: kirim `$unit` berisi unit yang diizinkan (`ModelUnit::whereIn`), `$semuaUnit = isLintasUnit()`, dan `$unitTerpilih` (unit valid dari request, atau unit akun/first allowed untuk role terbatas; kosong untuk role lintas agar opsi "Semua unit" yang aktif).
- `getSummaryKartuStok(array $unitIds = [])`: tambah `whereIn('stok_barang.id_unit', $ids)` bila array tidak kosong. Controller mengirim `[]` untuk role lintas (ringkasan konsolidasi tidak berubah).
- `dt()`: hitung `$effective = resolveScopeUnitIds($unit)`; teruskan ke `countKartuStokAll($effective)`, `countKartuStokDT(..., $effective)`, `getKartuStokDT(..., $effective)`. Model menerapkan `whereIn` di `applyKartuStokFilters` bila array tidak kosong; filter `unit` eksplisit tetap menang bila sudah tervalidasi.
- `export()`: pakai `resolveScopeUnitIds()` yang sama untuk POST `unit`; `exportfilter(..., array $unitIds = [])` menerapkan `whereIn` bila tidak kosong. Nama file mengikuti unit efektif/scope.

### Alur tulis

`updateHpp()`, `updateHargaJual()`, `updateStatus()`: setelah pemeriksaan `bolehKelolaProdukUnit`, tambahkan `if (!in_array($idunit, scopeUnitIds(), true)) return 403`. Untuk role lintas, `scopeUnitIds()` berisi seluruh unit sehingga perilaku lama tetap ada; untuk SPV dan tim cabang, unit luar scope ditolak sebelum `existsPair`/`getPair` dan sebelum ada penulisan.

### View (`app/Views/stok/kartu_stok.php`)

- Opsi dropdown dibangun dari `$unit` yang sudah discoped.
- Opsi "Semua unit" hanya dirender bila `$semuaUnit` true.
- `selected` memakai `$unitTerpilih`, bukan `session('ID_UNIT')` mentah.
- JS `d.unit = $('#unitFilter').val()` dan hidden `expUnit` tidak berubah.

## Test

`tests/KartuStokUnitScopeTest.php` (baru), mengikuti pola `tests/KartuStokHargaJualTest.php`:

- akun cabang (35): dropdown/ringkasan/`dt`/export hanya unit akun; `unit` lain di request diabaikan; POST tulis ke unit lain → 403; ke unit sendiri → sukses.
- SPV (40) dengan baris `spv_units`: unit binaan tampil, unit luar binaan ditolak; tanpa mapping fallback ke unit akun.
- Finance/root/Manager/Direktur: semua unit tersedia, unit mana pun bisa dipilih dan ditulis.

Jalankan juga `KartuStokHargaJualTest`, `PembelianHppUnitTest`, dan `php -l` pada file yang diubah.

## Yang diserahkan ke implementer

Penamaan helper lokal mengikuti gaya `Kartu_Stok.php`. Tidak ada keputusan produk yang tersisa.
