<?php

namespace App\Controllers;

use Config\Database;
use App\Models\ModelAuth;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use App\Models\ModelBarang;
use App\Models\ModelPembelian;
use App\Models\ModelStokAwal;
use App\Models\ModelDetailPembelian;
use App\Models\ModelMutasiStok;
use App\Models\ModelUnit;
use App\Models\ModelHppUnit;
use App\Models\ModelHargaJualUnit;
use App\Models\ModelDetailMutasi;
use App\Models\ModelStokBarang;
use App\Models\ModelHutangPiutang;
use Mpdf\Mpdf;
use DateTime;
use App\Libraries\ModeKasBank;

class MutasiStok extends BaseController

{

    protected $AuthModel;
    protected $BarangModel;
    protected $PembelianModel;
    protected $StokAwalModel;
    protected $DetailPembelianModel;
    protected $MutasiStokModel;
    protected $UnitModel;
    protected $HppUnitModel;
    protected $HargaJualUnitModel;
    protected $DetailMutasiModel;
    protected $StokBarangModel;
    protected $KasBankLib;


    public function __construct()
    {
        $this->AuthModel = new ModelAuth();
        $this->BarangModel = new ModelBarang();
        $this->PembelianModel = new ModelPembelian();
        $this->StokAwalModel = new ModelStokAwal();
        $this->DetailPembelianModel = new ModelDetailPembelian();
        $this->MutasiStokModel = new ModelMutasiStok();
        $this->UnitModel = new ModelUnit();
        $this->HppUnitModel = new ModelHppUnit();
        $this->HargaJualUnitModel = new ModelHargaJualUnit();
        $this->DetailMutasiModel = new ModelDetailMutasi();
        $this->StokBarangModel = new ModelStokBarang();
        $this->KasBankLib = new ModeKasBank();
    }

    public function index()
    {
        $akun =   $this->AuthModel->getById(session('ID_AKUN'));
        $unit = (int) session('ID_UNIT');
        // Scope data stok/suplier: user cabang hanya boleh melihat unitnya
        // sendiri. Hanya Admin Root (jabatan 1) yang boleh membuat mutasi dari
        // unit lain, jadi hanya dia yang perlu peta semua unit.
        $bolehPilihUnit = (int) session('ID_JABATAN') === 1;
        $lihatUnit = $bolehPilihUnit ? null : $unit;
        $data =  array(
            'akun' => $akun,
            'unit' => $this->UnitModel->getUnit(),
            'stok_unit' => $this->BarangModel->getStokPerUnit($lihatUnit),
            'suplier_unit' => $this->BarangModel->getSuplierPerUnit($lihatUnit),
            'harga_unit' => $this->BarangModel->getHargaPerUnit($lihatUnit),
            'body'  => 'stok/mutasi_stok'
        );
        return view('template', $data);
    }

