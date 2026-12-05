<?php

namespace App\Models;

use CodeIgniter\Model;
use DateTime;
use DateTimeZone;

class ModelService extends Model
{
    protected $table = 'service';
    protected $primaryKey = 'idservice';
    protected $returnType = 'object';
    protected $allowedFields = [
        'idservice',
        'no_service',
        'no_hp',
        'imei',
        'alamat',
        'keluhan',
        'keterangan',
        'passcode',
        'type_passcode',
        'tipe_hp',
        'email_icloud',
        'password_icloud',
        'status_service',
        'status_proses',
        'total_service',
        'total_diskon',
        'total_diskon_garansi',
        'harus_dibayar',
        'dp_bayar',
        'estimasi_biaya',
        'bayar',
        'garansi_hari',
        'pelanggan_id_pelanggan',
        'unit_idunit',
        'service_by',
        'service_by_garansi',
        'input_by',
        'tanggal_selesai',
        'tanggal_bisa_diambil',
        'created_at',
        'updated_at',
        'biaya_tambahan_garansi',
        'total_service_garansi',
        'tanggal_claim_garansi',
        'bayar_garansi',
        'harus_dibayar_garansi',
        'bayar_tunai',
        'bayar_bank',
        'bayar_tunai_garansi',
        'prioritas'
    ];

    public function getAllService()
    {
        return $this->findAll();
    }

    /**
     * Apakah service memiliki baris ledger DP (`service_dp`)?
     *
     * Predikat saja (mis. untuk UI/informasi). BUKAN lagi guard hard delete:
     * `hardDeleteService()` kini menghapus service bersama seluruh baris
     * `service_dp` dan jurnal DP-nya dalam satu transaksi.
     */
    public function hasDpLedger($idservice): bool
    {
        $db = \Config\Database::connect();

        // Cek langsung (non-cache): daftar tabel CI4 di-cache per koneksi,
        // sehingga hasil bisa basi setelah DDL. Panggil dengan nama lengkap
        // termuat prefix, karena jalur non-cache `tableExists()` TIDAK
        // mengaplikasikan DBPrefix (berbeda dengan jalur cache).
        if (! $db->tableExists($db->getPrefix() . 'service_dp', false)) {
            return false;
        }

        return $db->table('service_dp')
            ->where('service_idservice', (int) $idservice)
            ->countAllResults() > 0;
    }

    /**
     * Refund adalah arus kas nyata; service terkait tidak boleh dihapus
     * permanen setelahnya karena itu menghilangkan hubungan audit dan tanggal
     * penerimaan DP dari laporan historis.
     */
    public function hasRefundedDp($idservice): bool
    {
        $db = \Config\Database::connect();
        if (! $db->tableExists($db->getPrefix() . 'service_dp', false)
            || ! $db->fieldExists('refund_idkas_keluar', 'service_dp')) {
            return false;
        }

        return $db->table('service_dp')
            ->where('service_idservice', (int) $idservice)
            ->where('refund_idkas_keluar IS NOT NULL', null, false)
            ->countAllResults() > 0;
    }

    public function hardDeleteService($idservice)
    {
        $db = \Config\Database::connect();
        $idservice = (int) $idservice;

        if ($this->hasRefundedDp($idservice)) {
            log_message('warning', 'hardDeleteService ditolak: service ' . $idservice . ' memiliki refund DP tercatat');
            return false;
        }

        if ($this->hasRefundedGaransi($idservice)) {
            log_message('warning', 'hardDeleteService ditolak: service ' . $idservice . ' sudah direfund garansinya');
            return false;
        }

        try {
            log_message('info', 'Starting delete service ID: ' . $idservice);

            // Semua penghapusan dibungkus satu transaksi: service, data
            // terkait, dan ledger DP + jurnal DP harus hilang bersama-sama.
            // Kalau ada satu langkah gagal, tidak boleh ada sisa setengah
            // terhapus (service hilang tapi ledger DP/jurnal masih ada, atau
            // sebaliknya).
            $db->transBegin();

            // Catat keberhasilan tiap langkah lewat return value query, BUKAN
            // lewat `transStatus()`. Di CI4, `transStatus` ter-set `false` saat
            // ada query gagal di dalam transaksi dan (karena `transStrict`
            // default true) tidak pernah di-reset lagi; pada koneksi yang
            // dipakai ulang (mis. beberapa hard delete dalam satu request) flag
            // itu akan membuat transaksi berikutnya salah rollback.
            $ok = true;

            // Ledger DP (`service_dp`) + jurnal DP terkait. Hanya jurnal milik
            // id DP service INI yang dihapus (WHERE id_referensi IN ...), bukan
            // seluruh jurnal `tabel_referensi='service_dp'`, supaya jurnal DP
            // service lain tidak ikut terhapus.
            if ($db->tableExists($db->getPrefix() . 'service_dp', false)) {
                $dpIds = [];
                foreach ($db->table('service_dp')
                    ->select('id')
                    ->where('service_idservice', $idservice)
                    ->get()->getResult() as $dp) {
                    $dpIds[] = (string) $dp->id;
                }

                if ($dpIds !== []) {
                    $ok = $db->table('jurnal')
                        ->where('tabel_referensi', 'service_dp')
                        ->whereIn('id_referensi', $dpIds)
                        ->delete() && $ok;
                }

                $ok = $db->table('service_dp')->where('service_idservice', $idservice)->delete() && $ok;
                log_message('info', 'Deleted ' . count($dpIds) . ' ledger DP terkait service');
            }

            // Hapus detail_penjualan & penjualan yang terkait service
            $penjualans = $db->table('penjualan')
                ->where('service_idservice', $idservice)
                ->get()->getResult();

            foreach ($penjualans as $p) {
                $ok = $db->table('detail_penjualan')->where('penjualan_idpenjualan', $p->idpenjualan)->delete() && $ok;
            }

            $ok = $db->table('penjualan')->where('service_idservice', $idservice)->delete() && $ok;
            log_message('info', 'Deleted ' . count($penjualans) . ' penjualan terkait service');

            $ok = $db->table('service_sparepart')->where('service_idservice', $idservice)->delete() && $ok;

            $ok = $db->table('service_kerusakan')->where('service_idservice', $idservice)->delete() && $ok;

            $ok = $db->table('pembayaran_bank')
                ->where('id_referensi', $idservice)
                ->whereIn('tabel_referensi', ['service_baru', 'service_garansi_0', 'service_garansi_1'])
                ->delete() && $ok;

            $ok = $db->table('jurnal')
                ->where('id_referensi', $idservice)
                ->where('tabel_referensi', 'service')
                ->delete() && $ok;

            $ok = $db->table('proses_service')->where('service_idservice', $idservice)->delete() && $ok;

            $ok = $db->table('service')->where('idservice', $idservice)->delete() && $ok;

            if (! $ok) {
                $db->transRollback();
                log_message('error', 'hardDeleteService rollback: ada langkah hapus yang gagal untuk service ' . $idservice);
                return false;
            }

            $db->transCommit();

            log_message('info', 'Successfully deleted service ID: ' . $idservice);
            return true;

        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Exception in hardDeleteService: ' . $e->getMessage());
            log_message('error', 'Service ID: ' . $idservice);
            return false;
        }
    }

