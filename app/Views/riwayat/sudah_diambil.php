<?= view('riwayat/_service_theme') ?>
<?php
$showUnitFilter = !empty($can_filter_units) || (!empty($is_ho) && $is_ho);
$allUnitLabel = !empty($is_spv) ? 'Semua cabang binaan' : 'Semua unit';
$unitLabel = $showUnitFilter ? $allUnitLabel : (session('NAMA_UNIT') ?: 'Unit Anda');
$isAdminRoot = !empty($is_admin_root);
?>

<div class="ps-page">
    <header class="ps-head">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="ps-crumb">
                    <li><a href="<?= base_url('/') ?>">Pengambilan</a></li>
                    <li aria-hidden="true">/</li>
                    <li aria-current="page">Sudah Diambil</li>
                </ol>
            </nav>
            <h1 class="ps-title">Service Sudah Diambil</h1>
            <p>Arsip unit yang sudah diserahkan ke pelanggan. Cetak ulang nota atau struk, hubungi pelanggan, dan cek sisa garansi.</p>
        </div>
        <div class="ps-head__meta">
            <span class="ps-chip ps-chip--accent">
                <iconify-icon icon="solar:archive-check-linear" width="16" height="16"></iconify-icon>
                <strong id="sdCount">–</strong> service
            </span>
            <span class="ps-chip">
                <iconify-icon icon="<?= $showUnitFilter ? 'solar:map-point-linear' : 'solar:lock-keyhole-minimalistic-linear' ?>" width="16" height="16"></iconify-icon>
                <span id="sdUnitLabel"><?= esc($unitLabel) ?></span>
            </span>
            <span class="ps-chip">
                <iconify-icon icon="solar:calendar-linear" width="16" height="16"></iconify-icon>
                <span id="sdPeriodLabel">30 hari terakhir</span>
            </span>
        </div>
    </header>

    <section class="ps-panel" aria-labelledby="sd-panel-title">
        <div class="ps-panel__head">
            <div>
                <h2 id="sd-panel-title">Daftar service diambil</h2>
                <p>Diurut dari pengambilan terbaru. Filter memakai tanggal unit diambil.</p>
            </div>
            <div class="ps-search">
                <iconify-icon icon="solar:magnifer-linear" width="18" height="18"></iconify-icon>
                <input type="search" id="searchBox"
                    placeholder="Cari no service, nama, HP..."
                    aria-label="Cari service" autocomplete="off">
            </div>
        </div>

        <div class="ps-filter">
            <div class="ps-field">
                <span class="ps-field__label" id="sdUnitFieldLabel">Unit</span>
                <?php if ($showUnitFilter): ?>
                    <select id="unitFilter" class="ps-input" aria-labelledby="sdUnitFieldLabel">
                        <option value=""><?= esc($allUnitLabel) ?></option>
                        <?php foreach (($unit ?? []) as $u): ?>
                            <option value="<?= (int) $u->idunit ?>"><?= esc($u->NAMA_UNIT) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <div class="ps-locked" title="Role Anda hanya dapat melihat unit sendiri" aria-label="Unit terkunci: <?= esc($unitLabel) ?>">
                        <iconify-icon icon="solar:lock-keyhole-minimalistic-linear" width="18" height="18"></iconify-icon>
                        <span><?= esc($unitLabel) ?></span>
                    </div>
                <?php endif; ?>
            </div>

            <div class="ps-field">
                <span class="ps-field__label" id="sdDateFieldLabel">Tanggal diambil</span>
                <div class="ps-range">
                    <input type="date" id="startDate" class="ps-input" aria-label="Tanggal diambil dari">
                    <span aria-hidden="true">s.d.</span>
                    <input type="date" id="endDate" class="ps-input" aria-label="Tanggal diambil sampai">
                </div>
            </div>

            <div class="ps-filter__actions">
                <label class="visually-hidden" for="pageLength">Jumlah baris</label>
                <select id="pageLength" class="ps-input ps-pagesize" aria-label="Jumlah baris">
                    <option value="10">10</option>
                    <option value="25">25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
                <button type="button" id="resetBtn" class="ps-btn ps-btn--ghost">
                    <iconify-icon icon="solar:refresh-linear" width="18" height="18"></iconify-icon>
                    Reset
                </button>
                <form action="<?= base_url('sudah_diambil/export') ?>" method="post" id="exportForm" class="mb-0">
                    <input type="hidden" name="tanggal_awal" id="exportStartDate">
                    <input type="hidden" name="tanggal_akhir" id="exportEndDate">
                    <input type="hidden" name="unit" id="exportUnit">
                    <button type="submit" class="ps-btn ps-btn--export">
                        <iconify-icon icon="solar:export-broken" width="18" height="18"></iconify-icon>
                        Export
                    </button>
                </form>
            </div>
        </div>

        <table class="ps-table" id="sdTable">
            <caption class="visually-hidden">Arsip service yang sudah diambil pelanggan</caption>
            <thead>
                <tr>
                    <th scope="col">Service</th>
                    <th scope="col">Pelanggan</th>
                    <th scope="col">Diambil</th>
                    <th scope="col">Lama</th>
                    <th scope="col">Garansi</th>
                    <th scope="col">Aksi</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </section>
