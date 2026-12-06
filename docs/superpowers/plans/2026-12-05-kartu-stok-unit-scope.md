# Kartu Stok Unit Scope Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Batasi akses baca dan tulis `/kartu_stok` ke unit yang menjadi hak akun login.

**Architecture:** Satu resolver scope di controller (`Kartu_Stok`) memakai ulang `FinanceScopeService` — role lintas (0, 1, 2, 34) semua unit, SPV (40) unit binaan `spv_units`, selainnya unit akun. Daftar ID unit yang sudah divalidasi dilewatkan ke model untuk ringkasan, `dt`, dan export; endpoint tulis memakai daftar yang sama untuk menolak `id_unit` di luar scope. View hanya merender unit dalam scope.

**Tech Stack:** CodeIgniter 4.4.8, PHP, MySQLi, DataTables server-side, PHPUnit 9 (`phpunit.xml` → `erp_test`).

**Spec:** `docs/superpowers/specs/2026-12-05-kartu-stok-unit-scope-design.md`

## Global Constraints

- Jangan `git commit` sebelum user memerintahkan secara eksplisit (`AGENTS.md` D).
- Test wajib memakai database `erp_test` dari `phpunit.xml`; jangan pernah `erp_local`/produksi.
- Endpoint tulis tetap memakai filter `['auth', 'csrf']` dan token CSRF yang ada.
- Jangan ubah schema, data historis, nilai HPP/harga/status tersimpan, atau aturan `bolehKelolaProdukUnit`.
- Jangan percaya `unit`/`id_unit` dari GET/POST; validasi terhadap scope di server.
- Akun tidak ditemukan di tabel `akun` **tidak** boleh jadi role Finance; kunci ke `session('ID_UNIT')`.
- Ikuti gaya penamaan file setempat; jalankan `php -l` pada setiap file PHP yang diubah.

## Review Focus

- `unit` dari request di luar scope → `dt`/export mengabaikannya, bukan menampilkan unit itu. Test: `testCabangMengabaikanUnitRequestLain` dan `testSpvUnitLuarBinaanDitolak` (Task 1).
- SPV tanpa baris `spv_units` → fallback unit akun, bukan semua unit. Test: `testSpvTanpaBinaanFallbackKeUnitAkun` (Task 1).
- Akun yatim (baris `akun` tidak ada) → `FinanceScopeService` memberi role 0; tidak boleh mewarisi "semua unit". Test: `testAkunYatimTidakDianggapFinance` (Task 1).
- `id_unit` di luar scope pada endpoint tulis → 403 **sebelum** `existsPair`/`getPair` dan sebelum ada penulisan. Test: `testTulisKeUnitLuarScopeDitolak` (Task 3).
- Role lintas tetap membaca/menulis semua unit dan ringkasan konsolidasi tidak menyempit. Test: `testRoleLintasBisaSemuaUnit` (Task 1) dan `testRootBisaTulisUnitManaPun` (Task 3).

---

### Task 1: Resolver scope dan jalur baca (index, ringkasan, DataTables)

**Files:**
- Modify: `app/Controllers/Kartu_Stok.php` (tambah helper scope; `index()`, `dt()`)
- Modify: `app/Models/ModelKartuStok.php` (tanda tangan method + `whereIn`)
- Create: `tests/KartuStokUnitScopeTest.php`

**Interfaces:**
- Consumes: `App\Services\Finance\FinanceScopeService::scopeInfo()`, `::inputRoles()`, `::allowedUnitIds()`; `ModelUnit`.
- Produces:
  - `Kartu_Stok::scopeUnitIds(): array` — ID unit dalam scope (semua unit untuk role lintas; unit akun/binaan untuk yang terbatas; `[]` bila tidak ada).
  - `Kartu_Stok::isLintasUnit(): bool`.
  - `Kartu_Stok::resolveScopeUnitIds($requestUnit): array` — `[$id]` bila request valid, `[]` bila lintas tanpa request valid, seluruh scope bila terbatas tanpa request valid.
  - Model: `getSummaryKartuStok(array $unitIds = [])`, `countKartuStokAll(array $unitIds = [])`, `countKartuStokDT(..., array $unitIds = [])`, `getKartuStokDT(..., array $unitIds = [])` — argumen baru di urutan terakhir; `$unitIds` kosong = tanpa filter unit.

- [ ] **Step 1: Buat fixture test yang gagal**

Buat `tests/KartuStokUnitScopeTest.php` mengikuti `tests/KartuStokHargaJualTest.php` (`CIUnitTestCase` + `FeatureTestTrait`, prefix DB dikosongkan, tabel dibuat/dijatuhkan di `setUp`/`tearDown`). Tambahkan `unit` (1, 2, 50), `akun` dengan `ID_AKUN` 43 = role 35/unit 1, 44 = role 40/unit 1, 45 = role 1/unit 50, `spv_units` (`spv_id`, `unit_id`) berisi 44→1 dan 44→2, `barang`/`kategori`/`stok_barang` dua baris (unit 1 dan 2). Helper `withAkun(int $idAkun, int $jabatan, int $unit)` mengisi session.

