<?php

namespace App\Controllers;

use App\Models\ModelPhone;
use App\Models\ModelPelanggan;
use App\Models\ModelPenilaianKPI;
use App\Models\ModelAuth;
use App\Models\ModelTemplatePenilaian;
use App\Models\ModelTemplateKpi;
use App\Models\ModelPenilaian;
use App\Models\ModelPenjualan;
use App\Models\ModelPresensi;
use App\Models\ModelDetailPenjualan;
use App\Models\ModelPenilaianDetail;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

class PenilaianKPI extends BaseController
{
    /** Jabatan HO yang boleh membuka KPI Saya: Kepala Divisi (43) & Multimedia (44). */
    private const JABATAN_HO_KPI_SAYA = [43, 44];

    protected $AuthModel;
    protected $TemplatePenilaianModel;
    protected $PenilaianKPIModel;
    protected $TemplateKpiModel;
    protected $PenilaianModel;
    protected $PenjualanModel;
    protected $PresensiModel;
    protected $DetailPenjualanModel;
    protected $PenilaianDetailModel;
    protected $db;

    public function __construct()
    {
        $this->AuthModel = new ModelAuth();
        $this->TemplatePenilaianModel = new ModelTemplatePenilaian();
        $this->PenilaianKPIModel = new ModelPenilaianKPI();
        $this->TemplateKpiModel = new ModelTemplateKpi();
        $this->PenilaianModel = new ModelPenilaian();
        $this->PenjualanModel = new ModelPenjualan();
        $this->PresensiModel = new ModelPresensi();
        $this->DetailPenjualanModel = new ModelDetailPenjualan();
        $this->PenilaianDetailModel = new ModelPenilaianDetail();
        $this->db = \Config\Database::connect();
    }

    public function index()
    {
        // Otorisasi: hanya pegawai dalam scope yang bisa dilihat/dievaluasi.
        // Pegawai biasa hanya melihat/mengisi KPI-nya sendiri (read-only).
        $me       = $this->AuthModel->getById((int)session()->get('ID_AKUN'));
        $myId     = (int)($me->ID_AKUN ?? 0);
        $akunList = $this->scopedEmployeeList($me);

        $pegawai_id = (int)($this->request->getGet('pegawai_idpegawai') ?: $myId);

        // Validasi scope: kalau target di luar jangkauan, arahkan ke diri sendiri.
        $pegawaiTarget = $this->AuthModel->getById($pegawai_id);
        if (!$pegawaiTarget || (int)$pegawaiTarget->STATUS_PEGAWAI !== 1 || !$this->isInScope($me, $pegawaiTarget)) {
            $pegawai_id = $myId;
        }

        $templatekpi = [];
        $skorMap = [];
        $isUpdate = false;

        $levelList = [];
        $templateIdList = [];
        $unitId = null;

        $penilaianKPIList = [];
        $kpiExistingMap = [];
        $idpenilaianList = [];
        $prefillList = [];

        if ($pegawai_id) {
            $pegawai = $this->AuthModel->getById($pegawai_id);

            if ($pegawai && isset($pegawai->ID_JABATAN)) {
                $unitId = $pegawai->unit_idunit ?? null;

                $templatekpi = $this->TemplateKpiModel->getByJabatan($pegawai->ID_JABATAN);

                foreach ($templatekpi as $i => $tpl) {
                    $levelList[$i] = $tpl->level;
                    $templateIdList[$i] = $tpl->idtemplate_kpi;
                }

                $tanggalPenilaian = $this->request->getGet('tanggal_penilaian_kpi') ?? date('Y-m-d');
                $bulan = date('m', strtotime($tanggalPenilaian));
                $tahun = date('Y', strtotime($tanggalPenilaian));
                $startDate = date('Y-m-01', strtotime("$tahun-$bulan-01"));
                $endDate = date('Y-m-t', strtotime("$tahun-$bulan-01"));

                $penilaianKPIList = $this->PenilaianKPIModel
                    ->where('pegawai_idpegawai', $pegawai_id)
                    ->where('tanggal_penilaian_kpi >=', $startDate)
                    ->where('tanggal_penilaian_kpi <=', $endDate)
                    ->findAll();

                foreach ($penilaianKPIList as $p) {
                    $kpiExistingMap[$p->template_kpi_idtemplate_kpi] = $p;
                    $idpenilaianList[] = $p->idpenilaian_kpi;

                    $skorMap[$p->template_kpi_idtemplate_kpi]['realisasi'] = $p->realisasi ?? '';
                    $skorMap[$p->template_kpi_idtemplate_kpi]['score'] = $p->score ?? '';

                    $unitId = $p->unit_idunit ?? $unitId;
                }

                foreach ($templatekpi as $tpl) {
                    $templateId = $tpl->idtemplate_kpi;
                    $existing = $kpiExistingMap[$templateId] ?? null;

                    $prefillList[$templateId] = [
                        'idpenilaian_kpi' => $existing->idpenilaian_kpi ?? '',
                        'realisasi'       => $existing->realisasi ?? '',
                        'level'           => $existing->level ?? $tpl->level,
                        'score'           => $existing->score ?? '',
                    ];
                }

                $isUpdate = !empty($templatekpi);
                foreach ($templatekpi as $tpl) {
                    if (!isset($kpiExistingMap[$tpl->idtemplate_kpi])) {
                        $isUpdate = false;
                        break;
                    }
                }

                $bulanIni = date('Y-m-01');
                $bulanAkhir = date('Y-m-t');

                $omsetResult = $this->PenjualanModel
                    ->selectSum('total_penjualan')
                    ->where('sales_by', $pegawai_id)
                    ->where('tanggal >=', $bulanIni)
                    ->where('tanggal <=', $bulanAkhir)
                    ->first();
                $skorMap['Penjualan(Omzet)']['realisasi'] = $omsetResult->total_penjualan ?? 0;

                $onTimeResult = $this->PresensiModel
                    ->countOnTimeAbsensiPerBulan($pegawai_id, $startDate, $endDate);
                $skorMap['Kedisiplinan']['realisasi'] = $onTimeResult->total_ontime ?? 0;

                $absensiResult = $this->PresensiModel
                    ->countAbsensiPerBulan($pegawai_id, $startDate, $endDate);
                $skorMap['Kehadiran']['realisasi'] = $absensiResult->total_absensi ?? 0;

                $groomingResult = $this->PresensiModel
                    ->countGrooming($pegawai_id, $startDate, $endDate);
                $skorMap['Grooming']['realisasi'] = $groomingResult->total_grooming ?? 0;

                $categoryResult = $this->DetailPenjualanModel
                    ->countByCategory(2, $startDate, $endDate);
                $skorMap['Up-selling dan Cross-selling']['realisasi'] = $categoryResult->total_category ?? 0;

                $jumlahByTemplate = $this->PenilaianKPIModel->getJumlahByTemplateKPI($pegawai_id);
                foreach ($jumlahByTemplate as $row) {
                    $skorMap[$row->template_kpi]['realisasi'] = $row->jumlah;
                }
            }
        }

        $data = [
            'penilaiankpi' => $penilaianKPIList,
            'akun' => $akunList,
            'pegawai_idpegawai' => $pegawai_id,
            'unit_idunit' => $unitId,
            'templatekpi' => $templatekpi,
            'skorMap' => $skorMap,
            'isUpdate' => $isUpdate,
            'levelList' => $levelList,
            'templateIdList' => $templateIdList,
            'prefillList' => $prefillList,
            'idpenilaianList' => $idpenilaianList,
            'kpiExistingMap' => $kpiExistingMap,
            'body' => 'penilaian/penilaian_kpi',
        ];

        return view('template', $data);
    }

    /**
     * Halaman Penilaian KPI (modern, config-driven).
     *
     * Menentukan scope pegawai berdasarkan role yang login, lalu
     * menampilkan daftar pegawai yang berada dalam scope tsb.
     */
    public function kpi_index()
    {
        $me      = $this->AuthModel->getById((int)session()->get('ID_AKUN'));
        $myRole  = (int)($me->ID_JABATAN ?? 0);
        $myUnit  = (int)($me->ID_UNIT ?? 0);
        $myId    = (int)($me->ID_AKUN ?? 0);

        $bulan = (int)($this->request->getGet('bulan') ?: date('m'));
        $tahun = (int)($this->request->getGet('tahun') ?: date('Y'));

        // Scope unit (role yang bisa lintas unit => null = semua unit)
        $scopeUnits = $this->getScopeUnits($myRole, $myUnit, $myId);
        $allowedUnits = $this->getAllowedUnits($myRole, $myUnit);

        // Daftar pegawai dalam scope
        $builder = $this->db->table('akun a')
            ->select('a.ID_AKUN, a.ID_JABATAN, a.ID_UNIT, a.NAMA_AKUN, j.NAMA_JABATAN, u.NAMA_UNIT')
            ->join('jabatan j', 'j.ID_JABATAN = a.ID_JABATAN', 'left')
            ->join('unit u', 'u.idunit = a.ID_UNIT', 'left')
            ->where('a.STATUS_PEGAWAI', 1)
            ->groupStart()
            ->where('a.deleted', null)
            ->orWhere('a.deleted', 0)
            ->groupEnd();

        // Filter target berdasarkan matriks evaluator, plus izinkan target HQ lintas unit.
        $allowedTargets = \App\Services\Kpi\EvaluatorAuthorizationService::allowedTargetJabatans($myRole, $myUnit);

        if (in_array($myRole, [1, 2], true)) {
            // Admin root / Direktur: semua pegawai, semua unit.
        } elseif (!empty($allowedTargets)) {
            $builder->whereIn('a.ID_JABATAN', $allowedTargets);

            if ($scopeUnits !== null) {
                $hqTargets = array_values(array_filter(
                    $allowedTargets,
                    fn($j) => \App\Services\Kpi\EvaluatorAuthorizationService::isHqTargetJabatan((int)$j)
                ));

                // CS (42) hanya boleh dinilai Admin/Kasir & Kepala Toko di Unit 1.
                if (in_array($myRole, [35, 41], true) && $myUnit !== 1) {
                    $hqTargets = array_values(array_filter(
                        $hqTargets,
                        fn($j) => (int)$j !== 42
                    ));
                }

                if (!empty($hqTargets)) {
                    $builder->groupStart()
                        ->whereIn('a.ID_UNIT', $scopeUnits)
                        ->orWhereIn('a.ID_JABATAN', $hqTargets)
                        ->groupEnd();
                } else {
                    $builder->whereIn('a.ID_UNIT', $scopeUnits);
                }
            }
        } else {
            // Pegawai/team tanpa target evaluasi: hanya dirinya sendiri.
            $builder->where('a.ID_AKUN', (int)session()->get('ID_AKUN'));
        }

        $list_karyawan = $builder->orderBy('a.ID_UNIT', 'ASC')->orderBy('a.ID_JABATAN', 'ASC')->get()->getResultArray();

        $units = $this->db->table('unit')->orderBy('idunit', 'ASC')->get()->getResultArray();

        return view('template', [
            'list_karyawan' => $list_karyawan,
            'units'         => $units,
            'bulan'         => $bulan,
            'tahun'         => $tahun,
            'myRole'        => $myRole,
            'myUnit'        => $myUnit,
            'body'          => 'penilaian/kpi_index',
        ]);
    }

    /**
     * Detail KPI pegawai (server-side authorization).
     * Memastikan pegawai berada dalam scope evaluator yang login.
     */
    public function kpi_detail(int $id)
    {
        $me     = $this->AuthModel->getById((int)session()->get('ID_AKUN'));
        $myRole = (int)($me->ID_JABATAN ?? 0);
        $myUnit = (int)($me->ID_UNIT ?? 0);

        $target = $this->AuthModel->getById((int)$id);
        if (!$target || (int)$target->STATUS_PEGAWAI !== 1) {
            return redirect()->to('/penilaian/kpi')->with('error', 'Pegawai tidak ditemukan.');
        }

        // Authorization: apakah pegawai dalam scope evaluator
        if (!$this->isInScope($me, $target)) {
            return redirect()->to('/penilaian/kpi')->with('error', 'Anda tidak berhak mengakses KPI pegawai tersebut.');
        }

        $bulan = (int)($this->request->getGet('bulan') ?: date('m'));
        $tahun = (int)($this->request->getGet('tahun') ?: date('Y'));

        $kpiService = new \App\Services\Kpi\KpiCalculationService();
        $kpi = $kpiService->calculateForSalary((int)$target->ID_AKUN, (string)$bulan, (string)$tahun, 'penilaian_kinerja');

        $jabatanRow = $this->db->table('jabatan')
            ->where('ID_JABATAN', (int)$target->ID_JABATAN)->get()->getRow();
        $namaJabatan = $jabatanRow ? $jabatanRow->NAMA_JABATAN : 'Pegawai';

        // Komponen manual harian (generik, >1 KPI manual didukung) utk grid input harian.
        $manualGrid = (new \App\Services\Kpi\ManualGridService())
            ->components((int)$target->ID_AKUN, (int)$me->ID_AKUN, $bulan, $tahun);

        // Tandai komponen manual vs otomatis berdasarkan kpi_components.
        // KONTROL_ASET kini dihitung OTOMATIS dari data aset (bukan input manual).
        $manualCodes = (new \App\Models\ModelKpiComponent())
            ->where('type', 'manual')->findAll();
        $manualNameSet = [];
        foreach ($manualCodes as $c) {
            if ($c->code === 'KONTROL_ASET') {
                continue;
            }
            $manualNameSet[$c->name] = true;
        }

        $canEvaluate = !empty($manualGrid);

        // Customer Satisfaction Supervisor (manual 0-100) — opsi input bulanan.
        $supervisorSvc = new \App\Services\Kpi\SupervisorKpiService();
        $canEvaluateCs = (int)($target->ID_JABATAN ?? 0) === 40
            && \App\Services\Kpi\EvaluatorAuthorizationService::canEvaluateComponent(
                (int)$me->ID_AKUN,
                (int)$target->ID_AKUN,
                'CUSTOMER_SATISFACTION'
            );
        $csCodeSet = [];
        $csComp = (new \App\Models\ModelKpiComponent())->where('code', 'CUSTOMER_SATISFACTION')->first();
        if ($csComp) {
            $csCodeSet[$csComp->code] = $csComp->name;
        }
        $csValue = $canEvaluateCs ? $supervisorSvc->customerSatisfaction((int)$target->ID_AKUN, (int)$target->ID_UNIT, (int)$bulan, (int)$tahun) : null;

        // KPI manual bulanan Manager (jabatan 34): Improvement & Reporting.
        $managerManual = [];
        if ((int)($target->ID_JABATAN ?? 0) === 34) {
            $managerSvc = new \App\Services\Kpi\ManagerKpiService();
            $managerCompModel = new \App\Models\ModelKpiComponent();
            foreach (['IMPROVEMENT_PERUSAHAAN', 'REPORTING_GOVERNANCE'] as $mCode) {
                $mComp = $managerCompModel->where('code', $mCode)->first();
                if (!$mComp) {
                    continue;
                }
                $managerManual[] = [
                    'code'         => $mCode,
                    'name'         => $mComp->name,
                    'value'        => $managerSvc->manualValue((int)$target->ID_AKUN, $mCode, $bulan, $tahun),
                    'can_evaluate' => \App\Services\Kpi\EvaluatorAuthorizationService::canEvaluateComponent(
                        (int)$me->ID_AKUN,
                        (int)$target->ID_AKUN,
                        $mCode
                    ),
                ];
            }
        }

        return view('template', [
            'target'        => $target,
            'namaJabatan'   => $namaJabatan,
            'jabatan'       => $kpi['jabatan'],
            'kpi'           => $kpi,
            'manualNameSet' => $manualNameSet,
            'manualGrid'    => $manualGrid,
            'canEvaluate'   => $canEvaluate,
            'canEvaluateCs' => $canEvaluateCs,
            'csCodeSet'     => $csCodeSet,
            'csNameSet'     => array_flip($csCodeSet),
            'csValue'       => $csValue,
            'managerManual' => $managerManual,
            'bulan'         => $bulan,
            'tahun'         => $tahun,
            'body'          => 'penilaian/kpi_detail',
        ]);
    }