    /**
     * Data picker produk untuk DataTables server-side di /mutasi_stok.
     *
     * Halaman index tidak lagi mengirim seluruh katalog; endpoint ini hanya
     * mengirim 10 baris + total, sehingga HTML tidak membengkak.
     */
    public function produk()
    {
        $jabatan  = (int) session('ID_JABATAN');
        $unitSesi = (int) session('ID_UNIT');

        // Role cabang tidak boleh membaca stok unit lain lewat ?unit=.
        $unit = $jabatan === 1 ? (int) $this->request->getGet('unit') : $unitSesi;
        if ($unit <= 0 || ! $this->UnitModel->getById($unit)) {
            $unit = $unitSesi;
        }

        $draw   = (int) ($this->request->getGet('draw') ?? 0);
        $start  = max(0, (int) ($this->request->getGet('start') ?? 0));
        $length = (int) ($this->request->getGet('length') ?? 10);
        $length = ($length > 0 && $length <= 100) ? $length : 10;

        $search = $this->request->getGet('search');
        $search = is_array($search) ? trim((string) ($search['value'] ?? '')) : '';

        $order = $this->request->getGet('order');
        $order = is_array($order) ? ($order[0] ?? []) : [];

        $sortMap = [1 => 'nama', 2 => 'stok', 3 => 'suplier', 4 => 'harga_beli'];
        $sortKey = $sortMap[(int) ($order['column'] ?? 1)] ?? 'nama';
        $dir     = strtoupper((string) ($order['dir'] ?? 'asc')) === 'DESC' ? 'DESC' : 'ASC';

        $total    = $this->BarangModel->countProdukPicker($unit, '');
        $filtered = $search === '' ? $total : $this->BarangModel->countProdukPicker($unit, $search);
        $rows     = $this->BarangModel->getProdukPicker($unit, $search, $sortKey, $dir, $length, $start);

        $data = [];
        foreach ($rows as $r) {
            $stok    = (float) ($r->stok_akhir ?? 0);
            $suplier = trim((string) ($r->nama_suplier ?? ''));
            $kelas   = $stok <= 0 ? ' is-empty' : ($stok <= 5 ? ' is-low' : '');

            $data[] = [
                '<input type="checkbox" class="produk-checkbox form-check-input"'
                    . ' data-id="' . (int) $r->idbarang . '"'
                    . ' data-kode="' . esc((string) $r->kode_barang, 'attr') . '"'
                    . ' data-nama="' . esc((string) $r->nama_barang, 'attr') . '"'
                    . ' data-hpp="' . (float) ($r->harga_beli ?? 0) . '"'
                    . ' data-harga_jual="' . (float) ($r->harga ?? 0) . '"'
                    . ' data-kategori="' . esc((string) $r->nama_kategori, 'attr') . '"'
                    . ' data-imei="' . esc((string) ($r->imei ?? ''), 'attr') . '"'
                    . ' data-stok="' . (int) $stok . '"'
                    . ' data-suplier="' . esc($suplier, 'attr') . '"'
                    . ' aria-label="Pilih ' . esc((string) $r->nama_barang, 'attr') . '">',
                '<span class="ms-prod-name">' . esc((string) $r->nama_barang) . '</span>'
                    . '<span class="ms-prod-meta">' . esc((string) $r->kode_barang)
                    . (! empty($r->imei) ? ' · IMEI ' . esc((string) $r->imei) : '')
                    . '</span>',
                '<span class="ms-stock' . $kelas . '">' . number_format($stok, 0, ',', '.') . '</span>',
                $suplier !== '' ? esc($suplier) : '<span class="text-muted">—</span>',
                'Rp ' . number_format((float) ($r->harga_beli ?? 0), 0, ',', '.'),
                '<span class="ms-tag">' . esc((string) $r->nama_kategori) . '</span>',
            ];
        }

        return $this->response->setJSON([
            'draw'            => $draw,
            'recordsTotal'    => $total,
            'recordsFiltered' => $filtered,
            'data'            => $data,
        ]);
    }

