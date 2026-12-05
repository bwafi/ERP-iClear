<?php

/**
 * Kontrak halaman arsip pengambilan service (/sudah_diambil):
 *  - filter tanggal memakai `tanggal_selesai` (tanggal diambil), bukan created_at;
 *  - `lama_service_days` adalah durasi pengerjaan (masuk -> diambil);
 *  - cakupan unit mengikuti aturan /riwayat_service (HO bebas, non-HO terkunci);
 *  - export hanya berisi service status 4 pada rentang & unit yang sama.
 */

namespace Tests;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use App\Models\ModelService;

final class ServiceSudahDiambilArsipTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const TABEL = [
        'db_service',
        'db_pelanggan',
        'db_unit',
        'db_akun',
        'db_jabatan',
        'db_stok_barang',
        'db_service_kerusakan',
        'db_service_sparepart',
        'db_spv_units',
    ];

    private $tesDb;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tesDb = \Config\Database::connect('tests', false);
        $this->buatTabel();
    }

    protected function tearDown(): void
    {
        $db = \Config\Database::connect('tests', false);

        foreach (self::TABEL as $tabel) {
            $db->query("DROP TABLE IF EXISTS {$tabel}");
        }

        parent::tearDown();
    }

    private function buatTabel(): void
    {
        $q = fn (string $sql) => $this->tesDb->query($sql);

        foreach (self::TABEL as $tabel) {
            $q("DROP TABLE IF EXISTS {$tabel}");
        }

        $q('CREATE TABLE db_service (
            idservice INT UNSIGNED NOT NULL AUTO_INCREMENT,
            no_service VARCHAR(64) NULL,
            status_service INT NOT NULL DEFAULT 0,
            pelanggan_id_pelanggan INT NULL,
            unit_idunit INT NULL,
            no_hp VARCHAR(25) NULL,
            garansi_hari INT NULL DEFAULT 0,
            created_at DATETIME NULL,
            tanggal_selesai DATETIME NULL,
            tanggal_bisa_diambil DATE NULL,
            PRIMARY KEY (idservice)
        ) ENGINE=InnoDB');

        $q('CREATE TABLE db_pelanggan (
            id_pelanggan INT UNSIGNED NOT NULL AUTO_INCREMENT,
            nama VARCHAR(255) NULL,
            PRIMARY KEY (id_pelanggan)
        ) ENGINE=InnoDB');

        $q('CREATE TABLE db_unit (
            idunit INT UNSIGNED NOT NULL AUTO_INCREMENT,
            NAMA_UNIT VARCHAR(150) NULL,
            PRIMARY KEY (idunit)
        ) ENGINE=InnoDB');

        $q('CREATE TABLE db_stok_barang (
            id_unit INT NULL,
            stok_akhir INT NULL DEFAULT 0,
            stok_minimum INT NULL DEFAULT 0
        ) ENGINE=InnoDB');

        $q('CREATE TABLE db_service_kerusakan (
            idservice_kerusakan INT UNSIGNED NOT NULL AUTO_INCREMENT,
            service_idservice INT NULL,
            PRIMARY KEY (idservice_kerusakan)
        ) ENGINE=InnoDB');

        $q('CREATE TABLE db_service_sparepart (
            idservice_sparepart INT UNSIGNED NOT NULL AUTO_INCREMENT,
            service_idservice INT NULL,
            PRIMARY KEY (idservice_sparepart)
        ) ENGINE=InnoDB');

        $q('CREATE TABLE db_spv_units (
            spv_id INT NOT NULL,
            unit_id INT NOT NULL
        ) ENGINE=InnoDB');

        $q('CREATE TABLE db_akun (
            ID_AKUN INT UNSIGNED NOT NULL AUTO_INCREMENT,
            ID_JABATAN INT NULL,
            ID_UNIT INT NULL DEFAULT 0,
            NAMA_AKUN VARCHAR(100) NULL,
            PRIMARY KEY (ID_AKUN)
        ) ENGINE=InnoDB');

        $q('CREATE TABLE db_jabatan (
            ID_JABATAN INT UNSIGNED NOT NULL AUTO_INCREMENT,
            NAMA_JABATAN VARCHAR(150) NULL,
            ROLES_JABATAN TEXT NULL,
            PRIMARY KEY (ID_JABATAN)
        ) ENGINE=InnoDB');

        $q("INSERT INTO db_akun (ID_AKUN, ID_JABATAN, ID_UNIT, NAMA_AKUN) VALUES (43, 1, 1, 'Akun Tes')");
        $q("INSERT INTO db_jabatan (ID_JABATAN, NAMA_JABATAN) VALUES (1, 'Admin root')");
        $q("INSERT INTO db_unit (idunit, NAMA_UNIT) VALUES (1, 'Unit Satu'), (2, 'Unit Dua')");
        $q("INSERT INTO db_pelanggan (id_pelanggan, nama) VALUES (1, 'Pelanggan Tes'), (2, 'Pelanggan Lain')");
    }

    private function sesi(string $jabatan = '1', int $unit = 1, int $akun = 43): void
    {
        $this->withSession([
            'logged_in'  => true,
            'ID_AKUN'    => $akun,
            'ID_UNIT'    => $unit,
            'ID_JABATAN' => $jabatan,
        ]);
    }

    private function seed(string $noService, string $masuk, string $selesai, int $unit = 1, int $status = 4, int $garansi = 0): int
    {
        $this->tesDb->table('service')->insert([
            'no_service'            => $noService,
            'status_service'        => $status,
            'pelanggan_id_pelanggan' => 1,
            'unit_idunit'           => $unit,
            'no_hp'                 => '081234567890',
            'garansi_hari'          => $garansi,
            'created_at'            => $masuk,
            'tanggal_selesai'       => $selesai,
        ]);

        return (int) $this->tesDb->insertID();
    }

    private function ajax(array $override = []): array
    {
        $response = $this->post('sudah_diambil/ajax', array_merge([
            'draw'       => 1,
            'start'      => 0,
            'length'     => 25,
            'startDate'  => '',
            'endDate'    => '',
            'unitFilter' => '',
            'search'     => ['value' => ''],
            'order'      => [['column' => 3, 'dir' => 'desc']],
        ], $override));

        $response->assertStatus(200);

        return json_decode($response->getJSON(), true);
    }

    private function nomorService(array $json): array
    {
        return array_column($json['data'] ?? [], 'no_service');
    }

    public function testFilterTanggalMemakaiTanggalDiambil(): void
    {
        $this->sesi();

        // Masuk Januari, diambil Maret: harus masuk filter Februari-Maret.
        $this->seed('SRV-AMBIL-MARET', '2026-01-01 08:00:00', '2026-03-01 10:00:00');
        // Masuk Maret, diambil Januari: tidak boleh masuk filter Februari-Maret.
        $this->seed('SRV-AMBIL-JANUARI', '2026-03-01 08:00:00', '2026-01-01 10:00:00');

        $json = $this->ajax([
            'startDate' => '2026-02-01',
            'endDate'   => '2026-03-31',
        ]);

        $nomor = $this->nomorService($json);

        $this->assertContains('SRV-AMBIL-MARET', $nomor);
        $this->assertNotContains('SRV-AMBIL-JANUARI', $nomor);
    }

    public function testDurasiAdalahSelisihMasukKeDiambil(): void
    {
        $this->sesi();
        $this->seed('SRV-DURASI', '2026-01-01 08:00:00', '2026-01-11 08:00:00');

        $json = $this->ajax([
            'startDate' => '2026-01-01',
            'endDate'   => '2026-01-31',
        ]);

        $this->assertCount(1, $json['data']);
        $this->assertSame(10, (int) $json['data'][0]['lama_service_days']);
        $this->assertSame('10 hari', $json['data'][0]['lama_service']);
    }

    public function testHoBolehMemfilterUnit(): void
    {
        $this->sesi('1', 1);
        $this->seed('SRV-UNIT-1', '2026-01-01 08:00:00', '2026-01-02 08:00:00', 1);
        $this->seed('SRV-UNIT-2', '2026-01-01 08:00:00', '2026-01-02 08:00:00', 2);

        $json = $this->ajax(['unitFilter' => '1']);

        $this->assertSame(['SRV-UNIT-1'], $this->nomorService($json));
    }

    public function testNonHoSelaluTerkunciKeUnitSesi(): void
    {
        $this->sesi('36', 1);
        $this->seed('SRV-UNIT-1', '2026-01-01 08:00:00', '2026-01-02 08:00:00', 1);
        $this->seed('SRV-UNIT-2', '2026-01-01 08:00:00', '2026-01-02 08:00:00', 2);

        // unitFilter=2 sengaja dicoba; harus diabaikan.
        $json = $this->ajax(['unitFilter' => '2']);

        $this->assertSame(['SRV-UNIT-1'], $this->nomorService($json));
        $this->assertSame(1, (int) $json['recordsTotal']);
    }

    public function testSpvHanyaBisaMemilihCabangBinaan(): void
    {
        $this->sesi('40', 1, 43);
        $this->tesDb->table('spv_units')->insert(['spv_id' => 43, 'unit_id' => 2]);
        $this->seed('SRV-SPV-UNIT-1', '2026-01-01 08:00:00', '2026-01-02 08:00:00', 1);
        $this->seed('SRV-SPV-UNIT-2', '2026-01-01 08:00:00', '2026-01-02 08:00:00', 2);

        // Unit 1 bukan binaan SPV, harus diabaikan.
        $json = $this->ajax(['unitFilter' => '1']);

        $this->assertSame(['SRV-SPV-UNIT-2'], $this->nomorService($json));
    }

    public function testNonHoTanpaUnitMenghasilkanNolBaris(): void
    {
        $this->sesi('36', 0);
        $this->seed('SRV-UNIT-1', '2026-01-01 08:00:00', '2026-01-02 08:00:00', 1);

        $json = $this->ajax();

        $this->assertSame(0, (int) $json['recordsFiltered']);
        $this->assertSame(0, (int) $json['recordsTotal']);
        $this->assertSame([], $json['data']);
    }

    public function testExportDenganUnitTidakDikenalMenghasilkanKosong(): void
    {
        $this->seed('SRV-UNIT-1', '2026-01-01 08:00:00', '2026-01-10 08:00:00', 1);

        $rows = (new ModelService())->filterExportSudahDiambil('2026-01-01', '2026-01-31', -1);

        $this->assertSame([], $rows);
    }

    public function testExportHanyaStatusEmpatPadaRentangDanUnitYangSama(): void
    {
        $this->sesi();
        $this->seed('SRV-EXPORT-OK', '2026-01-01 08:00:00', '2026-01-10 08:00:00', 1);
        $this->seed('SRV-EXPORT-UNIT-LAIN', '2026-01-01 08:00:00', '2026-01-10 08:00:00', 2);
        $this->seed('SRV-EXPORT-BUKAN-DIAMBIL', '2026-01-01 08:00:00', '2026-01-10 08:00:00', 1, 3);

        $rows = (new ModelService())->filterExportSudahDiambil('2026-01-01', '2026-01-31', 1);

        $nomor = array_map(static fn ($row) => $row->no_service, $rows);

        $this->assertSame(['SRV-EXPORT-OK'], $nomor);
    }
}
