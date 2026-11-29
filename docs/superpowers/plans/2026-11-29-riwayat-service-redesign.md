# Redesign Riwayat Service + Pemilih Status Proses — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Redesign `/riwayat_service` dengan tema Proses Service dan pemilih status proses yang tidak mengubah `status_service`.

**Architecture:** Tema `ps-*` diekstrak ke satu file bersama. Model riwayat mengembalikan `status_proses`. Endpoint baru `riwayat_service/status_proses` hanya menulis `status_proses` + riwayat `proses_service`. View baru memakai DataTables server-side yang sudah ada.

**Tech Stack:** CodeIgniter 4.4.8, PHP 8, MySQLi, Bootstrap 5, jQuery/DataTables, Iconify.

**Spec:** `docs/superpowers/specs/2026-11-29-riwayat-service-redesign-design.md`

## Global Constraints

- **Jangan `git commit` sebelum user menginstruksikannya secara eksplisit.** Akhiri setiap task dengan verifikasi, bukan commit.
- `status_service`: `1` menunggu, `2` proses, `3` bisa diambil, `4` sudah diambil, `90/91` dibatalkan.
- `status_proses`: `1` belum dicek, `2` sedang dicek, `3` sedang dikerjakan, `4` sedang testing, `5` menunggu konfirmasi, `6` menunggu sparepart.
- Endpoint tulis wajib `['auth', 'csrf']`; jangan memakai `update_status_proses` lama karena memaksa `status_service = 2`.
- Scope unit di server: HO `[0, 1, 42, 34]` semua unit, SPV (`40`) hanya `spv_units`, role lain hanya unit sesi.
- Test memakai database test di `phpunit.xml` (`erp_test`, prefix `db_`); jangan arahkan ke database lain.
- Ikuti pola file sekitar; jangan menambah dependency.

## Review Focus

- Tiket `status_service` `4`/`90`/`91` diubah status prosesnya → `status_service` harus tetap.
- Role unit mengirim `idservice` milik unit lain → harus ditolak tanpa perubahan data.
- `status_proses` di luar `1–6` atau kosong → ditolak, tidak ada baris `proses_service`.
- `status_proses` lama `null`/`0` → chip tetap tampil dengan fallback, tidak error.
- POST tanpa token CSRF → ditolak dan data tidak berubah.

---

### Task 1: Ekstrak tema service bersama

**Files:**
- Create: `app/Views/riwayat/_service_theme.php` (pindahan isi `_proses_service_theme.php`)
- Modify: `app/Views/riwayat/proses_service.php:1`
- Delete: `app/Views/riwayat/_proses_service_theme.php`

**Interfaces:**
- Consumes: tidak ada.
- Produces: `view('riwayat/_service_theme')` yang merender token dan seluruh CSS `.ps-page`/`.ps-modal`.

- [ ] **Step 1: Pindahkan file tema**

```bash
mv app/Views/riwayat/_proses_service_theme.php app/Views/riwayat/_service_theme.php
```

- [ ] **Step 2: Perbarui komentar header tema**

Ganti judul docblock menjadi tema bersama Proses Service dan Riwayat Service. Jangan ubah satu pun nilai CSS.

- [ ] **Step 3: Arahkan Proses Service ke tema bersama**

Ubah baris pertama `app/Views/riwayat/proses_service.php` menjadi:

```php
<?= view('riwayat/_service_theme') ?>
```

- [ ] **Step 4: Verifikasi tidak ada referensi lama dan Proses Service tetap lulus**

Run:

```bash
grep -rn "_proses_service_theme" app tests
php -l app/Views/riwayat/_service_theme.php
php -l app/Views/riwayat/proses_service.php
vendor/bin/phpunit -c phpunit.xml tests/ProsesServiceViewTest.php
```

Expected: grep kosong, `No syntax errors`, semua test PASS.

---

### Task 2: Model riwayat mengembalikan `status_proses`