    /**
     * Daftar mutasi yang ditujukan ke unit pengguna (admin cabang penerima),
     * untuk konfirmasi penerimaan. Admin lintas (root/direktur/manager/admin
     * center) melihat semua mutasi.
     */
    /**
     * Halaman konfirmasi terima mutasi.
     *
     * unbounded `limit(200)` lama di sini disembunyikan: yang terlihat 200
     * nota pertama saja, dan sisanya mustahil dicari karena tidak ada filter.
     * Sekarang jadi query berpaginasi, dan angka totalnya diambil dari
     * COUNT yang syaratnya sama persis dengan query datanya.
     */
    public function masuk()
    {
        $unit = (int) session('ID_UNIT');
        $isLintas = in_array((int) session('ID_JABATAN'), [0, 1, 2, 34], true);

        $filter = $this->filterMasuk();
        $perPage = 25;
        $page = max(1, (int) $this->request->getGet('page'));
        $total = $this->MutasiStokModel->countMutasiMasuk($isLintas, $unit, $filter);
        $totalPages = max(1, (int) ceil($total / $perPage));

        //.User bisa tiba di halaman 5 lalu memfilter sampai tersisa 1 halaman.
        // Tanpa clamp di sini tabelnya kosong dan tidak ada cara kembali
        // kecuali mengetik URL manual.
        if ($page > $totalPages) {
            $page = $totalPages;
        }

        $daftar = $this->MutasiStokModel->getMutasiMasuk($perPage, $page, $isLintas, $unit, $filter);

        // Peta unit diambil sekali. Sebelumnya setiap baris memanggil
        // getById() dua kali; dengan 25 baris per halaman itu 50 query sia-sia
        // hanya untuk nama unit.
        $semuaUnit = $this->UnitModel->getUnit();
        $unitMap = [];
        foreach ($semuaUnit as $u) {
            $unitMap[(int) $u->idunit] = $u->NAMA_UNIT;
        }

        $items = [];
        foreach ($daftar as $m) {
            $detail = $this->DetailMutasiModel->getFullDetailMutasiByMutasiId((int) $m->idmutasi);
            $totalNilai = 0;
            foreach ($detail as $d) {
                $d->nilai = $this->KasBankLib->nilaiDetailMutasi((array) $d);
                $totalNilai += (int) $d->nilai;
            }
            $items[] = (object) [
                'idmutasi'          => (int) $m->idmutasi,
                'no_nota_mutasi'    => $m->no_nota_mutasi,
                'tanggal_kirim'     => date('Y-m-d', strtotime($m->tanggal_kirim)),
                'tanggal_terima'    => $m->tanggal_terima ? date('Y-m-d', strtotime($m->tanggal_terima)) : null,
                'status'            => (string) $m->status,
                'kirim_idunit'      => (int) $m->kirim_idunit,
                'terima_idunit'     => (int) $m->terima_idunit,
                'nama_unit_kirim'   => $unitMap[(int) $m->kirim_idunit] ?? "Unit {$m->kirim_idunit}",
                'nama_unit_terima'  => $unitMap[(int) $m->terima_idunit] ?? "Unit {$m->terima_idunit}",
                'total'             => $totalNilai,
                'detail'            => $detail,
            ];
        }

        $data = [
            'akun'        => $this->AuthModel->getById(session('ID_AKUN')),
            'unit'        => $semuaUnit,
            'items'       => $items,
            'filter'      => $filter,
            'isLintas'    => $isLintas,
            'currentPage' => $page,
            'perPage'     => $perPage,
            'total'       => $total,
            'totalPages'  => $totalPages,
            'body'        => 'stok/mutasi_masuk',
        ];
        return view('template', $data);
    }

    /**
     * Baca filter dari query string, semua sudah divalidasi.
     *
     * Nilai yang tidak dikenal dibuang, bukan diteruskan ke query.
     * Status dibatasi ke 0/1 dan tanggal harus tanggal yang benar-benar ada,
     * supaya `?status=abc` atau `?dari=xyz` tidak jadi SQL aneh — dan supaya
     * URL yang tidak valid tidak bisa membuat footer menghitung halaman
     * yang berbeda dari tabelnya.
     */
    private function filterMasuk(): array
    {
        $status = trim((string) ($this->request->getGet('status') ?? ''));

        return [
            'search' => trim((string) ($this->request->getGet('search') ?? '')),
            'status' => in_array($status, ['0', '1'], true) ? $status : '',
            'dari'   => $this->tanggalMasuk($this->request->getGet('dari')),
            'sampai'=> $this->tanggalMasuk($this->request->getGet('sampai')),
            'unit'   => (int) ($this->request->getGet('unit') ?: 0),
        ];
    }

    private function tanggalMasuk($v): string
    {
        $v = trim((string) $v);
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) {
            return '';
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $v : '';
    }