</div>

<script>
$(function() {
    const startDateInput = document.getElementById('startDate');
    const endDateInput = document.getElementById('endDate');
    const unitFilter = document.getElementById('unitFilter');
    const searchBox = document.getElementById('searchBox');
    const pageLength = document.getElementById('pageLength');
    const countLabel = document.getElementById('sdCount');
    const unitLabel = document.getElementById('sdUnitLabel');
    const periodLabel = document.getElementById('sdPeriodLabel');

    const IS_ADMIN_ROOT = <?= $isAdminRoot ? 'true' : 'false' ?>;
    const CSRF_FIELD = <?= json_encode(csrf_field()) ?>;

    const ajaxUrl = <?= json_encode(base_url('sudah_diambil/ajax'), JSON_UNESCAPED_SLASHES) ?>;
    const invoiceUrl = <?= json_encode(base_url('cetak/invoice_service'), JSON_UNESCAPED_SLASHES) ?>;
    const kembalikanUrl = <?= json_encode(base_url('service/kembalikan_ke_proses'), JSON_UNESCAPED_SLASHES) ?>;

    const bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    const emptyState = '<div class="ps-empty"><span class="ps-empty__icon"><iconify-icon icon="solar:archive-linear" width="24" height="24"></iconify-icon></span><h3>Belum ada service diambil</h3><p>Tidak ada service pada filter ini. Coba ubah tanggal, unit, atau kata kunci.</p></div>';

    const escapeHtml = (value) => $('<div>').text(value ?? '').html();
    const escapeAttr = (value) => String(value ?? '').replace(/[&<>"']/g, (ch) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
    }[ch]));

    function formatDate(value) {
        if (!value) return '-';
        const parts = String(value).slice(0, 10).split('-');
        if (parts.length !== 3 || parts[0] === '0000' || parts[1] === '00' || parts[2] === '00') return '-';
        return `${Number(parts[2])} ${bulan[Number(parts[1]) - 1] || parts[1]} ${parts[0]}`;
    }

    function formatTime(value) {
        return String(value || '').slice(11, 16);
    }

    function tanggalObjek(value) {
        const parts = String(value || '').slice(0, 10).split('-');
        if (parts.length !== 3 || parts[1] === '00' || parts[2] === '00') return null;
        const date = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
        return isNaN(date.getTime()) ? null : date;
    }

    function waktuObjek(value) {
        const match = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
        if (!match || match[2] === '00' || match[3] === '00') return null;
        const date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]), Number(match[4]), Number(match[5]));
        return isNaN(date.getTime()) ? null : date;
    }

    function formatWaktuSingkat(value) {
        const date = waktuObjek(value);
        if (!date) return '-';
        const jam = String(date.getHours()).padStart(2, '0');
        const menit = String(date.getMinutes()).padStart(2, '0');
        return `${date.getDate()} ${bulan[date.getMonth()]} ${jam}:${menit}`;
    }

    function durasiInfo(row) {
        const masuk = waktuObjek(row.created_at);
        const selesai = waktuObjek(row.tanggal_selesai);
        const fallback = Number(row.lama_service_days);

        if (!masuk || !selesai || selesai < masuk) {
            const hari = Number.isFinite(fallback) && fallback > 0 ? fallback : 0;
            return { value: String(hari), unit: 'hari', sub: 'Waktu tidak tersedia' };
        }

        const totalMenit = Math.max(0, Math.floor((selesai - masuk) / 60000));
        const jam = Math.floor(totalMenit / 60);
        const sisaMenit = totalMenit % 60;
        const hari = Math.floor(jam / 24);
        const sisaJam = jam % 24;
        const jamMasuk = formatTime(row.created_at);
        const jamAmbil = formatTime(row.tanggal_selesai);

        if (hari > 0) {
            const sisa = sisaJam ? `${sisaJam} jam · ` : '';
            return {
                value: String(hari),
                unit: 'hari',
                sub: `${sisa}${formatWaktuSingkat(row.created_at)} → ${formatWaktuSingkat(row.tanggal_selesai)}`
            };
        }

        if (jam > 0) {
            const sisa = sisaMenit ? `${sisaMenit} menit · ` : '';
            return { value: String(jam), unit: 'jam', sub: `${sisa}${jamMasuk} → ${jamAmbil}` };
        }

        return { value: String(totalMenit), unit: 'menit', sub: `${jamMasuk} → ${jamAmbil}` };
    }

    function toDateInputValue(date) {
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    }

    function defaultRange() {
        const today = new Date();
        const start = new Date();
        start.setDate(today.getDate() - 30);
        return [toDateInputValue(start), toDateInputValue(today)];
    }

    function warrantyInfo(row) {
        const hari = Number(row.garansi_hari) || 0;
        const selesai = tanggalObjek(row.tanggal_selesai);

        if (!selesai || hari <= 0) {
            return { variant: 'idle', text: 'Tanpa garansi', title: 'Tidak ada masa garansi' };
        }

        const akhir = new Date(selesai);
        akhir.setDate(akhir.getDate() + hari);

        const today = new Date();
        today.setHours(0, 0, 0, 0);
        const akhirHari = new Date(akhir);
        akhirHari.setHours(0, 0, 0, 0);

        if (today > akhirHari) {
            return { variant: 'warn', text: 'Garansi berakhir', title: `Berakhir ${formatDate(toDateInputValue(akhir))}` };
        }

        const sisa = Math.round((akhirHari - today) / 86400000);
        const sisaText = sisa <= 0 ? 'Hari terakhir' : `Sisa ${sisa} hari`;
        return { variant: 'success', text: 'Garansi aktif', title: `${sisaText} · s/d ${formatDate(toDateInputValue(akhir))}` };
    }

    function syncExport() {
        document.getElementById('exportStartDate').value = startDateInput.value;
        document.getElementById('exportEndDate').value = endDateInput.value;
        document.getElementById('exportUnit').value = unitFilter ? unitFilter.value : '';
    }

    function syncMeta() {
        syncExport();

        const awal = startDateInput.value ? formatDate(startDateInput.value) : '';
        const akhir = endDateInput.value ? formatDate(endDateInput.value) : '';
        periodLabel.textContent = awal && akhir
            ? `${awal} – ${akhir}`
            : (awal ? `Sejak ${awal}` : (akhir ? `Sampai ${akhir}` : 'Semua periode'));

        if (unitFilter) {
            const selected = unitFilter.options[unitFilter.selectedIndex];
            unitLabel.textContent = unitFilter.value ? selected.textContent : (selected ? selected.textContent : 'Semua unit');
        }
    }

    const [defaultStart, defaultEnd] = defaultRange();
    startDateInput.value = defaultStart;
    endDateInput.value = defaultEnd;
    syncMeta();

    let searchTimeout;
    const table = $('#sdTable').DataTable({
        serverSide: true,
        processing: true,
        searching: false,
        lengthChange: false,
        pageLength: 10,
        autoWidth: false,
        order: [[2, 'desc']],
        dom: "<'ps-table-scroll't><'ps-dt-foot'ip>",
        language: {
            processing: '<span class="spinner-border spinner-border-sm text-primary" role="status" aria-hidden="true"></span> Memuat data...',
            emptyTable: emptyState,
            zeroRecords: emptyState,
            info: 'Menampilkan _START_–_END_ dari _TOTAL_ service',
            infoEmpty: 'Tidak ada service',
            infoFiltered: '(difilter dari _MAX_ total service)',
            paginate: {
                first: 'Pertama',
                last: 'Terakhir',
                next: 'Berikutnya',
                previous: 'Sebelumnya'
            }
        },
        ajax: {
            url: ajaxUrl,
            type: 'POST',
            data: function(d) {
                d.startDate = startDateInput.value;
                d.endDate = endDateInput.value;
                d.unitFilter = unitFilter ? unitFilter.value : '';
                d.search = { value: searchBox.value };
            }
        },
        drawCallback: function() {
            const info = this.api().page.info();
            countLabel.textContent = info.recordsDisplay;
            syncMeta();
        },
        columns: [
            {
                data: 'no_service',
                render: function(data, type, row) {
                    const unit = row.nama_unit || ('Unit ' + (row.unit_idunit ?? '?'));
                    return `<span class="ps-code">${escapeHtml(data || '-')}</span>
                        <span class="ps-unit"><iconify-icon icon="solar:map-point-linear" width="12" height="12"></iconify-icon><span>${escapeHtml(unit)}</span></span>`;
                }
            },
            {
                data: 'nama_pelanggan',
                render: function(data, type, row) {
                    const nama = data || '-';
                    const initial = String(nama).trim().charAt(0).toUpperCase() || '?';
                    return `<div class="ps-person">
                        <span class="ps-avatar" aria-hidden="true">${escapeHtml(initial)}</span>
                        <div class="ps-person__body">
                            <span class="ps-person__name">${escapeHtml(nama)}</span>
                            <span class="ps-sub">${escapeHtml(row.no_hp || '-')}</span>
                        </div>
                    </div>`;
                }
            },
            {
                data: 'tanggal_selesai',
                render: function(data) {
                    const jam = formatTime(data);
                    return `<span class="ps-code">${formatDate(data)}</span>
                        <span class="ps-sub">${jam ? 'Pukul ' + jam : 'Tanpa jam'}</span>`;
                }
            },
            {
                data: 'lama_service_days',
                render: function(data, type, row) {
                    const durasi = durasiInfo(row);
                    return `<span class="ps-age">
                        <span class="ps-age__value">${durasi.value}</span>
                        <span class="ps-age__unit">${durasi.unit}</span>
                    </span>
                    <span class="ps-sub">${durasi.sub}</span>`;
                }
            },
            {
                data: 'garansi_hari',
                render: function(data, type, row) {
                    const garansi = warrantyInfo(row);
                    return `<span class="ps-status ps-status--${garansi.variant}" title="${escapeAttr(garansi.title)}">${garansi.text}</span>`;
                }
            },
            {
                data: null,
                orderable: false,
                render: function(data, type, row) {
                    const id = Number(row.idservice);
                    const noService = escapeAttr(row.no_service);

                    const kembalikan = IS_ADMIN_ROOT ? `
                        <form action="${kembalikanUrl}" method="post" class="form-kembalikan-service">
                            ${CSRF_FIELD}
                            <input type="hidden" name="idservice" value="${id}">
                            <input type="hidden" name="konfirmasi_tutup_kasir" value="1">
                            <input type="hidden" name="alasan" value="">
                            <button type="submit" class="ps-btn ps-btn--sm ps-btn--ghost" title="Kembalikan ke Proses" aria-label="Kembalikan ke Proses ${noService}">
                                <iconify-icon icon="solar:undo-left-round-bold" width="16" height="16"></iconify-icon>Kembalikan
                            </button>
                        </form>` : '';

                    const wa = row.no_hp
                        ? `<button type="button" class="ps-btn ps-btn--sm ps-btn--icon ps-btn--soft btn-wa"
                            data-nohp="${escapeAttr(row.no_hp)}" data-nama="${escapeAttr(row.nama_pelanggan)}"
                            title="Hubungi via WhatsApp" aria-label="Hubungi ${escapeAttr(row.nama_pelanggan)} via WhatsApp">
                            <iconify-icon icon="solar:phone-bold" width="18" height="18"></iconify-icon>
                        </button>`
                        : `<button type="button" class="ps-btn ps-btn--sm ps-btn--icon ps-btn--soft" disabled title="Nomor HP tidak tersedia" aria-label="Nomor HP tidak tersedia">
                            <iconify-icon icon="solar:phone-bold" width="18" height="18"></iconify-icon>
                        </button>`;

                    return `<div class="ps-actions">
                        <div class="ps-actions__row">
                            <a href="${invoiceUrl}/${id}" target="_blank" rel="noopener noreferrer"
                                class="ps-btn ps-btn--sm ps-btn--soft"
                                title="Cetak nota (A4)" aria-label="Cetak nota ${noService}">
                                <iconify-icon icon="solar:document-text-linear" width="16" height="16"></iconify-icon>Nota
                            </a>
                            <a href="${invoiceUrl}/${id}?mode=thermal" target="_blank" rel="noopener noreferrer"
                                class="ps-btn ps-btn--sm ps-btn--soft"
                                title="Cetak struk thermal" aria-label="Cetak struk thermal ${noService}">
                                <iconify-icon icon="solar:printer-minimalistic-broken" width="16" height="16"></iconify-icon>Struk
                            </a>
                            ${wa}
                        </div>
                        ${kembalikan ? `<div class="ps-actions__row">${kembalikan}</div>` : ''}
                    </div>`;
                }
            }
        ],
        columnDefs: [
            { targets: 0, createdCell: function(td) { td.setAttribute('data-label', 'Service'); } },
            { targets: 1, createdCell: function(td) { td.setAttribute('data-label', 'Pelanggan'); } },
            { targets: 2, createdCell: function(td) { td.setAttribute('data-label', 'Diambil'); } },
            { targets: 3, createdCell: function(td) { td.setAttribute('data-label', 'Lama'); } },
            { targets: 4, createdCell: function(td) { td.setAttribute('data-label', 'Garansi'); } },
            { targets: 5, createdCell: function(td) { td.setAttribute('data-label', 'Aksi'); } }
        ]
    });

    $('#searchBox').on('input', function() {
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(function() { table.ajax.reload(null, true); }, 450);
    });

    $('#pageLength').on('change', function() {
        table.page.len(parseInt(this.value, 10) || 10).draw();
    });

    $('#startDate, #endDate, #unitFilter').on('change', function() {
        table.ajax.reload(null, true);
    });

    $('#resetBtn').on('click', function() {
        const [start, end] = defaultRange();
        startDateInput.value = start;
        endDateInput.value = end;
        searchBox.value = '';
        if (unitFilter) unitFilter.value = '';
        table.page.len(10);
        syncMeta();
        table.ajax.reload(null, true);
    });

    $(document).on('click', '.btn-wa', function() {
        let nomor = String($(this).attr('data-nohp') || '').replace(/\D/g, '');
        const nama = String($(this).attr('data-nama') || '').trim();
        if (!nomor) return;
        if (nomor.startsWith('0')) nomor = '62' + nomor.substring(1);

        const waUrl = 'https://wa.me/' + nomor + '?text=' +
            encodeURIComponent('Halo, Kami dari welldone group ingin melakukan konfirmasi untuk service handphone atas nama ' + nama);
        window.open(waUrl, '_blank', 'noopener');
    });

    $(document).on('submit', '.form-kembalikan-service', function(e) {
        const alasan = window.prompt('Alasan mengembalikan service ke Proses Service:');
        if (!alasan || !alasan.trim()) {
            e.preventDefault();
            return;
        }
        $(this).find('input[name="alasan"]').val(alasan.trim().slice(0, 120));
        if (!window.confirm('Kembalikan service ini ke Proses Service? Pembayaran yang tercatat akan dihapus dan jurnal pengambilan dibatalkan. Jika Tutup Kasir tanggal ini sudah tersimpan, angka live Tutup Kasir dan omset/KPI teknisi tanggal itu ikut berubah (angka tersimpan dan struk tidak berubah).')) {
            e.preventDefault();
        }
    });
});
</script>