**Files:**
- Modify: `app/Models/ModelService.php:340-422` (`getRiwayatServiceServerSide`)
- Test: `tests/unit/ModelServiceUnitFilterListTest.php`

**Interfaces:**
- Consumes: kolom `service.status_proses` yang sudah ada.
- Produces: setiap baris hasil `getRiwayatServiceServerSide()` memiliki properti `status_proses`.

- [ ] **Step 1: Tulis test yang gagal**

Tambahkan di `tests/unit/ModelServiceUnitFilterListTest.php`:

```php
public function testRiwayatMenyertakanStatusProsesDanUrutKolomBaru(): void
{
    $hasil = $this->model()->getRiwayatServiceServerSide(0, 50, '', 0, 'desc', '', '', []);

    $this->assertNotEmpty($hasil['data']);
    $this->assertArrayHasKey('status_proses', (array) $hasil['data'][0]);

    $ids = array_map(static fn ($row) => (int) $row->idservice, $hasil['data']);
    $this->assertSame([4, 3, 2, 1], $ids);
}
```

- [ ] **Step 2: Jalankan test untuk memastikan gagal**

Run: `vendor/bin/phpunit -c phpunit.xml --filter testRiwayatMenyertakanStatusProsesDanUrutKolomBaru tests/unit/ModelServiceUnitFilterListTest.php`

Expected: FAIL karena `status_proses` tidak ada di SELECT dan kolom `0` masih `no_service`.

- [ ] **Step 3: Implementasi di model**

Di `getRiwayatServiceServerSide()`:

- Ubah `$allowedColumns` menjadi:
  `0 => 'service.created_at'`, `1 => 'pelanggan.nama'`, `2 => 'service.keterangan'`,
  `3 => 'service.status_proses'`, `4 => 'service.status_service'`.
- Tambahkan `service.status_proses,` pada SELECT setelah `service.status_service,`.

- [ ] **Step 4: Jalankan test**

Run: `vendor/bin/phpunit -c phpunit.xml tests/unit/ModelServiceUnitFilterListTest.php`

Expected: semua test PASS.

---

### Task 3: Endpoint `riwayat_service/status_proses`

**Files:**
- Modify: `app/Config/Routes.php` (dekat route `riwayat_service/ajax`)
- Modify: `app/Controllers/Riwayat_Service.php` (setelah `update_status_proses`)
- Test: `tests/unit/RiwayatServiceStatusProsesTest.php` (baru)

**Interfaces:**
- Consumes: `ServiceUnitScopeService::spvUnitIds()`, `ModelService::updateService()`, `ModelProsesService::insertProses()`.
- Produces: route `POST riwayat_service/status_proses` → `Riwayat_Service::riwayat_status_proses()`.

- [ ] **Step 1: Tulis feature test yang gagal**

Buat `tests/unit/RiwayatServiceStatusProsesTest.php` dengan pola `ServiceKembalikanKeProsesTest`:

