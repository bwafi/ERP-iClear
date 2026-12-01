<?php

namespace Tests;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Regresi: Take Home Pay (Estimasi) di /penilaian_kinerja harus sama dengan
 * PENERIMAAN BERSIH (A-B) di slip gaji untuk pegawai & periode yang sama.
 *
 * Estimasi sebelumnya hanya memakai komponen gaji + penempatan + insentif:
 * lembur tidak ditambahkan, bon & kasbon tidak dikurangkan.
 *
 * @internal
 */
final class PenilaianThpMatchesSlipTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const PEGAWAI = 900;
    private const UNIT = 91;
    private const UNIT_LAIN = 92;
    private const UNIT_KOSONG = 93;
    private const SPV = 901;
    private const SPV_KOSONG = 904;
    private const PEGAWAI_WILAYAH = 902;
    private const PEGAWAI_LUAR = 903;

    /** @var \CodeIgniter\Database\BaseConnection */
    protected $db;

    private string $prefixAsli = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = \Config\Database::connect();
        $this->prefixAsli = (string) $this->db->DBPrefix;
        $this->db->setPrefix('');

        $this->buatSkema();
        $this->sebarData();
    }

    protected function tearDown(): void
    {
        $this->db->setPrefix($this->prefixAsli);
        parent::tearDown();
    }

    private function buatSkema(): void
    {
        $q = fn (string $sql) => $this->db->query($sql);

        foreach ([
            'payroll_adjustment',
            'unit', 'akun', 'jabatan', 'menu', 'spv_units',
            'stok_barang', 'penjualan', 'detail_penjualan', 'service', 'pelanggan',
            'kas_keluar', 'kategori_kas', 'hutang_piutang', 'finance_payroll',
            'presensi_roster',
            'incentive_members', 'salary_components', 'salary_structures',
            'kpi_components', 'kpi_weights', 'kpi_targets', 'kpi_evaluations',
            'kpi_attendance_detail', 'kpi_attendance_off',
        ] as $tabel) {
            $q('DROP TABLE IF EXISTS ' . $tabel);
        }

        $q('CREATE TABLE unit (
                idunit INT PRIMARY KEY, NAMA_UNIT TEXT NULL, LOGO TEXT NULL,
                JALAN_UNIT TEXT NULL, KABUPATEN_UNIT TEXT NULL, jenis TEXT NULL,
                is_trial INT NULL, is_operational INT NULL)');
        $q('CREATE TABLE akun (
                ID_AKUN INT PRIMARY KEY, ID_UNIT INT NULL, ID_JABATAN INT NULL,
                NAMA_AKUN TEXT NULL, NOID TEXT NULL, ROLES TEXT NULL,
                ALAMAT TEXT NULL, TERIMA_GAJI INT NULL, STATUS_PEGAWAI INT NULL,
                JENIS_PEGAWAI INT NULL, deleted TEXT NULL)');
        $q('CREATE TABLE jabatan (ID_JABATAN INT PRIMARY KEY, NAMA_JABATAN TEXT NULL, ROLES_JABATAN TEXT NULL)');
        $q('CREATE TABLE spv_units (spv_id INT NULL, unit_id INT NULL)');
        $q('CREATE TABLE stok_barang (
                idbarang INT PRIMARY KEY, id_unit INT NULL, stok_akhir REAL NULL,
                stok_minimum REAL NULL, nama_barang TEXT NULL)');
        $q('CREATE TABLE pelanggan (id_pelanggan INT PRIMARY KEY, nama TEXT NULL)');
        $q('CREATE TABLE menu (
                idmenu INTEGER PRIMARY KEY AUTO_INCREMENT, urutan INT NULL,
                nama_menu TEXT NULL, roles TEXT NULL, url TEXT NULL,
                show_menu INT NULL, sub INT NULL, parent INT NULL,
                utama INT NULL, categories INT NULL, icon TEXT NULL,
                manualbook TEXT NULL)');

        $q('CREATE TABLE penjualan (
                idpenjualan INTEGER PRIMARY KEY AUTO_INCREMENT, tanggal TEXT NULL,
                unit_idunit INT NULL)');
        $q('CREATE TABLE detail_penjualan (
                iddetail_penjualan INTEGER PRIMARY KEY AUTO_INCREMENT,
                penjualan_idpenjualan INT NULL, sub_total REAL NULL,
                hpp_penjualan REAL NULL)');
        $q('CREATE TABLE service (
                idservice INT PRIMARY KEY AUTO_INCREMENT, unit_idunit INT NULL,
                service_by INT NULL, status_service INT NULL,
                pelanggan_id_pelanggan INT NULL, created_at TEXT NULL,
                tanggal_selesai TEXT NULL, tanggal_bisa_diambil TEXT NULL,
                refund_garansi_jumlah REAL NULL,
                refund_garansi_tanggal TEXT NULL)');

        $q('CREATE TABLE kategori_kas (idkategori_kas INTEGER PRIMARY KEY, kategori TEXT NULL)');
        $q('CREATE TABLE kas_keluar (
                idkas_keluar INTEGER PRIMARY KEY AUTO_INCREMENT, tanggal TEXT NULL,
                kategori_idkategori INT NULL, deskripsi TEXT NULL, jumlah REAL NULL,
                penerima TEXT NULL, idunit INT NULL)');
        $q('CREATE TABLE presensi_roster (
                id INT PRIMARY KEY AUTO_INCREMENT, akun_idakun INT NULL,
                tanggal DATE NULL, shift VARCHAR(10) NULL, unit_idunit INT NULL)');
        $q('CREATE TABLE hutang_piutang (
                id INTEGER PRIMARY KEY AUTO_INCREMENT, deleted INT NULL,
                scope TEXT NULL, sumber_tipe TEXT NULL, pihak_tipe TEXT NULL,
                pihak_id INT NULL, status TEXT NULL, sisa REAL NULL,
                unit_id INT NULL)');
        $q('CREATE TABLE finance_payroll (
                id INTEGER PRIMARY KEY AUTO_INCREMENT, pegawai_id INT NULL,
                unit_id INT NULL, status TEXT NULL, periode CHAR(7) NULL,
                due_date TEXT NULL, total REAL NULL, total_bersih REAL NULL,
                potongan_kasbon REAL NULL)');

        // Mesin gaji: tanpa KPI/evaluasi → skor 0, gaji murni dari struktur.
        $q('CREATE TABLE incentive_members (
                id INTEGER PRIMARY KEY AUTO_INCREMENT, employee_id INT NULL,
                incentive_group_id INT NULL, unit_id INT NULL,
                effective_from TEXT NULL, effective_to TEXT NULL,
                is_active INT NULL)');
        $q('CREATE TABLE payroll_adjustment (
                id INTEGER PRIMARY KEY AUTO_INCREMENT, employee_id INT NULL,
                unit_id INT NULL, period CHAR(7) NULL, jenis VARCHAR(20) NULL,
                jumlah REAL NULL, keterangan TEXT NULL, created_by INT NULL,
                created_at TEXT NULL, updated_at TEXT NULL)');
        $q('CREATE TABLE salary_components (
                id INT PRIMARY KEY, code TEXT NULL, name TEXT NULL,
                type TEXT NULL, is_active INT NULL)');
        $q('CREATE TABLE salary_structures (
                id INTEGER PRIMARY KEY AUTO_INCREMENT, position_id INT NULL,
                salary_component_id INT NULL, unit_id INT NULL, context TEXT NULL,
                base_value REAL NULL, calculation_type TEXT NULL, multiplier REAL NULL,
                effective_from TEXT NULL, effective_to TEXT NULL)');
        $q('CREATE TABLE kpi_components (
                id INT PRIMARY KEY, code TEXT NULL, name TEXT NULL,
                type TEXT NULL, is_active INT NULL)');
        $q('CREATE TABLE kpi_weights (
                id INTEGER PRIMARY KEY AUTO_INCREMENT, kpi_component_id INT NULL,
                position_id INT NULL, weight REAL NULL, weight_group TEXT NULL,
                effective_from TEXT NULL, effective_to TEXT NULL)');
        $q('CREATE TABLE kpi_targets (
                id INTEGER PRIMARY KEY AUTO_INCREMENT, kpi_component_id INT NULL,
                unit_id INT NULL, position_id INT NULL, context TEXT NULL,
                target_value REAL NULL, effective_from TEXT NULL, effective_to TEXT NULL)');
        $q('CREATE TABLE kpi_evaluations (
                id INTEGER PRIMARY KEY AUTO_INCREMENT, employee_id INT NULL,
                kpi_component_id INT NULL, evaluator_id INT NULL,
                evaluation_date TEXT NULL, raw_score REAL NULL,
                period_year INT NULL, period_month INT NULL)');
        $q('CREATE TABLE kpi_attendance_detail (id INTEGER PRIMARY KEY AUTO_INCREMENT, evaluation_id INT NULL)');
        $q('CREATE TABLE kpi_attendance_off (
                id INTEGER PRIMARY KEY AUTO_INCREMENT, employee_id INT NULL,
                evaluation_date TEXT NULL, period_month INT NULL,
                period_year INT NULL, evaluator_id INT NULL)');
    }

    private function sebarData(): void
    {
        $this->db->table('unit')->insertBatch([
            [
                'idunit' => self::UNIT, 'NAMA_UNIT' => 'ICLEAR Unit Test',
                'LOGO' => 'logo.png', 'JALAN_UNIT' => 'Jl. Test',
                'KABUPATEN_UNIT' => 'Banyuwangi', 'jenis' => 'pribadi',
                'is_trial' => 0, 'is_operational' => 1,
            ],
            [
                'idunit' => self::UNIT_LAIN, 'NAMA_UNIT' => 'ICLEAR Unit Lain',
                'LOGO' => 'logo.png', 'JALAN_UNIT' => 'Jl. Lain',
                'KABUPATEN_UNIT' => 'Jember', 'jenis' => 'pribadi',
                'is_trial' => 0, 'is_operational' => 1,
            ],
            [
                'idunit' => self::UNIT_KOSONG, 'NAMA_UNIT' => 'ICLEAR Unit Kosong',
                'LOGO' => 'logo.png', 'JALAN_UNIT' => 'Jl. Kosong',
                'KABUPATEN_UNIT' => 'Situbondo', 'jenis' => 'pribadi',
                'is_trial' => 0, 'is_operational' => 1,
            ],
        ]);
        $this->db->table('jabatan')->insertBatch([
            ['ID_JABATAN' => 40, 'NAMA_JABATAN' => 'SPV', 'ROLES_JABATAN' => '[]'],
            ['ID_JABATAN' => 41, 'NAMA_JABATAN' => 'Kepala Toko', 'ROLES_JABATAN' => '[]'],
        ]);
        $this->db->table('akun')->insertBatch([
            [
                'ID_AKUN' => self::PEGAWAI, 'ID_UNIT' => self::UNIT,
                'ID_JABATAN' => 41, 'NAMA_AKUN' => 'Pegawai Test',
                'NOID' => 'NIP-900', 'ROLES' => '[]', 'ALAMAT' => 'Probolinggo',
                'TERIMA_GAJI' => 1, 'STATUS_PEGAWAI' => 1, 'deleted' => null,
            ],
            [
                'ID_AKUN' => self::SPV, 'ID_UNIT' => self::UNIT,
                'ID_JABATAN' => 40, 'NAMA_AKUN' => 'SPV Test',
                'NOID' => 'NIP-901', 'ROLES' => '[]', 'ALAMAT' => 'Probolinggo',
                'TERIMA_GAJI' => 0, 'STATUS_PEGAWAI' => 1, 'deleted' => null,
            ],
            [
                'ID_AKUN' => self::PEGAWAI_WILAYAH, 'ID_UNIT' => self::UNIT,
                'ID_JABATAN' => 41, 'NAMA_AKUN' => 'Karyawan Wilayah',
                'NOID' => 'NIP-902', 'ROLES' => '[]', 'ALAMAT' => 'Probolinggo',
                'TERIMA_GAJI' => 1, 'STATUS_PEGAWAI' => 1, 'deleted' => null,
            ],
            [
                'ID_AKUN' => self::PEGAWAI_LUAR, 'ID_UNIT' => self::UNIT_LAIN,
                'ID_JABATAN' => 41, 'NAMA_AKUN' => 'Karyawan Unit Lain',
                'NOID' => 'NIP-903', 'ROLES' => '[]', 'ALAMAT' => 'Jember',
                'TERIMA_GAJI' => 1, 'STATUS_PEGAWAI' => 1, 'deleted' => null,
            ],
            [
                'ID_AKUN' => self::SPV_KOSONG, 'ID_UNIT' => self::UNIT_KOSONG,
                'ID_JABATAN' => 40, 'NAMA_AKUN' => 'SPV Tanpa Karyawan',
                'NOID' => 'NIP-904', 'ROLES' => '[]', 'ALAMAT' => 'Situbondo',
                'TERIMA_GAJI' => 0, 'STATUS_PEGAWAI' => 1, 'deleted' => null,
            ],
        ]);
        $this->db->table('spv_units')->insertBatch([
            ['spv_id' => self::SPV, 'unit_id' => self::UNIT],
            ['spv_id' => self::SPV_KOSONG, 'unit_id' => self::UNIT_KOSONG],
        ]);
        $this->db->table('menu')->insert([
            'idmenu' => 1, 'urutan' => 1, 'nama_menu' => 'Dashboard',
            'roles' => '[]', 'url' => 'dashboard', 'show_menu' => 1,
        ]);

        $this->db->table('salary_components')->insertBatch([
            ['id' => 1, 'code' => 'GAJI_POKOK', 'name' => 'Gaji Pokok', 'type' => 'base', 'is_active' => 1],
        ]);
        $this->db->table('salary_structures')->insert([
            'position_id' => 41, 'salary_component_id' => 1, 'unit_id' => null,
            'base_value' => 1000000, 'calculation_type' => 'fixed',
            'effective_from' => '2026-01-01', 'effective_to' => null,
        ]);

        // Lembur +100rb, bon -40rb, kasbon -25rb pada Oktober 2026.
        $this->db->table('kas_keluar')->insertBatch([
            ['tanggal' => '2026-10-10', 'kategori_idkategori' => 10, 'deskripsi' => 'LEMBUR', 'jumlah' => 100000, 'penerima' => (string) self::PEGAWAI, 'idunit' => self::UNIT],
            ['tanggal' => '2026-10-11', 'kategori_idkategori' => 10, 'deskripsi' => 'BON', 'jumlah' => 40000, 'penerima' => (string) self::PEGAWAI, 'idunit' => self::UNIT],
        ]);
        $this->db->table('hutang_piutang')->insert([
            'deleted' => 0, 'scope' => 'active', 'sumber_tipe' => 'kasbon',
            'pihak_tipe' => 'pegawai', 'pihak_id' => self::PEGAWAI,
            'status' => 'belum', 'sisa' => 25000, 'unit_id' => self::UNIT,
        ]);
        $this->db->table('payroll_adjustment')->insertBatch([
            ['employee_id' => self::PEGAWAI, 'unit_id' => self::UNIT, 'period' => '2026-10', 'jenis' => 'potongan', 'jumlah' => 700000, 'keterangan' => 'SP1', 'created_by' => self::PEGAWAI],
            ['employee_id' => self::PEGAWAI, 'unit_id' => self::UNIT, 'period' => '2026-10', 'jenis' => 'bonus', 'jumlah' => 200000, 'keterangan' => 'Bonus kinerja', 'created_by' => self::PEGAWAI],
        ]);
    }

    private function sesi(int $idAkun = self::PEGAWAI, int $idJabatan = 41, int $idUnit = self::UNIT): void
    {
        $this->withSession([
            'logged_in'    => true,
            'ID_AKUN'      => $idAkun,
            'ID_UNIT'      => $idUnit,
            'ID_JABATAN'   => $idJabatan,
            'NAMA'         => 'Tester',
            'NAMA_JABATAN' => $idJabatan === 40 ? 'SPV' : 'Kepala Toko',
            'EMAIL'        => 'tester@example.com',
        ]);
    }

    private function angka(string $html, string $pola, string $label): int
    {
        $this->assertMatchesRegularExpression($pola, $html, $label . ' tidak ditemukan');
        preg_match($pola, $html, $m);

        return (int) str_replace('.', '', $m[1]);
    }

    public function testPeriodeDibayarMemakaiPotonganKasbonTersimpan(): void
    {
        $this->sesi();

        // Kasbon sudah dilunasi saat payroll dibayar: sisa outstanding 0,
        // tetapi payroll periode Oktober menyimpan potongan 25.000.
        $this->db->table('hutang_piutang')
            ->where('pihak_id', self::PEGAWAI)
            ->update(['sisa' => 0, 'status' => 'lunas']);
        $this->db->table('finance_payroll')->insert([
            'pegawai_id' => self::PEGAWAI, 'unit_id' => self::UNIT,
            'status' => 'dibayar', 'due_date' => '2026-10-31',
            'potongan_kasbon' => 25000,
        ]);

        $slip = (string) $this->get(
            'penilaian/slip_gaji/' . self::PEGAWAI . '?bulan=10&tahun=2026',
        )->getBody();
        $bersih = $this->angka(
            $slip,
            '/PENERIMAAN BERSIH \(A-B\).*?Rp([\d.]+)/s',
            'PENERIMAAN BERSIH (A-B)',
        );

        $this->assertSame(25000, $this->angka(
            $slip,
            '/Kasbon<\/td>\s*<td>\s*Rp([\d.]+)/s',
            'Kasbon',
        ));
        $this->assertSame(885000, $bersih, 'kasbon tersimpan harus dipotong');
    }

    public function testPeriodeDibayarTanpaPotonganKasbonTidakMemakaiSisaOutstanding(): void
    {
        $this->sesi();

        // Payroll sudah dibayar tanpa potongan kasbon (mis. kasbon baru muncul
        // setelahnya). Sisa outstanding tidak boleh dipotong lagi ke periode itu.
        $this->db->table('finance_payroll')->insert([
            'pegawai_id' => self::PEGAWAI, 'unit_id' => self::UNIT,
            'status' => 'dibayar', 'due_date' => '2026-10-31',
            'potongan_kasbon' => 0,
        ]);

        $slip = (string) $this->get(
            'penilaian/slip_gaji/' . self::PEGAWAI . '?bulan=10&tahun=2026',
        )->getBody();
        $bersih = $this->angka(
            $slip,
            '/PENERIMAAN BERSIH \(A-B\).*?Rp([\d.]+)/s',
            'PENERIMAAN BERSIH (A-B)',
        );

        $this->assertSame(0, $this->angka(
            $slip,
            '/Kasbon<\/td>\s*<td>\s*Rp([\d.]+)/s',
            'Kasbon',
        ));
        $this->assertSame(910000, $bersih, 'sisa outstanding tidak boleh dipotong ulang');
    }

    public function testTakeHomePayEstimasiSamaDenganPenerimaanBersihSlip(): void
    {
        $this->sesi();

        $html = (string) $this->get(
            'penilaian_kinerja?bulan=10&tahun=2026&karyawan=' . self::PEGAWAI,
        )->getBody();
        $estimasi = $this->angka(
            $html,
            '/Take Home Pay \(Estimasi\)<\/span>\s*<h1[^>]*>\s*Rp\s*([\d.]+)/s',
            'Take Home Pay (Estimasi)',
        );

        $slip = (string) $this->get(
            'penilaian/slip_gaji/' . self::PEGAWAI . '?bulan=10&tahun=2026',
        )->getBody();
        $bersih = $this->angka(
            $slip,
            '/PENERIMAAN BERSIH \(A-B\).*?Rp([\d.]+)/s',
            'PENERIMAAN BERSIH (A-B)',
        );

        // 1.000.000 pokok + 350.000 penempatan + 100.000 lembur + 200.000 bonus
        // - 40.000 bon - 25.000 kasbon - 700.000 potongan SP.
        $this->assertSame(885000, $bersih, 'patokan slip berubah');
        $this->assertSame($bersih, $estimasi, 'estimasi THP harus sama dengan slip');

        // Keterangan potongan/bonus dari halaman payroll ikut tercetak.
        $this->assertStringContainsString('Bonus: Bonus kinerja', $slip);
        $this->assertStringContainsString('Potongan: SP1', $slip);

        // Rincian: lembur & bonus masuk, potongan digabung dengan detailnya.
        $this->assertSame(100000, $this->angka(
            $html,
            '/Lembur<\/span>\s*<h6[^>]*>\s*\+\s*Rp\s*([\d.]+)/s',
            'Rincian Lembur',
        ));
        $this->assertSame(200000, $this->angka(
            $html,
            '/Bonus<\/span>\s*<h6[^>]*>\s*\+\s*Rp\s*([\d.]+)/s',
            'Rincian Bonus',
        ));
        $this->assertSame(765000, $this->angka(
            $html,
            '/Potongan Pegawai<\/span>\s*<h6[^>]*>\s*[−-]\s*Rp\s*([\d.]+)/su',
            'Potongan Pegawai',
        ));
        $this->assertMatchesRegularExpression(
            '/Bon Rp 40\.000 · Kasbon Rp 25\.000 · Potongan Rp 700\.000/',
            $html,
            'rincian bon, kasbon & potongan harus terlihat',
        );
    }

    public function testSpvHanyaMelihatWilayahDanTanpaAngkaGaji(): void
    {
        $this->sesi(self::SPV, 40, self::UNIT);

        // Minta karyawan unit lain: harus jatuh ke karyawan wilayah SPV.
        $html = (string) $this->get(
            'penilaian_kinerja?bulan=10&tahun=2026&karyawan=' . self::PEGAWAI_LUAR,
        )->getBody();

        $this->assertStringContainsString('value="' . self::PEGAWAI . '" selected', $html);
        $this->assertStringNotContainsString('value="' . self::PEGAWAI_LUAR . '"', $html);
        $this->assertStringNotContainsString('Karyawan Unit Lain', $html);
        $this->assertStringContainsString('Rincian Omset Cabang', $html);
        $this->assertStringContainsString('ICLEAR Unit Test', $html, 'omset wilayah sendiri harus tampil');
        $this->assertStringNotContainsString('ICLEAR Unit Lain', $html, 'omset cabang luar wilayah bocor');

        $this->assertStringContainsString('Skor Kinerja', $html);
        $this->assertStringContainsString('Detail Penilaian Kinerja (KPI)', $html);
        $this->assertStringNotContainsString('Gaji Pokok', $html);
        $this->assertStringNotContainsString('Tunj. Kinerja', $html);
        $this->assertStringNotContainsString('Take Home Pay', $html);
        $this->assertStringNotContainsString('Cetak Slip Gaji', $html);
    }

    public function testSpvMelihatGajiSaatKpiSendiri(): void
    {
        $this->sesi(self::SPV, 40, self::UNIT);

        $html = (string) $this->get(
            'penilaian_kinerja?bulan=10&tahun=2026&karyawan=' . self::SPV,
        )->getBody();

        $this->assertStringContainsString('value="' . self::SPV . '" selected', $html);
        $this->assertStringContainsString('Skor Kinerja', $html);
        $this->assertStringContainsString('Gaji Pokok', $html);
        $this->assertStringContainsString('Take Home Pay (Estimasi)', $html);
        $this->assertStringContainsString('Cetak Slip Gaji Resmi', $html);
    }

    public function testSpvTanpaKaryawanTetapMelihatKpiSendiri(): void
    {
        $this->sesi(self::SPV_KOSONG, 40, self::UNIT_KOSONG);

        $html = (string) $this->get('penilaian_kinerja?bulan=10&tahun=2026')->getBody();

        // Diri sendiri tetap masuk daftar walau wilayah binaan kosong.
        $this->assertStringContainsString('value="' . self::SPV_KOSONG . '" selected', $html);
        $this->assertStringContainsString('Take Home Pay (Estimasi)', $html);
    }

    public function testSpvDitolakDariHalamanGajiDanSlipKaryawanLain(): void
    {
        $this->sesi(self::SPV, 40, self::UNIT);

        $this->get('gaji')->assertRedirectTo(base_url('penilaian_kinerja'));

        $this->get(
            'penilaian/slip_gaji/' . self::PEGAWAI_WILAYAH . '?bulan=10&tahun=2026',
        )->assertRedirectTo(base_url('penilaian_kinerja'));

        $this->get(
            'penilaian/slip_gaji/' . self::SPV . '?bulan=10&tahun=2026',
        )->assertStatus(200);
    }

    public function testSlipNovemberMenghitungLemburDariRosterFull(): void
    {
        $this->sesi();

        foreach (['2026-11-03', '2026-11-04'] as $tanggal) {
            $this->db->table('presensi_roster')->insert([
                'akun_idakun' => self::PEGAWAI, 'tanggal' => $tanggal,
                'shift' => 'FULL', 'unit_idunit' => self::UNIT,
            ]);
        }

        $this->db->table('kas_keluar')->insert([
            'tanggal' => '2026-11-10', 'kategori_idkategori' => 10,
            'deskripsi' => 'LEMBUR', 'jumlah' => 999000,
            'penerima' => (string) self::PEGAWAI, 'idunit' => self::UNIT,
        ]);

        $slip = (string) $this->get(
            'penilaian/slip_gaji/' . self::PEGAWAI . '?bulan=11&tahun=2026',
        )->getBody();

        $this->assertSame(
            70000,
            $this->angka($slip, '/Lembur<\/td>\s*<td>\s*Rp([\d.]+)/s', 'Lembur'),
            'lembur November dari 2 roster FULL, bukan 999.000 manual',
        );
    }

    public function testSlipOktoberTetapMemakaiKasKeluar(): void
    {
        $this->sesi();

        $slip = (string) $this->get(
            'penilaian/slip_gaji/' . self::PEGAWAI . '?bulan=10&tahun=2026',
        )->getBody();

        $this->assertSame(100000, $this->angka($slip, '/Lembur<\/td>\s*<td>\s*Rp([\d.]+)/s', 'Lembur'));
    }
}