    /**
     * Simpan skor harian KPI manual (1-5) per tanggal — endpoint grid harian.
     * Mendukung banyak komponen manual sekaligus (>1 KPI manual).
     * Otorisasi: target dalam scope + evaluator berwenang per komponen.
     */
    public function save_manual_daily()
    {
        $evaluatorId = (int)session()->get('ID_AKUN');
        $employeeId  = (int)$this->request->getPost('employee_id');
        $bulan       = (int)($this->request->getPost('bulan') ?: date('m'));
        $tahun       = (int)($this->request->getPost('tahun') ?: date('Y'));
        $tanggal     = (int)($this->request->getPost('tanggal') ?? 0);
        $scores      = (array)$this->request->getPost('komponen');

        $back = '/penilaian/kpi/detail/' . $employeeId . '?bulan=' . $bulan . '&tahun=' . $tahun;

        $me     = $this->AuthModel->getById($evaluatorId);
        $target = $this->AuthModel->getById($employeeId);

        if (!$target || (int)$target->STATUS_PEGAWAI !== 1) {
            return redirect()->to($back)->with('error', 'Pegawai tidak ditemukan.');
        }

        if (!$me || !$this->isInScope($me, $target)) {
            return redirect()->to($back)->with('error', 'Anda tidak berhak menilai KPI pegawai tersebut.');
        }

        $result = (new \App\Services\Kpi\ManualGridService())
            ->saveDailyRatings($evaluatorId, $employeeId, $bulan, $tahun, $tanggal, $scores);

        if (!empty($result['errors'])) {
            return redirect()->to($back)->with('error', implode(' ', $result['errors']));
        }

        if ($result['saved'] > 0) {
            return redirect()->to($back)->with('success', $result['saved'] . ' skor harian berhasil disimpan.');
        }

        return redirect()->to($back)->with('error', 'Tidak ada nilai yang dipilih untuk disimpan.');
    }

    /*
     * ─────────────────────────────────────────────────────────────────────────
     * ASSET MASTER — Baseline Aset (Finance / Root / Direktur / Manager)
     * ─────────────────────────────────────────────────────────────────────────
     * CRUD baseline aset (unit, nama, kode, quantity, aktif/nonaktif, keterangan).
     * Quantity master TIDAK pernah berubah otomatis hasil audit.
     */

    private function isAssetMasterManager(): bool
    {
        return in_array((int)session()->get('ID_JABATAN'), [0, 1, 2, 34], true);
    }

    private function readAsetFilter(?array $scope, array $unitCodes, int $fallbackUnit, int $fallbackDari): array
    {
        $filterUnit = (int)$this->request->getPost('filter_unit');
        if ($filterUnit !== 0 && ($scope !== null && !in_array($filterUnit, $scope, true))) {
            $filterUnit = $fallbackUnit;
        }

        $filterDari = (int)$this->request->getPost('filter_dari');
        if ($filterDari !== 0 && !isset($unitCodes[$filterDari])) {
            $filterDari = $fallbackDari;
        }

        $filterQ = trim((string)$this->request->getPost('q'));

        return [$filterUnit, $filterDari, $filterQ];
    }

    private function buildAsetBack(int $filterUnit, int $filterDari, string $filterQ): string
    {
        $back = '/penilaian/kpi/aset_master?unit=' . $filterUnit;
        if ($filterDari !== 0) {
            $back .= '&dari=' . $filterDari;
        }
        if ($filterQ !== '') {
            $back .= '&q=' . rawurlencode($filterQ);
        }

        return $back;
    }

    public function aset_master_index()
    {
        if (!$this->isAssetMasterManager()) {
            return redirect()->to('/penilaian/kpi')->with('error', 'Anda tidak berhak mengakses Asset Master.');
        }

        $svc = new \App\Services\Kpi\AsetKpiService();
        $myRole = (int)session()->get('ID_JABATAN');
        $myUnit = (int)session()->get('ID_UNIT');
        $myId = (int)session()->get('ID_AKUN');
        $scope = $svc->scopeUnits($myRole, $myUnit, $myId);

        $db = \Config\Database::connect();
        $units = $db->table('unit')
            ->select('idunit, NAMA_UNIT AS unit_name')
            ->orderBy('idunit', 'ASC')
            ->get()
            ->getResultObject();
        $unitList = [];

        foreach ($units as $u) {
            $unitId = (int) $u->idunit;

            if ($scope === null || in_array($unitId, $scope, true)) {
                $unitList[$unitId] = $u->unit_name ?? ('Unit ' . $unitId);
            }
        }

        $unitGet = $this->request->getGet('unit');
        $unitId = ($unitGet !== null && $unitGet !== '') ? (int)$unitGet : $myUnit;
        if ($unitId !== 0 && !isset($unitList[$unitId])) {
            $unitId = $scope === null ? (int)array_key_first($unitList) : ($scope[0] ?? 0);
        }

        $dariGet = $this->request->getGet('dari');
        $dariId = ($dariGet !== null && $dariGet !== '') ? (int)$dariGet : 0;
        if ($dariId !== 0 && !isset($unitList[$dariId])) {
            $dariId = 0;
        }

        $assets = $svc->masterAssetsWithLastAudit($unitId, $dariId);

        $searchQ = trim((string)$this->request->getGet('q'));

        return view('template', [
            'myRole' => $myRole,
            'myUnit' => $myUnit,
            'scope' => $scope,
            'unitList' => $unitList,
            'unitId' => $unitId,
            'dariId' => $dariId,
            'assets' => $assets,
            'unitCodes' => $svc->unitCodes(),
            'searchQ' => $searchQ,
            'canDelete' => in_array($myRole, [0, 1, 2], true),
            'body' => 'penilaian/aset_master',
        ]);
    }

    public function aset_master_insert()
    {
        if (!$this->isAssetMasterManager()) {
            return redirect()->to('/penilaian/kpi')->with('error', 'Anda tidak berhak mengoperasikan Asset Master.');
        }

        $svc = new \App\Services\Kpi\AsetKpiService();
        $myRole = (int)session()->get('ID_JABATAN');
        $myId = (int)session()->get('ID_AKUN');
        $myUnit = (int)session()->get('ID_UNIT');
        $scope = $svc->scopeUnits($myRole, $myUnit, $myId);

        $unitId = (int)$this->request->getPost('unit');
        if ($unitId < 1 || ($scope !== null && !in_array($unitId, $scope, true))) {
            return redirect()->to('/penilaian/kpi/aset_master')->with('error', 'Unit tidak valid / di luar scope Anda.');
        }

        $dariUnit = (int)$this->request->getPost('dari');
        $unitCodes = $svc->unitCodes();
        if ($dariUnit < 1 || !isset($unitCodes[$dariUnit])) {
            return redirect()->to('/penilaian/kpi/aset_master')->with('error', 'Asal barang (dari unit) tidak valid.');
        }

        $result = $svc->addMaster(
            $unitId,
            $dariUnit,
            (string)$this->request->getPost('asset'),
            (int)($this->request->getPost('quantity') ?: 1),
            $myId,
            (string)($this->request->getPost('keterangan') ?: ''),
            $this->request->getPost('harga') !== '' ? (float)$this->request->getPost('harga') : null,
            (string)($this->request->getPost('kode_aset') ?: '')
        );

        [$filterUnit, $filterDari, $filterQ] = $this->readAsetFilter(
            $scope,
            $unitCodes,
            $unitId,
            $dariUnit
        );
        $back = $this->buildAsetBack($filterUnit, $filterDari, $filterQ);
        if (!$result['success']) {
            return redirect()->to($back)->with('error', implode(' ', $result['errors']));
        }
        return redirect()->to($back)->with('success', 'Aset master ' . $result['data']->kode_aset . ' (' . $result['data']->asset . ') berhasil ditambahkan.');
    }

    public function aset_master_update()
    {
        if (!$this->isAssetMasterManager()) {
            return redirect()->to('/penilaian/kpi')->with('error', 'Anda tidak berhak mengoperasikan Asset Master.');
        }

        $svc = new \App\Services\Kpi\AsetKpiService();
        $myRole = (int)session()->get('ID_JABATAN');
        $myId = (int)session()->get('ID_AKUN');
        $myUnit = (int)session()->get('ID_UNIT');
        $scope = $svc->scopeUnits($myRole, $myUnit, $myId);

        $id = (int)$this->request->getPost('id');
        $unitId = (int)$this->request->getPost('unit');
        if ($unitId < 1 || ($scope !== null && !in_array($unitId, $scope, true))) {
            return redirect()->to('/penilaian/kpi/aset_master')->with('error', 'Unit tidak valid / di luar scope Anda.');
        }

        $dariUnit = (int)$this->request->getPost('dari');
        $unitCodes = $svc->unitCodes();
        if ($dariUnit < 1 || !isset($unitCodes[$dariUnit])) {
            return redirect()->to('/penilaian/kpi/aset_master')->with('error', 'Asal barang (dari unit) tidak valid.');
        }

        $result = $svc->updateMaster(
            $id,
            $unitId,
            $dariUnit,
            (string)$this->request->getPost('asset'),
            (string)($this->request->getPost('kode_aset') ?: ''),
            (int)($this->request->getPost('quantity') ?: 1),
            (string)($this->request->getPost('keterangan') ?: ''),
            $this->request->getPost('harga') !== '' ? (float)$this->request->getPost('harga') : null
        );

        [$filterUnit, $filterDari, $filterQ] = $this->readAsetFilter(
            $scope,
            $unitCodes,
            $unitId,
            $dariUnit
        );
        $back = $this->buildAsetBack($filterUnit, $filterDari, $filterQ);
        if (!$result['success']) {
            return redirect()->to($back)->with('error', implode(' ', $result['errors']));
        }
        return redirect()->to($back)->with('success', 'Aset master berhasil diperbarui.');
    }

    public function aset_master_toggle()
    {
        if (!$this->isAssetMasterManager()) {
            return redirect()->to('/penilaian/kpi')->with('error', 'Anda tidak berhak mengoperasikan Asset Master.');
        }

        $svc = new \App\Services\Kpi\AsetKpiService();
        $myRole = (int)session()->get('ID_JABATAN');
        $myId = (int)session()->get('ID_AKUN');
        $myUnit = (int)session()->get('ID_UNIT');
        $scope = $svc->scopeUnits($myRole, $myUnit, $myId);
        $id = (int)$this->request->getPost('id');
        $active = (int)$this->request->getPost('active') === 1;
        $unitId = (int)$this->request->getPost('unit');

        $result = $svc->toggleMaster($id, $active);
        [$filterUnit, $filterDari, $filterQ] = $this->readAsetFilter($scope, $svc->unitCodes(), $unitId, 0);
        $back = $this->buildAsetBack($filterUnit, $filterDari, $filterQ);
        if (!$result['success']) {
            return redirect()->to($back)->with('error', implode(' ', $result['errors']));
        }
        return redirect()->to($back)->with('success', 'Status aset berhasil diubah.');
    }

    public function aset_master_delete()
    {
        if (!$this->isAssetMasterManager()) {
            return redirect()->to('/penilaian/kpi')->with('error', 'Anda tidak berhak mengoperasikan Asset Master.');
        }

        $svc = new \App\Services\Kpi\AsetKpiService();
        $myRole = (int)session()->get('ID_JABATAN');
        $myId = (int)session()->get('ID_AKUN');
        $myUnit = (int)session()->get('ID_UNIT');
        $scope = $svc->scopeUnits($myRole, $myUnit, $myId);
        $id = (int)$this->request->getPost('id');
        $unitId = (int)$this->request->getPost('unit');

        // Hanya Finance / root / Direktur yang boleh hapus.
        if (!in_array($myRole, [0, 1, 2], true)) {
            return redirect()->to('/penilaian/kpi/aset_master?unit=' . $unitId)->with('error', 'Hanya Finance yang dapat menghapus aset master.');
        }

        $result = $svc->deleteMaster($id);
        [$filterUnit, $filterDari, $filterQ] = $this->readAsetFilter($scope, $svc->unitCodes(), $unitId, 0);
        $back = $this->buildAsetBack($filterUnit, $filterDari, $filterQ);
        if (!$result['success']) {
            return redirect()->to($back)->with('error', implode(' ', $result['errors']));
        }
        return redirect()->to($back)->with('success', 'Aset master berhasil dihapus.');
    }

    /*
     * ─────────────────────────────────────────────────────────────────────────
     * KONTROL ASET — Audit Bulanan (Admin/Root/Direktur/SPV)
     * ─────────────────────────────────────────────────────────────────────────
     * Audit per unit per bulan: quantity_ditemukan, kondisi (informasi),
     * perawatan (TERAWAT/TIDAK_TERAWAT), keterangan. Wajib lengkap + FINAL.
     */

    private function isKontrolManager(): bool
    {
        return in_array((int)session()->get('ID_JABATAN'), [0, 1, 2, 40], true);
    }

    public function kontrol_aset_index()
    {
        if (!$this->isKontrolManager()) {
            return redirect()->to('/penilaian/kpi')->with('error', 'Anda tidak berhak mengakses Kontrol Aset.');
        }

        $svc = new \App\Services\Kpi\AsetKpiService();
        $myRole = (int)session()->get('ID_JABATAN');
        $myUnit = (int)session()->get('ID_UNIT');
        $myId = (int)session()->get('ID_AKUN');
        $scope = $svc->scopeUnits($myRole, $myUnit, $myId);

        $bulan = (int)($this->request->getGet('bulan') ?: date('m'));
        $tahun = (int)($this->request->getGet('tahun') ?: date('Y'));

        $db = \Config\Database::connect();
        $units = $db->table('unit')
            ->select('idunit, NAMA_UNIT AS unit_name')
            ->orderBy('idunit', 'ASC')
            ->get()
            ->getResultObject();
        $unitList = [];
        foreach ($units as $u) {
            $unitId = (int) $u->idunit;

            if ($scope === null || in_array($unitId, $scope, true)) {
                $unitList[$unitId] = $u->unit_name ?? ('Unit ' . $unitId);
            }
        }

        $unitId = (int)($this->request->getGet('unit') ?: $myUnit);
        if (!isset($unitList[$unitId])) {
            $unitId = $scope[0] ?? 0;
        }

        $data = $unitId ? $svc->controlData($unitId, $bulan, $tahun) : ['assets' => [], 'periode' => null, 'summary' => []];

        return view('template', [
            'myUnit' => $myUnit,
            'scope' => $scope,
            'unitList' => $unitList,
            'unitId' => $unitId,
            'bulan' => str_pad((string)$bulan, 2, '0', STR_PAD_LEFT),
            'tahun' => $tahun,
            'assets' => $data['assets'],
            'periode' => $data['periode'],
            'summary' => $data['summary'],
            'kondisiList' => \App\Services\Kpi\AsetKpiService::KONDISI_LIST,
            'perawatanList' => \App\Services\Kpi\AsetKpiService::PERAWATAN_LIST,
            'body' => 'penilaian/kontrol_aset',
        ]);
    }

