<?php
helper('terbilang');

$namaBulan = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
];

$periode = (string) ($periode ?? date('Y-m'));
[$tahun, $bulan] = array_map('intval', explode('-', $periode));
$periodeLabel = ($namaBulan[$bulan] ?? '-') . ' ' . $tahun;

$tanggalTs = strtotime((string) ($invoice_date ?? date('Y-m-d')));
$tanggalLabel = $tanggalTs
    ? date('d', $tanggalTs) . ' ' . ($namaBulan[(int) date('n', $tanggalTs)] ?? '-') . ' ' . date('Y', $tanggalTs)
    : (string) ($invoice_date ?? '-');

$royalti         = (int) round($royalti ?? 0);
$gajiCabangTotal = (int) round($gaji_cabang_total ?? 0);
$hoTotal         = (int) round($ho_total ?? 0);
// Mode rincian gaji: dokumen unit pribadi tanpa royalti, nomor invoice,
// maupun bagian pembayaran.
$rincianGaji     = ! empty($rincian_gaji);
$total           = $rincianGaji ? $gajiCabangTotal + $hoTotal : $royalti + $gajiCabangTotal + $hoTotal;

$rp = static function ($angka): string {
    return 'Rp ' . number_format((int) $angka, 0, ',', '.');
};

// Alamat penerbit dipisah sebelum "Kota ..." agar tidak menyisakan satu kata
// di baris terakhir. Isi tetap berasal dari konfigurasi.
$alamatUsaha = (string) ($alamat_usaha ?? '');
$alamatUsahaHtml = nl2br(esc(str_replace(', Kota ', ",\nKota ", $alamatUsaha)));

$gajiCabang  = is_array($gaji_cabang ?? null) ? $gaji_cabang : [];
$hoEmployees = is_array($ho_employees ?? null) ? $ho_employees : [];
$adaRincian  = $gajiCabang !== [] || $hoEmployees !== [];
$jumlahCabang = count($gajiCabang);
$jumlahHo     = count($hoEmployees);

// Wordmark mengikuti referensi: dua kata terakhir memakai aksen teal.
$namaUsaha = trim((string) ($nama_usaha ?? 'CV. ICLEAR DIGITAL SOLUSI'));
$kataUsaha = preg_split('/\s+/', $namaUsaha) ?: [];
$brandUtama = $namaUsaha;
$brandAksen = '';
if (count($kataUsaha) >= 3) {
    $brandUtama = implode(' ', array_slice($kataUsaha, 0, -2));
    $brandAksen = implode(' ', array_slice($kataUsaha, -2));
}

$catatanRincian = 'Nominal aktual menggantikan perkiraan karyawan yang sudah dibayar; '
    . 'bonus dan potongan payroll tampil sebagai kolom tersendiri, sisa selisih '
    . 'menjadi Penyesuaian payroll. Karyawan lain tetap perkiraan. ';
