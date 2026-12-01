<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Pisahkan periode gaji dari tanggal bayar.
 *
 * Sebelumnya `finance_payroll.due_date` dipakai sebagai periode di banyak
 * tempat. Akibatnya gaji November yang dibayar 1 Desember dianggap periode
 * Desember: bonus/potongan tersimpan di `payroll_adjustment.period = 2026-12`,
 * daftar payroll tidak muncul di filter November, dan generate ulang bisa
 * membuat baris ganda.
 *
 * `periode` menyimpan bulan gaji (YYYY-MM); `due_date` tetap tanggal bayar.
 */
class AddPeriodeToFinancePayroll extends Migration
{
    public function up()
    {
        if (! $this->db->fieldExists('periode', 'finance_payroll')) {
            $this->forge->addColumn('finance_payroll', [
                'periode' => [
                    'type' => 'CHAR', 'constraint' => 7, 'null' => true,
                ],
            ]);

            $this->db->query(
                'ALTER TABLE finance_payroll ADD INDEX idx_payroll_unit_periode (unit_id, periode)'
            );
        }

        // Backfill: baris lama memakai bulan due_date sebagai periode.
        $rows = $this->db->table('finance_payroll')
            ->select('id, due_date')
            ->where('periode', null)
            ->get()
            ->getResult();

        foreach ($rows as $row) {
            $dueDate = (string) ($row->due_date ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate) !== 1) {
                continue;
            }

            $this->db->table('finance_payroll')
                ->where('id', $row->id)
                ->update(['periode' => substr($dueDate, 0, 7)]);
        }

        // Koreksi data: gaji November 2026 dibayar 1 Desember. Periode gaji
        // tetap November walau tanggal bayarnya Desember.
        $this->db->table('finance_payroll')
            ->where('due_date', '2026-12-01')
            ->update(['periode' => '2026-11']);
    }

    public function down()
    {
        if (! $this->db->fieldExists('periode', 'finance_payroll')) {
            return;
        }

        try {
            $this->db->query('ALTER TABLE finance_payroll DROP INDEX idx_payroll_unit_periode');
        } catch (\Throwable $e) {
            // Index mungkin tidak ada (mis. dibuat manual); abaikan.
        }

        $this->forge->dropColumn('finance_payroll', 'periode');
    }
}
