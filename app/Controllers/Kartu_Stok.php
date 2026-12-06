<?php

namespace App\Controllers;

use Config\Database;
use App\Models\ModelAuth;
use App\Models\ModelBarang;
use App\Models\ModelBarangUnit;
use App\Models\ModelHargaJualUnit;
use App\Models\ModelHppUnit;
use App\Models\ModelKartuStok;
use App\Models\ModelKategori;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use App\Models\ModelUnit;
use App\Services\Finance\FinanceScopeService;

class Kartu_Stok extends BaseController

{

    protected $AuthModel;
    protected $KartuStokModel;
    protected $BarangModel;
    protected $HppUnitModel;
    protected $BarangUnitModel;
    protected $HargaJualUnitModel;
    protected $UnitModel;
    protected $KategoriModel;

    /** @var array|null scope akun login, dihitung sekali per request */
    private $kartuScope = null;

    public function __construct()
    {
        $this->AuthModel = new ModelAuth();
        $this->KartuStokModel = new ModelKartuStok();
        $this->BarangModel = new ModelBarang();
        $this->HppUnitModel = new ModelHppUnit();
        $this->BarangUnitModel = new ModelBarangUnit();
        $this->HargaJualUnitModel = new ModelHargaJualUnit();
        $this->UnitModel = new ModelUnit();
        $this->KategoriModel = new ModelKategori();
    }

    public function index()
    {
        $akun =   $this->AuthModel->getById(session('ID_AKUN'));
        $scope = $this->kartuScope();
        $unitIds = $scope['ids'];
        $unitTerpilihIds = $this->resolveScopeUnitIds($this->request->getGet('unit'));
        $unitAktif = (int) ($unitTerpilihIds[0] ?? 0);
        $summaryUnitIds = $unitAktif > 0 ? [$unitAktif] : $unitTerpilihIds;

        $units = $scope['lintas']
            ? $this->UnitModel->orderBy('idunit', 'ASC')->findAll()
            : ($unitIds !== [] ? $this->UnitModel->whereIn('idunit', $unitIds)->orderBy('idunit', 'ASC')->findAll() : []);

        $data =  array(
            'akun' => $akun,
            'summary' => $this->KartuStokModel->getSummaryKartuStok($summaryUnitIds),
            'body'  => 'stok/kartu_stok',
            'unit' => $units,
            'semua_unit' => $scope['lintas'],
            'unit_terpilih' => $unitAktif ?: '',
            'kategori' => $this->KategoriModel->getKategori(),
            'can_manage_produk_unit' => self::bolehKelolaProdukUnit((int) session('ID_JABATAN')),
        );
        return view('template', $data);
    }

    /**
     * Ringkasan scope akun login. FinanceScopeService memberi role 0 (Finance)
     * untuk akun yang tidak ditemukan; akun yatim sengaja dikunci ke unit sesi
     * supaya tidak mewarisi akses lintas unit.
     */
    private function kartuScope(): array
    {
        if ($this->kartuScope === null) {
            $service = new FinanceScopeService();
            $info = $service->scopeInfo();

            $lintas = $info['me'] !== null
                && in_array((int) $info['myRole'], FinanceScopeService::inputRoles(), true);

            if ($info['me'] === null) {
                $unit = (int) session('ID_UNIT');
                $ids = $unit > 0 ? [$unit] : [-1];
            } elseif ($lintas || (int) $info['myRole'] === 40) {
                $ids = $service->allowedUnitIds();
            } else {
                // financeViewRoles sengaja kosong, sehingga FinanceScopeService
                // mengarahkan semua role non-lintas ke cabang `spv_units`. Untuk
                // Kartu Stok, mapping itu hanya berlaku untuk SPV (40).
                $unit = (int) ($info['myUnit'] ?? 0);
                $ids = $unit > 0 ? [$unit] : [-1];
            }

            // Sentinel -1 mencegah scope kosong terbaca sebagai "tanpa filter".
            if ($ids === [] && !$lintas) {
                $ids = [-1];
            }

            $this->kartuScope = ['lintas' => $lintas, 'ids' => $ids];
        }

        return $this->kartuScope;
    }

    /** @return int[] */
    protected function scopeUnitIds(): array
    {
        return $this->kartuScope()['ids'];
    }

    protected function isLintasUnit(): bool
    {
        return $this->kartuScope()['lintas'];
    }

    /**
     * Unit dari request yang sah dipakai apa adanya. Unit kosong/tidak sah
     * jatuh ke seluruh scope akun (atau tanpa filter untuk role lintas).
     *
     * @param mixed $requestUnit
     * @return int[]
     */
    protected function resolveScopeUnitIds($requestUnit): array
    {
        $ids = $this->scopeUnitIds();
        $requested = (int) $requestUnit;

        if ($requested > 0 && in_array($requested, $ids, true)) {
            return [$requested];
        }

        return $this->isLintasUnit() ? [] : $ids;
    }

