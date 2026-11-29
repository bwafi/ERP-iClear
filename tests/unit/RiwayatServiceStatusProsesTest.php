<?php

namespace Tests\unit;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

final class RiwayatServiceStatusProsesTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const TABEL = [
        'db_service',
        'db_proses_service',
        'db_pelanggan',
        'db_unit',
        'db_stok_barang',
        'db_akun',
        'db_jabatan',
        'db_service_kerusakan',
        'db_service_sparepart',
        'db_spv_units',
    ];

    protected $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = \Config\Database::connect('tests', false);
        $this->matikanForeignKey();
        $this->buatTabel();
        $this->nyalakanForeignKey();
    }

    protected function tearDown(): void
    {
        $db = \Config\Database::connect('tests', false);
        if ($db->DBDriver === 'MySQLi') {
            $db->query('SET FOREIGN_KEY_CHECKS=0');
        }
        foreach (self::TABEL as $t) {
            $db->query("DROP TABLE IF EXISTS {$t}");
        }
        if ($db->DBDriver === 'MySQLi') {
            $db->query('SET FOREIGN_KEY_CHECKS=1');
        }
        parent::tearDown();
    }

    private function matikanForeignKey(): void
    {
        if ($this->db->DBDriver === 'MySQLi') {
            $this->db->query('SET FOREIGN_KEY_CHECKS=0');
        }
    }

    private function nyalakanForeignKey(): void
    {
        if ($this->db->DBDriver === 'MySQLi') {
            $this->db->query('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    private function buatTabel(): void
    {
        foreach (self::TABEL as $t) {
            $this->db->query("DROP TABLE IF EXISTS {$t}");
        }

        $this->db->query('CREATE TABLE db_service (
            idservice INT UNSIGNED NOT NULL AUTO_INCREMENT,
            no_service VARCHAR(64) NULL,
            no_hp VARCHAR(32) NULL,
            imei VARCHAR(64) NULL,
            keluhan VARCHAR(255) NULL,
            keterangan TEXT NULL,
            tipe_hp VARCHAR(100) NULL,
            status_service INT NOT NULL DEFAULT 1,
            status_proses INT NULL DEFAULT 1,
            prioritas INT NULL DEFAULT 0,
            unit_idunit INT NULL,
            pelanggan_id_pelanggan INT NULL,
            service_by INT NULL,
            total_service INT NULL DEFAULT 0,
            garansi_hari INT NULL DEFAULT 0,
            tanggal_claim_garansi DATETIME NULL,
            tanggal_bisa_diambil DATETIME NULL,
            tanggal_selesai DATETIME NULL,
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

        $this->db->query('CREATE TABLE db_pelanggan (
            id_pelanggan INT UNSIGNED NOT NULL AUTO_INCREMENT,
            nama VARCHAR(255) NULL,
            PRIMARY KEY (id_pelanggan)
        ) ENGINE=InnoDB');

        $this->db->query('CREATE TABLE db_unit (
            idunit INT UNSIGNED NOT NULL AUTO_INCREMENT,
            NAMA_UNIT VARCHAR(150) NULL,
            PRIMARY KEY (idunit)
        ) ENGINE=InnoDB');

        $this->db->query('CREATE TABLE db_stok_barang (
            id_unit INT NULL,
            stok_akhir INT NULL DEFAULT 0,
            stok_minimum INT NULL DEFAULT 0
        ) ENGINE=InnoDB');

        $this->db->query('CREATE TABLE db_akun (
            ID_AKUN INT UNSIGNED NOT NULL AUTO_INCREMENT,
            ID_JABATAN INT NULL,
            ID_UNIT INT NULL DEFAULT 0,
            NAMA_AKUN VARCHAR(100) NULL,
            PRIMARY KEY (ID_AKUN)
        ) ENGINE=InnoDB');

        $this->db->query('CREATE TABLE db_jabatan (
            ID_JABATAN INT UNSIGNED NOT NULL AUTO_INCREMENT,
            NAMA_JABATAN VARCHAR(150) NULL,
            ROLES_JABATAN TEXT NULL,
            PRIMARY KEY (ID_JABATAN)
        ) ENGINE=InnoDB');

        $this->db->query('CREATE TABLE db_service_kerusakan (
            idservice_kerusakan INT UNSIGNED NOT NULL AUTO_INCREMENT,
            service_idservice INT UNSIGNED NOT NULL,
            PRIMARY KEY (idservice_kerusakan)
        ) ENGINE=InnoDB');

        $this->db->query('CREATE TABLE db_service_sparepart (
            idservice_sparepart INT UNSIGNED NOT NULL AUTO_INCREMENT,
            service_idservice INT UNSIGNED NOT NULL,
            PRIMARY KEY (idservice_sparepart)
        ) ENGINE=InnoDB');

        $this->db->query('CREATE TABLE db_spv_units (id INT UNSIGNED NOT NULL AUTO_INCREMENT, spv_id INT NULL, unit_id INT NULL, PRIMARY KEY (id))');

        $this->db->query("INSERT INTO db_akun (ID_AKUN, ID_JABATAN, ID_UNIT, NAMA_AKUN) VALUES (43, 1, 1, 'Akun Tes')");
        $this->db->query("INSERT INTO db_jabatan (ID_JABATAN, NAMA_JABATAN, ROLES_JABATAN) VALUES (1, 'Admin Tes', NULL)");
        $this->db->query("INSERT INTO db_unit (idunit, NAMA_UNIT) VALUES (1, 'Unit Satu'), (2, 'Unit Dua')");
        $this->db->query("INSERT INTO db_pelanggan (id_pelanggan, nama) VALUES (1, 'Pelanggan Tes')");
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
            'no_service'             => 'SRV-' . uniqid(),
            'status_service'         => $statusService,
            'status_proses'          => 1,
            'unit_idunit'            => $unit,
            'pelanggan_id_pelanggan' => 1,
            'created_at'             => '2026-11-01 08:00:00',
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