$catatanRincian .= $rincianGaji
    ? 'Jumlah adalah beban gaji unit ini ditambah bagian gaji Head Office.'
    : 'Jumlah adalah beban gaji yang ditagihkan ke unit ini.';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title><?= $rincianGaji ? 'Rincian Gaji' : 'Invoice Internal' ?></title>
    <style>
        @page {
            /* A4 = 210mm x 297mm. mPDF salah menghitung lebar tabel bila
               memakai kata kunci "A4", jadi ukuran eksplisit dipakai. */
            size: 210mm 297mm;
            margin: 14mm 12mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #ffffff;
            font-family: 'dejavusanscondensed', Helvetica, Arial, sans-serif;
            font-size: 9pt;
            line-height: 1.5;
            color: #16283c;
        }

        .sheet {
            background: #ffffff;
        }

        /* ---------- Masthead ---------- */
        .doc-head {
            width: 100%;
            border-collapse: collapse;
        }
        .doc-head td {
            vertical-align: top;
            padding: 0;
        }
        .doc-head-left {
            width: 62%;
            padding-right: 8mm;
        }
        .doc-head-right {
            width: 38%;
            text-align: right;
        }
        .brand-name {
            margin: 0;
            font-family: 'dejavusans', Helvetica, Arial, sans-serif;
            font-size: 15.5pt;
            font-weight: bold;
            letter-spacing: .01em;
            color: #0e2a47;
        }
        .brand-accent {
            color: #0e9a8b;
        }
        .brand-addr {
            margin-top: 2mm;
            font-size: 8pt;
            line-height: 1.55;
            color: #66788c;
        }
        .doc-label,
        .appendix-label {
            display: inline-block;
            padding: 1.5mm 3mm;
            border: 1px solid #cbe9e4;
            border-radius: 4mm;
            background: #e7f5f2;
            font-size: 7.5pt;
            font-weight: bold;
            letter-spacing: .14em;
            text-transform: uppercase;
            color: #0b7c6f;
        }
        .appendix-label {
            border-color: #e3e9ef;
            background: #f4f7f9;
            color: #0e2a47;
        }
        .doc-title {
            margin-top: 2.5mm;
            font-family: 'dejavusans', Helvetica, Arial, sans-serif;
            font-size: 17pt;
            font-weight: bold;
            line-height: 1.1;
            color: #0e2a47;
        }
        .inv-no {
            margin-top: 2mm;
            font-size: 8pt;
            color: #66788c;
        }
        .inv-no strong {
            display: block;
            margin-top: .5mm;
            font-size: 11pt;
            font-weight: bold;
            color: #0e2a47;
        }

        /* ---------- Head rule ---------- */
        .head-rule {
            width: 100%;
            margin-top: 4.5mm;
            border-collapse: collapse;
        }
        .head-rule td {
            height: 1.2mm;
            padding: 0;
            font-size: 1px;
            line-height: 1.2mm;
        }
        .head-rule-accent {
            width: 32mm;
            background: #0e9a8b;
        }
        .head-rule-rest {
            background: #0e2a47;
        }

        /* ---------- Meta ---------- */
        .meta {
            width: 100%;
            margin-top: 7mm;
            border-collapse: collapse;
        }
        .meta td {
            vertical-align: top;
            padding: 0;
        }
        .meta-left {
            width: 56%;
            padding-right: 10mm;
        }
        .meta-right {
            width: 44%;
        }
        .eyebrow,
        .section-title {
            margin: 0 0 2.5mm;
            font-size: 7.5pt;
            font-weight: bold;
            letter-spacing: .13em;
            text-transform: uppercase;
            color: #66788c;
        }
        .billto-name {
            margin: 0;
            font-family: 'dejavusans', Helvetica, Arial, sans-serif;
            font-size: 14pt;
            font-weight: bold;
            color: #0e2a47;
        }
        .billto-addr {
            margin-top: 1.5mm;
            font-size: 9pt;
            line-height: 1.6;
            color: #3d4f63;
        }
        .detail-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9pt;
        }
        .detail-table td {
            padding: 2mm 0;
            vertical-align: top;
        }
        .detail-table tr.detail-sep td {
            border-top: 1px solid #edf1f5;
        }
        .detail-table td.k {
            width: 48%;
            color: #66788c;
        }
        .detail-table td.v {
            text-align: right;
            font-weight: bold;
            color: #16283c;
        }

        /* ---------- Items ---------- */
        .section-title {
            margin-top: 8mm;
            margin-bottom: 3mm;
        }
        .items {
            border: 1px solid #e3e9ef;
            border-radius: 3mm;
        }
        .item-row {
            width: 100%;
            border-collapse: collapse;
        }
        .item-row td {
            padding: 4mm 4.5mm;
            vertical-align: middle;
        }
        .item-row.item-row-sep td {
            border-top: 1px solid #edf1f5;
        }
        .item-num-cell {
            width: 12mm;
        }
        .item-num {
            width: 8.5mm;
            height: 8.5mm;
            line-height: 8.5mm;
            text-align: center;
            border: 1px solid #e3e9ef;
            border-radius: 2mm;
            background: #f4f7f9;
            font-size: 8pt;
            font-weight: bold;
            color: #0e2a47;
        }
        .item-name {
            margin: 0;
            font-size: 10pt;
            font-weight: bold;
            color: #16283c;
        }
        .item-note {
            margin: 1mm 0 0;
            font-size: 8.5pt;
            color: #66788c;
        }
        .item-amount {
            width: 42mm;
            text-align: right;
            white-space: nowrap;
            font-size: 10.5pt;
            font-weight: bold;
            color: #0e2a47;
        }

        /* ---------- Total ---------- */
        .total-block {
            margin-top: 6mm;
            padding: 5mm 6.5mm;
            border-radius: 3mm;
            background: #0e2a47;
            color: #ffffff;
            page-break-inside: avoid;
        }
        .total-inner {
            width: 100%;
            border-collapse: collapse;
        }
        .total-inner td {
            vertical-align: middle;
            padding: 0;
        }
        .total-left {
            width: 45%;
            padding-right: 6mm;
        }
        .total-right {
            width: 55%;
        }
        .total-label {
            margin: 0;
            font-size: 7.5pt;
            font-weight: bold;
            letter-spacing: .13em;
            text-transform: uppercase;
            color: #9fc6c0;
        }
        .total-amount {
            margin: 1.5mm 0 0;
            font-family: 'dejavusans', Helvetica, Arial, sans-serif;
            font-size: 21pt;
            font-weight: bold;
            white-space: nowrap;
            color: #ffffff;
        }
        .terbilang {
            margin: 0;
            font-size: 8.5pt;
            font-style: italic;
            line-height: 1.6;
            color: #c9d8e6;
        }
        .terbilang b {
            color: #ffffff;
            font-weight: bold;
        }

        /* ---------- Payment + notes ---------- */
        .pay-grid {
            width: 100%;
            margin-top: 7mm;
            border-collapse: collapse;
        }
        .pay-grid td {
            vertical-align: top;
            padding: 0;
        }
        .pay-left {
            width: 48%;
            padding-right: 10mm;
        }
        .pay-right {
            width: 52%;
        }
        .bank-card {
            padding: 4mm 4.5mm;
            border: 1px solid #e3e9ef;
            border-radius: 2.5mm;
            background: #f4f7f9;
            page-break-inside: avoid;
        }
        .bank-name {
            font-size: 7.5pt;
            font-weight: bold;
            letter-spacing: .1em;
            text-transform: uppercase;
            color: #0b7c6f;
        }
        .bank-acc {
            margin-top: 1.5mm;
            font-family: 'dejavusans', Helvetica, Arial, sans-serif;
            font-size: 14pt;
            font-weight: bold;
            letter-spacing: .04em;
            color: #0e2a47;
        }
        .bank-owner {
            margin-top: 1mm;
            font-size: 8.5pt;
            color: #66788c;
        }
        .note-text {
            margin: 0;
            font-size: 9pt;
            line-height: 1.65;
            color: #3d4f63;
        }

        /* ---------- Signatures ---------- */
        .signatures {
            width: 100%;
            margin-top: 8mm;
            border-collapse: collapse;
            page-break-inside: avoid;
        }
        .signatures td {
            vertical-align: top;
            padding: 0;
        }
        .sig {
            width: 45%;
        }
        .sig-gap {
            width: 10%;
        }
        .sig-role {
            margin: 0;
            font-size: 7.5pt;
            font-weight: bold;
            letter-spacing: .13em;
            text-transform: uppercase;
            color: #66788c;
        }
        .sign-line {
            width: 100%;
            margin-top: 2mm;
            border-collapse: collapse;
        }
        .sign-line-cell {
            height: 12mm;
            padding: 0;
            border-bottom: 1px solid #0e2a47;
            font-size: 1px;
        }
        .sign-name {
            margin-top: 1.5mm;
            font-size: 9.5pt;
            font-weight: bold;
            color: #0e2a47;
        }

        /* ---------- Appendix ---------- */
        .appendix-head {
            width: 100%;
            border-collapse: collapse;
        }
        .appendix-head td {
            vertical-align: top;
            padding: 0;
        }
        .appendix-head-left {
            width: 65%;
            padding-right: 8mm;
        }
        .appendix-head-right {
            width: 35%;
            text-align: right;
        }
        .appendix-title {
            margin: 3mm 0 0;
            font-family: 'dejavusans', Helvetica, Arial, sans-serif;
            font-size: 15pt;
            font-weight: bold;
            color: #0e2a47;
        }
        .appendix-sub {
            margin: 1mm 0 0;
            font-size: 9pt;
            color: #66788c;
        }
        .appendix-ref {
            margin: 0;
            font-size: 8.5pt;
            color: #66788c;
        }
        .appendix-ref strong {
            display: block;
            margin-top: .5mm;
            font-size: 10pt;
            color: #0e2a47;
        }
        .table-block {
            margin-top: 7mm;
        }
        .table-block-head {
            width: 100%;
            margin-bottom: 2.5mm;
            border-collapse: collapse;
        }
        .table-block-head td {
            vertical-align: baseline;
            padding: 0;
        }
        .table-block-title {
            font-family: 'dejavusans', Helvetica, Arial, sans-serif;
            font-size: 10.5pt;
            font-weight: bold;
            color: #0e2a47;
        }
        .table-block-meta {
            text-align: right;
            font-size: 8.5pt;
            color: #66788c;
        }
        .table-card {
            border: 1px solid #e3e9ef;
            border-radius: 2.5mm;
        }

        /* Matriks rincian gaji */
        .gaji-matrix {
            width: 100%;
            border-collapse: collapse;
            font-size: 8.5pt;
        }
        .gaji-matrix th {
            padding: 3mm 1.6mm;
            border-bottom: 1px solid #e3e9ef;
            background: #f4f7f9;
            text-align: right;
            font-size: 7.5pt;
            font-weight: bold;
            letter-spacing: .04em;
            text-transform: uppercase;
            color: #66788c;
        }
        .gaji-matrix th.col-nama {
            text-align: left;
        }
        .gaji-matrix th.col-jumlah {
            text-align: right;
        }
        .gaji-matrix td {
            padding: 2.8mm 1.6mm;
            border-bottom: 1px solid #edf1f5;
            text-align: right;
            white-space: nowrap;
            color: #2a3e55;
        }
        .gaji-matrix td.col-nama {
            text-align: left;
            white-space: normal;
            font-weight: bold;
            color: #16283c;
        }
        .gaji-matrix td.col-jumlah {
            text-align: right;
            font-weight: bold;
            color: #0e2a47;
        }
        .gaji-matrix tfoot td {
            padding: 3.2mm 1.6mm;
            border-top: 2px solid #0e2a47;
            border-bottom: none;
            background: #eff4f8;
            font-weight: bold;
            color: #0e2a47;
        }
        .gaji-matrix .nol {
            color: #b3c0ce;
        }

        /* Rincian gaji unit pribadi memuat total + tanda tangan di halaman
           yang sama, jadi matriksnya dibuat sedikit lebih rapat. */
        .rincian-sheet .gaji-matrix {
            font-size: 8pt;
        }
        .rincian-sheet .gaji-matrix th {
            padding: 2.5mm 1.6mm;
            font-size: 7pt;
        }
        .rincian-sheet .gaji-matrix td {
            padding: 2.2mm 1.6mm;
        }
        .rincian-sheet .gaji-matrix tfoot td {
            padding: 2.6mm 1.6mm;
        }

        .appendix-note {
            margin-top: 6mm;
            padding: 3.5mm 4.5mm;
            border: 1px solid #e3e9ef;
            border-radius: 2.5mm;
            background: #f4f7f9;
            font-size: 8.5pt;
            line-height: 1.65;
            color: #3d4f63;
            page-break-inside: avoid;
        }
        .appendix-note strong {
            color: #0e2a47;
        }

        /* ---------- Footer ---------- */
        .doc-foot {
            width: 100%;
            border-collapse: collapse;
        }
        .doc-foot td {
            padding: 2.5mm 0 0;
            border-top: 1px solid #edf1f5;
            vertical-align: top;
            font-size: 7.5pt;
            color: #93a3b4;
        }
        .doc-foot td.right {
            text-align: right;
        }
        .doc-foot td.fno {
            font-weight: bold;
        }

        /* ---------- Print ---------- */
        @media print {
            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            body {
                background: #ffffff;
            }
            .item-row,
            .total-block,
            .bank-card,
            .appendix-note,
            .signatures {
                page-break-inside: avoid;
            }
        }
    </style>
