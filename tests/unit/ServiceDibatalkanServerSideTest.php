<?php

namespace Tests\unit;

use App\Models\ModelService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

/**
 * Daftar Service Dibatalkan: hanya status 90/91, filter unit/status/tanggal,
 * search, dan service dengan pelanggan hilang tetap tampil.
 */
final class ServiceDibatalkanServerSideTest extends CIUnitTestCase
{
    protected $db;

    private string $prefixAsli = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->db = Database::connect();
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
        foreach (['service', 'service_kerusakan', 'service_sparepart', 'pelanggan', 'unit'] as $table) {
            $this->db->query('DROP TABLE IF EXISTS ' . $table);
        }
    }

    private function buatSkema(): void
    {
        $this->db->query('CREATE TABLE unit (idunit INT PRIMARY KEY, NAMA_UNIT VARCHAR(100) NULL)');
        $this->db->query('CREATE TABLE pelanggan (id_pelanggan INT PRIMARY KEY, nama VARCHAR(100) NULL)');
        $this->db->query('CREATE TABLE service (
            idservice INT PRIMARY KEY,
            no_service VARCHAR(40) NULL,
            created_at DATETIME NULL,
            tipe_hp VARCHAR(100) NULL,
            no_hp VARCHAR(32) NULL,
            alamat TEXT NULL,
            status_service INT NULL,
            status_proses INT NULL,
            garansi_hari INT NULL DEFAULT 0,
            tanggal_selesai DATETIME NULL,
            tanggal_claim_garansi DATETIME NULL,
            unit_idunit INT NULL,
            pelanggan_id_pelanggan INT NULL)');
        $this->db->query('CREATE TABLE service_kerusakan (
            idservice_kerusakan INT PRIMARY KEY,
            service_idservice INT NULL)');
        $this->db->query('CREATE TABLE service_sparepart (
            idservice_sparepart INT PRIMARY KEY,
            service_idservice INT NULL)');
    }

    private function sebarData(): void
    {
        $this->db->table('unit')->insertBatch([
            ['idunit' => 1, 'NAMA_UNIT' => 'Unit Satu'],
            ['idunit' => 2, 'NAMA_UNIT' => 'Unit Dua'],
        ]);
        $this->db->table('pelanggan')->insert([
            'id_pelanggan' => 1,
            'nama' => 'Pelanggan Lama',
        ]);
        $this->db->table('service')->insertBatch([
            ['idservice' => 1, 'no_service' => 'SRV-DB-1', 'created_at' => '2026-11-01 09:00:00', 'tipe_hp' => 'iPhone 11', 'no_hp' => '0811000001', 'status_service' => 90, 'status_proses' => 1, 'unit_idunit' => 1, 'pelanggan_id_pelanggan' => 1],
            ['idservice' => 2, 'no_service' => 'SRV-DB-2', 'created_at' => '2026-11-02 09:00:00', 'tipe_hp' => 'iPhone 12', 'no_hp' => '0811000002', 'status_service' => 90, 'status_proses' => 2, 'unit_idunit' => 2, 'pelanggan_id_pelanggan' => 1],
            ['idservice' => 3, 'no_service' => 'SRV-DB-3', 'created_at' => '2026-11-03 09:00:00', 'tipe_hp' => 'iPhone 13', 'no_hp' => '0811000003', 'status_service' => 91, 'status_proses' => 3, 'unit_idunit' => 1, 'pelanggan_id_pelanggan' => 1],
            // Status aktif tidak boleh masuk arsip pembatalan.
            ['idservice' => 4, 'no_service' => 'SRV-AKTIF', 'created_at' => '2026-11-04 09:00:00', 'tipe_hp' => 'Android', 'no_hp' => '0811000004', 'status_service' => 2, 'status_proses' => 1, 'unit_idunit' => 1, 'pelanggan_id_pelanggan' => 1],
            // Pelanggan 999 tidak ada: tetap tampil lewat LEFT JOIN.
            ['idservice' => 5, 'no_service' => 'SRV-DB-ORPHAN', 'created_at' => '2026-11-05 09:00:00', 'tipe_hp' => 'iPhone 14', 'no_hp' => '0811000005', 'status_service' => 90, 'status_proses' => 1, 'unit_idunit' => 1, 'pelanggan_id_pelanggan' => 999],
        ]);
        $this->db->table('service_kerusakan')->insertBatch([
            ['idservice_kerusakan' => 1, 'service_idservice' => 1],
            ['idservice_kerusakan' => 2, 'service_idservice' => 1],
        ]);
        $this->db->table('service_sparepart')->insert([
            'idservice_sparepart' => 1,
            'service_idservice' => 1,
        ]);
    }

    private function model(): ModelService
    {
        return new ModelService();
    }

    /** @return int[] */
    private function ids(array $result): array
    {
        return array_map(static fn ($row) => (int) $row->idservice, $result['data']);
    }

    public function testHanyaStatusDibatalkanDanPelangganHilangTetapTampil(): void
    {
        $hasil = $this->model()->ServiceDibatalkanServerSide(0, 50, '', 0, 'desc', '', '', '', '');

        $this->assertSame([5, 3, 2, 1], $this->ids($hasil));
        $this->assertSame(4, $hasil['recordsFiltered']);

        $orphan = null;
        foreach ($hasil['data'] as $row) {
            if ((int) $row->idservice === 5) {
                $orphan = $row;
                break;
            }
        }

        $this->assertNotNull($orphan);
        $this->assertNull($orphan->nama_pelanggan);
    }

    public function testFilterStatus(): void
    {
        $belum = $this->model()->ServiceDibatalkanServerSide(0, 50, '', 0, 'desc', '', '', '', '90');
        $sudah = $this->model()->ServiceDibatalkanServerSide(0, 50, '', 0, 'desc', '', '', '', '91');

        $this->assertSame([5, 2, 1], $this->ids($belum));
        $this->assertSame([3], $this->ids($sudah));
    }

    public function testFilterUnit(): void
    {
        $unit1 = $this->model()->ServiceDibatalkanServerSide(0, 50, '', 0, 'desc', '', '', '1', '');
        $unit2 = $this->model()->ServiceDibatalkanServerSide(0, 50, '', 0, 'desc', '', '', '2', '');

        $this->assertSame([5, 3, 1], $this->ids($unit1));
        $this->assertSame([2], $this->ids($unit2));
    }

    public function testSearchNoServiceNamaHpDanTipe(): void
    {
        $this->assertSame([2], $this->ids($this->model()->ServiceDibatalkanServerSide(0, 50, 'SRV-DB-2', 0, 'desc', '', '', '', '')));
        $this->assertSame([3, 2, 1], $this->ids($this->model()->ServiceDibatalkanServerSide(0, 50, 'Pelanggan Lama', 0, 'desc', '', '', '', '')));
        $this->assertSame([3], $this->ids($this->model()->ServiceDibatalkanServerSide(0, 50, '0811000003', 0, 'desc', '', '', '', '')));
        $this->assertSame([5], $this->ids($this->model()->ServiceDibatalkanServerSide(0, 50, 'iPhone 14', 0, 'desc', '', '', '', '')));
    }

    public function testJumlahKerusakanSparepartDanLama(): void
    {
        $hasil = $this->model()->ServiceDibatalkanServerSide(0, 50, 'SRV-DB-1', 0, 'desc', '', '', '', '');
        $row = $hasil['data'][0];

        $this->assertSame(2, (int) $row->jumlah_kerusakan);
        $this->assertSame(1, (int) $row->jumlah_sparepart);
        $this->assertNotNull($row->lama_service_days);
    }

    public function testTotalMengikutiScopeUnit(): void
    {
        $this->assertSame(4, $this->model()->ServiceDibatalkanTotal(''));
        $this->assertSame(3, $this->model()->ServiceDibatalkanTotal('1'));
        $this->assertSame(1, $this->model()->ServiceDibatalkanTotal('2'));
    }

    public function testPaginationDanBatasLength(): void
    {
        $halaman2 = $this->model()->ServiceDibatalkanServerSide(2, 2, '', 0, 'desc', '', '', '', '');

        $this->assertSame([2, 1], $this->ids($halaman2));
        $this->assertCount(2, $halaman2['data']);
        $this->assertSame(4, $halaman2['recordsFiltered']);
    }

    public function testUrutanKolomDanArah(): void
    {
        // Kolom 2 memakai alias lama_service_days; arah tak dikenal jatuh ke DESC.
        $terlama = $this->model()->ServiceDibatalkanServerSide(0, 50, '', 2, 'asc', '', '', '', '');
        $terbaru = $this->model()->ServiceDibatalkanServerSide(0, 50, '', 2, 'aneh', '', '', '', '');
        // Kolom di luar allowlist memakai created_at, bukan input mentah.
        $tidakDikenal = $this->model()->ServiceDibatalkanServerSide(0, 50, '', 99, 'asc', '', '', '', '');

        $this->assertSame([5, 3, 2, 1], $this->ids($terlama));
        $this->assertSame([1, 2, 3, 5], $this->ids($terbaru));
        $this->assertSame([1, 2, 3, 5], $this->ids($tidakDikenal));
    }
}