    public function kontrol_aset_save()
    {
        if (!$this->isKontrolManager()) {
            return redirect()->to('/penilaian/kpi')->with('error', 'Anda tidak berhak mengoperasikan Kontrol Aset.');
        }

        $svc = new \App\Services\Kpi\AsetKpiService();
        $myRole = (int)session()->get('ID_JABATAN');
        $myId = (int)session()->get('ID_AKUN');
        $myUnit = (int)session()->get('ID_UNIT');
        $scope = $svc->scopeUnits($myRole, $myUnit, $myId);

        $unitId = (int)$this->request->getPost('unit');
        if ($unitId < 1 || ($scope !== null && !in_array($unitId, $scope, true))) {
            return redirect()->to('/penilaian/kpi/kontrol_aset')->with('error', 'Unit tidak valid / di luar scope Anda.');
        }

        $bulan = (int)$this->request->getPost('bulan');
        $tahun = (int)$this->request->getPost('tahun');
        $tanggal = (string)($this->request->getPost('tanggal_audit') ?: sprintf('%04d-%02d-%02d', $tahun, $bulan, min(date('j'), cal_days_in_month(CAL_GREGORIAN, $bulan, $tahun))));
        $rows = (array)$this->request->getPost('aset');

        $result = $svc->saveControl($unitId, $bulan, $tahun, $tanggal, $myId, $rows);
        $back = '/penilaian/kpi/kontrol_aset?unit=' . $unitId . '&bulan=' . str_pad((string)$bulan, 2, '0', STR_PAD_LEFT) . '&tahun=' . $tahun;

        if (!empty($result['errors'])) {
            return redirect()->to($back)->with('error', implode(' ', array_slice($result['errors'], 0, 3)));
        }
        if ($result['saved'] > 0) {
            return redirect()->to($back)->with('success', 'Draft audit ' . $result['saved'] . ' aset berhasil disimpan.');
        }
        return redirect()->to($back)->with('error', 'Tidak ada aset yang disimpan.');
    }

    public function kontrol_aset_finalize()
    {
        if (!$this->isKontrolManager()) {
            return redirect()->to('/penilaian/kpi')->with('error', 'Anda tidak berhak mengoperasikan Kontrol Aset.');
        }

        $svc = new \App\Services\Kpi\AsetKpiService();
        $myRole = (int)session()->get('ID_JABATAN');
        $myId = (int)session()->get('ID_AKUN');
        $myUnit = (int)session()->get('ID_UNIT');
        $scope = $svc->scopeUnits($myRole, $myUnit, $myId);

        $unitId = (int)$this->request->getPost('unit');
        if ($unitId < 1 || ($scope !== null && !in_array($unitId, $scope, true))) {
            return redirect()->to('/penilaian/kpi/kontrol_aset')->with('error', 'Unit tidak valid / di luar scope Anda.');
        }

        $bulan = (int)$this->request->getPost('bulan');
        $tahun = (int)$this->request->getPost('tahun');
        $tanggal = (string)($this->request->getPost('tanggal_audit') ?: sprintf('%04d-%02d-%02d', $tahun, $bulan, min(date('j'), cal_days_in_month(CAL_GREGORIAN, $bulan, $tahun))));

        $result = $svc->finalizeControl($unitId, $bulan, $tahun, $tanggal, $myId);
        $back = '/penilaian/kpi/kontrol_aset?unit=' . $unitId . '&bulan=' . str_pad((string)$bulan, 2, '0', STR_PAD_LEFT) . '&tahun=' . $tahun;

        if (!$result['success']) {
            return redirect()->to($back)->with('error', implode(' ', $result['errors']));
        }
        return redirect()->to($back)->with('success', 'Audit berhasil FINAL — KPI KONTROL_ASET akan dihitung.');
    }

    public function kontrol_aset_reopen()
    {
        if (!$this->isKontrolManager()) {
            return redirect()->to('/penilaian/kpi')->with('error', 'Anda tidak berhak mengoperasikan Kontrol Aset.');
        }

        $svc = new \App\Services\Kpi\AsetKpiService();
        $myRole = (int)session()->get('ID_JABATAN');
        $myUnit = (int)session()->get('ID_UNIT');
        $myId = (int)session()->get('ID_AKUN');
        $scope = $svc->scopeUnits($myRole, $myUnit, $myId);

        $unitId = (int)$this->request->getPost('unit');
        if ($unitId < 1 || ($scope !== null && !in_array($unitId, $scope, true))) {
            return redirect()->to('/penilaian/kpi/kontrol_aset')->with('error', 'Unit tidak valid / di luar scope Anda.');
        }

        $bulan = (int)$this->request->getPost('bulan');
        $tahun = (int)$this->request->getPost('tahun');

        $result = $svc->reopenControl($unitId, $bulan, $tahun);
        $back = '/penilaian/kpi/kontrol_aset?unit=' . $unitId . '&bulan=' . str_pad((string)$bulan, 2, '0', STR_PAD_LEFT) . '&tahun=' . $tahun;

        if (!$result['success']) {
            return redirect()->to($back)->with('error', implode(' ', $result['errors']));
        }
        return redirect()->to($back)->with('success', 'Audit dibuka kembali (DRAFT) — dapat diedit & finalisasi ulang.');
    }

    /**
     * Simpan skor Kualitas Pelayanan (1-5) via KpiEvaluationService.
     * Server-side authorization: hanya evaluator berwenang (SPV -> KT, unit sama).
     */
    public function save_kualitas()
    {
        $evaluatorId = (int)session()->get('ID_AKUN');
        $employeeId  = (int)$this->request->getPost('employee_id');
        $score       = (int)$this->request->getPost('skor_kualitas');
        $bulan       = (int)($this->request->getPost('bulan') ?: date('m'));
        $tahun       = (int)($this->request->getPost('tahun') ?: date('Y'));

        if ($score < 1 || $score > 5) {
            return redirect()->to('/penilaian/kpi/detail/' . $employeeId . '?bulan=' . $bulan . '&tahun=' . $tahun)
                ->with('error', 'Skor Kualitas Pelayanan harus antara 1 s/d 5.');
        }

        // Validasi evaluator + target + KOMPONEN (Kualitas Pelayanan) secara server-side
        if (!\App\Services\Kpi\EvaluatorAuthorizationService::canEvaluateComponent(
            $evaluatorId,
            $employeeId,
            'KUALITAS_PELAYANAN'
        )) {
            return redirect()->to('/penilaian/kpi/detail/' . $employeeId)
                ->with('error', 'Anda tidak berwenang menilai KPI pegawai ini.');
        }

        $component = (new \App\Models\ModelKpiComponent())->where('code', 'KUALITAS_PELAYANAN')->first();
        if (!$component) {
            return redirect()->to('/penilaian/kpi/detail/' . $employeeId)
                ->with('error', 'Komponen KPI Kualitas Pelayanan tidak ditemukan.');
        }

        $svc = new \App\Services\Kpi\KpiEvaluationService();
        $result = $svc->recordEvaluation([
            'employee_id'      => $employeeId,
            'kpi_component_id' => (int)$component->id,
            'evaluator_id'     => $evaluatorId,
            'evaluation_date'  => sprintf('%04d-%02d-15', $tahun, $bulan),
            'raw_score'        => $score,
            'max_score'        => 5,
            'notes'            => 'Kualitas Pelayanan (Skor: ' . $score . '/5)',
        ]);

        if (!$result['success']) {
            return redirect()->to('/penilaian/kpi/detail/' . $employeeId . '?bulan=' . $bulan . '&tahun=' . $tahun)
                ->with('error', 'Gagal menyimpan: ' . implode(', ', $result['errors']));
        }

        return redirect()->to('/penilaian/kpi/detail/' . $employeeId . '?bulan=' . $bulan . '&tahun=' . $tahun)
            ->with('success', 'Skor Kualitas Pelayanan berhasil disimpan.');
    }

    /**
     * Simpan Customer Satisfaction (manual 0-100) untuk periode Supervisor.
     */
    public function save_customer_satisfaction()
    {
        $evaluatorId = (int)session()->get('ID_AKUN');
        $employeeId  = (int)$this->request->getPost('employee_id');
        $bulan       = (int)($this->request->getPost('bulan') ?: date('m'));
        $tahun       = (int)($this->request->getPost('tahun') ?: date('Y'));
        $nilai       = (float)$this->request->getPost('nilai');

        $back = '/penilaian/kpi/detail/' . $employeeId . '?bulan=' . $bulan . '&tahun=' . $tahun;

        $target = $this->AuthModel->getById($employeeId);
        if (!$target || (int)$target->STATUS_PEGAWAI !== 1) {
            return redirect()->to($back)->with('error', 'Pegawai tidak ditemukan.');
        }

        $result = (new \App\Services\Kpi\SupervisorKpiService())
            ->saveCustomerSatisfaction($employeeId, $evaluatorId, $bulan, $tahun, $nilai);

        if (!$result['success']) {
            return redirect()->to($back)->with('error', implode(', ', $result['errors']));
        }

        return redirect()->to($back)->with('success', 'Customer Satisfaction berhasil disimpan.');
    }

    /**
     * Simpan KPI manual bulanan Manager (jabatan 34) — Improvement & Reporting.
     */
    public function save_manager_manual()
    {
        $evaluatorId = (int)session()->get('ID_AKUN');
        $employeeId  = (int)$this->request->getPost('employee_id');
        $code        = (string)$this->request->getPost('code');
        $bulan       = (int)($this->request->getPost('bulan') ?: date('m'));
        $tahun       = (int)($this->request->getPost('tahun') ?: date('Y'));
        $nilai       = (float)$this->request->getPost('nilai');

        $back = '/penilaian/kpi/detail/' . $employeeId . '?bulan=' . $bulan . '&tahun=' . $tahun;

        $target = $this->AuthModel->getById($employeeId);
        if (!$target || (int)$target->STATUS_PEGAWAI !== 1) {
            return redirect()->to($back)->with('error', 'Pegawai tidak ditemukan.');
        }

        $result = (new \App\Services\Kpi\ManagerKpiService())
            ->saveManual($employeeId, $code, $evaluatorId, $bulan, $tahun, $nilai);

        if (!$result['success']) {
            return redirect()->to($back)->with('error', implode(', ', $result['errors']));
        }

        return redirect()->to($back)->with('success', 'Penilaian manual Manager berhasil disimpan.');
    }

    /**
     * Scope unit: null = semua unit (lintas unit). Array = hanya unit tsb.
     */
    /**
     * Scope unit: null = semua unit (lintas unit). Array = hanya unit tsb.
     * Untuk SPV: baca dari spv_units mapping, fallback ke ID_UNIT jika tidak ada mapping.
     */
    /**
     * Daftar pegawai yang boleh DILIHAT/DIEVALUASI oleh evaluator yang login,
     * berbasis matriks EvaluatorAuthorizationService (berlaku juga untuk halaman
     * legacy penilaian_kpi agar tidak semua pegawai terlihat).
     *
     * @return array
     */
    private function scopedEmployeeList($me): array
    {
        $myRole = (int)($me->ID_JABATAN ?? 0);
        $myUnit = (int)($me->ID_UNIT ?? 0);
        $myId   = (int)($me->ID_AKUN ?? 0);

        $scopeUnits = $this->getScopeUnits($myRole, $myUnit, $myId);

        $builder = $this->db->table('akun a')
            ->select('a.ID_AKUN, a.ID_JABATAN, a.ID_UNIT, a.NAMA_AKUN, j.NAMA_JABATAN, u.NAMA_UNIT')
            ->join('jabatan j', 'j.ID_JABATAN = a.ID_JABATAN', 'left')
            ->join('unit u', 'u.idunit = a.ID_UNIT', 'left')
            ->where('a.STATUS_PEGAWAI', 1)
            ->groupStart()
            ->where('a.deleted', null)
            ->orWhere('a.deleted', 0)
            ->groupEnd();

        // Filter target berdasarkan matriks evaluator, plus izinkan target HQ lintas unit.
        $allowedTargets = \App\Services\Kpi\EvaluatorAuthorizationService::allowedTargetJabatans($myRole, $myUnit);

        if (in_array($myRole, [1, 2], true)) {
            // Admin root / Direktur: semua pegawai, semua unit.
        } elseif (!empty($allowedTargets)) {
            $builder->whereIn('a.ID_JABATAN', $allowedTargets);

            if ($scopeUnits !== null) {
                $hqTargets = array_values(array_filter(
                    $allowedTargets,
                    fn($j) => \App\Services\Kpi\EvaluatorAuthorizationService::isHqTargetJabatan((int)$j)
                ));

                // CS (42) hanya boleh dinilai Admin/Kasir & Kepala Toko di Unit 1.
                if (in_array($myRole, [35, 41], true) && $myUnit !== 1) {
                    $hqTargets = array_values(array_filter(
                        $hqTargets,
                        fn($j) => (int)$j !== 42
                    ));
                }

                if (!empty($hqTargets)) {
                    $builder->groupStart()
                        ->whereIn('a.ID_UNIT', $scopeUnits)
                        ->orWhereIn('a.ID_JABATAN', $hqTargets)
                        ->groupEnd();
                } else {
                    $builder->whereIn('a.ID_UNIT', $scopeUnits);
                }
            }
        } else {
            // Pegawai/team tanpa target evaluasi: hanya dirinya sendiri (read-only).
            $builder->where('a.ID_AKUN', $myId);
        }

        return $builder->orderBy('a.ID_UNIT', 'ASC')->orderBy('a.ID_JABATAN', 'ASC')->get()->getResultArray();
    }

    private function getScopeUnits(int $myRole, int $myUnit, int $myId = null): ?array
    {
        // Role dengan akses lintas unit
        if (in_array($myRole, [0, 1, 2, 34], true)) {
            return null;
        }

        // SPV: baca dari spv_units mapping
        if ($myRole === 40 && $myId) {
            $mappings = $this->db->table('spv_units')
                ->where('spv_id', $myId)
                ->get()
                ->getResultArray();

            if (!empty($mappings)) {
                // intval: filterBranches memakai in_array strict, sedangkan
                // hasil query MySQL berupa string.
                return array_map('intval', array_column($mappings, 'unit_id'));
            }

            // Fallback ke ID_UNIT untuk backward compatibility
            return [$myUnit];
        }

        return [$myUnit];
    }

    /**
     * Daftar unit yang boleh dilihat untuk filter UI.
     */
    private function getAllowedUnits(int $myRole, int $myUnit): array
    {
        if (in_array($myRole, [0, 1, 2, 34], true)) {
            $rows = $this->db->table('unit')->orderBy('idunit', 'ASC')->get()->getResultArray();
            return array_column($rows, 'idunit');
        }
        return [$myUnit];
    }

    /**
     * Cek apakah $employee berada dalam scope $evaluator.
     */
    private function isInScope($evaluator, $employee): bool
    {
        $myRole = (int)($evaluator->ID_JABATAN ?? 0);
        $myUnit = (int)($evaluator->ID_UNIT ?? 0);
        $myId   = (int)($evaluator->ID_AKUN ?? 0);

        // Admin root & Direktur: akses penuh
        if (in_array($myRole, [1, 2], true)) {
            return true;
        }

        $allowedTargets = \App\Services\Kpi\EvaluatorAuthorizationService::allowedTargetJabatans($myRole, $myUnit);

        if (!empty($allowedTargets) && in_array((int)$employee->ID_JABATAN, $allowedTargets, true)) {
            // Kasus khusus: CS (42) KEHADIRAN diisi Admin/Kasir, non-Kehadiran diisi Kepala Toko — keduanya hanya di Unit 1.
            if (in_array($myRole, [35, 41], true) && (int)$employee->ID_JABATAN === 42 && $myUnit !== 1) {
                return false;
            }

            // Jabatan pusat (HQ) boleh dinilai lintas unit; selain itu wajib dalam scope unit.
            if (!\App\Services\Kpi\EvaluatorAuthorizationService::isHqTargetJabatan((int)$employee->ID_JABATAN)) {
                $scopeUnits = $this->getScopeUnits($myRole, $myUnit, $myId);
                $targetUnit = (int)($employee->ID_UNIT ?? 0);
                if ($scopeUnits !== null && !in_array($targetUnit, array_map('intval', $scopeUnits), true)) {
                    return false;
                }
            }
            return true;
        }

        // Role lain (pegawai/team) hanya melihat dirinya sendiri
        return (int)$employee->ID_AKUN === $myId;
    }