    public function getServiceById($id)
    {
        return $this->where('idservice', $id)
            ->get()
            ->getRow();
    }

    public function hasRefundedGaransi($idservice): bool
    {
        if (! $this->db->fieldExists('refund_garansi_at', 'service')) {
            return false;
        }

        return $this->db->table('service')
            ->where('idservice', (int) $idservice)
            ->where('refund_garansi_at IS NOT NULL', null, false)
            ->countAllResults() > 0;
    }


    public function getByIdWithPelanggan($id)
    {
        return $this->select('service.*, pelanggan.nama, pelanggan.provinsi, pelanggan.kabupaten, pelanggan.kecamatan')
            ->join('pelanggan', 'pelanggan.id_pelanggan = service.pelanggan_id_pelanggan', 'left')
            ->where('service.idservice', $id)
            ->first();
    }


    public function getRiwayatService()
    {
        return $this->select('service.*, pelanggan.nama as nama_pelanggan')
            ->join('pelanggan', 'pelanggan.id_pelanggan = service.pelanggan_id_pelanggan', 'left')
            ->findAll();
    }

    /**
     * Ubah filter unit dari request (id unit atau nama unit) menjadi id unit.
     *
     * Diterima id unit ("5") maupun nama unit ("ICLEAR Genteng") supaya filter
     * tetap jalan untuk parameter yang selama ini mengirim nama kota, tanpa
     * perlu daftar unit yang di-hardcode di query.
     *
     * @return int|null id unit, atau null bila filter tidak dikenal
     */
    public function resolveUnitFilter($unitFilter): ?int
    {
        $unitFilter = trim((string) ($unitFilter ?? ''));
        if ($unitFilter === '') {
            return null;
        }

        if (ctype_digit($unitFilter)) {
            return (int) $unitFilter;
        }

        $row = $this->db->table('unit')
            ->select('idunit')
            ->groupStart()
            ->like('NAMA_UNIT', $unitFilter, 'both')
            ->orWhere('KABUPATEN_UNIT', $unitFilter)
            ->groupEnd()
            ->orderBy('idunit', 'ASC')
            ->get()
            ->getFirstRow();

        return $row ? (int) $row->idunit : null;
    }

    /**
     * Filter unit yang bisa berisi satu ID, daftar ID ("1,2" atau [1,2]),
     * nama unit, atau sentinel -1 untuk "tidak ada unit".
     *
     * @return int[]
     */
    public function resolveUnitFilterIds($unitFilter): array
    {
        if (is_array($unitFilter)) {
            return $this->normalisasiUnitIds($unitFilter);
        }

        $unitFilter = trim((string) ($unitFilter ?? ''));
        if ($unitFilter === '') {
            return [];
        }

        if (strpos($unitFilter, ',') !== false) {
            $bagian = array_map('trim', explode(',', $unitFilter));
            $semuaNumerik = true;
            foreach ($bagian as $nilai) {
                if (preg_match('/^-?\d+$/', $nilai) !== 1) {
                    $semuaNumerik = false;
                    break;
                }
            }

            if ($semuaNumerik) {
                return $this->normalisasiUnitIds($bagian);
            }
        }

        if (preg_match('/^-?\d+$/', $unitFilter) === 1) {
            $id = (int) $unitFilter;

            return $id !== 0 ? [$id] : [];
        }

        $unitId = $this->resolveUnitFilter($unitFilter);

        return $unitId !== null ? [$unitId] : [];
    }