    /**
     * Role yang boleh mengelola HPP dan status produk per unit: Finance (0),
     * Admin root (1), Manager (34), ADMIN/KASIR (35 & 47), dan Kepala Toko (41).
     */
    public static function bolehKelolaProdukUnit(int $idJabatan): bool
    {
        return in_array($idJabatan, [0, 1, 34, 35, 41, 47], true);
    }

    /**
     * Koreksi HPP satu produk pada satu unit.
     *
     * Unit diambil dari baris Kartu Stok yang dipilih, bukan dari master, dan
     * hanya baris itu yang berubah. Nilai disimpan sebagai sumber `manual`
     * supaya sync stok awal berikutnya tidak menimpanya.
     */
    public function updateHpp()
    {
        if (!self::bolehKelolaProdukUnit((int) session('ID_JABATAN'))) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'error',
                'message' => 'Role Anda tidak dapat mengubah HPP.',
            ]);
        }

        $idbarang = (int) $this->request->getPost('idbarang');
        $idunit   = (int) $this->request->getPost('id_unit');

        if (! in_array($idunit, $this->scopeUnitIds(), true)) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'error',
                'message' => 'Unit di luar scope akun Anda.',
            ]);
        }

        $hpp = (float) $this->rupiah($this->request->getPost('hpp'));

        if ($idbarang <= 0 || $idunit <= 0 || $hpp <= 0 || $hpp > 9999999999999) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'  => 'error',
                'message' => 'HPP tidak valid.',
            ]);
        }

        if (!$this->KartuStokModel->existsPair($idbarang, $idunit)) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'  => 'error',
                'message' => 'Produk/unit tidak ditemukan.',
            ]);
        }

        $this->HppUnitModel->setManual($idbarang, $idunit, $hpp, (int) session('ID_AKUN'));

        return $this->response->setJSON([
            'status' => 'success',
            'hpp'    => $hpp,
            'csrf'   => csrf_hash(),
        ]);
    }

    /**
     * Ubah harga jual untuk satu produk+unit. Harga yang sama dengan master
     * menghapus override supaya produk kembali mengikuti `barang.harga`.
     * Transaksi lama tetap memakai snapshot harga di detailnya.
     */
    public function updateHargaJual()
    {
        if (!self::bolehKelolaProdukUnit((int) session('ID_JABATAN'))) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'error',
                'message' => 'Role Anda tidak dapat mengubah harga jual.',
            ]);
        }

        $idbarang = (int) $this->request->getPost('idbarang');
        $idunit   = (int) $this->request->getPost('id_unit');

        if (! in_array($idunit, $this->scopeUnitIds(), true)) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'error',
                'message' => 'Unit di luar scope akun Anda.',
            ]);
        }

        $harga = $this->rupiah($this->request->getPost('harga'));

        if ($idbarang <= 0 || $idunit <= 0 || $harga <= 0 || $harga > 9999999999999) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'  => 'error',
                'message' => 'Harga jual tidak valid.',
            ]);
        }

        $barang = $this->BarangModel->find($idbarang);
        if ($barang === null) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'  => 'error',
                'message' => 'Produk tidak ditemukan.',
            ]);
        }

        if (!$this->KartuStokModel->existsPair($idbarang, $idunit)) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'  => 'error',
                'message' => 'Produk tidak ada di unit tersebut.',
            ]);
        }

        if ($harga === (int) $barang->harga) {
            $this->HargaJualUnitModel->clear($idbarang, $idunit);
        } elseif (!$this->HargaJualUnitModel->setHarga($idbarang, $idunit, (float) $harga, (int) session('ID_AKUN'))) {
            return $this->response->setStatusCode(500)->setJSON([
                'status'  => 'error',
                'message' => 'Harga jual gagal disimpan.',
            ]);
        }

        return $this->response->setJSON([
            'status'          => 'success',
            'harga'           => $this->HargaJualUnitModel->resolve($idbarang, $idunit),
            'harga_jual_unit' => $this->HargaJualUnitModel->hargaJualUnit($idbarang, $idunit),
            'csrf'            => csrf_hash(),
        ]);
    }

    /**
     * Aktif/nonaktif produk pada satu unit.
     *
     * Nonaktif ditolak bila unit masih punya stok (termasuk stok negatif),
     * karena produk yang tersembunyi dari stok opname tidak akan pernah
     * dikoreksi. Aktivasi selalu boleh.
     */
    public function updateStatus()
    {
        if (!self::bolehKelolaProdukUnit((int) session('ID_JABATAN'))) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'error',
                'message' => 'Role Anda tidak dapat mengubah status produk unit.',
            ]);
        }

        $idbarang = (int) $this->request->getPost('idbarang');
        $idunit   = (int) $this->request->getPost('id_unit');

        if (! in_array($idunit, $this->scopeUnitIds(), true)) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'error',
                'message' => 'Unit di luar scope akun Anda.',
            ]);
        }

        $aktif = (int) $this->request->getPost('aktif') === 1;

        if ($idbarang <= 0 || $idunit <= 0) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'  => 'error',
                'message' => 'Produk/unit tidak valid.',
            ]);
        }

        $row = $this->KartuStokModel->getPair($idbarang, $idunit);
        if ($row === null) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'  => 'error',
                'message' => 'Produk/unit tidak ditemukan.',
            ]);
        }

        $stok = (float) ($row->stok_akhir ?? 0);
        if (!$aktif && $stok != 0.0) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'  => 'error',
                'message' => 'Produk masih punya stok ' . rtrim(rtrim(number_format($stok, 2, ',', '.'), '0'), ',')
                    . ' di unit ini.',
            ]);
        }

        $this->BarangUnitModel->setAktif($idbarang, $idunit, $aktif, (int) session('ID_AKUN'));

        return $this->response->setJSON([
            'status' => 'success',
            'aktif'  => $aktif ? 1 : 0,
            'csrf'   => csrf_hash(),
        ]);
    }

    /**
     * Server-side processing DataTables Kartu Stok.
     */
    public function dt()
    {
        $draw    = (int)$this->request->getGet('draw');
        $start   = (int)$this->request->getGet('start');
        $length  = (int)$this->request->getGet('length');

        $searchParam = $this->request->getGet('search');
        $search = '';
        if (is_array($searchParam)) {
            $search = trim((string)($searchParam['value'] ?? ''));
        } else {
            $search = trim((string)$searchParam);
        }

        $orderCol = $this->request->getGet('order') ? $this->request->getGet('order')[0]['column'] : 0;
        $orderDir = $this->request->getGet('order') ? $this->request->getGet('order')[0]['dir'] : 'asc';

        $columnMap = [
            0 => 'stok_barang.kode_barang',
            1 => 'stok_barang.nama_barang',
            2 => 'stok_barang.nama_unit',
            3 => 'kategori.nama_kategori',
            4 => 'barang.status_ppn',
            5 => 'stok_barang.stok_akhir',
        ];
        $orderCol = $columnMap[$orderCol] ?? 'stok_barang.kode_barang';
        $orderDir = strtolower($orderDir) === 'desc' ? 'DESC' : 'ASC';

        $unit = trim((string)$this->request->getGet('unit'));
        $ppn  = trim((string)$this->request->getGet('status_ppn'));
        $kategori = trim((string)$this->request->getGet('kategori'));
        $stok = trim((string)$this->request->getGet('stok'));
        if (!in_array($stok, ['minus', 'nol', 'non_positif', 'positif'], true)) {
            $stok = '';
        }

        $unitIds = $this->resolveScopeUnitIds($unit);
        $summary = $this->KartuStokModel->getSummaryKartuStok($unitIds, $search, '', $ppn, $kategori, $stok);
        $totalRecords = $this->KartuStokModel->countKartuStokAll($this->isLintasUnit() ? [] : $this->scopeUnitIds());
        $filteredRecords = $this->KartuStokModel->countKartuStokDT($search, '', $ppn, $kategori, $stok, $unitIds);
        $rows = $this->KartuStokModel->getKartuStokDT($length, $start, $search, $orderCol, $orderDir, '', $ppn, $kategori, $stok, $unitIds);

        $data = [];
        foreach ($rows as $row) {
            $data[] = [
                'idbarang'            => (int)$row->idbarang,
                'id_unit'             => (int)$row->id_unit,
                'aktif'               => (int)($row->aktif_unit ?? 1),
                'kode_barang'         => $row->kode_barang,
                'nama_barang'         => $row->nama_barang,
                'imei'                => $row->imei,
                'nama_unit'           => $row->nama_unit,
                'nama_kategori'       => $row->nama_kategori ?? '-',
                'nama_supplier'       => $row->nama_supplier ?? '-',
                'jenis_hp'            => $row->jenis_hp,
                'warna'               => $row->warna,
                'harga'               => (float)$row->harga,
                'harga_jual_unit'     => $row->harga_jual_unit === null ? null : (float)$row->harga_jual_unit,
                'harga_master'        => (float)$row->harga_master,
                'harga_beli'          => (float)$row->harga_beli,
                'status_ppn'          => (int)$row->status_ppn,
                'stok_awal'           => (float)$row->stok_awal,
                'stok_akhir'          => (float)$row->stok_akhir,
                'total_pembelian'     => (float)$row->total_pembelian,
                'total_penjualan'     => (float)$row->total_penjualan,
                'total_retur_pelanggan' => (float)$row->total_retur_pelanggan,
                'total_retur_supplier'  => (float)$row->total_retur_supplier,
                'total_mutasi_masuk'  => (float)$row->total_mutasi_masuk,
                'total_mutasi_keluar' => (float)$row->total_mutasi_keluar,
            ];
        }

        return $this->response->setJSON([
            'draw'            => $draw,
            'recordsTotal'    => $totalRecords,
            'recordsFiltered' => $filteredRecords,
            'summary'         => [
                'total_barang' => (int) $summary->total_barang,
                'total_unit'   => (int) $summary->total_unit,
                'total_stok'   => (float) $summary->total_stok,
                'nilai_stok'   => (float) $summary->nilai_stok,
            ],
            'data'            => $data,
        ]);
    }

    /**
     * Nominal dari input modal ("Rp 175.000") menjadi angka. Tanda minus
     * dipertahankan supaya nilai negatif tetap ditolak validasi.
     */
    private function rupiah($nilai): int
    {
        return (int) str_replace(['Rp', '.', ' ', ','], '', (string) $nilai);
    }

    public function export()
    {
        // $tanggalAwal = $this->request->getPost('tanggal_awal');
        // $tanggalAkhir = $this->request->getPost('tanggal_akhir');
        $unit = $this->request->getPost('unit');
        $statusPpn = $this->request->getPost('status_ppn');
        $kategori = $this->request->getPost('kategori');
        $stokAkhir = $this->request->getPost('stok_akhir');

        // if (empty($tanggalAwal)) {
        //     $tanggalAwal = $this->KartuStokModel->getMinTanggalStok();
        // }

        // if (empty($tanggalAkhir)) {
        //     $tanggalAkhir = date('Y-m-d');
        // }

        $unitIds = $this->resolveScopeUnitIds($unit);
        $stok = $this->KartuStokModel->exportfilter('', $statusPpn, $kategori, $stokAkhir, $unitIds);
        // $stok = $this->KartuStokModel->exportfilter($tanggalAwal, $tanggalAkhir, $unit, $statusPpn);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // Header titles
        $headers = [
            'Kode Barang',
            'Nama Barang',
            'Imei',
            'Status PPN',
            'Unit',
            'Total Pembelian',
            'Total Penjualan',
            'Total Retur Pelanggan',
            'Total Retur Supplier',
            'Stok Akhir'
        ];

        $col = 'A';
        foreach ($headers as $header) {
            $sheet->setCellValue($col . '1', $header);
            $col++;
        }

        // Header styling
        $sheet->getStyle('A1:L1')->getFont()->setBold(true);
        $sheet->getStyle('A1:L1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('A1:L1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFDCE6F1');

        // Data rows
        $row = 2;
        foreach ($stok as $item) {
            $sheet->setCellValue('A' . $row, $item->kode_barang);
            $sheet->setCellValue('B' . $row, $item->nama_barang);

            // Jika imei kosong → tampilkan "Tidak ada IMEI"
            $imeiText = !empty($item->imei) ? $item->imei : 'Tidak ada IMEI';
            $sheet->setCellValue('C' . $row, $imeiText);

            $sheet->setCellValue('D' . $row, ((int)$item->status_ppn === 1) ? 'PPN' : 'NON PPN');
            $sheet->setCellValue('E' . $row, $item->nama_unit);
            
            
            $sheet->setCellValue('H' . $row, $item->total_pembelian);
            $sheet->setCellValue('I' . $row, $item->total_penjualan);
            $sheet->setCellValue('J' . $row, $item->total_retur_pelanggan);
            $sheet->setCellValue('K' . $row, $item->total_retur_supplier);
            $sheet->setCellValue('L' . $row, $item->stok_akhir);
            $row++;
        }

        // Auto width
        foreach (range('A', 'L') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Borders
        $sheet->getStyle('A1:L' . ($row - 1))
            ->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN);

        // Freeze header
        $sheet->freezePane('A2');

        // File name
        $unitLabel = count($unitIds) === 1 ? (string) $unitIds[0] : ($this->isLintasUnit() ? 'all_unit' : 'scope');
        $ppnLabel = $statusPpn ?: 'all_ppn';
        // $tglAwalFormatted = date('Ymd', strtotime($tanggalAwal));
        // $tglAkhirFormatted = date('Ymd', strtotime($tanggalAkhir));
        $filename = 'kartu_stok_' . $unitLabel . '_' . $ppnLabel . '.xlsx';
        // $filename = 'kartu_stok_' . $unitLabel . '_' . $ppnLabel . '_' . $tglAwalFormatted . '-' . $tglAkhirFormatted . '.xlsx';

        // Output
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }
}