Tulis test (belum ada implementasi scope, jadi semua harus GAGAL):
- `testCabangMengabaikanUnitRequestLain`: session 43; GET `kartu_stok/dt?unit=2`; assertion `recordsTotal === 1`, `recordsFiltered === 1`, semua `data[*].id_unit === 1`.
- `testSpvMelihatUnitBinaan`: session 44; GET `kartu_stok/dt?unit=2`; assertion ada baris unit 2; GET `?unit=50`; assertion hanya unit 1 dan 2, tidak ada 50.
- `testSpvTanpaBinaanFallbackKeUnitAkun`: hapus baris `spv_units` untuk 44; session 44; GET `dt`; assertion hanya unit 1.
- `testRoleLintasBisaSemuaUnit`: session 45; GET `dt?unit=2`; assertion `recordsTotal === 2`, semua baris unit 2.
- `testAkunYatimTidakDianggapFinance`: session ID_AKUN 999 (tidak ada baris), `ID_UNIT=1`, `ID_JABATAN=0`; GET `dt?unit=2`; assertion hanya unit 1.

- [ ] **Step 2: Jalankan test untuk memastikan gagal**

Run: `docker exec -w /app erp-iclear-erp-app-1 vendor/bin/phpunit -c phpunit.xml tests/KartuStokUnitScopeTest.php`
Expected: FAIL (semua unit masih tampil; `recordsTotal === 2`).

- [ ] **Step 3: Implementasi resolver dan scope baca**

Di `Kartu_Stok.php`, tambah `use App\Services\Finance\FinanceScopeService;`, tiga helper di atas, dan `scopeUnitIds()` dengan guard `scopeInfo()['me'] === null → [$unitSesi]`. Di `index()`: `$unit` = unit hasil `whereIn('idunit', ids)` untuk terbatas / `findAll()` untuk lintas; kirim `semua_unit` dan `unit_terpilih`; ringkasan = `getSummaryKartuStok($lintas ? [] : $scopeIds)`. Di `dt()`: `$unitIds = $this->resolveScopeUnitIds($unit)` lalu teruskan ke model dengan `$unit = ''` supaya tidak ada filter ganda. Di `ModelKartuStok.php`, tambahkan argumen `$unitIds` di tanda tangan dan `if ($unitIds !== []) $builder->whereIn('stok_barang.id_unit', $unitIds);` di `applyKartuStokFilters`, serta overload ke `countKartuStokAll`, `countKartuStokDT`, `getKartuStokDT`. `getSummaryKartuStok` memakai `whereIn` yang sama.

- [ ] **Step 4: Jalankan test untuk memastikan lulus**

Run: perintah Step 2.
Expected: OK (5 tests).

- [ ] **Step 5: Verifikasi file**

Run: `php -l app/Controllers/Kartu_Stok.php && php -l app/Models/ModelKartuStok.php && php -l tests/KartuStokUnitScopeTest.php && git diff --check`

---

### Task 2: Export dan dropdown view mengikuti scope

**Files:**
- Modify: `app/Controllers/Kartu_Stok.php` (`export()`)
- Modify: `app/Models/ModelKartuStok.php` (`exportfilter()`)
- Modify: `app/Views/stok/kartu_stok.php` (opsi dropdown, `selected`)
- Modify: `tests/KartuStokUnitScopeTest.php`

**Interfaces:**
- Consumes: `Kartu_Stok::resolveScopeUnitIds()` dari Task 1.
- Produces: `ModelKartuStok::exportfilter(..., array $unitIds = [])` — filter `whereIn` bila array tidak kosong; view menerima `$semua_unit` (bool) dan `$unit_terpilih` (int|string).

- [ ] **Step 1: Tulis test yang gagal**

Tambahkan:
- `testExportCabangHanyaUnitSendiri`: panggil `(new ModelKartuStok())->exportfilter('', null, null, null, [1])`; assertion semua `id_unit === 1` dan count 1.
- `testDropdownCabangTanpaSemuaUnit`: session 43; GET `kartu_stok`; assertion tidak melihat `value="">Semua unit` dan tidak melihat `value="2"`, melihat `value="1"`.
- `testDropdownLintasMemilikiSemuaUnit`: session 45; GET `kartu_stok`; assertion melihat `Semua unit`, `value="1"`, dan `value="2"`.

- [ ] **Step 2: Jalankan test untuk memastikan gagal**

Run: perintah Task 1 Step 2. Expected: FAIL (`exportfilter` belum menerima argumen kelima; view masih menampilkan semua unit).

- [ ] **Step 3: Implementasi export dan view**

`export()`: `resolveScopeUnitIds($unit)` → `exportfilter('' , $statusPpn, $kategori, $stokAkhir, $unitIds)`; label nama file memakai unit efektif bila ada, jika tidak memakai `scope`. `exportfilter()`: argumen kelima `array $unitIds = []`, `whereIn` bila tidak kosong. View: bungkus opsi "Semua unit" dengan `if (!empty($semua_unit))`, ganti perbandingan `selected` dari `session('ID_UNIT')` ke `$unit_terpilih`, dan set hidden `expUnit` mengikuti nilai `unitFilter` seperti sebelumnya.