```php
<?php

namespace Tests\unit;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

final class RiwayatServiceStatusProsesTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const TABEL = ['db_service', 'db_proses_service', 'db_pelanggan', 'db_unit', 'db_spv_units'];

    protected $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = \Config\Database::connect('tests', false);
        $this->buatTabel();
    }

    protected function tearDown(): void
    {
        $db = \Config\Database::connect('tests', false);
        foreach (self::TABEL as $t) {
            $db->query("DROP TABLE IF EXISTS {$t}");
        }
        parent::tearDown();
    }

    private function buatTabel(): void
    {
        foreach (self::TABEL as $t) {
            $this->db->query("DROP TABLE IF EXISTS {$t}");
        }

        $this->db->query('CREATE TABLE db_service (
            idservice INT UNSIGNED NOT NULL AUTO_INCREMENT,
            no_service VARCHAR(64) NULL,
            status_service INT NOT NULL DEFAULT 1,
            status_proses INT NULL DEFAULT 1,
            unit_idunit INT NULL,
            pelanggan_id_pelanggan INT NULL,
            created_at DATETIME NULL,
            PRIMARY KEY (idservice)
        ) ENGINE=InnoDB');

        $this->db->query('CREATE TABLE db_proses_service (
            idproses_service INT UNSIGNED NOT NULL AUTO_INCREMENT,
            service_idservice INT UNSIGNED NOT NULL,
            status_statusproses INT NULL,
            updated_at DATETIME NULL,
            PRIMARY KEY (idproses_service)
        ) ENGINE=InnoDB');

        $this->db->query('CREATE TABLE db_pelanggan (id_pelanggan INT PRIMARY KEY, nama VARCHAR(100) NULL)');
        $this->db->query('CREATE TABLE db_unit (idunit INT PRIMARY KEY, NAMA_UNIT VARCHAR(100) NULL)');
        $this->db->query('CREATE TABLE db_spv_units (id INT UNSIGNED NOT NULL AUTO_INCREMENT, spv_id INT NULL, unit_id INT NULL, PRIMARY KEY (id))');
    }

    private function sesi(int $jabatan = 1, int $unit = 1, int $akun = 43): void
    {
        $this->withSession([
            'logged_in'  => true,
            'ID_AKUN'    => $akun,
            'ID_UNIT'    => $unit,
            'ID_JABATAN' => $jabatan,
        ]);
    }

    private function seedService(int $statusService, int $unit = 1): int
    {
        $this->db->table('service')->insert([
            'no_service'     => 'SRV-' . uniqid(),
            'status_service' => $statusService,
            'status_proses'  => 1,
            'unit_idunit'    => $unit,
            'created_at'     => '2026-11-01 08:00:00',
        ]);

        return (int) $this->db->insertID();
    }

    private function kirim(int $idservice, $status)
    {
        return $this->post('riwayat_service/status_proses', [
            'idservice'      => $idservice,
            'status_proses'  => $status,
            'csrf_test_name' => service('security')->getHash(),
        ]);
    }

    private function service(int $id): object
    {
        return $this->db->table('service')->where('idservice', $id)->get()->getRow();
    }

    public function testStatusProsesBerubahTanpaMengubahStatusService(): void
    {
        $this->sesi();
        $id = $this->seedService(2);

        $this->kirim($id, 3)->assertRedirectTo(base_url('riwayat_service'));

        $service = $this->service($id);
        $this->assertSame(3, (int) $service->status_proses);
        $this->assertSame(2, (int) $service->status_service);

        $riwayat = $this->db->table('proses_service')->where('service_idservice', $id)->get()->getResultArray();
        $this->assertCount(1, $riwayat);
        $this->assertSame(3, (int) $riwayat[0]['status_statusproses']);
    }

    public function testTiketSudahDiambilTetapBerstatusEmpat(): void
    {
        $this->sesi();
        $id = $this->seedService(4);

        $this->kirim($id, 5)->assertRedirectTo(base_url('riwayat_service'));

        $this->assertSame(4, (int) $this->service($id)->status_service);
        $this->assertSame(5, (int) $this->service($id)->status_proses);
    }

    public function testTiketDibatalkanTetapBerstatusSembilanPuluh(): void
    {
        $this->sesi();
        $id = $this->seedService(90);

        $this->kirim($id, 2)->assertRedirectTo(base_url('riwayat_service'));

        $this->assertSame(90, (int) $this->service($id)->status_service);
    }

    public function testStatusTidakValidDitolak(): void
    {
        $this->sesi();
        $id = $this->seedService(2);

        $this->kirim($id, 9)->assertRedirectTo(base_url('riwayat_service'));

        $this->assertSame(1, (int) $this->service($id)->status_proses);
        $this->assertSame(0, $this->db->table('proses_service')->countAllResults());
    }

    public function testUnitDiLuarScopeDitolak(): void
    {
        $this->sesi(2, 1);
        $id = $this->seedService(2, 2);

        $this->kirim($id, 3)->assertRedirectTo(base_url('riwayat_service'));

        $this->assertSame(1, (int) $this->service($id)->status_proses);
        $this->assertSame(0, $this->db->table('proses_service')->countAllResults());
    }

    public function testSpvBolehMengubahUnitBinaan(): void
    {
        $this->sesi(40, 1);
        $this->db->table('spv_units')->insert(['spv_id' => 43, 'unit_id' => 2]);
        $id = $this->seedService(2, 2);

        $this->kirim($id, 4)->assertRedirectTo(base_url('riwayat_service'));

        $this->assertSame(4, (int) $this->service($id)->status_proses);
    }

    public function testTanpaTokenCsrfDitolak(): void
    {
        $this->sesi();
        $id = $this->seedService(2);

        try {
            $this->post('riwayat_service/status_proses', [
                'idservice'     => $id,
                'status_proses' => 3,
            ]);
        } catch (\CodeIgniter\Security\Exceptions\SecurityException $e) {
            $this->assertSame(403, $e->getCode());
        }

        $this->assertSame(1, (int) $this->service($id)->status_proses);
    }
}
```

