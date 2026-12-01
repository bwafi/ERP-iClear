<?php

namespace App\Models;

use CodeIgniter\Model;

class ModelFinancePayroll extends Model
{
    protected $table = 'finance_payroll';
    protected $primaryKey = 'id';
    protected $returnType = 'object';
    protected $allowedFields = [
        'unit_id',
        'pegawai_id',
        'periode',
        'due_date',
        'paid_date',
        'status',
        'total',
        'potongan_kasbon',
        'potongan_lain',
        'bonus_lain',
        'total_bersih',
        'notes',
        'created_by',
        'sumber',
    ];

    protected $useTimestamps = true;
    protected $createdField = 'created_at';
    protected $updatedField = 'updated_at';

    /**
     * Periode gaji (YYYY-MM) dari satu baris payroll.
     *
     * `due_date` hanyalah tanggal bayar dan boleh jatuh di bulan berikutnya
     * (mis. gaji November dibayar 1 Desember). Baris lama sebelum kolom
     * `periode` ada tetap didukung lewat fallback ke bulan `due_date`.
     *
     * @param object|array $row
     */
    public static function periodeOf($row): string
    {
        $periode = trim((string) (is_array($row) ? ($row['periode'] ?? '') : ($row->periode ?? '')));
        if (preg_match('/^\d{4}-\d{2}$/', $periode) === 1) {
            return $periode;
        }

        $dueDate = (string) (is_array($row) ? ($row['due_date'] ?? '') : ($row->due_date ?? ''));

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate) === 1
            ? substr($dueDate, 0, 7)
            : '';
    }

    /**
     * Batasi query builder ke satu periode gaji.
     *
     * Baris lama yang `periode`-nya masih NULL dicocokkan lewat rentang
     * `due_date` supaya data sebelum migrasi tidak hilang dari daftar.
     *
     * @param \CodeIgniter\Database\BaseBuilder $builder
     */
    public static function scopePeriode($builder, string $periode, string $prefix = ''): void
    {
        $from = $periode . '-01';
        $to   = date('Y-m-t', strtotime($from));

        $builder->groupStart()
            ->where($prefix . 'periode', $periode)
            ->orGroupStart()
                ->where($prefix . 'periode', null)
                ->where($prefix . 'due_date >=', $from)
                ->where($prefix . 'due_date <=', $to)
            ->groupEnd()
        ->groupEnd();
    }

    public function getByUnitAndRange(int $unitId, string $startDate, string $endDate): array
    {
        return $this->where('unit_id', $unitId)
            ->where('due_date >=', $startDate)
            ->where('due_date <=', $endDate)
            ->orderBy('due_date', 'ASC')
            ->findAll();
    }

    /**
     * Update satu baris register gaji.
     *
     * Kolom yang boleh diubah sengaja dibatasi: `unit_id` dan `pegawai_id`
     * tidak pernah disentuh supaya baris tetap menunjuk orang dan unit yang
     * sama, dan `paid_date` hanya boleh diisi lewat penandaan lunas
     * (Payroll::bayar()) yang sekaligus menghitung potongan kasbonnya.
     */
    public function updateRegister(int $id, array $data): bool
    {
        $ubah = [];

        foreach (['total', 'due_date', 'notes'] as $kolom) {
            if (array_key_exists($kolom, $data)) {
                $ubah[$kolom] = $data[$kolom];
            }
        }

        if ($ubah === []) {
            return false;
        }

        $ubah['sumber'] = 'manual';

        return (bool) $this->update($id, $ubah);
    }
}