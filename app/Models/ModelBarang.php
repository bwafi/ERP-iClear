<?php

namespace App\Models;

use CodeIgniter\Model;

class ModelBarang extends Model
{
    protected $table = 'barang';
    protected $primaryKey = 'idbarang';
    protected $returnType = 'object';
    protected $allowedFields = ['kode_barang', 'nama_barang', 'harga', 'harga_beli', 'input', 'idkategori', 'id_sub_kategori', 'imei', 'stok_minimum', 'jenis_hp', 'internal', 'warna', 'status', 'status_barang', 'deleted', 'status_ppn', 'nama_barang_id', 'jenis_barang'];

    public function getBarang()
    {
        return $this->select('barang.*, kategori.nama_kategori, sub_kategori.nama_sub_kategori')
            ->join('kategori', 'kategori.id = barang.idkategori')
            ->join('sub_kategori', 'sub_kategori.id = barang.id_sub_kategori', 'left')
            ->where('barang.deleted', '0')
            ->where('barang.jenis_barang', 'produk')
            ->where('kategori.delete', '0')
            ->where('barang.idkategori !=', 1)
            ->findAll();
    }

    public function semuaBarang()
    {
        return $this
            ->where('barang.deleted', 0)
            ->findAll();
    }

    /**
     * Daftar produk beserta stok & harga jual untuk satu unit.
     *
     * $idUnit diisi bila pemanggil menyediakan pilihan unit (mis. /pembelian
     * untuk Finance/Root/Manager). Tanpa argumen, perilakunya tetap memakai
     * unit sesi seperti sebelumnya.
     *
     * $termasukNonaktif dipakai /pembelian: produk nonaktif tetap tampil
     * (dengan `aktif_unit = 0`) supaya bisa dibeli lagi, dan pembelian yang
     * tersimpan akan mengaktifkannya kembali di unit itu. Pemanggil lain
     * memakai default agar produk nonaktif tetap tersaring.
     */
    public function getAllBarang(?int $idUnit = null, bool $termasukNonaktif = false)
    {
        $id_unit = $idUnit ?? session('ID_UNIT');
        $builder = $this->select('barang.*, kategori.nama_kategori, stok_barang.stok_akhir, stok_barang.aktif_unit, COALESCE(hju.harga_jual, barang.harga) AS harga_jual')
            ->join('kategori', 'kategori.id = barang.idkategori')
            ->join('stok_barang', 'stok_barang.idbarang = barang.idbarang AND stok_barang.id_unit = ' . (int)$id_unit, 'left')
            ->join('harga_jual_unit hju', 'hju.barang_idbarang = barang.idbarang AND hju.unit_idunit = ' . (int)$id_unit, 'left')
            ->where('barang.deleted', 0)
            ->where('barang.jenis_barang', 'produk')
            ->where('kategori.delete', 0);

        if (! $termasukNonaktif) {
            $builder->where('(stok_barang.aktif_unit IS NULL OR stok_barang.aktif_unit = 1)', null, false);
        }

        return $builder->findAll();
    }

