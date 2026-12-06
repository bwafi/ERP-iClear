<?php

namespace Tests;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * Regresi markup halaman /pembelian setelah redesign: struktur baru harus
 * tetap mempertahankan semua hook yang dipakai JavaScript dan form POST.
 */
final class PembelianPageTest extends CIUnitTestCase
{
    private function render(
        bool $canManageHargaJual = false,
        bool $bolehPilihUnit = false,
        array $unitList = [],
        ?int $unitTerpilih = null,
        ?array $bank = null,
        ?int $aktifUnit = null
    ): string {
        service('session')->set([
            'ID_AKUN' => 43,
            'ID_UNIT' => 1,
            'NAMA'    => 'Kasir Satu',
        ]);

        $produk = (object) [
            'idbarang'       => 1,
            'kode_barang'    => 'P01',
            'nama_barang'    => 'LCD iPhone 11',
            'harga'          => 150000,
            'harga_jual'     => 175000,
            'harga_beli'     => 100000,
            'hpp_unit'       => 120000,
            'nama_kategori'  => 'Sparepart',
            'input'          => 'IMEI-1',
            'imei'           => 'IMEI-1',
            'internal'       => '128GB',
            'warna'          => 'Hitam',
            'aktif_unit'     => $aktifUnit,
        ];

        return view('transaksi/pembelian', [
            'akun'           => (object) ['NAMA_AKUN' => 'Kasir Satu'],
            'produk'         => [$produk],
            'kategori'       => [(object) ['id' => 3, 'nama_kategori' => 'Sparepart']],
            'suplier'        => [(object) ['id_suplier' => 1, 'nama_suplier' => 'Supplier']],
            'bank'           => $bank ?? [(object) ['idbank' => 1, 'nama_bank' => 'BCA', 'atas_nama' => 'Toko', 'norek' => '123']],
            'pelanggan'      => [(object) ['id_pelanggan' => 1, 'nama' => 'Pelanggan', 'no_hp' => '0812']],
            'nama_handphone' => [],
            'sub_kategori'   => [],
            'can_manage_harga_jual' => $canManageHargaJual,
            'boleh_pilih_unit' => $bolehPilihUnit,
            'unit_list' => $unitList,
            'unit_terpilih' => $unitTerpilih ?? 1,
            'unit_terpilih_nama' => $unitTerpilih === 3 ? 'ICLEAR Banyuwangi' : 'Unit 1',
        ]);
    }

    public function testStrukturRedesignDirender(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('pembelian-page', $html);
        $this->assertStringContainsString('pb-head', $html);
        $this->assertStringContainsString('pb-sheet', $html);
        $this->assertStringContainsString('pb-party-grid', $html);
        $this->assertStringContainsString('pb-pay-band', $html);
        $this->assertStringContainsString('pb-method-tabs', $html);
        $this->assertStringNotContainsString('pb-pay-grid', $html);
        $this->assertStringContainsString('pb-section', $html);
        $this->assertStringContainsString('pb-dock', $html);
        $this->assertStringContainsString('Ringkasan pembayaran', $html);
        $this->assertStringContainsString('Simpan Pembelian', $html);
    }

    public function testKolomJumlahBerlabelQty(): void
    {
        $html = $this->render();

        // Kolom isinya input `produk[..][jumlah]` (qty), bukan nominal uang.
        $this->assertStringContainsString('<th>Qty</th>', $html);
        $this->assertStringNotContainsString('<th>Nominal</th>', $html);
        $this->assertStringContainsString('name="produk[${id}][jumlah]"', $html);
    }

