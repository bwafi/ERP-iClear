<?php

namespace App\Controllers;
use App\Models\ModelBank;

class Payroll extends BaseController
{
    protected $db;
    protected $BankModel;

    public function __construct()
    {
        $this->db = \Config\Database::connect();
    }

    private function getPayrollLocks()
    {
        $file = WRITEPATH . 'locks/payroll.json';

        if (!file_exists($file)) {
            return [];
        }

        $data = json_decode(
            file_get_contents($file),
            true
        );

        return is_array($data) ? $data : [];
    }

    private function savePayrollLocks(array $locks)
    {
        $file = WRITEPATH . 'locks/payroll.json';

        file_put_contents(
            $file,
            json_encode($locks, JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    public function lockPayroll()
    {
        $id = $this->request->getPost('idkas_keluar');

        if (empty($id)) {
            return redirect()->back()
                ->with('gagal', 'ID payroll tidak ditemukan.');
        }

        $locks = $this->getPayrollLocks();

        $locks[(string) $id] = true;

        $this->savePayrollLocks($locks);

        return redirect()->back()
            ->with('sukses', 'Payroll berhasil dikunci.');
    }

    public function unlockPayroll()
    {
        $id = $this->request->getPost('idkas_keluar');

        $locks = $this->getPayrollLocks();

        unset($locks[(string) $id]);

        $this->savePayrollLocks($locks);

        return redirect()->back()
            ->with('sukses', 'Payroll berhasil dibuka kembali.');
    }

    public function index()
    {
        $payrollLocks = $this->getPayrollLocks();

        // --- Periode seleksi (default bulan berjalan) ---
        $bulanParam = $this->request->getGet('bulan');
        if ($bulanParam === null) {
            $bulan   = date('Y-m');
            $showAll = false;
        } elseif ($bulanParam === '') {
            $bulan   = date('Y-m');
            $showAll = true;
        } else {
            $bulan   = trim((string) $bulanParam);
            $showAll = false;
        }

        if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) {
            $bulan = date('Y-m');
        }
        $tahun = (int) substr($bulan, 0, 4);
        $bln   = (int) substr($bulan, 5, 2);
        $from  = $bulan . '-01';
        $to    = $showAll ? '' : date('Y-m-t', strtotime($from));

        // --- Jadwal & realisasi gaji (finance_payroll) ---
        $builder = $this->db->table('finance_payroll fp')
            ->select('fp.*, u.NAMA_UNIT, a.NAMA_AKUN')
            ->join('unit u', 'u.idunit = fp.unit_id', 'left')
            ->join('akun a', 'a.ID_AKUN = fp.pegawai_id', 'left');

        if (!$showAll) {
            // Periode gaji, bukan tanggal bayar: gaji November yang dibayar
            // 1 Desember tetap tampil di filter November.
            \App\Models\ModelFinancePayroll::scopePeriode($builder, $bulan, 'fp.');
        }

        $payrollItems = $builder
            ->orderBy('fp.due_date', 'DESC')
            ->orderBy('u.NAMA_UNIT', 'ASC')
            ->get()
            ->getResult();

        // Sisa kasbon pegawai untuk preview potongan. Kasbon dipotong saat
        // bayar, jadi baris rencana baru menampilkan perkiraan. Tetap dihitung
        // saat mode "semua periode" karena kasbon berlaku per pegawai.
        $kasbonMap = [];
        if ($payrollItems !== []) {
            $employeeIds = array_values(array_unique(array_filter(
                array_map(static fn ($row) => (int) ($row->pegawai_id ?? 0), $payrollItems)
            )));

            if ($employeeIds !== []) {
                $kasbonRows = $this->db->table('hutang_piutang')
                    ->select('pihak_id, SUM(sisa) AS sisa')
                    ->where('deleted', 0)
                    ->where('scope !=', \App\Services\Finance\FinanceScopeService::SCOPE_LEGACY)
                    ->where('sumber_tipe', \App\Services\Finance\HutangPiutangService::SUMBER_KASBON)
                    ->where('pihak_tipe', 'pegawai')
                    ->whereIn('pihak_id', $employeeIds)
                    ->where('status !=', \App\Services\Finance\HutangPiutangService::STATUS_LUNAS)
                    ->groupBy('pihak_id')
                    ->get()->getResult();

                foreach ($kasbonRows as $kasbonRow) {
                    $kasbonMap[(int) $kasbonRow->pihak_id] = (int) $kasbonRow->sisa;
                }
            }
        }

        // Penyesuaian manual bulan terpilih (potongan SP / bonus).
        // Mode "semua" tidak menampilkannya karena satu baris bisa dari bulan lain.
        $adjustmentMap = [];
        if (!$showAll) {
            foreach ($this->db->table('payroll_adjustment')->where('period', $bulan)->get()->getResult() as $p) {
                $adjustmentMap[(int) $p->employee_id][$p->jenis] = $p;
            }
        }

        // --- Ringkasan KPI per unit (hanya saat bulan dipilih) ---
        $payrollSummary = [];
        if (!$showAll) {
            $calc = new \App\Services\Finance\PayrollTimelinessCalculator();
            foreach ($payrollItems as $row) {
                $unitId = (int) $row->unit_id;
                if (isset($payrollSummary[$unitId])) {
                    continue;
                }
                $r = $calc->calculate($unitId, $bln, $tahun);
                $r['nama_unit'] = $row->NAMA_UNIT;
                $payrollSummary[$unitId] = $r;
            }
        }

        $scope = new \App\Services\Finance\FinanceScopeService();

        $builder = $this->db->table('kas_keluar kk');

        $builder->select('
            kk.*,
            u.NAMA_UNIT,
            k.kategori,
            a.NAMA_AKUN,
            b.nama_bank,
            b.atas_nama
        ');

        $builder->join(
            'unit u',
            'u.idunit = kk.idunit',
            'left'
        );

        $builder->join(
            'kategori_kas k',
            'k.idkategori_kas = kk.kategori_idkategori',
            'left'
        );

        $builder->join(
            'akun a',
            'a.id_akun = kk.penerima',
            'left'
        );

        $builder->join(
            'bank b',
            'b.idbank = kk.idbank',
            'left'
        );

        $builder->where('kk.kategori_idkategori', 10)->groupStart()->like('kk.deskripsi', 'bon')->orLike('kk.deskripsi', 'lembur')->groupEnd();

        // Bonus/lembur ikut periode yang sedang dibaca, supaya papan fase dan
        // tabel tidak menunjukkan dua rentang waktu yang berbeda.
        if (!$showAll) {
            $builder->where('kk.tanggal >=', $from)
                ->where('kk.tanggal <=', $to);
        }

        $builder->orderBy('kk.tanggal', 'DESC');
        $builder->orderBy('kk.idkas_keluar', 'DESC');

        $kas_keluar = $builder->get()->getResult();

        // Lembur periode presensi tidak lagi berupa baris kas_keluar; angkanya
        // diambil dari roster shift FULL supaya papan fase tetap menampilkan total yang
        // benar. Lembur manual yang masih tersisa hanya memicu peringatan.
        $lemburOtomatis = ['count' => 0, 'total' => 0];
        $lemburManual   = false;
        if (!$showAll) {
            $overtime = new \App\Services\Payroll\AttendanceOvertimeService($this->db);
            foreach ($overtime->ringkasanPeriode($bulan) as $ringkasan) {
                $lemburOtomatis['count']++;
                $lemburOtomatis['total'] += (int) $ringkasan['nominal'];
            }
            $lemburManual = $overtime->adaLemburManual($bulan);
        }

        $runSummary = \App\Services\Payroll\PayrollRunSummary::build($payrollItems, $kas_keluar, null, $lemburOtomatis);

        // Data unit
        $unit = $this->db->table('unit')
            ->orderBy('NAMA_UNIT', 'ASC')
            ->get()
            ->getResult();

        // Data kategori
        $kategori_kas = $this->db->table('kategori_kas')
            ->orderBy('kategori', 'ASC')
            ->get()
            ->getResult();

        // Data akun untuk penerima / karyawan
        $akun = $this->db->table('akun')
            ->select('ID_AKUN, NAMA_AKUN, ID_UNIT')
            ->orderBy('NAMA_AKUN', 'ASC')
            ->get()
            ->getResult();

        // Picker karyawan untuk Input Payroll manual hanya pegawai aktif.
        // Penerima Bonus/Lembur tetap memakai $akun karena pembayaran terakhir
        // pegawai yang sudah resign masih mungkin dicatat lewat jalur itu.
        $akunAktif = $this->db->table('akun')
            ->select('ID_AKUN, NAMA_AKUN, ID_UNIT')
            ->where('STATUS_PEGAWAI', 1)
            ->groupStart()
            ->where('deleted', null)
            ->orWhere('deleted', '')
            ->groupEnd()
            ->orderBy('NAMA_AKUN', 'ASC')
            ->get()
            ->getResult();
        
        $this->BankModel = new ModelBank();
        

        return view('template', [
            'payrollLocks'  => $payrollLocks,
            'payrollItems'  => $payrollItems,
            'payrollSummary' => array_values($payrollSummary),
            'adjustment_map' => $adjustmentMap,
            'kasbon_map'    => $kasbonMap,
            'payrollRun'    => $runSummary['run'],
            'payrollTotals' => $runSummary['totals'],
            'bonusCount'    => $runSummary['run']['bonus']['count'],
            'bonusTotal'    => $runSummary['run']['bonus']['total'],
            'bulan'         => $bulan,
            'show_all'      => $showAll,
            'can_input'     => $scope->canInput(),
            'kas_keluar'    => $kas_keluar,
            'lemburManual'  => $lemburManual,
            'unit'          => $unit,
            'kategori_kas'  => $kategori_kas,
            'akun'          => $akun,
            'akun_aktif'    => $akunAktif,
            'bank'          => $this->BankModel->getBank(),
            'body'          => 'jurnal/payroll'
        ]);
    }


    /**
     * INSERT
     */
    public function insert()
    {
        $tanggal             = $this->request->getPost('tanggal');
        $noRekening = $this->request->getPost('no_rekening') ?? null;
            if (empty($noRekening)) {
                $noRekening = null;
            }
        $kategori_idkategori = 10;
        $deskripsi           = $this->request->getPost('deskripsi');
        $jumlah              = $this->request->getPost('jumlah');
        $penerima            = $this->request->getPost('penerima');
        $idunit              = $this->request->getPost('idunit');
        $jenis               = $this->request->getPost('jenis');

        // Bersihkan format rupiah jika ada
        $jumlah = preg_replace('/[^0-9]/', '', $jumlah);

        $data = [
            'tanggal'             => $tanggal,
            'kategori_idkategori' => $kategori_idkategori,
            'deskripsi'           => $deskripsi,
            'jumlah'              => $jumlah ?: 0,
            'penerima'            => $penerima,
            'idunit'              => $idunit,
            'jenis'               => $jenis,
            'idbank'              => $noRekening,
            'created_on'          => date('Y-m-d H:i:s'),
            'updated_on'          => date('Y-m-d H:i:s')
        ];

        $this->db->table('kas_keluar')->insert($data);

        return redirect()->to(base_url('payroll'))
            ->with('sukses', 'Data kas keluar berhasil ditambahkan.');
    }


    /**
     * UPDATE
     */
    public function update()
    {
        $id = $this->request->getPost('idkas_keluar');

        $locks = $this->getPayrollLocks();

        if (!empty($locks[(string) $id])) {
            return redirect()->back()
                ->with('gagal', 'Payroll ini sudah dikunci dan tidak dapat diubah.');
        }

        $jumlah = $this->request->getPost('jumlah');
        $jumlah = preg_replace('/[^0-9]/', '', $jumlah);

        $noRekening = $this->request->getPost('no_rekening') ?? null;
            if (empty($noRekening)) {
                $noRekening = null;
            }

        $data = [
            'tanggal'             => $this->request->getPost('tanggal'),
            'deskripsi'           => $this->request->getPost('deskripsi'),
            'jumlah'              => $jumlah ?: 0,
            'penerima'            => $this->request->getPost('penerima'),
            'idbank'              => $noRekening,
            'idunit'              => $this->request->getPost('idunit'),
            'jenis'               => $this->request->getPost('jenis'),
            'no_akun'             => $this->request->getPost('no_akun'),
            'updated_on'          => date('Y-m-d H:i:s')
        ];

        $this->db->table('kas_keluar')
            ->where('idkas_keluar', $id)
            ->update($data);

        return redirect()->to(base_url('payroll'))
            ->with('sukses', 'Data kas keluar berhasil diperbarui.');
    }


    /**
     * Susun draft payroll gaji dari master salary_structures.
     *
     * Finance tidak lagi mengetik nominal satu per satu: sistem menghitung
     * dari master gaji + skor KPI bulan itu, membuat baris berstatus
     * 'rencana', lalu Finance tinggal mengoreksi bila perlu dan menekan
     * "Sudah Dibayar". Menjalankan ulang akan menimpa baris 'rencana' yang
     * sudah ada; baris 'dibayar' tetap dilewati.
     */
    public function generateRegister()
    {
        $scope = new \App\Services\Finance\FinanceScopeService();

        if (!$scope->canInput()) {
            return redirect()->back()->with('gagal', 'Anda tidak berhak menyusun payroll.');
        }

        $bulan = trim((string) ($this->request->getPost('bulan') ?? ''));
        if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) {
            return redirect()->back()->with('gagal', 'Bulan payroll tidak valid.');
        }

        // Unit di luar lingkup Finance tidak boleh ikut tersusun diam-diam.
        $allowedIds = array_map('intval', array_column(
            array_map('get_object_vars', $scope->resolveAllowedUnits()),
            'idunit'
        ));

        $unitIds = array_values(array_filter(array_map(
            'intval',
            (array) ($this->request->getPost('unit_ids') ?? [])
        )));

        foreach ($unitIds as $unitId) {
            if (!in_array($unitId, $allowedIds, true)) {
                return redirect()->back()->with('gagal', 'Unit tidak diperbolehkan.');
            }
        }

        try {
            $generator = new \App\Services\Payroll\PayrollGenerator();
            $hasil = $generator->generate($bulan, [
                'due_date'  => (string) ($this->request->getPost('due_date') ?? ''),
                'unit_ids'  => $unitIds,
                'overwrite' => true,
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll: generate register gagal: ' . $e->getMessage());
            return redirect()->back()->with('gagal', 'Payroll gagal disusun: ' . $e->getMessage());
        }

        return redirect()
            ->to(base_url('payroll') . '?bulan=' . $bulan)
            ->with('sukses', $this->pesanGenerate($hasil));
    }

    /** Ringkasan hasil generate dalam bahasa yang bisa langsung dibaca. */
    private function pesanGenerate(array $hasil): string
    {
        $bulanLabel = date('F Y', strtotime($hasil['bulan'] . '-01'));

        $pesan = sprintf(
            'Payroll %s disusun dari salary_structures: %d baris baru',
            $bulanLabel,
            $hasil['created']
        );

        if ($hasil['created'] > 0) {
            $pesan .= sprintf(' (total Rp %s)', number_format($hasil['total_nominal'], 0, ',', '.'));
        }

        if (($hasil['updated'] ?? 0) > 0) {
            $pesan .= sprintf(
                ', %d baris diperbarui (total Rp %s)',
                $hasil['updated'],
                number_format($hasil['updated_nominal'] ?? 0, 0, ',', '.')
            );
        }

        if ($hasil['skipped'] > 0) {
            $pesan .= sprintf(', %d dilewati karena sudah ada/sudah dibayar', $hasil['skipped']);
        }

        if (($hasil['dikecualikan'] ?? 0) > 0) {
            $excluded = array_values(array_filter($hasil['rows'], static function ($row) {
                return $row['status'] === 'excluded';
            }));
            $nama = array_slice(array_column($excluded, 'nama'), 0, 3);

            $pesan .= sprintf(
                ', %d tidak digaji karena tidak menerima gaji (%s%s)',
                $hasil['dikecualikan'],
                implode(', ', $nama),
                count($excluded) > 3 ? ', ...' : ''
            );
        }

        if (($hasil['dihapus'] ?? 0) > 0) {
            $pesan .= sprintf(', %d draft lama akun tidak digaji dihapus', $hasil['dihapus']);
        }

        if ($hasil['errors'] !== []) {
            $nama = array_slice(array_column($hasil['errors'], 'nama'), 0, 3);
            $pesan .= sprintf(
                ', %d gagal (%s)',
                count($hasil['errors']),
                implode(', ', $nama) . (count($hasil['errors']) > 3 ? ', ...' : '')
            );
        }

        if ($hasil['created'] === 0 && ($hasil['updated'] ?? 0) === 0) {
            return $pesan . '. Tidak ada angka baru yang perlu ditinjau.';
        }

        return $pesan . '. Tinjau nominalnya, lalu tandai yang sudah dibayar.';
    }

    /**
     * Koreksi satu baris register gaji (total / jatuh tempo / catatan).
     *
     * Baris yang sudah lunas dikunci: nominal dan jatuh temponya sudah
     * terpakai untuk memotong kasbon dan menghitung KPI, jadi mengubahnya
     * diam-diam akan membuat angka yang tercatat jadi tidak cocok.
     */
    public function updateRegister()
    {
        $scope = new \App\Services\Finance\FinanceScopeService();

        if (!$scope->canInput()) {
            return redirect()->back()->with('gagal', 'Anda tidak berhak mengubah payroll.');
        }

        $id       = (int) ($this->request->getPost('id') ?? 0);
        $total    = preg_replace('/[^0-9]/', '', (string) ($this->request->getPost('total') ?? ''));
        $dueDate  = trim((string) ($this->request->getPost('due_date') ?? ''));
        $notes    = trim((string) ($this->request->getPost('notes') ?? ''));

        if ($id <= 0) {
            return redirect()->back()->with('gagal', 'Data payroll tidak valid.');
        }
        if ($total === '' || $total === '0') {
            return redirect()->back()->with('gagal', 'Total gaji harus lebih dari nol.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) {
            return redirect()->back()->with('gagal', 'Tanggal jatuh tempo tidak valid.');
        }

        $model = new \App\Models\ModelFinancePayroll();
        $row   = $model->find($id);

        if (!$row) {
            return redirect()->back()->with('gagal', 'Data payroll tidak ditemukan.');
        }

        $allowedIds = array_map('intval', array_column(
            array_map('get_object_vars', $scope->resolveAllowedUnits()),
            'idunit'
        ));

        if (!in_array((int) $row->unit_id, $allowedIds, true)) {
            return redirect()->back()->with('gagal', 'Unit tidak diperbolehkan.');
        }

        if ($row->status === 'dibayar') {
            return redirect()->back()->with('gagal', 'Payroll yang sudah dibayar tidak bisa diubah.');
        }

        $model->updateRegister($id, [
            'total'    => (int) $total,
            'due_date' => $dueDate,
            'notes'    => $notes,
        ]);

        // Penyesuaian manual (potongan SP / bonus) mengikuti periode gaji
        // baris payroll, bukan tanggal bayar. Gaji November yang dibayar
        // 1 Desember tetap masuk periode 2026-11.
        // Satu baris per karyawan per periode per jenis; nominal 0 menghapus
        // baris jenis tersebut.
        $period = \App\Models\ModelFinancePayroll::periodeOf($row);
        $adjustmentModel = new \App\Models\ModelPayrollAdjustment();

        foreach (['potongan', 'bonus'] as $jenis) {
            $jumlah = (int) preg_replace('/[^0-9]/', '', (string) ($this->request->getPost($jenis) ?? ''));
            $keterangan = trim((string) ($this->request->getPost($jenis . '_keterangan') ?? ''));
            $existing = $adjustmentModel->forPeriod((int) $row->pegawai_id, $period, $jenis);

            if ($jumlah > 0) {
                $data = [
                    'unit_id'    => (int) $row->unit_id,
                    'jumlah'     => $jumlah,
                    'keterangan' => $keterangan !== '' ? $keterangan : null,
                    'created_by' => (int) session('ID_AKUN'),
                ];
                if ($existing) {
                    $adjustmentModel->update($existing->id, $data);
                } else {
                    $adjustmentModel->insert($data + [
                        'employee_id' => (int) $row->pegawai_id,
                        'period'      => $period,
                        'jenis'       => $jenis,
                    ]);
                }
            } elseif ($existing) {
                $adjustmentModel->delete($existing->id);
            }
        }

        return redirect()->back()->with('sukses', 'Perubahan payroll tersimpan.');
    }

    /**
     * DELETE
     */
    public function delete()
    {
        $id = $this->request->getPost('idkas_keluar');

        $locks = $this->getPayrollLocks();

        if (!empty($locks[(string) $id])) {
            return redirect()->back()
                ->with('gagal', 'Payroll ini sudah dikunci dan tidak dapat dihapus.');
        }

        $this->db->table('kas_keluar')
            ->where('idkas_keluar', $id)
            ->delete();

        return redirect()->to(base_url('payroll'))
            ->with('sukses', 'Data kas keluar berhasil dihapus.');
    }

    /**
     * Batalkan satu draft register gaji (`finance_payroll` status `rencana`).
     *
     * Baris `dibayar` adalah riwayat dan tidak boleh dihapus. Guard role,
     * scope unit, dan CSRF dipasang di route; method ini memvalidasi ulang
     * status baris sebelum service menghapusnya.
     */
    public function batalkanDraft()
    {
        $scope = new \App\Services\Finance\FinanceScopeService();

        if (! $scope->canInput()) {
            return redirect()->back()->with('gagal', 'Anda tidak berhak membatalkan payroll.');
        }

        $id = (int) ($this->request->getPost('id') ?? 0);
        if ($id <= 0) {
            return redirect()->back()->with('gagal', 'Data payroll tidak valid.');
        }

        $model = new \App\Models\ModelFinancePayroll();
        $row   = $model->find($id);

        if (! $row) {
            return redirect()->back()->with('gagal', 'Data payroll tidak ditemukan.');
        }

        $allowedIds = array_map('intval', array_column(
            array_map('get_object_vars', $scope->resolveAllowedUnits()),
            'idunit'
        ));

        if (! in_array((int) $row->unit_id, $allowedIds, true)) {
            return redirect()->back()->with('gagal', 'Unit tidak diperbolehkan.');
        }

        if (($row->status ?? '') !== 'rencana') {
            return redirect()->back()->with('gagal', 'Payroll yang sudah dibayar tidak bisa dibatalkan.');
        }

        try {
            (new \App\Services\Payroll\PayrollDraftService())->batalkan($id);
        } catch (\RuntimeException $e) {
            return redirect()->back()->with('gagal', $e->getMessage());
        }

        return redirect()->back()->with('sukses', 'Draft payroll berhasil dibatalkan.');
    }


    /**
     * Tandai satu baris payroll gaji (finance_payroll) sebagai sudah dibayar.
     */
    public function bayar()
    {
        $scope = new \App\Services\Finance\FinanceScopeService();

        if (!$scope->canInput()) {
            return redirect()->back()->with('gagal', 'Anda tidak berhak mengubah payroll.');
        }

        $id       = (int) ($this->request->getPost('id') ?? 0);
        $paidDate = (string) ($this->request->getPost('paid_date') ?? '');
        if ($paidDate === '') {
            $paidDate = date('Y-m-d');
        }

        if ($id <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $paidDate)) {
            return redirect()->back()->with('gagal', 'Data pembayaran tidak valid.');
        }

        $model = new \App\Models\ModelFinancePayroll();
        $row   = $model->find($id);

        if (!$row) {
            return redirect()->back()->with('gagal', 'Data payroll tidak ditemukan.');
        }

        $allowedIds = array_map('intval', array_column(
            array_map('get_object_vars', $scope->resolveAllowedUnits()),
            'idunit'
        ));

        if (!in_array((int) $row->unit_id, $allowedIds, true)) {
            return redirect()->back()->with('gagal', 'Unit tidak diperbolehkan.');
        }

        $model->update($id, [
            'paid_date' => $paidDate,
            'status'    => 'dibayar',
        ]);

        // Potong penuh sisa kasbon pegawai (idempotent per payroll).
        $potonganKasbon = 0;
        try {
            $service = new \App\Services\Finance\HutangPiutangService();
            $settle = $service->settleKasbonFromPayroll($id, (int) $row->pegawai_id, (int) $row->unit_id, (int) session('ID_AKUN'));
            if (!empty($settle['success'])) {
                $potonganKasbon = (int) ($settle['potongan'] ?? 0);
            }
        } catch (\Throwable $e) {
            log_message('error', 'Settlement kasbon payroll #' . $id . ' gagal: ' . $e->getMessage());
        }

        // Klik bayar ulang: settlement idempoten mengembalikan potongan 0.
        // Jangan hapus potongan kasbon yang sudah tercatat.
        if ($potonganKasbon === 0 && $row->status === 'dibayar') {
            $potonganKasbon = (int) ($row->potongan_kasbon ?? 0);
        }

        $totalBersih = (int) ($row->total ?? 0) - $potonganKasbon;
        $potonganLain = 0;
        $bonusLain = 0;
        // Periode penyesuaian mengikuti periode gaji, bukan tanggal bayar.
        $period = \App\Models\ModelFinancePayroll::periodeOf($row);
        try {
            $adjustmentModel = new \App\Models\ModelPayrollAdjustment();
            $potonganLain = (int) $adjustmentModel->totalForPeriod((int) $row->pegawai_id, $period, \App\Models\ModelPayrollAdjustment::POTONGAN);
            $bonusLain = (int) $adjustmentModel->totalForPeriod((int) $row->pegawai_id, $period, \App\Models\ModelPayrollAdjustment::BONUS);
        } catch (\Throwable $e) {
            log_message('error', 'Penyesuaian payroll #' . $id . ' gagal dibaca: ' . $e->getMessage());
        }

        $totalBersih = max(0, $totalBersih - $potonganLain + $bonusLain);
        $model->update($id, [
            'potongan_kasbon' => $potonganKasbon,
            'potongan_lain'   => $potonganLain,
            'bonus_lain'      => $bonusLain,
            'total_bersih'    => $totalBersih,
        ]);

        // Distribusi gaji HO di-cache per periode; tanpa ini panel dan invoice
        // masih memakai snapshot sebelum pembayaran sampai TTL 5 menit habis.
        \App\Services\Payroll\HoSalaryDistributionService::invalidateCache(
            $period
        );

        $pesan = 'Payroll ditandai sudah dibayar (' . $paidDate . ').';
        if ($potonganKasbon > 0) {
            $pesan .= ' Potongan kasbon: Rp ' . number_format($potonganKasbon, 0, ',', '.') . '.';
        }
        if ($potonganLain > 0) {
            $pesan .= ' Potongan lain: Rp ' . number_format($potonganLain, 0, ',', '.') . '.';
        }
        if ($bonusLain > 0) {
            $pesan .= ' Bonus: Rp ' . number_format($bonusLain, 0, ',', '.') . '.';
        }

        return redirect()->back()->with('sukses', $pesan);
    }
}