    /**
     * Kembalikan user ke daftar dengan filter & halaman yang sama.
     *
     * Dipakai setelah terima/batal, supaya menerima satu nota tidak melempar
     * user balik ke daftar tanpa filter dan harus mencari lagi dari awal —
     * justru hal yang paling menyebalkan begitu ada paginasi.
     *
     * Query string diambil dari field `asal`, bukan HTTP_REFERER: referer
     * hilang begitu user refresh atau membuka tab baru, dan user yang sudah
     * menyaring tiga kriteria tidak boleh kehilangan tempatnya. Kuncinya
     * tetap dibatasi daftar putih dan divalidasi ulang, jadi `asal` tidak
     * bisa jadi jalur menyuntik parameter ke URL lain.
     */
    private function kembaliKeDaftarMasuk(): string
    {
        $base = base_url('mutasi_stok/masuk');
        $asal = (string) ($this->request->getPost('asal') ?? '');
        if ($asal === '' || strpos($asal, '?') === false) {
            return $base;
        }

        parse_str((string) parse_url($asal, PHP_URL_QUERY), $q);
        $params = array_filter([
            'search'  => trim((string) ($q['search'] ?? '')),
            'status'  => in_array((string) ($q['status'] ?? ''), ['0', '1'], true) ? (string) $q['status'] : '',
            'dari'    => $this->tanggalMasuk($q['dari'] ?? ''),
            'sampai' => $this->tanggalMasuk($q['sampai'] ?? ''),
            'unit'    => (int) ($q['unit'] ?? 0) ?: '',
            'page'    => max(1, (int) ($q['page'] ?? 1)),
        ], static fn ($v) => $v !== '' && $v !== 0);

        return $params ? $base . '?' . http_build_query($params) : $base;
    }

    /**
     * Konfirmasi penerimaan mutasi oleh admin unit penerima. Saat itu
     * HUTANG/PIUTANG antar unit dibuat, jatuh tempo = tanggal terima + 3 hari.
     */
    public function terima($idmutasi)
    {
        $idmutasi = (int) $idmutasi;
        $mutasi = $this->MutasiStokModel->getById($idmutasi);
        if (!$mutasi) {
            session()->setFlashdata('gagal', 'Mutasi tidak ditemukan.');
            return redirect()->back();
        }

        $unit = (int) session('ID_UNIT');
        $isLintas = in_array((int) session('ID_JABATAN'), [0, 1, 2, 34], true);
        if (!$isLintas && (int) $mutasi->terima_idunit !== $unit) {
            session()->setFlashdata('gagal', 'Anda hanya bisa menerima mutasi yang ditujukan ke unit Anda.');
            return redirect()->back();
        }

        if ((string) $mutasi->status === '1') {
            session()->setFlashdata('gagal', 'Mutasi sudah diterima sebelumnya.');
            return redirect()->back();
        }

        $db = \Config\Database::connect();
        try {
            $db->transStart();

            $now = date('Y-m-d H:i:s');
            $this->MutasiStokModel->update($idmutasi, [
                'status'        => '1',
                'tanggal_terima'=> $now,
                'input_by'      => (int) session('ID_AKUN'),
                'updated_on'    => $now,
            ]);

            $r = $this->KasBankLib->buatHutangPiutangDariMutasi($idmutasi, (int) session('ID_AKUN'));

            if (!in_array($r['status'] ?? '', ['inserted', 'skipped'], true)) {
                throw new \RuntimeException('Dokumen H/P gagal dibuat: ' . ($r['reason'] ?? 'unknown'));
            }

            $db->transComplete();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'KasBank: gagal konfirmasi terima mutasi #' . $idmutasi . ': ' . $e->getMessage());
            session()->setFlashdata('gagal', 'Gagal menyimpan penerimaan mutasi. Silakan coba lagi.');
            return redirect()->back();
        }

        if ($db->transStatus() === false) {
            session()->setFlashdata('gagal', 'Gagal menyimpan penerimaan mutasi.');
            return redirect()->back();
        }

