<?php

namespace Tests;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Endpoint Service Dibatalkan menegakkan scope unit di server:
 * role unit hanya unit sesi, role lintas unit boleh memfilter.
 */
final class ServiceDibatalkanAjaxScopeTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    /** @var \CodeIgniter\Database\BaseConnection */
    protected $db;

    private string $prefixAsli = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->db = \Config\Database::connect();
        $this->prefixAsli = (string) $this->db->DBPrefix;
        $this->db->setPrefix('');

        $this->hapus();
        $this->buatSkema();
        $this->sebarData();
    }

    protected function tearDown(): void
    {
        $this->hapus();
        $this->db->setPrefix($this->prefixAsli);
        parent::tearDown();
    }

    private function hapus(): void
    {
        foreach ([
            'service', 'service_kerusakan', 'service_sparepart', 'pelanggan',
            'unit', 'stok_barang', 'akun', 'jabatan', 'spv_units',
        ] as $table) {
            $this->db->query('DROP TABLE IF EXISTS ' . $table);
        }
    }

    private function buatSkema(): void
    {
        $this->db->query('CREATE TABLE unit (
            idunit INT PRIMARY KEY, NAMA_UNIT VARCHAR(100) NULL,
            is_operational INT NULL DEFAULT 1)');
        $this->db->query('CREATE TABLE pelanggan (
            id_pelanggan INT PRIMARY KEY, nama VARCHAR(100) NULL)');
        $this->db->query('CREATE TABLE service (
            idservice INT PRIMARY KEY,
            no_service VARCHAR(40) NULL,
            created_at DATETIME NULL,
            tipe_hp VARCHAR(100) NULL,
            no_hp VARCHAR(32) NULL,
            alamat TEXT NULL,
            status_service INT NULL,
            status_proses INT NULL,
            prioritas INT NULL DEFAULT 0,
            garansi_hari INT NULL DEFAULT 0,
            tanggal_selesai DATETIME NULL,
            tanggal_bisa_diambil DATETIME NULL,
            tanggal_claim_garansi DATETIME NULL,
            unit_idunit INT NULL,
            pelanggan_id_pelanggan INT NULL)');
        $this->db->query('CREATE TABLE service_kerusakan (
            idservice_kerusakan INT PRIMARY KEY,
            service_idservice INT NULL)');
        $this->db->query('CREATE TABLE service_sparepart (
            idservice_sparepart INT PRIMARY KEY,
            service_idservice INT NULL)');
        $this->db->query('CREATE TABLE stok_barang (
            idbarang INT PRIMARY KEY, id_unit INT NULL,
            stok_akhir REAL NULL, stok_minimum REAL NULL,
            nama_barang VARCHAR(100) NULL)');
        $this->db->query('CREATE TABLE jabatan (
            ID_JABATAN INT PRIMARY KEY, NAMA_JABATAN VARCHAR(100) NULL,
            ROLES_JABATAN TEXT NULL)');
        $this->db->query('CREATE TABLE akun (
            ID_AKUN INT PRIMARY KEY, ID_UNIT INT NULL, ID_JABATAN INT NULL,
            NAMA_AKUN VARCHAR(100) NULL, STATUS_PEGAWAI INT NULL,
            deleted INT NULL)');
        $this->db->query('CREATE TABLE spv_units (
            id INT PRIMARY KEY AUTO_INCREMENT, spv_id INT NULL, unit_id INT NULL)');
    }

    private function sebarData(): void
    {
        $this->db->table('unit')->insertBatch([
            ['idunit' => 1, 'NAMA_UNIT' => 'Unit Satu', 'is_operational' => 1],
            ['idunit' => 2, 'NAMA_UNIT' => 'Unit Dua', 'is_operational' => 1],
        ]);
        $this->db->table('jabatan')->insert([
            'ID_JABATAN' => 35, 'NAMA_JABATAN' => 'Admin', 'ROLES_JABATAN' => '[]',
        ]);
        $this->db->table('akun')->insert([
            'ID_AKUN' => 1, 'ID_UNIT' => 1, 'ID_JABATAN' => 35,
            'NAMA_AKUN' => 'Test', 'STATUS_PEGAWAI' => 1, 'deleted' => null,
        ]);
        $this->db->table('pelanggan')->insert([
            'id_pelanggan' => 1, 'nama' => 'Pelanggan',
        ]);
        $this->db->table('service')->insertBatch([
            ['idservice' => 1, 'no_service' => 'SRV-SCOPE-1', 'created_at' => '2026-11-01 09:00:00', 'status_service' => 90, 'unit_idunit' => 1, 'pelanggan_id_pelanggan' => 1],
            ['idservice' => 2, 'no_service' => 'SRV-SCOPE-2', 'created_at' => '2026-11-02 09:00:00', 'status_service' => 90, 'unit_idunit' => 2, 'pelanggan_id_pelanggan' => 1],
            ['idservice' => 3, 'no_service' => 'SRV-SCOPE-3', 'created_at' => '2026-11-03 09:00:00', 'status_service' => 91, 'unit_idunit' => 1, 'pelanggan_id_pelanggan' => 1],
        ]);
    }

    private function sesi(int $jabatan, int $unit = 1): void
    {
        $this->withSession([
            'logged_in' => true,
            'ID_AKUN' => 1,
            'ID_UNIT' => $unit,
            'ID_JABATAN' => $jabatan,
        ]);
    }

    private function minta(array $post = []): array
    {
        $response = $this->post('list/service/dibatalkan/ajax', array_merge([
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'search' => ['value' => ''],
            'startDate' => '',
            'endDate' => '',
            'statusFilter' => '',
        ], $post));

        $body = (string) $response->response()->getBody();
        $json = json_decode($body, true);
        if (!is_array($json)) {
            $this->fail('Respons bukan JSON: ' . substr($body, 0, 1500));
        }

        return $json;
    }

    private function ids(array $json): array
    {
        return array_map(static fn ($row) => (int) $row['idservice'], $json['data'] ?? []);
    }

    public function testRoleUnitHanyaMendapatUnitSesi(): void
    {
        $this->sesi(35, 1);

        $json = $this->minta();

        $this->assertSame([3, 1], $this->ids($json));
        $this->assertSame(2, (int) $json['recordsTotal']);
    }

    public function testRoleLintasUnitMelihatSemuaDanBisaFilterUnit(): void
    {
        $this->sesi(1, 1);

        $semua = $this->minta();
        $unit2 = $this->minta(['unitFilter' => '2']);

        $this->assertSame([3, 2, 1], $this->ids($semua));
        $this->assertSame(3, (int) $semua['recordsTotal']);
        $this->assertSame([2], $this->ids($unit2));
    }

    public function testFilterStatusDanTanggalBekerja(): void
    {
        $this->sesi(1, 1);

        $status90 = $this->minta(['statusFilter' => '90']);
        $tanggal = $this->minta(['startDate' => '2026-11-02', 'endDate' => '2026-11-03']);

        $this->assertSame([2, 1], $this->ids($status90));
        $this->assertSame([3, 2], $this->ids($tanggal));
    }

    public function testRoleUnitTidakBisaMembukaUnitLainLewatRequest(): void
    {
        $this->sesi(35, 1);

        $json = $this->minta(['unitFilter' => '2']);

        $this->assertSame([3, 1], $this->ids($json));
        $this->assertSame(2, (int) $json['recordsTotal']);
    }

    public function testSpvHanyaMelihatCabangBinaannya(): void
    {
        $this->db->table('spv_units')->insertBatch([
            ['spv_id' => 1, 'unit_id' => 2],
        ]);
        $this->sesi(40, 1);

        $semua = $this->minta();
        // Unit 1 bukan cabang binaan, jadi permintaan itu diabaikan.
        $unit1 = $this->minta(['unitFilter' => '1']);

        $this->assertSame([2], $this->ids($semua));
        $this->assertSame(1, (int) $semua['recordsTotal']);
        $this->assertSame([2], $this->ids($unit1));
    }

    public function testParameterTidakValidJatuhKeDefault(): void
    {
        $this->sesi(1, 1);

        $json = $this->minta([
            'start' => '-5',
            'length' => '-1',
            'search' => 'bukan-array',
            'order' => 'bukan-array',
            'startDate' => ['2026-11-02'],
            'endDate' => 'bukan-tanggal',
            'statusFilter' => 'abc',
        ]);

        $this->assertSame([3, 2, 1], $this->ids($json));
        $this->assertSame(3, (int) $json['recordsFiltered']);
    }
}
