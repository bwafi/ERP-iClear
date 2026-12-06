<?php

namespace App\Models;

use CodeIgniter\Model;

class ModelKartuStok extends Model
{
    protected $table = 'stok_barang';
    protected $primaryKey = 'idbarang';
    protected $returnType = 'object';
    protected $allowedFields = [
        'idbarang',
        'idretur_pelanggan',
        'kode_barang',
        'id_unit',
        'nama_unit',
        'stok_dasar',
        'sumber_stok_dasar',
        'tanggal_stok_dasar',
        'total_pembelian',
        'total_penjualan',
        'total_retur_pelanggan',
        'total_retur_suplier',
        'stok_akhir'
    ];

    public function getKartuStok()
    {
        return $this->findAll();
    }

    /**
     * Builder dasar Kartu Stok (stok_barang + barang + kategori), hanya data aktif.
     */
    private function kartuStokBuilder()
    {
        return $this->db->table('stok_barang')
            ->select('
                stok_barang.idbarang AS idbarang,
                stok_barang.id_unit,
                stok_barang.kode_barang,
                stok_barang.nama_barang,
                stok_barang.imei,
                stok_barang.nama_unit,
                COALESCE(hju.harga_jual, stok_barang.harga) AS harga,
                hju.harga_jual AS harga_jual_unit,
                stok_barang.harga AS harga_master,
                stok_barang.stok_awal,
                stok_barang.stok_akhir,
                stok_barang.total_pembelian,
                stok_barang.total_penjualan,
                stok_barang.total_retur_pelanggan,
                stok_barang.total_retur_supplier,
                stok_barang.total_mutasi_masuk,
                stok_barang.total_mutasi_keluar,
                stok_barang.aktif_unit,
                COALESCE(hpp_unit.hpp, hpp_barang.hpp, barang.harga_beli) AS harga_beli,
                barang.jenis_hp,
                barang.warna,
                barang.status_ppn,
                kategori.nama_kategori,
                COALESCE(
                    (SELECT s.nama_suplier
                     FROM detail_pembelian dp
                     JOIN pembelian p ON p.idpembelian = dp.pembelian_idpembelian
                     JOIN suplier s ON s.id_suplier = p.suplier_id_suplier
                     WHERE dp.barang_idbarang = stok_barang.idbarang
                       AND dp.unit_idunit = stok_barang.id_unit
                     ORDER BY dp.tanggal DESC
                     LIMIT 1),
                    (SELECT s2.nama_suplier
                     FROM stok_awal sa
                     JOIN suplier s2 ON s2.id_suplier = sa.suplier_id_suplier
                     WHERE sa.barang_idbarang = stok_barang.idbarang
                       AND sa.unit_idunit = stok_barang.id_unit
                     ORDER BY sa.tanggal DESC, sa.idstok_awal DESC
                     LIMIT 1)
                ) AS nama_supplier
            ')
            ->join('barang', 'barang.kode_barang = stok_barang.kode_barang', 'left')
            ->join('hpp_unit', 'hpp_unit.barang_idbarang = stok_barang.idbarang AND hpp_unit.unit_idunit = stok_barang.id_unit', 'left')
            ->join('hpp_barang', 'hpp_barang.idbarang = stok_barang.idbarang', 'left')
            ->join('harga_jual_unit hju', 'hju.barang_idbarang = stok_barang.idbarang AND hju.unit_idunit = stok_barang.id_unit', 'left')
            ->join('kategori', 'kategori.id = barang.idkategori', 'left')
            ->where('barang.deleted', '0')
            ->where('kategori.delete', '0');
    }

    private function applyKartuStokFilters($builder, $search = '', $unit = '', $ppn = '', $kategori = '', $stok = '', array $unitIds = [])
    {
        if ($search !== '') {
            $builder->groupStart()
                ->like('stok_barang.kode_barang', $search)
                ->orLike('stok_barang.nama_barang', $search)
                ->orLike('stok_barang.imei', $search)
                ->orLike('stok_barang.nama_unit', $search)
                ->orLike('kategori.nama_kategori', $search)
                ->groupEnd();
        }

        if ($unit !== '') {
            $builder->where('stok_barang.id_unit', $unit);
        }

        if ($unitIds !== []) {
            $builder->whereIn('stok_barang.id_unit', $unitIds);
        }

        if ($ppn === 'PPN') {
            $builder->where('barang.status_ppn', '1');
        } elseif ($ppn === 'Non PPN') {
            $builder->where('barang.status_ppn', '0');
        }

        if ($kategori !== '' && ctype_digit((string) $kategori)) {
            $builder->where('barang.idkategori', (int) $kategori);
        }

        switch ($stok) {
            case 'minus':
                $builder->where('stok_barang.stok_akhir <', 0);
                break;
            case 'nol':
                $builder->where('stok_barang.stok_akhir', 0);
                break;
            case 'non_positif':
                $builder->where('stok_barang.stok_akhir <=', 0);
                break;
            case 'positif':
                $builder->where('stok_barang.stok_akhir >', 0);
                break;
        }

        return $builder;
    }

    /**
     * Server-side processing DataTables Kartu Stok.
     */
    public function getKartuStokDT($limit, $offset, $search = '', $orderCol = 'stok_barang.kode_barang', $orderDir = 'ASC', $unit = '', $ppn = '', $kategori = '', $stok = '', array $unitIds = [])
    {
        $allowedOrder = [
            'stok_barang.kode_barang',
            'stok_barang.nama_barang',
            'stok_barang.nama_unit',
            'kategori.nama_kategori',
            'barang.status_ppn',
            'stok_barang.stok_akhir',
        ];
        if (!in_array($orderCol, $allowedOrder, true)) {
            $orderCol = 'stok_barang.kode_barang';
        }
        $orderDir = strtolower($orderDir) === 'desc' ? 'DESC' : 'ASC';

        $builder = $this->applyKartuStokFilters($this->kartuStokBuilder(), $search, $unit, $ppn, $kategori, $stok, $unitIds);

        return $builder->orderBy($orderCol, $orderDir)
            ->limit($limit, $offset)
            ->get()
            ->getResult();
    }

    /**
     * Total keseluruhan (tanpa filter tambahan, hanya data aktif).
     */
    public function countKartuStokAll(array $unitIds = [])
    {
        $builder = $this->kartuStokBuilder();
        if ($unitIds !== []) {
            $builder->whereIn('stok_barang.id_unit', $unitIds);
        }

        return $builder->countAllResults(false);
    }

    /**
     * Total data setelah filter search/unit/ppn/kategori/stok akhir.
     */
    public function countKartuStokDT($search = '', $unit = '', $ppn = '', $kategori = '', $stok = '', array $unitIds = [])
    {
        return $this->applyKartuStokFilters($this->kartuStokBuilder(), $search, $unit, $ppn, $kategori, $stok, $unitIds)->countAllResults(false);
    }

    /**
     * Ringkasan untuk kartu statistik halaman, mengikuti filter yang sama
     * dengan daftar tabel (pencarian, unit, PPN, kategori, kondisi stok).
     */
    public function getSummaryKartuStok(
        array $unitIds = [],
        string $search = '',
        string $unit = '',
        string $ppn = '',
        string $kategori = '',
        string $stok = ''
    ) {
        $builder = $this->db->table('stok_barang')
            ->select('
                COUNT(*) AS total_barang,
                COUNT(DISTINCT stok_barang.id_unit) AS total_unit,
                COALESCE(SUM(stok_barang.stok_akhir), 0) AS total_stok,
                COALESCE(SUM(stok_barang.stok_akhir * COALESCE(hpp_unit.hpp, hpp_barang.hpp, barang.harga_beli)), 0) AS nilai_stok
            ')
            ->join('barang', 'barang.kode_barang = stok_barang.kode_barang', 'left')
            ->join('hpp_unit', 'hpp_unit.barang_idbarang = stok_barang.idbarang AND hpp_unit.unit_idunit = stok_barang.id_unit', 'left')
            ->join('hpp_barang', 'hpp_barang.idbarang = stok_barang.idbarang', 'left')
            ->join('kategori', 'kategori.id = barang.idkategori', 'left')
            ->where('barang.deleted', '0')
            ->where('kategori.delete', '0');

        $this->applyKartuStokFilters($builder, $search, $unit, $ppn, $kategori, $stok, $unitIds);

        return $builder->get()->getRow();
    }



    /**
     * Pastikan produk+unit benar-benar ada sebelum HPP ditulis.
     */
    public function existsPair(int $idbarang, int $idunit): bool
    {
        return $this->db->table('stok_barang')
            ->where(['idbarang' => $idbarang, 'id_unit' => $idunit])
            ->countAllResults() > 0;
    }

    /**
     * Satu baris produk+unit untuk validasi status (stok dan status aktif).
     */
    public function getPair(int $idbarang, int $idunit)
    {
        return $this->db->table('stok_barang')
            ->select('idbarang, id_unit, stok_akhir, aktif_unit')
            ->where(['idbarang' => $idbarang, 'id_unit' => $idunit])
            ->get()
            ->getRow();
    }

    public function insert_getKartuStok($data)
    {
        return $this->insert($data);
    }

    public function getById($id)
    {
        return $this->where(['idbarang' => $id])->first();
    }


    public function getKartuStokWithKategori()
    {
        return $this->select('stok_barang.*, barang.status_ppn, kategori.nama_kategori')
            ->join('barang', 'barang.kode_barang = stok_barang.kode_barang', 'left')
            ->join('kategori', 'kategori.id = barang.idkategori', 'left')
            ->where('barang.deleted', '0')
            ->where('kategori.delete', '0')
            ->findAll();
    }

    public function getKartuStokTerlaris()
    {
        return $this->select('stok_barang.*, barang.status_ppn, kategori.nama_kategori')
            ->join('barang', 'barang.kode_barang = stok_barang.kode_barang', 'left')
            ->join('kategori', 'kategori.id = barang.idkategori', 'left')
            ->where('barang.deleted', '0')
            ->where('kategori.delete', '0')
            ->orderBy('stok_barang.total_penjualan', 'DESC')
            ->limit(10)
            ->findAll();
    }



    // public function exportfilter($tanggalAwal = null, $tanggalAkhir = null, $namaUnit = null, $statusPpn = null)
    // {
    //     $builder = $this->select('stok_barang.*, barang.imei ,barang.status_ppn, kategori.nama_kategori')
    //         ->join('barang', 'barang.kode_barang = stok_barang.kode_barang', 'left')
    //         ->join('kategori', 'kategori.id = barang.idkategori', 'left')
    //         ->where('barang.deleted', '0')
    //         ->where('kategori.delete', '0');

    //     // Filter tanggal stok_dasar
    //     if (!empty($tanggalAwal)) {
    //         $tanggalAwal = date('Y-m-d', strtotime($tanggalAwal));
    //         $builder->where('tanggal_stok_dasar >=', $tanggalAwal);
    //     }

    //     if (!empty($tanggalAkhir)) {
    //         $tanggalAkhir = date('Y-m-d', strtotime($tanggalAkhir));
    //         $builder->where('tanggal_stok_dasar <=', $tanggalAkhir);
    //     }

    //     // Filter nama_unit
    //     if (!empty($namaUnit)) {
    //         $builder->where('stok_barang.id_unit', $namaUnit);
    //     }

    //     // Filter status_ppn
    //     if ($statusPpn === 'PPN') {
    //         $builder->where('barang.status_ppn', '1');
    //     } elseif ($statusPpn === 'Non PPN') {
    //         $builder->where('barang.status_ppn', '0');
    //     }

    //     return $builder->get()->getResult();
    // }

    public function exportfilter($namaUnit = null, $statusPpn = null, $kategori = null, $stok = null, array $unitIds = [])
{
    $builder = $this->select('stok_barang.*, barang.imei, barang.status_ppn, kategori.nama_kategori')
        ->join('barang', 'barang.kode_barang = stok_barang.kode_barang', 'left')
        ->join('kategori', 'kategori.id = barang.idkategori', 'left')
        ->where('barang.deleted', '0')
        ->where('kategori.delete', '0');

    // Filter nama_unit
    if (!empty($namaUnit)) {
        $builder->where('stok_barang.id_unit', $namaUnit);
    }

    if ($unitIds !== []) {
        $builder->whereIn('stok_barang.id_unit', $unitIds);
    }

    // Filter status_ppn
    if ($statusPpn === 'PPN') {
        $builder->where('barang.status_ppn', '1');
    } elseif ($statusPpn === 'Non PPN') {
        $builder->where('barang.status_ppn', '0');
    }

    // Filter kategori (id kategori)
    if (!empty($kategori) && ctype_digit((string) $kategori)) {
        $builder->where('barang.idkategori', (int) $kategori);
    }

    // Filter stok akhir
    switch ($stok) {
        case 'minus':
            $builder->where('stok_barang.stok_akhir <', 0);
            break;
        case 'nol':
            $builder->where('stok_barang.stok_akhir', 0);
            break;
        case 'non_positif':
            $builder->where('stok_barang.stok_akhir <=', 0);
            break;
        case 'positif':
            $builder->where('stok_barang.stok_akhir >', 0);
            break;
    }

    return $builder->get()->getResult();
}


    public function getMinTanggalStok()
    {
        return $this->db->table('stok_barang')
            ->selectMin('tanggal_stok_dasar')
            ->get()
            ->getRow()
            ->tanggal_stok_dasar;
    }
}