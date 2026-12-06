<?php

namespace Tests;

use App\Models\ModelKartuStok;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

/**
 * Scope unit Kartu Stok: tim cabang terkunci ke unit akun, SPV ke unit
 * binaan, role lintas unit melihat semua unit. Berlaku untuk baca dan tulis.
 */
final class KartuStokUnitScopeTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const TABEL = [
        'barang', 'stok_barang', 'unit', 'akun', 'jabatan', 'spv_units',
        'harga_jual_unit', 'hpp_unit', 'hpp_barang', 'barang_unit', 'kategori',
        'detail_pembelian', 'pembelian', 'suplier', 'stok_awal',
        'service', 'service_kerusakan', 'service_sparepart', 'pelanggan',
        'menu', 'gedung',
    ];

    protected $db;
    protected $shared;

    private string $prefixAsli = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = Database::connect('tests', false);
        $this->shared = Database::connect();
        $this->prefixAsli = (string) $this->shared->DBPrefix;
        $this->db->setPrefix('');
        $this->shared->setPrefix('');

        $this->buatTabel();

        $this->db->table('unit')->insertBatch([
            ['idunit' => 1, 'NAMA_UNIT' => 'Cabang 1'],
            ['idunit' => 2, 'NAMA_UNIT' => 'Cabang 2'],
            ['idunit' => 50, 'NAMA_UNIT' => 'Head Office'],
        ]);
        $this->db->table('akun')->insertBatch([
            ['ID_AKUN' => 43, 'ID_JABATAN' => 35, 'ID_UNIT' => 1, 'NAMA_AKUN' => 'Kasir 1'],
            ['ID_AKUN' => 44, 'ID_JABATAN' => 40, 'ID_UNIT' => 1, 'NAMA_AKUN' => 'SPV'],
            ['ID_AKUN' => 45, 'ID_JABATAN' => 1, 'ID_UNIT' => 50, 'NAMA_AKUN' => 'Admin root'],
            ['ID_AKUN' => 46, 'ID_JABATAN' => 35, 'ID_UNIT' => 999, 'NAMA_AKUN' => 'Unit akun hilang'],
            ['ID_AKUN' => 47, 'ID_JABATAN' => 35, 'ID_UNIT' => 1, 'NAMA_AKUN' => 'Kasir dengan mapping SPV'],
        ]);
        $this->db->table('jabatan')->insertBatch([
            ['ID_JABATAN' => 1, 'NAMA_JABATAN' => 'Admin root', 'ROLES_JABATAN' => '[1]'],
            ['ID_JABATAN' => 35, 'NAMA_JABATAN' => 'ADMIN / KASIR', 'ROLES_JABATAN' => '[1]'],
            ['ID_JABATAN' => 40, 'NAMA_JABATAN' => 'SPV', 'ROLES_JABATAN' => '[1]'],
        ]);
        $this->db->table('spv_units')->insertBatch([
            ['spv_id' => 44, 'unit_id' => 1],
            ['spv_id' => 44, 'unit_id' => 2],
            ['spv_id' => 47, 'unit_id' => 2],
        ]);
        $this->db->table('kategori')->insert(['id' => 1, 'nama_kategori' => 'Sparepart', 'delete' => 0]);
        $this->db->table('barang')->insert([
            'idbarang' => 1, 'kode_barang' => 'P01', 'nama_barang' => 'LCD',
            'harga' => 150000, 'harga_beli' => 100000, 'status_ppn' => 1,
            'idkategori' => 1, 'deleted' => '0',
        ]);
        $this->db->table('stok_barang')->insertBatch([
            ['idbarang' => 1, 'id_unit' => 1, 'kode_barang' => 'P01', 'nama_barang' => 'LCD', 'harga' => 150000, 'stok_akhir' => 10, 'aktif_unit' => 1],
            ['idbarang' => 1, 'id_unit' => 2, 'kode_barang' => 'P01', 'nama_barang' => 'LCD', 'harga' => 150000, 'stok_akhir' => 20, 'aktif_unit' => 1],
        ]);
    }

    protected function tearDown(): void
    {
        foreach (self::TABEL as $tabel) {
            $this->db->query('DROP TABLE IF EXISTS ' . $tabel);
        }

        $this->db->setPrefix($this->prefixAsli);
        $this->shared->setPrefix($this->prefixAsli);
        parent::tearDown();
    }

    private function buatTabel(): void
    {
        $q = fn (string $sql) => $this->db->query($sql);

        foreach (self::TABEL as $tabel) {
            $q('DROP TABLE IF EXISTS ' . $tabel);
        }

        $q('CREATE TABLE barang (idbarang INT PRIMARY KEY AUTO_INCREMENT, kode_barang VARCHAR(50) NULL,
                nama_barang VARCHAR(100) NULL, imei VARCHAR(50) NULL,
                harga INT NULL, harga_beli INT NULL, jenis_hp VARCHAR(50) NULL,
                warna VARCHAR(50) NULL, status_ppn INT NULL, idkategori INT NULL, deleted VARCHAR(2) NULL)');
        $q('CREATE TABLE stok_barang (idbarang INT NULL, id_unit INT NULL, kode_barang VARCHAR(50) NULL,
                nama_barang VARCHAR(100) NULL, imei VARCHAR(50) NULL, nama_unit VARCHAR(100) NULL,
                harga INT NULL, stok_awal INT NULL DEFAULT 0, stok_akhir INT NULL DEFAULT 0,
                total_pembelian INT NULL DEFAULT 0, total_penjualan INT NULL DEFAULT 0,
                total_retur_pelanggan INT NULL DEFAULT 0, total_retur_supplier INT NULL DEFAULT 0,
                total_mutasi_masuk INT NULL DEFAULT 0, total_mutasi_keluar INT NULL DEFAULT 0,
                stok_minimum INT NULL DEFAULT 0, aktif_unit INT NULL DEFAULT 1)');
        $q('CREATE TABLE unit (idunit INT PRIMARY KEY, NAMA_UNIT VARCHAR(150) NULL, LOGO VARCHAR(255) NULL)');
        $q('CREATE TABLE akun (ID_AKUN INT PRIMARY KEY, ID_JABATAN INT NULL,
                ID_UNIT INT NULL, NAMA_AKUN VARCHAR(100) NULL, ROLES TEXT NULL)');
        $q('CREATE TABLE jabatan (ID_JABATAN INT PRIMARY KEY,
                NAMA_JABATAN VARCHAR(150) NULL, ROLES_JABATAN TEXT NULL)');
        $q('CREATE TABLE spv_units (spv_id INT NULL, unit_id INT NULL)');
        $q('CREATE TABLE menu (idmenu INT PRIMARY KEY, nama_menu VARCHAR(150) NULL,
                icon VARCHAR(100) NULL, url VARCHAR(150) NULL, parent INT NULL,
                sub INT NULL DEFAULT 0, categories INT NULL DEFAULT 0,
                show_menu INT NULL DEFAULT 1, urutan INT NULL DEFAULT 0)');
        $q('CREATE TABLE gedung (ID_GEDUNG INT PRIMARY KEY, NAMA_GEDUNG VARCHAR(150) NULL)');
        $q('CREATE TABLE harga_jual_unit (id INT PRIMARY KEY AUTO_INCREMENT,
                barang_idbarang INT NOT NULL, unit_idunit INT NOT NULL, harga_jual DECIMAL(15,2) NOT NULL,
                updated_by INT NULL, updated_at DATETIME NULL)');
        $q('CREATE TABLE barang_unit (barang_idbarang INT NOT NULL, unit_idunit INT NOT NULL,
                aktif INT NULL DEFAULT 1, updated_by INT NULL, updated_at DATETIME NULL)');
        $q('CREATE TABLE hpp_unit (barang_idbarang INT NULL, unit_idunit INT NULL,
                hpp DECIMAL(15,2) NULL, sumber VARCHAR(20) NULL,
                updated_by INT NULL, updated_at DATETIME NULL)');
        $q('CREATE TABLE hpp_barang (idbarang INT NULL, hpp DECIMAL(15,2) NULL)');
        $q('CREATE TABLE kategori (id INT PRIMARY KEY, nama_kategori VARCHAR(100) NULL, `delete` INT NULL DEFAULT 0)');
        $q('CREATE TABLE pelanggan (id_pelanggan INT PRIMARY KEY, nama VARCHAR(255) NULL)');
        $q('CREATE TABLE service (
                idservice INT PRIMARY KEY AUTO_INCREMENT,
                pelanggan_id_pelanggan INT NULL, unit_idunit INT NULL,
                status_service INT NOT NULL DEFAULT 0, status_proses INT NULL,
                tanggal_selesai DATETIME NULL, tanggal_bisa_diambil DATE NULL,
                created_at DATETIME NULL)');
        $q('CREATE TABLE service_kerusakan (idservice_kerusakan INT PRIMARY KEY AUTO_INCREMENT,
                service_idservice INT NULL)');
        $q('CREATE TABLE service_sparepart (idservice_sparepart INT PRIMARY KEY AUTO_INCREMENT,
                service_idservice INT NULL)');
        $q('CREATE TABLE detail_pembelian (barang_idbarang INT NULL, unit_idunit INT NULL,
                tanggal DATE NULL, pembelian_idpembelian INT NULL)');
        $q('CREATE TABLE pembelian (idpembelian INT PRIMARY KEY, suplier_id_suplier INT NULL)');
        $q('CREATE TABLE suplier (id_suplier INT PRIMARY KEY, nama_suplier VARCHAR(100) NULL)');
        $q('CREATE TABLE stok_awal (idstok_awal INT PRIMARY KEY AUTO_INCREMENT,
                barang_idbarang INT NULL, unit_idunit INT NULL, suplier_id_suplier INT NULL, tanggal DATE NULL)');
    }

    private function withAkun(int $idAkun, int $jabatan, int $unit): void
    {
        $this->withSession([
            'logged_in'  => true,
            'ID_AKUN'    => $idAkun,
            'ID_UNIT'    => $unit,
            'ID_JABATAN' => $jabatan,
        ]);
    }

    private function dt(string $query): array
    {
        $res = $this->get('kartu_stok/dt?draw=1&start=0&length=10&' . $query);
        $res->assertStatus(200);

        return json_decode((string) $res->getJSON(), true);
    }

    /** @return int[] */
    private function unitIds(array $json): array
    {
        return array_values(array_unique(array_map(
            static fn (array $row): int => (int) $row['id_unit'],
            $json['data']
        )));
    }

    public function testCabangMengabaikanUnitRequestLain(): void
    {
        $this->withAkun(43, 35, 1);
        $json = $this->dt('unit=2');

        $this->assertSame(1, (int) $json['recordsTotal']);
        $this->assertSame(1, (int) $json['recordsFiltered']);
        $this->assertSame([1], $this->unitIds($json));
    }

    public function testSpvMelihatUnitBinaan(): void
    {
        $this->withAkun(44, 40, 1);

        $jsonBinaan = $this->dt('unit=2');
        $this->assertContains(2, $this->unitIds($jsonBinaan));
        $this->assertSame(2, (int) $jsonBinaan['recordsTotal']);

        $jsonLuar = $this->dt('unit=50');
        $this->assertEqualsCanonicalizing([1, 2], $this->unitIds($jsonLuar));
    }

    public function testSpvTanpaBinaanFallbackKeUnitAkun(): void
    {
        $this->db->table('spv_units')->where('spv_id', 44)->delete();
        $this->withAkun(44, 40, 1);

        $json = $this->dt('unit=');

        $this->assertSame([1], $this->unitIds($json));
    }

    public function testRoleLintasBisaSemuaUnit(): void
    {
        $this->withAkun(45, 1, 50);
        $json = $this->dt('unit=2');

        $this->assertSame(2, (int) $json['recordsTotal']);
        $this->assertSame([2], $this->unitIds($json));
    }

    public function testAkunYatimTidakDianggapFinance(): void
    {
        $this->withAkun(999, 0, 1);
        $json = $this->dt('unit=2');

        $this->assertSame([1], $this->unitIds($json));
    }

    public function testExportCabangHanyaUnitSendiri(): void
    {
        $rows = (new ModelKartuStok())->exportfilter('', null, null, null, [1]);

        $this->assertCount(1, $rows);
        $this->assertSame([1], array_values(array_unique(array_map(
            static fn ($row): int => (int) $row->id_unit,
            $rows
        ))));
    }

    private function unitSelect(string $html): string
    {
        $start = strpos($html, 'id="unitFilter"');
        if ($start === false) {
            return '';
        }
        $end = strpos($html, '</select>', $start);

        return $end === false ? '' : substr($html, $start, $end - $start);
    }

    public function testDropdownCabangTanpaSemuaUnit(): void
    {
        $this->withAkun(43, 35, 1);
        $select = $this->unitSelect((string) $this->get('kartu_stok')->getBody());

        $this->assertFalse(strpos($select, 'value="">Semua unit') !== false);
        $this->assertFalse(strpos($select, '<option value="2"') !== false);
        $this->assertTrue(strpos($select, '<option value="1"') !== false);
    }

    public function testDropdownLintasMemilikiSemuaUnit(): void
    {
        $this->withAkun(45, 1, 50);
        $select = $this->unitSelect((string) $this->get('kartu_stok')->getBody());

        $this->assertTrue(strpos($select, 'value="">Semua unit') !== false);
        $this->assertTrue(strpos($select, '<option value="1"') !== false);
        $this->assertTrue(strpos($select, '<option value="2"') !== false);
    }

    private function postKartu(string $rute, array $data, int $idUnit)
    {
        $data['idbarang'] = 1;
        $data['id_unit'] = $idUnit;
        $data['csrf_test_name'] = service('security')->getHash();

        return $this->post($rute, $data);
    }

    public function testTulisKeUnitLuarScopeDitolak(): void
    {
        $this->withAkun(43, 35, 1);

        $this->postKartu('kartu_stok/hpp', ['hpp' => '120000'], 2)->assertStatus(403);
        $this->postKartu('kartu_stok/harga-jual', ['harga' => '175000'], 2)->assertStatus(403);
        $this->postKartu('kartu_stok/status', ['aktif' => 0], 2)->assertStatus(403);

        $this->assertSame(0, $this->db->table('hpp_unit')->countAllResults());
        $this->assertSame(0, $this->db->table('harga_jual_unit')->countAllResults());
        $this->assertSame(0, $this->db->table('barang_unit')->countAllResults());
    }

    public function testTulisUnitSendiriDiperbolehkan(): void
    {
        $this->withAkun(43, 35, 1);
        $res = $this->postKartu('kartu_stok/hpp', ['hpp' => '120000'], 1);

        $res->assertStatus(200);
        $row = $this->db->table('hpp_unit')->where(['barang_idbarang' => 1, 'unit_idunit' => 1])->get()->getRow();
        $this->assertNotNull($row);
        $this->assertSame(120000.0, (float) $row->hpp);
    }

    public function testSpvTetapDitolakMenulisWalauDiUnitBinaan(): void
    {
        $this->withAkun(44, 40, 1);
        $this->postKartu('kartu_stok/hpp', ['hpp' => '120000'], 2)->assertStatus(403);
        $this->assertSame(0, $this->db->table('hpp_unit')->countAllResults());
    }

    public function testRootBisaTulisUnitManaPun(): void
    {
        $this->withAkun(45, 1, 50);
        $this->postKartu('kartu_stok/hpp', ['hpp' => '120000'], 2)->assertStatus(200);

        $row = $this->db->table('hpp_unit')->where(['barang_idbarang' => 1, 'unit_idunit' => 2])->get()->getRow();
        $this->assertNotNull($row);
        $this->assertSame(120000.0, (float) $row->hpp);
    }

    public function testScopeKosongTidakMenampilkanSemuaUnit(): void
    {
        $this->withAkun(46, 35, 999);
        $json = $this->dt('unit=2');

        $this->assertSame([], $this->unitIds($json));
        $this->assertSame(0, (int) $json['recordsTotal']);
        $this->assertSame(0, (new ModelKartuStok())->countKartuStokAll([-1]));
    }

    public function testAkunYatimTanpaUnitTidakMenampilkanSemuaUnit(): void
    {
        $this->withSession([
            'logged_in'  => true,
            'ID_AKUN'    => 999,
            'ID_UNIT'    => 0,
            'ID_JABATAN' => 0,
        ]);
        $json = $this->dt('unit=2');

        $this->assertSame([], $this->unitIds($json));
    }

    public function testRoleNonSpvTidakMewarisiSpvUnits(): void
    {
        $this->withAkun(47, 35, 1);
        $json = $this->dt('unit=2');

        $this->assertSame([1], $this->unitIds($json));
        $this->postKartu('kartu_stok/hpp', ['hpp' => '120000'], 2)->assertStatus(403);
    }

    public function testRingkasanLintasKonsolidasiDanCabangTerbatas(): void
    {
        $model = new ModelKartuStok();

        $this->assertSame(2, (int) $model->getSummaryKartuStok([])->total_barang);
        $this->assertSame(1, (int) $model->getSummaryKartuStok([1])->total_barang);
    }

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

    public function testRenderAwalRingkasanScopeKosongBukanSemuaUnit(): void
    {
        $this->db->table('spv_units')->where('spv_id', 44)->update(['unit_id' => 999]);
        $this->withAkun(44, 40, 1);
        $html = (string) $this->get('kartu_stok?unit=2')->getBody();

        $this->assertMatchesRegularExpression('/data-summary="total_barang"[^>]*>0</', $html);
        $this->assertMatchesRegularExpression('/data-summary="total_unit"[^>]*>0</', $html);
        $this->assertMatchesRegularExpression('/data-summary="total_stok"[^>]*>0</', $html);
        $this->assertMatchesRegularExpression('/data-summary="nilai_stok"[^>]*>Rp 0</', $html);
    }

    public function testRenderAwalUnitTidakValidCocokDenganDropdown(): void
    {
        $this->withAkun(45, 1, 50);
        foreach (['abc', '999'] as $unit) {
            $html = (string) $this->get('kartu_stok?unit=' . $unit)->getBody();
            $this->assertMatchesRegularExpression('/data-summary="total_barang"[^>]*>2</', $html);
            $this->assertMatchesRegularExpression('/data-summary="total_stok"[^>]*>30</', $html);
        }

        $this->withAkun(43, 35, 1);
        $html = (string) $this->get('kartu_stok?unit=999')->getBody();
        $this->assertMatchesRegularExpression('/data-summary="total_barang"[^>]*>1</', $html);
        $this->assertMatchesRegularExpression('/data-summary="total_stok"[^>]*>10</', $html);
    }

    public function testDtRingkasanSamaDenganBarisTabelSaatFilterDigabung(): void
    {
        $this->withAkun(45, 1, 50);
        $json = $this->dt('unit=2&search=P01&status_ppn=PPN&kategori=1&stok=positif');

        $this->assertSame(1, (int) $json['recordsFiltered']);
        $this->assertCount(1, $json['data']);
        $this->assertSame((int) $json['recordsFiltered'], (int) $json['summary']['total_barang']);
        $this->assertSame(1, (int) $json['summary']['total_unit']);
        $this->assertSame(20.0, (float) $json['summary']['total_stok']);
        $this->assertSame(2000000.0, (float) $json['summary']['nilai_stok']);
    }

    public function testDtPaginationTidakMengubahRingkasan(): void
    {
        $this->withAkun(45, 1, 50);

        $pertama = $this->get('kartu_stok/dt?draw=1&start=0&length=1&unit=');
        $pertama->assertStatus(200);
        $a = json_decode((string) $pertama->getJSON(), true);

        $kedua = $this->get('kartu_stok/dt?draw=1&start=1&length=1&unit=');
        $kedua->assertStatus(200);
        $b = json_decode((string) $kedua->getJSON(), true);

        $this->assertSame($a['summary'], $b['summary']);
        $this->assertSame(2, (int) $a['summary']['total_barang']);
        $this->assertCount(1, $a['data']);
        $this->assertCount(1, $b['data']);
    }

    public function testGuardTulisSebelumValidasiPasangan(): void
    {
        $this->withAkun(43, 35, 1);
        $res = $this->post('kartu_stok/status', [
            'idbarang'       => 999,
            'id_unit'        => 2,
            'aktif'          => 0,
            'csrf_test_name' => service('security')->getHash(),
        ]);

        $res->assertStatus(403);
        $this->assertSame(0, $this->db->table('barang_unit')->countAllResults());
    }
}
