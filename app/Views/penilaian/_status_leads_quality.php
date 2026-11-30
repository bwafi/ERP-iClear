<?php
/**
 * Status komponen "Leads & Kualitas Leads" (KPI Kepala Divisi).
 *
 * Komponen ini gabungan dua sub-kriteria — volume leads terhadap target
 * dan kualitas (qualified / leads) — sehingga statusnya tidak boleh hanya
 * "Target tercapai" saat volume sudah lewat target padahal rasio qualified
 * masih rendah.
 *
 * Variabel:
 *   $kpi array<string,mixed> baris detail_kpi: actual (jumlah leads),
 *        target (target leads), qualified (leads berkualitas).
 */

$kpi = $kpi ?? [];

$leads     = max(0, (int) ($kpi['actual'] ?? 0));
$target    = max(0, (int) round((float) ($kpi['target'] ?? 0)));
$qualified = max(0, (int) ($kpi['qualified'] ?? 0));

$qualityPct  = $leads > 0 ? $qualified / $leads * 100 : 0.0;
$leadsOk     = $target > 0 && $leads >= $target;
$qualityOk   = $leads > 0 && $qualified >= $leads;
$kurangLeads = max($target - $leads, 0);

$angka = static fn (int $nilai): string => number_format($nilai, 0, ',', '.');
?>
<span class="d-block text-<?= $leadsOk ? 'success' : 'danger' ?> fw-medium small">
    <i class="fa <?= $leadsOk ? 'fa-check' : 'fa-arrow-down' ?> me-1" aria-hidden="true"></i>
    Leads <?= $angka($leads) ?> / <?= $angka($target) ?><?php if (! $leadsOk): ?> &middot; kurang <?= $angka($kurangLeads) ?><?php endif; ?>
</span>
<span class="d-block text-<?= $qualityOk ? 'success' : 'danger' ?> fw-medium small mt-1">
    <i class="fa <?= $qualityOk ? 'fa-check' : 'fa-times' ?> me-1" aria-hidden="true"></i>
    Kualitas <?= number_format($qualityPct, 2, ',', '.') ?>% (<?= $angka($qualified) ?> dari <?= $angka($leads) ?>)
</span>