</head>
<body>
<?php if (! $rincianGaji): ?>
    <!-- ============ LEMBAR 1: INVOICE ============ -->
    <div class="sheet">
        <table class="doc-head">
            <tr>
                <td class="doc-head-left">
                    <div class="brand-name">
                        <?= esc($brandUtama) ?><?php if ($brandAksen !== ''): ?> <span class="brand-accent"><?= esc($brandAksen) ?></span><?php endif; ?>
                    </div>
                    <div class="brand-addr">
                        <?= $alamatUsahaHtml ?>
                        <?php if (! empty($telp_usaha)): ?>
                            <br>Telp. <?= esc($telp_usaha) ?>
                        <?php endif; ?>
                    </div>
                </td>
                <td class="doc-head-right">
                    <span class="doc-label">Tagihan Internal</span>
                    <div class="inv-no">
                        Invoice No.
                        <strong><?= esc($invoice_no ?? '-') ?></strong>
                    </div>
                </td>
            </tr>
        </table>
        <table class="head-rule" aria-hidden="true">
            <tr>
                <td class="head-rule-accent">&nbsp;</td>
                <td class="head-rule-rest">&nbsp;</td>
            </tr>
        </table>

        <table class="meta">
            <tr>
                <td class="meta-left">
                    <div class="eyebrow">Ditagihkan Kepada</div>
                    <div class="billto-name"><?= esc($unit_nama ?? '-') ?></div>
                    <?php if (! empty($unit_alamat)): ?>
                        <div class="billto-addr"><?= esc($unit_alamat) ?></div>
                    <?php endif; ?>
                </td>
                <td class="meta-right">
                    <div class="eyebrow">Detail Invoice</div>
                    <table class="detail-table">
                        <tr>
                            <td class="k">Periode</td>
                            <td class="v"><?= esc($periodeLabel) ?></td>
                        </tr>
                        <tr class="detail-sep">
                            <td class="k">Tanggal invoice</td>
                            <td class="v"><?= esc($tanggalLabel) ?></td>
                        </tr>
                        <tr class="detail-sep">
                            <td class="k">Komponen tagihan</td>
                            <td class="v">3 komponen</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <div class="section-title">Rincian Tagihan</div>
        <div class="items">
            <table class="item-row">
                <tr>
                    <td class="item-num-cell"><div class="item-num">01</div></td>
                    <td>
                        <div class="item-name">Royalti Perusahaan</div>
                    </td>
                    <td class="item-amount"><?= $rp($royalti) ?></td>
                </tr>
            </table>
            <table class="item-row item-row-sep">
                <tr>
                    <td class="item-num-cell"><div class="item-num">02</div></td>
                    <td>
                        <div class="item-name">Gaji Karyawan Cabang</div>
                        <div class="item-note">
                            <?php if ($gajiCabang !== []): ?>
                                Rincian per karyawan di halaman berikutnya.
                            <?php else: ?>
                                Tidak ada gaji karyawan cabang pada periode ini.
                            <?php endif; ?>
                        </div>
                    </td>
                    <td class="item-amount"><?= $rp($gajiCabangTotal) ?></td>
                </tr>
            </table>
            <table class="item-row item-row-sep">
                <tr>
                    <td class="item-num-cell"><div class="item-num">03</div></td>
                    <td>
                        <div class="item-name">Gaji Head Office</div>
                        <div class="item-note">
                            <?php if ($hoEmployees !== []): ?>
                                Rincian per karyawan di halaman berikutnya.
                            <?php elseif (! empty($unit_trial)): ?>
                                Unit trial &mdash; tidak menanggung gaji HO.
                            <?php else: ?>
                                Bagian gaji Head Office untuk unit ini.
                            <?php endif; ?>
                        </div>
                    </td>
                    <td class="item-amount"><?= $rp($hoTotal) ?></td>
                </tr>
            </table>
        </div>

        <div class="total-block">
            <table class="total-inner">
                <tr>
                    <td class="total-left">
                        <div class="total-label">Total Tagihan</div>
                        <div class="total-amount"><?= $rp($total) ?></div>
                    </td>
                    <td class="total-right">
                        <div class="terbilang"><b>Terbilang:</b> <?= esc(terbilang_rupiah($total)) ?></div>
                    </td>
                </tr>
            </table>
        </div>

        <table class="pay-grid">
            <tr>
                <td class="pay-left">
                    <div class="eyebrow">Pembayaran</div>
                    <div class="bank-card">
                        <div class="bank-name"><?= esc($bank['nama'] ?? '-') ?> &middot; TRANSFER BANK</div>
                        <div class="bank-acc"><?= esc($bank['norek'] ?? '-') ?></div>
                        <div class="bank-owner">a.n. <?= esc($bank['atas_nama'] ?? '-') ?></div>
                    </div>
                </td>
                <td class="pay-right">
                    <div class="eyebrow">Catatan</div>
                    <?php if (! empty($catatan)): ?>
                        <div class="note-text"><?= esc($catatan) ?></div>
                    <?php endif; ?>
                </td>
            </tr>
        </table>

        <table class="signatures">
            <tr>
                <td class="sig">
                    <div class="sig-role">Finance</div>
                    <table class="sign-line"><tr><td class="sign-line-cell">&nbsp;</td></tr></table>
                    <div class="sign-name"><?= esc($finance_nama ?? '') ?></div>
                </td>
                <td class="sig-gap"></td>
                <td class="sig">
                    <div class="sig-role">Manager</div>
                    <table class="sign-line"><tr><td class="sign-line-cell">&nbsp;</td></tr></table>
                    <div class="sign-name"><?= esc($manager_nama ?? '') ?></div>
                </td>
            </tr>
        </table>
    </div>

    <?php if ($adaRincian): ?>
        <pagebreak />

        <!-- ============ LEMBAR 2: LAMPIRAN ============ -->
        <div class="sheet appendix-sheet">
            <table class="appendix-head">
                <tr>
                    <td class="appendix-head-left">
                        <span class="appendix-label">Lampiran Invoice</span>
                        <div class="appendix-title">Rincian Gaji</div>
                        <div class="appendix-sub"><?= esc($periodeLabel) ?> &middot; <?= esc($unit_nama ?? '-') ?></div>
                    </td>
                    <td class="appendix-head-right">
                        <div class="appendix-ref">
                            Rincian Gaji No.
                            <strong><?= esc($invoice_no ?? '-') ?></strong>
                        </div>
                    </td>
                </tr>
            </table>
            <table class="head-rule" aria-hidden="true">
                <tr>
                    <td class="head-rule-accent">&nbsp;</td>
                    <td class="head-rule-rest">&nbsp;</td>
                </tr>
            </table>

            <?php if ($gajiCabang !== []): ?>
                <div class="table-block">
                    <table class="table-block-head">
                        <tr>
                            <td class="table-block-title">Rincian Gaji Karyawan Cabang</td>
                            <td class="table-block-meta"><?= $jumlahCabang ?> karyawan &middot; Total <?= $rp($gajiCabangTotal) ?></td>
                        </tr>
                    </table>
                    <div class="table-card">
                        <?= view('cetak/invoice_matriks', ['rows' => $gajiCabang, 'total' => $gajiCabangTotal]) ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($hoEmployees !== []): ?>
                <div class="table-block">
                    <table class="table-block-head">
                        <tr>
                            <td class="table-block-title">Rincian Gaji Head Office</td>
                            <td class="table-block-meta"><?= $jumlahHo ?> karyawan &middot; Total <?= $rp($hoTotal) ?></td>
                        </tr>
                    </table>
                    <div class="table-card">
                        <?= view('cetak/invoice_matriks', ['rows' => $hoEmployees, 'total' => $hoTotal]) ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="appendix-note">
                <strong>Catatan:</strong> <?= esc($catatanRincian) ?>
            </div>
        </div>
    <?php endif; ?>
