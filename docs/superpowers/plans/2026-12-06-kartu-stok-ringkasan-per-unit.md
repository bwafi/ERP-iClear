# Ringkasan Kartu Stok per Unit — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Kartu ringkasan `/kartu_stok` menampilkan angka unit yang dipilih, dan tetap konsolidasi saat "Semua unit" dipilih.

**Architecture:** Query agregat `getSummaryKartuStok()` memakai filter yang sama dengan tabel. `Kartu_Stok::dt()` mengirim objek `summary` di respons JSON; view memperbarui empat kartu lewat `ajax.dataSrc` setiap tabel digambar tanpa reload.

**Tech Stack:** PHP 8, CodeIgniter 4.4.8, MySQLi, jQuery/DataTables, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-06-kartu-stok-ringkasan-per-unit-design.md`

## Global Constraints

- Test wajib memakai database test dari `phpunit.xml` (`erp_test`, prefix `db_`).
- Jangan mengubah tabel, export, endpoint tulis, atau definisi HPP.
- Scope unit divalidasi server-side; `unit` di luar scope diabaikan untuk baca.
- Jangan `git commit` sebelum user menginstruksikan secara eksplisit.
- Format commit bila diminta: `<type>(<scope>): <summary> (refs #276)`, bahasa Inggris.
- Nominal rupiah memakai format `id-ID`; angka stok tanpa desimal.

## Review Focus

- Akun cabang mengirim `unit` unit lain: ringkasan harus tetap unit akun, bukan unit request.
- Scope kosong (sentinel `-1`): ringkasan harus nol, bukan seluruh unit.
- Stok minus: `total_stok` dan `nilai_stok` ikut negatif, bukan diabsolutkan.
- Filter kategori/PPN/stok/pencarian: ringkasan harus sama dengan baris tabel, bukan angka global.
- Render awal `?unit=N` dan `?unit=tidak-valid`: kartu harus cocok dengan dropdown dan tabel.

---

### Task 1: Filter ringkasan di model

**Files:**
- Modify: `app/Models/ModelKartuStok.php:185-209`
- Test: `tests/KartuStokFilterTest.php`

**Interfaces:**
- Produces: `getSummaryKartuStok(array $unitIds = [], string $search = '', string $unit = '', string $ppn = '', string $kategori = '', string $stok = '')` → object `{total_barang, total_unit, total_stok, nilai_stok}`.
- Consumes: `applyKartuStokFilters($builder, $search, $unit, $ppn, $kategori, $stok, $unitIds)` yang sudah ada.

- [x] **Step 1: Tulis test yang gagal**

Tambahkan ke `tests/KartuStokFilterTest.php`:

```php
public function testRingkasanMengikutiFilterKategoriPencarianDanStok(): void
{
    $model = new ModelKartuStok();

    $kategori = $model->getSummaryKartuStok([], '', '', '', '2');
    $this->assertSame(2, (int) $kategori->total_barang);
    $this->assertSame(2, (int) $kategori->total_unit);
    $this->assertSame(10.0, (float) $kategori->total_stok);
    $this->assertSame(300000.0, (float) $kategori->nilai_stok);

    $cari = $model->getSummaryKartuStok([], 'P01');
    $this->assertSame(1, (int) $cari->total_barang);
    $this->assertSame(-5.0, (float) $cari->total_stok);

    $minus = $model->getSummaryKartuStok([], '', '', '', '', 'minus');
    $this->assertSame(1, (int) $minus->total_barang);
    $this->assertSame(-5.0, (float) $minus->total_stok);
    $this->assertSame(-500000.0, (float) $minus->nilai_stok);

    $ppn = $model->getSummaryKartuStok([], '', '', 'PPN');
    $this->assertSame(1, (int) $ppn->total_barang);
    $this->assertSame(-5.0, (float) $ppn->total_stok);
}
```

- [x] **Step 2: Jalankan untuk memastikan gagal**

Run: `vendor/bin/phpunit -c phpunit.xml tests/KartuStokFilterTest.php --filter testRingkasanMengikutiFilterKategoriPencarianDanStok`
Expected: FAIL — total_barang 3, bukan 2 (argumen filter belum dipakai).

- [x] **Step 3: Implementasi**

Ubah `getSummaryKartuStok()` agar tetap memakai `$unitIds` sebagai argumen pertama (kompatibel dengan pemanggil lama), lalu meneruskan semua filter ke `applyKartuStokFilters()`. Query agregat tetap:

```sql
COUNT(*) AS total_barang,
COUNT(DISTINCT stok_barang.id_unit) AS total_unit,
COALESCE(SUM(stok_barang.stok_akhir), 0) AS total_stok,
COALESCE(SUM(stok_barang.stok_akhir * COALESCE(hpp_unit.hpp, hpp_barang.hpp, barang.harga_beli)), 0) AS nilai_stok
```

dengan join `barang`, `hpp_unit`, `hpp_barang`, dan `kategori` seperti sekarang.

- [x] **Step 4: Jalankan test**

Run: `vendor/bin/phpunit -c phpunit.xml tests/KartuStokFilterTest.php`
Expected: PASS semua test.

---

### Task 2: Kirim ringkasan dari endpoint DataTables

**Files:**
- Modify: `app/Controllers/Kartu_Stok.php:49-71` (`index`)
- Modify: `app/Controllers/Kartu_Stok.php:330-407` (`dt`)
- Test: `tests/KartuStokUnitScopeTest.php`

**Interfaces:**
- Consumes: `getSummaryKartuStok(...)` dari Task 1.
- Produces: JSON `kartu_stok/dt` dengan `summary: {total_barang:int, total_unit:int, total_stok:float, nilai_stok:float}`.

- [x] **Step 1: Tulis test yang gagal**

Tambahkan ke `tests/KartuStokUnitScopeTest.php`:

```php
public function testDtRingkasanMengikutiUnitTerpilih(): void
{
    $this->withAkun(45, 1, 50);

    $semua = $this->dt('unit=');
    $this->assertSame(2, (int) $semua['summary']['total_barang']);
    $this->assertSame(2, (int) $semua['summary']['total_unit']);
    $this->assertSame(30.0, (float) $semua['summary']['total_stok']);
    $this->assertSame(3000000.0, (float) $semua['summary']['nilai_stok']);

    $unit2 = $this->dt('unit=2');
    $this->assertSame(1, (int) $unit2['summary']['total_barang']);
    $this->assertSame(1, (int) $unit2['summary']['total_unit']);
    $this->assertSame(20.0, (float) $unit2['summary']['total_stok']);
    $this->assertSame(2000000.0, (float) $unit2['summary']['nilai_stok']);
}

public function testDtRingkasanTetapDalamScopeCabangDanScopeKosong(): void
{
    $this->withAkun(43, 35, 1);
    $cabang = $this->dt('unit=2');
    $this->assertSame(1, (int) $cabang['summary']['total_barang']);
    $this->assertSame(10.0, (float) $cabang['summary']['total_stok']);
    $this->assertSame(1000000.0, (float) $cabang['summary']['nilai_stok']);

    $this->withAkun(46, 35, 999);
    $kosong = $this->dt('unit=2');
    $this->assertSame(0, (int) $kosong['summary']['total_barang']);
    $this->assertSame(0.0, (float) $kosong['summary']['total_stok']);
    $this->assertSame(0.0, (float) $kosong['summary']['nilai_stok']);
}
```

- [x] **Step 2: Jalankan untuk memastikan gagal**

Run: `vendor/bin/phpunit -c phpunit.xml tests/KartuStokUnitScopeTest.php --filter 'testDtRingkasan'`
Expected: FAIL — `Undefined array key "summary"`.

- [x] **Step 3: Implementasi `dt()`**

Setelah `$unitIds = $this->resolveScopeUnitIds($unit);`, hitung:

```php
$summary = $this->KartuStokModel->getSummaryKartuStok($unitIds, $search, '', $ppn, $kategori, $stok);
```

Lalu tambahkan ke `setJSON()`:

```php
'summary' => [
    'total_barang' => (int) $summary->total_barang,
    'total_unit'   => (int) $summary->total_unit,
    'total_stok'   => (float) $summary->total_stok,
    'nilai_stok'   => (float) $summary->nilai_stok,
],
```

- [x] **Step 4: Implementasi `index()`**

Ganti perhitungan ringkasan agar mengikuti unit yang benar-benar tampil di dropdown:

```php
$unitTerpilihIds = $this->resolveScopeUnitIds($this->request->getGet('unit'));
$unitAktif = (int) ($unitTerpilihIds[0] ?? 0);
$summaryUnitIds = $unitAktif > 0 ? [$unitAktif] : [];
```

Kirim `'summary' => $this->KartuStokModel->getSummaryKartuStok($summaryUnitIds)` dan `'unit_terpilih' => $unitAktif ?: ''`. Ini membuat role lintas dengan `?unit=` kosong tetap konsolidasi, sedangkan akun/SPV yang dropdown-nya terkunci ke satu unit mendapat angka unit itu.

- [x] **Step 5: Jalankan test**

Run: `vendor/bin/phpunit -c phpunit.xml tests/KartuStokUnitScopeTest.php tests/KartuStokFilterTest.php`
Expected: PASS semua test (termasuk test scope lama).

---

### Task 3: Perbarui kartu di view tanpa reload

**Files:**
- Modify: `app/Views/stok/kartu_stok.php:3-49` (`$ringkasan` dan markup)
- Modify: `app/Views/stok/kartu_stok.php:311-326` (ajax DataTables)
- Test: `tests/KartuStokUnitScopeTest.php`

**Interfaces:**
- Consumes: `summary` dari Task 2.
- Produces: elemen `.ks-stat__value[data-summary=...]` untuk `total_barang`, `total_unit`, `total_stok`, `nilai_stok`.

- [x] **Step 1: Tulis test yang gagal**

Tambahkan ke `tests/KartuStokUnitScopeTest.php`:

```php
public function testRenderAwalRingkasanMengikutiQueryUnit(): void
{
    $this->withAkun(45, 1, 50);
    $html = (string) $this->get('kartu_stok?unit=2')->getBody();

    $this->assertMatchesRegularExpression('/data-summary="total_barang"[^>]*>1</', $html);
    $this->assertMatchesRegularExpression('/data-summary="total_unit"[^>]*>1</', $html);
    $this->assertMatchesRegularExpression('/data-summary="total_stok"[^>]*>20</', $html);
    $this->assertMatchesRegularExpression('/data-summary="nilai_stok"[^>]*>Rp 2\.000\.000</', $html);

    $this->withAkun(43, 35, 1);
    $cabang = (string) $this->get('kartu_stok?unit=2')->getBody();
    $this->assertMatchesRegularExpression('/data-summary="total_barang"[^>]*>1</', $cabang);
    $this->assertMatchesRegularExpression('/data-summary="total_stok"[^>]*>10</', $cabang);
}
```

- [x] **Step 2: Jalankan untuk memastikan gagal**

Run: `vendor/bin/phpunit -c phpunit.xml tests/KartuStokUnitScopeTest.php --filter testRenderAwalRingkasanMengikutiQueryUnit`
Expected: FAIL — atribut `data-summary` belum ada.

- [x] **Step 3: Markup kartu**

Tambahkan `'key'` pada setiap item `$ringkasan` (`total_barang`, `total_unit`, `total_stok`, `nilai_stok`), lalu render:

```php
<span class="ks-stat__value" data-summary="<?= esc($item['key']) ?>"><?= $item['value'] ?></span>
```

- [x] **Step 4: JS `dataSrc`**

Tambahkan helper di dalam `$(document).ready`:

```js
const summaryFormat = {
    total_barang: fmt,
    total_unit: fmt,
    total_stok: fmt,
    nilai_stok: money
};

function renderSummary(s) {
    if (!s) return;
    $.each(summaryFormat, function (key, format) {
        const el = document.querySelector('.ks-stat__value[data-summary="' + key + '"]');
        if (el && s[key] !== null && s[key] !== undefined) {
            el.textContent = format(Number(s[key]));
        }
    });
}
```

Lalu di objek `ajax` DataTables:

```js
dataSrc: function (json) {
    renderSummary(json.summary);
    return json.data;
}
```

- [x] **Step 5: Jalankan test**

Run: `vendor/bin/phpunit -c phpunit.xml tests/KartuStokUnitScopeTest.php`
Expected: PASS semua test.

- [x] **Step 6: Verifikasi manual**

Buka `/kartu_stok`, ganti dropdown Unit antara "Semua unit" dan satu unit; pastikan keempat kartu berubah tanpa reload dan angkanya cocok dengan tabel. Cek juga mode gelap/terang tidak berubah tampilan.

---

### Task 4: Dokumentasi PRD

**Files:**
- Modify: `docs/prd/modul/PRD_MODUL_03_Pembelian_Persediaan.md` (rule 23 dan checklist/verifikasi terkait)

- [x] **Step 1: Perbarui rule 23**

Tambahkan bahwa ringkasan kartu mengikuti unit terpilih: satu unit → angka unit itu, "Semua unit" → konsolidasi; ringkasan juga mengikuti kategori, PPN, kondisi stok, dan pencarian; `dt` mengirim `summary`; scope unit tetap berlaku. Tandai ✅ dengan bukti `KartuStokFilterTest`, `KartuStokUnitScopeTest`, dan file yang diubah.

- [x] **Step 2: Periksa tidak ada klaim tanpa bukti**

Pastikan hanya perilaku yang sudah diuji yang ditandai ✅; sisanya tetap ⚠️/🔶.

---

### Task 5: Verifikasi akhir

- [x] **Step 1: Lint file PHP yang diubah**

Run: `php -l app/Models/ModelKartuStok.php && php -l app/Controllers/Kartu_Stok.php && php -l app/Views/stok/kartu_stok.php`
Expected: `No syntax errors detected` untuk ketiganya.

- [x] **Step 2: Test terarah**

Run: `vendor/bin/phpunit -c phpunit.xml tests/KartuStokFilterTest.php tests/KartuStokUnitScopeTest.php`
Expected: PASS, tanpa error/failure.

- [x] **Step 3: Seluruh suite (bila database test siap)**

Run: `vendor/bin/phpunit -c phpunit.xml`
Expected: PASS. Bila ada kegagalan yang tidak terkait perubahan ini, catat file dan errornya; jangan klaim lulus.

- [x] **Step 4: Periksa diff**

Run: `git diff --check && git status --short`
Expected: tidak ada whitespace error; hanya file task ini yang berubah (plus design/plan docs).

- [x] **Step 5: Laporkan**

Sertakan ringkasan perubahan, file, PRD yang diperiksa, hasil test aktual, dan risiko. Jangan commit sebelum user menginstruksikan; bila diminta, gunakan `feat(kartu_stok): show summary for the selected unit (refs #276)`.