    public function testHookFormDanProdukTetapAda(): void
    {
        $html = $this->render();

        foreach ([
            'id="form_pembelian"',
            'id="tipe_pihak"',
            'id="suplier"',
            'id="id_suplier_text"',
            'id="pelanggan"',
            'id="pelanggan-container"',
            'id="pelanggan-section"',
            'id="notaFileInput"',
            'id="previewNota"',
            'id="tanggal_masuk"',
            'id="jatuh-tempo-field"',
            'id="jatuh_tempo"',
            'id="jenis_pembayaran"',
            'id="metode_bayar"',
            'id="frontliner"',
            'id="produk-table-wrap"',
            'id="selected-produk-table"',
            'id="produk-empty"',
            'id="pilih-produk-modal"',
            'id="confirm-produk-btn"',
            'id="pb-produk-list"',
            'id="pb-produk-empty"',
            'id="select-all-ppn"',
            'id="bank-payment-container"',
            'id="bayar"',
            'id="total-diskon"',
            'id="total-ppn"',
            'id="total-harga"',
            'id="hutang"',
            'id="kembalian"',
            'id="pb-dibayar"',
            'id="input-produk-modal"',
            'id="pelangganModal"',
            'id="modalTambahPelanggan"',
            'id="pb-produk-search"',
            'id="pb-produk-summary"',
            'id="pb-produk-total-hpp"',
        ] as $hook) {
            $this->assertStringContainsString($hook, $html, $hook . ' hilang dari halaman');
        }
    }

    public function testNamaFieldPostPembelianTetap(): void
    {
        $html = $this->render();

        foreach ([
            'name="suplier"',
            'name="id_suplier_text"',
            'name="nota_file"',
            'name="tanggal_masuk"',
            'name="jatuh_tempo"',
            'name="jenis_pembayaran"',
            'name="metode_bayar"',
            'name="bayar"',
            'name="bank[${index}][id]"',
            'name="bank[${index}][jumlah]"',
            'name="hutang"',
            'name="kembalian"',
            'name="total-diskon"',
            'name="total-ppn"',
            'name="total-harga"',
        ] as $name) {
            $this->assertStringContainsString($name, $html, $name . ' hilang dari halaman');
        }
    }

    public function testPembayaranBankDisusunVertikal(): void
    {
        $html = $this->render();

        // Baris bank kini kartu vertikal: rekening di atas, nominal di bawah.
        $this->assertStringContainsString('pb-bank-panel', $html);
        $this->assertStringContainsString('pb-bank-list', $html);
        $this->assertStringContainsString('pb-bank-head', $html);
        $this->assertStringContainsString('bank-rekening-${index}', $html);
        $this->assertStringContainsString('bank-nominal-${index}', $html);
        $this->assertStringContainsString('class="pb-subfield"', $html);
        $this->assertStringContainsString('.pb-bank-row .pb-subfield__label', $html);
        $this->assertStringNotContainsString('grid-template-columns: minmax(0, 1fr) 120px;', $html);

        // Chevron select2 dipusatkan, tidak lagi memakai `top: 24px` global.
        $this->assertStringContainsString('.select2-selection__arrow b', $html);
        $this->assertStringNotContainsString('top: 24px;', $html);
    }

    public function testCatatanRekeningKosongMunculSaatTidakAdaBankUnit(): void
    {
        $this->assertStringNotContainsString(
            'Belum ada rekening aktif untuk unit ini.',
            $this->render(),
            'Catatan kosong tidak boleh muncul saat unit punya rekening'
        );

        $html = $this->render(false, false, [], null, []);

        $this->assertStringContainsString('pb-bank-note', $html);
        $this->assertStringContainsString('Belum ada rekening aktif untuk unit ini.', $html);
        $this->assertMatchesRegularExpression(
            '/<option value="transfer"\s+disabled\s*>/',
            $html,
            'Transfer harus nonaktif saat unit tidak punya rekening'
        );
    }

    public function testCsrfTokenAdaDanTombolTambahBankBerfungsi(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('name="csrf_test_name"', $html, 'form pembelian wajib membawa token CSRF');
        $this->assertStringContainsString('id="tambah-bank"', $html, 'tombol Tambah rekening harus tersedia saat ada rekening');
        $this->assertStringContainsString('Tambah rekening', $html);

        // Tanpa rekening aktif, tombol tambah tidak boleh muncul.
        $tanpaBank = $this->render(false, false, [], null, []);
        $this->assertStringNotContainsString('id="tambah-bank"', $tanpaBank);
    }

    public function testMetodePembayaranMendukungTunaiTransfer(): void
    {
        $html = $this->render();

        $this->assertMatchesRegularExpression(
            '/<select[^>]*id="metode_bayar"[^>]*>.*?<\/select>/s',
            $html
        );
        preg_match('/<select[^>]*id="metode_bayar"[^>]*>.*?<\/select>/s', $html, $m);
        $this->assertStringContainsString('value="tunai_transfer"', $m[0]);
        $this->assertStringContainsString('Tunai + Transfer', $m[0]);
    }