    /**
     * @param array<int|string> $ids
     * @return int[]
     */
    private function normalisasiUnitIds(array $ids): array
    {
        $hasil = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id !== 0) {
                $hasil[$id] = $id;
            }
        }

        return array_values($hasil);
    }

    public function getRiwayatServiceServerSide($start, $length, $searchValue, $orderColumn, $orderDir, $startDate, $endDate, $unitFilter)
    {
        $allowedColumns = [
            0 => 'service.created_at',
            1 => 'pelanggan.nama',
            2 => 'service.keterangan',
            3 => 'service.status_proses',
            4 => 'service.status_service'
        ];

        $orderDir = strtoupper($orderDir) === 'ASC' ? 'ASC' : 'DESC';
        $orderColumnName = $allowedColumns[$orderColumn] ?? 'service.created_at';

        $whereConditions = ['1=1'];
        $params = [];

        if (!empty($startDate)) {
            $whereConditions[] = 'DATE(service.created_at) >= ?';
            $params[] = $startDate;
        }
        if (!empty($endDate)) {
            $whereConditions[] = 'DATE(service.created_at) <= ?';
            $params[] = $endDate;
        }
        if (!empty($unitFilter)) {
            $unitIds = $this->resolveUnitFilterIds($unitFilter);
            if ($unitIds !== []) {
                $whereConditions[] = 'service.unit_idunit IN (' . implode(', ', array_fill(0, count($unitIds), '?')) . ')';
                $params = array_merge($params, $unitIds);
            }
        }

        $searchCondition = '';
        if (!empty($searchValue)) {
            $searchCondition = ' AND (service.no_service LIKE ? OR pelanggan.nama LIKE ? OR service.no_hp LIKE ? OR service.tipe_hp LIKE ? OR service.keterangan LIKE ?)';
            $searchParam = "%{$searchValue}%";
            $params = array_merge($params, [$searchParam, $searchParam, $searchParam, $searchParam, $searchParam]);
        }

        $whereClause = implode(' AND ', $whereConditions) . $searchCondition;

        $sql = "SELECT 
                service.idservice,
                service.no_service,
                service.created_at,
                service.tipe_hp,
                service.keterangan,
                service.no_hp,
                service.unit_idunit,
                unit.NAMA_UNIT as nama_unit,
                service.status_service,
                service.status_proses,
                service.garansi_hari,
                service.tanggal_selesai,
                pelanggan.nama as nama_pelanggan
            FROM service
            LEFT JOIN pelanggan ON pelanggan.id_pelanggan = service.pelanggan_id_pelanggan
            LEFT JOIN unit ON unit.idunit = service.unit_idunit
            WHERE {$whereClause}
            ORDER BY {$orderColumnName} {$orderDir}
            LIMIT ? OFFSET ?";

        $params[] = (int)$length;
        $params[] = (int)$start;

        $query = $this->db->query($sql, $params);
        $data = $query->getResult();

        $countSql = "SELECT COUNT(*) as total
            FROM service
            LEFT JOIN pelanggan ON pelanggan.id_pelanggan = service.pelanggan_id_pelanggan
            WHERE {$whereClause}";

        $countQuery = $this->db->query($countSql, array_slice($params, 0, -2));
        $totalFiltered = $countQuery->getRow()->total;

        return [
            'data' => $data,
            'recordsFiltered' => $totalFiltered
        ];
    }

    public function getRiwayatServiceTotal($unitFilter = '')
    {
        $unitIds = $this->resolveUnitFilterIds($unitFilter);
        if ($unitIds !== []) {
            $this->whereIn('unit_idunit', $unitIds);
        }

        return $this->countAllResults();
    }

    /**
     * Data untuk halaman Garansi Service (pagination server-side).
     *
     * Hanya service bergaransi. Filter tanggal memakai tanggal selesai
     * (awal masa garansi), bukan tanggal masuk, supaya garansi lama tetap
     * tampil. Status klaim dihitung di controller dari aturan yang sama
     * dengan aksi klaim.
     */
    public function getGaransiServiceServerSide($start, $length, $searchValue, $orderColumn, $orderDir, $startDate, $endDate, $unitFilter = '')
    {
        // Indeks mengikuti urutan kolom tabel server-side di garansi_service.php.
        $allowedColumns = [
            0 => 'service.no_service',
            1 => 'pelanggan.nama',
            2 => 'service.tanggal_selesai',
            3 => 'unit.NAMA_UNIT',
            4 => 'service.garansi_hari'
        ];

        $orderDir = strtoupper($orderDir) === 'ASC' ? 'ASC' : 'DESC';
        $orderColumnName = $allowedColumns[$orderColumn] ?? 'service.tanggal_selesai';

        $whereConditions = ['service.garansi_hari > 0'];
        $params = [];

        if (!empty($startDate)) {
            $whereConditions[] = 'DATE(service.tanggal_selesai) >= ?';
            $params[] = $startDate;
        }
        if (!empty($endDate)) {
            $whereConditions[] = 'DATE(service.tanggal_selesai) <= ?';
            $params[] = $endDate;
        }
        if ($unitFilter !== '' && $unitFilter !== null) {
            $unitId = $this->resolveUnitFilter($unitFilter);
            if ($unitId !== null) {
                $whereConditions[] = 'service.unit_idunit = ?';
                $params[] = $unitId;
            }
        }

        $searchCondition = '';
        if (!empty($searchValue)) {
            $searchCondition = ' AND (service.no_service LIKE ? OR pelanggan.nama LIKE ? OR service.no_hp LIKE ? OR pelanggan.kecamatan LIKE ? OR pelanggan.kabupaten LIKE ?)';
            $searchParam = "%{$searchValue}%";
            $params = array_merge($params, [$searchParam, $searchParam, $searchParam, $searchParam, $searchParam]);
        }

        $whereClause = implode(' AND ', $whereConditions) . $searchCondition;

        $sql = "SELECT
                service.idservice,
                service.no_service,
                service.created_at,
                service.tanggal_selesai,
                service.no_hp,
                service.tipe_hp,
                pelanggan.kecamatan,
                pelanggan.kabupaten,
                service.garansi_hari,
                service.tanggal_claim_garansi,
                service.status_service,
                service.unit_idunit,
                service.bayar_garansi,
                service.dp_bayar,
                service.bayar,
                service.refund_garansi_at,
                service.refund_garansi_jumlah,
                pelanggan.nama as nama_pelanggan,
                unit.NAMA_UNIT as nama_unit
            FROM service
            LEFT JOIN pelanggan ON pelanggan.id_pelanggan = service.pelanggan_id_pelanggan
            LEFT JOIN unit ON unit.idunit = service.unit_idunit
            WHERE {$whereClause}
            ORDER BY {$orderColumnName} {$orderDir}
            LIMIT ? OFFSET ?";

        $params[] = (int) $length;
        $params[] = (int) $start;

        $query = $this->db->query($sql, $params);
        $data = $query->getResult();

        $countSql = "SELECT COUNT(*) as total
            FROM service
            LEFT JOIN pelanggan ON pelanggan.id_pelanggan = service.pelanggan_id_pelanggan
            WHERE {$whereClause}";

        $countQuery = $this->db->query($countSql, array_slice($params, 0, -2));
        $totalFiltered = $countQuery->getRow()->total;

        return [
            'data' => $data,
            'recordsFiltered' => $totalFiltered
        ];
    }

    public function getGaransiServiceTotal($unitFilter = '')
    {
        $builder = $this->db->table('service')->where('service.garansi_hari >', 0);

        if ($unitFilter !== '' && $unitFilter !== null) {
            $unitId = $this->resolveUnitFilter($unitFilter);
            if ($unitId !== null) {
                $builder->where('service.unit_idunit', $unitId);
            }
        }

        return $builder->countAllResults();
    }

    public function getRiwayatServiceTanpaClaimGaransi()
    {
        return $this->select('service.*, pelanggan.nama as nama_pelanggan')
            ->join('pelanggan', 'pelanggan.id_pelanggan = service.pelanggan_id_pelanggan', 'left')
            ->where('(tanggal_claim_garansi IS NULL OR tanggal_claim_garansi = "0000-00-00" OR tanggal_claim_garansi = "1970-01-01")')
            ->findAll();
    }

    public function getRiwayatServiceGaransi($unitFilter = '', $startDate = '', $endDate = '')
    {
        $builder = $this->select('service.*, pelanggan.nama as nama_pelanggan, unit.NAMA_UNIT as nama_unit')
            ->join('pelanggan', 'pelanggan.id_pelanggan = service.pelanggan_id_pelanggan', 'left')
            ->join('unit', 'unit.idunit = service.unit_idunit', 'left')
            ->where('tanggal_claim_garansi IS NOT NULL')
            ->where('tanggal_claim_garansi !=', '0000-00-00')
            ->where('tanggal_claim_garansi !=', '1970-01-01');

        if ($unitFilter !== '' && $unitFilter !== null) {
            $unitId = $this->resolveUnitFilter($unitFilter);
            if ($unitId !== null) {
                $builder->where('service.unit_idunit', $unitId);
            }
        }

        if ($startDate !== '' && $startDate !== null) {
            $builder->where('service.tanggal_claim_garansi >=', $startDate . ' 00:00:00');
        }
        if ($endDate !== '' && $endDate !== null) {
            $builder->where('service.tanggal_claim_garansi <=', $endDate . ' 23:59:59');
        }

        return $builder->orderBy('service.tanggal_claim_garansi', 'DESC')->findAll();
    }



    public function getExpiredService()
    {
        // Hitung tanggal 3 bulan yang lalu dari sekarang
        $threeMonthsAgo = date('Y-m-d', strtotime('-3 months'));

        return $this->select('service.*, pelanggan.nama as nama_pelanggan')
            ->join('pelanggan', 'pelanggan.id_pelanggan = service.pelanggan_id_pelanggan', 'left')
            ->groupStart()
            ->where('tanggal_selesai IS NULL')
            ->orWhere('tanggal_selesai', '0000-00-00')
            ->orWhere('tanggal_selesai', '1970-01-01')
            ->groupEnd()
            ->where('tanggal_bisa_diambil <', $threeMonthsAgo)
            ->findAll();
    }


    public function getExpiredproses()
    {
        return $this->select('service.*, pelanggan.nama as nama_pelanggan')
            ->join('pelanggan', 'pelanggan.id_pelanggan = service.pelanggan_id_pelanggan', 'left')
            ->groupStart()
            ->where('tanggal_bisa_diambil IS NULL', null, false)
            ->orWhere('tanggal_bisa_diambil', '0000-00-00')
            ->orWhere('tanggal_bisa_diambil', '1970-01-01')
            ->groupEnd()
            // gunakan DATE_ADD di SQL: created_at + 1 month < NOW()
            ->where('DATE_ADD(created_at, INTERVAL 1 MONTH) < NOW()', null, false)
            ->findAll();
    }




    public function getExpiredServiceByRange($tanggal_awal, $tanggal_akhir)
    {
        $tanggal_awal .= ' 00:00:00';
        $tanggal_akhir .= ' 23:59:59';

        // Hitung tanggal 3 bulan yang lalu dari hari ini
        $threeMonthsAgo = date('Y-m-d', strtotime('-3 months'));

        return $this->select('service.*, pelanggan.nama as nama_pelanggan, akun.NAMA_AKUN as nama_service_by')
            ->join('pelanggan', 'pelanggan.id_pelanggan = service.pelanggan_id_pelanggan', 'left')
            ->join('akun', 'akun.ID_AKUN = service.service_by')
            ->groupStart()
            ->where('tanggal_selesai IS NULL')
            ->orWhere('tanggal_selesai', '0000-00-00')
            ->orWhere('tanggal_selesai', '1970-01-01')
            ->groupEnd()
            ->where('tanggal_bisa_diambil <', $threeMonthsAgo)
            ->where('tanggal_bisa_diambil >=', $tanggal_awal)
            ->where('tanggal_bisa_diambil <=', $tanggal_akhir)
            ->findAll();
    }




    public function insertService($data)
    {
        return $this->insert($data);
    }

    public function getServiceByStatus($status)
    {
        return $this->where('status_service', $status)->findAll();
    }

    public function updateService($id, $data)
    {
        return $this->update($id, $data);
    }

    public function deleteService($id)
    {
        return $this->delete($id);
    }


    public function getServiceWithLaba()
    {
        return $this->select("
            service.*,
            akun.NAMA_AKUN AS nama_teknisi,

            COALESCE(SUM(service_sparepart.hpp_penjualan * service_sparepart.jumlah), 0) AS total_hpp_penjualan,

            COALESCE(SUM(service_sparepart.hpp_penjualan_garansi * service_sparepart.jumlah_tambahan_garansi), 0) AS total_hpp_garansi,

            COALESCE(SUM(service_sparepart.harga_penjualan * service_sparepart.jumlah), 0)
                - COALESCE(SUM(service_sparepart.hpp_penjualan * service_sparepart.jumlah), 0)
                - COALESCE(SUM(service_sparepart.diskon_penjualan), 0) AS laba_service,

            COALESCE(SUM(service_sparepart.harga_penjualan_garansi * service_sparepart.jumlah_tambahan_garansi), 0)
                - COALESCE(SUM(service_sparepart.hpp_penjualan_garansi * service_sparepart.jumlah_tambahan_garansi), 0)
                - COALESCE(SUM(service_sparepart.diskon_penjualan_garansi), 0) AS laba_garansi,

            COALESCE(MAX(service.harus_dibayar), 0)
                - COALESCE(SUM(service_sparepart.hpp_penjualan), 0) AS omset
        ")
        ->join(
            'service_sparepart',
            'service_sparepart.service_idservice = service.idservice',
            'right'
        )
        ->join(
            'akun',
            'akun.ID_AKUN = service.service_by',
            'right'
        )
        ->where('service.status_service', 4)
        ->where('akun.ID_JABATAN !=', 1)
        ->where('MONTH(service.tanggal_selesai)', date('m'))
        ->where('YEAR(service.tanggal_selesai)', date('Y'))
        ->groupBy('service.idservice')
        ->findAll();
    }

    //kerusakan
    public function getKerusakanWithFungsi($idservice)
    {
        return $this->db->table('service_kerusakan')
            ->select('service_kerusakan.idservice_kerusakan, service_kerusakan.keterangan, fungsi.idfungsi, fungsi.nama_fungsi')
            ->join('fungsi', 'fungsi.idfungsi = service_kerusakan.fungsi_idfungsi')
            ->where('service_kerusakan.service_idservice', $idservice)
            ->get()
            ->getResult();
    }

    //sparepart
    public function getSparepartWithBarang($idservice)
    {
        return $this->db->table('service_sparepart')
            ->select('
            service_sparepart.*,
            barang.nama_barang
        ')
            ->join('barang', 'barang.idbarang = service_sparepart.barang_idbarang')
            ->where('service_sparepart.service_idservice', $idservice)
            ->get()
            ->getResult();
    }

    //pelanggan teknisi
    public function getServiceWithAkunAndPelanggan($idservice)
    {
        return $this->db->table('service')
            ->select('
            service.*,
            akun.NAMA_AKUN AS nama_service_by,
            pelanggan.nama AS nama_pelanggan
        ')
            ->join('akun', 'akun.ID_AKUN = service.service_by', 'left')
            ->join('pelanggan', 'pelanggan.id_pelanggan = service.pelanggan_id_pelanggan', 'left')
            ->where('service.idservice', $idservice)
            ->get()
            ->getRow();
    }




    public function filterexport($tanggal_awal = null, $tanggal_akhir = null)
    {
        $builder = $this->db->table('service')
            ->select('
            service.*,
            akun.NAMA_AKUN AS nama_service_by,
            pelanggan.nama AS nama_pelanggan
        ')
            ->join('akun', 'akun.ID_AKUN = service.service_by', 'left')
            ->join('pelanggan', 'pelanggan.id_pelanggan = service.pelanggan_id_pelanggan', 'left');



        if ($tanggal_awal && $tanggal_akhir) {

            $tanggal_akhir .= ' 23:59:59';
            $builder->where('service.created_at >=', $tanggal_awal)
                ->where('service.created_at <=', $tanggal_akhir);
        }

        return $builder->get()->getResult();
    }


    public function filterExportGaransi($tanggal_awal = null, $tanggal_akhir = null, $unitFilter = '')
    {
        $builder = $this->db->table('service')
            ->select('
            service.*,
            akun.NAMA_AKUN AS nama_service_by_garansi,
            pelanggan.nama AS nama_pelanggan
        ')
            ->join('akun', 'akun.ID_AKUN = service.service_by_garansi', 'left')
            ->join('pelanggan', 'pelanggan.id_pelanggan = service.pelanggan_id_pelanggan', 'left')
            ->where('service.tanggal_claim_garansi IS NOT NULL')
            ->where('service.tanggal_claim_garansi !=', '0000-00-00')
            ->where('service.tanggal_claim_garansi !=', '1970-01-01');

        if ($unitFilter !== '' && $unitFilter !== null) {
            $unitId = $this->resolveUnitFilter($unitFilter);
            if ($unitId !== null) {
                $builder->where('service.unit_idunit', $unitId);
            }
        }

        if (!empty($tanggal_awal)) {
            $builder->where('service.tanggal_claim_garansi >=', $tanggal_awal . ' 00:00:00');
        }
        if (!empty($tanggal_akhir)) {
            $builder->where('service.tanggal_claim_garansi <=', $tanggal_akhir . ' 23:59:59');
        }

        return $builder->get()->getResult();
    }


    public function filterExportGaransiAktif($tanggal_awal = null, $tanggal_akhir = null, $unitFilter = '')
    {
        $builder = $this->db->table('service')
            ->select('
            service.*,
            akun.NAMA_AKUN AS nama_service_by_garansi,
            pelanggan.nama AS nama_pelanggan
        ')
            ->join('akun', 'akun.ID_AKUN = service.service_by_garansi', 'left')
            ->join('pelanggan', 'pelanggan.id_pelanggan = service.pelanggan_id_pelanggan', 'left')
            ->where('service.garansi_hari >', 0);

        if ($unitFilter !== '' && $unitFilter !== null) {
            $unitId = $this->resolveUnitFilter($unitFilter);
            if ($unitId !== null) {
                $builder->where('service.unit_idunit', $unitId);
            }
        }

        if (!empty($tanggal_awal)) {
            $builder->where('DATE(service.tanggal_selesai) >=', $tanggal_awal);
        }
        if (!empty($tanggal_akhir)) {
            $builder->where('DATE(service.tanggal_selesai) <=', $tanggal_akhir);
        }

        return $builder->orderBy('service.tanggal_selesai', 'DESC')->get()->getResult();
    }


    public function filterexportlaba($tanggal_awal = null, $tanggal_akhir = null)
    {
        $builder = $this->select('
            service.*,
            SUM(service_sparepart.hpp_penjualan) AS total_hpp_penjualan,
            (service.harus_dibayar - SUM(service_sparepart.hpp_penjualan)) AS laba_service,
            akun.NAMA_AKUN AS nama_teknisi
        ')
            ->join('service_sparepart', 'service_sparepart.service_idservice = service.idservice', 'left')
            ->join('akun', 'akun.ID_AKUN = service.service_by', 'left')
            ->where('service.status_service', 4);

        if ($tanggal_awal && $tanggal_akhir) {

            $tanggal_akhir .= ' 23:59:59';
            $builder->where('service.created_at >=', $tanggal_awal)
                ->where('service.created_at <=', $tanggal_akhir);
        }

        return $builder->groupBy('service.idservice')->findAll();
    }

    //untuk proses service
    public function ProsesServiceAktif()
    {
        // ambil semua data service dengan join nama pelanggan
        $services = $this->select('service.*, pelanggan.nama as nama_pelanggan')
            ->join('pelanggan', 'pelanggan.id_pelanggan = service.pelanggan_id_pelanggan', 'left')
            ->whereIn('status_service', [1, 2])
            ->findAll();

        // load model lain
        $modelKerusakan = new \App\Models\ModelServiceKerusakan();
        $modelSparepart = new \App\Models\ModelServiceSparepart();

        // Hitungan per service diambil sekali per tabel (GROUP BY). Sebelumnya
        // satu query per baris per tabel, dan daftar service aktif bisa ratusan.
        // Daftar kosong tetap tanpa query sama sekali (perilaku lama).
        $jumlahKerusakan = [];
        $jumlahSparepart = [];
        if ($services !== []) {
            $jumlahKerusakan = $this->hitungPerService($modelKerusakan);
            $jumlahSparepart = $this->hitungPerService($modelSparepart);
        }

        foreach ($services as &$service) {
            // hitung lama service
            if ($service->created_at) {
                $created = new \DateTime($service->created_at, new \DateTimeZone('Asia/Jakarta'));
                $now = new \DateTime('now', new \DateTimeZone('Asia/Jakarta'));
                $interval = $created->diff($now);

                $service->lama_service = $interval->format('%a hari, %h jam, %i menit');
            } else {
                $service->lama_service = 'Tanggal tidak tersedia';
            }

            // jumlah kerusakan & sparepart untuk service ini
            $service->jumlah_kerusakan = $jumlahKerusakan[(int) $service->idservice] ?? 0;
            $service->jumlah_sparepart = $jumlahSparepart[(int) $service->idservice] ?? 0;
        }

        return $services;
    }

    /**
     * Jumlah baris per service_idservice untuk sebuah model anak service.
     *
     * @return array<int,int>
     */
    private function hitungPerService($model): array
    {
        $rows = $model->select('service_idservice, COUNT(*) AS jumlah', false)
            ->groupBy('service_idservice')
            ->findAll();

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->service_idservice] = (int) $row->jumlah;
        }

        return $out;
    }

    public function ProsesServiceAktifServerSide($start, $length, $searchValue, $orderColumn, $orderDir, $startDate, $endDate, $unitFilter)
    {
        // Urutan mengikuti kolom tabel .ps-table di /proses_service:
        // rank (tersembunyi), prioritas, service, pelanggan, lama, jenis, status.
        $allowedColumns = [
            0 => 'rank',
            1 => 'service.prioritas',
            2 => 'service.no_service',
            3 => 'pelanggan.nama',
            4 => 'lama_service_days',
            5 => 'service.tanggal_claim_garansi',
            6 => 'service.status_proses'
        ];

        $orderDir = strtoupper($orderDir) === 'ASC' ? 'ASC' : 'DESC';
        $orderColumnName = $allowedColumns[$orderColumn] ?? 'service.created_at';

        if ($orderColumnName === 'rank') {
            $orderByClause = "rank {$orderDir}, service.created_at DESC";
        } else {
            $orderByClause = "{$orderColumnName} {$orderDir}";
        }

        $whereConditions = ['service.status_service IN (1, 2)'];
        $params = [];

        if (!empty($startDate)) {
            $whereConditions[] = 'DATE(service.created_at) >= ?';
            $params[] = $startDate;
        }
        if (!empty($endDate)) {
            $whereConditions[] = 'DATE(service.created_at) <= ?';
            $params[] = $endDate;
        }
        if (!empty($unitFilter)) {
            $unitIds = $this->resolveUnitFilterIds($unitFilter);
            if ($unitIds !== []) {
                $whereConditions[] = 'service.unit_idunit IN (' . implode(', ', array_fill(0, count($unitIds), '?')) . ')';
                $params = array_merge($params, $unitIds);
            }
        }

        $searchCondition = '';
        if (!empty($searchValue)) {
            $searchCondition = ' AND (service.no_service LIKE ? OR pelanggan.nama LIKE ? OR service.no_hp LIKE ? OR service.tipe_hp LIKE ?)';
            $searchParam = "%{$searchValue}%";
            $params = array_merge($params, [$searchParam, $searchParam, $searchParam, $searchParam]);
        }

        $whereClause = implode(' AND ', $whereConditions) . $searchCondition;

        $sql = "SELECT 
                service.idservice,
                service.no_service,
                service.prioritas,
                service.created_at,
                service.tanggal_claim_garansi,
                pelanggan.nama as nama_pelanggan,
                service.no_hp,
                service.tipe_hp,
                service.unit_idunit,
                unit.NAMA_UNIT as nama_unit,
                service.status_proses,
                service.status_service,
                DATEDIFF(NOW(), service.created_at) as lama_service_days,
                (SELECT COUNT(*) FROM service_kerusakan WHERE service_kerusakan.service_idservice = service.idservice) as jumlah_kerusakan,
                (SELECT COUNT(*) FROM service_sparepart WHERE service_sparepart.service_idservice = service.idservice) as jumlah_sparepart,
                CASE 
                    WHEN service.tanggal_claim_garansi IS NOT NULL AND service.tanggal_claim_garansi > '1971-01-01' THEN 0
                    WHEN service.prioritas = 1 THEN 1
                    ELSE 2
                END as rank
            FROM service
            LEFT JOIN pelanggan ON pelanggan.id_pelanggan = service.pelanggan_id_pelanggan
            LEFT JOIN unit ON unit.idunit = service.unit_idunit
            WHERE {$whereClause}
            ORDER BY {$orderByClause}
            LIMIT ? OFFSET ?";

        $params[] = (int)$length;
        $params[] = (int)$start;

        $query = $this->db->query($sql, $params);
        $data = $query->getResult();

        $countSql = "SELECT COUNT(*) as total
            FROM service
            LEFT JOIN pelanggan ON pelanggan.id_pelanggan = service.pelanggan_id_pelanggan
            WHERE {$whereClause}";

        $countQuery = $this->db->query($countSql, array_slice($params, 0, -2));
        $totalFiltered = $countQuery->getRow()->total;

        foreach ($data as &$row) {
            if ($row->lama_service_days !== null) {
                $days = (int)$row->lama_service_days;
                $hours = 0;
                $minutes = 0;
                $row->lama_service = "{$days} hari, {$hours} jam, {$minutes} menit";
            } else {
                $row->lama_service = 'Tanggal tidak tersedia';
            }
        }

        return [
            'data' => $data,
            'recordsFiltered' => $totalFiltered
        ];
    }

    public function ProsesServiceAktifTotal($unitFilter = '')
    {
        $this->whereIn('status_service', [1, 2]);

        $unitIds = $this->resolveUnitFilterIds($unitFilter);
        if ($unitIds !== []) {
            $this->whereIn('unit_idunit', $unitIds);
        }

        return $this->countAllResults();
    }


    public function ProsesServiceDibatalkan()
    {
        // ambil semua data service dengan join nama pelanggan
        $services = $this->select('service.*, pelanggan.nama as nama_pelanggan')
            ->join('pelanggan', 'pelanggan.id_pelanggan = service.pelanggan_id_pelanggan', 'left')
            ->whereIn('status_service', [90, 91])
            ->findAll();

        // load model lain
        $modelKerusakan = new \App\Models\ModelServiceKerusakan();
        $modelSparepart = new \App\Models\ModelServiceSparepart();

        // Hitungan per service diambil sekali per tabel (GROUP BY).
        // Daftar kosong tetap tanpa query sama sekali (perilaku lama).
        $jumlahKerusakan = [];
        $jumlahSparepart = [];
        if ($services !== []) {
            $jumlahKerusakan = $this->hitungPerService($modelKerusakan);
            $jumlahSparepart = $this->hitungPerService($modelSparepart);
        }

        foreach ($services as &$service) {
            // hitung lama service
            if ($service->created_at) {
                $created = new \DateTime($service->created_at, new \DateTimeZone('Asia/Jakarta'));
                $now = new \DateTime('now', new \DateTimeZone('Asia/Jakarta'));
                $interval = $created->diff($now);

                $service->lama_service = $interval->format('%a hari, %h jam, %i menit');
            } else {
                $service->lama_service = 'Tanggal tidak tersedia';
            }

            // jumlah kerusakan & sparepart untuk service ini
            $service->jumlah_kerusakan = $jumlahKerusakan[(int) $service->idservice] ?? 0;
            $service->jumlah_sparepart = $jumlahSparepart[(int) $service->idservice] ?? 0;
        }

        return $services;
    }

    /**
     * Daftar service dibatalkan (status 90/91) untuk DataTables server-side.
     *
     * @param array<int|string>|string $unitFilter
     */
    public function ServiceDibatalkanServerSide(
        $start,
        $length,
        $searchValue,
        $orderColumn,
        $orderDir,
        $startDate,
        $endDate,
        $unitFilter,
        $statusFilter = ''
    ) {
        $allowedColumns = [
            0 => 'service.created_at',
            1 => 'pelanggan.nama',
            2 => 'lama_service_days',
            3 => 'service.status_service',
        ];

        $orderDir = strtoupper((string) $orderDir) === 'ASC' ? 'ASC' : 'DESC';
        $orderColumn = (int) $orderColumn;
        $orderColumnName = $allowedColumns[$orderColumn] ?? 'service.created_at';

        $builder = $this->db->table('service')
            ->select('
                service.idservice,
                service.no_service,
                service.created_at,
                service.tipe_hp,
                service.no_hp,
                service.unit_idunit,
                service.status_service,
                service.status_proses,
                service.garansi_hari,
                service.tanggal_selesai,
                service.tanggal_claim_garansi,
                service.alamat,
                pelanggan.nama as nama_pelanggan,
                unit.NAMA_UNIT as nama_unit,
                DATEDIFF(NOW(), service.created_at) as lama_service_days,
                (SELECT COUNT(*) FROM service_kerusakan WHERE service_kerusakan.service_idservice = service.idservice) as jumlah_kerusakan,
                (SELECT COUNT(*) FROM service_sparepart WHERE service_sparepart.service_idservice = service.idservice) as jumlah_sparepart
            ', false)
            ->join('pelanggan', 'pelanggan.id_pelanggan = service.pelanggan_id_pelanggan', 'left')
            ->join('unit', 'unit.idunit = service.unit_idunit', 'left')
            ->whereIn('service.status_service', [90, 91]);

        if (in_array((string) $statusFilter, ['90', '91'], true)) {
            $builder->where('service.status_service', (int) $statusFilter);
        }

        if (!empty($startDate)) {
            $builder->where('DATE(service.created_at) >=', $startDate);
        }
        if (!empty($endDate)) {
            $builder->where('DATE(service.created_at) <=', $endDate);
        }

        if (!empty($unitFilter)) {
            $unitIds = $this->resolveUnitFilterIds($unitFilter);
            if ($unitIds !== []) {
                $builder->whereIn('service.unit_idunit', $unitIds);
            }
        }

        if (!empty($searchValue)) {
            $builder->groupStart()
                ->like('service.no_service', $searchValue)
                ->orLike('pelanggan.nama', $searchValue)
                ->orLike('service.no_hp', $searchValue)
                ->orLike('service.tipe_hp', $searchValue)
                ->groupEnd();
        }

        $totalFiltered = $builder->countAllResults(false);

        $data = $builder
            ->orderBy($orderColumnName, $orderDir)
            ->limit((int) $length, (int) $start)
            ->get()
            ->getResult();

        return [
            'data' => $data,
            'recordsFiltered' => $totalFiltered,
        ];
    }

    /**
     * Total service dibatalkan dalam scope unit (tanpa filter status/tanggal).
     *
     * @param array<int|string>|string $unitFilter
     */
    public function ServiceDibatalkanTotal($unitFilter = '')
    {
        $builder = $this->db->table('service')
            ->whereIn('status_service', [90, 91]);

        $unitIds = $this->resolveUnitFilterIds($unitFilter);
        if ($unitIds !== []) {
            $builder->whereIn('unit_idunit', $unitIds);
        }

        return $builder->countAllResults();
    }

    public function ServiceBisaDiambil()
    {
        // Ambil data service dengan status 3
        $services = $this->select('service.*, pelanggan.nama as nama_pelanggan, unit.NAMA_UNIT as nama_unit')
            ->join('pelanggan', 'pelanggan.id_pelanggan = service.pelanggan_id_pelanggan', 'left')
            ->join('unit', 'unit.idunit = service.unit_idunit', 'left')
            ->whereIn('status_service', [3])
            ->findAll();

        // Load model lain
        $modelKerusakan = new \App\Models\ModelServiceKerusakan();
        $modelSparepart = new \App\Models\ModelServiceSparepart();

        // Hitungan per service diambil sekali per tabel (GROUP BY).
        // Daftar kosong tetap tanpa query sama sekali (perilaku lama).
        $jumlahKerusakan = [];
        $jumlahSparepart = [];
        if ($services !== []) {
            $jumlahKerusakan = $this->hitungPerService($modelKerusakan);
            $jumlahSparepart = $this->hitungPerService($modelSparepart);
        }

        foreach ($services as &$service) {
            // Hitung lama service berdasarkan tanggal bisa diambil
            if ($service->tanggal_bisa_diambil) {
                $created = new \DateTime($service->tanggal_bisa_diambil, new \DateTimeZone('Asia/Jakarta'));
                $now = new \DateTime('now', new \DateTimeZone('Asia/Jakarta'));
                $interval = $created->diff($now);

                $service->lama_service = $interval->format('%a hari, %h jam, %i menit');
            } else {
                $service->lama_service = 'Tanggal tidak tersedia';
            }

            // Jumlah kerusakan & sparepart
            $service->jumlah_kerusakan = $jumlahKerusakan[(int) $service->idservice] ?? 0;
            $service->jumlah_sparepart = $jumlahSparepart[(int) $service->idservice] ?? 0;
        }

        return $services;
    }



    public function ServiceSudahDiambil()
    {
        $services = $this->select('service.*, pelanggan.nama as nama_pelanggan')
            ->join('pelanggan', 'pelanggan.id_pelanggan = service.pelanggan_id_pelanggan', 'left')
            ->whereIn('status_service', [4])
            ->findAll();

        foreach ($services as &$service) {
            if ($service->tanggal_selesai) {
                $created = new \DateTime($service->tanggal_selesai, new \DateTimeZone('Asia/Jakarta'));
                $now = new \DateTime('now', new \DateTimeZone('Asia/Jakarta'));
                $interval = $created->diff($now);

                $service->lama_service = $interval->format('%a hari, %h jam, %i menit');
            } else {
                $service->lama_service = 'Tanggal tidak tersedia';
            }
        }


        return $services;
    }

    /**
     * Arsip service yang sudah diambil (status 4). Filter tanggal memakai
     * `tanggal_selesai` (tanggal pengambilan); `lama_service_days` adalah
     * durasi pengerjaan (created_at -> tanggal_selesai), bukan umur sejak
     * pengambilan. Scope unit memakai resolver yang sama dengan halaman
     * Service lain supaya HO/SPV/role terkunci konsisten.
     */
    public function ServiceSudahDiambilServerSide($start, $length, $searchValue, $orderColumn, $orderDir, $startDate, $endDate, $unitFilter = null)
    {
        $allowedColumns = [
            0 => 's.no_service',
            1 => 'p.nama',
            2 => 's.tanggal_selesai',
            3 => 'lama_service_days',
            4 => 's.garansi_hari'
        ];

        $orderColumnName = $allowedColumns[$orderColumn] ?? 's.tanggal_selesai';

        $builder = $this->db->table('service s')
            ->select('
                s.idservice,
                s.no_service,
                s.created_at,
                s.tanggal_selesai,
                p.nama as nama_pelanggan,
                s.no_hp,
                s.unit_idunit,
                u.NAMA_UNIT as nama_unit,
                s.garansi_hari,
                DATEDIFF(s.tanggal_selesai, s.created_at) as lama_service_days
            ')
            ->join('pelanggan p', 'p.id_pelanggan = s.pelanggan_id_pelanggan', 'left')
            ->join('unit u', 'u.idunit = s.unit_idunit', 'left')
            ->where('s.status_service', 4);

        if (!empty($unitFilter)) {
            $unitIds = $this->resolveUnitFilterIds($unitFilter);
            if ($unitIds !== []) {
                $builder->whereIn('s.unit_idunit', $unitIds);
            }
        }

        if (!empty($startDate)) {
            $builder->where('DATE(s.tanggal_selesai) >=', $startDate);
        }
        if (!empty($endDate)) {
            $builder->where('DATE(s.tanggal_selesai) <=', $endDate);
        }

        if (!empty($searchValue)) {
            $builder->groupStart()
                ->like('s.no_service', $searchValue)
                ->orLike('p.nama', $searchValue)
                ->orLike('s.no_hp', $searchValue)
                ->groupEnd();
        }

        $totalFiltered = $builder->countAllResults(false);

        $builder->orderBy($orderColumnName, $orderDir)
            ->limit($length, $start);

        $data = $builder->get()->getResult();

        foreach ($data as &$row) {
            if ($row->lama_service_days !== null) {
                $days = max(0, (int) $row->lama_service_days);
                $row->lama_service = $days === 0 ? 'Hari yang sama' : "{$days} hari";
            } else {
                $row->lama_service = 'Tanggal tidak tersedia';
            }
        }

        return [
            'data' => $data,
            'recordsFiltered' => $totalFiltered
        ];
    }

    public function ServiceSudahDiambilTotal($unitFilter = null)
    {
        $builder = $this->where('status_service', 4);

        if (!empty($unitFilter)) {
            $unitIds = $this->resolveUnitFilterIds($unitFilter);
            if ($unitIds !== []) {
                $builder->whereIn('unit_idunit', $unitIds);
            }
        }

        return $builder->countAllResults();
    }

    /**
     * Export khusus arsip pengambilan: status 4, rentang tanggal pengambilan,
     * dan cakupan unit yang sama dengan tabel.
     */
    public function filterExportSudahDiambil($tanggal_awal = null, $tanggal_akhir = null, $unitFilter = null)
    {
        $builder = $this->db->table('service s')
            ->select('
                s.no_service,
                s.created_at,
                s.tanggal_selesai,
                p.nama AS nama_pelanggan,
                s.no_hp,
                u.NAMA_UNIT AS nama_unit,
                s.garansi_hari,
                DATEDIFF(s.tanggal_selesai, s.created_at) AS durasi_hari
            ')
            ->join('pelanggan p', 'p.id_pelanggan = s.pelanggan_id_pelanggan', 'left')
            ->join('unit u', 'u.idunit = s.unit_idunit', 'left')
            ->where('s.status_service', 4);

        if (!empty($unitFilter)) {
            $unitIds = $this->resolveUnitFilterIds($unitFilter);
            if ($unitIds !== []) {
                $builder->whereIn('s.unit_idunit', $unitIds);
            }
        }

        if (!empty($tanggal_awal)) {
            $builder->where('DATE(s.tanggal_selesai) >=', $tanggal_awal);
        }
        if (!empty($tanggal_akhir)) {
            $builder->where('DATE(s.tanggal_selesai) <=', $tanggal_akhir);
        }

        return $builder->orderBy('s.tanggal_selesai', 'DESC')->get()->getResult();
    }

    public function getTotalPendapatanService($unit_id = null, $per_bulan = false)
    {
        if ($per_bulan) {
            $this->select("DATE_FORMAT(created_at, '%Y-%m') AS bulan, SUM(harus_dibayar) AS total")
                ->where('status_service', 4)
                ->groupBy('bulan')
                ->orderBy('bulan', 'ASC');

            if ($unit_id) {
                $this->where('unit_idunit', $unit_id);
            }

            return $this->findAll();
        }

        return $this->selectSum('harus_dibayar')
            ->where('status_service', 4)
            ->where($unit_id ? ['unit_idunit' => $unit_id] : [])
            ->get()
            ->getRow()
            ->harus_dibayar ?? 0;
    }
}
