<?php

namespace Tests\Support;

use App\Controllers\MutasiStok;
use App\Libraries\ModeKasBank;
use App\Models\ModelHutangPiutang;
use App\Models\ModelPembayaranHutangPiutang;
use App\Models\ModelTransaksiKasBank;
use App\Services\Finance\FinanceScopeService;
use App\Services\Finance\HutangPiutangService;
use App\Services\Finance\KasBankSetorTarikService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Feature test modul Kas & Bank: duplikat submit transfer / antar unit,
 * reversal hanya via POST, dan update kas masuk/keluar dalam satu transaksi
 * (posting ikut di-refresh, idempotent).
 *
 * Catatan: AuthFilter.after() menutup koneksi shared tiap request, jadi setiap
 * query verifikasi dibuat via koneksi fresh + reconnect agar deterministik.
 */
class KasBankControllerTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    protected $db;

    private string $tglCutoff;
    private string $tglBankCutoff;
    private string $tglMulai;
    private string $tglBerikut;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tglCutoff  = FinanceScopeService::kasBankCutoffDate();
        $this->tglBankCutoff = FinanceScopeService::bankCutoffDate();
        // Tanggal transaksi test harus >= periode BANK juga: semua transfer di
        // sini menyentuh rekening BANK, dan movement BANK sebelum cut-off bank
        // sudah terserap di statement.
        $this->tglMulai   = max(
            FinanceScopeService::kasBankPeriodeMulaiDate(),
            FinanceScopeService::bankPeriodeMulaiDate()
        );
        $this->tglBerikut = date('Y-m-d', strtotime($this->tglMulai . ' +1 day'));
        $this->db = \Config\Database::connect();
        $this->buatSkema();
        $this->sebarData();
    }

    protected function buatSkema(): void
    {
        $q = function (string $sql): void { $this->db->query($sql); };

        // Di database test yang sudah menjalankan migrasi, hpp_barang adalah
        // VIEW. DROP TABLE tidak menghapus view, dan view itu menahan drop
        // tabel induknya, jadi hapus eksplisit sebelum daftar drop.
        $q('DROP VIEW IF EXISTS db_hpp_barang');

        // Database test lokal bisa berisi tabel modul lain yang ber-FK ke
        // db_unit/db_akun. Matikan pengecekan FK saat membersihkan skema.
        $q('SET FOREIGN_KEY_CHECKS=0');

        foreach ([
            'db_transaksi_kas_bank',
            'db_pembayaran_hutang_piutang',
            'db_kompensasi_hutang_piutang',
            'db_akun_kas_bank',
            'db_alokasi_saldo_kas_bank',
            'db_saldo_awal_kas_bank',
            'db_hutang_piutang',
            'db_kas_masuk',
            'db_kas_keluar',
            'db_bank',
            'db_akun',
            'db_unit',
            'db_spv_units',
            'db_mutasi',
            'db_detail_mutasi',
            'db_hpp_barang',
            'db_hpp_unit',
            'db_harga_jual_unit',
            'db_barang',
            // Tabel pendukung BaseController ikut di-drop supaya skema test
            // selalu sama dengan yang ditulis di bawah. Kalau tidak, tabel versi
            // lama dari run sebelumnya bertahan karena dipakai CREATE IF NOT EXISTS
            // dan test gagal dengan "Unknown column" yang menyesatkan.
            'db_stok_barang',
            'db_stok_awal',
            'db_service',
            'db_penjualan',
            'db_opening_kas',
            'db_pelanggan',
            'db_jabatan',
            'db_jurnal',
            'db_template_jurnal',
            'db_kategori_kas',
            'db_pembelian',
            'db_pembayaran_hutang',
            'db_suplier',
            'db_no_akun',
        ] as $tabel) {
            $q('DROP TABLE IF EXISTS ' . $tabel);
        }

        $q('SET FOREIGN_KEY_CHECKS=1');

        // LOGO dipakai inc/left_vertical.php saat merender halaman. Tanpa kolom
        // ini, test yang me-render view (bukan hanya POST) gagal di baris view.
        $q('CREATE TABLE db_unit (idunit INTEGER PRIMARY KEY AUTO_INCREMENT, NAMA_UNIT TEXT NULL, LOGO TEXT NULL, is_operational INT NULL DEFAULT 1, is_trial INT NULL DEFAULT 0)');
        $q('CREATE TABLE db_bank (idbank VARCHAR(20) PRIMARY KEY, jenis_bank TEXT NULL, nama_bank TEXT NULL, atas_nama TEXT NULL, norek TEXT NULL, isppn INT NULL, gambar_qris TEXT NULL)');
        $q('CREATE TABLE db_akun (ID_AKUN INT PRIMARY KEY, ID_UNIT INT NULL, ID_JABATAN INT NULL, NAMA_AKUN TEXT NULL, ROLES TEXT NULL)');
        $q('CREATE TABLE db_akun_kas_bank (
                idakun_kas_bank INTEGER PRIMARY KEY AUTO_INCREMENT,
                unit_id INT NULL, tipe TEXT NULL, nama_akun TEXT NULL,
                bank_idbank TEXT NULL, no_akun_coa TEXT NULL, status TEXT NULL,
                is_shared TINYINT(1) DEFAULT 0,
                -- wajib: KasBankScopeService memfilter kolom ini untuk membedakan
                -- Finance/HO dari SHARED biasa.
                is_finance_ho TINYINT(1) DEFAULT 0,
                created_by INT NULL, created_at TEXT NULL, updated_at TEXT NULL)');
        // `status` menandai statement sudah diverifikasi Finance atau masih
        // placeholder. Tanpa kolom ini, service tidak bisa membedakan "rekening
        // memang nol" dari "saldo belum diisi".
        $q('CREATE TABLE db_saldo_awal_kas_bank (
                id INTEGER PRIMARY KEY AUTO_INCREMENT,
                akun_kas_bank_id INT NULL, tanggal TEXT NULL, saldo REAL NULL,
                keterangan TEXT NULL, status TEXT DEFAULT \'BELUM_VERIFIKASI\',
                input_by INT NULL, created_at TEXT NULL, updated_at TEXT NULL)');
        $q('CREATE TABLE db_alokasi_saldo_kas_bank (
                id INTEGER PRIMARY KEY AUTO_INCREMENT,
                akun_kas_bank_id INT NULL, unit_id INT NULL, nominal REAL NULL,
                keterangan TEXT NULL, input_by INT NULL, created_at TEXT NULL, updated_at TEXT NULL)');
        $q('CREATE TABLE db_transaksi_kas_bank (
                idtransaksi INTEGER PRIMARY KEY AUTO_INCREMENT,
                tanggal TEXT NULL, unit_id INT NULL, akun_kas_bank_id INT NULL,
                jenis TEXT NULL, arah TEXT NULL, jumlah REAL NULL, akun_tujuan_id INT NULL,
                transfer_ref TEXT NULL, submission_key VARCHAR(64) NULL, sumber_tipe TEXT NULL, sumber_id INT NULL,
                keterangan TEXT NULL, bukti TEXT NULL, input_by INT NULL,
                created_at TEXT NULL, updated_at TEXT NULL)');
        $q('ALTER TABLE db_transaksi_kas_bank ADD UNIQUE KEY uniq_tkb_submission (submission_key)');
        $q('CREATE TABLE db_hutang_piutang (
                id INTEGER PRIMARY KEY AUTO_INCREMENT,
                kode TEXT NULL, jenis TEXT NULL, sumber_tipe TEXT NULL, sumber_id INT NULL,
                is_projection INT NULL, pihak_tipe TEXT NULL, pihak_id INT NULL,
                lawan_unit_id INT NULL, nama_pihak TEXT NULL, tanggal TEXT NULL,
                jatuh_tempo TEXT NULL, uraian TEXT NULL, total REAL NULL, total_dibayar REAL NULL,
                sisa REAL NULL, status TEXT NULL, keterangan TEXT NULL, unit_id INT NULL,
                input_by INT NULL, deleted INT DEFAULT 0, created_at TEXT NULL, updated_at TEXT NULL,
                scope TEXT NULL DEFAULT \'active\', cutoff_closed_at TEXT NULL,
                cutoff_closed_by INT NULL, cutoff_reason TEXT NULL,
                tanggal_settlement_legacy TEXT NULL, legacy_dibatalkan_at TEXT NULL,
                sisa_legacy_sebelum REAL NULL, legacy_dibatalkan_by INT NULL,
                legacy_alasan_pembatalan TEXT NULL)');
        $q('CREATE TABLE db_pembayaran_hutang_piutang (
                id INTEGER PRIMARY KEY AUTO_INCREMENT,
                hutang_piutang_id INT NULL, tanggal_bayar TEXT NULL, jumlah_bayar REAL NULL,
                bayar_tunai REAL NULL, bayar_bank REAL NULL, bank_idbank TEXT NULL,
                sumber TEXT NULL, referensi_tipe TEXT NULL, referensi_id INT NULL,
                keterangan TEXT NULL, input_by INT NULL, created_at TEXT NULL, updated_at TEXT NULL)');
        // Referensi yang sama dipakai DUA posisi (hutang + piutang pasangan),
        // jadi uniqueness harus per posisi — sama dengan migration produksi.
        $q('CREATE UNIQUE INDEX uniq_php_referensi ON db_pembayaran_hutang_piutang
                (sumber, referensi_tipe, referensi_id, hutang_piutang_id)');
        // Dipakai HutangPiutangService::getKompensasi() saat detail H/P dirender.
        $q('CREATE TABLE db_kompensasi_hutang_piutang (
                id INTEGER PRIMARY KEY AUTO_INCREMENT, tanggal TEXT NULL,
                hutang_piutang_id INT NULL, piutang_piutang_id INT NULL,
                jumlah REAL NULL, pihak_tipe TEXT NULL, pihak_id INT NULL,
                keterangan TEXT NULL, input_by INT NULL, created_at TEXT NULL, updated_at TEXT NULL)');
        $q('CREATE TABLE db_kas_masuk (
                idkas_masuk INTEGER PRIMARY KEY AUTO_INCREMENT,
                tanggal TEXT NULL, kategori_idkategori INT NULL, no_akun TEXT NULL,
                deskripsi TEXT NULL, jumlah REAL NULL, jenis TEXT NULL, penerima TEXT NULL,
                idbank TEXT NULL, idunit INT NULL, created_on TEXT NULL, updated_on TEXT NULL)');
        $q('CREATE TABLE db_kas_keluar (
                idkas_keluar INTEGER PRIMARY KEY AUTO_INCREMENT,
                tanggal TEXT NULL, kategori_idkategori INT NULL, no_akun TEXT NULL,
                deskripsi TEXT NULL, jumlah REAL NULL, jenis TEXT NULL, penerima TEXT NULL,
                idbank TEXT NULL, idunit INT NULL, created_on TEXT NULL, updated_on TEXT NULL)');

        // Tabel pendukung yang dipakai BaseController.initController (notifikasi stok/service)
        // pada setiap request. Dibuat minimal agar FeatureTest tidak gagal.
        $q('CREATE TABLE IF NOT EXISTS db_stok_barang (
                idbarang INT NOT NULL, id_unit INT NULL, stok_akhir REAL NULL, stok_minimum REAL NULL,
                PRIMARY KEY (idbarang, id_unit))');
        $q('CREATE TABLE IF NOT EXISTS db_stok_awal (
                idstok_awal INTEGER PRIMARY KEY AUTO_INCREMENT,
                barang_idbarang INT NULL, satuan_terkecil TEXT NULL)');
        // tanggal_selesai / tanggal_bisa_diambil WAJIB ada: BaseController.initController
        // memanggil ServiceModel->getExpiredService() pada setiap request, dan
        // query itu memfilter kedua kolom itu. Tanpa keduanya semua controller
        // test gagal dengan "Unknown column".
        $q('CREATE TABLE IF NOT EXISTS db_service (
                id_service INT PRIMARY KEY, idservice INT NULL, no_service TEXT NULL, status_service INT NULL,
                pelanggan_id_pelanggan INT NULL, unit_idunit INT NULL,
                tanggal_selesai TEXT NULL, tanggal_bisa_diambil TEXT NULL,
                created_at TEXT NULL)');
        $q('CREATE TABLE IF NOT EXISTS db_pelanggan (id_pelanggan INT PRIMARY KEY, nama TEXT NULL)');
        $q('CREATE TABLE IF NOT EXISTS db_jabatan (ID_JABATAN INT PRIMARY KEY, NAMA_JABATAN TEXT NULL, ROLES_JABATAN TEXT NULL)');
        // Sidebar (inc/left_vertical.php -> Core::get_menu_show/get_role) dan
        // template.php membaca tabel ini. Wajib ada hanya untuk test yang
        // me-render halaman; test POST tidak menyentuhnya.
        $q('CREATE TABLE IF NOT EXISTS db_menu (
                idmenu INTEGER PRIMARY KEY AUTO_INCREMENT, urutan INT NULL,
                nama_menu TEXT NULL, roles TEXT NULL, url TEXT NULL,
                show_menu INT NULL, sub INT NULL, parent INT NULL,
                utama INT NULL, categories INT NULL, icon TEXT NULL,
                manualbook TEXT NULL)');
        $q("INSERT INTO db_jabatan (ID_JABATAN, NAMA_JABATAN, ROLES_JABATAN)
            VALUES (1, 'Root', '[1]'), (35, 'Admin Cabang', '[1]')");
        $q('CREATE TABLE IF NOT EXISTS db_spv_units (spv_id INT NULL, unit_id INT NULL)');
        $q('CREATE TABLE IF NOT EXISTS db_no_akun (no_akun TEXT NULL, nama_akun TEXT NULL, jenis_akun TEXT NULL)');
        // Opening KAS hidup di tabel sendiri (bukan db_saldo_awal_kas_bank) dan
        // WAJUNYA status TERVERIFIKASI di tanggal cut-off.|posisiUnit() untuk
        // rekening KAS membacanya dari sini, jadi tanpa tabel ini leg KELUAR
        // dari laci selalu terlihat Rp0 dan `cekTarikUnit()` menolaknya.
        $q('CREATE TABLE db_opening_kas (
                id INTEGER PRIMARY KEY AUTO_INCREMENT,
                akun_kas_bank_id INT NULL, unit_id INT NULL, tanggal TEXT NULL,
                opening BIGINT NULL, real_cash BIGINT NULL, selisih BIGINT NULL,
                status VARCHAR(32) NOT NULL DEFAULT \'BELUM_VERIFIKASI\',
                keterangan TEXT NULL, input_by INT NULL, verifikasi_by INT NULL,
                verifikasi_at TEXT NULL, created_at TEXT NULL, updated_at TEXT NULL)');
        $q('CREATE TABLE db_mutasi (
                idmutasi INTEGER PRIMARY KEY AUTO_INCREMENT,
                no_nota_mutasi TEXT NULL, tanggal_kirim TEXT NULL, tanggal_terima TEXT NULL,
                status TEXT NULL, kirim_idunit INT NULL, terima_idunit INT NULL,
                input_by INT NULL, created_on TEXT NULL, updated_on TEXT NULL,
                batal_oleh INT NULL, batal_at TEXT NULL, batal_alasan TEXT NULL)');
        $q('CREATE TABLE db_detail_mutasi (
                iddetail_mutasi INTEGER PRIMARY KEY AUTO_INCREMENT,
                mutasi_idmutasi INT NULL, tanggal_kirim TEXT NULL, tanggal_terima TEXT NULL,
                jumlah_kirim REAL NULL, jumlah_terima REAL NULL,
                satuan TEXT NULL, harga_mutasi REAL NULL, hpp_barang REAL NULL, barang_idbarang INT NULL,
                kirim_idunit INT NULL, terima_idunit INT NULL,
                harga_beli REAL NULL, harga_jual REAL NULL)');
        $q('CREATE TABLE db_hpp_barang (idbarang INTEGER PRIMARY KEY, hpp REAL NULL)');
        $q('CREATE TABLE db_hpp_unit (
                id INTEGER PRIMARY KEY AUTO_INCREMENT,
                barang_idbarang INT NOT NULL, unit_idunit INT NOT NULL,
                hpp REAL NULL, UNIQUE KEY (barang_idbarang, unit_idunit))');
        $q('CREATE TABLE db_harga_jual_unit (
                id INTEGER PRIMARY KEY AUTO_INCREMENT,
                barang_idbarang INT NOT NULL, unit_idunit INT NOT NULL,
                harga_jual REAL NULL, UNIQUE KEY (barang_idbarang, unit_idunit))');
        $q('CREATE TABLE db_barang (
                idbarang INTEGER PRIMARY KEY, nama_barang TEXT NULL,
                harga REAL NULL, harga_beli REAL NULL)');
        // Cash In/Out mirror (KasBankSourceMovement) menjumlahkan penjualan.
        // Tanpa kolom ini test gagal "Unknown column" yang menyesatkan.
        // db_service sudah dibuat di atas; hanya kurang bayar_tunai/
        // harus_dibayar yang dipakai mirror Cash In.
        $q('CREATE TABLE db_penjualan (
                idpenjualan INTEGER PRIMARY KEY AUTO_INCREMENT,
                kode_invoice TEXT NULL, tanggal TEXT NULL, unit_idunit INT NULL,
                bayar_tunai REAL NULL, bayar_bank REAL NULL, total REAL NULL)');
        $q('ALTER TABLE db_service ADD COLUMN bayar_tunai REAL NULL');
        $q('ALTER TABLE db_service ADD COLUMN harus_dibayar REAL NULL');
        $q('CREATE TABLE db_jurnal (
                idjurnal INTEGER PRIMARY KEY AUTO_INCREMENT,
                tanggal TEXT NULL, no_akun TEXT NULL, nama_akun TEXT NULL,
                debet REAL NULL, kredit REAL NULL, keterangan TEXT NULL,
                id_referensi INT NULL, tabel_referensi TEXT NULL,
                id_unit INT NULL, id_akun INT NULL)');

        // Dipakai alur baru pembayaran hutang -> kas_keluar TEMPO + jurnal.
        $q('CREATE TABLE db_kategori_kas (
                idkategori_kas INTEGER PRIMARY KEY AUTO_INCREMENT,
                kategori TEXT NULL, kode_template_jurnal TEXT NULL,
                jenis_kas TEXT NULL)');
        $q('CREATE TABLE db_template_jurnal (
                idtemplate_jurnal INTEGER PRIMARY KEY AUTO_INCREMENT,
                kode_template TEXT NULL, no_akun TEXT NULL, nama_akun TEXT NULL,
                debet_kredit TEXT NULL, array_value INT NULL, keterangan TEXT NULL)');

        // Siklus hutang: dipakai test A1 insert_cicilan (payment + status lunas
        // + ledger harus satu transaksi).
        $q('CREATE TABLE db_pembelian (
                idpembelian INTEGER PRIMARY KEY AUTO_INCREMENT,
                unit_idunit INT NULL, no_nota TEXT NULL, no_nota_supplier TEXT NULL,
                tanggal TEXT NULL, tanggal_masuk TEXT NULL,
                jatuh_tempo TEXT NULL, total REAL NULL, total_transaksi REAL NULL,
                sisa REAL NULL, suplier_id_suplier INT NULL,
                total_bayar REAL NULL, bayar REAL NULL,
                bayar_tunai REAL NULL, bayar_bank REAL NULL, status TEXT NULL)');
        $q('CREATE TABLE db_suplier (
                id_suplier INTEGER PRIMARY KEY AUTO_INCREMENT,
                nama_suplier TEXT NULL, alamat TEXT NULL, no_hp TEXT NULL,
                deleted INT NULL, unit_idunit INT NULL)');
        $q('CREATE TABLE db_pembayaran_hutang (
                idpembayaran_hutang INTEGER PRIMARY KEY AUTO_INCREMENT,
                tanggal_bayar TEXT NULL, bayar REAL NULL,
                bayar_tunai REAL NULL, bayar_bank REAL NULL,
                bank_idbank TEXT NULL, pembelian_idpembelian INT NULL,
                sisa_hutang REAL NULL, input_by INT NULL)');
    }

    protected function sebarData(): void
    {
        $q = function (string $sql): void { $this->db->query($sql); };

        foreach ([
            'db_transaksi_kas_bank',
            'db_pembayaran_hutang_piutang',
            'db_kompensasi_hutang_piutang',
            'db_akun_kas_bank',
            'db_alokasi_saldo_kas_bank',
            'db_saldo_awal_kas_bank',
            'db_hutang_piutang',
            'db_kas_masuk',
            'db_kas_keluar',
            'db_bank',
            'db_akun',
            'db_unit',
            'db_spv_units',
            'db_mutasi',
            'db_detail_mutasi',
            'db_hpp_barang',
            'db_hpp_unit',
            'db_harga_jual_unit',
            'db_barang',
            'db_opening_kas',
            'db_suplier',
        ] as $tabel) {
            $q('DELETE FROM ' . $tabel);
        }

        $q("INSERT INTO db_suplier (id_suplier, nama_suplier, deleted) VALUES (5, 'PT Contoh', 0)");

        $q("INSERT INTO db_unit (idunit, NAMA_UNIT) VALUES (1, 'Unit A'), (2, 'Unit B')");
        $q("INSERT INTO db_bank (idbank, nama_bank, atas_nama, norek) VALUES
            ('BNI-001', 'BNI', 'PT Contoh', '5551'),
            ('BNI-002', 'BNI', 'PT Contoh', '5552'),
            ('BCA-001', 'BCA', 'PT Contoh', '5553'),
            ('BCA-002', 'BCA', 'PT Contoh', '5554')");
        $q("INSERT INTO db_akun (ID_AKUN, ID_UNIT, ID_JABATAN, NAMA_AKUN) VALUES (43, 1, 1, 'Admin Center')");
        $q("INSERT INTO db_akun_kas_bank (idakun_kas_bank, unit_id, tipe, nama_akun, bank_idbank, no_akun_coa, status, is_shared) VALUES
            (1, 1, 'KAS', 'Kas Unit A', NULL, '1010101000', 'aktif', 0),
            (2, 1, 'BANK', 'BNI Unit A', 'BNI-001', '1010202000', 'aktif', 0),
            (3, 2, 'KAS', 'Kas Unit B', NULL, '1010102000', 'aktif', 0),
            (4, 2, 'BANK', 'BNI Unit B', 'BNI-002', '1010202010', 'aktif', 0),
            (5, NULL, 'BANK', 'BCA Bersama Jember', 'BCA-001', '1010202020', 'aktif', 1),
            (6, 1,  'BANK', 'BCA Unit A',       'BCA-002', '1010202030', 'aktif', 0)");
        // Statement terverifikasi: sudah disahkan Finance, jadi alokasi opening
        // boleh diisi terhadap angka ini.
        $q("INSERT INTO db_saldo_awal_kas_bank (akun_kas_bank_id, tanggal, saldo, keterangan, status) VALUES
            (5, '2026-01-01', 800000, 'Saldo awal BCA Bersama', 'VERIFIED')");
        $q("INSERT INTO db_hutang_piutang (id, kode, jenis, sumber_tipe, sumber_id, is_projection, pihak_tipe, pihak_id, lawan_unit_id, nama_pihak, tanggal, uraian, total, total_dibayar, sisa, status, unit_id, input_by, deleted, created_at) VALUES
            (901, 'H-901', 'hutang', 'mutasi_unit', 999, 0, 'unit', 1, 2, 'Unit A', '2026-09-01', 'Transfer barang', 500000, 0, 500000, 'belum_lunas', 1, 43, 0, '2026-09-01 08:00:00'),
            (902, 'P-902', 'piutang', 'mutasi_unit', 999, 0, 'unit', 2, 1, 'Unit B', '2026-09-01', 'Transfer barang', 500000, 0, 500000, 'belum_lunas', 2, 43, 0, '2026-09-01 08:00:00')");

        $q("INSERT INTO db_mutasi (idmutasi, no_nota_mutasi, tanggal_kirim, tanggal_terima, status, kirim_idunit, terima_idunit, input_by) VALUES
            (1, 'MTS1000921001', '2026-09-20 09:00:00', NULL, '0', 1, 2, 43)");
        $q("INSERT INTO db_detail_mutasi (iddetail_mutasi, mutasi_idmutasi, jumlah_kirim, jumlah_terima, harga_mutasi, hpp_barang, barang_idbarang, kirim_idunit, terima_idunit) VALUES
            (1, 1, 2, 2, 1000, 800, 1001, 1, 2)");
        $q("INSERT INTO db_barang (idbarang, nama_barang, harga, harga_beli) VALUES
            (1001, 'Barang X', 1600, 1200), (1002, 'Barang Y', 3000, 2500)");
        $q("INSERT INTO db_hpp_barang (idbarang, hpp) VALUES (1001, 800), (1002, 700)");
        $q("INSERT INTO db_stok_awal (barang_idbarang, satuan_terkecil) VALUES (1001, 'PCS'), (1002, 'PCS')");
        $q("INSERT INTO db_stok_barang (idbarang, id_unit, stok_akhir) VALUES (1001, 1, 5), (1002, 2, 50)");
    }

    private function sesiDenganToken(string $tok): void
    {
        $this->withSession([
            'logged_in'        => true,
            'ID_AKUN'          => 43,
            'ID_UNIT'          => 1,
            'ID_JABATAN'       => 1,
            'kb_submit_' . $tok => time(),
        ]);
    }

    private function sesi(): void
    {
        $this->withSession([
            'logged_in'  => true,
            'ID_AKUN'    => 43,
            'ID_UNIT'    => 1,
            'ID_JABATAN' => 1,
        ]);
    }

    /**
     * Admin cabang unit 1 (role 35, non-lintas). `unit_terpilih` jadi 1,
     * bukan null konsolidasi — itu syarat agar `canUseAsDestination()`
     * mengizinkan rekening Finance/HO sebagai tujuan.
     */
    private function sesiAdminCabang(?string $tok = null): void
    {
        $this->db->query("INSERT INTO db_akun (ID_AKUN, ID_UNIT, ID_JABATAN, NAMA_AKUN)
            VALUES (44, 1, 35, 'Admin Cabang')");
        $data = [
            'logged_in'  => true,
            'ID_AKUN'    => 44,
            'ID_UNIT'    => 1,
            'ID_JABATAN' => 35,
        ];
        if ($tok !== null) {
            $data['kb_submit_' . $tok] = time();
        }
        $this->withSession($data);
    }

    /**
     * Model baru dengan koneksi pasti hidup (mengatasi AuthFilter yang
     * menutup koneksi shared setelah tiap request).
     */
    private function model(string $class): object
    {
        // AuthFilter menutup koneksi shared setelah tiap request; koneksi yang
        // sama di-close lalu di-initialize ulang kehilangan database terpilih.
        // Pakai koneksi non-shared yang selalu fresh ke group 'tests'.
        $db = \Config\Database::connect('tests', false);
        $m  = new $class($db);

        return $m;
    }

    /**
     * `saveAntarUnit()` memanggil TutupKasirSourceDefinition yang join
     * `service s ON s.idservice`. Skema `db_service` di test ini masih memakai
     * `id_service`; tambahkan `idservice` agar tidak error saat baris sisa
     * kelas test lain memicu query itu.
     */
    private function pastikanIdsServiceAda(): void
    {
        if ($this->db->query("SHOW COLUMNS FROM db_service LIKE 'idservice'")->getRow() === null) {
            $this->db->query('ALTER TABLE db_service ADD COLUMN idservice INT NULL');
        }
    }

    public function testTransferSaveDanDuplicateSubmitDitolak(): void
    {
        $tok = 'tok-trf-dup1';
        $this->sesiDenganToken($tok);

        // Pindah Saldo setelah pemisahan subtype HANYA BANK -> BANK, jadi
        // fixture lama (KAS Unit A -> KAS Unit B) sudah tidak valid: itu
        //_Setor_/_Tarik_-like dan harus lewat KasBankSetorTarikService.
        // Baris alokasi = entitlement: tanpa ini `cekTarikUnit()` dan
        // `canUseAsDestination()` akan menolak shared account.
        $this->db->query("INSERT INTO db_alokasi_saldo_kas_bank (akun_kas_bank_id, unit_id, nominal, keterangan) VALUES
            (6, 1, 500000, 'Hak pakai BCA Unit A'),
            (5, 1, 300000, 'Hak pakai BCA Bersama')");

        $payload = [
            'akun_asal_id'   => '6',
            'akun_tujuan_id' => '5',
            'jumlah'         => '100000',
            'tanggal'        => $this->tglMulai,
            'keterangan'     => 'Transfer A->B',
            'submit_token'   => $tok,
        ];

        // Submit pertama sukses: 2 baris ledger (KELUAR + MASUK).
        $r1 = $this->post('kas_bank/transfer/save', $payload);
        $r1->assertStatus(302);
        $this->assertSame(2, $this->model(ModelTransaksiKasBank::class)->where('jenis', ModeKasBank::JENIS_TRANSFER)->countAllResults());

        // Submit kedua (double-click) ditolak: token terkonsumsi / UNIQUE submission_key.
        $r2 = $this->post('kas_bank/transfer/save', $payload);
        $r2->assertStatus(302);
        $this->assertSame(2, $this->model(ModelTransaksiKasBank::class)->where('jenis', ModeKasBank::JENIS_TRANSFER)->countAllResults());
    }

    public function testReversalTransferHanyaViaPost(): void
    {
        $m   = $this->model(ModelTransaksiKasBank::class);
        $ref = 'TRF-RVT';
        $m->insert([
            'tanggal'          => $this->tglMulai,
            'unit_id'          => 1,
            'akun_kas_bank_id' => 1,
            'jenis'            => ModeKasBank::JENIS_TRANSFER,
            'arah'             => ModeKasBank::ARAH_KELUAR,
            'jumlah'           => 50000,
            'akun_tujuan_id'   => 3,
            'transfer_ref'     => $ref,
            'sumber_tipe'      => KasBankSetorTarikService::SUMBER_TIPE_PINDAH_SALDO,
        ]);
        $idKeluar = (int) $m->insertID();
        $m->insert([
            'tanggal'          => $this->tglMulai,
            'unit_id'          => 2,
            'akun_kas_bank_id' => 3,
            'jenis'            => ModeKasBank::JENIS_TRANSFER,
            'arah'             => ModeKasBank::ARAH_MASUK,
            'jumlah'           => 50000,
            'akun_tujuan_id'   => 1,
            'transfer_ref'     => $ref,
            'sumber_tipe'      => KasBankSetorTarikService::SUMBER_TIPE_PINDAH_SALDO,
        ]);

        // Route sekarang POST-only: GET harus ditolak (PageNotFoundException).
        try {
            $this->get('kas_bank/transfer/reversal/' . $idKeluar);
            $this->fail('GET ke route reversal POST-only seharusnya ditolak.');
        } catch (PageNotFoundException $e) {
            $this->addToAssertionCount(1);
        }

        $this->sesi();
        $r = $this->post('kas_bank/transfer/reversal/' . $idKeluar);
        $r->assertStatus(302);
        $this->assertSame(0, $this->model(ModelTransaksiKasBank::class)->where('transfer_ref', $ref)->countAllResults());
    }

    public function testAntarUnitSaveDuplicateDanReversal(): void
    {
        $tok = 'tok-but-dup1';
        $this->sesiDenganToken($tok);

        // Leg KELUAR dari KAS Unit A kini ikut `cekTarikUnit()`. Opening laci
        // harus TERVERIFIKASI di tanggal cut-off (tabel db_opening_kas, bukan
        // statement bank) — persis aturan yang berlaku untuk Setor/Tarik.
        $this->db->query("INSERT INTO db_opening_kas
            (akun_kas_bank_id, unit_id, tanggal, opening, real_cash, selisih, status, keterangan)
            VALUES (1, 1, '$this->tglCutoff', 500000, 500000, 0, 'TERVERIFIKASI', 'Opening laci Unit A')");

        $payload = [
            'hutang_piutang_id' => '901',
            'akun_pengirim_id'  => '1',
            'akun_penerima_id'  => '3',
            'jumlah'            => '200000',
            'tanggal'           => $this->tglMulai,
            'keterangan'        => 'Bayar antar unit',
            'submit_token'      => $tok,
        ];

        // Submit pertama: 2 ledger + 2 baris pembayaran + sisa H/P berkurang.
        $r1 = $this->post('kas_bank/antar-unit/save', $payload);
        $r1->assertStatus(302);
        $this->assertStringContainsString(
            'unit_id=1',
            (string) $r1->getRedirectUrl(),
            'Redirect harus mempertahankan konteks unit — tanpa itu user kembali dalam mode konsolidasi dan daftar rekening kosong lagi'
        );
        $this->assertSame(2, $this->model(ModelTransaksiKasBank::class)->where('jenis', ModeKasBank::JENIS_ANTAR_UNIT)->countAllResults());
        $this->assertSame(2, $this->model(ModelPembayaranHutangPiutang::class)->countAllResults());
        $this->assertSame(300000, (int) $this->model(ModelHutangPiutang::class)->find(901)->sisa);
        $this->assertSame(300000, (int) $this->model(ModelHutangPiutang::class)->find(902)->sisa);

        // Double submit ditolak: tidak ada baris baru, sisa tidak berubah.
        $r2 = $this->post('kas_bank/antar-unit/save', $payload);
        $r2->assertStatus(302);
        $this->assertSame(2, $this->model(ModelTransaksiKasBank::class)->where('jenis', ModeKasBank::JENIS_ANTAR_UNIT)->countAllResults());
        $this->assertSame(2, $this->model(ModelPembayaranHutangPiutang::class)->countAllResults());
        $this->assertSame(300000, (int) $this->model(ModelHutangPiutang::class)->find(901)->sisa);

        // Reversal via POST: semua dibersihkan, sisa H/P dikembalikan.
        $idKeluar = (int) $this->model(ModelTransaksiKasBank::class)
            ->where('jenis', ModeKasBank::JENIS_ANTAR_UNIT)
            ->where('arah', ModeKasBank::ARAH_KELUAR)
            ->first()->idtransaksi;

        $rR = $this->post('kas_bank/antar-unit/reversal/' . $idKeluar);
        $rR->assertStatus(302);
        $this->assertSame(0, $this->model(ModelTransaksiKasBank::class)->where('jenis', ModeKasBank::JENIS_ANTAR_UNIT)->countAllResults());
        $this->assertSame(0, $this->model(ModelPembayaranHutangPiutang::class)->countAllResults());
        $this->assertSame(500000, (int) $this->model(ModelHutangPiutang::class)->find(901)->sisa);
        $this->assertSame(500000, (int) $this->model(ModelHutangPiutang::class)->find(902)->sisa);
    }

    public function testAntarUnitSaveDariHalamanHpKembaliKeDetail(): void
    {
        $tok = 'tok-hp-return';
        $this->sesiDenganToken($tok);
        $this->pastikanIdsServiceAda();

        $this->db->query("INSERT INTO db_opening_kas
            (akun_kas_bank_id, unit_id, tanggal, opening, real_cash, selisih, status, keterangan)
            VALUES (1, 1, '$this->tglCutoff', 500000, 500000, 0, 'TERVERIFIKASI', 'Opening laci Unit A')");

        $r = $this->post('kas_bank/antar-unit/save', [
            'hutang_piutang_id' => '901',
            'akun_pengirim_id'  => '1',
            'akun_penerima_id'  => '3',
            'jumlah'            => '100000',
            'tanggal'           => $this->tglMulai,
            'keterangan'        => 'Pelunasan dari detail H/P',
            'submit_token'      => $tok,
            'kembali_ke'        => 'hutangpiutang/detail/901',
        ]);

        $r->assertStatus(302);
        $this->assertStringContainsString('hutangpiutang/detail/901', (string) $r->getRedirectUrl());
    }

    public function testAntarUnitKembaliKeLiarTidakJadiOpenRedirect(): void
    {
        $tok = 'tok-hp-return-liar';
        $this->sesiDenganToken($tok);
        $this->pastikanIdsServiceAda();

        $this->db->query("INSERT INTO db_opening_kas
            (akun_kas_bank_id, unit_id, tanggal, opening, real_cash, selisih, status, keterangan)
            VALUES (1, 1, '$this->tglCutoff', 500000, 500000, 0, 'TERVERIFIKASI', 'Opening laci Unit A')");

        $r = $this->post('kas_bank/antar-unit/save', [
            'hutang_piutang_id' => '901',
            'akun_pengirim_id'  => '1',
            'akun_penerima_id'  => '3',
            'jumlah'            => '100000',
            'tanggal'           => $this->tglMulai,
            'keterangan'        => 'Pelunasan dari detail H/P',
            'submit_token'      => $tok,
            'kembali_ke'        => 'https://contoh.test/phishing',
        ]);

        $r->assertStatus(302);
        $this->assertStringNotContainsString('contoh.test', (string) $r->getRedirectUrl());
    }

    /**
     * "Dibayar KE" harus berisi rekening unit BERPIUTANG (lawan hutang),
     * bukan rekening unit yang sedang dipilih. Hutang 901 milik Unit A
     * dengan lawan Unit B; bank Unit B (akun 4) wajib muncul sebagai tujuan.
     */
    public function testAntarUnitDibayarKeMenampilkanRekeningUnitLawan(): void
    {
        $this->sesi();

        $html = (string) $this->get('kas_bank/antar-unit?unit_id=1')->getBody();

        preg_match('#<select name="akun_penerima_id".*?</select>#s', $html, $m);
        $terima = $m[0] ?? '';
        $this->assertNotSame('', $terima, 'dropdown Dibayar KE harus ada');
        $this->assertStringContainsString(
            'value="4"',
            $terima,
            'BNI Unit B harus bisa dipilih sebagai tujuan pelunasan hutang Unit A'
        );
    }

    /**
     * Admin cabang hanya berwenang atas unit pembayar. Pelunasan ke rekening
     * unit lawan (di luar scope-nya) harus tetap bisa: dropdown menawarkan
     * rekening lawan dan POST tidak ditolak guard user scope penerima.
     */
    public function testAdminCabangBisaMelunasiKeRekeningUnitLawanDiLuarScope(): void
    {
        $tok = 'tok-but-admin-cabang';
        $this->sesiAdminCabang($tok);

        $this->db->query("INSERT INTO db_opening_kas
            (akun_kas_bank_id, unit_id, tanggal, opening, real_cash, selisih, status, keterangan)
            VALUES (1, 1, '$this->tglCutoff', 500000, 500000, 0, 'TERVERIFIKASI', 'Opening laci Unit A')");

        $html = (string) $this->get('kas_bank/antar-unit?unit_id=1')->getBody();
        $this->assertContains(
            4,
            $this->opsiDropdown($html, 'akun_penerima_id'),
            'Bank Unit B harus tampil sebagai tujuan walau di luar scope admin cabang'
        );

        $r = $this->post('kas_bank/antar-unit/save', [
            'hutang_piutang_id' => '901',
            'akun_pengirim_id'  => '1',
            'akun_penerima_id'  => '4',
            'jumlah'            => '200000',
            'tanggal'           => $this->tglMulai,
            'submit_token'      => $tok,
        ]);

        $r->assertStatus(302);
        $this->assertSame(300000, (int) $this->model(ModelHutangPiutang::class)->find(901)->sisa);
        $this->assertSame(300000, (int) $this->model(ModelHutangPiutang::class)->find(902)->sisa);
    }

    /**
     * Kebebasan memilih rekening lawan TIDAK berarti rekening sembarang:
     * rekening milik unit pembayar sendiri tetap ditolak sebagai tujuan.
     */
    public function testAdminCabangTidakBolehMelunasiKeRekeningSembarang(): void
    {
        $tok = 'tok-but-admin-cabang-neg';
        $this->sesiAdminCabang($tok);

        $this->db->query("INSERT INTO db_opening_kas
            (akun_kas_bank_id, unit_id, tanggal, opening, real_cash, selisih, status, keterangan)
            VALUES (1, 1, '$this->tglCutoff', 500000, 500000, 0, 'TERVERIFIKASI', 'Opening laci Unit A')");

        $this->post('kas_bank/antar-unit/save', [
            'hutang_piutang_id' => '901',
            'akun_pengirim_id'  => '1',
            'akun_penerima_id'  => '6', // BCA Unit A — bukan rekening unit lawan
            'jumlah'            => '200000',
            'tanggal'           => $this->tglMulai,
            'submit_token'      => $tok,
        ]);

        $this->assertStringContainsString('bukan rekening tujuan yang sah', $this->flashGagal());
        $this->assertSame(500000, (int) $this->model(ModelHutangPiutang::class)->find(901)->sisa);
    }

    public function testDetailHpMutasiUnitMenyediakanFormPelunasanLangsung(): void
    {
        $this->sesi();
        $this->pastikanIdsServiceAda();

        $r = $this->get('hutangpiutang/detail/901');
        $r->assertStatus(200);

        $html = (string) $r->getBody();
        $this->assertStringContainsString('kas_bank/antar-unit/save', $html);
        $this->assertStringContainsString('name="hutang_piutang_id" value="901"', $html);
        $this->assertStringContainsString('Catat Pelunasan Antar Unit', $html);
        $this->assertStringContainsString('name="akun_pengirim_id"', $html);
        $this->assertStringContainsString('name="akun_penerima_id"', $html);
    }

    public function testFormUbahJatuhTempoHanyaMunculUntukAdminRoot(): void
    {
        $this->sesi();
        $this->assertStringContainsString(
            'hutangpiutang/ubah-jatuh-tempo',
            (string) $this->get('hutangpiutang/detail/901')->getBody()
        );

        $this->withSession([
            'logged_in'  => true,
            'ID_AKUN'    => 44,
            'ID_UNIT'    => 2,
            'ID_JABATAN' => 35,
        ]);
        $this->assertStringNotContainsString(
            'hutangpiutang/ubah-jatuh-tempo',
            (string) $this->get('hutangpiutang/detail/901')->getBody()
        );
    }

    public function testUpdateKasMasukRefreshPostingDalamSatuTransaksi(): void
    {
        $this->db->query("INSERT INTO db_kas_masuk (idkas_masuk, idunit, idbank, tanggal, kategori_idkategori, deskripsi, jumlah, jenis, penerima, updated_on)
            VALUES (700, 1, NULL, '2026-09-01', 1, 'Penjualan', 50000, 'debet', 'Pembeli', '2026-09-01 09:00:00')");
        $this->sesi();

        $payload = [
            'idkas_masuk'         => '700',
            'tanggal'             => '2026-09-01',
            'kategori_idkategori' => '1',
            'deskripsi'           => 'Penjualan update',
            'jumlah'              => '75000',
            'penerima'            => 'BNI-001',
            'posisi_drk'          => 'debet',
        ];

        $r = $this->post('update_kas_masuk', $payload);
        $r->assertStatus(302);

        $ledger = $this->model(ModelTransaksiKasBank::class)
            ->where('sumber_tipe', 'kas_masuk')
            ->where('sumber_id', 700)
            ->findAll();
        $this->assertCount(1, $ledger);
        $this->assertSame(75000, (int) $ledger[0]->jumlah);
        $this->assertSame(ModeKasBank::ARAH_MASUK, $ledger[0]->arah);

        $this->db->reconnect();
        $row = $this->db->query('SELECT * FROM db_kas_masuk WHERE idkas_masuk = 700')->getRow();
        $this->assertSame(75000, (int) $row->jumlah);
        $this->assertSame('BNI-001', $row->idbank);

        // Update ulang (data sama) -> repost idempotent, ledger tetap 1 baris.
        $this->post('update_kas_masuk', $payload);
        $this->assertCount(1, $this->model(ModelTransaksiKasBank::class)
            ->where('sumber_tipe', 'kas_masuk')
            ->where('sumber_id', 700)
            ->findAll());
    }

    public function testUpdateKasKeluarRefreshPostingDalamSatuTransaksi(): void
    {
        $this->db->query("INSERT INTO db_kas_keluar (idkas_keluar, idunit, idbank, tanggal, kategori_idkategori, deskripsi, jumlah, jenis, penerima, updated_on)
            VALUES (800, 1, NULL, '2026-09-01', 1, 'Pembelian', 60000, 'kredit', 'Supplier', '2026-09-01 09:00:00')");
        $this->sesi();

        $payload = [
            'idkas_keluar'        => '800',
            'tanggal'             => '2026-09-01',
            'kategori_idkategori' => '1',
            'deskripsi'           => 'Pembelian update',
            'jumlah'              => '90000',
            'penerima'            => 'BNI-001',
            'posisi_drk'          => 'kredit',
        ];

        $r = $this->post('update_kas_keluar', $payload);
        $r->assertStatus(302);

        $ledger = $this->model(ModelTransaksiKasBank::class)
            ->where('sumber_tipe', 'kas_keluar')
            ->where('sumber_id', 800)
            ->findAll();
        $this->assertCount(1, $ledger);
        $this->assertSame(90000, (int) $ledger[0]->jumlah);
        $this->assertSame(ModeKasBank::ARAH_KELUAR, $ledger[0]->arah);

        $this->db->reconnect();
        $row = $this->db->query('SELECT * FROM db_kas_keluar WHERE idkas_keluar = 800')->getRow();
        $this->assertSame(90000, (int) $row->jumlah);
        $this->assertSame('BNI-001', $row->idbank);
    }

    /**
     * Skenario rekening fisik bersama (BCA Jember + Probolinggo):
     * transfer internal TIDAK mengubah total kas fisik; keran hanya antar
     * rekening FISIK yang berbeda.
     */
    public function testTransferTidakMengubahTotalKasFisik(): void
    {
        $tok = 'tok-shared-trf';
        $this->sesiDenganToken($tok);

        // Pindah Saldo setelah pemisahan subtype = BANK -> BANK. Fixture lama
        // (KAS Unit A -> KAS Unit B) bukan lagi transfer internal: uang
        // masuk/kelar laci itu Setor/Tarik dan harus lewat service-nya.
        $this->db->query("INSERT INTO db_alokasi_saldo_kas_bank (akun_kas_bank_id, unit_id, nominal, keterangan) VALUES
            (6, 1, 500000, 'Hak pakai BCA Unit A'),
            (5, 1, 300000, 'Hak pakai BCA Bersama')");

        $payload = [
            'akun_asal_id'   => '6',
            'akun_tujuan_id' => '5',
            'jumlah'         => '250000',
            'tanggal'        => $this->tglMulai,
            'keterangan'     => 'Transfer fisik A->B',
            'submit_token'   => $tok,
        ];

        $m = $this->model(ModelTransaksiKasBank::class);
        $fisik = static function () use ($m): int {
            $total = 0;
            foreach ([1, 2, 3, 4, 5, 6] as $akunId) {
                $total += $m->getSaldoFisikAkun($akunId);
            }
            return $total;
        };

        $sebelum = $fisik();
        $r = $this->post('kas_bank/transfer/save', $payload);
        $r->assertStatus(302);

        $this->assertSame(2, $m->where('jenis', ModeKasBank::JENIS_TRANSFER)->countAllResults());
        // Net nol: KELUAR 250k di akun 1, MASUK 250k di akun 3.
        $this->assertSame($sebelum, $fisik());
    }

    public function testTransferRekeningFisikSamaDitolak(): void
    {
        $tok = 'tok-shared-same';
        $this->sesiDenganToken($tok);

        // Akun 5 = BCA Bersama (rekening fisik lintas unit). Memindahkan antar
        // unit yang memakai rekening SAMA bukan transfer internal.
        $payload = [
            'akun_asal_id'   => '5',
            'akun_tujuan_id' => '5',
            'jumlah'         => '100000',
            'tanggal'        => '2026-09-02',
            'keterangan'     => 'Bukan transfer',
            'submit_token'   => $tok,
        ];

        $r = $this->post('kas_bank/transfer/save', $payload);
        $r->assertStatus(302);
        $this->assertSame(0, $this->model(ModelTransaksiKasBank::class)
            ->where('jenis', ModeKasBank::JENIS_TRANSFER)
            ->countAllResults());
    }

    public function testAlokasiSaldoTidakBolehMelebihiFisik(): void
    {
        $this->sesi();

        // BCA Bersama (akun 5): saldo awal fisik 800rb, alokasi unit A 500rb -> ok.
        $r1 = $this->post('kas_bank/saldo-alokasi/save', [
            'akun_kas_bank_id' => '5',
            'unit_id'          => '1',
            'nominal'          => '500000',
            'keterangan'       => 'Alokasi Jember',
        ]);
        $r1->assertStatus(302);

        $db = \Config\Database::connect('tests', false);
        $total = (int) $db->table('alokasi_saldo_kas_bank')->selectSum('nominal')
            ->where('akun_kas_bank_id', 5)->get()->getRow()->nominal;
        $this->assertSame(500000, $total);

        // Alokasi unit B 400rb lagi -> total 900rb > fisik 800rb -> ditolak.
        $r2 = $this->post('kas_bank/saldo-alokasi/save', [
            'akun_kas_bank_id' => '5',
            'unit_id'          => '2',
            'nominal'          => '400000',
            'keterangan'       => 'Alokasi Probolinggo',
        ]);
        $r2->assertStatus(302);

        $total = (int) $db->table('alokasi_saldo_kas_bank')->selectSum('nominal')
            ->where('akun_kas_bank_id', 5)->get()->getRow()->nominal;
        $this->assertSame(500000, $total);
    }

/**
 * Admin cabang (non-lintas, ID_JABATAN 35, unit 1) hanya boleh akses
 * rekening unitnya: KAS unit + BANK milik unit + rekening bersama yang
 * dialokasikan ke unit tsb. Rekening unit lain ditolak (guard server).
 */
public function testAdminCabangHanyaAksesRekeningUnitnya(): void
{
        $this->db->query("INSERT INTO db_akun (ID_AKUN, ID_UNIT, ID_JABATAN, NAMA_AKUN) VALUES (44, 1, 35, 'Admin Cabang')");
        // BCA Bersama (akun 5) dialokasikan ke unit 1 -> menjadi "rekening unit 1".
        $this->db->query("INSERT INTO db_alokasi_saldo_kas_bank (akun_kas_bank_id, unit_id, nominal) VALUES (5, 1, 300000)");

        // Visibility: user scope unit 1 diiriskan dengan account scope.
        // Rekening non-shared Unit 1 (akun 2 KAS + akun 6 BANK) + rekening
        // bersama 5 yang dialokasikan ke unit 1. Akun 3/4 (unit 2) tidak ada.
        $db = \Config\Database::connect('tests', false);
        $model = new \App\Models\ModelAkunKasBank($db);
        $ids = array_map('intval', array_column($model->getDalamScopeUnit([1]), 'idakun_kas_bank'));
        sort($ids);
        $this->assertSame([1, 2, 5, 6], $ids);
        $idsAktif = array_map('intval', array_column($model->getDalamScopeUnit([1], null, true), 'idakun_kas_bank'));
        sort($idsAktif);
        $this->assertSame([1, 2, 5, 6], $idsAktif);

        // Guard server: transfer memakai akun unit lain (akun 3/KAS Unit B) ditolak.
        $tok = 'tok-cabang-trf';
        $this->withSession([
            'logged_in'         => true,
            'ID_AKUN'           => 44,
            'ID_UNIT'           => 1,
            'ID_JABATAN'        => 35,
            'kb_submit_' . $tok => time(),
        ]);
        $r2 = $this->post('kas_bank/transfer/save', [
            'akun_asal_id'   => '1',
            'akun_tujuan_id' => '3',
            'jumlah'         => '100000',
            'tanggal'        => '2026-09-02',
            'keterangan'     => 'Coba lintas unit',
            'submit_token'   => $tok,
        ]);
        $r2->assertStatus(302);
        $this->assertSame(0, $this->model(ModelTransaksiKasBank::class)
            ->where('jenis', ModeKasBank::JENIS_TRANSFER)
            ->countAllResults());
    }

    /**
     * Konfirmasi terima mutasi oleh admin cabang unit penerima membuat
     * HUTANG/PIUTANG antar unit otomatis (jatuh tempo = tanggal terima + 3),
     * dan menandai mutasi "diterima" (idempotent).
     */
    public function testTerimaMutasiMembuatHutangPiutangDenganJatuhTempo(): void
    {
        $this->withSession([
            'logged_in'  => true,
            'ID_AKUN'    => 44,
            'ID_UNIT'    => 2,
            'ID_JABATAN' => 35,
        ]);

        $r = $this->post('mutasi_stok/terima/1');
        $r->assertStatus(302);

        $db = \Config\Database::connect('tests', false);
        $mutasi = $db->table('mutasi')->where('idmutasi', 1)->get()->getRow();
        $this->assertSame('1', (string) $mutasi->status);
        $this->assertNotEmpty($mutasi->tanggal_terima);
        $this->assertSame('2', (string) $mutasi->terima_idunit);

        $rows = $db->table('hutang_piutang')
            ->where('sumber_tipe', 'mutasi_unit')
            ->where('sumber_id', 1)
            ->get()->getResult();
        $this->assertCount(2, $rows);

        $jt = date('Y-m-d', strtotime(date('Y-m-d', strtotime($mutasi->tanggal_terima)) . ' +3 days'));
        $kode = array_map(fn ($h) => $h->kode, $rows);
        $this->assertContains('MUT-1-2-260920-001', $kode);
        $this->assertContains('MUT-2-1-260920-001', $kode);
        foreach ($rows as $h) {
            $this->assertSame($jt, $h->jatuh_tempo);
        }

        // Submit ganda tidak membuat H/P lagi (idempotent).
        $r2 = $this->post('mutasi_stok/terima/1');
        $r2->assertStatus(302);
        $db = \Config\Database::connect('tests', false);
        $rows2 = $db->table('hutang_piutang')
            ->where('sumber_tipe', 'mutasi_unit')
            ->where('sumber_id', 1)
            ->get()->getResult();
        $this->assertCount(2, $rows2);
    }

    public function testTerimaUlangSetelahBatalMembuatHutangPiutangAktif(): void
    {
        $this->withSession([
            'logged_in'  => true,
            'ID_AKUN'    => 44,
            'ID_UNIT'    => 2,
            'ID_JABATAN' => 35,
        ]);
        $this->post('mutasi_stok/terima/1')->assertStatus(302);

        // Batalkan sebagai Admin Root (satu-satunya role yang boleh).
        $this->withSession([
            'logged_in'  => true,
            'ID_AKUN'    => 43,
            'ID_UNIT'    => 1,
            'ID_JABATAN' => 1,
        ]);
        $rBatal = $this->post('mutasi_stok/batal-terima/1', ['alasan_batal' => 'salah klik']);
        $rBatal->assertStatus(302);

        $db = \Config\Database::connect('tests', false);
        $setelahBatal = $db->table('mutasi')->where('idmutasi', 1)->get()->getRow();
        $this->assertSame('0', (string) $setelahBatal->status);
        $this->assertSame(2, (int) $db->table('hutang_piutang')
            ->where('sumber_tipe', 'mutasi_unit')->where('sumber_id', 1)
            ->where('deleted', 1)->countAllResults());

        // Terima ulang oleh unit penerima.
        $this->withSession([
            'logged_in'  => true,
            'ID_AKUN'    => 44,
            'ID_UNIT'    => 2,
            'ID_JABATAN' => 35,
        ]);
        $this->post('mutasi_stok/terima/1')->assertStatus(302);

        $db = \Config\Database::connect('tests', false);
        $mutasi = $db->table('mutasi')->where('idmutasi', 1)->get()->getRow();
        $this->assertSame('1', (string) $mutasi->status);

        $rows = $db->table('hutang_piutang')
            ->where('sumber_tipe', 'mutasi_unit')
            ->where('sumber_id', 1)
            ->where('deleted', 0)
            ->get()->getResult();
        $this->assertCount(2, $rows);
    }

    public function testAdminRootBisaUbahJatuhTempoPasanganMutasi(): void
    {
        $this->withSession([
            'logged_in'  => true,
            'ID_AKUN'    => 43,
            'ID_UNIT'    => 1,
            'ID_JABATAN' => 1,
        ]);

        $r = $this->post('hutangpiutang/ubah-jatuh-tempo', [
            'hutang_piutang_id' => 901,
            'jatuh_tempo'       => '2026-12-31',
            'csrf_test_name'    => service('security')->getHash(),
        ]);
        $r->assertStatus(302);

        $db = \Config\Database::connect('tests', false);
        $rows = $db->table('hutang_piutang')->whereIn('id', [901, 902])->get()->getResult();
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame('2026-12-31', $row->jatuh_tempo);
        }
    }

    public function testAdminRootBisaUbahJatuhTempoBarisLunas(): void
    {
        $this->db->query("UPDATE db_hutang_piutang SET status = 'lunas', total_dibayar = 500000, sisa = 0 WHERE id IN (901, 902)");
        $this->sesi();

        $this->post('hutangpiutang/ubah-jatuh-tempo', [
            'hutang_piutang_id' => 901,
            'jatuh_tempo'       => '2026-12-31',
            'csrf_test_name'    => service('security')->getHash(),
        ])->assertStatus(302);

        $db = \Config\Database::connect('tests', false);
        foreach ([901, 902] as $id) {
            $this->assertSame(
                '2026-12-31',
                $db->table('hutang_piutang')->where('id', $id)->get()->getRow()->jatuh_tempo
            );
        }
    }

    public function testFormUbahJatuhTempoTetapMunculUntukBarisLunas(): void
    {
        $this->db->query("UPDATE db_hutang_piutang SET status = 'lunas', total_dibayar = 500000, sisa = 0 WHERE id = 901");
        $this->sesi();

        $this->assertStringContainsString(
            'hutangpiutang/ubah-jatuh-tempo',
            (string) $this->get('hutangpiutang/detail/901')->getBody()
        );
    }

    public function testRoleSelainAdminRootTidakBisaUbahJatuhTempo(): void
    {
        $this->withSession([
            'logged_in'  => true,
            'ID_AKUN'    => 44,
            'ID_UNIT'    => 2,
            'ID_JABATAN' => 35,
        ]);

        $this->post('hutangpiutang/ubah-jatuh-tempo', [
            'hutang_piutang_id' => 901,
            'jatuh_tempo'       => '2026-12-31',
            'csrf_test_name'    => service('security')->getHash(),
        ])->assertStatus(302);

        $db = \Config\Database::connect('tests', false);
        $this->assertNull($db->table('hutang_piutang')->where('id', 901)->get()->getRow()->jatuh_tempo);
    }

    public function testUbahJatuhTempoMenolakBarisProjection(): void
    {
        $this->db->query('UPDATE db_hutang_piutang SET is_projection = 1 WHERE id = 901');

        $this->withSession([
            'logged_in'  => true,
            'ID_AKUN'    => 43,
            'ID_UNIT'    => 1,
            'ID_JABATAN' => 1,
        ]);

        $this->post('hutangpiutang/ubah-jatuh-tempo', [
            'hutang_piutang_id' => 901,
            'jatuh_tempo'       => '2026-12-31',
            'csrf_test_name'    => service('security')->getHash(),
        ])->assertStatus(302);

        $db = \Config\Database::connect('tests', false);
        $this->assertNull($db->table('hutang_piutang')->where('id', 901)->get()->getRow()->jatuh_tempo);
    }

    public function testTerimaMutasiNilaiNolTidakMenandaiDiterima(): void
    {
        $this->db->query("INSERT INTO db_mutasi (idmutasi, no_nota_mutasi, tanggal_kirim, status, kirim_idunit, terima_idunit, input_by) VALUES (2, 'MTS1000921002', '2026-09-20 09:00:00', '0', 1, 2, 43)");
        $this->db->query("INSERT INTO db_detail_mutasi (iddetail_mutasi, mutasi_idmutasi, jumlah_kirim, jumlah_terima, harga_mutasi, hpp_barang, barang_idbarang, kirim_idunit, terima_idunit) VALUES (2, 2, 1, 1, 0, 0, 1001, 1, 2)");

        $this->withSession([
            'logged_in'  => true,
            'ID_AKUN'    => 44,
            'ID_UNIT'    => 2,
            'ID_JABATAN' => 35,
        ]);
        $this->post('mutasi_stok/terima/2')->assertStatus(302);

        $db = \Config\Database::connect('tests', false);
        $mutasi = $db->table('mutasi')->where('idmutasi', 2)->get()->getRow();
        $this->assertSame('0', (string) $mutasi->status);
        $this->assertSame(0, $db->table('hutang_piutang')
            ->where('sumber_tipe', 'mutasi_unit')
            ->where('sumber_id', 2)
            ->countAllResults());
    }

    /**
     * Validasi insert mutasi harus memakai unit pengirim yang dipilih, bukan
     * unit sesi, dan stok harus dicek dari unit pengirim itu.
     */
    private function validatorMutasi(int $unit, int $jabatan): MutasiStok
    {
        $_SESSION['ID_UNIT'] = $unit;
        $_SESSION['ID_JABATAN'] = $jabatan;

        return new class extends MutasiStok {
            public function validasi(int $kirim, int $terima, array $produk): ?string
            {
                return $this->validasiInsert($kirim, $terima, $produk);
            }
        };
    }

    public function testInsertMutasiMenolakPengirimDiLuarUnitPengguna(): void
    {
        $error = $this->validatorMutasi(1, 35)->validasi(2, 1, [
            ['id' => 1002, 'nama' => 'Barang Y', 'jumlah_kirim' => 1],
        ]);

        $this->assertSame('Anda hanya bisa membuat mutasi dari unit Anda.', $error);
    }

    public function testInsertMutasiNonRootTetapTerkunciKeUnitSendiri(): void
    {
        $error = $this->validatorMutasi(1, 0)->validasi(2, 1, [
            ['id' => 1002, 'nama' => 'Barang Y', 'jumlah_kirim' => 1],
        ]);

        $this->assertSame('Anda hanya bisa membuat mutasi dari unit Anda.', $error);
    }

    public function testInsertMutasiLintasBolehMengirimDariUnitLain(): void
    {
        $error = $this->validatorMutasi(1, 1)->validasi(2, 1, [
            ['id' => 1002, 'nama' => 'Barang Y', 'jumlah_kirim' => 1],
        ]);

        $this->assertNull($error);
    }

    public function testInsertMutasiMenolakStokPengirimKurang(): void
    {
        $error = $this->validatorMutasi(1, 35)->validasi(1, 2, [
            ['id' => 1001, 'nama' => 'Barang X', 'jumlah_kirim' => 6],
        ]);

        $this->assertNotNull($error);
        $this->assertStringContainsString('Stok Barang X di unit pengirim tidak cukup', $error);
    }

    public function testInsertMutasiMengizinkanStokPengirimCukup(): void
    {
        $error = $this->validatorMutasi(1, 35)->validasi(1, 2, [
            ['id' => 1001, 'nama' => 'Barang X', 'jumlah_kirim' => 5],
        ]);

        $this->assertNull($error);
    }

    private function penyimpanMutasi(bool $detailGagal = false): MutasiStok
    {
        return new class($detailGagal) extends MutasiStok {
            private bool $detailGagal;

            public function __construct(bool $detailGagal)
            {
                parent::__construct();
                $this->detailGagal = $detailGagal;
            }

            public function simpan(int $kirim, int $terima, array $produk, string $tglKirim, int $inputBy): array
            {
                if ($this->detailGagal) {
                    $this->DetailMutasiModel = new class extends \App\Models\ModelDetailMutasi {
                        public function insert_DetailMutasiStok($data)
                        {
                            return false;
                        }
                    };
                }

                return $this->simpanMutasi($kirim, $terima, $produk, $tglKirim, $inputBy);
            }
        };
    }

    public function testSimpanMutasiMenyimpanHeaderDetailDanNomorUnik(): void
    {
        $produk = [
            ['id' => 1001, 'nama' => 'Barang X', 'jumlah_kirim' => 2, 'harga_beli' => 1500, 'harga_mutasi' => 1000],
            ['id' => 1002, 'nama' => 'Barang Y', 'jumlah_kirim' => 1, 'harga_beli' => 2500, 'harga_mutasi' => 2000],
        ];

        $hasil = $this->penyimpanMutasi()->simpan(1, 2, $produk, '2026-10-19', 43);

        $this->assertTrue($hasil['ok']);
        $this->assertSame('MTS1' . date('ymd', strtotime('2026-10-19')) . $hasil['id'], $hasil['no_nota']);

        $db = \Config\Database::connect('tests', false);
        $header = $db->table('mutasi')->where('idmutasi', $hasil['id'])->get()->getRow();
        $this->assertSame($hasil['no_nota'], $header->no_nota_mutasi);
        $this->assertSame('0', (string) $header->status);
        $this->assertSame(43, (int) $header->input_by);

        $detail = $db->table('detail_mutasi')
            ->where('mutasi_idmutasi', $hasil['id'])
            ->orderBy('iddetail_mutasi')
            ->get()->getResult();
        $this->assertCount(2, $detail);
        $this->assertSame(2.0, (float) $detail[0]->jumlah_kirim);
        // Penerimaan penuh: jumlah terima mengikuti jumlah kirim.
        $this->assertSame(2.0, (float) $detail[0]->jumlah_terima);
        // Harga mutasi terisi dari harga beli di form, tapi nilai yang dikirim tetap dipakai.
        $this->assertSame(1000.0, (float) $detail[0]->harga_mutasi);
        $this->assertSame(800.0, (float) $detail[0]->hpp_barang);
        $this->assertSame('PCS', $detail[0]->satuan);
        // Tanggal terima baru diisi saat unit penerima mengonfirmasi.
        $this->assertNull($header->tanggal_terima);
        $this->assertNull($detail[0]->tanggal_terima);

        $hasil2 = $this->penyimpanMutasi()->simpan(1, 2, [$produk[0]], '2026-10-19', 43);
        $this->assertTrue($hasil2['ok']);
        $this->assertNotSame($hasil['no_nota'], $hasil2['no_nota']);
        $this->assertSame('MTS1' . date('ymd', strtotime('2026-10-19')) . $hasil2['id'], $hasil2['no_nota']);
    }

    public function testSimpanMutasiMemakaiHppDanHargaJualPerUnit(): void
    {
        $db = \Config\Database::connect('tests', false);
        $db->table('hpp_unit')->insert([
            'barang_idbarang' => 1001,
            'unit_idunit'     => 1,
            'hpp'             => 950,
        ]);
        $db->table('harga_jual_unit')->insert([
            'barang_idbarang' => 1001,
            'unit_idunit'     => 1,
            'harga_jual'      => 1700,
        ]);

        $produk = [
            // Harga dari request sengaja salah: server harus resolve ulang
            // dari hpp_unit/harga_jual_unit unit pengirim.
            ['id' => 1001, 'nama' => 'Barang X', 'jumlah_kirim' => 2,
                'harga_beli' => 1, 'harga_jual' => 2, 'harga_mutasi' => 0],
            // Tanpa override unit: fallback hpp_barang global + master harga.
            ['id' => 1002, 'nama' => 'Barang Y', 'jumlah_kirim' => 1,
                'harga_mutasi' => 999999],
        ];

        $hasil = $this->penyimpanMutasi()->simpan(1, 2, $produk, '2026-10-19', 43);
        $this->assertTrue($hasil['ok']);

        $detail = $db->table('detail_mutasi')
            ->where('mutasi_idmutasi', $hasil['id'])
            ->orderBy('iddetail_mutasi')
            ->get()->getResult();

        $this->assertSame(950.0, (float) $detail[0]->hpp_barang);
        $this->assertSame(950.0, (float) $detail[0]->harga_beli);
        $this->assertSame(1700.0, (float) $detail[0]->harga_jual);
        $this->assertSame(950.0, (float) $detail[0]->harga_mutasi, 'Harga mutasi kosong memakai HPP per unit');

        $this->assertSame(700.0, (float) $detail[1]->hpp_barang, 'Fallback hpp_barang global');
        $this->assertSame(3000.0, (float) $detail[1]->harga_jual, 'Fallback harga jual master');
        $this->assertSame(3000.0, (float) $detail[1]->harga_mutasi, 'Harga mutasi dibatasi harga jual per unit');
    }

    public function testSimpanMutasiRollbackSaatDetailGagal(): void
    {
        $db = \Config\Database::connect('tests', false);
        $sebelumHeader = (int) $db->table('mutasi')->countAllResults();
        $sebelumDetail = (int) $db->table('detail_mutasi')->countAllResults();

        $hasil = $this->penyimpanMutasi(true)->simpan(1, 2, [
            ['id' => 1001, 'nama' => 'Barang X', 'jumlah_kirim' => 1, 'jumlah_terima' => 1, 'harga_mutasi' => 1000],
        ], '2026-10-19', 43);

        $this->assertFalse($hasil['ok']);
        $this->assertNotSame('', $hasil['error']);
        $this->assertSame($sebelumHeader, (int) $db->table('mutasi')->countAllResults());
        $this->assertSame($sebelumDetail, (int) $db->table('detail_mutasi')->countAllResults());
    }

    public function testInsertMutasiRedirectSetelahSimpan(): void
    {
        $this->withSession([
            'logged_in'  => true,
            'ID_AKUN'    => 43,
            'ID_UNIT'    => 1,
            'ID_JABATAN' => 35,
        ]);

        $r = $this->post('insert_mutasi', [
            'id_unit1_text' => 1,
            'id_unit2_text' => 2,
            'tanggal_kirim' => '2026-10-19',
            'produk' => [
                1001 => ['id' => 1001, 'nama' => 'Barang X', 'jumlah_kirim' => 2, 'jumlah_terima' => 2, 'harga_mutasi' => 1000],
            ],
        ]);

        $r->assertStatus(302);
        $this->assertSame(base_url('/mutasi_stok'), $r->getRedirectUrl());

        $db = \Config\Database::connect('tests', false);
        $header = $db->table('mutasi')->where('kirim_idunit', 1)->orderBy('idmutasi', 'DESC')->get()->getRow();
        $this->assertStringEndsWith((string) $header->idmutasi, $header->no_nota_mutasi);
        $this->assertNull($header->tanggal_terima);
        $this->assertSame(1, (int) $db->table('detail_mutasi')->where('mutasi_idmutasi', $header->idmutasi)->countAllResults());
    }

    public function testCetakBuktiHutangPiutangMutasiMemuatListBarang(): void
    {
        $this->withSession([
            'logged_in'  => true,
            'ID_AKUN'    => 44,
            'ID_UNIT'    => 2,
            'ID_JABATAN' => 35,
        ]);

        // Barang dikirim 5 tetapi diterima 2. Tagihan dan item cetak harus
        // memakai jumlah terima, bukan jumlah kirim.
        $this->db->query('UPDATE db_detail_mutasi SET jumlah_kirim = 5 WHERE iddetail_mutasi = 1');

        $r = $this->post('mutasi_stok/terima/1');
        $r->assertStatus(302);

        $db = \Config\Database::connect('tests', false);
        $rows = $db->table('hutang_piutang')
            ->where('sumber_tipe', 'mutasi_unit')
            ->where('sumber_id', 1)
            ->get()->getResult();

        $svc = new HutangPiutangService();
        foreach ($rows as $hp) {
            $detail = $svc->getDetailTransaksi($hp);

            $this->assertSame('Mutasi Stok Antar Unit', $detail['sumber_label']);
            $this->assertSame('MTS1000921001', $detail['referensi']);
            $this->assertSame(2000.0, (float) $hp->total);
            $this->assertNotEmpty($detail['items']);

            $it = $detail['items'][0];
            $this->assertSame('Barang X', $it['nama']);
            $this->assertSame(2.0, $it['qty']);
            $this->assertSame(1000.0, $it['harga']);
            $this->assertSame(2000.0, $it['subtotal']);
            $this->assertContains($hp->kode, ['MUT-1-2-260920-001', 'MUT-2-1-260920-001']);
        }
    }

    public function testAntarUnitRekeningFisikSamaTanpaGerakanKas(): void
    {
        $tok = 'tok-shared-attr';
        $this->sesiDenganToken($tok);

        // Rekening SHARED (akun 5) tidak punya unit pemilik: hak aksesnya
        // SEPENUHNYA dari tabel alokasi. Atribusi rekening sama menggeser HAK
        // unit pengirim, jadi posisi unitnya harus cukup menutup jumlah yang
        // dibayar. Alokasi 400000/400000 <= statement 800000.
        $this->db->query("INSERT INTO db_alokasi_saldo_kas_bank (akun_kas_bank_id, unit_id, nominal, keterangan, input_by) VALUES
            (5, 1, 400000, 'Alokasi unit 1', 43),
            (5, 2, 400000, 'Alokasi unit 2', 43)");

        // BCA Bersama (akun 5) untuk pengirim & penerima: H/P antar unit
        // diselesaikan lewat MUTASI HAK — uang TIDAK berpindah rekening.
        $payload = [
            'hutang_piutang_id' => '901',
            'akun_pengirim_id'  => '5',
            'akun_penerima_id'  => '5',
            'jumlah'            => '200000',
            'tanggal'           => $this->tglMulai,
            'keterangan'        => 'Settlement antar unit BCA bersama',
            'submit_token'      => $tok,
        ];

        $r = $this->post('kas_bank/antar-unit/save', $payload);
        $r->assertStatus(302);

        // Posisi HAK: unit pengirim berkurang, penerima bertambah. Saldo
        // FISIK rekening tidak berubah (leg atribusi net-nol terhadap fisik).
        $this->assertSame(200000, $this->posisiUnit(5, 1), 'Hak Unit 1 turun 400000->200000');
        $this->assertSame(600000, $this->posisiUnit(5, 2), 'Hak Unit 2 naik 400000->600000');
        $this->assertSame(
            800000,
            (new \App\Services\Finance\KasBankCutoffService())->saldoFisik(5, $this->tglMulai),
            'Saldo FISIK rekening shared tetap'
        );

        // Ledger: persis 2 baris leg atribusi (KELUAR unit 1 / MASUK unit 2),
        // dan NOL baris gerakan fisik (sumber_tipe IS NULL).
        $this->assertSame(2, $this->model(ModelTransaksiKasBank::class)
            ->where('jenis', ModeKasBank::JENIS_ANTAR_UNIT)
            ->where('sumber_tipe', 'antar_unit_atribusi')
            ->countAllResults());
        $this->assertSame(0, $this->model(ModelTransaksiKasBank::class)
            ->where('jenis', ModeKasBank::JENIS_ANTAR_UNIT)
            ->groupStart()
                ->where('sumber_tipe IS NULL', null, false)
                ->orWhere('sumber_tipe !=', 'antar_unit_atribusi')
            ->groupEnd()
            ->countAllResults());

        // Sisa H/P berkurang, pasangan piutang ikut berkurang.
        $this->assertSame(300000, (int) $this->model(ModelHutangPiutang::class)->find(901)->sisa);
        $this->assertSame(300000, (int) $this->model(ModelHutangPiutang::class)->find(902)->sisa);

        // Catatan pembayaran tercatat sebagai atribusi (referensi hutang).
        $pembayaran = $this->model(ModelPembayaranHutangPiutang::class)
            ->where('sumber', 'antar_unit')
            ->where('referensi_tipe', 'antar_unit_atribusi')
            ->where('referensi_id', 901)
            ->findAll();
        $this->assertCount(2, $pembayaran);

        // Reversal atribusi mengembalikan sisa H/P DAN menghapus kedua leg
        // mutasi hak, tanpa menyentuh kas fisik.
        $this->sesi();
        $rev = $this->post('kas_bank/antar-unit/reversal-atribusi/901');
        $rev->assertStatus(302);

        $this->assertSame(500000, (int) $this->model(ModelHutangPiutang::class)->find(901)->sisa);
        $this->assertSame(500000, (int) $this->model(ModelHutangPiutang::class)->find(902)->sisa);
        $this->assertSame(400000, $this->posisiUnit(5, 1), 'Hak Unit 1 kembali 400000');
        $this->assertSame(400000, $this->posisiUnit(5, 2), 'Hak Unit 2 kembali 400000');
        $this->assertSame(0, $this->model(ModelTransaksiKasBank::class)
            ->where('sumber_tipe', 'antar_unit_atribusi')
            ->countAllResults(), 'Leg atribusi dihapus reversal');
        $this->assertSame(0, $this->model(ModelPembayaranHutangPiutang::class)
            ->where('referensi_tipe', 'antar_unit_atribusi')
            ->countAllResults());
    }

    /**
     * REGRESI guard statement untuk mutasi hak rekening SAMA.
     *
     * Produksi CV bersama Unit 1&2 memakai bank_idbank '2' — ada di config
     * `rekeningWajibStatementByBank`, yang membuat `wajibStatementVerifikasi()`
     * bernilai true. Sebelum perbaikan, guard statement di `saveAntarUnit()`
     * menitikkan transaksi CV rekening SAMA yang statement-nya belum
     * terverifikasi: "belum punya statement yang diverifikasi Finance …".
     *
     * Padahal mutasi hak rekening SAMA TIDAK menggerakkan saldo fisik bank
     * (pasangan leg atribusi net-nol terhadap fisik) — jadi tidak ada baseline
     * fisik baru yang perlu dibuktikan statement. (Sejak 2026-10-15 rekening
     * BEDA pun tidak lagi butuh statement; lihat test terpisah di bawah.)
     */
    public function testAntarUnitRekeningSamaCVTanpaStatementMenggeserHak(): void
    {
        // Akun CV bersama seperti produksi: bank_idbank '2' (wajib statement),
        // shared untuk unit 1 & 2, TANPA baris statement sama sekali.
        $this->db->query("INSERT INTO db_akun_kas_bank (idakun_kas_bank, unit_id, tipe, nama_akun, bank_idbank, no_akun_coa, status, is_shared) VALUES
            (55, NULL, 'BANK', 'CV Bersama Unit 1&2', '2', '1010202050', 'aktif', 1)");
        $this->db->query("INSERT INTO db_alokasi_saldo_kas_bank (akun_kas_bank_id, unit_id, nominal, keterangan) VALUES
            (55, 1, 5000000, 'Alokasi Unit 1'),
            (55, 2, 6000000, 'Alokasi Unit 2')");
        $this->db->query("INSERT INTO db_hutang_piutang (id, kode, jenis, sumber_tipe, sumber_id, is_projection, pihak_tipe, pihak_id, lawan_unit_id, nama_pihak, tanggal, uraian, total, total_dibayar, sisa, status, unit_id, input_by, deleted) VALUES
            (921, 'H-921', 'hutang', 'mutasi_unit', 998, 0, 'unit', 1, 2, 'Unit A', '2026-10-08', 'Mutasi barang', 1000000, 0, 1000000, 'belum_lunas', 1, 43, 0),
            (922, 'P-922', 'piutang', 'mutasi_unit', 998, 0, 'unit', 2, 1, 'Unit B', '2026-10-08', 'Mutasi barang', 1000000, 0, 1000000, 'belum_lunas', 2, 43, 0)");

        $policy = new \App\Services\Finance\EntitlementPolicyService();
        $cutoff = new \App\Services\Finance\KasBankCutoffService();
        $this->assertTrue($policy->wajibStatementVerifikasi(55), 'CV bank_idbank=2 wajib statement di alur lain');
        $this->assertFalse($cutoff->statementVerified(55, $this->tglMulai), 'tanpa baris statement -> guard statement pasti menolak kalau diterapkan');

        // PRE-CEK invariant sebelum transaksi, supaya posisi yang diassert
        // sesudahnya mengukur pergeseran HAK, bukan baseline alokasi.
        $this->assertSame(5000000, $this->posisiUnit(55, 1));
        $this->assertSame(6000000, $this->posisiUnit(55, 2));

        $tok = 'tok-cv-no-stmt';
        $this->sesiDenganToken($tok);
        $r = $this->post('kas_bank/antar-unit/save', [
            'hutang_piutang_id' => '921',
            'akun_pengirim_id'  => '55',
            'akun_penerima_id'  => '55',
            'jumlah'            => '1000000',
            'tanggal'           => $this->tglMulai,
            'keterangan'        => 'Mutasi hak CV tanpa statement',
            'submit_token'      => $tok,
        ]);
        $r->assertStatus(302);
        $this->assertSame('', $this->flashGagal(), 'mutasi hak rekening SAMA tidak boleh ditolak guard statement');

        // Hak unit berpindah sesuai nominal; saldo FISIK tidak bergerak.
        $this->assertSame(4000000, $this->posisiUnit(55, 1), 'Hak Unit 1 5jt -> 4jt');
        $this->assertSame(7000000, $this->posisiUnit(55, 2), 'Hak Unit 2 6jt -> 7jt');
        $this->assertSame(0, $cutoff->saldoFisik(55, $this->tglMulai), 'Fisik tetap 0: tidak ada statement dan tidak ada leg fisik');

        // Ledger: tepat 2 leg atribusi (KELUAR unit 1 / MASUK unit 2), nol leg fisik.
        $this->assertSame(2, $this->model(ModelTransaksiKasBank::class)
            ->where('jenis', ModeKasBank::JENIS_ANTAR_UNIT)
            ->where('sumber_tipe', 'antar_unit_atribusi')
            ->countAllResults());
        $this->assertSame(0, $this->model(ModelTransaksiKasBank::class)
            ->where('jenis', ModeKasBank::JENIS_ANTAR_UNIT)
            ->groupStart()
                ->where('sumber_tipe IS NULL', null, false)
                ->orWhere('sumber_tipe !=', 'antar_unit_atribusi')
            ->groupEnd()
            ->countAllResults());

        // H/P terbayar penuh; catatan pembayaran sebagai atribusi.
        $this->assertSame(0, (int) $this->model(ModelHutangPiutang::class)->find(921)->sisa);
        $this->assertSame(0, (int) $this->model(ModelHutangPiutang::class)->find(922)->sisa);
        $this->assertCount(2, $this->model(ModelPembayaranHutangPiutang::class)
            ->where('sumber', 'antar_unit')
            ->where('referensi_tipe', 'antar_unit_atribusi')
            ->where('referensi_id', 921)
            ->findAll());
    }

    /**
     * Sejak keputusan bisnis 2026-10-15, verifikasi statement bank BUKAN lagi
     * syarat di alur manapun. Rekening BEDA (yang menggerakkan saldo FISIK
     * bank) pun tetap boleh dipakai tanpa statement VERIFIED; yang tetap
     * dijaga adalah posisi hak unit (`cekTarikUnit`).
     */
    public function testAntarUnitRekeningBedaTetapBerhasilTanpaStatementTerverifikasi(): void
    {
        $this->db->query("INSERT INTO db_akun_kas_bank (idakun_kas_bank, unit_id, tipe, nama_akun, bank_idbank, no_akun_coa, status, is_shared) VALUES
            (55, NULL, 'BANK', 'CV Bersama Unit 1&2', '2', '1010202050', 'aktif', 1)");
        $this->db->query("INSERT INTO db_alokasi_saldo_kas_bank (akun_kas_bank_id, unit_id, nominal, keterangan) VALUES
            (55, 1, 3000000, 'Alokasi Unit 1 CV'),
            (5, 2, 400000, 'Alokasi Unit 2 BCA Bersama')");

        // Guard statement lama akan menolak: pastikan verifikasinya memang belum ada.
        $this->assertFalse(
            (new \App\Services\Finance\KasBankCutoffService())->statementVerified(55, $this->tglMulai),
            'CV sengaja tanpa statement terverifikasi'
        );

        $tok = 'tok-cv-beda';
        $this->sesiDenganToken($tok);
        $r = $this->post('kas_bank/antar-unit/save', [
            'hutang_piutang_id' => '901',
            'akun_pengirim_id'  => '55',
            'akun_penerima_id'  => '5',
            'jumlah'            => '100000',
            'tanggal'           => $this->tglMulai,
            'keterangan'        => 'Antar unit rekening BEDA tanpa statement CV',
            'submit_token'      => $tok,
        ]);
        $r->assertStatus(302);
        $this->assertSame('', $this->flashGagal(), 'rekening BEDA tanpa statement tidak lagi ditolak');

        // Leg fisik antar rekening berbeda: KELUAR + MASUK = 2 baris (bukan atribusi).
        $this->assertSame(2, $this->model(ModelTransaksiKasBank::class)
            ->where('jenis', ModeKasBank::JENIS_ANTAR_UNIT)
            ->countAllResults());
        $this->assertSame(2900000, $this->posisiUnit(55, 1), 'posisi sumber 3jt - 100k');
        $this->assertSame(500000, $this->posisiUnit(5, 2), 'posisi penerima 400k + 100k');
        $this->assertSame(400000, (int) $this->model(ModelHutangPiutang::class)->find(901)->sisa);
        $this->assertSame(400000, (int) $this->model(ModelHutangPiutang::class)->find(902)->sisa);
    }

    /**
     * Rekening BEDA DENGAN statement VERIFIED tetap berhasil — verifikasi kini
     * opsional, bukan syarat; hasil transaksinya sama saja.
     */
    public function testAntarUnitRekeningBedaStatementTerverifikasiTetapBerhasil(): void
    {
        $this->db->query("INSERT INTO db_akun_kas_bank (idakun_kas_bank, unit_id, tipe, nama_akun, bank_idbank, no_akun_coa, status, is_shared) VALUES
            (55, NULL, 'BANK', 'CV Bersama Unit 1&2', '2', '1010202050', 'aktif', 1)");
        $this->db->query("INSERT INTO db_saldo_awal_kas_bank (akun_kas_bank_id, tanggal, saldo, keterangan, status) VALUES
            (55, '{$this->tglCutoff}', 8000000, 'Koran CV 8jt', 'VERIFIED')");
        $this->db->query("INSERT INTO db_alokasi_saldo_kas_bank (akun_kas_bank_id, unit_id, nominal, keterangan) VALUES
            (55, 1, 3000000, 'Alokasi Unit 1 CV'),
            (5, 2, 400000, 'Alokasi Unit 2 BCA Bersama')");

        $tok = 'tok-cv-beda-verified';
        $this->sesiDenganToken($tok);
        $r = $this->post('kas_bank/antar-unit/save', [
            'hutang_piutang_id' => '901',
            'akun_pengirim_id'  => '55',
            'akun_penerima_id'  => '5',
            'jumlah'            => '200000',
            'tanggal'           => $this->tglMulai,
            'keterangan'        => 'Antar unit rekening BEDA statement CV verified',
            'submit_token'      => $tok,
        ]);
        $r->assertStatus(302);
        $this->assertSame('', $this->flashGagal(), 'statement TERVERIFIKASI -> rekening BEDA tetap boleh');

        $cutoff = new \App\Services\Finance\KasBankCutoffService();
        $this->assertSame(7800000, $cutoff->saldoFisik(55, $this->tglMulai), 'fisik sumber 8jt - 200k');
        $this->assertSame(1000000, $cutoff->saldoFisik(5, $this->tglMulai), 'fisik penerima 800k + 200k');
        $this->assertSame(2800000, $this->posisiUnit(55, 1), 'posisi sumber 3jt - 200k');
        $this->assertSame(600000, $this->posisiUnit(5, 2), 'posisi penerima 400k + 200k');

        // Leg fisik antar rekening berbeda: KELUAR + MASUK = 2 baris (bukan atribusi).
        $this->assertSame(0, $this->model(ModelTransaksiKasBank::class)
            ->where('jenis', ModeKasBank::JENIS_ANTAR_UNIT)
            ->where('sumber_tipe', 'antar_unit_atribusi')
            ->countAllResults());
        $this->assertSame(2, $this->model(ModelTransaksiKasBank::class)
            ->where('jenis', ModeKasBank::JENIS_ANTAR_UNIT)
            ->countAllResults());
        $this->assertSame(300000, (int) $this->model(ModelHutangPiutang::class)->find(901)->sisa);
        $this->assertSame(300000, (int) $this->model(ModelHutangPiutang::class)->find(902)->sisa);
    }

    /**
     * ACCEPTANCE A — humpelan 2jt dengan rekening fisik SAMA:
     * saldo fisik tetap 20jt, hak Unit 1 turun 10jt -> 8jt, hak Unit 2 naik
     * 10jt -> 12jt, H/P lunas, dan TIDAK ada baris ledger "transfer fisik".
     */
    public function testAtribusiHakGesarFisikTetap(): void
    {
        // Baseline: statement 20jt di tanggal cut-off, alokasi 10jt/10jt.
        $this->db->query("DELETE FROM db_saldo_awal_kas_bank WHERE akun_kas_bank_id = 5");
        $this->db->query("INSERT INTO db_saldo_awal_kas_bank (akun_kas_bank_id, tanggal, saldo, keterangan, status) VALUES
            (5, '2026-10-09', 20000000, 'Koran 20jt', 'VERIFIED')");
        $this->db->query("DELETE FROM db_alokasi_saldo_kas_bank");
        $this->db->query("INSERT INTO db_alokasi_saldo_kas_bank (akun_kas_bank_id, unit_id, nominal, keterangan) VALUES
            (5, 1, 10000000, 'Alokasi Unit 1'),
            (5, 2, 10000000, 'Alokasi Unit 2')");
        $this->db->query("INSERT INTO db_hutang_piutang (id, kode, jenis, sumber_tipe, sumber_id, is_projection, pihak_tipe, pihak_id, lawan_unit_id, nama_pihak, tanggal, uraian, total, total_dibayar, sisa, status, unit_id, input_by, deleted) VALUES
            (911, 'H-911', 'hutang', 'mutasi_unit', 998, 0, 'unit', 1, 2, 'Unit A', '2026-10-08', 'Mutasi barang', 3000000, 0, 3000000, 'belum_lunas', 1, 43, 0),
            (912, 'P-912', 'piutang', 'mutasi_unit', 998, 0, 'unit', 2, 1, 'Unit B', '2026-10-08', 'Mutasi barang', 3000000, 0, 3000000, 'belum_lunas', 2, 43, 0)");

        $svc = new \App\Services\Finance\KasBankCutoffService();
        $this->assertSame(20000000, $svc->saldoFisik(5, $this->tglMulai), 'Fisik awal 20jt');
        $this->assertSame(10000000, $this->posisiUnit(5, 1), 'Hak Unit 1 awal 10jt');
        $this->assertSame(10000000, $this->posisiUnit(5, 2), 'Hak Unit 2 awal 10jt');

        $tok = 'tok-acc-a';
        $this->sesiDenganToken($tok);
        $this->post('kas_bank/antar-unit/save', [
            'hutang_piutang_id' => '911',
            'akun_pengirim_id'  => '5',
            'akun_penerima_id'  => '5',
            'jumlah'            => '2000000',
            'tanggal'           => $this->tglMulai,
            'keterangan'        => 'Pelunasan antar unit 2jt dari rekening sama',
            'submit_token'      => $tok,
        ])->assertStatus(302);

        $this->assertSame(20000000, $svc->saldoFisik(5, $this->tglMulai), 'Fisik TETAP 20jt — tidak ada uang pindah');
        $this->assertSame(8000000, $this->posisiUnit(5, 1), 'Hak Unit 1 10jt -> 8jt');
        $this->assertSame(12000000, $this->posisiUnit(5, 2), 'Hak Unit 2 10jt -> 12jt');

        $this->assertSame(1000000, (int) $this->model(ModelHutangPiutang::class)->find(911)->sisa, 'Sisa hutang 3jt - 2jt');
        $this->assertSame(1000000, (int) $this->model(ModelHutangPiutang::class)->find(912)->sisa, 'Pasangan piutang ikut berkurang');

        // Ledger akun 5: PERSIS 2 leg atribusi, dan NOL leg fisik.
        $this->assertSame(2, $this->model(ModelTransaksiKasBank::class)
            ->where('akun_kas_bank_id', 5)
            ->where('jenis', ModeKasBank::JENIS_ANTAR_UNIT)
            ->where('sumber_tipe', 'antar_unit_atribusi')
            ->countAllResults());
        $this->assertSame(0, $this->model(ModelTransaksiKasBank::class)
            ->where('akun_kas_bank_id', 5)
            ->where('jenis', ModeKasBank::JENIS_ANTAR_UNIT)
            ->groupStart()
                ->where('sumber_tipe IS NULL', null, false)
                ->orWhere('sumber_tipe !=', 'antar_unit_atribusi')
            ->groupEnd()
            ->countAllResults(), 'Tidak ada baris transfer fisik palsu');

        // Invariant: fisik == legacy(0) + posisi unit (8jt + 12jt).
        $this->assertSame(
            \App\Services\Finance\KasBankCutoffService::INV_SEIMBANG,
            $svc->cekInvariant(5)['status']
        );

        // Lanjut ke ACCEPTANCE B (reversal) di test berikut agar tidak mengulang setup.
        $this->assertTrue(true);
    }

    /**
     * ACCEPTANCE B — reversal atribusi mengembalikan hak kedua unit DAN
     * sisa H/P, tanpa menyisakan leg leder (tidak ada yatim/duplikat).
     */
    public function testAtribusiReversalMengembalikanHakDanSisaTepat(): void
    {
        // Baseline sama persis dengan ACCEPTANCE A, lalu bayar 2jt.
        $this->db->query("DELETE FROM db_saldo_awal_kas_bank WHERE akun_kas_bank_id = 5");
        $this->db->query("INSERT INTO db_saldo_awal_kas_bank (akun_kas_bank_id, tanggal, saldo, keterangan, status) VALUES
            (5, '2026-10-09', 20000000, 'Koran 20jt', 'VERIFIED')");
        $this->db->query("DELETE FROM db_alokasi_saldo_kas_bank");
        $this->db->query("INSERT INTO db_alokasi_saldo_kas_bank (akun_kas_bank_id, unit_id, nominal, keterangan) VALUES
            (5, 1, 10000000, 'Alokasi Unit 1'),
            (5, 2, 10000000, 'Alokasi Unit 2')");
        $this->db->query("INSERT INTO db_hutang_piutang (id, kode, jenis, sumber_tipe, sumber_id, is_projection, pihak_tipe, pihak_id, lawan_unit_id, nama_pihak, tanggal, uraian, total, total_dibayar, sisa, status, unit_id, input_by, deleted) VALUES
            (911, 'H-911', 'hutang', 'mutasi_unit', 998, 0, 'unit', 1, 2, 'Unit A', '2026-10-08', 'Mutasi barang', 3000000, 0, 3000000, 'belum_lunas', 1, 43, 0),
            (912, 'P-912', 'piutang', 'mutasi_unit', 998, 0, 'unit', 2, 1, 'Unit B', '2026-10-08', 'Mutasi barang', 3000000, 0, 3000000, 'belum_lunas', 2, 43, 0)");

        $tok = 'tok-acc-b';
        $this->sesiDenganToken($tok);
        $this->post('kas_bank/antar-unit/save', [
            'hutang_piutang_id' => '911',
            'akun_pengirim_id'  => '5',
            'akun_penerima_id'  => '5',
            'jumlah'            => '2000000',
            'tanggal'           => $this->tglMulai,
            'keterangan'        => 'Pelunasan 2jt atribusi',
            'submit_token'      => $tok,
        ])->assertStatus(302);

        // Reversal.
        $this->sesi();
        $this->post('kas_bank/antar-unit/reversal-atribusi/911')->assertStatus(302);

        $svc = new \App\Services\Finance\KasBankCutoffService();
        $this->assertSame(20000000, $svc->saldoFisik(5, $this->tglMulai), 'Fisik tetap 20jt sepanjang siklus');
        $this->assertSame(10000000, $this->posisiUnit(5, 1), 'Hak Unit 1 kembali 10jt');
        $this->assertSame(10000000, $this->posisiUnit(5, 2), 'Hak Unit 2 kembali 10jt');
        $this->assertSame(3000000, (int) $this->model(ModelHutangPiutang::class)->find(911)->sisa, 'Sisa hutang dipulihkan');
        $this->assertSame(3000000, (int) $this->model(ModelHutangPiutang::class)->find(912)->sisa, 'Pasangan piutang dipulihkan');

        // Tidak ada leg tersisa & tidak ada catatan pembayaran tersisa.
        $this->assertSame(0, $this->model(ModelTransaksiKasBank::class)
            ->where('sumber_tipe', 'antar_unit_atribusi')
            ->countAllResults(), 'Tidak ada leg atribusi yatim');
        $this->assertSame(0, $this->model(ModelTransaksiKasBank::class)
            ->where('jenis', ModeKasBank::JENIS_ANTAR_UNIT)
            ->countAllResults(), 'Tidak ada leg fisik apapun');
        $this->assertSame(0, $this->model(ModelPembayaranHutangPiutang::class)
            ->where('referensi_tipe', 'antar_unit_atribusi')
            ->countAllResults(), 'Catatan pembayaran dihapus');
        $this->assertSame(
            \App\Services\Finance\KasBankCutoffService::INV_SEIMBANG,
            $svc->cekInvariant(5)['status']
        );
    }

    /**
     * ACCEPTANCE C — regresi:
     * 1. rekening BEDA tetap membuat 2 leg FISIK (perilaku lama utuh);
     * 2. Finance/HO sebagai pengirim tetap ditolak untuk non-ROOT/Finance;
     * 3. tanggal sebelum 10-10 (periode mulai) tetap ditolak;
     * 4. baseline (alokasi + statement) tidak ikut berubah oleh mutasi harian.
     */
    public function testAtribusiTidakMengubahPerilakuRekeningBedaFinanceDanTanggal(): void
    {
        $svc = new \App\Services\Finance\KasBankCutoffService();

        // (1) Rekening BEDA: BNI Unit A (akun 2) -> BNI Unit B (akun 4).
        // Statement + alokasi supaya posisi unit pengirim cukup.
        $this->db->query("INSERT INTO db_saldo_awal_kas_bank (akun_kas_bank_id, tanggal, saldo, keterangan, status) VALUES
            (2, '2026-10-09', 500000, 'Koran BNI Unit A', 'VERIFIED')");
        $this->db->query("INSERT INTO db_alokasi_saldo_kas_bank (akun_kas_bank_id, unit_id, nominal, keterangan) VALUES
            (2, 1, 500000, 'Alokasi BNI Unit A')");
        $this->assertSame(500000, $this->posisiUnit(2, 1));

        $tok = 'tok-acc-c-fisik';
        $this->sesiDenganToken($tok);
        $this->post('kas_bank/antar-unit/save', [
            'hutang_piutang_id' => '901',
            'akun_pengirim_id'  => '2',
            'akun_penerima_id'  => '4',
            'jumlah'            => '200000',
            'tanggal'           => $this->tglMulai,
            'keterangan'        => 'Transfer fisik beda rekening',
            'submit_token'      => $tok,
        ])->assertStatus(302);

        // Dua leg FISIK (sumber_tipe NULL / 'antar_unit') — bukan atribusi.
        $this->assertSame(2, $this->model(ModelTransaksiKasBank::class)
            ->where('jenis', ModeKasBank::JENIS_ANTAR_UNIT)
            ->groupStart()
                ->where('sumber_tipe IS NULL', null, false)
                ->orWhere('sumber_tipe !=', 'antar_unit_atribusi')
            ->groupEnd()
            ->countAllResults(), 'Rekening beda tetap 2 leg fisik (KELUAR NULL, MASUK antar_unit)');
        $this->assertSame(0, $this->model(ModelTransaksiKasBank::class)
            ->where('sumber_tipe', 'antar_unit_atribusi')
            ->countAllResults(), 'Tidak ada leg atribusi pada rekening beda');
        $this->assertSame(300000, $this->posisiUnit(2, 1), 'Posisi fisik Unit 1 turun 500000 -> 300000');

        // (2) Finance/HO (is_finance_ho=1, bank '3') sebagai pengirim ditolak
        // untuk Admin Cabang (role 35) — perilaku lama dipertahankan.
        $this->db->query("INSERT INTO db_akun_kas_bank (idakun_kas_bank, unit_id, tipe, nama_akun, bank_idbank, no_akun_coa, status, is_shared, is_finance_ho) VALUES
            (9, NULL, 'BANK', 'IRA Finance', '3', '1010202090', 'aktif', 1, 1)");
        $tok2 = 'tok-acc-c-ira';
        $this->db->query("INSERT INTO db_akun (ID_AKUN, ID_UNIT, ID_JABATAN, NAMA_AKUN)
            VALUES (44, 1, 35, 'Admin Cabang')");
        $this->withSession([
            'logged_in'        => true,
            'ID_AKUN'          => 44,
            'ID_UNIT'          => 1,
            'ID_JABATAN'       => 35,
            'kb_submit_' . $tok2 => time(),
        ]);
        $this->post('kas_bank/antar-unit/save', [
            'hutang_piutang_id' => '901',
            'akun_pengirim_id'  => '9',
            'akun_penerima_id'  => '5',
            'jumlah'            => '100000',
            'tanggal'           => $this->tglMulai,
            'keterangan'        => 'Coba pakai IRA sebagai sumber',
            'submit_token'      => $tok2,
        ])->assertStatus(302);
        $this->assertSame(0, $this->model(ModelTransaksiKasBank::class)
            ->where('akun_kas_bank_id', 9)
            ->countAllResults(), 'Finance/HO sebagai sumber ditolak (role 35)');

        // (3) Tanggal sebelum 10-10 (tglMulai) ditolak, baseline tidak berubah.
        $nAlokasiSebelum = (int) $this->db->table('db_alokasi_saldo_kas_bank')
            ->where('akun_kas_bank_id', 5)
            ->selectSum('nominal')->get()->getRow()->nominal ?? 0;
        $nLedgerSebelum = $this->model(ModelTransaksiKasBank::class)
            ->where('jenis', ModeKasBank::JENIS_ANTAR_UNIT)
            ->countAllResults();
        $sisaHpSebelum = (int) $this->model(ModelHutangPiutang::class)->find(901)->sisa;
        $tok3 = 'tok-acc-c-tgl';
        $this->sesiDenganToken($tok3);
        $this->post('kas_bank/antar-unit/save', [
            'hutang_piutang_id' => '901',
            'akun_pengirim_id'  => '5',
            'akun_penerima_id'  => '5',
            'jumlah'            => '100000',
            'tanggal'           => '2026-10-09',
            'keterangan'        => 'Tanggal sebelum periode',
            'submit_token'      => $tok3,
        ])->assertStatus(302);
        $this->assertSame($nLedgerSebelum, $this->model(ModelTransaksiKasBank::class)
            ->where('jenis', ModeKasBank::JENIS_ANTAR_UNIT)
            ->countAllResults(), 'Tanggal sebelum cut-off tidak menulis ledger');
        $this->assertSame($sisaHpSebelum, (int) $this->model(ModelHutangPiutang::class)->find(901)->sisa, 'Sisa H/P tidak berubah');
        $nAlokasiSesudah = (int) $this->db->table('db_alokasi_saldo_kas_bank')
            ->where('akun_kas_bank_id', 5)
            ->selectSum('nominal')->get()->getRow()->nominal ?? 0;
        $this->assertSame($nAlokasiSebelum, $nAlokasiSesudah, 'Alokasi baseline tidak ikut berubah');
        $this->assertSame(
            \App\Services\Finance\KasBankCutoffService::INV_SEIMBANG,
            $svc->cekInvariant(5)['status']
        );
    }

    /**
     * Form bayar antar unit punya dua dropdown rekening yang dihasilkan
     * `canUseAsSource()` / `canUseAsDestination()`; daftar SUMBER MENOLAK
     * `unitId = null`. Karena itu, untuk pengguna lintas unit yang belum
     * memilih unit (konsolidasi), rekening sumber selalu kosong.
     *
     * Dulu halaman ini satu-satunya di modul Kas & Bank tanpa pemilih unit,
     * sehingga user lintas unit tidak punya jalan keluar: "Bayar DARI" dan
     * "Dibayar KE" hanya berisi placeholder dan pelunasan mustahil diisi.
     */
    public function testAntarUnitPunyaPemilihUnitSupayaRekeningTidakKosong(): void
    {
        $this->sesi(); // Root, lintas unit -> tanpa `unit_id` jadi konsolidasi.

        $html = (string) $this->get('kas_bank/antar-unit')->getBody();

        $this->assertSame(
            1,
            preg_match('/<select\b[^>]*\bname="unit_id"/i', $html),
            'Halaman antar unit harus menyediakan pemilih unit'
        );
        $this->assertStringContainsString(
            'Belum ada rekening yang bisa dipilih',
            $html,
            'State konsolidasi harus menjelaskan kenapa rekening kosong'
        );
        $this->assertSame(
            [],
            $this->opsiDropdown($html, 'akun_pengirim_id'),
            'Tanpa unit leg tidak ada satu pun rekening sumber yang sah'
        );

        // Setelah unit dipilih: rekening SUMBER milik unit itu, sedangkan
        // rekening TUJUAN mengikuti unit BERPIUTANG (lawan hutang) — hutang
        // 901 unit 1 berlawan dengan unit 2, jadi yang tampil rekening unit 2.
        $htmlUnit1 = (string) $this->get('kas_bank/antar-unit?unit_id=1')->getBody();

        $this->assertMatchesRegularExpression(
            '/<option value="1"[^>]*selected/i',
            $htmlUnit1,
            'Unit yang dipilih harus ter-selected di pemilih unit'
        );

        $sumber = $this->opsiDropdown($htmlUnit1, 'akun_pengirim_id');
        $this->assertContains(1, $sumber, 'KAS Unit A wajib ada di akun_pengirim_id');
        $this->assertContains(6, $sumber, 'BANK Unit A wajib ada di akun_pengirim_id');
        $this->assertNotContains(3, $sumber, 'Rekening Unit B tidak boleh jadi sumber');

        $tujuan = $this->opsiDropdown($htmlUnit1, 'akun_penerima_id');
        $this->assertContains(3, $tujuan, 'Rekening Unit B (berpiutang) wajib jadi tujuan');
        $this->assertContains(4, $tujuan, 'Bank Unit B (berpiutang) wajib jadi tujuan');
        $this->assertNotContains(6, $tujuan, 'Rekening unit pembayar tidak boleh jadi tujuan');
    }

    /**
     * Tabel antar unit menampilkan nama unit LAWAN (cabang yang menerima /
     * memberi barang) lewat peta unit LENGKAP dari controller, bukan fallback
     * "U<id>". Admin cabang unit 1 hanya punya scope unit 1, sedangkan H/P
     * barunya berlawan dengan Unit 4 yang ada di DB tapi di luar scope —
     * kolom "Pemberi barang · berpiutang" harus menulis "Cabang Patrang".
     */
    public function testTabelAntarUnitMenampilkanNamaUnitLawanDiLuarScope(): void
    {
        $this->db->query("INSERT INTO db_unit (idunit, NAMA_UNIT) VALUES (4, 'Cabang Patrang')");
        $this->db->query("INSERT INTO db_hutang_piutang (id, kode, jenis, sumber_tipe, sumber_id, is_projection,
            pihak_tipe, pihak_id, lawan_unit_id, nama_pihak, tanggal, uraian, total, total_dibayar, sisa,
            status, unit_id, input_by, deleted) VALUES
            (931, 'H-931', 'hutang', 'mutasi_unit', 997, 0, 'unit', 1, 4, 'Patrang', '2026-10-08',
             'Mutasi barang', 500000, 0, 500000, 'belum_lunas', 1, 43, 0)");

        $this->sesiAdminCabang(); // scope hanya unit 1
        $html = (string) $this->get('kas_bank/antar-unit?unit_id=1')->getBody();

        $this->assertStringContainsString(
            'Cabang Patrang',
            $html,
            'Nama unit lawan di luar scope user harus tampil, bukan "U4"'
        );
        $this->assertStringNotContainsString(
            'U4',
            $html,
            'Fallback "U<id>" tidak boleh muncul selama unit lawan ada di DB'
        );
    }

    public function testListPositionsDefaultMenghilangkanLegacy(): void
    {
        $m = $this->model(ModelHutangPiutang::class);
        $m->insert([
            'kode' => 'H-903', 'jenis' => 'hutang', 'sumber_tipe' => 'manual',
            'pihak_tipe' => 'supplier', 'pihak_id' => 1, 'nama_pihak' => 'Supplier Lama',
            'tanggal' => '2025-06-01', 'total' => 250000, 'total_dibayar' => 0,
            'sisa' => 250000, 'status' => 'belum_lunas', 'unit_id' => 1, 'deleted' => 0,
            'scope' => 'legacy', 'cutoff_reason' => 'LEGACY_CUTOFF',
        ]);

        $svc = new HutangPiutangService();
        $default = array_column($svc->listPositions(['jenis' => 'hutang']), 'kode');
        $this->assertNotContains('H-903', $default);
        $this->assertContains('H-901', $default);

        $semua = array_column($svc->listPositions(['jenis' => 'hutang', 'scope' => 'semua']), 'kode');
        $this->assertContains('H-903', $semua);

        $legacy = array_column($svc->listPositions(['jenis' => 'hutang', 'scope' => 'legacy']), 'kode');
        $this->assertContains('H-903', $legacy);
        $this->assertNotContains('H-901', $legacy);
    }

    public function testRingkasanTidakMenghitungLegacy(): void
    {
        // Isolasi: seed memuat H/P mutasi_unit; test ini khusus sumber manual.
        $this->db->table('hutang_piutang')->where('sumber_tipe', 'mutasi_unit')->delete();

        // Hutang manual (authoritative) aktif -> terhitung di ringkasan.
        $m = $this->model(ModelHutangPiutang::class);
        $m->insert([
            'kode' => 'H-904', 'jenis' => 'hutang', 'sumber_tipe' => 'manual',
            'pihak_tipe' => 'supplier', 'pihak_id' => 1, 'nama_pihak' => 'Supplier Aktif',
            'tanggal' => '2026-10-15', 'total' => 100000, 'total_dibayar' => 0,
            'sisa' => 100000, 'status' => 'belum_lunas', 'unit_id' => 1, 'deleted' => 0,
            'scope' => 'active',
        ]);
        $id904 = (int) \Config\Database::connect()->table('hutang_piutang')
            ->where('kode', 'H-904')->get()->getRow()->id;
        $svc = new HutangPiutangService();
        $this->assertSame(100000, $svc->getRingkasan([1])['total_hutang']);

        // Setelah di-legacy (seperti hasil migration cut-off) -> hilang.
        $m->where('id', $id904)
            ->set(['scope' => 'legacy', 'cutoff_reason' => 'LEGACY_CUTOFF'])
            ->update();
        $this->assertSame(0, $svc->getRingkasan([1])['total_hutang']);

        // Yang sudah legacy sejak awal juga tidak dihitung.
        $m->insert([
            'kode' => 'H-905', 'jenis' => 'hutang', 'sumber_tipe' => 'manual',
            'pihak_tipe' => 'supplier', 'pihak_id' => 2, 'nama_pihak' => 'Supplier Lama',
            'tanggal' => '2025-06-01', 'total' => 250000, 'total_dibayar' => 0,
            'sisa' => 250000, 'status' => 'belum_lunas', 'unit_id' => 1, 'deleted' => 0,
            'scope' => 'legacy', 'cutoff_reason' => 'LEGACY_CUTOFF',
        ]);
        $this->assertSame(0, $svc->getRingkasan([1])['total_hutang']);
    }

    public function testRingkasanMemasukkanMutasiAntarUnitSesuaiStatus(): void
    {
        $this->db->table('hutang_piutang')->where('id >', 0)->delete();

        $m = $this->model(ModelHutangPiutang::class);
        $m->insert([
            'kode' => 'M-H-1', 'jenis' => 'hutang', 'sumber_tipe' => 'mutasi_unit',
            'sumber_id' => 1, 'pihak_tipe' => 'unit', 'pihak_id' => 2, 'lawan_unit_id' => 1,
            'nama_pihak' => 'Unit B', 'tanggal' => '2026-10-15',
            'jatuh_tempo' => date('Y-m-d', strtotime('-1 day')),
            'total' => 500000, 'total_dibayar' => 0, 'sisa' => 500000,
            'status' => 'belum_lunas', 'unit_id' => 2, 'deleted' => 0, 'scope' => 'active',
        ]);
        $m->insert([
            'kode' => 'M-P-1', 'jenis' => 'piutang', 'sumber_tipe' => 'mutasi_unit',
            'sumber_id' => 1, 'pihak_tipe' => 'unit', 'pihak_id' => 1, 'lawan_unit_id' => 2,
            'nama_pihak' => 'Unit A', 'tanggal' => '2026-10-15',
            'jatuh_tempo' => date('Y-m-d', strtotime('+30 days')),
            'total' => 500000, 'total_dibayar' => 0, 'sisa' => 500000,
            'status' => 'belum_lunas', 'unit_id' => 1, 'deleted' => 0, 'scope' => 'active',
        ]);

        $r = (new HutangPiutangService())->getRingkasan([1, 2]);

        $this->assertSame(500000, $r['total_hutang_antar_unit']);
        $this->assertSame(500000, $r['total_piutang_antar_unit']);
        $this->assertSame(500000, $r['total_hutang']);
        $this->assertSame(500000, $r['total_piutang']);
        $this->assertSame(1, $r['terlambat'], 'Hanya sisi hutang yang jatuh tempo kemarin');
        $this->assertSame(0, $r['jatuh_tempo']);
    }

    public function testStatusRingkasanHanyaDariSumberYangDihitung(): void
    {
        $this->db->table('hutang_piutang')->where('id >', 0)->delete();

        // Sumber tak dikenal: tidak masuk total, jadi tidak boleh masuk status.
        $this->model(ModelHutangPiutang::class)->insert([
            'kode' => 'X-1', 'jenis' => 'hutang', 'sumber_tipe' => 'sumber_lama',
            'pihak_tipe' => 'supplier', 'pihak_id' => 1, 'nama_pihak' => 'Lama',
            'tanggal' => '2026-10-01', 'jatuh_tempo' => date('Y-m-d', strtotime('-10 days')),
            'total' => 100000, 'total_dibayar' => 0, 'sisa' => 100000,
            'status' => 'belum_lunas', 'unit_id' => 1, 'deleted' => 0, 'scope' => 'active',
        ]);

        $r = (new HutangPiutangService())->getRingkasan([1]);

        $this->assertSame(0, $r['total_hutang']);
        $this->assertSame(0, $r['terlambat']);
    }

    public function testKasbonOpeningTetapTerhitung(): void
    {
        $m = $this->model(ModelHutangPiutang::class);
        $m->insert([
            'kode' => 'K-ON1', 'jenis' => 'piutang', 'sumber_tipe' => 'kasbon',
            'pihak_tipe' => 'pegawai', 'pihak_id' => 43, 'nama_pihak' => 'Pegawai',
            'tanggal' => '2025-08-01', 'total' => 300000, 'total_dibayar' => 0,
            'sisa' => 300000, 'status' => 'sebagian', 'unit_id' => 1, 'deleted' => 0,
            'scope' => 'opening',
        ]);
        $m->insert([
            'kode' => 'K-LG1', 'jenis' => 'piutang', 'sumber_tipe' => 'kasbon',
            'pihak_tipe' => 'pegawai', 'pihak_id' => 43, 'nama_pihak' => 'Pegawai',
            'tanggal' => '2025-07-01', 'total' => 50000, 'total_dibayar' => 50000,
            'sisa' => 0, 'status' => 'lunas', 'unit_id' => 1, 'deleted' => 0,
            'scope' => 'legacy',
        ]);

        $svc = new HutangPiutangService();
        // Hanya opening yang masih outstanding (legacy lunas dieksklusi).
        $this->assertSame(300000, $svc->getSisaKasbonPegawai(43, 1));

        // Kasbon opening tetap tampil di daftar default (bukan legacy).
        $kod = array_column($svc->listPositions(['jenis' => 'piutang']), 'kode');
        $this->assertContains('K-ON1', $kod);
        $this->assertNotContains('K-LG1', $kod); // kasbon legacy tidak tampil di default
    }

    public function testGetSaldoAkunHanyaMenghitungTransaksiSetelahCutoff(): void
    {
        $db = \Config\Database::connect('tests');
        // Statement baseline dihitung pada tanggal CUT-OFF (30 Sep), bukan
        // tanggal mulai periode. Pernah test ini menaruh statement di
        // '2026-10-01', yang membuat mutasi 15 Sep terhitung sebagai "legacy
        // yang masih dihitung" — dua kali menghitung saldo yang sama.
        $db->table('saldo_awal_kas_bank')->insert([
            'akun_kas_bank_id' => 1, 'tanggal' => '2026-09-30', 'saldo' => 500000,
            'keterangan' => 'OPENING', 'status' => 'VERIFIED',
        ]);

        $m = $this->model(ModelTransaksiKasBank::class);
        // Transaksi sebelum cut-off (legacy) harus diabaikan.
        $m->insert(['tanggal' => '2026-09-15', 'unit_id' => 1, 'akun_kas_bank_id' => 1, 'jenis' => 'kas_masuk', 'arah' => 'MASUK', 'jumlah' => 100000]);
        // Transaksi aktif (pada/setelah cut-off) dihitung.
        $m->insert(['tanggal' => '2026-10-15', 'unit_id' => 1, 'akun_kas_bank_id' => 1, 'jenis' => 'kas_masuk', 'arah' => 'MASUK', 'jumlah' => 50000]);
        $m->insert(['tanggal' => '2026-11-01', 'unit_id' => 1, 'akun_kas_bank_id' => 1, 'jenis' => 'kas_keluar', 'arah' => 'KELUAR', 'jumlah' => 20000]);

        $this->assertSame(530000, $m->getSaldoAkun(1));
    }

    // =====================================================================
    // [F2] REKENING BERSAMA: PINDAH SALDO TIDAK BOLEH LEWAT SALDO UNIT LAIN
    //
    // Rekening 5 (BCA Bersama) dipakai Unit 1 dan Unit 2. `canUseAsSource()`
    // hanya membuktikan AKSES; `cekTarikUnit()` yang membuktikan POSISI.
    // Tanpa yang kedua, PINDAH SALDO jadi jalur bypass "Tarik milik 1 unit".
    // =====================================================================

    private function posisiUnit(int $akunId, int $unitId): int
    {
        $svc = new \App\Services\Finance\KasBankCutoffService();
        return $svc->posisiUnit($akunId, $unitId, $this->tglMulai);
    }

    public function testPindahSaldoDitolakSaatPosisiUnitTidakCukup(): void
    {
        // Alokasi = entitlement. Nominal 0 = punya hak, saldo belum dialokasikan.
        $this->db->query("INSERT INTO db_alokasi_saldo_kas_bank (akun_kas_bank_id, unit_id, nominal, keterangan) VALUES
            (5, 1, 0, 'Hak pakai BCA Bersama'),
            (5, 2, 0, 'Hak pakai BCA Bersama')");

        $this->assertSame(0, $this->posisiUnit(5, 1), 'Awal: posisi Unit 1 nol');
        $this->assertSame(0, $this->posisiUnit(5, 2), 'Awal: posisi Unit 2 nol');

        // Saldo FISIK rekening shared ample (dari statement), tapi posisi Unit 2
        // nol. Guard harus menolak.
        $this->assertSame(
            800000,
            (new \App\Services\Finance\KasBankCutoffService())->saldoFisik(5, $this->tglMulai),
            'Saldo fisik shared harus ample supaya test benar-benar menguji posisi, bukan fisik'
        );

        $this->db->query("INSERT INTO db_akun (ID_AKUN, ID_UNIT, ID_JABATAN, NAMA_AKUN) VALUES (45, 2, 1, 'Finance Unit 2')");
        // Token WAJIB di sesi: tanpa ini guard token menolak duluan dan test
        // jadi hijau karena alasan yang salah.
        $this->withSession([
            'logged_in'           => true,
            'ID_AKUN'             => 45,
            'ID_UNIT'             => 2,
            'ID_JABATAN'          => 1,
            'kb_submit_tok-shared-deny' => time(),
        ]);

        // Tujuan = rekening bank milik Unit 2 sendiri, supaya guard ini
        // benar-benar menguji POSISI saldo dan bukan ditolak karena
        // destination di luar scope (akun 6 milik Unit 1).
        $r = $this->post('kas_bank/transfer/save', [
            'akun_asal_id'   => '5',
            'akun_tujuan_id' => '4',
            'jumlah'         => '100000',
            'tanggal'        => $this->tglMulai,
            'keterangan'     => 'Pakai saldo unit lain',
            'submit_token'   => 'tok-shared-deny',
        ]);
        $r->assertStatus(302);

        $this->assertSame(
            0,
            $this->model(ModelTransaksiKasBank::class)->where('jenis', ModeKasBank::JENIS_TRANSFER)->countAllResults(),
            'Pindah saldo yang melebihi posisi unit harus DITOLAK walau saldo fisik cukup'
        );
    }

    public function testPindahSaldoDiterimaSaatPosisiUnitCukup(): void
    {
        $this->db->query("INSERT INTO db_alokasi_saldo_kas_bank (akun_kas_bank_id, unit_id, nominal, keterangan) VALUES
            (5, 1, 500000, 'Hak pakai BCA Bersama'),
            (6, 1, 0, 'Hak pakai BCA Unit A')");

        $tok = 'tok-shared-allow';
        $this->sesiDenganToken($tok);

        $r = $this->post('kas_bank/transfer/save', [
            'akun_asal_id'   => '5',
            'akun_tujuan_id' => '6',
            'jumlah'         => '100000',
            'tanggal'        => $this->tglMulai,
            'keterangan'     => 'Pakai saldo sendiri',
            'submit_token'   => $tok,
        ]);
        $r->assertStatus(302);

        $m = $this->model(ModelTransaksiKasBank::class);
        $this->assertSame(2, $m->where('jenis', ModeKasBank::JENIS_TRANSFER)->countAllResults());
        $this->assertSame(400000, $this->posisiUnit(5, 1), 'Posisi Unit 1 harus berkurang sesuai nominal');

        // Subtype terekam: tab Pindah Saldo tidak boleh menampilkan Setor/Tarik.
        $this->assertSame(
            [KasBankSetorTarikService::SUMBER_TIPE_PINDAH_SALDO],
            array_values(array_unique(array_column($m->select('sumber_tipe')->findAll(), 'sumber_tipe'))),
            'Kedua kaki Pindah Saldo harus bertype PINDAH_SALDO'
        );
    }

    /**
     * REGRESI bug produksi: Pindah Saldo ditolak padahal kas tidak keluar
     * sistem, hanya karena statement rekening sumber belum diverifikasi
     * Finance ("Rekening asal … belum punya statement yang diverifikasi
     * Finance pada 2026-10-09.").
     *
     * Pindah Saldo adalah perpindahan BANK -> BANK internal. Sisi sumber
     * dijamin cekTarikUnit() (posisi hak unit), bukan status statement, jadi
     * kewajiban statement VERIFIED dihapus untuk alur ini. Rekening CV
     * (akun 55, bank_idbank '2', masuk config `rekeningWajibStatementByBank`)
     * sengaja dibuat TANPA baris statement: terbukti guard lama akan menolak
     * (`wajibStatementVerifikasi()=true`, `statementVerified()=false`) tapi
     * Pindah Saldo tetap harus berhasil. Alur Setor/Tarik dan pembayaran
     * antar unit rekening BEDA tidak terpengaruh (tes terpisah).
     */
    public function testPindahSaldoBerhasilTanpaStatementTerverifikasi(): void
    {
        // Akun CV seperti produksi (bank '2' = wajib statement, shared) tanpa
        // baris statement sama sekali; alokasi Unit 1 cukup untuk nominal.
        $this->db->query("INSERT INTO db_akun_kas_bank (idakun_kas_bank, unit_id, tipe, nama_akun, bank_idbank, no_akun_coa, status, is_shared) VALUES
            (55, NULL, 'BANK', 'CV Bersama Unit 1&2', '2', '1010202050', 'aktif', 1)");
        $this->db->query("INSERT INTO db_alokasi_saldo_kas_bank (akun_kas_bank_id, unit_id, nominal, keterangan) VALUES
            (55, 1, 5000000, 'Alokasi Unit 1 CV')");

        $policy = new \App\Services\Finance\EntitlementPolicyService();
        $cutoff = new \App\Services\Finance\KasBankCutoffService();
        $this->assertTrue($policy->wajibStatementVerifikasi(55), 'CV bank_idbank=2 wajib statement di alur lain');
        $this->assertFalse($cutoff->statementVerified(55, $this->tglMulai), 'tanpa baris statement -> guard lama pasti menolak');

        $tok = 'tok-pindah-cv-no-stmt';
        $this->sesiDenganToken($tok);
        $r = $this->post('kas_bank/transfer/save', [
            'akun_asal_id'   => '55',
            'akun_tujuan_id' => '6',
            'jumlah'         => '100000',
            'tanggal'        => $this->tglMulai,
            'keterangan'     => 'Pindah saldo CV tanpa statement terverifikasi',
            'submit_token'   => $tok,
        ]);
        $r->assertStatus(302);
        $this->assertSame('', $this->flashGagal(), 'Pindah Saldo tidak boleh ditolak guard statement');

        $m = $this->model(ModelTransaksiKasBank::class);
        $this->assertSame(2, $m->where('jenis', ModeKasBank::JENIS_TRANSFER)->countAllResults());
        $this->assertSame(
            [KasBankSetorTarikService::SUMBER_TIPE_PINDAH_SALDO],
            array_values(array_unique(array_column($m->select('sumber_tipe')->findAll(), 'sumber_tipe'))),
            'Kedua kaki tetap PINDAH_SALDO'
        );
        $this->assertSame(4900000, $this->posisiUnit(55, 1), 'Posisi Unit 1 berkurang sesuai nominal');
    }

    /**
     * Regresi arah berlawanan: tanpa statement sekalipun, Pindah Saldo tetap
     * DITOLAK kalau posisi hak unit tidak mencukupi (nominal > alokasi). Ini
     * bukti penghapusan guard statement tidak melonggarkan validasi saldo.
     */
    public function testPindahSaldoTetapMenolakSaatPosisiUnitKurangTanpaStatement(): void
    {
        $this->db->query("INSERT INTO db_akun_kas_bank (idakun_kas_bank, unit_id, tipe, nama_akun, bank_idbank, no_akun_coa, status, is_shared) VALUES
            (55, NULL, 'BANK', 'CV Bersama Unit 1&2', '2', '1010202050', 'aktif', 1)");
        $this->db->query("INSERT INTO db_alokasi_saldo_kas_bank (akun_kas_bank_id, unit_id, nominal, keterangan) VALUES
            (55, 1, 50000, 'Alokasi Unit 1 CV kecil')");

        $this->assertFalse(
            (new \App\Services\Finance\KasBankCutoffService())->statementVerified(55, $this->tglMulai),
            'sumber sengaja tanpa statement terverifikasi'
        );

        $tok = 'tok-pindah-cv-kurang';
        $this->sesiDenganToken($tok);
        $r = $this->post('kas_bank/transfer/save', [
            'akun_asal_id'   => '55',
            'akun_tujuan_id' => '6',
            'jumlah'         => '100000',
            'tanggal'        => $this->tglMulai,
            'keterangan'     => 'Pindah saldo melebihi posisi unit CV',
            'submit_token'   => $tok,
        ]);
        $r->assertStatus(302);
        $this->assertStringContainsString('tidak cukup untuk menarik', $this->flashGagal());

        $this->assertSame(
            0,
            $this->model(ModelTransaksiKasBank::class)->where('jenis', ModeKasBank::JENIS_TRANSFER)->countAllResults(),
            'Pindah saldo yang melebihi posisi unit harus ditolak walau guard statement sudah dihapus'
        );
        $this->assertSame(50000, $this->posisiUnit(55, 1), 'posisi sumber tidak boleh bergeser saat ditolak');
    }

    /**
     * (C) Transfer antar unit ke rekening bersama hanya menaikkan posisi unit
     * PENERIMA, bukan posisi unit pengirim.
     *
     * Ini yang hilang kalau leg MASUK antar unit di-stamp unit pengirim:
     * saldo Unit 2 masuk rekening Unit 1 atas nama Unit 1, padahal laci
     * Unit 1 tidak pernah bergerak.
     */
    public function testAntarUnitKeRekeningBersamaHanyaMenaikkanPosisiPenerima(): void
    {
        // Rekening bersama (5) dialokasikan ke Unit 1 (pemilik posisi) dan
        // punya hak saja di Unit 2; rekening 4 milik Unit 2 (penerima).
        $this->db->query("INSERT INTO db_alokasi_saldo_kas_bank (akun_kas_bank_id, unit_id, nominal, keterangan) VALUES
            (5, 1, 500000, 'Hak pakai BCA Bersama'),
            (5, 2, 0, 'Hak pakai BCA Bersama'),
            (4, 2, 500000, 'Hak pakai BNI Unit B')");

        $this->assertSame(500000, $this->posisiUnit(5, 1), 'Awal: posisi Unit 1 di shared');
        $this->assertSame(0, $this->posisiUnit(5, 2), 'Awal: posisi Unit 2 di shared nol');

        // Hutang 901 = piutang Unit 1 atas Unit 2. Unit 1 membayar dari
        // rekening bersama (5); dana masuk ke rekening Unit 2 (4).
        $tok = 'tok-shared-into';
        $this->sesiDenganToken($tok);

        $this->post('kas_bank/antar-unit/save', [
            'hutang_piutang_id' => '901',
            'akun_pengirim_id'  => '5',
            'akun_penerima_id'  => '4',
            'jumlah'            => '200000',
            'tanggal'           => $this->tglMulai,
            'keterangan'        => 'Bayar ke Unit 2 via rekening bersama',
            'submit_token'      => $tok,
        ])->assertStatus(302);

        $this->assertSame(
            300000,
            $this->posisiUnit(5, 1),
            'Unit pengirim (1) yang kehilangan 200rb dari rekening bersama'
        );
        $this->assertSame(
            0,
            $this->posisiUnit(5, 2),
            'Posisi Unit 2 di rekening bersama tidak boleh berubah'
        );

        // Leg MASUK harus ter-stamp unit PENERIMA (2), bukan unit pengirim (1).
        $masuk = $this->model(ModelTransaksiKasBank::class)
            ->where('jenis', ModeKasBank::JENIS_ANTAR_UNIT)
            ->where('arah', ModeKasBank::ARAH_MASUK)
            ->first();
        $this->assertNotNull($masuk, 'Leg MASUK antar unit harus ada');
        $this->assertSame(
            2,
            (int) $masuk->unit_id,
            'Leg MASUK harus di-stamp unit PENERIMA'
        );
    }

    public function testPindahSaldoDenganKasDitolak(): void
    {
        $this->db->query("INSERT INTO db_alokasi_saldo_kas_bank (akun_kas_bank_id, unit_id, nominal, keterangan) VALUES
            (5, 1, 500000, 'Hak pakai BCA Bersama')");
        $this->db->query("INSERT INTO db_opening_kas
            (akun_kas_bank_id, unit_id, tanggal, opening, real_cash, selisih, status, keterangan)
            VALUES (1, 1, '$this->tglCutoff', 500000, 500000, 0, 'TERVERIFIKASI', 'Opening laci Unit A')");

        // KAS <-> BANK bukan Pindah Saldo: itu Setor/Tarik dan wajib lewat
        // KasBankSetorTarikService (guard baseline + cek saldo ikut jalan).
        $tok = 'tok-kas-bank';
        $this->sesiDenganToken($tok);

        $this->post('kas_bank/transfer/save', [
            'akun_asal_id'   => '5',
            'akun_tujuan_id' => '1',
            'jumlah'         => '100000',
            'tanggal'        => $this->tglMulai,
            'keterangan'     => 'Bank ke KAS',
            'submit_token'   => $tok,
        ])->assertStatus(302);

        $this->assertSame(
            0,
            $this->model(ModelTransaksiKasBank::class)->where('jenis', ModeKasBank::JENIS_TRANSFER)->countAllResults(),
            'Rekening KAS tidak boleh dipakai lewat Pindah Saldo'
        );
    }

    // =====================================================================
    // [M3] GUARD SUBTYPE PINDAH SALDO
    //
    // Semua `jenis = TRANSFER_INTERNAL` berbagi satu nilai, jadi tab "Pindah
    // Saldo" harus menyaring lewat `sumber_tipe`. Tanpa itu, Setor/Tarik tampil
    // seolah-olah Pindah Saldo dan link reversal-nya memakai tab yang salah.
    // =====================================================================

    /**
     * Satu kaki KELUAR `TRANSFER_INTERNAL` dengan subtype tertentu. Nomor
     * rekening 2 -> 6, keduanya BANK Unit 1, jadi selalu lolos scope.
     */
    private function insertSubtypeRow(string $ref, string $subtype, int $unit = 1): void
    {
        $this->db->query(
            'INSERT INTO db_transaksi_kas_bank
                (tanggal, unit_id, akun_kas_bank_id, jenis, arah, jumlah, akun_tujuan_id,
                 transfer_ref, submission_key, sumber_tipe, keterangan, created_at)
             VALUES (?, ?, 2, ?, ?, 100000, 6, ?, NULL, ?, ?, "' . $this->tglMulai . ' 09:00:00")',
            [
                $this->tglMulai,
                $unit,
                ModeKasBank::JENIS_TRANSFER,
                ModeKasBank::ARAH_KELUAR,
                $ref,
                $subtype,
                'subtype ' . $subtype,
            ]
        );
    }

    /**
     * Render tab Pindah Saldo dan kembalikan body HTML-nya. Assertion dilakukan
     * pada output yang benar-benar dirender user, bukan pada hasil query
     * internal — supaya filter subtitle yang salah ketahuan di test.
     */
    private function bodyPindahSaldo(): string
    {
        $this->sesi();
        $result = $this->get('kas_bank/transfer');
        $result->assertStatus(200);

        return (string) $result->getBody();
    }

    /**
     * Ambil `<option value=...>` dari satu `<select>` tertentu.
     *
     * Assertion per-dropdown, bukan per-body: kalau `akun_asal_id` dan
     * `akun_tujuan_id` dicek bareng, test tetap hijau saat policy-nya tertukar
     * (sumber dapat daftar tujuan dan sebaliknya).
     *
     * @return int[]
     */
    private function opsiDropdown(string $html, string $name): array
    {
        $ok = preg_match(
            '/<select\b[^>]*\bname="' . preg_quote($name, '/') . '"[^>]*>(.*?)<\/select>/si',
            $html,
            $m
        );
        $this->assertSame(1, $ok, "Select {$name} tidak ditemukan di halaman Kas & Bank");

        preg_match_all('/<option value="(\d+)"/i', $m[1], $vals);

        return array_map('intval', $vals[1]);
    }

    /**
     * [H1] Dua sisi form PINDH SALDO memakai policy BERBEDA.
     *
     * Aturan: Rekening Finance/HO (IRA, `is_finance_ho = 1`) boleh jadi
     * TUJUAN untuk unit yang punya rekening operasional sendiri, tapi TIDAK
     * boleh jadi SUMBER — hanya ROOT/Finance yang menarik dana Direksi.
     *
     * Bug yang dikunci: dulu kedua sisi memanggil helper yang sama, jadi KASIR
     * kehilangan IRA sebagai tujuan sah (dropdown kosong) ATAU, kalau diperbaiki
     * separuh, IRA bocor ke dropdown "Dari Akun" lalu ditolak saat submit.
     * Guard server sudah benar; yang salah ada di dropdown.
     */
    public function testPindahSaldoPakaiPolicyBerbedaUntukSumberDanTujuan(): void
    {
        // Rekening Finance/HO: tanpa unit, is_finance_ho = 1.
        $this->db->query("INSERT INTO db_akun_kas_bank
            (idakun_kas_bank, unit_id, tipe, nama_akun, bank_idbank, no_akun_coa, status, is_shared, is_finance_ho)
            VALUES (9, NULL, 'BANK', 'Kas Direksi', 'BNI-001', '1010202099', 'aktif', 0, 1)");

        // KASIR (role 35, non-lintas, unit 1).
        $this->sesiAdminCabang();
        $result = $this->get('kas_bank/transfer');
        $result->assertStatus(200);
        $html = (string) $result->getBody();

        // IRA hanya boleh masuk dropdown TUJUAN.
        $this->assertNotContains(
            9,
            $this->opsiDropdown($html, 'akun_asal_id'),
            'Rekening Finance/HO tidak boleh jadi SUMBER Pindah Saldo'
        );
        $this->assertContains(
            9,
            $this->opsiDropdown($html, 'akun_tujuan_id'),
            'Rekening Finance/HO harus tetap bisa jadi TUJUAN Pindah Saldo'
        );

        // Rekening unit yang visible tetap utuh di kedua sisi.
        foreach (['akun_asal_id', 'akun_tujuan_id'] as $select) {
            $opsi = $this->opsiDropdown($html, $select);
            $this->assertContains(6, $opsi, "Rekening BANK unit sendiri wajib ada di {$select}");
            $this->assertNotContains(4, $opsi, "Rekening BANK unit lain tidak boleh di {$select}");
            // KAS tidak boleh muncul sama sekali di Pindah Saldo.
            $this->assertNotContains(1, $opsi, "Rekening KAS tidak boleh ada di {$select}");
            $this->assertNotContains(3, $opsi, "Rekening KAS unit lain tidak boleh ada di {$select}");
        }
    }

    /**
     * Tab Pindah Saldo hanya menampilkan subtype PINDAH_SALDO.
     * SETOR_TUNAI dan PENARIKAN_TUNAI milik tab "Setor / Tarik Tunai".
     */
    public function testListPindahSaldoHanyaTampilkanSubtypePindahSaldo(): void
    {
        $this->insertSubtypeRow('TRF-SET', KasBankSetorTarikService::SUMBER_TIPE_SETOR);
        $this->insertSubtypeRow('TRF-TAR', KasBankSetorTarikService::SUMBER_TIPE_TARIK);
        $this->insertSubtypeRow('TRF-PS',  KasBankSetorTarikService::SUMBER_TIPE_PINDAH_SALDO);

        $body = $this->bodyPindahSaldo();

        $this->assertStringContainsString('TRF-PS', $body, 'Pindah Saldo harus tampil di tabnya');
        $this->assertStringNotContainsString('TRF-SET', $body, 'Setor Tunai tidak boleh tampil di tab Pindah Saldo');
        $this->assertStringNotContainsString('TRF-TAR', $body, 'Penarikan Tunai tidak boleh tampil di tab Pindah Saldo');
    }

    /**
     * Riwayat Pindah Saldo mengikuti unit terpilih walau rekeningnya SHARED.
     *
     * Account scope saja tidak memisahkan unit: saat Unit A dan Unit B memakai
     * rekening 5, memilih Unit A dulu tetap menampilkan transfer milik Unit B
     * karena query hanya memfilter id rekening. Kaki KELUAR menyimpan unit_id,
     * jadi riwayat harus difilter per unit. Mode konsolidasi tetap melihat semua.
     */
    public function testRiwayatPindahSaldoDifilterPerUnitWalauRekeningShared(): void
    {
        $this->db->query("INSERT INTO db_alokasi_saldo_kas_bank (akun_kas_bank_id, unit_id, nominal, keterangan) VALUES
            (5, 1, 500000, 'Hak pakai BCA Bersama Unit A'),
            (5, 2, 500000, 'Hak pakai BCA Bersama Unit B')");

        $insert = function (int $unit, int $tujuan, string $ref, string $jam): void {
            $this->db->query(
                'INSERT INTO db_transaksi_kas_bank
                    (tanggal, unit_id, akun_kas_bank_id, jenis, arah, jumlah, akun_tujuan_id,
                     transfer_ref, submission_key, sumber_tipe, keterangan, created_at)
                 VALUES (?, ?, 5, ?, ?, 100000, ?, ?, NULL, ?, ?, ?)',
                [
                    $this->tglMulai,
                    $unit,
                    ModeKasBank::JENIS_TRANSFER,
                    ModeKasBank::ARAH_KELUAR,
                    $tujuan,
                    $ref,
                    KasBankSetorTarikService::SUMBER_TIPE_PINDAH_SALDO,
                    'transfer unit ' . $unit,
                    $this->tglMulai . ' ' . $jam,
                ]
            );
        };
        $insert(1, 6, 'TRF-SH-U1', '09:00:00');
        $insert(2, 4, 'TRF-SH-U2', '09:00:01');

        // Admin unit 1: rekening shared 5 terlihat, tetapi hanya transfer unit 1.
        $this->sesiAdminCabang();
        $body = (string) $this->get('kas_bank/transfer')->getBody();
        $this->assertStringContainsString('TRF-SH-U1', $body, 'Transfer unit sendiri harus tetap tampil');
        $this->assertStringContainsString(
            'Unit A',
            $this->barisRiwayatPindahSaldo($body, 'TRF-SH-U1'),
            'Kolom unit harus menampilkan unit transaksi'
        );
        $this->assertStringNotContainsString(
            'TRF-SH-U2',
            $body,
            'Transfer unit lain pada rekening shared tidak boleh tampil saat unit 1 dipilih'
        );

        // ROOT tanpa pilihan unit = konsolidasi: semua unit tetap terlihat.
        $this->sesi();
        $bodyRoot = (string) $this->get('kas_bank/transfer')->getBody();
        $this->assertStringContainsString('TRF-SH-U1', $bodyRoot, 'Konsolidasi harus melihat unit 1');
        $this->assertStringContainsString('TRF-SH-U2', $bodyRoot, 'Konsolidasi harus melihat unit 2');
        $this->assertStringContainsString(
            'Unit A',
            $this->barisRiwayatPindahSaldo($bodyRoot, 'TRF-SH-U1'),
            'Baris unit 1 harus menampilkan Unit A'
        );
        $this->assertStringContainsString(
            'Unit B',
            $this->barisRiwayatPindahSaldo($bodyRoot, 'TRF-SH-U2'),
            'Baris unit 2 harus menampilkan Unit B'
        );
    }

    /**
     * [M2] Riwayat Pindah Saldo menampilkan NAMA rekening di kedua kolom.
     *
     * Lookup label harus memuat rekening yang HANYA sah sebagai tujuan.
     * Kalau controller mengirim `akun_sumber` saja, baris "Unit 1 -> IRA"
     * yang sah tetap dirender, tapi kolom tujuan jadi "-" karena rekening
     * IRA tidak ada di lookup.looked up by ID dari daftar source.
     *
     * Rekening IRA sengaja dipakai karena policy sumber MENOLAKNYA: jadi
     * rekening ini benar-benar hanya ada di `akun_tujuan`, tidak mungkin
     * ikut terbawa daftar source.
     */
    public function testRiwayatPindahSaldoRootKonsolidasiMenampilkanSatuBarisDenganLabelLengkap(): void
    {
        $this->db->query("INSERT INTO db_akun_kas_bank
            (idakun_kas_bank, unit_id, tipe, nama_akun, bank_idbank, no_akun_coa, status, is_shared, is_finance_ho)
            VALUES (9, NULL, 'BANK', 'Kas Direksi', 'BNI-001', '1010202099', 'aktif', 0, 1)");

        // Leg sah: rekening 9 (Finance/HO) -> rekening 6 (unit 1). Satu
        // transfer disimpan sebagai dua kaki; kaki MASUK tidak punya
        // akun_tujuan_id dan tidak boleh muncul sebagai transaksi kedua.
        $this->db->query(
            'INSERT INTO db_transaksi_kas_bank
                (tanggal, unit_id, akun_kas_bank_id, jenis, arah, jumlah, akun_tujuan_id,
                 transfer_ref, submission_key, sumber_tipe, keterangan, created_at)
             VALUES ("' . $this->tglMulai . '", 1, 9, ?, ?, 250000, 6, "TRF-LBL", NULL, ?, "dari IRA", "' . $this->tglMulai . ' 09:00:00")',
            [ModeKasBank::JENIS_TRANSFER, ModeKasBank::ARAH_KELUAR, KasBankSetorTarikService::SUMBER_TIPE_PINDAH_SALDO]
        );
        $this->db->query(
            'INSERT INTO db_transaksi_kas_bank
                (tanggal, unit_id, akun_kas_bank_id, jenis, arah, jumlah,
                 transfer_ref, submission_key, sumber_tipe, keterangan, created_at)
             VALUES ("' . $this->tglMulai . '", 1, 6, ?, ?, 250000, "TRF-LBL", NULL, ?, "kaki masuk", "' . $this->tglMulai . ' 09:00:01")',
            [ModeKasBank::JENIS_TRANSFER, ModeKasBank::ARAH_MASUK, KasBankSetorTarikService::SUMBER_TIPE_PINDAH_SALDO]
        );

        // ROOT membuka mode konsolidasi tanpa unit_id. IRA tetap harus diberi
        // label di riwayat walau dropdown berarah tidak memasukkannya tanpa
        // unit terpilih.
        $this->withSession([
            'logged_in'  => true,
            'ID_AKUN'    => 43,
            'ID_UNIT'    => 1,
            'ID_JABATAN' => 0,
        ]);

        $result = $this->get('kas_bank/transfer');
        $result->assertStatus(200);
        $body = (string) $result->getBody();

        $baris = $this->barisRiwayatPindahSaldo($body, 'TRF-LBL');
        preg_match_all('/<tr\b[^>]*>(.*?)<\/tr>/si', $body, $trs, PREG_SET_ORDER);
        $jumlahBarisTransfer = count(array_filter(
            $trs,
            static fn ($tr) => str_contains($tr[1], 'TRF-LBL')
        ));
        $this->assertSame(1, $jumlahBarisTransfer, 'Pasangan kaki ledger harus tampil sebagai satu transfer');
        $this->assertStringContainsString(
            'Kas Direksi',
            $baris,
            'Kolom pengirim harus menampilkan nama rekening IRA, bukan "-"'
        );
        $this->assertStringContainsString(
            'BCA Unit A',
            $baris,
            'Kolom penerima harus menampilkan nama rekening tujuan'
        );
    }

    /**
     * [M1] Badge tab Pindah Saldo tidak boleh menghitung kategori KAS.
     *
     * Badge lama "N Kas · M Bank" selalu me-render "0 Kas · M Bank" di tab ini
     * karena dataset halaman Pindah Saldo tidak pernah punya baris KAS. Itu
     * menyesatkan: user melihat angka Kas padahal tidak ada pilihan KAS sama
     * sekali di form. Badge harus menghitung rekening BANK saja.
     */
    public function testBadgePindahSaldoTidakMenampilkanKategoriKas(): void
    {
        $this->db->query("INSERT INTO db_alokasi_saldo_kas_bank (akun_kas_bank_id, unit_id, nominal, keterangan)
            VALUES (2, 1, 700000, 'Hak pakai BNI Unit A')");
        // Rekening 2 dibuat entitled supaya BADGE-nya ikut terhitung. Kalau
        // hanya rekening unit 1 yang visible, test tetap benar secara badge,
        // tapi tidak membuktikan KAS ikut dihitung lalu dikecualikan.
        $this->sesiAdminCabang();

        $body = $this->get('kas_bank/transfer')->getBody();

        $this->assertStringNotContainsString(
            '0 Kas',
            $body,
            'Badge Pindah Saldo tidak boleh menampilkan kategori Kas yang kosong'
        );
        $this->assertStringNotContainsString(
            'Kas ·',
            $body,
            'Badge Pindah Saldo tidak boleh memformat "Kas · Bank"'
        );
        $this->assertMatchesRegularExpression(
            '/\d+ Rekening Bank/',
            $body,
            'Badge Pindah Saldo harus menghitung rekening BANK saja'
        );
    }

    /**
     * Ambil isi `<tr>` satu baris riwayat Pindah Saldo berdasarkan transfer_ref.
     *
     * Assertion harus scoped ke baris tabel, bukan ke seluruh body: nama
     * rekening yang sama juga muncul sebagai `<option>` di dropdown form, jadi
     * cek ke seluruh body akan hijau walau kolom tabelnya render "-".
     */
    private function barisRiwayatPindahSaldo(string $html, string $ref): string
    {
        $ok = preg_match_all('/<tr\b[^>]*>(.*?)<\/tr>/si', $html, $trs, PREG_SET_ORDER);
        $this->assertGreaterThan(0, $ok, 'Tabel riwayat tidak ditemukan di halaman');

        foreach ($trs as $tr) {
            if (str_contains($tr[1], $ref)) {
                return $tr[1];
            }
        }

        $this->fail("Baris riwayat {$ref} tidak ada di halaman Pindah Saldo");
    }

    /**
     * Reversal dari tab Pindah Saldo hanya menerima PINDAH_SALDO. Saat
     * ditolak, kedua leg harus UTUH — tidak ada partial mutation.
     */
    public function testReversalPindahSaldoMenolakSetorDanTarikTanpaMerusakLeg(): void
    {
        $this->sesi();
        foreach ([
            ['TRF-RS', KasBankSetorTarikService::SUMBER_TIPE_SETOR],
            ['TRF-RT', KasBankSetorTarikService::SUMBER_TIPE_TARIK],
        ] as [$ref, $subtype]) {
            // Dua kaki, supaya "leg utuh" benar-benar berarti dua baris.
            $this->insertSubtypeRow($ref . '-K', $subtype);
            $this->db->query(
                'INSERT INTO db_transaksi_kas_bank
                    (tanggal, unit_id, akun_kas_bank_id, jenis, arah, jumlah, transfer_ref,
                     sumber_tipe, keterangan, created_at)
                 VALUES ("' . $this->tglMulai . '", 1, 6, ?, ?, 100000, ?, ?, "kaki masuk", "' . $this->tglMulai . ' 09:00:01")',
                [ModeKasBank::JENIS_TRANSFER, ModeKasBank::ARAH_MASUK, $ref . '-K', $subtype]
            );
        }

        $m = $this->model(ModelTransaksiKasBank::class);
        foreach (['TRF-RS-K', 'TRF-RT-K'] as $ref) {
            $idKelu = (int) $m->where('transfer_ref', $ref)->where('arah', ModeKasBank::ARAH_KELUAR)->first()->idtransaksi;
            $sebelum = (int) $m->where('transfer_ref', $ref)->countAllResults();

            $this->post('kas_bank/transfer/reversal/' . $idKelu)->assertStatus(302);

            $this->assertSame(
                $sebelum,
                (int) $m->where('transfer_ref', $ref)->countAllResults(),
                "Reversal ditolak tapi leg {$ref} ikut terhapus (partial mutation)"
            );
            $this->assertSame(
                2,
                (int) $m->where('transfer_ref', $ref)->countAllResults(),
                "Kaki KELUAR + MASUK {$ref} harus sama-sama utuh"
            );
        }

        $this->assertSame(
            4,
            (int) $m->where('jenis', ModeKasBank::JENIS_TRANSFER)->countAllResults(),
            'Semua kaki harus tetap ada setelah reversal ditolak'
        );
    }

    /**
     * PINDAH_SALDO sendiri tetap diproses guard & reversal yang sudah ada:
     * dibatalkan dari tab ini dan kedua kakinya terhapus bersamaan.
     */
    public function testReversalPindahSaldoMemprosesSubtypePindahSaldo(): void
    {
        $this->insertSubtypeRow('TRF-OK-K', KasBankSetorTarikService::SUMBER_TIPE_PINDAH_SALDO);
        $this->db->query(
            'INSERT INTO db_transaksi_kas_bank
                (tanggal, unit_id, akun_kas_bank_id, jenis, arah, jumlah, transfer_ref,
                 sumber_tipe, keterangan, created_at)
             VALUES ("' . $this->tglMulai . '", 1, 6, ?, ?, 100000, ?, ?, "kaki masuk", "' . $this->tglMulai . ' 09:00:01")',
            [
                ModeKasBank::JENIS_TRANSFER,
                ModeKasBank::ARAH_MASUK,
                'TRF-OK-K',
                KasBankSetorTarikService::SUMBER_TIPE_PINDAH_SALDO,
            ]
        );

        $m = $this->model(ModelTransaksiKasBank::class);
        $this->assertSame(1, (int) $m->where('transfer_ref', 'TRF-OK-K')->where('arah', ModeKasBank::ARAH_KELUAR)->countAllResults(), 'Kaki keluar wajib ada');

        // Harus tampil di tab Pindah Saldo, kalau tidak guard-nya tak teruji.
        $this->assertStringContainsString('TRF-OK-K', $this->bodyPindahSaldo());

        $idKelu = (int) $m->where('transfer_ref', 'TRF-OK-K')->where('arah', ModeKasBank::ARAH_KELUAR)->first()->idtransaksi;
        $this->post('kas_bank/transfer/reversal/' . $idKelu)->assertStatus(302);

        $this->assertSame(
            0,
            (int) $m->where('transfer_ref', 'TRF-OK-K')->countAllResults(),
            'Reversal Pindah Saldo harus menghapus seluruh pasangan'
        );
    }

    /**
     * Aksi "Batalkan" (reversal) Pindah Saldo hanya Finance (0) / Admin root (1).
     *
     * Direktur (2) boleh MENGISI transfer, tetapi tidak boleh membatalkannya:
     * kolom "Aksi" harus hilang dari tabel, dan POST yang diforged tetap ditolak
     * tanpa merusak kedua kaki ledger.
     */
    public function testAksiBatalkanTransferHanyaFinanceDanAdminRoot(): void
    {
        $this->insertSubtypeRow('TRF-ROLE', KasBankSetorTarikService::SUMBER_TIPE_PINDAH_SALDO);

        // Direktur (role 2): lintas unit, boleh input, TIDAK boleh reversal.
        // Sidebar butuh baris jabatan-nya (Core::get_role) karena halaman ini
        // me-render template penuh.
        $this->db->query("INSERT INTO db_jabatan (ID_JABATAN, NAMA_JABATAN, ROLES_JABATAN)
            VALUES (2, 'Direktur', '[1]')");
        $this->db->query("INSERT INTO db_akun (ID_AKUN, ID_UNIT, ID_JABATAN, NAMA_AKUN)
            VALUES (45, 1, 2, 'Direktur')");
        $this->withSession([
            'logged_in'  => true,
            'ID_AKUN'    => 45,
            'ID_UNIT'    => 1,
            'ID_JABATAN' => 2,
        ]);

        $body = (string) $this->get('kas_bank/transfer')->getBody();
        $this->assertStringNotContainsString('Batalkan', $body, 'Direktur tidak boleh melihat aksi Batalkan');
        $this->assertStringNotContainsString('>Aksi<', $body, 'Kolom Aksi tidak boleh dirender untuk Direktur');

        $m = $this->model(ModelTransaksiKasBank::class);
        $idKelu = (int) $m->where('transfer_ref', 'TRF-ROLE')->where('arah', ModeKasBank::ARAH_KELUAR)->first()->idtransaksi;

        $this->post('kas_bank/transfer/reversal/' . $idKelu)->assertStatus(302);
        $this->assertSame(
            1,
            (int) $m->where('transfer_ref', 'TRF-ROLE')->countAllResults(),
            'Reversal oleh Direktur harus ditolak, leg tetap utuh'
        );

        // Admin root (role 1): kolom Aksi tampil, reversal diproses.
        $this->withSession([
            'logged_in'  => true,
            'ID_AKUN'    => 43,
            'ID_UNIT'    => 1,
            'ID_JABATAN' => 1,
        ]);

        $bodyRoot = (string) $this->get('kas_bank/transfer')->getBody();
        $this->assertStringContainsString('Batalkan', $bodyRoot, 'Admin root harus melihat aksi Batalkan');
        $this->assertStringContainsString('>Aksi<', $bodyRoot, 'Kolom Aksi harus tampil untuk Admin root');

        $this->post('kas_bank/transfer/reversal/' . $idKelu)->assertStatus(302);
        $this->assertSame(
            0,
            (int) $m->where('transfer_ref', 'TRF-ROLE')->countAllResults(),
            'Admin root harus bisa membatalkan transfer'
        );
    }

    /**
     * [M3-C] Stamping receiver di rekening SHARED — arah "tujuan = shared".
     *
     * Test yang sudah ada hanya menguji arah "sumber = shared" (Unit 1
     * mengirim DARI rekening bersama ke rekening Unit 2). Arah ini dibalik
     * sengaja: Unit 3 membayar KE rekening bersama yang dialokasikan ke Unit 1.
     *
     * Yang diuji: kaki MASUK wajib ter-stamp unit PENERIMA (1), bukan unit
     * pengirim (3). Kalau ter-stamp 3, posisi Unit 1 di rekening bersama
     * ikut terkurang — user convincingly melihat "dana masuk" tapi saldo
     * haknya justru turun. Arah "sumber = shared" tidak akan menangkap ini.
     */
    public function testAntarUnitKeRekeningBersamaSebagaiTujuanStampUnitPenerima(): void
    {
        $this->db->query("INSERT INTO db_unit (idunit, NAMA_UNIT) VALUES (3, 'Unit C')");
        $this->db->query("INSERT INTO db_bank (idbank, nama_bank, atas_nama, norek)
            VALUES ('BCA-003', 'BCA', 'PT Contoh', '5555')");
        // Rekening BANK milik Unit 3 (pengirim) dan rekening bersama 5.
        $this->db->query("INSERT INTO db_akun_kas_bank
            (idakun_kas_bank, unit_id, tipe, nama_akun, bank_idbank, no_akun_coa, status, is_shared)
            VALUES (7, 3, 'BANK', 'BCA Unit C', 'BCA-003', '1010202040', 'aktif', 0)");

        // Rekening bersama 5: alokasi 400rb untuk Unit 1, 0 untuk Unit 2
        // ( entitlementsaja, saldo belum dialokasikan ke sana).
        $this->db->query("INSERT INTO db_alokasi_saldo_kas_bank
            (akun_kas_bank_id, unit_id, nominal, keterangan) VALUES
            (5, 1, 400000, 'Hak pakai BCA Bersama'),
            (5, 2, 0,     'Hak pakai BCA Bersama')");
        $this->db->query("INSERT INTO db_saldo_awal_kas_bank
            (akun_kas_bank_id, tanggal, saldo, keterangan, status)
            VALUES (7, '$this->tglCutoff', 500000000, 'Saldo awal BCA Unit C', 'VERIFIED')");
        // Rekening non-shared: pembuka posisi unit = alokasi, bukan statement.
        $this->db->query("INSERT INTO db_alokasi_saldo_kas_bank
            (akun_kas_bank_id, unit_id, nominal, keterangan)
            VALUES (7, 3, 500000000, 'Saldo Unit C di BCA Unit C')");

        // Hutang Unit 3 atas Unit 1, berpasangan dari sumber yang sama.
        $this->db->query("INSERT INTO db_hutang_piutang
            (id, kode, jenis, sumber_tipe, sumber_id, is_projection, pihak_tipe, pihak_id,
             lawan_unit_id, nama_pihak, tanggal, uraian, total, total_dibayar, sisa,
             status, unit_id, input_by, deleted, created_at) VALUES
            (903, 'H-903', 'hutang',  'mutasi_unit', 777, 0, 'unit', 3, 1, 'Unit C',
             '2026-09-01', 'Transfer barang', 70000000, 0, 70000000, 'belum_lunas', 3, 43, 0, '2026-09-01 08:00:00'),
            (904, 'P-904', 'piutang', 'mutasi_unit', 777, 0, 'unit', 1, 3, 'Unit A',
             '2026-09-01', 'Transfer barang', 70000000, 0, 70000000, 'belum_lunas', 1, 43, 0, '2026-09-01 08:00:00')");

        $this->assertSame(400000, $this->posisiUnit(5, 1), 'Awal: Unit 1 punya 400rb di rekening bersama');
        $this->assertSame(0, $this->posisiUnit(5, 2), 'Awal: Unit 2 nol di rekening bersama');

        // Unit 3 (pengirim) membayar DARI rekening 7 KE rekening bersama 5.
        $tok = 'tok-shared-dest';
        $this->withSession([
            'logged_in'         => true,
            'ID_AKUN'           => 43,
            'ID_UNIT'           => 1,
            'ID_JABATAN'        => 1,
            'kb_submit_' . $tok => time(),
        ]);

        $this->post('kas_bank/antar-unit/save', [
            'hutang_piutang_id' => '903',
            'akun_pengirim_id'  => '7',
            'akun_penerima_id'  => '5',
            'jumlah'            => '70000000',
            'tanggal'           => $this->tglMulai,
            'keterangan'        => 'Bayar ke rekening bersama Unit 1',
            'submit_token'      => $tok,
        ])->assertStatus(302);

        // Posisi unit di rekening bersama: 400rb pembuka + 70jt leg MASUK.
        $this->assertSame(
            70400000,
            $this->posisiUnit(5, 1),
            'Unit PENERIMA (1) harus bertambah di rekening bersama'
        );
        $this->assertSame(
            0,
            $this->posisiUnit(5, 2),
            'Posisi Unit 2 di rekening bersama tidak boleh berubah'
        );

        // Stamping kaki: KELUAR = pengirim, MASUK = penerima.
        $keluar = $this->model(ModelTransaksiKasBank::class)
            ->where('jenis', ModeKasBank::JENIS_ANTAR_UNIT)
            ->where('arah', ModeKasBank::ARAH_KELUAR)
            ->first();
        $masuk = $this->model(ModelTransaksiKasBank::class)
            ->where('jenis', ModeKasBank::JENIS_ANTAR_UNIT)
            ->where('arah', ModeKasBank::ARAH_MASUK)
            ->first();

        $this->assertNotNull($keluar, 'Leg KELUAR antar unit harus ada');
        $this->assertNotNull($masuk, 'Leg MASUK antar unit harus ada');
        $this->assertSame(3, (int) $keluar->unit_id, 'Leg KELUAR harus di-stamp unit PENGIRIM (3)');
        $this->assertSame(
            1,
            (int) $masuk->unit_id,
            'Leg MASUK harus di-stamp unit PENERIMA (1), bukan pengirim (3)'
        );
        $this->assertSame(7, (int) $keluar->akun_kas_bank_id, 'Kaki keluar dari rekening Unit 3');
        $this->assertSame(5, (int) $masuk->akun_kas_bank_id, 'Kaki masuk ke rekening bersama');
    }

    // =====================================================================
    // [A1] ATOMIKITAS SOURCE <-> LEDGER
    //
    // Aturan yang diuji: kalau posting ke transaksi_kas_bank gagal, source
    // WAJIB dibatalkan. Dulu return posting diabaikan (atau 'skipped' tidak
    // dilempar), jadi user melihat "berhasil" padahal saldo tidak bergerak.
    // =====================================================================

    /**
     * Bank yang ADA di db_bank tapi tidak punya akun kas_bank: resolve pasti
     * gagal. Sengaja dibuat per-test supaya tidak mengganggu test lain yang
     * menghitung isi db_bank.
     */
    private function seedBankTanpaAkun(string $kode = 'BCA-X'): void
    {
        $this->db->query(
            "INSERT INTO db_bank (idbank, jenis_bank, nama_bank, atas_nama, norek) "
            . "VALUES ('{$kode}', 'BANK', 'BCA X', 'PT Contoh', '9999')"
        );
    }

    private function seedNoAkun(string $no = '5-1010', string $nama = 'Pendapatan Operasional', string $jenis = 'Pendapatan'): void
    {
        $this->db->query(
            "INSERT INTO db_no_akun (no_akun, nama_akun, jenis_akun) VALUES ('{$no}', '{$nama}', '{$jenis}')"
        );
    }

    private function flashGagal(): string
    {
        // FeatureTestTrait populate $_SESSION langsung, dan flash CI4 disimpan
        // sebagai key biasa + penanda di __ci_vars. session('flashdata') tidak
        // bisa dipakai karena session() mengembalikan FlashMock kosong.
        return (string) ($_SESSION['gagal'] ?? '');
    }

    private function flashSukses(): string
    {
        return (string) ($_SESSION['sukses'] ?? '');
    }

    // ---- [A1-1] CREATE kas keluar: resolve gagal -> source dibatalkan ----

    public function testA1CreateKasKeluarRollbackSaatPostingGagal(): void
    {
        $this->sesi();
        $this->seedBankTanpaAkun();
        $this->seedNoAkun();

        $r = $this->post('insert_kas_keluar', [
            'tanggal'         => $this->tglMulai,
            'deskripsi'       => 'Beli ATK',
            'unit_idunit'     => '1',
            'akun'            => [[
                'no_akun'           => '5-1010',
                'jumlah'            => '75000',
                'posisi_drk'        => 'debet',
                'penerima'          => 'BCA-X',
                'no_rekening'       => 'BCA-X',
                'kategori_idkategori' => '1',
            ]],
        ]);
        $r->assertStatus(302);

        // Inti A1: source TIDAK boleh tersisa tanpa ledger.
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) AS c FROM db_kas_keluar')->getRow()->c);
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) AS c FROM db_transaksi_kas_bank')->getRow()->c);
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) AS c FROM db_jurnal')->getRow()->c);

        // Flash harus 'gagal' (template hanya render 'sukses'/'gagal') dan
        // alasan resolver harus sampai ke user.
        $this->assertStringContainsString('BCA-X', $this->flashGagal());
        $this->assertSame('', $this->flashSukses(), 'flash sukses tidak boleh muncul saat ledger gagal');
    }

    // ---- [A1-2] UPDATE kas keluar: posting gagal -> posting lama pulih ----

    public function testA1UpdateKasKeluarMemulihkanPostingLamaSaatGagal(): void
    {
        $this->sesi();
        $this->seedNoAkun();

        // Sumber valid + ledger lama (BNI-001 -> akun 2).
        $this->db->query("INSERT INTO db_kas_keluar (idkas_keluar, tanggal, deskripsi, jumlah, jenis, penerima, idbank, idunit)
            VALUES (1, '$this->tglMulai', 'Belanja lama', 75000, 'debet', 'PT Contoh', 'BNI-001', 1)");
        $this->model(\App\Libraries\ModeKasBank::class);
        $lib = new \App\Libraries\ModeKasBank();
        $lib->postingKasKeluar(1);
        $this->assertSame(1, (int) $this->db->query("SELECT COUNT(*) AS c FROM db_transaksi_kas_bank WHERE sumber_tipe='kas_keluar' AND sumber_id=1")->getRow()->c);

        // Edit ke rekening yang TIDAK bisa di-resolve.
        $this->seedBankTanpaAkun();
        $r = $this->post('update_kas_keluar', [
            'idkas_keluar'      => '1',
            'tanggal'           => $this->tglBerikut,
            'deskripsi'         => 'Belanja BARU',
            'kategori_idkategori' => '1',
            'jumlah'            => '99000',
            'penerima'          => 'BCA-X',
            'posisi_drk'        => 'debet',
        ]);
        $r->assertStatus(302);

        // Sumber harus BALIK ke nilai lama (update ikut rollback).
        $row = $this->db->query('SELECT * FROM db_kas_keluar WHERE idkas_keluar=1')->getRow();
        $this->assertSame('BNI-001', $row->idbank);
        $this->assertSame($this->tglMulai, $row->tanggal);
        $this->assertSame('75000', (string) (int)$row->jumlah);

        // Posting lama harus DIPULIHKAN — inilah yang hilang sebelum A1.
        $this->assertSame(
            1,
            (int) $this->db->query("SELECT COUNT(*) AS c FROM db_transaksi_kas_bank WHERE sumber_tipe='kas_keluar' AND sumber_id=1")->getRow()->c,
            'hapusPosting harus ikut rollback supaya ledger lama tidak hilang'
        );
        $this->assertStringContainsString('BCA-X', $this->flashGagal());
    }

    // ---- [A1-3] CREATE kas masuk: resolve gagal -> source dibatalkan ----

    public function testA1CreateKasMasukRollbackSaatPostingGagal(): void
    {
        $this->sesi();
        $this->seedBankTanpaAkun();
        $this->seedNoAkun();

        $r = $this->post('insert_kas_masuk', [
            'tanggal'     => $this->tglMulai,
            'deskripsi'   => 'Setoran tak terpetakan',
            'unit_idunit' => '1',
            'akun'        => [[
                'no_akun'             => '5-1010',
                'jumlah'              => '90000',
                'posisi_drk'          => 'debet',
                'penerima'            => 'BCA-X',
                'no_rekening'         => 'BCA-X',
                'kategori_idkategori' => '1',
            ]],
        ]);
        $r->assertStatus(302);

        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) AS c FROM db_kas_masuk')->getRow()->c);
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) AS c FROM db_transaksi_kas_bank')->getRow()->c);
        $this->assertStringContainsString('BCA-X', $this->flashGagal());
    }

    // ---- [A1-4] UPDATE kas masuk: posting gagal -> posting lama pulih ----

    public function testA1UpdateKasMasukMemulihkanPostingLamaSaatGagal(): void
    {
        $this->sesi();
        $this->seedNoAkun();

        $this->db->query("INSERT INTO db_kas_masuk (idkas_masuk, tanggal, deskripsi, jumlah, jenis, penerima, idbank, idunit)
            VALUES (1, '$this->tglMulai', 'Setoran lama', 90000, 'debet', 'PT Contoh', 'BNI-001', 1)");
        $lib = new \App\Libraries\ModeKasBank();
        $lib->postingKasMasuk(1);
        $this->assertSame(1, (int) $this->db->query("SELECT COUNT(*) AS c FROM db_transaksi_kas_bank WHERE sumber_tipe='kas_masuk' AND sumber_id=1")->getRow()->c);

        $this->seedBankTanpaAkun();
        $r = $this->post('update_kas_masuk', [
            'idkas_masuk'        => '1',
            'tanggal'           => $this->tglBerikut,
            'deskripsi'         => 'Setoran BARU',
            'kategori_idkategori' => '1',
            'jumlah'            => '120000',
            'penerima'          => 'BCA-X',
            'posisi_drk'        => 'debet',
        ]);
        $r->assertStatus(302);

        $row = $this->db->query('SELECT * FROM db_kas_masuk WHERE idkas_masuk=1')->getRow();
        $this->assertSame('BNI-001', $row->idbank);
        $this->assertSame('90000', (string) (int)$row->jumlah);
        $this->assertSame(
            1,
            (int) $this->db->query("SELECT COUNT(*) AS c FROM db_transaksi_kas_bank WHERE sumber_tipe='kas_masuk' AND sumber_id=1")->getRow()->c,
            'hapusPosting harus ikut rollback supaya ledger lama tidak hilang'
        );
        $this->assertStringContainsString('BCA-X', $this->flashGagal());
    }

    // ---- [A1-5] Cicilan hutang gagal -> hutang TIDAK boleh jadi Lunas ----

    public function testA1CicilanHutangGagalTidakMenandaiLunas(): void
    {
        $this->sesi();
        $this->seedBankTanpaAkun();

        $this->db->query("INSERT INTO db_pembelian (idpembelian, unit_idunit, total, sisa, total_bayar, bayar, bayar_tunai, bayar_bank, status, jatuh_tempo)
            VALUES (1, 1, 1000000, 1000000, 0, 0, 0, 0, 'Belum Lunas', '2026-12-31')");

        $r = $this->post('update_cicilan_hutang', [
            'bayar_tunai'  => '0',
            'bayar_bank'   => '1000000',
            'bank_idbank'  => 'BCA-X',
            'idpembelian'  => '1',
            'sisa'         => '0', // UI ingin LUNAS
        ]);
        $r->assertStatus(302);

        // Tidak boleh ada pembayaran tersimpan...
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) AS c FROM db_pembayaran_hutang')->getRow()->c);
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) AS c FROM db_transaksi_kas_bank')->getRow()->c);

        // ...dan yang paling penting: hutang TIDAK boleh berstatus Lunas.
        $p = $this->db->query('SELECT * FROM db_pembelian WHERE idpembelian=1')->getRow();
        $this->assertNotSame('Lunas', $p->status);
        $this->assertSame(0, (int)$p->total_bayar);
        $this->assertStringContainsString('BCA-X', $this->flashGagal());
    }

    // ---- [A1-6] Partial cicilan: leg sukses juga harus hilang ----

    public function testA1CicilanHutangPartialRollbackSeluruhLeg(): void
    {
        $this->sesi();
        $this->seedBankTanpaAkun();

        $this->db->query("INSERT INTO db_pembelian (idpembelian, unit_idunit, total, sisa, total_bayar, bayar, bayar_tunai, bayar_bank, status, jatuh_tempo)
            VALUES (2, 1, 1000000, 1000000, 0, 0, 0, 0, 'Belum Lunas', '2026-12-31')");

        // bayar_tunai OK (unit 1 punya Kas akun 1), bayar_bank GAGAL (BCA-X).
        $r = $this->post('update_cicilan_hutang', [
            'bayar_tunai'  => '400000',
            'bayar_bank'   => '600000',
            'bank_idbank'  => 'BCA-X',
            'idpembelian'  => '2',
            'sisa'         => '0',
        ]);
        $r->assertStatus(302);

        // Leg tunai sempat berhasil ditulis sebelum leg bank gagal. Karena
        // masih satu transaksi, leg itu HARUS hilang juga — kalau tidak, ada
        // 400rb keluar tanpa 600rb dan saldo meleset.
        $this->assertSame(
            0,
            (int) $this->db->query('SELECT COUNT(*) AS c FROM db_transaksi_kas_bank')->getRow()->c,
            'partial posting harus dibatalkan seluruhnya, bukan hanya leg yang gagal'
        );
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) AS c FROM db_pembayaran_hutang')->getRow()->c);

        $p = $this->db->query('SELECT * FROM db_pembelian WHERE idpembelian=2')->getRow();
        $this->assertNotSame('Lunas', $p->status);
        $this->assertSame(0, (int)$p->bayar_tunai);
        $this->assertSame(0, (int)$p->bayar_bank);
    }

    // ---- [A1-7] Cicilan hutang sukses -> kas_keluar TEMPO + jurnal ----

    private function seedKategoriTempoDanTemplate(): void
    {
        $this->db->query(
            "INSERT INTO db_kategori_kas (idkategori_kas, kategori, jenis_kas)
             VALUES (16, 'TEMPO', 'kas_keluar')"
        );
        $this->db->query(
            "INSERT INTO db_template_jurnal (kode_template, no_akun, nama_akun, debet_kredit, array_value) VALUES
             ('pembelian_lunas_tunai', '2010100000', 'Utang Usaha', 'debet', 0),
             ('pembelian_lunas_tunai', '1010101000', 'Kas', 'kredit', 0),
             ('pembelian_lunas_bank', '2010100000', 'Utang Usaha', 'debet', 0),
             ('pembelian_lunas_bank', '1010202000', 'Bank', 'kredit', 0)"
        );
    }

    public function testA1CicilanHutangMencatatKasKeluarTempoDanJurnal(): void
    {
        $this->sesi();
        $this->seedKategoriTempoDanTemplate();

        $this->db->query("INSERT INTO db_pembelian (idpembelian, unit_idunit, no_nota_supplier, tanggal_masuk, total_transaksi, sisa, suplier_id_suplier, total_bayar, bayar, bayar_tunai, bayar_bank, status, jatuh_tempo)
            VALUES (3, 1, 'INV-3', '2026-11-20', 1000000, 1000000, 5, 0, 0, 0, 0, 'Belum Lunas', '2026-12-31')");

        $r = $this->post('update_cicilan_hutang', [
            'bayar_tunai' => '1000000',
            'bayar_bank'  => '0',
            'bank_idbank' => '',
            'idpembelian' => '3',
            'sisa'        => '0',
        ]);
        $r->assertStatus(302);

        $this->assertSame('', $this->flashGagal());

        $rows = $this->db->query('SELECT * FROM db_kas_keluar')->getResult();
        $this->assertCount(1, $rows, 'pembayaran tunai harus menghasilkan satu baris kas keluar');
        $this->assertSame(16, (int) $rows[0]->kategori_idkategori, 'kategori harus TEMPO');
        $this->assertSame('2010100000', $rows[0]->no_akun);
        $this->assertSame('debet', $rows[0]->jenis);
        $this->assertSame(1, (int) $rows[0]->idunit, 'unit mengikuti pembelian');
        $this->assertNull($rows[0]->idbank, 'tunai memakai idbank NULL');
        $this->assertSame(1000000, (int) $rows[0]->jumlah);
        $this->assertSame('PT Contoh', $rows[0]->penerima);
        $this->assertStringContainsString('INV-3', (string) $rows[0]->deskripsi);

        $jurnal = $this->db->query('SELECT * FROM db_jurnal')->getResult();
        $this->assertCount(2, $jurnal);
        $this->assertSame('pembayaran_hutang', $jurnal[0]->tabel_referensi);
        $this->assertSame(
            1000000,
            (int) $this->db->query('SELECT SUM(debet) AS s FROM db_jurnal')->getRow()->s
        );
        $this->assertSame(
            1000000,
            (int) $this->db->query('SELECT SUM(kredit) AS s FROM db_jurnal')->getRow()->s
        );

        // Kontrak hybrid: kas_keluar adalah sumber arus kas, ledger tidak diisi.
        $this->assertSame(
            0,
            (int) $this->db->query('SELECT COUNT(*) AS c FROM db_transaksi_kas_bank')->getRow()->c
        );
    }

    public function testA1CicilanHutangCampuranMenghasilkanDuaBarisKasKeluar(): void
    {
        $this->sesi();
        $this->seedKategoriTempoDanTemplate();

        $this->db->query("INSERT INTO db_pembelian (idpembelian, unit_idunit, no_nota_supplier, tanggal_masuk, total_transaksi, sisa, suplier_id_suplier, total_bayar, bayar, bayar_tunai, bayar_bank, status, jatuh_tempo)
            VALUES (4, 1, 'INV-4', '2026-11-20', 1000000, 1000000, 5, 0, 0, 0, 0, 'Belum Lunas', '2026-12-31')");

        $r = $this->post('update_cicilan_hutang', [
            'bayar_tunai' => '400000',
            'bayar_bank'  => '600000',
            'bank_idbank' => 'BNI-001',
            'idpembelian' => '4',
            'sisa'        => '0',
        ]);
        $r->assertStatus(302);

        $this->assertSame('', $this->flashGagal());

        $rows = $this->db->query('SELECT * FROM db_kas_keluar ORDER BY idkas_keluar')->getResult();
        $this->assertCount(2, $rows);
        $this->assertNull($rows[0]->idbank);
        $this->assertSame('BNI-001', $rows[1]->idbank);
        $this->assertSame(
            1000000,
            (int) $rows[0]->jumlah + (int) $rows[1]->jumlah
        );
        $this->assertSame(4, (int) $this->db->query('SELECT COUNT(*) AS c FROM db_jurnal')->getRow()->c);
    }

    public function testA1CicilanHutangRollbackSaatKategoriTempoHilang(): void
    {
        $this->sesi();
        // Kategori TEMPO sengaja tidak di-seed.

        $this->db->query("INSERT INTO db_pembelian (idpembelian, unit_idunit, no_nota_supplier, tanggal_masuk, total_transaksi, sisa, suplier_id_suplier, total_bayar, bayar, bayar_tunai, bayar_bank, status, jatuh_tempo)
            VALUES (5, 1, 'INV-5', '2026-11-20', 1000000, 1000000, 5, 0, 0, 0, 0, 'Belum Lunas', '2026-12-31')");

        $r = $this->post('update_cicilan_hutang', [
            'bayar_tunai' => '1000000',
            'bayar_bank'  => '0',
            'bank_idbank' => '',
            'idpembelian' => '5',
            'sisa'        => '0',
        ]);
        $r->assertStatus(302);

        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) AS c FROM db_pembayaran_hutang')->getRow()->c);
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) AS c FROM db_kas_keluar')->getRow()->c);
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) AS c FROM db_jurnal')->getRow()->c);

        $p = $this->db->query('SELECT * FROM db_pembelian WHERE idpembelian=5')->getRow();
        $this->assertNotSame('Lunas', $p->status);
        $this->assertSame(0, (int) $p->total_bayar);
        $this->assertStringContainsString('TEMPO', $this->flashGagal());
    }

    // ---- [A1-8]Happy path tetap commit; posting ulang tetap idempoten ----

    public function testA1KasMasukValidTetapCommitDanIdempoten(): void
    {
        $this->sesi();
        $this->seedNoAkun();

        $r = $this->post('insert_kas_masuk', [
            'tanggal'     => $this->tglMulai,
            'deskripsi'   => 'Penjualan tunai',
            'unit_idunit' => '1',
            'akun'        => [[
                'no_akun'             => '5-1010',
                'jumlah'              => '50000',
                'posisi_drk'          => 'debet',
                'penerima'            => 'BNI-001',
                'no_rekening'         => 'BNI-001',
                'kategori_idkategori' => '1',
            ]],
        ]);
        $r->assertStatus(302);

        // Guard pembeda: transStart tidak boleh membuat alur valid ikut gagal.
        $this->assertSame(1, (int) $this->db->query('SELECT COUNT(*) AS c FROM db_kas_masuk')->getRow()->c);
        $this->assertSame(1, (int) $this->db->query('SELECT COUNT(*) AS c FROM db_transaksi_kas_bank')->getRow()->c);
        $this->assertSame(1, (int) $this->db->query('SELECT COUNT(*) AS c FROM db_jurnal')->getRow()->c);
        $this->assertSame('', $this->flashGagal());

        // Idempotent: posting kedua harus 'skipped' (lolos, bukan rollback).
        $lib = new \App\Libraries\ModeKasBank();
        $r2 = $lib->postingKasMasuk(1);
        $this->assertSame('skipped', $r2['status']);
        $this->assertSame('sudah terposting', $r2['reason']);
        $this->assertSame(1, (int) $this->db->query('SELECT COUNT(*) AS c FROM db_transaksi_kas_bank')->getRow()->c);
    }

    // ---- Kas Masuk: COA terlarang ditolak, jenis selalu kredit ----

    public function testKasMasukMenolakCoaBebanTanpaMenulis(): void
    {
        $this->sesi();
        $this->seedNoAkun('5-2000', 'Beban Operasional', 'Beban Operasional');

        $r = $this->post('insert_kas_masuk', [
            'tanggal'     => $this->tglMulai,
            'deskripsi'   => 'Pengeluaran lewat kas masuk',
            'unit_idunit' => '1',
            'akun'        => [[
                'no_akun'             => '5-2000',
                'jumlah'              => '50000',
                'penerima'            => 'BNI-001',
                'no_rekening'         => 'BNI-001',
                'kategori_idkategori' => '1',
            ]],
        ]);

        $r->assertStatus(302);
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) AS c FROM db_kas_masuk')->getRow()->c);
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) AS c FROM db_jurnal')->getRow()->c);
        $this->assertStringContainsString('tidak boleh dipakai', $this->flashGagal());
    }

    public function testKasMasukMenyimpanJenisKreditTanpaPosisiDrk(): void
    {
        $this->sesi();
        $this->seedNoAkun();

        $r = $this->post('insert_kas_masuk', [
            'tanggal'     => $this->tglMulai,
            'deskripsi'   => 'Pendapatan lain',
            'unit_idunit' => '1',
            'akun'        => [[
                'no_akun'             => '5-1010',
                'jumlah'              => '50000',
                'penerima'            => '',
                'no_rekening'         => '',
                'kategori_idkategori' => '1',
            ]],
        ]);

        $r->assertStatus(302);
        $row = $this->db->query('SELECT * FROM db_kas_masuk')->getRow();
        $this->assertSame('kredit', $row->jenis);

        $jurnal = $this->db->query('SELECT * FROM db_jurnal')->getRow();
        $this->assertSame(0, (int) $jurnal->debet);
        $this->assertSame(50000, (int) $jurnal->kredit);
    }

    public function testKasMasukMenolakBatchCampuran(): void
    {
        $this->sesi();
        $this->seedNoAkun();
        $this->seedNoAkun('5-2000', 'Beban Operasional', 'Beban Operasional');

        $r = $this->post('insert_kas_masuk', [
            'tanggal'     => $this->tglMulai,
            'deskripsi'   => 'Campuran',
            'unit_idunit' => '1',
            'akun'        => [
                ['no_akun' => '5-1010', 'jumlah' => '10000', 'penerima' => 'BNI-001', 'no_rekening' => 'BNI-001', 'kategori_idkategori' => '1'],
                ['no_akun' => '5-2000', 'jumlah' => '20000', 'penerima' => 'BNI-001', 'no_rekening' => 'BNI-001', 'kategori_idkategori' => '1'],
            ],
        ]);

        $r->assertStatus(302);
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) AS c FROM db_kas_masuk')->getRow()->c);
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) AS c FROM db_jurnal')->getRow()->c);
    }

    public function testViewKasMasukTidakLagiMemilikiPosisiDrk(): void
    {
        $html = file_get_contents(APPPATH . 'Views/jurnal/kas_masuk.php');

        $this->assertStringNotContainsString('posisi_drk', $html);
        $this->assertStringNotContainsString('edit_posisi_drk', $html);
    }

    // =================================================================
    // SALDO AWAL & ALOKASI REKENING SHARED TANPA VERIFIKASI STATEMENT
    //
    // Verifikasi statement adalah proses TERPISAH. Ia bukan prerequisite
    // untuk input saldo awal, edit saldo awal, maupun input alokasi shared,
    // dan tidak boleh dibuat otomatis hanya untuk meloloskan guard.
    // Sejak keputusan bisnis 2026-10-15 verifikasi statement bank BUKAN lagi
    // syarat di alur manapun; metode `statementVerified()` disimpan sebagai
    // info/riwayat saja.
    // =================================================================

    private function cutofff(): \App\Services\Finance\KasBankCutoffService
    {
        return new \App\Services\Finance\KasBankCutoffService();
    }

    private function statementRow(int $akunId): ?object
    {
        $db = \Config\Database::connect('tests', false);

        return $db->table('saldo_awal_kas_bank')
            ->where('akun_kas_bank_id', $akunId)
            ->where('tanggal', $this->tglBankCutoff)
            ->get()->getRow();
    }

    /** 1. Input saldo awal 7 Okt TANPA statement verified -> berhasil. */
    public function testInputSaldoAwalTanpaVerifikasiStatementBerhasil(): void
    {
        $this->sesi();

        $r = $this->post('kas_bank/saldo-awal/save', [
            'akun_kas_bank_id' => '5',
            'tanggal'          => $this->tglBankCutoff,
            'saldo'            => '10000000',
            'keterangan'       => 'Saldo riil cut-off tanpa verifikasi',
        ]);

        $r->assertStatus(302);
        $this->assertSame('', $this->flashGagal());
        $this->assertStringContainsString('berhasil', $this->flashSukses());

        $row = $this->statementRow(5);
        $this->assertNotNull($row, 'Baris saldo awal pada tanggal cut-off wajib tersimpan');
        $this->assertSame(10000000, (int) $row->saldo);
        $this->assertSame('BELUM_VERIFIKASI', (string) $row->status);
        $this->assertFalse(
            $this->cutofff()->statementVerified(5),
            'Input saldo awal tidak boleh menyetel verifikasi secara otomatis'
        );
    }

    /**
     * Saldo 0 pada cut-off juga harus bisa dicatat tanpa verifikasi —
     * tanpa ini Finance dipaksa menandai "Terverifikasi" hanya agar bisa
     * menyimpan saldo nol.
     */
    public function testInputSaldoAwalNolTanpaVerifikasiDiterima(): void
    {
        $this->sesi();

        $r = $this->post('kas_bank/saldo-awal/save', [
            'akun_kas_bank_id' => '6',
            'tanggal'          => $this->tglBankCutoff,
            'saldo'            => '0',
            'keterangan'       => 'Rekening kosong pada cut-off',
        ]);

        $r->assertStatus(302);
        $this->assertSame('', $this->flashGagal());

        $row = $this->statementRow(6);
        $this->assertNotNull($row);
        $this->assertSame(0, (int) $row->saldo);
        $this->assertSame('BELUM_VERIFIKASI', (string) $row->status);
    }

    /** 2. Input alokasi shared TANPA statement verified -> berhasil. */
    public function testInputAlokasiSharedTanpaVerifikasiStatementBerhasil(): void
    {
        $this->sesi();

        // Saldo awal rekening shared diinput lebih dulu, tanpa verifikasi.
        $this->post('kas_bank/saldo-awal/save', [
            'akun_kas_bank_id' => '5',
            'tanggal'          => $this->tglBankCutoff,
            'saldo'            => '20000000',
        ]);
        $this->assertSame('', $this->flashGagal());
        $this->assertFalse($this->cutofff()->statementVerified(5));

        $r = $this->post('kas_bank/saldo-alokasi/save', [
            'akun_kas_bank_id' => '5',
            'unit_id'          => '1',
            'nominal'          => '500000',
            'keterangan'       => 'Alokasi tanpa verifikasi statement',
        ]);

        $r->assertStatus(302);
        $this->assertSame('', $this->flashGagal());
        $this->assertStringContainsString('berhasil', $this->flashSukses());

        $db  = \Config\Database::connect('tests', false);
        $sum = (int) $db->table('alokasi_saldo_kas_bank')->selectSum('nominal')
            ->where('akun_kas_bank_id', 5)->where('unit_id', 1)
            ->get()->getRow()->nominal;
        $this->assertSame(500000, $sum);

        $this->assertFalse(
            $this->cutofff()->statementVerified(5),
            'Alokasi tidak boleh memicu verifikasi statement secara otomatis'
        );
    }

    /** 3. Input saldo awal DENGAN statement verified tetap berhasil. */
    public function testInputSaldoAwalDenganStatementTerverifikasiTetapBerhasil(): void
    {
        $this->sesi();

        $r = $this->post('kas_bank/saldo-awal/save', [
            'akun_kas_bank_id' => '5',
            'tanggal'          => $this->tglBankCutoff,
            'saldo'            => '15000000',
            'status'           => \App\Services\Finance\KasBankCutoffService::STATEMENT_SUDAH,
        ]);

        $r->assertStatus(302);
        $this->assertSame('', $this->flashGagal());

        $row = $this->statementRow(5);
        $this->assertNotNull($row);
        $this->assertSame('VERIFIED', (string) $row->status);
        $this->assertTrue($this->cutofff()->statementVerified(5));
    }

    /** 4. Verifikasi statement tetap bisa dilakukan pada proses TERPISAH. */
    public function testVerifikasiStatementMasihBisaDilakukanTerpisah(): void
    {
        $this->sesi();

        $this->post('kas_bank/saldo-awal/save', [
            'akun_kas_bank_id' => '5',
            'tanggal'          => $this->tglBankCutoff,
            'saldo'            => '12000000',
        ]);
        $this->assertSame('', $this->flashGagal());
        $this->assertFalse($this->cutofff()->statementVerified(5), 'Langkah 1: input, belum diverifikasi');

        // Proses terpisah: POST kedua khusus menaikkan status.
        $this->post('kas_bank/saldo-awal/save', [
            'akun_kas_bank_id' => '5',
            'tanggal'          => $this->tglBankCutoff,
            'saldo'            => '12000000',
            'status'           => \App\Services\Finance\KasBankCutoffService::STATEMENT_SUDAH,
        ]);
        $this->assertSame('', $this->flashGagal());
        $this->assertTrue($this->cutofff()->statementVerified(5), 'Langkah 2: verifikasi terpisah');

        $row = $this->statementRow(5);
        $this->assertSame('VERIFIED', (string) $row->status);
    }

    /** 5a. Permission existing tetap menutup input saldo awal & alokasi. */
    public function testAlokasiDanSaldoAwalTetapDitolakUserTanpaPermission(): void
    {
        // Role 35 (Admin Cabang) bukan financeInputRoles -> canInput() false.
        $this->sesiAdminCabang();

        $r = $this->post('kas_bank/saldo-alokasi/save', [
            'akun_kas_bank_id' => '5',
            'unit_id'          => '1',
            'nominal'          => '100000',
        ]);
        $r->assertStatus(302);
        $this->assertStringContainsString(
            'tidak berhak mengatur alokasi saldo',
            $this->flashGagal()
        );

        $r2 = $this->post('kas_bank/saldo-awal/save', [
            'akun_kas_bank_id' => '5',
            'tanggal'          => $this->tglBankCutoff,
            'saldo'            => '10000000',
        ]);
        $r2->assertStatus(302);
        $this->assertStringContainsString(
            'tidak berhak menyimpan saldo awal',
            $this->flashGagal()
        );

        $db = \Config\Database::connect('tests', false);
        $this->assertSame(
            0,
            (int) $db->table('alokasi_saldo_kas_bank')->countAllResults(),
            'Permintaan yang ditolak tidak boleh menyimpan alokasi'
        );
        $this->assertNull($this->statementRow(5), 'Permintaan yang ditolak tidak boleh menulis saldo awal');
    }

    /** 5b. Aturan tipe & nominal alokasi tidak berubah. */
    public function testAlokasiTetapDijagaAturanTipeDanNominal(): void
    {
        $this->sesi();

        $r = $this->post('kas_bank/saldo-alokasi/save', [
            'akun_kas_bank_id' => '1',
            'unit_id'          => '1',
            'nominal'          => '100000',
        ]);
        $r->assertStatus(302);
        $this->assertStringContainsString(
            'khusus untuk rekening BANK aktif',
            $this->flashGagal()
        );

        $r2 = $this->post('kas_bank/saldo-alokasi/save', [
            'akun_kas_bank_id' => '5',
            'unit_id'          => '1',
            'nominal'          => '0',
        ]);
        $r2->assertStatus(302);
        $this->assertStringContainsString('lebih dari 0', $this->flashGagal());

        $db = \Config\Database::connect('tests', false);
        $this->assertSame(
            0,
            (int) $db->table('alokasi_saldo_kas_bank')->countAllResults(),
            'Tidak ada alokasi yang tersimpan dari permintaan yang ditolak'
        );
    }

    /**
     * Arus kas operasional dihitung per unit, bukan per rekening. Memilih
     * rekening Finance/HO (tanpa alokasi unit) tidak boleh membuat
     * Pemasukan/Pengeluaran selalu 0 untuk tanggal apa pun (refs #194).
     */
    public function testArusKasMengikutiTanggalSaatRekeningFinanceHoDipilih(): void
    {
        $this->sesi();

        $this->db->query("INSERT INTO db_akun_kas_bank
            (idakun_kas_bank, unit_id, tipe, nama_akun, bank_idbank, no_akun_coa, status, is_shared, is_finance_ho)
            VALUES (7, NULL, 'BANK', 'BCA Finance HO', 'BCA-001', '1010202099', 'aktif', 1, 1)");
        $this->db->query("INSERT INTO db_penjualan
            (kode_invoice, tanggal, unit_idunit, bayar_tunai, bayar_bank, total)
            VALUES ('INV-1', '{$this->tglMulai} 10:00:00', 1, 100000, 0, 100000),
                   ('INV-2', '{$this->tglBerikut} 10:00:00', 2, 50000, 0, 50000)");

        $hariIni = (string) $this->get(
            'kas_bank?akun_id=7&tanggal_awal=' . $this->tglMulai . '&tanggal_akhir=' . $this->tglMulai
        )->getBody();
        $besok = (string) $this->get(
            'kas_bank?akun_id=7&tanggal_awal=' . $this->tglBerikut . '&tanggal_akhir=' . $this->tglBerikut
        )->getBody();

        $this->assertStringContainsString('+Rp 100.000', $hariIni, 'Pemasukan hari pertama harus muncul walau rekening Finance/HO dipilih');
        $this->assertStringContainsString('+Rp 50.000', $besok, 'Pemasukan harus mengikuti tanggal');
        $this->assertStringNotContainsString('+Rp 100.000', $besok, 'Angka hari pertama tidak boleh ikut di rentang hari kedua');
    }

    /**
     * Posisi (hak unit, kas, bank, buku rekening) mengikuti tanggal "Sampai".
     *
     * Bug yang dicegah: `index()` memanggil getSaldoFisikAkun()/getSaldoUnitAkun()
     * tanpa tanggal, sehingga filter tanggal hanya mengubah panel Arus kas.
     */
    public function testPosisiMengikutiTanggalSampai(): void
    {
        $this->sesi();

        // Penjualan transfer unit 1 dialokasikan ke rekening bank default
        // unit (BNI Unit A, akun 2) oleh KasBankSourceMovement.
        $this->db->query("INSERT INTO db_penjualan
            (kode_invoice, tanggal, unit_idunit, bayar_tunai, bayar_bank, total)
            VALUES ('INV-1', '{$this->tglMulai} 10:00:00', 1, 0, 100000, 100000),
                   ('INV-2', '{$this->tglBerikut} 10:00:00', 1, 0, 50000, 50000)");

        $sampaiAwal = (string) $this->get(
            'kas_bank?unit_id=1&akun_id=2&tanggal_awal=' . $this->tglMulai . '&tanggal_akhir=' . $this->tglMulai
        )->getBody();
        $sampaiAkhir = (string) $this->get(
            'kas_bank?unit_id=1&akun_id=2&tanggal_awal=' . $this->tglMulai . '&tanggal_akhir=' . $this->tglBerikut
        )->getBody();

        $this->assertStringContainsString(
            'Posisi per <b>' . $this->fmtTglView($this->tglMulai) . '</b>',
            $sampaiAwal,
            'Label posisi harus memakai tanggal Sampai'
        );
        $this->assertStringContainsString(
            'Posisi per <b>' . $this->fmtTglView($this->tglBerikut) . '</b>',
            $sampaiAkhir,
            'Label posisi harus mengikuti tanggal Sampai'
        );

        $this->assertStringContainsString('Rp 100.000', $sampaiAwal, 'Posisi harus berhenti di tanggal Sampai');
        $this->assertStringNotContainsString('Rp 150.000', $sampaiAwal, 'Mutasi setelah Sampai tidak boleh ikut');
        $this->assertStringContainsString('Rp 150.000', $sampaiAkhir, 'Posisi harus mencakup mutasi sampai tanggal Sampai');
    }

    /** Format tanggal yang sama dengan `$fmtTgl` di view dashboard. */
    private function fmtTglView(string $ymd): string
    {
        $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $ts = strtotime($ymd);

        return date('j', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    }

    /** 7. Konfigurasi cutoff Finance global & Kas/Bank tidak berubah. */
    public function testKonfigurasiCutoffTidakBerubah(): void
    {
        $cfg = new \Config\Finance();

        $this->assertSame('2026-10-05', $cfg->cutoffDate, 'Cutoff Finance global');
        $this->assertSame('2026-10-06', $cfg->periodeMulaiDate, 'Periode Finance global');
        $this->assertSame('2026-10-09', $cfg->kasBankCutoffDate, 'Cutoff Kas');
        $this->assertSame('2026-10-10', $cfg->kasBankPeriodeMulaiDate, 'Periode Kas');
        $this->assertSame('2026-12-07', $cfg->bankCutoffDate, 'Cutoff Bank');
        $this->assertSame('2026-12-08', $cfg->bankPeriodeMulaiDate, 'Periode Bank');

        $this->assertSame($cfg->cutoffDate, FinanceScopeService::cutoffDate());
        $this->assertSame($cfg->periodeMulaiDate, FinanceScopeService::periodeMulaiDate());
        $this->assertSame($cfg->kasBankCutoffDate, FinanceScopeService::kasBankCutoffDate());
        $this->assertSame($cfg->kasBankPeriodeMulaiDate, FinanceScopeService::kasBankPeriodeMulaiDate());
        $this->assertSame($cfg->bankCutoffDate, FinanceScopeService::bankCutoffDate());
        $this->assertSame($cfg->bankPeriodeMulaiDate, FinanceScopeService::bankPeriodeMulaiDate());
    }

    // ---- Update/delete kas masuk harus menjaga jurnal referensi ----

    public function testUpdateKasMasukMenyinkronkanJurnal(): void
    {
        $this->sesi();
        $this->db->query("INSERT INTO db_kas_masuk (idkas_masuk, tanggal, deskripsi, jumlah, jenis, penerima, idbank, idunit, no_akun)
            VALUES (801, '$this->tglMulai', 'lama', 50000, 'kredit', 'PT Contoh', 'BNI-001', 1, '5-1010')");
        $this->db->query("INSERT INTO db_jurnal (tanggal, no_akun, nama_akun, debet, kredit, keterangan, id_referensi, tabel_referensi, id_unit, id_akun)
            VALUES ('$this->tglMulai', '5-1010', 'Pendapatan', 0, 50000, 'lama', 801, 'kas_masuk', 1, 43)");
        $this->db->query("INSERT INTO db_jurnal (tanggal, no_akun, nama_akun, debet, kredit, keterangan, id_referensi, tabel_referensi, id_unit, id_akun)
            VALUES ('$this->tglMulai', '9-9999', 'Lain', 0, 7000, 'jangan sentuh', 801, 'kas_keluar', 1, 43)");

        $r = $this->post('update_kas_masuk', [
            'idkas_masuk' => '801',
            'tanggal' => $this->tglBerikut,
            'deskripsi' => 'baru',
            'kategori_idkategori' => '1',
            'jumlah' => '75000',
            'penerima' => '',
            'idunit' => '1',
        ]);
        $r->assertStatus(302);

        $jurnal = $this->db->query("SELECT * FROM db_jurnal WHERE tabel_referensi='kas_masuk' AND id_referensi=801")->getRow();
        $this->assertSame(0.0, (float) $jurnal->debet);
        $this->assertSame(75000.0, (float) $jurnal->kredit);
        $this->assertSame('baru', $jurnal->keterangan);
        $this->assertSame($this->tglBerikut, $jurnal->tanggal);

        $lain = $this->db->query("SELECT * FROM db_jurnal WHERE tabel_referensi='kas_keluar'")->getRow();
        $this->assertSame(7000.0, (float) $lain->kredit, 'Jurnal modul lain tidak boleh berubah.');
    }

    public function testDeleteKasMasukMenghapusJurnalReferensi(): void
    {
        $this->sesi();
        $this->db->query("INSERT INTO db_kas_masuk (idkas_masuk, tanggal, deskripsi, jumlah, jenis, penerima, idbank, idunit, no_akun)
            VALUES (802, '$this->tglMulai', 'hapus', 30000, 'kredit', 'PT Contoh', 'BNI-001', 1, '5-1010')");
        $this->db->query("INSERT INTO db_jurnal (tanggal, no_akun, nama_akun, debet, kredit, keterangan, id_referensi, tabel_referensi, id_unit, id_akun)
            VALUES ('$this->tglMulai', '5-1010', 'Pendapatan', 0, 30000, 'hapus', 802, 'kas_masuk', 1, 43)");
        $this->db->query("INSERT INTO db_jurnal (tanggal, no_akun, nama_akun, debet, kredit, keterangan, id_referensi, tabel_referensi, id_unit, id_akun)
            VALUES ('$this->tglMulai', '9-9999', 'Lain', 0, 5000, 'tetap', 802, 'kas_keluar', 1, 43)");

        $r = $this->post('delete_kas_masuk', ['idkas_masuk' => '802']);
        $r->assertStatus(302);

        $this->assertSame(0, (int) $this->db->query("SELECT COUNT(*) AS c FROM db_kas_masuk WHERE idkas_masuk=802")->getRow()->c);
        $this->assertSame(0, (int) $this->db->query("SELECT COUNT(*) AS c FROM db_jurnal WHERE tabel_referensi='kas_masuk' AND id_referensi=802")->getRow()->c);
        $this->assertSame(1, (int) $this->db->query("SELECT COUNT(*) AS c FROM db_jurnal WHERE tabel_referensi='kas_keluar'")->getRow()->c);
    }
}
