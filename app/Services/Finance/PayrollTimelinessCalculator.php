<?php

namespace App\Services\Finance;

use App\Models\ModelFinancePayroll;
use Config\Database;

/**
 * KPI Ketepatan Pembayaran Payroll (auto).
 *
 * Sumber = tabel finance_payroll (register gaji Finance). Satu baris = satu
 * pembayaran gaji dengan:
 *  - periode   : bulan gaji (YYYY-MM); boleh beda dari due_date.
 *  - due_date  : jatuh tempo pembayaran (jadwal gajian).
 *  - paid_date : tanggal aktual dibayar (NULL = belum dibayar).
 *
 * Periode dinilai : baris yang PERIODE-nya sama dengan bulan evaluasi. Jadi
 *                   gaji November yang dibayar 1 Desember tetap dinilai di
 *                   KPI November; due_date hanya menentukan tepat/terlambat.
 *                   Baris lama tanpa periode memakai bulan due_date.
 *
 * Klasifikasi:
 *  - Tepat      : paid_date <= due_date.
 *  - Terlambat  : paid_date > due_date, ATAU belum dibayar & hari ini > due_date
 *                  (dianggap terlambat).
 *  - Open       : belum dibayar & hari ini <= due_date → tidak dinilai.
 *
 * Skor = Tepat / (Tepat + Terlambat) x 100. Tanpa record → null (data_kosong).
 *
 * Baris payroll pegawai Finance (jabatan 0) DIKECUALIKAN dari penilaian
 * (klasifikasi "Dikecualikan (Finance)"). Gaji Finance dihitung dari KPI
 * Finance yang salah satu komponennya adalah KPI Payroll ini, sehingga
 * menilai barisnya sendiri membuat nilai gaji bergantung pada status bayar
 * gaji itu sendiri.
 */
class PayrollTimelinessCalculator implements FinanceCalculatorInterface
{
    protected $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    public function calculate(int $unitId, int $month, int $year): array
    {
        $startDate = sprintf('%04d-%02d-01', $year, $month);
        $endDate = date('Y-m-t', strtotime($startDate));
        $periode = sprintf('%04d-%02d', $year, $month);
        $today = date('Y-m-d');

        $model = new ModelFinancePayroll();
        $builder = $model->builder();
        $builder->where('unit_id', $unitId);
        ModelFinancePayroll::scopePeriode($builder, $periode);
        $rows = $builder
            ->orderBy('due_date', 'ASC')
            ->get()
            ->getResult();

        $financeIds = $this->financeEmployeeIds();
        $tepat = 0;
        $terlambat = 0;
        $open = 0;
        $items = [];

        foreach ($rows as $row) {
            $paid = $row->paid_date ?: null;

            if (in_array((int) ($row->pegawai_id ?? 0), $financeIds, true)) {
                $klasifikasi = 'Dikecualikan (Finance)';
            } elseif ($paid !== null) {
                if ($paid <= $row->due_date) {
                    $klasifikasi = 'Tepat Waktu';
                    $tepat++;
                } else {
                    $klasifikasi = 'Terlambat';
                    $terlambat++;
                }
            } else {
                if ($today > $row->due_date) {
                    $klasifikasi = 'Terlambat (belum dibayar)';
                    $terlambat++;
                } else {
                    $klasifikasi = 'Belum jatuh tempo (open)';
                    $open++;
                }
            }

            $items[] = [
                'id' => (int) $row->id,
                'period' => ModelFinancePayroll::periodeOf($row),
                'due_date' => $row->due_date,
                'paid_date' => $paid,
                'total' => (float) ($row->total ?? 0),
                'status' => $row->status,
                'notes' => $row->notes,
                'klasifikasi' => $klasifikasi,
            ];
        }

        $dinilai = $tepat + $terlambat;
        $score = $dinilai > 0 ? round(($tepat / $dinilai) * 100, 2) : null;

        return [
            'score' => $score,
            'status' => $dinilai > 0 ? 'ok' : (empty($rows) ? 'data_kosong' : 'belum_dinilai'),
            'detail' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'tepat' => $tepat,
                'terlambat' => $terlambat,
                'open' => $open,
                'dinilai' => $dinilai,
                'total_payroll' => array_sum(array_column($items, 'total')),
                'items' => $items,
            ],
        ];
    }

    /**
     * ID akun pegawai Finance (jabatan 0).
     *
     * @return int[]
     */
    private function financeEmployeeIds(): array
    {
        $rows = $this->db->table('akun')
            ->select('ID_AKUN')
            ->where('ID_JABATAN', 0)
            ->get()
            ->getResultArray();

        return array_map(static fn ($row) => (int) $row['ID_AKUN'], $rows);
    }
}