    /**
     * Stok akhir semua barang per unit: [id_unit => [idbarang => stok]].
     *
     * Dipakai halaman mutasi untuk menampilkan stok unit pengirim yang
     * sedang dipilih, bukan hanya unit user yang login.
     */
    public function getStokPerUnit(?int $idUnit = null): array
    {
        $builder = $this->db->table('stok_barang')
            ->select('idbarang, id_unit, stok_akhir');
        if ($idUnit !== null) {
            $builder->where('id_unit', $idUnit);
        }

        $rows = $builder->get()->getResult();

        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r->id_unit][(int) $r->idbarang] = (float) $r->stok_akhir;
        }

        return $map;
    }

    /**
     * HPP dan harga jual efektif per unit:
     * [id_unit => [idbarang => ['hpp' => float, 'harga_jual' => float]]].
     *
     * Dipakai halaman mutasi untuk menyegarkan harga baris yang sudah dipilih
     * saat unit pengirim diganti. Resolver-nya sama dengan picker: hpp_unit
     * -> hpp_barang -> barang.harga_beli, dan harga_jual_unit -> barang.harga.
     */
    public function getHargaPerUnit(?int $idUnit = null): array
    {
        $sql = "SELECT sb.idbarang, sb.id_unit,
                       COALESCE(hu.hpp, hb.hpp, sb.harga_beli, 0) AS hpp,
                       COALESCE(hju.harga_jual, sb.harga, 0) AS harga_jual
                FROM stok_barang sb
                LEFT JOIN hpp_unit hu ON hu.barang_idbarang = sb.idbarang AND hu.unit_idunit = sb.id_unit
                LEFT JOIN hpp_barang hb ON hb.idbarang = sb.idbarang
                LEFT JOIN harga_jual_unit hju ON hju.barang_idbarang = sb.idbarang AND hju.unit_idunit = sb.id_unit";
        $params = [];
        if ($idUnit !== null) {
            $sql .= ' WHERE sb.id_unit = ?';
            $params[] = $idUnit;
        }

        $rows = $this->db->query($sql, $params)->getResult();

        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r->id_unit][(int) $r->idbarang] = [
                'hpp'        => (float) $r->hpp,
                'harga_jual' => (float) $r->harga_jual,
            ];
        }

        return $map;
    }

    /**
     * Suplier terakhir per barang per unit: [id_unit => [idbarang => nama]].
     *
     * Barang tidak menyimpan suplier; sumbernya baris stok awal terbaru.
     * Satu query agregat, bukan satu query per baris produk.
     */
    public function getSuplierPerUnit(?int $idUnit = null): array
    {
        $sql = "SELECT sa.unit_idunit, sa.barang_idbarang, s.nama_suplier
             FROM stok_awal sa
             JOIN (
                 SELECT unit_idunit, barang_idbarang, MAX(idstok_awal) AS idstok_awal
                 FROM stok_awal
                 WHERE suplier_id_suplier IS NOT NULL AND suplier_id_suplier <> ''
                 GROUP BY unit_idunit, barang_idbarang
             ) terakhir ON terakhir.idstok_awal = sa.idstok_awal
             LEFT JOIN suplier s ON s.id_suplier = sa.suplier_id_suplier";
        $params = [];
        if ($idUnit !== null) {
            $sql .= ' WHERE sa.unit_idunit = ?';
            $params[] = $idUnit;
        }

        $rows = $this->db->query($sql, $params)->getResult();

        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r->unit_idunit][(int) $r->barang_idbarang] = (string) ($r->nama_suplier ?? '');
        }

        return $map;
    }

    /**
     * Data picker produk server-side untuk /mutasi_stok.
     *
     * Stok diambil dari stok_barang unit pengirim, suplier dari stok_awal
     * terbaru unit yang sama. Filter stok > 0 dilakukan di SQL supaya produk
     * tanpa stok tidak pernah dikirim ke browser.
     *
     * @return object[]
     */
    public function getProdukPicker(int $idUnit, string $search, string $orderBy, string $dir, int $limit, int $offset): array
    {
        [$from, $params] = $this->pickerFrom($idUnit, $search);

        $sortMap = [
            'nama'       => 'sb.nama_barang',
            'stok'       => 'sb.stok_akhir',
            'suplier'    => 's.nama_suplier',
            'harga_beli' => 'harga_beli',
        ];
        $orderBy = $sortMap[$orderBy] ?? 'sb.nama_barang';
        $dir     = strtoupper($dir) === 'DESC' ? 'DESC' : 'ASC';
        $limit   = max(1, min($limit, 100));
        $offset  = max(0, $offset);

        $sql = "SELECT sb.idbarang, sb.kode_barang, sb.nama_barang, sb.imei,
                       COALESCE(hu.hpp, hb.hpp, sb.harga_beli, 0) AS harga_beli,
                       COALESCE(hju.harga_jual, sb.harga, 0) AS harga,
                       k.nama_kategori, sb.stok_akhir, s.nama_suplier
                {$from}
                ORDER BY {$orderBy} {$dir}, sb.idbarang ASC
                LIMIT {$limit} OFFSET {$offset}";

        return $this->db->query($sql, $params)->getResult();
    }

    public function countProdukPicker(int $idUnit, string $search): int
    {
        [$from, $params] = $this->pickerFrom($idUnit, $search);

        $row = $this->db->query("SELECT COUNT(*) AS total {$from}", $params)->getRow();

        return (int) ($row->total ?? 0);
    }

    /**
     * @return array{0: string, 1: array}
     */
    private function pickerFrom(int $idUnit, string $search): array
    {
        $from = "FROM stok_barang sb
            JOIN kategori k ON k.id = sb.idkategori
            LEFT JOIN (
                SELECT sa.barang_idbarang, MAX(sa.idstok_awal) AS idstok_awal
                FROM stok_awal sa
                WHERE sa.unit_idunit = ?
                  AND sa.suplier_id_suplier IS NOT NULL
                  AND sa.suplier_id_suplier <> ''
                GROUP BY sa.barang_idbarang
            ) t ON t.barang_idbarang = sb.idbarang
            LEFT JOIN stok_awal sa2 ON sa2.idstok_awal = t.idstok_awal
            LEFT JOIN suplier s ON s.id_suplier = sa2.suplier_id_suplier
            LEFT JOIN hpp_unit hu ON hu.barang_idbarang = sb.idbarang AND hu.unit_idunit = sb.id_unit
            LEFT JOIN hpp_barang hb ON hb.idbarang = sb.idbarang
            LEFT JOIN harga_jual_unit hju ON hju.barang_idbarang = sb.idbarang AND hju.unit_idunit = sb.id_unit
            WHERE sb.id_unit = ?
              AND sb.stok_akhir > 0
              AND sb.aktif_unit = 1
              AND sb.deleted = '0'
              AND k.`delete` = '0'";
        $params = [$idUnit, $idUnit];

        if ($search !== '') {
            $from .= ' AND (sb.kode_barang LIKE ? OR sb.nama_barang LIKE ? OR sb.imei LIKE ?'
                . ' OR s.nama_suplier LIKE ? OR k.nama_kategori LIKE ?)';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like, $like, $like);
        }

        return [$from, $params];
    }

    //gor push ulang

    public function getAllBarang2()
    {
        $id_unit = session('ID_UNIT');
        return $this
            ->select('barang.*, barang.status_barang as kondisi, kategori.nama_kategori, stok_barang.stok_akhir')
            ->join('kategori', 'kategori.id = barang.idkategori')
            ->join('stok_barang', 'stok_barang.idbarang = barang.idbarang AND stok_barang.id_unit = ' . (int)$id_unit, 'left')
            ->where('barang.deleted', 0)
            ->where('kategori.delete', 0)->where('stok_barang.stok_akhir >', 0)->findAll();
    }


    public function insert_Barang($data)
    {
        return $this->insert($data);
    }


    public function getById($id)
    {
        return $this
            ->where('barang.idbarang', $id)
            ->first();
    }

    public function getBykode($kodeBarang)
    {
        return $this
            ->where(['kode_barang' => $kodeBarang])
            ->first();
    }

    public function getLastBarangByKategori($idkategori, $kode_kategori)
    {
        $panjangPrefix = strlen($kode_kategori);
    
        return $this->db->table('barang')
            ->select("MAX(CAST(SUBSTRING(kode_barang, " . ($panjangPrefix + 1) . ") AS UNSIGNED)) as max_kode")
            ->where('idkategori', $idkategori)
            ->get()
            ->getRow();
    }

    public function getBarangSparepart()
    {
        return $this->select('barang.*, kategori.nama_kategori')
            ->join('kategori', 'kategori.id = barang.idkategori')
            ->where('barang.idkategori', 3)->findAll();
    }
    
    public function getBarangByJenis($jenis = null)
    {
        $builder = $this->db->table('barang');

        if (!empty($jenis)) {

            if ($jenis == 'ACC') {

                $builder->where('idkategori', 2);

            } elseif ($jenis == 'HP') {

                $builder->where('idkategori', 1);

            } else {

                $builder->like('nama_barang', $jenis);

            }
        }

        return $builder->get()->getResult();
    }
}