<?php else: ?>
    <!-- ============ DOKUMEN RINCIAN GAJI ============ -->
    <div class="sheet rincian-sheet">
        <table class="doc-head">
            <tr>
                <td class="doc-head-left">
                    <div class="brand-name">
                        <?= esc($brandUtama) ?><?php if ($brandAksen !== ''): ?> <span class="brand-accent"><?= esc($brandAksen) ?></span><?php endif; ?>
                    </div>
                    <div class="brand-addr">
                        <?= $alamatUsahaHtml ?>
                        <?php if (! empty($telp_usaha)): ?>
                            <br>Telp. <?= esc($telp_usaha) ?>
                        <?php endif; ?>
                    </div>
                </td>
                <td class="doc-head-right">
                    <span class="doc-label">Dokumen Internal</span>
                    <div class="doc-title">Rincian Gaji</div>
                </td>
            </tr>
        </table>
        <table class="head-rule" aria-hidden="true">
            <tr>
                <td class="head-rule-accent">&nbsp;</td>
                <td class="head-rule-rest">&nbsp;</td>
            </tr>
        </table>

        <table class="meta">
            <tr>
                <td class="meta-left">
                    <div class="eyebrow">Unit</div>
                    <div class="billto-name"><?= esc($unit_nama ?? '-') ?></div>
                    <?php if (! empty($unit_alamat)): ?>
                        <div class="billto-addr"><?= esc($unit_alamat) ?></div>
                    <?php endif; ?>
                </td>
                <td class="meta-right">
                    <div class="eyebrow">Detail Dokumen</div>
                    <table class="detail-table">
                        <tr>
                            <td class="k">Periode</td>
                            <td class="v"><?= esc($periodeLabel) ?></td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <?php if ($adaRincian): ?>
            <?php if ($gajiCabang !== []): ?>
                <div class="table-block">
                    <table class="table-block-head">
                        <tr>
                            <td class="table-block-title">Rincian Gaji Karyawan Cabang</td>
                            <td class="table-block-meta"><?= $jumlahCabang ?> karyawan &middot; Total <?= $rp($gajiCabangTotal) ?></td>
                        </tr>
                    </table>
                    <div class="table-card">
                        <?= view('cetak/invoice_matriks', ['rows' => $gajiCabang, 'total' => $gajiCabangTotal]) ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($hoEmployees !== []): ?>
                <div class="table-block">
                    <table class="table-block-head">
                        <tr>
                            <td class="table-block-title">Rincian Gaji Head Office</td>
                            <td class="table-block-meta"><?= $jumlahHo ?> karyawan &middot; Total <?= $rp($hoTotal) ?></td>
                        </tr>
                    </table>
                    <div class="table-card">
                        <?= view('cetak/invoice_matriks', ['rows' => $hoEmployees, 'total' => $hoTotal]) ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="appendix-note">
                <strong>Catatan:</strong> <?= esc($catatanRincian) ?>
            </div>

            <div class="total-block">
                <table class="total-inner">
                    <tr>
                        <td class="total-left">
                            <div class="total-label">Total Gaji</div>
                            <div class="total-amount"><?= $rp($total) ?></div>
                        </td>
                        <td class="total-right">
                            <div class="terbilang"><b>Terbilang:</b> <?= esc(terbilang_rupiah($total)) ?></div>
                        </td>
                    </tr>
                </table>
            </div>

            <table class="signatures">
                <tr>
                    <td class="sig">
                        <div class="sig-role">Finance</div>
                        <table class="sign-line"><tr><td class="sign-line-cell">&nbsp;</td></tr></table>
                        <div class="sign-name"><?= esc($finance_nama ?? '') ?></div>
                    </td>
                    <td class="sig-gap"></td>
                    <td class="sig">
                        <div class="sig-role">Manager</div>
                        <table class="sign-line"><tr><td class="sign-line-cell">&nbsp;</td></tr></table>
                        <div class="sign-name"><?= esc($manager_nama ?? '') ?></div>
                    </td>
                </tr>
            </table>
        <?php else: ?>
            <div class="appendix-note">
                <strong>Catatan:</strong> Tidak ada rincian gaji pada periode ini.
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<htmlpagefooter name="docfooter">
    <table class="doc-foot">
        <tr>
            <?php if ($rincianGaji): ?>
                <td>Dokumen rincian gaji dibuat otomatis oleh ERP iClear.</td>
                <td class="right"><?= esc($unit_nama ?? '') ?></td>
            <?php else: ?>
                <td>Dokumen ini dibuat otomatis oleh ERP iClear.</td>
                <td class="right fno"><?= esc($invoice_no ?? '') ?></td>
            <?php endif; ?>
        </tr>
    </table>
</htmlpagefooter>
<sethtmlpagefooter name="docfooter" value="on" />
</body>
</html>