    public function testInputTunaiDanBankTidakReadonly(): void
    {
        $html = $this->render();

        preg_match('/<input[^>]*id="bayar"[^>]*>/', $html, $m);
        $this->assertNotEmpty($m);
        $this->assertStringNotContainsString('readonly', $m[0], 'nominal tunai harus bisa diketik');

        preg_match('/<input[^>]*id="bank-nominal-\$\{index\}"[^>]*>/', $html, $m);
        $this->assertNotEmpty($m);
        $this->assertStringNotContainsString('readonly', $m[0], 'nominal bank harus bisa diketik');
    }

    public function testAdaStatusPembayaranDanGuardSubmit(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('id="pb-pay-status"', $html);
        $this->assertStringContainsString('Pembayaran Lunas harus tepat', $html);
    }

    public function testBarisBankTidakMemaksaRekeningSaatTunaiSaja(): void
    {
        $html = $this->render();

        preg_match('/<select[^>]*class="[^"]*bank-select[^"]*"[^>]*>/', $html, $m);
        $this->assertNotEmpty($m);
        $this->assertStringNotContainsString(
            'required',
            $m[0],
            'baris bank kosong tidak boleh memblokir Lunas tunai saja'
        );
    }

    public function testSinkronTransferTidakMenimpaSplitBanyakRekening(): void
    {
        $html = $this->render();

        $this->assertMatchesRegularExpression(
            '/if \(amounts\.length === 1\)/',
            $html,
            'transfer multi-rekening tidak boleh ditimpa otomatis saat total berubah'
        );
    }

    public function testPerhitunganPpnTidakMemasukkanBiayaTambahan(): void
    {
        $html = $this->render();

        // PPN = 11% x (subtotal - diskon), biaya tambahan hanya menambah total.
        $this->assertStringContainsString('let dasarPpn = subtotal - diskon;', $html);
        $this->assertStringContainsString('Math.round(dasarPpn * 0.11)', $html);
        $this->assertStringContainsString('total += dasarPpn + biayaTambahan + ppnAmount;', $html);
    }

    public function testTemaDanModalMemakaiScopeBaru(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('pb-modal', $html);
        $this->assertStringContainsString('pb-picker', $html);
        $this->assertStringContainsString('--pb-accent', $html);
        $this->assertStringNotContainsString('shadow-none position-relative overflow-hidden', $html);
    }

    public function testMetodeBayarBeradaDiBagianPembayaran(): void    {
        $html = $this->render();

        $this->assertGreaterThan(
            strpos($html, 'id="pb-bayar-title"'),
            strpos($html, 'id="metode_bayar"'),
            'metode pembayaran tampil setelah judul Pembayaran'
        );
        $this->assertLessThan(
            strpos($html, 'name="bayar"'),
            strpos($html, 'id="metode_bayar"'),
            'metode pembayaran tampil sebelum input bayar tunai'
        );
    }

    public function testHargaModalTambahProdukDiformatRibuan(): void
    {
        $html = $this->render();

        // Modal Tambah Produk Baru: Harga PL & HPP tampil dengan pemisah ribuan
        // titik (bukan "Rp " di dalam value) agar server hanya perlu membuang titik.
        $this->assertStringContainsString('class="form-control currency" id="harga"', $html);
        $this->assertStringContainsString('class="form-control currency" id="harga_beli"', $html);
        $this->assertStringContainsString("#input-produk-modal .currency", $html);
        $this->assertStringNotContainsString("#input_produk_modal", $html);
        $this->assertStringContainsString("Number(numeric).toLocaleString('id-ID')", $html);
    }

    public function testHargaJualDesimalDariDatabaseDikirimBulat(): void
    {
        $html = $this->render();

        // harga_jual_unit bertipe decimal(15,2) -> "50000.00". Kalau nilai itu
        // dikirim mentah, cleanRupiah() membuang titiknya menjadi 5000000.
        $this->assertStringContainsString("harga: parseInt(cb.getAttribute('data-harga')) || 0,", $html);
        $this->assertStringContainsString("harga_beli: parseInt(cb.getAttribute('data-harga_beli')) || 0,", $html);
    }