    /**
     * Ambil raw score Kualitas Pelayanan (skala 1-5) untuk periode.
     */
    private function getKualitasRaw(int $employeeId, int $bulan, int $tahun): ?int
    {
        $component = (new \App\Models\ModelKpiComponent())->where('code', 'KUALITAS_PELAYANAN')->first();
        if (!$component) {
            return null;
        }
        // Setiap evaluator melihat nilai yang dia isi sendiri (bukan rata-rata).
        $row = (new \App\Models\ModelKpiEvaluation())
            ->where('employee_id', $employeeId)
            ->where('kpi_component_id', (int)$component->id)
            ->where('evaluator_id', (int)session()->get('ID_AKUN'))
            ->where('period_year', $tahun)
            ->where('period_month', $bulan)
            ->orderBy('evaluation_date', 'DESC')
            ->first();
        return $row ? (int)$row->raw_score : null;
    }

    public function insert_penilaian()
    {
        $pegawai_id = (int)$this->request->getPost('pegawai_idpegawai');
        if (!$this->guardLegacyPenilaian($pegawai_id)) {
            session()->setFlashdata('error', 'Anda tidak berhak menginput penilaian KPI pegawai tersebut.');
            return redirect()->to(base_url('penilaian_kpi'));
        }

        $kpiList        = $this->request->getPost('kpi_utama');
        $bobotList      = $this->request->getPost('bobot');
        $targetList     = $this->request->getPost('target');
        $realisasiList  = $this->request->getPost('realisasi');
        $scoreList      = $this->request->getPost('score');
        $levelList      = $this->request->getPost('level');
        $unitIdList     = $this->request->getPost('unit_idunit');
        $templateIdList = $this->request->getPost('template_kpi_idtemplate_kpi');

        $pegawai_id = $this->request->getPost('pegawai_idpegawai');
        $tanggal    = $this->request->getPost('tanggal_penilaian_kpi');

        if ($kpiList && is_array($kpiList)) {
            foreach ($kpiList as $i => $kpi) {
                $this->PenilaianKPIModel->insert([
                    'kpi_utama'                    => $kpi,
                    'bobot'                        => $bobotList[$i] ?? null,
                    'target'                       => $targetList[$i] ?? null,
                    'realisasi'                    => $realisasiList[$i] ?? 0,
                    'score'                        => $scoreList[$i] ?? 0,
                    // FIX: sebelumnya key 'level' ditulis dua kali di array ini,
                    // sehingga nilai dari form selalu ketimpa jadi string '1'.
                    // Sekarang nilai dari form (levelList) yang dipakai, dengan
                    // fallback ke '1' hanya kalau memang kosong.
                    'level'                        => $levelList[$i] ?? '1',
                    'unit_idunit'                  => $unitIdList[$i] ?? null,
                    'template_kpi_idtemplate_kpi'  => $templateIdList[$i] ?? null,
                    'pegawai_idpegawai'            => $pegawai_id,
                    'tanggal_penilaian_kpi'        => $tanggal,
                    'created_on'                   => date('Y-m-d H:i:s'),
                ]);
            }
        }

        session()->setFlashdata('sukses', 'Data Berhasil Ditambahkan');
        return redirect()->to(base_url('penilaian_kpi'));
    }

    public function update_penilaian()
    {
        $pegawai_id = (int)$this->request->getPost('pegawai_idpegawai');
        if (!$this->guardLegacyPenilaian($pegawai_id)) {
            session()->setFlashdata('error', 'Anda tidak berhak mengubah penilaian KPI pegawai tersebut.');
            return redirect()->to(base_url('penilaian_kpi'));
        }

        $ids           = $this->request->getPost('idpenilaian_kpi');
        $kpiList       = $this->request->getPost('kpi_utama');
        $bobotList     = $this->request->getPost('bobot');
        $targetList    = $this->request->getPost('target');
        $realisasiList = $this->request->getPost('realisasi');
        $scoreList     = $this->request->getPost('score');
        $levelList     = $this->request->getPost('level');
        $pegawai_id    = $this->request->getPost('pegawai_idpegawai');
        $tanggal       = $this->request->getPost('tanggal_penilaian_kpi');

        if (!$pegawai_id || !$tanggal || !is_array($kpiList)) {
            session()->setFlashdata('error', 'Data tidak lengkap untuk update.');
            return redirect()->to(base_url('penilaian_kpi'));
        }

        $bulan = date('m', strtotime($tanggal));
        $tahun = date('Y', strtotime($tanggal));
        $startDate = date('Y-m-01', strtotime("$tahun-$bulan-01"));
        $endDate   = date('Y-m-t', strtotime("$tahun-$bulan-01"));

        $this->PenilaianKPIModel
            ->where('pegawai_idpegawai', $pegawai_id)
            ->where('tanggal_penilaian_kpi >=', $startDate)
            ->where('tanggal_penilaian_kpi <=', $endDate)
            ->delete();

        $batchData = [];
        foreach ($kpiList as $i => $kpi) {
            $batchData[] = [
                'kpi_utama'             => $kpi,
                'bobot'                 => $bobotList[$i] ?? null,
                'target'                => $targetList[$i] ?? null,
                'realisasi'             => $realisasiList[$i] ?? null,
                'score'                 => $scoreList[$i] ?? null,
                // FIX: sama seperti insert_penilaian(), pakai nilai dari form.
                'level'                 => $levelList[$i] ?? '1',
                'pegawai_idpegawai'     => $pegawai_id,
                'tanggal_penilaian_kpi' => $tanggal,
                'created_on'            => date('Y-m-d H:i:s'),
            ];
        }

        try {
            $this->PenilaianKPIModel->insertBatch($batchData);
            session()->setFlashdata('sukses', 'Data Berhasil Diperbarui.');
        } catch (\Throwable $e) {
            session()->setFlashdata('error', 'Terjadi Kesalahan Saat Menyimpan Data: ' . $e->getMessage());
        }

        return redirect()->to(base_url('penilaian_kpi'));
    }

    public function delete_penilaian()
    {
        $id = (int)$this->request->getPost('idpenilaian_kpi');
        $row = $this->PenilaianKPIModel->find($id);
        $targetId = $row ? (int)($row->pegawai_idpegawai ?? 0) : 0;

        if (!$targetId || !$this->guardLegacyPenilaian($targetId)) {
            session()->setFlashdata('error', 'Anda tidak berhak menghapus penilaian KPI pegawai tersebut.');
            return redirect()->to(base_url('penilaian'));
        }

        $this->PenilaianKPIModel->delete($id);
        session()->setFlashdata('sukses', 'Data Berhasil Dihapus');
        return redirect()->to(base_url('penilaian'));
    }

    /**
     * Proses otorisasi untuk aksi insert/update/delete penilaian KPI legacy.
     * Cek apakah pegawai target masih dalam scope evaluator yang login.
     *
     * @param int $pegawaiId ID pegawai yang dinilai.
     * @return bool
     */
    private function guardLegacyPenilaian(int $pegawaiId): bool
    {
        if (!$pegawaiId) {
            return false;
        }

        $me      = $this->AuthModel->getById((int)session()->get('ID_AKUN'));
        $pegawai = $this->AuthModel->getById($pegawaiId);

        return $me && $pegawai && $this->isInScope($me, $pegawai);
    }

    public function index_riwayat()
    {
        $riwayat = $this->PenilaianKPIModel
            ->select('penilaian_kpi.*, penilaian_kpi.penilaian_idpenilaian, akun.NAMA_AKUN as pegawai_nama, jabatan.NAMA_JABATAN as jabatan_nama, unit.NAMA_UNIT as unit_nama')
            ->join('akun', 'akun.ID_AKUN = penilaian_kpi.pegawai_idpegawai', 'left')
            ->join('jabatan', 'jabatan.ID_JABATAN = akun.ID_JABATAN', 'left')
            ->join('unit', 'unit.idunit = akun.ID_UNIT', 'left')
            ->orderBy('penilaian_kpi.created_on', 'ASC')
            ->findAll();

        foreach ($riwayat as $row) {
            $detail = $this->PenilaianKPIModel
                ->select('kpi_utama, bobot, target, realisasi, score')
                ->where('idpenilaian_kpi', $row->idpenilaian_kpi)
                ->orderBy('kpi_utama', 'ASC')
                ->findAll();

            $totalScore = 0;
            if (!empty($detail)) {
                foreach ($detail as $d) {
                    $totalScore += (float) $d->score;
                }
            }

            $aspek_detail = $this->PenilaianDetailModel
                ->select('template_penilaian.aspek_penilaian, penilaian_detail.skor')
                ->join('template_penilaian', 'template_penilaian.idtemplate_penilaian = penilaian_detail.template_penilaian_idtemplate_penilaian', 'left')
                ->where('penilaian_detail.penilaian_idpenilaian', $row->penilaian_idpenilaian)
                ->findAll();

            $row->detail = $detail ?: [];
            $row->total_score = $totalScore;
            $row->aspek_detail = $aspek_detail ?: [];
        }

        $grouped_riwayat = [];
        foreach ($riwayat as $row) {
            $key = $row->pegawai_nama . '|' . $row->created_on . '|' . $row->jabatan_nama . '|' . $row->unit_nama;
            $grouped_riwayat[$key][] = $row;
        }

        $data = [
            'title' => 'Riwayat Penilaian KPI',
            'riwayat' => $riwayat,
            'grouped_riwayat' => $grouped_riwayat,
            'body' => 'penilaian/riwayat_penilaian_KPI',
        ];

        return view('template', $data);
    }