- [ ] **Step 4: Jalankan test untuk memastikan lulus**

Run: perintah Task 1 Step 2. Expected: OK (8 tests).

- [ ] **Step 5: Verifikasi file**

Run: `php -l app/Controllers/Kartu_Stok.php && php -l app/Models/ModelKartuStok.php && php -l app/Views/stok/kartu_stok.php && git diff --check`

---

### Task 3: Otorisasi unit pada endpoint tulis dan perbaikan fixture lama

**Files:**
- Modify: `app/Controllers/Kartu_Stok.php` (`updateHpp`, `updateHargaJual`, `updateStatus`)
- Modify: `tests/KartuStokHargaJualTest.php` (fixture akun + ekspektasi unit lain)
- Modify: `tests/KartuStokUnitScopeTest.php`
- Modify: `docs/prd/modul/PRD_MODUL_03_Pembelian_Persediaan.md` (aturan baru)

**Interfaces:**
- Consumes: `Kartu_Stok::scopeUnitIds()` dari Task 1.
- Produces: tiga endpoint mengembalikan 403 dengan payload `{status: error, message: ...}` untuk `id_unit` di luar scope, sebelum validasi pasangan produk/unit dan sebelum penulisan.

- [ ] **Step 1: Tulis test yang gagal**

Tambahkan di `KartuStokUnitScopeTest.php`:
- `testTulisKeUnitLuarScopeDitolak`: session 43; POST `kartu_stok/hpp`, `kartu_stok/harga-jual`, `kartu_stok/status` dengan `id_unit=2`; assertion 403 untuk ketiganya dan tabel `hpp_unit`/`harga_jual_unit`/`barang_unit` tidak berubah.
- `testTulisUnitSendiriDiperbolehkan`: session 43; POST `kartu_stok/hpp` `id_unit=1`; assertion 200 dan baris `hpp_unit` unit 1 ada.
- `testSpvBisaTulisUnitBinaan`: session 44; POST `kartu_stok/hpp` `id_unit=2`; assertion 200.
- `testRootBisaTulisUnitManaPun`: session 45; POST `kartu_stok/hpp` `id_unit=2`; assertion 200.

Perbaiki `tests/KartuStokHargaJualTest.php`: di `setUp()` sisipkan baris `akun` untuk `ID_AKUN` 43 (role 35, unit 1) dan `ID_AKUN` 44 (role 1, unit 1); ubah helper `postHargaJual`/`postHpp` menerima `$idAkun`; ubah `testUnitLainTidakBerubah` memakai akun 44 (role 1) agar tetap menguji dua unit; ubah `testRoleLainDitolak` memakai akun dengan role 99 (baris akun nyata) supaya tidak jatuh ke fallback Finance.

- [ ] **Step 2: Jalankan test untuk memastikan gagal**

Run: `docker exec -w /app erp-iclear-erp-app-1 vendor/bin/phpunit -c phpunit.xml tests/KartuStokUnitScopeTest.php tests/KartuStokHargaJualTest.php` (jalankan dua perintah terpisah bila PHPUnit menolak dua file sekaligus). Expected: FAIL pada 4 test baru; test lama tetap hijau setelah fixture diperbaiki.

- [ ] **Step 3: Implementasi guard tulis**

Di ketiga method, setelah `bolehKelolaProdukUnit`, parse `$idunit` lalu `if (! in_array($idunit, $this->scopeUnitIds(), true))` → 403. Guard dipasang sebelum `existsPair()`/`getPair()`/`setManual()`/`setHarga()`/`setAktif()`. Pesan: `'Unit di luar scope akun Anda.'`

- [ ] **Step 4: Jalankan test untuk memastikan lulus**

Run: perintah Step 2. Expected: OK (semua test di kedua file).

- [ ] **Step 5: Perbarui PRD**

Tambah aturan baru di `docs/prd/modul/PRD_MODUL_03_Pembelian_Persediaan.md` setelah rule 22: scope unit Kartu Stok memakai `FinanceScopeService` — role 0/1/2/34 semua unit, SPV 40 unit binaan `spv_units`, selainnya unit akun; berlaku untuk dropdown, ringkasan, `dt`, export, dan penolakan 403 pada `id_unit` di luar scope di endpoint tulis. Tandai ✅ dengan bukti `Kartu_Stok`, `ModelKartuStok`, `KartuStokUnitScopeTest`.

- [ ] **Step 6: Verifikasi akhir**

Run:
```
php -l app/Controllers/Kartu_Stok.php
php -l app/Models/ModelKartuStok.php
php -l app/Views/stok/kartu_stok.php
php -l tests/KartuStokUnitScopeTest.php
php -l tests/KartuStokHargaJualTest.php
git diff --check
```
Lalu jalankan juga `tests/PembelianHppUnitTest.php` dan `tests/RiwayatPembelianServerSideTest.php` untuk memastikan tidak ada regresi scopeFinance.