    public function testUnitSelectorHanyaUntukRoleLintasUnit(): void
    {
        $unitList = [
            (object) ['idunit' => 1, 'NAMA_UNIT' => 'ICLEAR Probolinggo'],
            (object) ['idunit' => 3, 'NAMA_UNIT' => 'ICLEAR Banyuwangi'],
        ];

        // Finance/Root/Manager: unit adalah konteks halaman di header, bukan
        // field di grid Pihak & Dokumen.
        $terbuka = $this->render(false, true, $unitList, 3);
        $unitHref = base_url('pembelian') . '?unit=';
        $this->assertStringContainsString('id="unit_idunit"', $terbuka);
        $this->assertStringContainsString('data-bs-toggle="dropdown"', $terbuka);
        $this->assertStringContainsString('href="' . $unitHref . '1"', $terbuka);
        $this->assertStringContainsString('href="' . $unitHref . '3"', $terbuka);
        $this->assertStringContainsString('2 unit', $terbuka);
        $this->assertStringContainsString('id="pb-scope-name">ICLEAR Banyuwangi<', $terbuka);
        $this->assertSame(
            1,
            preg_match(
                '/<a class="dropdown-item pb-scope__option is-active"\s+href="[^"]*pembelian\?unit=3"\s+aria-current="true">/',
                $terbuka
            ),
            'unit yang sedang dipilih harus ditandai aktif di menu'
        );
        $this->assertLessThan(
            strpos($terbuka, 'id="form_pembelian"'),
            strpos($terbuka, 'id="unit_idunit"'),
            'pemilih unit tampil di header, sebelum form nota'
        );
        $this->assertStringContainsString('class="pb-scope"', $terbuka);
        $this->assertStringNotContainsString('pb-head__unit', $terbuka);
        // Unit tetap terkirim bersama POST walau menu dipindah ke header.
        $this->assertStringContainsString('type="hidden" name="unit_idunit" value="3"', $terbuka);

        // Tim toko: unit dari akun, hanya tampil sebagai label statis.
        $terkunci = $this->render();
        $this->assertStringContainsString('type="hidden" name="unit_idunit" value="1"', $terkunci);
        $this->assertStringNotContainsString('id="unit_idunit"', $terkunci);
        $this->assertStringNotContainsString('id="pb-unit-menu"', $terkunci);
        $this->assertStringContainsString('pb-scope--static', $terkunci);
        $this->assertStringContainsString('Unit 1', $terkunci);
    }

    public function testUnitTerpilihDipakaiUntukBatasTanggalMasuk(): void
    {
        // Unit 1 boleh backdate; unit lain tidak. Aturan harus mengikuti unit
        // yang dipilih, bukan unit sesi (sesi = 1, pilihan = 3).
        $unitList = [(object) ['idunit' => 3, 'NAMA_UNIT' => 'ICLEAR Banyuwangi']];
        $html = $this->render(false, true, $unitList, 3);

        $this->assertStringContainsString('id="tanggal_masuk" name="tanggal_masuk"', $html);
        $this->assertStringContainsString('readonly required', $html);
    }

    public function testTombolSimpanPembelianDikunciSaatSubmit(): void
    {
        $html = $this->render();

        // Klik/Enter ganda tidak boleh mengirim form pembelian dua kali.
        $this->assertStringContainsString('let pembelianTersimpan = false;', $html);
        $this->assertStringContainsString('tombol.disabled = true;', $html);
        $this->assertStringContainsString("tombol.setAttribute('aria-busy', 'true')", $html);
    }

    public function testHargaJualEditHanyaUntukRolePengelola(): void
    {
        $terbuka = $this->render(true);
        $this->assertStringContainsString('const canEditHargaJual = true;', $terbuka);
        $this->assertStringContainsString('harga-jual-input', $terbuka);
        $this->assertStringContainsString('name="produk[${id}][harga]"', $terbuka);
        $this->assertStringContainsString('Harga jual yang diubah berlaku untuk unit ini.', $terbuka);
        $this->assertStringContainsString('data-harga="175000"', $terbuka);
        $this->assertStringNotContainsString('data-harga="150000"', $terbuka);

        $tertutup = $this->render(false);
        $this->assertStringContainsString('const canEditHargaJual = false;', $tertutup);
        $this->assertStringNotContainsString('Harga jual yang diubah berlaku untuk unit ini.', $tertutup);
    }