    public function export_penilaian_detail()
    {
        $tanggal_awal = $this->request->getPost('tanggal_awal');
        $tanggal_akhir = $this->request->getPost('tanggal_akhir');

        $query = $this->PenilaianKPIModel
            ->select('penilaian_kpi.idpenilaian_kpi,
                  penilaian_kpi.tanggal_penilaian_kpi,
                  penilaian_kpi.kpi_utama,
                  penilaian_kpi.bobot,
                  penilaian_kpi.target,
                  penilaian_kpi.realisasi,
                  penilaian_kpi.score,
                  penilaian_kpi.penilaian_idpenilaian,
                  akun.NAMA_AKUN as pegawai_nama,
                  jabatan.NAMA_JABATAN as jabatan_nama,
                  unit.NAMA_UNIT as unit_nama')
            ->join('akun', 'akun.ID_AKUN = penilaian_kpi.pegawai_idpegawai', 'left')
            ->join('jabatan', 'jabatan.ID_JABATAN = akun.ID_JABATAN', 'left')
            ->join('unit', 'unit.idunit = akun.ID_UNIT', 'left')
            ->orderBy('penilaian_kpi.tanggal_penilaian_kpi', 'DESC');

        if (!empty($tanggal_awal)) {
            $query->where('penilaian_kpi.tanggal_penilaian_kpi >=', $tanggal_awal);
        }
        if (!empty($tanggal_akhir)) {
            $query->where('penilaian_kpi.tanggal_penilaian_kpi <=', $tanggal_akhir);
        }

        $rows = $query->findAll();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        if (empty($rows)) {
            $sheet->setCellValue('A1', 'Tidak ada data untuk rentang tanggal yang dipilih.');
            $filename = 'Penilaian_KPI_' . date('Ymd_His') . '.xlsx';
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header("Content-Disposition: attachment; filename=\"$filename\"");
            header('Cache-Control: max-age=0');
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
            exit;
        }

        $grouped = [];
        foreach ($rows as $r) {
            $pegawai = $r->pegawai_nama ?? '-';
            $tanggal = $r->tanggal_penilaian_kpi ?? '-';
            $jabatan = $r->jabatan_nama ?? '-';
            $unit = $r->unit_nama ?? '-';

            $key = $pegawai . '|' . $tanggal . '|' . $jabatan . '|' . $unit;
            $grouped[$key][] = $r;
        }

        $boldStyle = ['font' => ['bold' => true]];
        $headerFill = [
            'fillType' => Fill::FILL_SOLID,
            'startColor' => ['rgb' => 'DCE6F1']
        ];

        $pegawaiFill = [
            'fillType' => Fill::FILL_SOLID,
            'startColor' => ['rgb' => 'BDD7EE']
        ];

        $rowNum = 1;

        foreach ($grouped as $key => $items) {
            list($pegawai, $tanggal, $jabatan, $unit) = explode('|', $key);

            $sheet->setCellValue('A' . $rowNum, 'Pegawai');
            $sheet->setCellValue('B' . $rowNum, $pegawai);
            $sheet->getStyle("A{$rowNum}:B{$rowNum}")->applyFromArray($boldStyle);
            $sheet->getStyle("A{$rowNum}:B{$rowNum}")->getFill()->applyFromArray($pegawaiFill);
            $rowNum++;

            $sheet->setCellValue('A' . $rowNum, 'Jabatan');
            $sheet->setCellValue('B' . $rowNum, $jabatan);
            $sheet->getStyle('A' . $rowNum)->applyFromArray($boldStyle);
            $sheet->getStyle("A{$rowNum}:B{$rowNum}")->getFill()->applyFromArray($pegawaiFill);
            $rowNum++;

            $sheet->setCellValue('A' . $rowNum, 'Unit');
            $sheet->setCellValue('B' . $rowNum, $unit);
            $sheet->getStyle('A' . $rowNum)->applyFromArray($boldStyle);
            $sheet->getStyle("A{$rowNum}:B{$rowNum}")->getFill()->applyFromArray($pegawaiFill);
            $rowNum++;

            $sheet->setCellValue('A' . $rowNum, 'Tanggal Penilaian');
            $sheet->setCellValue('B' . $rowNum, ($tanggal && $tanggal !== '-') ? date('d-m-Y', strtotime($tanggal)) : '-');
            $sheet->getStyle('A' . $rowNum)->applyFromArray($boldStyle);
            $sheet->getStyle("A{$rowNum}:B{$rowNum}")->getFill()->applyFromArray($pegawaiFill);
            $rowNum++;

            $rowNum++;

            $sheet->setCellValue('A' . $rowNum, 'KPI Utama');
            $sheet->setCellValue('B' . $rowNum, 'Bobot');
            $sheet->setCellValue('C' . $rowNum, 'Target');
            $sheet->setCellValue('D' . $rowNum, 'Realisasi');
            $sheet->setCellValue('E' . $rowNum, 'Score');
            $sheet->getStyle("A{$rowNum}:E{$rowNum}")->applyFromArray($boldStyle);
            $sheet->getStyle("A{$rowNum}:E{$rowNum}")->getFill()->applyFromArray($headerFill);
            $rowNum++;

            $totalScore = 0.0;

            foreach ($items as $item) {
                $sheet->setCellValue('A' . $rowNum, $item->kpi_utama ?? '-');
                $sheet->setCellValue('B' . $rowNum, $item->bobot ?? '-');
                $sheet->setCellValue('C' . $rowNum, $item->target ?? '-');
                $sheet->setCellValue('D' . $rowNum, $item->realisasi ?? '-');
                $sheet->setCellValue('E' . $rowNum, $item->score ?? 0);
                $totalScore += (float) ($item->score ?? 0);
                $rowNum++;

                if ($item->kpi_utama === 'Checklist Pekerjaan' && !empty($item->penilaian_idpenilaian)) {
                    $aspekList = $this->PenilaianDetailModel
                        ->select('template_penilaian.aspek_penilaian, penilaian_detail.skor')
                        ->join('template_penilaian', 'template_penilaian.idtemplate_penilaian = penilaian_detail.template_penilaian_idtemplate_penilaian', 'left')
                        ->where('penilaian_detail.penilaian_idpenilaian', $item->penilaian_idpenilaian)
                        ->findAll();

                    if (!empty($aspekList)) {
                        $sheet->setCellValue('B' . $rowNum, 'Aspek Penilaian');
                        $sheet->setCellValue('C' . $rowNum, 'Skor');
                        $sheet->getStyle("B{$rowNum}:C{$rowNum}")->applyFromArray($boldStyle);
                        $rowNum++;

                        foreach ($aspekList as $aspek) {
                            $sheet->setCellValue('B' . $rowNum, $aspek->aspek_penilaian);
                            $sheet->setCellValue('C' . $rowNum, $aspek->skor);
                            $rowNum++;
                        }
                    }
                }
            }

            $sheet->setCellValue('D' . $rowNum, 'Total Score');
            $sheet->setCellValue('E' . $rowNum, $totalScore);
            $sheet->getStyle("D{$rowNum}:E{$rowNum}")->applyFromArray($boldStyle);
            $rowNum += 2;
        }

        foreach (range('A', 'E') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $lastRow = $rowNum - 1;
        $sheet->getStyle("A1:E{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        $filename = 'Riwayat_Penilaian_KPI_' . date('Ymd_His') . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header("Content-Disposition: attachment; filename=\"$filename\"");
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    public function export_penilaian()
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $tanggal_awal = $this->request->getPost('tanggal_awal');
        $tanggal_akhir = $this->request->getPost('tanggal_akhir');

        $data = $this->PenilaianKPIModel
            ->where('tanggal_penilaian_kpi >=', $tanggal_awal)
            ->where('tanggal_penilaian_kpi <=', $tanggal_akhir)
            ->findAll();

        $headers = [
            'A1' => 'KPI Utama',
            'B1' => 'Bobot',
            'C1' => 'Target',
            'D1' => 'Realisasi',
            'E1' => 'Score',
            'F1' => 'Tanggal Penilaian',
            'G1' => 'Dibuat Pada',
            'H1' => 'Diupdate Pada',
        ];

        foreach ($headers as $cell => $value) {
            $sheet->setCellValue($cell, $value);
        }

        $sheet->getStyle('A1:H1')->getFont()->setBold(true);
        $sheet->getStyle('A1:H1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('A1:H1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFDCE6F1');

        $row = 2;
        foreach ($data as $item) {
            $sheet->setCellValue('A' . $row, $item->kpi_utama);
            $sheet->setCellValue('B' . $row, $item->bobot);
            $sheet->setCellValue('C' . $row, $item->target);
            $sheet->setCellValue('D' . $row, $item->realisasi);
            $sheet->setCellValue('E' . $row, $item->score);
            $sheet->setCellValue('F' . $row, date('d-m-Y', strtotime($item->tanggal_penilaian_kpi)));
            $sheet->setCellValue('G' . $row, $item->created_on ? date('d-m-Y H:i:s', strtotime($item->created_on)) : '-');
            $sheet->setCellValue('H' . $row, $item->updated_on ? date('d-m-Y H:i:s', strtotime($item->updated_on)) : '-');
            $row++;
        }

        foreach (range('A', 'H') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $sheet->getStyle('A1:H' . ($row - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->freezePane('A2');

        $filename = 'Penilaian_KPI_' . date('Ymd_His') . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header("Content-Disposition: attachment; filename=\"$filename\"");
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }



    public function penilaian_kinerja()
    {
        $bulan = $this->request->getGet('bulan') ?? date('m');
        $tahun = $this->request->getGet('tahun') ?? date('Y');

        $idJabatan = (int) session()->get('ID_JABATAN');
        $idUnit    = (int) session()->get('ID_UNIT');
        $idAkun    = (int) session()->get('ID_AKUN');
        $isSpv     = $idJabatan === 40;

        // Direktur (jabatan 2) adalah investor: hanya boleh melihat area (unit)
        // yang dipegangnya — mis. Alfarizki = Banyuwangi + Genteng. Direktur
        // yang belum dipetakan tetap terkunci ke unit sesinya.
        // SPV (jabatan 40) melihat wilayah binaannya (spv_units) + diri sendiri.
        if ($idJabatan === 2) {
            $areaUnits = \App\Services\DirekturUnitScopeService::unitsFor($idAkun) ?? [$idUnit];
        } elseif ($isSpv) {
            $areaUnits = $this->getScopeUnits($idJabatan, $idUnit, $idAkun);
        } else {
            $areaUnits = null;
        }

        $listBuilder = $this->db->table('akun')->where('STATUS_PEGAWAI', 1);

        if ($isSpv) {
            // SPV selalu bisa melihat KPI dirinya sendiri, walau tidak
            // menerima gaji (TERIMA_GAJI = 0).
            $listBuilder->groupStart()
                ->where('TERIMA_GAJI', 1)
                ->orWhere('ID_AKUN', $idAkun)
                ->groupEnd();
            $listBuilder->groupStart()
                ->whereIn('ID_UNIT', $areaUnits)
                ->orWhere('ID_AKUN', $idAkun)
                ->groupEnd();
        } else {
            $listBuilder->where('TERIMA_GAJI', 1);

            if ($areaUnits !== null) {
                $listBuilder->whereIn('ID_UNIT', $areaUnits);
            }
        }

        $list_karyawan = $listBuilder->get()->getResultArray();

        $selected_karyawan = $this->request->getGet('karyawan');

        // Direktur/SPV: pilihan karyawan di luar area tidak boleh dilihat.
        if ($areaUnits !== null) {
            $allowedIds = array_map(static fn ($k) => (int) $k['ID_AKUN'], $list_karyawan);
            if ($selected_karyawan && ! in_array((int) $selected_karyawan, $allowedIds, true)) {
                $selected_karyawan = null;
            }
        }

        if (!$selected_karyawan && !empty($list_karyawan)) {
            $selected_karyawan = $list_karyawan[0]['ID_AKUN'];
        }

        // SPV boleh melihat gaji hanya saat membuka KPI dirinya sendiri.
        $showGaji = ! $isSpv || (int) $selected_karyawan === $idAkun;

        // Wilayah SPV bisa kosong setelah difilter: tampilkan halaman kosong,
        // jangan hitung KPI untuk ID 0.
        if (! $selected_karyawan) {
            return view('template', [
                'list_karyawan'     => $list_karyawan,
                'selected_karyawan' => null,
                'karyawan'          => [],
                'detail_kpi'        => [],
                'detail_absen'      => [],
                'aktual_omset_unit' => [],
                'omset_cabang'      => [],
                'omset_global'      => 0,
                'skor_total'        => 0,
                'bulan'             => $bulan,
                'tahun'             => $tahun,
                'show_gaji'         => $showGaji,
                'body'              => 'penilaian/penilaian_kinerja',
            ]);
        }

        // =========================================================
        // KPI SCORES (context penilaian_kinerja) — KpiCalculationService
        // =========================================================
        $kpiService = new \App\Services\Kpi\KpiCalculationService();
        $kpi = $kpiService->calculateForSalary((int) $selected_karyawan, (string) $bulan, (string) $tahun, 'penilaian_kinerja');

        // Urutkan detail KPI dari bobot terbesar ke terkecil.
        $detailKpiSorted = $kpi['detail_kpi'] ?? [];
        usort($detailKpiSorted, static fn ($a, $b) => (float)($b['bobot'] ?? 0) <=> (float)($a['bobot'] ?? 0));

        // Rincian omset per cabang. Direktur (investor) & SPV hanya melihat
        // omset cabang wilayahnya sendiri; role lintas unit melihat semua.
        // "Omset Global" tetap total seluruh cabang.
        $omsetCabangAll = $kpi['omset_cabang'] ?? [];
        $omsetCabang    = \App\Services\DirekturUnitScopeService::filterBranches($omsetCabangAll, $areaUnits);
        $omsetGlobal    = array_sum(array_column($omsetCabangAll, 'omset'));

        $viewData = [
            'list_karyawan'        => $list_karyawan,
            'selected_karyawan'    => $selected_karyawan,
            'karyawan'             => $kpi['karyawan'],
            'detail_kpi'           => $detailKpiSorted,
            'detail_absen'         => $kpi['detail_absen'],
            'aktual_omset_unit'    => $kpi['aktual_omset_unit'],
            'omset_cabang'         => $omsetCabang,
            'omset_global'         => $omsetGlobal,
            'skor_total'           => $kpi['skor_total'],
            'bulan'                => $bulan,
            'tahun'                => $tahun,
            'show_gaji'            => $showGaji,
            'lemburManual'         => (new \App\Services\Payroll\AttendanceOvertimeService($this->db))
                ->adaLemburManual(sprintf('%04d-%02d', (int) $tahun, (int) $bulan)),
            'body'                 => 'penilaian/penilaian_kinerja'
        ];

        // Komposisi gaji tidak dihitung/dikirim saat viewer tidak berhak
        // melihatnya (SPV yang membuka KPI karyawan lain).
        if ($showGaji) {
            // =========================================================
            // SALARY COMPOSITION — SalaryCalculationService (context penilaian_kinerja)
            // =========================================================
            $periodDate = "$tahun-$bulan-15";
            $extras = $this->salaryExtras((int) $selected_karyawan, (string) $bulan, (string) $tahun);
            $salaryService = new \App\Services\Payroll\SalaryCalculationService();
            $result = $salaryService->calculateSalary(
                (int) $selected_karyawan,
                $kpi['jabatan'],
                $kpi['unit'],
                'penilaian_kinerja',
                [
                    'TUNJANGAN_KINERJA' => $kpi['skor_total'],
                    'TUNJANGAN_ABSEN'   => $kpi['skor_total2'],
                ],
                $kpi['akun']->tunjangan_penempatan,
                $kpi['insentif'],
                $extras['lembur'],
                $extras['bon'],
                $periodDate
            );

            $compByCode = [];
            foreach (($result['components'] ?? []) as $comp) {
                $compByCode[$comp['component_code']] = (float) $comp['amount'];
            }

            $viewData += [
                'tunjangan_kinerja'    => $compByCode['TUNJANGAN_KINERJA'] ?? 0,
                'tunjangan_absen'      => $compByCode['TUNJANGAN_ABSEN'] ?? 0,
                'insentif'             => $result['incentive'],
                'tunjangan_penempatan' => $kpi['akun'],
                'gaji_pokok'           => $compByCode['GAJI_POKOK'] ?? $kpi['gaji_pokok'],
                'gaji'                 => (float) $result['total_gaji'] - $extras['kasbon'] - $extras['potongan'] + $extras['bonus'],
                'lembur'               => $extras['lembur'],
                'bon'                  => $extras['bon'],
                'kasbon'               => $extras['kasbon'],
                'potongan'             => $extras['potongan'],
                'bonus'                => $extras['bonus'],
            ];
        }

        return view('template', $viewData);
    }

    /**
     * Halaman "KPI Saya" — read-only, hanya skor KPI milik pegawai yang login.
     *
     * Untuk pegawai cabang (unit != HO), ditambah Kepala Divisi (43) dan
     * Multimedia (44) di HO. ID pegawai selalu diambil dari session; tidak ada
     * parameter untuk memilih pegawai lain, sehingga halaman ini tidak bisa
     * dipakai melihat skor pegawai lain.
     */
    public function kpi_saya()
    {
        if (! self::kpiSayaUnitAllowed(session()->get('ID_UNIT'), session()->get('ID_JABATAN'))) {
            return redirect()->to(base_url('/'))->with('error', 'Halaman KPI Saya hanya untuk pegawai cabang, Multimedia, dan Kepala Divisi Head Office.');
        }

        [$bulan, $tahun] = self::kpiSayaPeriod(
            $this->request->getGet('bulan'),
            $this->request->getGet('tahun')
        );

        // Kalkulasi yang sama dengan /penilaian_kinerja supaya angka konsisten.
        // Hanya skor & aspek yang diteruskan ke view — nominal gaji tidak.
        $kpi = (new \App\Services\Kpi\KpiCalculationService())
            ->calculateForSalary((int) session()->get('ID_AKUN'), $bulan, $tahun, 'penilaian_kinerja');

        $detailKpi = $kpi['detail_kpi'] ?? [];
        usort($detailKpi, static fn ($a, $b) => (float) ($b['bobot'] ?? 0) <=> (float) ($a['bobot'] ?? 0));

        return view('template', [
            'title'        => 'KPI Saya',
            'nama'         => $kpi['karyawan']['NAMA_AKUN'] ?? '',
            'detail_kpi'   => $detailKpi,
            'skor_total'   => $kpi['skor_total'],
            'detail_absen' => $kpi['detail_absen'] ?? [],
            'skor_absen'   => $kpi['skor_total2'],
            'bulan'        => $bulan,
            'tahun'        => $tahun,
            'body'         => 'penilaian/kpi_saya',
        ]);
    }

    /**
     * Halaman KPI Saya untuk pegawai unit cabang (bukan HO / tanpa unit),
     * ditambah jabatan Kepala Divisi (43) dan Multimedia (44) yang berkantor
     * di Head Office. Unit kosong dan HO jabatan lain tetap ditolak.
     */
    public static function kpiSayaUnitAllowed($unit, $jabatan = null): bool
    {
        $unit    = (int) $unit;
        $jabatan = (int) $jabatan;

        if ($unit <= 0) {
            return false;
        }

        if ($unit !== \App\Services\Kpi\KpiCalculationService::HO_UNIT_ID) {
            return true;
        }

        return in_array($jabatan, self::JABATAN_HO_KPI_SAYA, true);
    }

    /** Normalisasi periode dari query string: bulan 01-12, tahun 2000-2100. */
    public static function kpiSayaPeriod($bulan, $tahun): array
    {
        $bulan = (int) $bulan;
        $tahun = (int) $tahun;

        if ($bulan < 1 || $bulan > 12) {
            $bulan = (int) date('m');
        }

        if ($tahun < 2000 || $tahun > 2100) {
            $tahun = (int) date('Y');
        }

        return [sprintf('%02d', $bulan), (string) $tahun];
    }

    /**
     * Urutkan komponen absen sesuai urutan baku halaman (Kehadiran paling atas).
     *
     * @param array<int, object> $components
     * @param list<string>       $codes
     * @return array<int, object>
     */
    public static function urutkanKomponenAbsen(array $components, array $codes): array
    {
        $urutan = array_flip($codes);

        usort(
            $components,
            static fn ($a, $b) => ($urutan[$a->code] ?? 99) <=> ($urutan[$b->code] ?? 99)
        );

        return $components;
    }

    public function penilaian_absen()
    {
        $bulan = (int)($this->request->getGet('bulan') ?: date('m'));
        $tahun = (int)($this->request->getGet('tahun') ?: date('Y'));

        $me      = $this->AuthModel->getById((int)session()->get('ID_AKUN'));
        $myRole  = (int)($me->ID_JABATAN ?? 0);
        $myUnit  = (int)($me->ID_UNIT ?? 0);
        $myId    = (int)($me->ID_AKUN ?? 0);

        $scopeUnits = $this->getScopeUnits($myRole, $myUnit, $myId);

        // SPV melihat seluruh tim di unit binaannya; Finance/Manager melihat
        // seluruh pegawai lintas unit. Target tanpa otorisasi tetap read-only.
        $isSpv = $myRole === 40;
        $isViewAll = \App\Services\Kpi\AbsenEmployeeScopeService::isViewAllRole($myRole);
        $absenScope = new \App\Services\Kpi\AbsenEmployeeScopeService($this->db);

        if ($isSpv) {
            $list_karyawan = $absenScope->daftarKaryawanSpv($myId, $myUnit);
        } elseif ($isViewAll) {
            $list_karyawan = $absenScope->daftarKaryawanSemua();
        } else {
            $builder = $this->db->table('akun a')
                ->select('a.ID_AKUN, a.ID_JABATAN, a.ID_UNIT, a.NAMA_AKUN, j.NAMA_JABATAN, u.NAMA_UNIT')
                ->join('jabatan j', 'j.ID_JABATAN = a.ID_JABATAN', 'left')
                ->join('unit u', 'u.idunit = a.ID_UNIT', 'left')
                ->where('a.STATUS_PEGAWAI', 1)
                ->groupStart()
                ->where('a.deleted', null)
                ->orWhere('a.deleted', 0)
                ->groupEnd();

            // Filter target berdasarkan matriks evaluator, plus izinkan target HQ lintas unit.
            $allowedTargets = \App\Services\Kpi\EvaluatorAuthorizationService::allowedTargetJabatans($myRole, $myUnit);

            if (in_array($myRole, [1, 2], true)) {
                // Admin root / Direktur: semua pegawai, semua unit.
            } elseif (!empty($allowedTargets)) {
                $builder->whereIn('a.ID_JABATAN', $allowedTargets);

                if ($scopeUnits !== null) {
                    $hqTargets = array_values(array_filter(
                        $allowedTargets,
                        fn($j) => \App\Services\Kpi\EvaluatorAuthorizationService::isHqTargetJabatan((int)$j)
                    ));

                    // CS (42) hanya boleh dinilai Admin/Kasir & Kepala Toko di Unit 1.
                    if (in_array($myRole, [35, 41], true) && $myUnit !== 1) {
                        $hqTargets = array_values(array_filter(
                            $hqTargets,
                            fn($j) => (int)$j !== 42
                        ));
                    }

                    if (!empty($hqTargets)) {
                        $builder->groupStart()
                            ->whereIn('a.ID_UNIT', $scopeUnits)
                            ->orWhereIn('a.ID_JABATAN', $hqTargets)
                            ->groupEnd();
                    } else {
                        $builder->whereIn('a.ID_UNIT', $scopeUnits);
                    }
                }
            } else {
                // Pegawai/team tanpa target evaluasi: hanya dirinya sendiri.
                $builder->where('a.ID_AKUN', (int)session()->get('ID_AKUN'));
            }

            $list_karyawan = $builder->orderBy('a.ID_UNIT', 'ASC')->get()->getResultArray();
        }

        $allowedViewIds = array_map(static fn ($row) => (int) $row['ID_AKUN'], $list_karyawan);

        $selected_karyawan = (int)($this->request->getGet('karyawan') ?: 0);
        // SPV/Finance/Manager tidak boleh membuka karyawan di luar daftar scope-nya.
        if (($isSpv || $isViewAll) && $selected_karyawan && !in_array($selected_karyawan, $allowedViewIds, true)) {
            $selected_karyawan = 0;
        }
        if (!$selected_karyawan && !empty($list_karyawan)) {
            $selected_karyawan = (int)$list_karyawan[0]['ID_AKUN'];
        }

        $target = null;
        $targetUnitName = null;
        if ($selected_karyawan) {
            $target = $this->AuthModel->getById($selected_karyawan);
            // Otorisasi: pegawai harus dalam scope evaluator. SPV/Finance/Manager
            // tetap boleh MELIHAT pegawai di daftar scope-nya; izin isi dicek
            // per komponen.
            if ($target && !$this->isInScope($me, $target)) {
                if (!($isSpv || $isViewAll) || !in_array((int)$target->ID_AKUN, $allowedViewIds, true)) {
                    $target = null;
                }
            }

            // Ambil nama unit untuk ditampilkan
            if ($target) {
                $unitRow = $this->db->table('unit')
                    ->select('NAMA_UNIT')
                    ->where('idunit', (int)$target->ID_UNIT)
                    ->get()
                    ->getRow();
                $targetUnitName = $unitRow ? $unitRow->NAMA_UNIT : 'Unit ' . $target->ID_UNIT;
            }
        }

        $kpi = null;
        $existing = [];
        $hariEfektif = 0;
        $hariLibur = 0;
        $jumlahHari = 0;
        $attendanceComponents = [];
        $allowedComponentCodes = [];
        if ($target) {
            $kpiService = new \App\Services\Kpi\KpiCalculationService();
            $kpi = $kpiService->calculateForSalary((int)$target->ID_AKUN, (string)$bulan, (string)$tahun, 'penilaian_kinerja');

            // Komponen absen (urut sesuai detail_absen)
            $attendanceCodes = ['KEHADIRAN', 'KEBERSIHAN', 'SERAGAM', 'KEPATUHAN_SOP'];
            $attendanceComponents = (new \App\Models\ModelKpiComponent())
                ->whereIn('code', $attendanceCodes)->findAll();

            // findAll() tidak menjamin urutan, sedangkan Kehadiran harus tampil
            // paling atas di semua tabel halaman ini.
            $attendanceComponents = self::urutkanKomponenAbsen($attendanceComponents, $attendanceCodes);

            // Komponen yang boleh dinilai evaluator utk target ini (server-side)
            foreach ($attendanceComponents as $comp) {
                if (\App\Services\Kpi\EvaluatorAuthorizationService::canEvaluateComponent(
                    (int)$me->ID_AKUN,
                    (int)$target->ID_AKUN,
                    (string)$comp->code
                )) {
                    $allowedComponentCodes[] = (string)$comp->code;
                }
            }

            // Hari-hari OFF (marker eksplisit) + legacy (raw_score 0 tanpa detail sesi).
            // Hari OFF TIDAK diisi skor (null) — persis interpretasi "OFF = null".
            $offDays = [];
            $rosterShift = [];
            $rosterAwal  = sprintf('%04d-%02d-01', $tahun, $bulan);
            $rosterAkhir = date('Y-m-t', strtotime($rosterAwal));
            foreach ($this->db->table('presensi_roster')
                ->select('tanggal, shift')
                ->where('akun_idakun', (int)$target->ID_AKUN)
                ->where('tanggal >=', $rosterAwal)
                ->where('tanggal <=', $rosterAkhir)
                ->get()->getResult() as $rr) {
                $rosterShift[$rr->tanggal] = strtoupper((string)$rr->shift);
            }
            foreach ((new \App\Models\ModelKpiAttendanceOff())->offDatesForPeriod(
                (int)$target->ID_AKUN,
                $bulan,
                $tahun
            ) as $od) {
                $label = $rosterShift[date('Y-m-d', strtotime($od))] ?? 'OFF';
                $offDays[(int)date('j', strtotime($od))] = in_array($label, ['OFF', 'IZIN', 'SAKIT', 'CUTI'], true) ? $label : 'OFF';
            }
            $legacyOff = $this->db->table('kpi_evaluations e')
                ->select('e.evaluation_date')
                ->distinct()
                ->join('kpi_attendance_detail d', 'd.evaluation_id = e.id', 'left')
                ->join('kpi_components c', 'c.id = e.kpi_component_id', 'inner')
                ->where('e.employee_id', (int)$target->ID_AKUN)
                ->whereIn('c.code', $attendanceCodes)
                ->where('e.raw_score', 0)
                ->where('e.period_year', $tahun)
                ->where('e.period_month', $bulan)
                ->where('d.id', null)
                ->get()->getResultArray();
            foreach ($legacyOff as $lo) {
                $offDays[(int)date('j', strtotime($lo['evaluation_date']))]
                    = $offDays[(int)date('j', strtotime($lo['evaluation_date']))] ?? 'OFF';
            }

            // Ringkasan hari efektif & hari libur/OFF periode berjalan.
            $jumlahHari = (int)date('t', strtotime(sprintf('%04d-%02d-01', $tahun, $bulan)));
            $hariLibur  = count($offDays);
            $hariEfektif = max($jumlahHari - $hariLibur, 0);

            // Ambil skor harian existing utk periode (rata-rata antar evaluator per hari).
            // Tanggal OFF TIDAK dimasukkan (renders sebagai "-"). 
            $evals = (new \App\Models\ModelKpiEvaluation())
                ->where('employee_id', (int)$target->ID_AKUN)
                ->where('period_year', $tahun)
                ->where('period_month', $bulan)
                ->findAll();

            foreach ($evals as $e) {
                $day = (int)date('j', strtotime($e->evaluation_date));
                if (isset($offDays[$day])) {
                    continue; // hari OFF: tidak punya nilai (null)
                }
                $cid = (int)$e->kpi_component_id;
                if (!isset($existing[$cid][$day])) {
                    $existing[$cid][$day] = ['sum' => 0.0, 'count' => 0];
                }
                $existing[$cid][$day]['sum'] += (float)$e->raw_score;
                $existing[$cid][$day]['count']++;
            }

            foreach ($existing as $cid => &$days) {
                foreach ($days as $d => &$v) {
                    $v = round($v['sum'] / $v['count'], 2);
                }
                unset($d, $v);
            }
            unset($cid, $days);

            // Ambil detail jam masuk & keterlambatan untuk KEHADIRAN (hover tooltip)
            $kehadiranComp = null;
            foreach ($attendanceComponents as $comp) {
                if ($comp->code === 'KEHADIRAN') {
                    $kehadiranComp = $comp;
                    break;
                }
            }

            $attendanceDetails = [];
            if ($kehadiranComp && $target) {
                $monthStart = sprintf('%04d-%02d-01', $tahun, $bulan);
                $monthEnd = date('Y-m-t', strtotime($monthStart));

                $details = $this->db->table('kpi_evaluations e')
                    ->select('e.evaluation_date, e.raw_score, d.shift, d.session, d.attendance_type, d.scheduled_time, d.actual_time, d.late_minutes, d.auto_score')
                    ->join('kpi_attendance_detail d', 'd.evaluation_id = e.id', 'left')
                    ->where('e.employee_id', (int)$target->ID_AKUN)
                    ->where('e.kpi_component_id', (int)$kehadiranComp->id)
                    ->where('e.evaluation_date >=', $monthStart)
                    ->where('e.evaluation_date <=', $monthEnd)
                    ->get()->getResult();

                foreach ($details as $det) {
                    $day = (int)date('j', strtotime($det->evaluation_date));
                    if (!isset($attendanceDetails[$day])) {
                        $attendanceDetails[$day] = [];
                    }
                    $attendanceDetails[$day][] = $det;
                }
            }
        }

        return view('template', [
            'list_karyawan'         => $list_karyawan,
            'selected_karyawan'     => $selected_karyawan,
            'target'                => $target,
            'targetUnitName'        => $targetUnitName,
            'allowedComponentCodes' => $allowedComponentCodes,
            'readOnlyView'          => $isSpv || $isViewAll,
            'kpi'                   => $kpi,
            'detail_absen'          => $kpi['detail_absen'] ?? [],
            'skor_total2'           => $kpi['skor_total2'] ?? 0,
            'attendanceComponents'  => $attendanceComponents,
            'existing'              => $existing,
            'offDays'               => $offDays ?? [],
            'hariEfektif'           => $hariEfektif,
            'hariLibur'             => $hariLibur,
            'jumlahHari'            => $jumlahHari,
            'attendanceDetails'     => $attendanceDetails ?? [],
            'bulan'                 => $bulan,
            'tahun'                 => $tahun,
            'body'                  => 'penilaian/penilaian_absen'
        ]);
    }

    public function save_absen()
    {
        $me      = $this->AuthModel->getById((int)session()->get('ID_AKUN'));
        $myRole  = (int)($me->ID_JABATAN ?? 0);
        $myUnit  = (int)($me->ID_UNIT ?? 0);
        $myId    = (int)($me->ID_AKUN ?? 0);

        $employeeId = (int)$this->request->getPost('employee_id');
        $bulan      = (int)($this->request->getPost('bulan') ?: date('m'));
        $tahun      = (int)($this->request->getPost('tahun') ?: date('Y'));

        $target = $this->AuthModel->getById($employeeId);
        if (!$target || !$this->isInScope($me, $target)) {
            $pesan = 'Pegawai tidak ditemukan / tidak dalam lingkup Anda.';
            if ($target) {
                $bolehLihat = \App\Services\Kpi\AbsenEmployeeScopeService::isViewAllRole($myRole);

                if (!$bolehLihat && $myRole === 40) {
                    $absenScope = new \App\Services\Kpi\AbsenEmployeeScopeService($this->db);
                    $unitIds = $absenScope->spvUnitIds($myId, $myUnit);
                    $bolehLihat = \App\Services\Kpi\AbsenEmployeeScopeService::canView(
                        $myRole,
                        $myId,
                        (int)$target->ID_AKUN,
                        (int)$target->ID_UNIT,
                        $unitIds
                    );
                }

                if ($bolehLihat) {
                    $pesan = 'Anda hanya dapat melihat data pegawai ini, tidak dapat mengisi penilaian.';
                }
            }

            return redirect()->to('/penilaian/absen')
                ->with('error', $pesan);
        }

        $attendanceCodes = ['KEHADIRAN', 'KEBERSIHAN', 'SERAGAM', 'KEPATUHAN_SOP'];
        $components = (new \App\Models\ModelKpiComponent())
            ->whereIn('code', $attendanceCodes)->findAll();
        $codeToComponent = [];
        foreach ($components as $c) {
            $codeToComponent[$c->code] = $c;
        }

        // Form mengirim: tanggal + 4 aspek sekaligus (skor_kehadiran, skor_kebersihan, dll)
        $tanggal = $this->request->getPost('tanggal');
        $confirm = (int)$this->request->getPost('confirm'); // 1 = user sudah konfirmasi

        if (empty($tanggal)) {
            return redirect()->to('/penilaian/absen?karyawan=' . $employeeId . '&bulan=' . $bulan . '&tahun=' . $tahun)
                ->with('error', 'Tanggal wajib diisi.');
        }

        // Validasi tanggal berada dalam bulan/tahun yang sedang dipilih
        if ((int)date('m', strtotime($tanggal)) !== $bulan || (int)date('Y', strtotime($tanggal)) !== $tahun) {
            return redirect()->to('/penilaian/absen?karyawan=' . $employeeId . '&bulan=' . $bulan . '&tahun=' . $tahun)
                ->with('error', 'Tanggal harus berada dalam bulan/tahun yang dipilih.');
        }

        // Collect input values — HANYA komponen yang diotorisasi untuk evaluator+target ini.
        $savedAnyAllowed = false;
        $inputValues = [];

        // Auto-scoring KEHADIRAN dari jam masuk aktual.
        // - Shift PAGI/SIANG: field jam_masuk
        // - Shift PS: dua field sekaligus — jam_masuk_pagi + jam_masuk_sore
        $attendanceSvc   = new \App\Services\Kpi\AttendanceInputService();
        $jamMasuk        = $this->request->getPost('jam_masuk');
        $jamMasukPagi    = $this->request->getPost('jam_masuk_pagi');
        $jamMasukSore    = $this->request->getPost('jam_masuk_sore');
        $shift           = (string)$this->request->getPost('shift');
        $attendanceType  = (string)($this->request->getPost('attendance_type') ?: 'NORMAL');
        $statusKehadiran = strtoupper((string)($this->request->getPost('kehadiran_status') ?: 'HADIR'));
        $statusLibur     = ['OFF', 'IZIN', 'SAKIT', 'CUTI'];
        $pendingKehadiran = null; // [sessions] yang akan disimpan setelah konfirmasi
        $savedOff = false;  // hari ini ditandai OFF (libur/istirahat)
        $markOff  = false;  // permintaan menandai OFF (dieksekusi setelah gate konfirmasi)
        $kehadiranActual = false; // ada evaluasi KEHADIRAN nyata (bukan OFF) tersimpan

        foreach ($codeToComponent as $code => $comp) {
            if (!\App\Services\Kpi\EvaluatorAuthorizationService::canEvaluateComponent(
                (int)$me->ID_AKUN,
                $employeeId,
                (string)$code
            )) {
                continue; // lewati komponen yang tidak berwenang (server-side).
            }

            $savedAnyAllowed = true;

            // SERAGAM kini dinilai dari centang foto absen mobile.
            if ($code === 'SERAGAM') {
                continue;
            }

            if ($code === 'KEHADIRAN' && in_array($statusKehadiran, $statusLibur, true)) {
                // Tandai libur/izin: hari tersebut tidak dihitung.
                // Nilai absensi TIDAK disimpan sebagai 0 (null) supaya tidak
                // tertukar dengan skor 0 (telat ≥15 menit). Pembersihan data
                // lama + penandaan dilakukan setelah gate konfirmasi.
                $savedOff = true;
                $markOff  = true;
                continue;
            }

            // KEHADIRAN: input jam masuk → auto-score (tidak disimpan di sini,
            // hanya dihitung sebagai preview; persist dilakukan setelah gate konfirmasi).
            if ($code === 'KEHADIRAN' && $shift !== '') {
                $sessions = [];
                if ($shift === 'PS') {
                    if ($jamMasukPagi !== null && $jamMasukPagi !== '') {
                        $sessions[] = ['shift' => 'PS', 'session' => 'PAGI', 'attendance_type' => $attendanceType, 'actual_time' => $jamMasukPagi];
                    }
                    if ($jamMasukSore !== null && $jamMasukSore !== '') {
                        $sessions[] = ['shift' => 'PS', 'session' => 'SORE', 'attendance_type' => $attendanceType, 'actual_time' => $jamMasukSore];
                    }
                } elseif ($jamMasuk !== null && $jamMasuk !== '') {
                    $sessions[] = ['shift' => $shift, 'session' => 'FULL', 'attendance_type' => $attendanceType, 'actual_time' => $jamMasuk];
                }

                if (!empty($sessions)) {
                    try {
                        $preview = $attendanceSvc->preview($sessions);
                        $pendingKehadiran = $sessions;
                        $inputValues['KEHADIRAN'] = [
                            'skor' => (int)round($preview['auto_score']),
                            'comp' => $comp,
                            'isOff' => false,
                            'isAuto' => true,
                        ];
                        continue; // JANGAN proses sebagai input manual
                    } catch (\Exception $e) {
                        // Gagal kalkulasi → biarkan jalur manual lama mengambil alih
                    }
                }
            }

            // Manual input (existing logic) — komponen lain, atau fallback
            $fieldName = 'skor_' . strtolower($code);
            $raw = $this->request->getPost($fieldName);
            $skor = (int)$raw;
            // "off" = 0 tersimpan sebagai raw_score 0; kosong ("-"/null) = tidak diubah.
            if ($raw !== null && $raw !== '' && $skor >= 0 && $skor <= 5) {
                $inputValues[$code] = [
                    'skor' => $skor,
                    'comp' => $comp,
                    'isOff' => ($skor === 0),
                ];
            }
        }

        if (!$savedAnyAllowed) {
            return redirect()->to('/penilaian/absen')
                ->with('error', 'Anda tidak berwenang menilai komponen absensi pegawai ini.');
        }

        if (empty($inputValues) && !$savedOff) {
            return redirect()->to('/penilaian/absen?karyawan=' . $employeeId . '&bulan=' . $bulan . '&tahun=' . $tahun)
                ->with('error', 'Tidak ada skor yang valid untuk disimpan (harus 1-5).');
        }

        // Cek apakah tanggal ini sudah memiliki data (untuk konfirmasi).
        // Penandaan OFF & pembatalan OFF juga perlu konfirmasi bila tanggal
        // sudah ada data / memang sedang ditandai OFF.
        if ($confirm !== 1 && ($markOff || !empty($inputValues))) {
            // Component IDs yang tersentuh: skor yang diubah + KEHADIRAN (bila OFF).
            $checkIds = array_map(function ($item) {
                return (int)$item['comp']->id;
            }, $inputValues);

            $kehadiranForOff = null;
            if ($markOff && isset($codeToComponent['KEHADIRAN'])) {
                $kehadiranForOff = $codeToComponent['KEHADIRAN'];
                $checkIds[] = (int)$kehadiranForOff->id;
            }
            $checkIds = array_values(array_unique($checkIds));

            $existingData = $this->db->table('kpi_evaluations')
                ->select('kpi_component_id, raw_score')
                ->where('employee_id', $employeeId)
                ->where('evaluator_id', (int)$me->ID_AKUN)
                ->where('evaluation_date', $tanggal)
                ->whereIn('kpi_component_id', $checkIds)
                ->get()
                ->getResultArray();

            $comparisons = [];

            if (!empty($existingData)) {
                // Ada data existing → butuh konfirmasi
                $existingByComponentId = [];
                foreach ($existingData as $row) {
                    $existingByComponentId[(int)$row['kpi_component_id']] = (float)$row['raw_score'];
                }

                // Build comparison data
                foreach ($inputValues as $code => $data) {
                    $compId = (int)$data['comp']->id;
                    if (isset($existingByComponentId[$compId])) {
                        $oldScore = (int)$existingByComponentId[$compId];
                        $newScore = $data['skor'];
                        if ($oldScore !== $newScore) {
                            $comparisons[] = [
                                'name' => $data['comp']->name,
                                'old' => $oldScore,
                                'new' => $newScore,
                            ];
                        }
                    }
                }

                if ($kehadiranForOff && isset($existingByComponentId[(int)$kehadiranForOff->id])) {
                    $comparisons[] = [
                        'name' => $kehadiranForOff->name,
                        'old' => (int)$existingByComponentId[(int)$kehadiranForOff->id],
                        'new' => $statusKehadiran,
                    ];
                }
            }

            // Hari ini sedang ditandai OFF oleh evaluator ini → konfirmasi pembatalan
            // sebelum menimpanya dengan data nyata.
            if (!$markOff) {
                $offExists = (new \App\Models\ModelKpiAttendanceOff())
                    ->where('employee_id', $employeeId)
                    ->where('evaluation_date', $tanggal)
                    ->where('evaluator_id', (int)$me->ID_AKUN)
                    ->countAllResults() > 0;
                if ($offExists) {
                    $comparisons[] = [
                        'name' => 'Status Kehadiran',
                        'old' => 'OFF/Izin',
                        'new' => 'Hadir / Dinilai',
                    ];
                }
            }

            if (!empty($comparisons)) {
                // Set session data untuk modal konfirmasi
                session()->setFlashdata('require_confirmation', [
                    'tanggal' => $tanggal,
                    'comparisons' => $comparisons,
                    'post_data' => $this->request->getPost(),
                ]);
                return redirect()->to('/penilaian/absen?karyawan=' . $employeeId . '&bulan=' . $bulan . '&tahun=' . $tahun);
            }
        }

        // Proceed to save (either no existing data, or user confirmed)
        $svc = new \App\Services\Kpi\KpiEvaluationService();
        $saved = 0;
        $autoDetail = '';

        // Hari ditandai OFF: buang data absensi lama & catat marker OFF
        // (nilai KEHADIRAN menjadi null — tidak tersimpan 0).
        $offModel = new \App\Models\ModelKpiAttendanceOff();
        if ($markOff) {
            $attendanceSvc->resetDay($employeeId, $tanggal, (int)$me->ID_AKUN);
            $offModel->markOff($employeeId, $tanggal, (int)$me->ID_AKUN);

            // Status libur/izin juga mengubah roster agar Jadwal Masuk, /absen,
            // dan KPI memakai status yang sama.
            (new \App\Services\Presensi\RosterService())
                ->simpanTanggal($employeeId, $tanggal, $statusKehadiran, null, (int)$me->ID_AKUN);

            $saved++;
        }

        // Persist auto-scoring KEHADIRAN (jam masuk aktual → nilai otomatis).
        if (!empty($pendingKehadiran)) {
            try {
                $attResult = $attendanceSvc->saveDailyAttendance(
                    $employeeId,
                    $tanggal,
                    (int)$me->ID_AKUN,
                    $pendingKehadiran
                );
                $saved++;
                $kehadiranActual = true;
                $autoDetail = sprintf(
                    ' | KEHADIRAN (auto): nilai %s, telat %d menit',
                    $attResult['auto_score'],
                    $attResult['late_minutes']
                );
            } catch (\Exception $e) {
                $autoDetail = ' | KEHADIRAN (auto) gagal: ' . $e->getMessage();
            }
        }

        foreach ($inputValues as $code => $data) {
            if ($code === 'KEHADIRAN' && !empty($pendingKehadiran)) {
                continue; // sudah disimpan otomatis lewat saveDailyAttendance
            }

            $result = $svc->recordEvaluation([
                'employee_id'      => $employeeId,
                'kpi_component_id' => (int)$data['comp']->id,
                'evaluator_id'     => (int)$me->ID_AKUN,
                'evaluation_date'  => $tanggal,
                'raw_score'        => $data['skor'],
                'max_score'        => 5,
                'notes'            => 'Absensi: ' . $data['comp']->name . ' (Skor: ' . $data['skor'] . '/5)',
            ]);

            if ($result['success']) {
                $saved++;
                if ($code === 'KEHADIRAN') {
                    $kehadiranActual = true;
                }
            }
        }

        // Ada evaluasi KEHADIRAN nyata tersimpan → batalkan penandaan OFF.
        if ($kehadiranActual) {
            $offModel->clearOff($employeeId, $tanggal, (int)$me->ID_AKUN);
        }

        // Koreksi manual menimpa baris hasil sinkronisasi absen mobile.
        if ($saved > 0 && ($kehadiranActual || $markOff)) {
            try {
                (new \App\Services\Kpi\PresensiAttendanceSyncService())
                    ->clearAutoForManual($employeeId, $tanggal, (int)$me->ID_AKUN, $markOff);
            } catch (\Throwable $e) {
                log_message('error', 'Bersihkan absen otomatis gagal: ' . $e->getMessage());
            }
        }

        $message = $savedOff && $saved === 1
            ? 'Tanggal ' . date('d M Y', strtotime($tanggal)) . ' ditandai ' . $statusKehadiran . ' — tidak dihitung dalam absensi.'
            : 'Skor absensi ' . date('d M Y', strtotime($tanggal)) . ' tersimpan (' . $saved . ' komponen).' . $autoDetail;

        return redirect()->to('/penilaian/absen?karyawan=' . $employeeId . '&bulan=' . $bulan . '&tahun=' . $tahun)
            ->with('success', $message);
    }

    /**
     * Lembur & bon dari kas_keluar (kategori 10) + sisa kasbon pegawai.
     * Dipakai bersama oleh slip gaji dan estimasi THP di /penilaian_kinerja
     * supaya kedua halaman memakai angka yang sama.
     *
     * @return array{bon: float, lembur: float, kasbon: int, potongan: float, bonus: float}
     */
    private function salaryExtras(
        int $employeeId,
        ?string $bulan,
        ?string $tahun
    ): array {
        $startMonth = (($tahun ?: date('Y')) . '-' . str_pad((string) ($bulan ?: date('m')), 2, '0', STR_PAD_LEFT) . '-01');
        $endMonth = date('Y-m-t', strtotime($startMonth));

        $sum = function (string $kata) use ($employeeId, $startMonth, $endMonth): float {
            return (float) ($this->db->table('kas_keluar kk')
                ->selectSum('kk.jumlah', 'total')
                ->where('kk.kategori_idkategori', 10)
                ->where('kk.penerima', $employeeId)
                ->where('kk.tanggal >=', $startMonth)
                ->where('kk.tanggal <=', $endMonth)
                ->like('kk.deskripsi', $kata)
                ->get()
                ->getRow()
                ->total ?? 0);
        };

        // Periode penilaian = periode gaji. Gaji November yang dibayar
        // 1 Desember tetap dibaca sebagai periode 2026-11.
        $period = ($tahun ?: date('Y')) . '-' . str_pad((string) ($bulan ?: date('m')), 2, '0', STR_PAD_LEFT);

        // Periode yang payrollnya sudah dibayar memakai potongan kasbon yang
        // benar-benar terjadi (termasuk 0). Sisa outstanding saat ini bisa
        // sudah lunas, atau berisi kasbon baru yang bukan milik periode ini.
        $kasbon = null;
        try {
            $builder = $this->db->table('finance_payroll')
                ->select('potongan_kasbon')
                ->where('pegawai_id', $employeeId)
                ->where('status', 'dibayar');
            \App\Models\ModelFinancePayroll::scopePeriode($builder, $period);
            $paid = $builder
                ->orderBy('id', 'DESC')
                ->get()->getRow();
            if ($paid !== null) {
                $kasbon = (int) round((float) ($paid->potongan_kasbon ?? 0));
            }
        } catch (\Throwable $e) {
            $kasbon = null;
        }

        if ($kasbon === null) {
            try {
                $kasbon = (new \App\Services\Finance\HutangPiutangService())->getSisaKasbonPegawai($employeeId);
            } catch (\Throwable $e) {
                $kasbon = 0;
            }
        }

        // Penyesuaian manual (SP / bonus kinerja) untuk periode yang sama.
        $potonganKeterangan = '';
        $bonusKeterangan = '';
        try {
            $adjustmentModel = new \App\Models\ModelPayrollAdjustment();
            $potongan = $adjustmentModel->totalForPeriod($employeeId, $period, \App\Models\ModelPayrollAdjustment::POTONGAN);
            $bonus = $adjustmentModel->totalForPeriod($employeeId, $period, \App\Models\ModelPayrollAdjustment::BONUS);
            $potonganKeterangan = (string) ($adjustmentModel->forPeriod($employeeId, $period, \App\Models\ModelPayrollAdjustment::POTONGAN)->keterangan ?? '');
            $bonusKeterangan = (string) ($adjustmentModel->forPeriod($employeeId, $period, \App\Models\ModelPayrollAdjustment::BONUS)->keterangan ?? '');
        } catch (\Throwable $e) {
            $potongan = 0;
            $bonus = 0;
        }

        return [
            'bon' => $sum('bon'),
            'lembur' => $this->lemburPeriode($employeeId, $startMonth),
            'kasbon' => $kasbon,
            'potongan' => $potongan,
            'bonus' => $bonus,
            'potongan_keterangan' => $potonganKeterangan,
            'bonus_keterangan' => $bonusKeterangan,
        ];
    }

    /**
     * Lembur satu periode dengan sumber yang sama seperti PayrollGenerator.
     *
     * Sejak November 2026 lembur dihitung dari roster shift FULL yang sudah
     * lewat (Teknisi & Kepala Toko); periode sebelumnya tetap memakai kas_keluar
     * kategori 10.
     */
    private function lemburPeriode(int $employeeId, string $startMonth): float
    {
        $bulan = substr($startMonth, 0, 7);
        $service = new \App\Services\Payroll\AttendanceOvertimeService($this->db);

        if ($service->sumberPeriode($bulan) === 'presensi') {
            return (float) $service->untukPegawai($employeeId, $bulan)['nominal'];
        }

        $endMonth = date('Y-m-t', strtotime($startMonth));

        return (float) ($this->db->table('kas_keluar kk')
            ->selectSum('kk.jumlah', 'total')
            ->where('kk.kategori_idkategori', 10)
            ->where('kk.penerima', $employeeId)
            ->where('kk.tanggal >=', $startMonth)
            ->where('kk.tanggal <=', $endMonth)
            ->like('kk.deskripsi', 'lembur')
            ->get()
            ->getRow()
            ->total ?? 0);
    }

    public function slip_gaji($idakun)
    {
        // SPV hanya boleh mencetak slip dirinya sendiri; slip karyawan lain
        // tidak boleh diakses lewat URL langsung.
        if ((int) session()->get('ID_JABATAN') === 40
            && (int) session()->get('ID_AKUN') !== (int) $idakun) {
            return redirect()->to(base_url('penilaian_kinerja'))
                ->with('error', 'SPV hanya dapat mengakses slip gaji sendiri.');
        }

        $awal_bulan = date('01 m');
        $akhir_bulan = date('t m Y');

        $bulan = $this->request->getGet('bulan');
        $tahun = $this->request->getGet('tahun');

        $namajabatan = $this->db->table('jabatan')
            ->select('jabatan.*')
            ->join('akun', 'akun.ID_JABATAN = jabatan.ID_JABATAN')
            ->where('akun.ID_AKUN', $idakun)
            ->get()
            ->getRowArray();

        $jalanunit = $this->db->table('unit')
            ->select('unit.*')
            ->join('akun', 'akun.ID_UNIT = unit.idunit')
            ->where('akun.ID_AKUN', $idakun)
            ->get()
            ->getRowArray();

        // =========================================================
        // KPI SCORES (context slip_gaji) — KpiCalculationService
        // =========================================================
        $kpiService = new \App\Services\Kpi\KpiCalculationService();
        $kpi = $kpiService->calculateForSalary((int) $idakun, (string) $bulan, (string) $tahun, 'slip_gaji');

        // =========================================================
        // BON & LEMBUR — source existing (kas_keluar, kategori 10)
        // difilter sesuai bulan & tahun yang dipilih pada slip gaji
        // =========================================================
        $extras = $this->salaryExtras((int) $idakun, $bulan, $tahun);
        $bon = $extras['bon'];
        $lembur = $extras['lembur'];
        $kasbon = $extras['kasbon'];
        $potongan = $extras['potongan'];
        $bonus = $extras['bonus'];

        // =========================================================
        // SALARY COMPOSITION — SalaryCalculationService (context slip_gaji)
        // =========================================================
        $periodDate = (($tahun ?: date('Y')) . '-' . ($bulan ?: date('m')) . '-15');

        $salaryService = new \App\Services\Payroll\SalaryCalculationService();
        $result = $salaryService->calculateSalary(
            (int) $idakun,
            $kpi['jabatan'],
            $kpi['unit'],
            'slip_gaji',
            [
                'TUNJANGAN_KINERJA' => $kpi['skor_total'],
                'TUNJANGAN_ABSEN'   => $kpi['skor_total2'],
            ],
            $kpi['akun']->tunjangan_penempatan,
            $kpi['insentif'],
            (float) $lembur,
            (float) $bon,
            $periodDate
        );

        $compByCode = [];
        foreach (($result['components'] ?? []) as $comp) {
            $compByCode[$comp['component_code']] = (float) $comp['amount'];
        }

        // View slip_gaji menghitung TOTAL(A)=gaji+lembur dan BERSIH=gaji+lembur-bon.
        // Maka gaji yang dikirim = total_gaji - lembur + bon (basis tanpa bon/lembur).
        $gaji = (float) $result['total_gaji'] - (float) $result['lembur'] + (float) $result['bon'];

        return view('cetak/slip_gaji', [
            'pegawai'              => $kpi['karyawan'],
            'jabatan'              => $namajabatan,
            'unit'                 => $jalanunit,
            'gaji_pokok'           => $compByCode['GAJI_POKOK'] ?? $result['subtotal_before_incentive'] ?? 0,
            'tunjangan_kinerja'    => $compByCode['TUNJANGAN_KINERJA'] ?? 0,
            'tunjangan_absen'      => $compByCode['TUNJANGAN_ABSEN'] ?? 0,
            'insentif'             => $result['incentive'],
            'tunjangan_penempatan' => $result['placement_allowance'],
            'gaji'                 => $gaji,
            'bon'                  => $bon,
            'kasbon'               => $kasbon,
            'potongan'             => $potongan,
            'bonus'                => $bonus,
            'potongan_keterangan'  => $extras['potongan_keterangan'],
            'bonus_keterangan'     => $extras['bonus_keterangan'],
            'lembur'               => $lembur,
            'bulan'                => $bulan,
            'tahun'                => $tahun,
            'awal_bulan'           => $awal_bulan,
            'akhir_bulan'          => $akhir_bulan,
            'probation'            => !empty($result['probation']),
            'hari_hadir'           => (int) ($result['hari_hadir'] ?? 0),
        ]);
    }

    public function gaji()
    {
        // Halaman payroll lintas karyawan tidak untuk SPV.
        if ((int) session()->get('ID_JABATAN') === 40) {
            return redirect()->to(base_url('penilaian_kinerja'))
                ->with('error', 'SPV tidak memiliki akses ke halaman gaji.');
        }

        $bulan = $this->request->getGet('bulan') ?? date('m');
        $tahun = $this->request->getGet('tahun') ?? date('Y');

        $list_karyawan = $this->db->table('akun')
            ->where('STATUS_PEGAWAI', 1)
            ->where('TERIMA_GAJI', 1)
            ->get()
            ->getResultArray();

        $selected_karyawan = session()->get('ID_AKUN');
        if (!$selected_karyawan && !empty($list_karyawan)) {
            $selected_karyawan = $list_karyawan[0]['ID_AKUN'];
        }

        // =========================================================
        // KPI SCORES (context gaji) — KpiCalculationService
        // =========================================================
        $kpiService = new \App\Services\Kpi\KpiCalculationService();
        $kpi = $kpiService->calculateForSalary((int) $selected_karyawan, (string) $bulan, (string) $tahun, 'gaji');

        // =========================================================
        // SALARY COMPOSITION — SalaryCalculationService (context gaji)
        // =========================================================
        $periodDate = "$tahun-$bulan-15";
        $salaryService = new \App\Services\Payroll\SalaryCalculationService();
        $result = $salaryService->calculateSalary(
            (int) $selected_karyawan,
            $kpi['jabatan'],
            $kpi['unit'],
            'gaji',
            [
                'TUNJANGAN_KINERJA' => $kpi['skor_total'],
                'TUNJANGAN_ABSEN'   => $kpi['skor_total2'],
            ],
            $kpi['akun']->tunjangan_penempatan,
            $kpi['insentif'],
            0.0,
            0.0,
            $periodDate
        );

        $compByCode = [];
        foreach (($result['components'] ?? []) as $comp) {
            $compByCode[$comp['component_code']] = (float) $comp['amount'];
        }

        return view('template', [
            'list_karyawan'        => $list_karyawan,
            'selected_karyawan'    => $selected_karyawan,
            'karyawan'             => $kpi['karyawan'],
            'detail_kpi'           => $kpi['detail_kpi'],
            'detail_absen'         => $kpi['detail_absen'],
            'aktual_omset_unit'    => $kpi['aktual_omset_unit'],
            'skor_total'           => $kpi['skor_total'],
            'tunjangan_kinerja'    => $compByCode['TUNJANGAN_KINERJA'] ?? 0,
            'tunjangan_absen'      => $compByCode['TUNJANGAN_ABSEN'] ?? 0,
            'insentif'             => $result['incentive'],
            'tunjangan_penempatan' => $kpi['akun'],
            'gaji_pokok'           => $compByCode['GAJI_POKOK'] ?? $kpi['gaji_pokok'],
            'gaji'                 => $result['total_gaji'],
            'bulan'                => $bulan,
            'tahun'                => $tahun,
            'body'                 => 'penilaian/gaji'
        ]);
    }

    /**
     * UI Input Absensi Modern: jam masuk → auto-scoring.
     * GET: tampilkan form + list absensi bulan ini.
     * 
     * @return string
     */
    public function attendance_input()
    {
        $me = $this->AuthModel->getById((int)session()->get('ID_AKUN'));
        $myRole = (int)($me->ID_JABATAN ?? 0);
        $myUnit = (int)($me->ID_UNIT ?? 0);
        $myId = (int)($me->ID_AKUN ?? 0);

        $date = $this->request->getGet('date') ?: date('Y-m-d');
        $targetId = (int)($this->request->getGet('target_id') ?: 0);

        // Scope employees yang boleh diinput absensinya
        $scopeUnits = $this->getScopeUnits($myRole, $myUnit, $myId);
        $allowedTargets = \App\Services\Kpi\EvaluatorAuthorizationService::allowedTargetJabatans($myRole, $myUnit);

        $builder = $this->db->table('akun a')
            ->select('a.ID_AKUN, a.NAMA_AKUN, a.ID_JABATAN, j.NAMA_JABATAN, a.ID_UNIT, u.NAMA_UNIT')
            ->join('jabatan j', 'j.ID_JABATAN = a.ID_JABATAN', 'left')
            ->join('unit u', 'u.idunit = a.ID_UNIT', 'left')
            ->where('a.STATUS_PEGAWAI', 1)
            ->groupStart()
            ->where('a.deleted', null)
            ->orWhere('a.deleted', 0)
            ->groupEnd();

        if (!in_array($myRole, [1, 2], true) && !empty($allowedTargets)) {
            // Filter hanya target yang boleh dinilai KEHADIRAN oleh evaluator ini.
            $kehadiranTargets = array_values(array_filter($allowedTargets, function ($j) use ($myRole, $myUnit) {
                // CS (42) hanya boleh dinilai KEHADIRAN oleh Admin/Kasir (35) & Kepala Toko (41) di Unit 1.
                if ((int)$j === 42 && in_array($myRole, [35, 41], true) && $myUnit !== 1) {
                    return false;
                }

                return in_array(
                    'KEHADIRAN',
                    \App\Services\Kpi\EvaluatorAuthorizationService::allowedComponents($myRole, $myUnit, (int)$j),
                    true
                );
            }));
            if (!empty($kehadiranTargets)) {
                $builder->whereIn('a.ID_JABATAN', $kehadiranTargets);
            }

            if ($scopeUnits !== null) {
                $builder->whereIn('a.ID_UNIT', $scopeUnits);
            }
        }

        $employees = $builder->orderBy('a.NAMA_AKUN', 'ASC')->get()->getResult();

        // Jika targetId dipilih, ambil data absensi existing
        $attendanceData = null;
        $target = null;
        if ($targetId > 0) {
            $target = $this->AuthModel->getById($targetId);
            $svc = new \App\Services\Kpi\AttendanceInputService();
            $attendanceData = $svc->getDailyScore($targetId, $date);
        }

        // List absensi bulan ini untuk target
        $monthlyList = [];
        if ($targetId > 0) {
            $period = explode('-', $date);
            $year = (int)$period[0];
            $month = (int)$period[1];

            $kehadiranComp = $this->db->table('kpi_components')
                ->where('code', 'KEHADIRAN')
                ->get()->getRow();

            $monthStart = sprintf('%04d-%02d-01', $year, $month);
            $monthEnd   = date('Y-m-t', strtotime($monthStart));

            if ($kehadiranComp) {
                $monthlyList = $this->db->table('kpi_evaluations e')
                    ->select('e.evaluation_date, e.raw_score, d.shift, d.session, d.attendance_type, d.actual_time, d.late_minutes, d.auto_score')
                    ->join('kpi_attendance_detail d', 'd.evaluation_id = e.id', 'left')
                    ->where('e.employee_id', $targetId)
                    ->where('e.kpi_component_id', (int)$kehadiranComp->id)
                    ->where('e.evaluation_date >=', $monthStart)
                    ->where('e.evaluation_date <=', $monthEnd)
                    ->orderBy('e.evaluation_date', 'DESC')
                    ->get()->getResult();
            }

            // Tanggal izin tidak punya kpi_evaluations; tampilkan dari roster
            // supaya status cuti/sakit/izin tetap terlihat di halaman ini.
            $tanggalHadir = [];
            foreach ($monthlyList as $row) {
                $tanggalHadir[$row->evaluation_date] = true;
            }

            $rosterIzin = $this->db->table('presensi_roster')
                ->select('tanggal, shift, keterangan')
                ->where('akun_idakun', $targetId)
                ->whereIn('shift', ['IZIN', 'SAKIT', 'CUTI'])
                ->where('tanggal >=', $monthStart)
                ->where('tanggal <=', $monthEnd)
                ->get()->getResult();

            foreach ($rosterIzin as $row) {
                if (isset($tanggalHadir[$row->tanggal])) {
                    continue;
                }

                $monthlyList[] = (object) [
                    'evaluation_date' => $row->tanggal,
                    'raw_score'       => null,
                    'shift'           => $row->shift,
                    'session'         => null,
                    'attendance_type' => $row->shift,
                    'actual_time'     => null,
                    'late_minutes'    => null,
                    'auto_score'      => null,
                    'keterangan'      => $row->keterangan,
                ];
            }

            usort($monthlyList, static fn ($a, $b) => strcmp($b->evaluation_date, $a->evaluation_date));
        }

        return view('template', [
            'akun' => $me,
            'body' => 'penilaian_kpi/attendance_input',
            'employees' => $employees,
            'target' => $target,
            'targetId' => $targetId,
            'date' => $date,
            'attendanceData' => $attendanceData,
            'monthlyList' => $monthlyList,
        ]);
    }

    /**
     * POST: simpan absensi (jam masuk → auto-score).
     * 
     * @return \CodeIgniter\HTTP\RedirectResponse
     */
    public function attendance_save()
    {
        $targetId = (int)$this->request->getPost('target_id');
        $date = $this->request->getPost('date');
        $shift = $this->request->getPost('shift');
        $session = $this->request->getPost('session') ?: 'FULL';
        $attendanceType = $this->request->getPost('attendance_type') ?: 'NORMAL';
        $actualTime = $this->request->getPost('actual_time');

        $me = $this->AuthModel->getById((int)session()->get('ID_AKUN'));
        $myId = (int)($me->ID_AKUN ?? 0);

        try {
            $svc = new \App\Services\Kpi\AttendanceInputService();
            $result = $svc->saveAttendance(
                $targetId,
                $date,
                $shift,
                $session,
                $attendanceType,
                $actualTime,
                $myId
            );

            try {
                (new \App\Services\Kpi\PresensiAttendanceSyncService())
                    ->clearAutoForManual($targetId, $date, $myId, false);
            } catch (\Throwable $e) {
                log_message('error', 'Bersihkan absen otomatis gagal: ' . $e->getMessage());
            }

            session()->setFlashdata('success', 'Absensi berhasil disimpan. Nilai otomatis: ' . $result['auto_score'] . ', Telat: ' . $result['late_minutes'] . ' menit.');
        } catch (\Exception $e) {
            session()->setFlashdata('error', 'Gagal menyimpan absensi: ' . $e->getMessage());
        }

        return redirect()->to(base_url('penilaian-kpi/attendance-input?target_id=' . $targetId . '&date=' . $date));
    }
}