- [ ] **Step 2: Jalankan test untuk memastikan gagal**

Run: `vendor/bin/phpunit -c phpunit.xml tests/unit/RiwayatServiceStatusProsesTest.php`

Expected: FAIL (route belum ada / 404).

- [ ] **Step 3: Tambahkan route**

Di `app/Config/Routes.php`, dekat `riwayat_service/ajax`:

```php
$routes->post('riwayat_service/status_proses', 'Riwayat_Service::riwayat_status_proses', ['filter' => ['auth', 'csrf']]);
```

- [ ] **Step 4: Tambahkan controller method**

Tambahkan setelah `update_status_proses()` di `app/Controllers/Riwayat_Service.php`:

```php
public function riwayat_status_proses()
{
    $idservice = (int) $this->request->getPost('idservice');
    $status = (int) $this->request->getPost('status_proses');
    $kembali = redirect()->to(base_url('riwayat_service'));

    if ($idservice <= 0 || ! in_array($status, [1, 2, 3, 4, 5, 6], true)) {
        return $kembali->with('gagal', 'Status proses tidak valid.');
    }

    $service = $this->ServiceModel->find($idservice);
    if (! $service) {
        return $kembali->with('gagal', 'Data service tidak ditemukan.');
    }

    $idJabatan = (int) session('ID_JABATAN');
    $isHO = in_array($idJabatan, [0, 1, 42, 34], true);
    $isSpv = $idJabatan === ServiceUnitScopeService::SPV_ROLE;
    $unitService = (int) ($service->unit_idunit ?? 0);

    $boleh = $isHO
        || ($isSpv && in_array($unitService, $this->ServiceScope->spvUnitIds(), true))
        || (! $isSpv && $unitService === (int) session('ID_UNIT'));

    if (! $boleh) {
        return $kembali->with('gagal', 'Anda tidak berhak mengubah status proses unit ini.');
    }

    $db = Database::connect();
    $db->transStart();

    $this->ServiceModel->updateService($idservice, ['status_proses' => $status]);
    $this->ProsesServiceModel->insertProses([
        'service_idservice'  => $idservice,
        'status_statusproses' => $status,
        'updated_at'         => (new \DateTime('now', new \DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s'),
    ]);

    $db->transComplete();

    if ($db->transStatus() === false) {
        return $kembali->with('gagal', 'Gagal menyimpan status proses.');
    }

    return $kembali->with('sukses', 'Berhasil memperbarui status proses.');
}
```

Catatan: `status_service` sengaja tidak ada di payload update.

- [ ] **Step 5: Jalankan test**

Run: `vendor/bin/phpunit -c phpunit.xml tests/unit/RiwayatServiceStatusProsesTest.php`

Expected: semua test PASS.

---

### Task 4: Redesign view `/riwayat_service`