    public function testJatuhTempoTidakPunyaNilaiDefault(): void
    {
        $html = $this->render();

        // Penginput harus mengisi sendiri; kalau form prefill tanggal hari ini,
        // jatuh tempo tersimpan tanpa disadari dan aging hutang jadi salah.
        $this->assertMatchesRegularExpression(
            '/<input[^>]*id="jatuh_tempo"[^>]*>/',
            $html,
            'input jatuh_tempo hilang'
        );
        preg_match('/<input[^>]*id="jatuh_tempo"[^>]*>/', $html, $m);
        $tag = $m[0];

        $this->assertStringNotContainsString('value=', $tag, 'jatuh_tempo tidak boleh punya default');
        $this->assertStringContainsString('required', $tag, 'jatuh_tempo wajib diisi');
    }

    public function testJenisPembayaranHanyaTempoDanLunas(): void
    {
        $html = $this->render();

        $this->assertMatchesRegularExpression(
            '/<select[^>]*id="jenis_pembayaran"[^>]*>.*?<\/select>/s',
            $html,
            'select jenis_pembayaran hilang'
        );
        preg_match('/<select[^>]*id="jenis_pembayaran"[^>]*>.*?<\/select>/s', $html, $m);
        $select = $m[0];

        $this->assertStringContainsString('value="lunas"', $select);
        $this->assertStringContainsString('value="tempo"', $select);
        $this->assertStringNotContainsString('tunai_transfer', $select, 'jenis pembayaran tetap hanya Tempo dan Lunas');
    }

    public function testProdukNonaktifTetapTampilDenganBadgeDiModalPembelian(): void
    {
        $nonaktif = $this->render(false, false, [], null, null, 0);

        $this->assertStringContainsString('pb-produk-card is-nonaktif', $nonaktif);
        $this->assertStringContainsString('Nonaktif', $nonaktif);
        $this->assertStringContainsString('aktif otomatis saat dibeli', $nonaktif);

        // Produk aktif tidak diberi badge/tanda apa pun.
        $aktif = $this->render(false, false, [], null, null, 1);
        $this->assertStringNotContainsString('pb-produk-card is-nonaktif', $aktif);
        $this->assertStringNotContainsString('aktif otomatis saat dibeli', $aktif);
    }

    public function testPaymentConsoleMemilikiTabDanPanel(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('id="pb-method-tabs"', $html);
        $this->assertStringContainsString('role="tablist"', $html);
        $this->assertStringContainsString('role="tabpanel"', $html);
        $this->assertStringContainsString('id="pb-tab-tunai"', $html);
        $this->assertStringContainsString('id="pb-tab-transfer"', $html);
        $this->assertStringContainsString('id="pb-tab-tunai_transfer"', $html);
        $this->assertStringContainsString('data-metode="tunai"', $html);
        $this->assertStringContainsString('data-metode="transfer"', $html);
        $this->assertStringContainsString('data-metode="tunai_transfer"', $html);
        $this->assertStringContainsString('class="pb-pay-split"', $html);
        $this->assertStringContainsString('id="pb-pay-split"', $html);
        $this->assertStringContainsString('id="pb-pay-empty"', $html);
        $this->assertStringContainsString('class="pb-cash-panel', $html);
        $this->assertStringContainsString('class="pb-bank-panel', $html);
        $this->assertStringContainsString('id="pb-alloc-total"', $html);
        $this->assertStringContainsString('id="pb-alloc-dibayar"', $html);
        $this->assertStringContainsString('id="pb-alloc-sisa"', $html);
        $this->assertStringContainsString('id="pb-meter"', $html);
        $this->assertMatchesRegularExpression(
            '/id="pb-tab-tunai"[^>]*tabindex="0"/s',
            $html,
            'tab pertama harus menjadi tab stop awal saat belum ada metode terpilih'
        );
        $this->assertStringContainsString('firstEnabled', $html, 'syncTabMetode harus punya fallback tab stop');
    }