        session()->setFlashdata('sukses', 'Mutasi diterima. Hutang/Piutang antar unit dibuat otomatis (jatuh tempo +3 hari).');
        // Kembali ke filter & halaman asal, bukan daftar polos: kalau user
        // sedang menyaring "belum diterima" di halaman 3, nota yang baru saja
        // ia terima akan hilang dari pandangan. Itu membingungkan — orang
        // bisa mengira aksinya tidak bekerja.
        return redirect()->to($this->kembaliKeDaftarMasuk());
    }

    /**
     * Batalkan penerimaan mutasi (keputusan 2026-09-27).
     *
     * Memperbaiki salah klik pada tombol Terima. Tombol Terima melakukan DUA
     * hal sekaligus, jadi membalikannya tidak bisa hanya menyentuh `status`:
     *   1. status mutasi -> '1', tanggal_terima diisi
     *   2. ModeKasBank::buatHutangPiutangDariMutasi() membuat sepasang
     *      Hutang/Piutang antar unit (pengirim berpiutang, penerima berhutang)
     *
     * Kalau hanya status yang dikembalikan, sepasang dokumen itu tetap
     * menggantung di buku besar dan mutasinya bisa di-terima lagi — membuat
     * dokumen kembar. Jadi keduanya dibatalkan dalam satu transaksi.
     *
     * Dokumen H/P tidak dihapus fisik, hanya di-soft delete (deleted = 1):
     * pembatalan dokumen keuangan harus meninggalkan jejak, dan tabelnya
     * sudah menyediakan kolom itu. Alasan pembatalan ikut disimpan di
     * `keterangan` supaya barang yang dihapus bisa dibaca sendiri.
     *
     * BARRIER: kalau ada pembayaran yang sudah menempel pada dokumen H/P
     * itu, pembatalan DITOLAK. Mematikan dokumen yang sudah bergerak di kas
     * sama dengan menghapus jejak uang, dan itu bukan urusan pembatalan.
     *
     * Otorisasi: hanya jabatan 1 (Admin Root). Berbeda dari menerima, yang
     * boleh siapa pun yang punya akses unit tujuan: membatalkan dokumen
     * keuangan adalah tindakan yang lebih besar daripada membuatnya.
     */
    public function batalTerima($idmutasi)
    {
        $idmutasi = (int) $idmutasi;
        $redirect = redirect()->to($this->kembaliKeDaftarMasuk());

        if (! $this->bolehBatalTerima()) {
            $redirect->with('gagal', 'Hanya Admin Root yang bisa membatalkan penerimaan mutasi.');
            return $redirect;
        }

        $mutasi = $this->MutasiStokModel->getById($idmutasi);
        if (! $mutasi) {
            $redirect->with('gagal', 'Mutasi tidak ditemukan.');
            return $redirect;
        }

        if ((string) $mutasi->status !== '1') {
            $redirect->with('gagal', 'Mutasi ini belum diterima, jadi tidak ada yang perlu dibatalkan.');
            return $redirect;
        }

        $alasan = trim((string) ($this->request->getPost('alasan_batal') ?? ''));
        if ($alasan === '') {
            $redirect->with('gagal', 'Alasan pembatalan wajib diisi.');
            return $redirect;
        }

        $hpModel = new ModelHutangPiutang();
        $dokumen = $hpModel->where('sumber_tipe', 'mutasi_unit')
            ->where('sumber_id', $idmutasi)
            ->where('deleted', 0)
            ->findAll();

        foreach ($dokumen as $d) {
            $sudahBayar = (int) $d->total_dibayar;
            $sisa       = (int) $d->sisa;
            $total      = (int) $d->total;
            if ($sudahBayar > 0 || $sisa !== $total) {
                $redirect->with(
                    'gagal',
                    'Pembatalan ditolak: dokumen H/P ' . $d->kode . ' sudah punya pembayaran '
                    . 'sebesar Rp ' . number_format($sudahBayar, 0, ',', '.')
                    . '. Batalkan pembayarannya dulu dari menu Hutang/Piutang.'
                );
                return $redirect;
            }
        }

        $db = \Config\Database::connect();
        try {
            $db->transStart();

            $now = date('Y-m-d H:i:s');
            $catatan = 'Dibatalkan oleh #' . (int) session('ID_AKUN') . ' pada ' . $now . '. Alasan: ' . $alasan;

            foreach ($dokumen as $d) {
                $hpModel->update((int) $d->id, [
                    'deleted'    => 1,
                    'keterangan' => $catatan,
                    'updated_at' => $now,
                ]);
            }

            // input_by sengaja TIDAK disentuh: isinya sudah ditimpa terima()
            // dan tidak bisa dipulihkan ke pembuat aslinya. Pembatalan
            // merekam orangnya sendiri lewat batal_oleh.
            $this->MutasiStokModel->update($idmutasi, [
                'status'        => '0',
                'tanggal_terima'=> null,
                'batal_oleh'    => (int) session('ID_AKUN'),
                'batal_at'      => $now,
                'batal_alasan'  => $alasan,
                'updated_on'    => $now,
            ]);

            $db->transComplete();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'MutasiStok: gagal batal terima #' . $idmutasi . ': ' . $e->getMessage());
            $redirect->with('gagal', 'Gagal membatalkan penerimaan mutasi. Silakan coba lagi.');
            return $redirect;
        }

        if ($db->transStatus() === false) {
            $redirect->with('gagal', 'Gagal membatalkan penerimaan mutasi.');
            return $redirect;
        }

        $redirect->with(
            'sukses',
            'Penerimaan mutasi dibatalkan. Dokumen Hutang/Piutang antar unit ikut dibatalkan.'
            . (count($dokumen) ? ' (' . count($dokumen) . ' dokumen)' : '')
        );
        return $redirect;
    }

    /**
     * Otorisasi pembatalan: jabatan 1 (Admin Root) saja.
     *
     * Sengaja lebih ketat dari terima(). Menerima menambah satu dokumen
     * keuangan; membatalkan menghapus dokumen itu. Kalau keduanya terbuka
     * untuk orang yang sama, siapa pun yang salah klik bisa menghapus
     * jejaknya sendiri tanpa ada yang lain tahu.
     */
    private function bolehBatalTerima(): bool
    {
        return in_array((int) session('ID_JABATAN'), [1], true);
    }

    /**
     * Validasi input mutasi sebelum header disimpan.
     *
     * Unit pengirim harus berada dalam scope user (kecuali role lintas) dan
     * stok dicek di unit pengirim, bukan unit sesi.
     *
     * @return string|null pesan gagal, atau null bila lolos
     */
    protected function validasiInsert(int $kirim_idunit, int $terima_idunit, array $produkData): ?string
    {
        if (! $this->UnitModel->getById($kirim_idunit) || ! $this->UnitModel->getById($terima_idunit)) {
            return 'Unit pengirim atau penerima tidak ditemukan.';
        }

        if ($kirim_idunit === $terima_idunit) {
            return 'Tidak dapat memilih unit yang sama';
        }

        // Unit pengirim terkunci ke unit user, kecuali Admin Root (jabatan 1).
        $jabatan = session('ID_JABATAN');
        $isAdminRoot = $jabatan !== null && $jabatan !== '' && (int) $jabatan === 1;
        if (! $isAdminRoot && $kirim_idunit !== (int) session('ID_UNIT')) {
            return 'Anda hanya bisa membuat mutasi dari unit Anda.';
        }

        $diminta = [];
        foreach ($produkData as $produk) {
            $idbarang = (int) ($produk['id'] ?? 0);
            $jumlah = (float) ($produk['jumlah_kirim'] ?? 0);
            if ($idbarang <= 0 || $jumlah <= 0) {
                return 'Jumlah kirim harus lebih dari 0.';
            }

            $stokAwal = $this->StokAwalModel->getByIdBarang($idbarang);
            if (! $stokAwal || $stokAwal->satuan_terkecil == null) {
                return 'Barang dengan ID ' . ($produk['nama'] ?? $idbarang) . ' belum memiliki data satuan di stok awal.';
            }

            $diminta[$idbarang] = ($diminta[$idbarang] ?? 0) + $jumlah;
        }

        if ($diminta === []) {
            return 'Pilih minimal satu produk.';
        }

        // shortcut: cek stok sebelum insert, bukan lock; dua request bersamaan
        // masih bisa sama-sama lolos. Tambah lock bila volume mutasi naik.
        foreach ($diminta as $idbarang => $jumlah) {
            $stok = $this->StokBarangModel
                ->where('idbarang', $idbarang)
                ->where('id_unit', $kirim_idunit)
                ->first();
            $tersedia = (float) ($stok->stok_akhir ?? 0);
            if ($jumlah > $tersedia) {
                $barang = $this->BarangModel->getById($idbarang);
                $nama = $barang->nama_barang ?? ('ID ' . $idbarang);
                return 'Stok ' . $nama . ' di unit pengirim tidak cukup (tersedia ' . $tersedia . ', diminta ' . $jumlah . ').';
            }
        }

        return null;
    }

    /**
     * Simpan header + detail mutasi dalam satu transaksi.
     *
     * Nomor nota dibentuk dari insertID(), bukan urutan harian: query lama
     * membandingkan DATE() dengan 'ymd' sehingga tidak pernah cocok dan semua
     * nota satu unit/hari menjadi ...001.
     *
     * @return array{ok: bool, id: int, no_nota: string, error: string}
     */
    protected function simpanMutasi(
        int $kirim_idunit,
        int $terima_idunit,
        array $produkData,
        string $tanggal_kirim,
        int $input_by
    ): array {
        date_default_timezone_set('Asia/Jakarta');

        $db = \Config\Database::connect();
        if (! $db->transBegin()) {
            return ['ok' => false, 'id' => 0, 'no_nota' => '', 'error' => 'Gagal memulai transaksi mutasi.'];
        }

        try {
            $waktu = date('H:i:s');
            $tanggal_ymd = date('ymd', strtotime($tanggal_kirim));

            // Nomor diisi setelah insertID(); kolomnya nullable dan unique
            // index nanti tetap mengizinkan banyak NULL.
            $result = $this->MutasiStokModel->insert_MutasiStok([
                'no_nota_mutasi' => null,
                'tanggal_kirim' => $tanggal_kirim . ' ' . $waktu,
                // Diisi saat unit penerima menekan Terima di /mutasi_stok/masuk.
                'tanggal_terima' => null,
                'kirim_idunit' => $kirim_idunit,
                'terima_idunit' => $terima_idunit,
                'status' => '0',
                'input_by' => $input_by,
                'created_on' => date('Y-m-d H:i:s'),
                'updated_on' => '',
            ]);

            $idMutasi = (int) $this->MutasiStokModel->insertID();
            if (! $result || $idMutasi <= 0) {
                throw new \RuntimeException('header mutasi gagal disimpan');
            }

            $no_nota_mutasi = 'MTS' . $kirim_idunit . $tanggal_ymd . $idMutasi;
            if (! $this->MutasiStokModel->update($idMutasi, ['no_nota_mutasi' => $no_nota_mutasi])) {
                throw new \RuntimeException('nomor nota gagal disimpan');
            }

            // HPP dan harga jual mengikuti unit pengirim. Nilai dari request
            // tidak dipakai: client hanya mengirim harga mutasi yang boleh
            // diubah, dan itu pun dibatasi harga jual efektif.
            $idbarangList = [];
            foreach ($produkData as $produk) {
                $idbarangList[] = (int) ($produk['id'] ?? 0);
            }
            $hppPerUnit = $this->HppUnitModel->resolveMany($idbarangList, $kirim_idunit);
            $hargaJualPerUnit = $this->HargaJualUnitModel->resolveMany($idbarangList, $kirim_idunit);

            foreach ($produkData as $produk) {
                $idbarang = (int) $produk['id'];
                $stokAwal = $this->StokAwalModel->getByIdBarang($idbarang);

                $hpp = (float) ($hppPerUnit[$idbarang] ?? 0);
                $hargaJual = (float) ($hargaJualPerUnit[$idbarang] ?? 0);
                $hargaMutasi = (float) ($produk['harga_mutasi'] ?? 0);
                if ($hargaMutasi <= 0) {
                    $hargaMutasi = $hpp;
                }
                if ($hargaJual > 0 && $hargaMutasi > $hargaJual) {
                    $hargaMutasi = $hargaJual;
                }

                $detail = [
                    'tanggal_kirim' => $tanggal_kirim,
                    'tanggal_terima' => null,
                    'jumlah_kirim' => $produk['jumlah_kirim'],
                    // Penerimaan selalu penuh; form tidak lagi meminta jumlah terima.
                    'jumlah_terima' => $produk['jumlah_kirim'],
                    'satuan' => $stokAwal->satuan_terkecil,
                    'hpp_barang' => $hpp,
                    'barang_idbarang' => $idbarang,
                    'kirim_idunit' => $kirim_idunit,
                    'terima_idunit' => $terima_idunit,
                    'mutasi_idmutasi' => $idMutasi,
                    // Default HPP per unit, tetap bisa diubah selama <= harga jual.
                    'harga_mutasi' => $hargaMutasi,
                    'harga_beli' => $hpp,
                    'harga_jual' => $hargaJual,
                ];

                if (! $this->DetailMutasiModel->insert_DetailMutasiStok($detail)) {
                    throw new \RuntimeException('detail mutasi gagal disimpan');
                }
            }

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'MutasiStok: gagal simpan mutasi: ' . $e->getMessage());

            return ['ok' => false, 'id' => 0, 'no_nota' => '', 'error' => 'Gagal menyimpan mutasi. Silakan coba lagi.'];
        }

        return ['ok' => true, 'id' => $idMutasi, 'no_nota' => $no_nota_mutasi, 'error' => ''];
    }

    public function insert()
    {
        $produkData = (array) $this->request->getPost('produk');
        $kirim_idunit = (int) $this->request->getPost('id_unit1_text');
        $terima_idunit = (int) $this->request->getPost('id_unit2_text');

        $error = $this->validasiInsert($kirim_idunit, $terima_idunit, $produkData);
        if ($error !== null) {
            session()->setFlashdata('gagal', $error);
            return redirect()->back();
        }

        $hasil = $this->simpanMutasi(
            $kirim_idunit,
            $terima_idunit,
            $produkData,
            (string) $this->request->getPost('tanggal_kirim'),
            (int) session('ID_AKUN')
        );

        if (! $hasil['ok']) {
            session()->setFlashdata('gagal', $hasil['error']);
            return redirect()->back();
        }

        session()->setFlashdata('sukses', 'Data Berhasil Di Simpan');
        return redirect()->to(base_url('/mutasi_stok'));
    }

    public function cetak_notamutasi($idmutasi)
    {

        $datadetailmutasi = $this->DetailMutasiModel->getFullDetailMutasiByMutasiId($idmutasi);
        $datalengkapmutasi = $this->MutasiStokModel->getById($idmutasi);
        $tanggal_kirim = $datalengkapmutasi->tanggal_kirim;
        $no_nota_mutasi = $datalengkapmutasi->no_nota_mutasi;


        $dataunitkirim = $this->UnitModel->getById($datalengkapmutasi->kirim_idunit);
        $dataunitterima = $this->UnitModel->getById($datalengkapmutasi->terima_idunit);
        $kirim_namaunit = $dataunitkirim->NAMA_UNIT;
        $terima_namaunit = $dataunitterima->NAMA_UNIT;


        $namainputer = $this->AuthModel->getById($datalengkapmutasi->input_by);
        $namanya = $namainputer->NAMA_AKUN;

        $produkData = [];

        foreach ($datadetailmutasi as $detail) {
            $produkData[] = [
                'nama'   => $detail->nama_barang,
                'jumlah_kirim'  => $detail->jumlah_kirim,
                'jumlah_terima' => $detail->jumlah_terima,
                'harga_beli'    => $detail->harga_beli,
                'harga_mutasi'    => $detail->harga_mutasi ?? 0,
                'satuan'        => $detail->satuan ?? 'pcs',
                'harga_jual' => $detail->harga_jual
            ];
        }

        $notamutasi = array(
            'tanggal' => $tanggal_kirim,
            'pengirim' => $kirim_namaunit,
            'penerima' => $terima_namaunit,
            'data_produk' => $produkData,
            'namainputer' => $namanya,
            'kode_mutasi' => $no_nota_mutasi
        );

        $html = view('cetak/mutasi_stok', $notamutasi);

        $mpdf = new \Mpdf\Mpdf([
            'curlAllowUnsafeSslRequests' => true,
            'curlUserAgent' => 'Mozilla/5.0',
        ]);

        ob_end_clean();
        $mpdf->WriteHTML($html);
        $mpdf->Output('nota_mutasi.pdf', 'I');
        exit;
    }
}