**Files:**
- Rewrite: `app/Views/riwayat/service.php`
- Test: `tests/RiwayatServiceViewTest.php` (baru)

**Interfaces:**
- Consumes: `view('riwayat/_service_theme')`, route `riwayat_service/ajax`, `riwayat_service/status_proses`, `riwayat_service/export`, `delete_service`, `cetak/invoice_service/{id}`, `detail/riwayat_service/{id}`, `service_by_garansi/{id}`.
- Produces: tabel `#rsTable` dengan kolom Service, Pelanggan, Keterangan, Status proses, Status service, Aksi.

- [ ] **Step 1: Tulis view test yang gagal**

Buat `tests/RiwayatServiceViewTest.php`:

```php
<?php

namespace Tests;

use CodeIgniter\Test\CIUnitTestCase;

final class RiwayatServiceViewTest extends CIUnitTestCase
{
    private function render(array $override = []): string
    {
        return view('riwayat/service', array_merge([
            'unit' => [(object) ['idunit' => 1, 'NAMA_UNIT' => 'Unit Tes']],
            'is_admin' => false,
            'is_ho' => true,
            'is_spv' => false,
            'can_filter_units' => true,
            'user_unit' => 1,
        ], $override));
    }

    public function testMemakaiTemaServiceDanPemilihStatusProses(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('class="ps-page"', $html);
        $this->assertStringContainsString('id="rsTable"', $html);
        $this->assertStringContainsString('riwayat_service/ajax', $html);
        $this->assertStringContainsString('riwayat_service/status_proses', $html);
        $this->assertStringContainsString('riwayat_service/export', $html);
        $this->assertStringContainsString('js-status-chip', $html);
        $this->assertStringContainsString('Status proses', $html);
        $this->assertStringContainsString('Status service', $html);
        $this->assertStringContainsString('Sudah Diambil', $html);
        $this->assertStringContainsString('Bisa Diambil', $html);
        $this->assertStringContainsString('Menunggu Sparepart', $html);
        $this->assertStringContainsString('Status tidak diketahui', $html);
        $this->assertStringContainsString('csrf_test_name', $html);
    }

    public function testUnitTerkunciUntukRoleUnit(): void
    {
        $html = $this->render([
            'is_ho' => false,
            'can_filter_units' => false,
        ]);

        $this->assertStringNotContainsString('id="unitFilter"', $html);
        $this->assertStringContainsString('ps-locked', $html);
    }
}
```

- [ ] **Step 2: Jalankan test untuk memastikan gagal**

Run: `vendor/bin/phpunit -c phpunit.xml tests/RiwayatServiceViewTest.php`

Expected: FAIL karena view lama tidak memakai `ps-page`/`rsTable`.

- [ ] **Step 3: Implementasi view**

Tulis ulang `app/Views/riwayat/service.php` dengan struktur:

- Baris pertama `<?= view('riwayat/_service_theme') ?>`.
- Variabel lokal `$showUnitFilter = !empty($can_filter_units) || (!empty($is_ho) && $is_ho);`
  dan `$unitLabel = $showUnitFilter ? 'Semua unit' : (session('NAMA_UNIT') ?: 'Unit Anda');`.
- `.ps-page` berisi:
  - `.ps-head`: breadcrumb Riwayat / Service, `<h1 class="ps-title">Riwayat Service</h1>`,
    deskripsi, chip `#rsCount`, `#rsUnitLabel`, `#rsPeriodLabel`.
  - `.ps-panel` dengan `.ps-panel__head` (judul "Semua service" + search `#searchBox`).
  - `.ps-filter`: Unit (`#unitFilter` bila `$showUnitFilter`, selain itu `.ps-locked`),
    rentang `#startDate`/`#endDate`, `#pageLength`, `#resetBtn`, form export
    (`#exportForm` + hidden `tanggal_awal`/`tanggal_akhir`).
  - `<table class="ps-table" id="rsTable">` dengan kolom: Service, Pelanggan, Keterangan,
    Status proses, Status service, Aksi; tiap `<th>` diberi label responsif.