    public function testSelectMetodeTersembunyiTidakMemakaiRequired(): void
    {
        $html = $this->render();

        $this->assertStringNotContainsString(
            "\$('#metode_bayar').prop('required', lunas)",
            $html,
            'select metode yang diklip tidak boleh required karena memblokir submit sebelum guard JS'
        );

        preg_match('/<select[^>]*id="metode_bayar"[^>]*>/', $html, $m);
        $this->assertNotEmpty($m);
        $this->assertStringNotContainsString('required', $m[0]);
    }

    public function testCatatanRekeningKosongTerlihatDiLuarPanelTransfer(): void
    {
        $html = $this->render(false, false, [], null, []);

        $this->assertStringContainsString('lunas-section pb-bank-note-wrap', $html);
        $this->assertStringContainsString('Belum ada rekening aktif untuk unit ini.', $html);
    }

    public function testTabTransferNonaktifTanpaRekening(): void
    {
        $html = $this->render(false, false, [], null, []);

        $this->assertMatchesRegularExpression(
            '/<button[^>]*data-metode="transfer"[^>]*disabled/s',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/<button[^>]*data-metode="tunai_transfer"[^>]*disabled/s',
            $html
        );
        $this->assertStringContainsString('Belum ada rekening aktif untuk unit ini.', $html);
    }

    public function testDockMemilikiModeLunasDanTempo(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('data-dock="lunas"', $html);
        $this->assertStringContainsString('data-dock="tempo"', $html);
        $this->assertStringContainsString('id="hutang"', $html);
        $this->assertStringContainsString('id="kembalian"', $html);
        $this->assertStringContainsString('id="pb-dock-sisa"', $html);
    }

    public function testAlokasiDanDockMemilikiLogikaSinkron(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('function updateAlokasi(', $html);
        $this->assertStringContainsString('function updateDockMode(', $html);
        $this->assertStringContainsString('id="uang-pas"', $html);
        $this->assertStringContainsString('id="isi-sisa"', $html);
        $this->assertStringContainsString('Uang pas', $html);
        $this->assertStringContainsString('Isi sisa', $html);
    }

    public function testModalTambahProdukDisubmitViaAjaxTanpaReload(): void
    {
        $html = $this->render();

        // Form modal punya id sendiri supaya submit-nya bisa di-intercept.
        $this->assertStringContainsString('id="formInputProduk"', $html);
        $this->assertStringContainsString('formInputProduk.addEventListener(\'submit\'', $html);

        // Submit lewat AJAX (FormData) dan tidak memuat ulang halaman.
        $this->assertStringContainsString('new FormData(this)', $html);
        $this->assertStringContainsString('processData: false', $html);
        $this->assertStringContainsString('contentType: false', $html);

        // Produk baru langsung ditambahkan ke daftar modal Pilih Produk.
        $this->assertStringContainsString('function tambahKartuProduk(', $html);
        $this->assertStringContainsString('tambahKartuProduk(response.data)', $html);
    }

    public function testSuksesTambahProdukMemakaiToastrBukanAlertBrowser(): void
    {
        $html = $this->render();

        // Feedback simpan produk memakai notifikasi aplikasi (toastr), bukan
        // alert() bawaan browser.
        $this->assertStringNotContainsString("alert('Produk berhasil disimpan", $html);
        $this->assertStringContainsString('function tampilkanNotifikasi(', $html);
        $this->assertMatchesRegularExpression("/tampilkanNotifikasi\\(\\s*'success'/", $html);
    }

    public function testValidasiPembayaranMemakaiPesanInline(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('function tampilkanErrorPembayaran(', $html);
        $this->assertStringContainsString('Pembayaran Lunas harus tepat', $html);
        $this->assertStringNotContainsString("alert('Pembayaran Lunas harus tepat", $html);
        $this->assertStringContainsString('Rekening bank wajib dipilih', $html);
        $this->assertStringContainsString('ArrowRight', $html);
        $this->assertStringContainsString('ArrowLeft', $html);
        $this->assertStringContainsString('Home', $html);
        $this->assertStringContainsString('End', $html);
    }
}