- Modal hapus service (`#hapusServiceModal`) dipertahankan, form `delete_service` + `csrf_field()`.
- Blok `<style>` kecil untuk `.rs-note` (truncate keterangan) dan
  `.ps-status.rs-readonly` (cursor default, hover mati).
- Script:
  - `const isAdmin = <?= $is_admin ? 'true' : 'false' ?>;`
  - `const csrfName = <?= json_encode(csrf_token()) ?>;`
    `const csrfHash = <?= json_encode(csrf_hash()) ?>;`
  - `statusProsesMap` = 6 tahap dengan variant `idle/info/progress/success/danger/warn`
    (sama dengan `proses_service.php`).
  - `statusServiceMap` = `1` Menunggu/idle, `2` Diproses/info, `3` Bisa Diambil/warn,
    `4` Sudah Diambil/success, `90` Dibatalkan/danger, `91` Dibatalkan (Sudah Diambil)/danger,
    fallback "Status tidak diketahui"/idle.
  - DataTables server-side `POST riwayat_service/ajax`, `order: [[0, 'desc']]`,
    `dom: "<'ps-table-scroll'rt><'ps-dt-foot'ip>"`, empty state `.ps-empty`.
  - Kolom:
    1. Service: `no_service`, tanggal masuk + jam, chip unit.
    2. Pelanggan: avatar inisial, nama, `no_hp`, `tipe_hp`.
    3. Keterangan: `.rs-note` dengan `title`.
    4. Status proses: `<button class="ps-status ps-status--{variant} js-status-chip"
       data-idservice data-status>` berisi teks + ikon panah.
    5. Status service: `<span class="ps-status ps-status--{variant} rs-readonly">`.
    6. Aksi: edit (garansi/`status_service == 4` disabled/detail sparepart), Nota, Struk,
       WA, Hapus bila `isAdmin`.
  - Handler `js-status-chip` membuat modal dinamis berisi form
    `action = base_url('riwayat_service/status_proses')`, hidden `idservice`,
    hidden `${csrfName}=${csrfHash}`, radio 6 tahap (status sekarang `checked`),
    tombol "Simpan Status".
  - Pertahankan handler `.js-service-print`, `.btn-wa`, `.btn-hapus-service`,
    filter reload, reset, dan sinkronisasi tanggal export.

- [ ] **Step 4: Jalankan view test**

Run: `vendor/bin/phpunit -c phpunit.xml tests/RiwayatServiceViewTest.php`

Expected: PASS.

- [ ] **Step 5: Cek sintaks dan diff**

Run:

```bash
php -l app/Views/riwayat/service.php
git diff --check
```

Expected: `No syntax errors`, tidak ada whitespace error.

---

### Task 5: Verifikasi regresi

**Files:**
- Tidak ada file baru.

- [ ] **Step 1: Jalankan test yang terdampak**

```bash
vendor/bin/phpunit -c phpunit.xml \
  tests/RiwayatServiceViewTest.php \
  tests/unit/RiwayatServiceStatusProsesTest.php \
  tests/unit/ModelServiceUnitFilterListTest.php \
  tests/ProsesServiceViewTest.php \
  tests/DpServiceUnitFilterTest.php
```

Expected: semua PASS.

- [ ] **Step 2: Periksa seluruh diff**

```bash
git diff --check
git status --short
git diff --stat
```

Expected: hanya file yang tercantum di plan yang berubah, tanpa file tak terkait.

- [ ] **Step 3: Perbarui PRD**

Perbarui `docs/prd/modul/PRD_MODUL_04_Service_Garansi.md` pada bagian halaman riwayat service:
tema visual, kolom status proses yang dapat diubah, dan aturan bahwa perubahan status
proses tidak mengubah `status_service`. Tandai sebagai fakta terverifikasi hanya setelah
test lulus.
