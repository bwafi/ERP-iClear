<?= view('riwayat/_service_theme') ?>
<?php
$showUnitFilter = !empty($can_filter_units);
$unitLabel = $showUnitFilter ? 'Semua unit' : (session('NAMA_UNIT') ?: 'Unit Anda');
?>

<style>
    /* Halaman arsip memakai empat kolom filter: unit, status, tanggal, aksi. */
    .sd-page .ps-filter {
        grid-template-columns: minmax(150px, .9fr) minmax(150px, .9fr) minmax(280px, 1.35fr) auto;
    }

    .sd-page .ps-code {
        text-decoration: none;
    }

    .sd-page .ps-code:hover,
    .sd-page .ps-code:focus-visible {
        text-decoration: underline;
        text-underline-offset: 3px;
    }

    .sd-page .ps-status {
        cursor: default;
    }

    .sd-page .ps-status:hover {
        border-color: transparent;
        filter: none;
    }

    @media (max-width: 991.98px) {
        .sd-page .ps-filter {
            grid-template-columns: 1fr 1fr;
        }

        .sd-page .ps-filter__actions {
            grid-column: 1 / -1;
            justify-content: flex-start;
        }
    }

    @media (max-width: 575.98px) {
        .sd-page .ps-filter {
            grid-template-columns: 1fr;
        }

        .sd-page .ps-range {
            flex-direction: column;
            align-items: stretch;
        }

        .sd-page .ps-range span {
            text-align: center;
        }

        .sd-page .ps-filter__actions {
            grid-column: auto;
        }
    }
</style>

<div class="ps-page sd-page">
    <header class="ps-head">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="ps-crumb">
                    <li><a href="<?= base_url('/') ?>">Service</a></li>
                    <li aria-hidden="true">/</li>
                    <li aria-current="page">Dibatalkan</li>
                </ol>
            </nav>
            <h1 class="ps-title">Service Dibatalkan</h1>
            <p>Arsip tiket yang dibatalkan. Pulihkan ke Proses Service atau cetak dokumen terakhirnya.</p>
        </div>
        <div class="ps-head__meta">
            <span class="ps-chip ps-chip--accent">
                <iconify-icon icon="solar:archive-linear" width="16" height="16"></iconify-icon>
                <strong id="sdCount">–</strong> tiket
            </span>
            <span class="ps-chip">
                <iconify-icon icon="<?= $showUnitFilter ? 'solar:map-point-linear' : 'solar:lock-keyhole-minimalistic-linear' ?>" width="16" height="16"></iconify-icon>
                <span id="sdUnitLabel"><?= esc($unitLabel) ?></span>
            </span>
            <span class="ps-chip">
                <iconify-icon icon="solar:calendar-linear" width="16" height="16"></iconify-icon>
                <span id="sdPeriodLabel">Semua periode</span>
            </span>
        </div>
    </header>

    <section class="ps-panel" aria-labelledby="sd-panel-title">
        <div class="ps-panel__head">
            <div>
                <h2 id="sd-panel-title">Arsip pembatalan</h2>
                <p>Status 90–91. Tandai pengambilan, pulihkan tiket, atau cetak nota dan struk.</p>
            </div>
            <div class="ps-search">
                <iconify-icon icon="solar:magnifer-linear" width="18" height="18"></iconify-icon>
                <input type="search" id="searchBox"
                    placeholder="Cari no service, nama, HP, tipe HP..."
                    aria-label="Cari service dibatalkan" autocomplete="off">
            </div>
        </div>

        <div class="ps-filter">
            <div class="ps-field">
                <span class="ps-field__label" id="sdUnitFieldLabel">Unit</span>
                <?php if ($showUnitFilter): ?>
                    <select id="unitFilter" class="ps-input" aria-labelledby="sdUnitFieldLabel">
                        <option value="">Semua unit</option>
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
                <label for="statusFilter" class="ps-field__label">Status</label>
                <select id="statusFilter" class="ps-input">
                    <option value="">Semua status</option>
                    <option value="90">Belum Diambil</option>
                    <option value="91">Sudah Diambil</option>
                </select>
            </div>

            <div class="ps-field">
                <span class="ps-field__label" id="sdDateFieldLabel">Tanggal masuk</span>
                <div class="ps-range">
                    <input type="date" id="startDate" class="ps-input" aria-label="Tanggal masuk dari">
                    <span aria-hidden="true">s.d.</span>
                    <input type="date" id="endDate" class="ps-input" aria-label="Tanggal masuk sampai">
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
            </div>
        </div>

        <table class="ps-table" id="sdTable">
            <caption class="visually-hidden">Arsip service dibatalkan</caption>
            <thead>
                <tr>
                    <th scope="col">Service</th>
                    <th scope="col">Pelanggan</th>
                    <th scope="col">Lama</th>
                    <th scope="col">Status</th>
                    <th scope="col">Aksi</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </section>

    <!-- Modal tandai sudah diambil -->
    <div class="modal fade ps-modal" id="takenModal" tabindex="-1" aria-labelledby="takenModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div class="ps-modal__title ps-modal__title--danger">
                        <span class="ps-modal__icon">
                            <iconify-icon icon="solar:archive-check-linear" width="22" height="22"></iconify-icon>
                        </span>
                        <div>
                            <h3 class="modal-title" id="takenModalLabel">Tandai Sudah Diambil</h3>
                            <p>Status tiket berubah menjadi <strong>Dibatalkan (Sudah Diambil)</strong>.</p>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <form action="<?= base_url('diambil/dibtalkan') ?>" method="post">
                    <?= csrf_field() ?>
                    <div class="modal-body">
                        <input type="hidden" name="idservice" id="taken-idservice">
                        <p class="ps-modal__question">
                            Tandai unit untuk <strong class="js-taken-service">-</strong> sudah diambil pelanggan?
                            Tindakan ini tidak mengembalikan tiket ke antrean.
                        </p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="ps-btn ps-btn--ghost" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="ps-btn ps-btn--danger">Tandai Diambil</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal aktifkan kembali -->
    <div class="modal fade ps-modal" id="activateModal" tabindex="-1" aria-labelledby="activateModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div class="ps-modal__title">
                        <span class="ps-modal__icon">
                            <iconify-icon icon="solar:restart-linear" width="22" height="22"></iconify-icon>
                        </span>
                        <div>
                            <h3 class="modal-title" id="activateModalLabel">Aktifkan Kembali</h3>
                            <p>Tiket kembali ke Proses Service dengan status <strong>Diproses</strong>.</p>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <form action="<?= base_url('aktifkan/dibatalkan') ?>" method="post">
                    <?= csrf_field() ?>
                    <div class="modal-body">
                        <input type="hidden" name="idservice" id="activate-idservice">
                        <p class="ps-modal__question">
                            Aktifkan kembali <strong class="js-activate-service">-</strong>?
                            Tiket akan muncul lagi di antrean Proses Service.
                        </p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="ps-btn ps-btn--ghost" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="ps-btn ps-btn--primary">Aktifkan Kembali</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
$(function() {
    const tableElement = document.getElementById('sdTable');
    const startDateInput = document.getElementById('startDate');
    const endDateInput = document.getElementById('endDate');
    const unitFilter = document.getElementById('unitFilter');
    const statusFilter = document.getElementById('statusFilter');
    const searchBox = document.getElementById('searchBox');
    const pageLength = document.getElementById('pageLength');
    const countLabel = document.getElementById('sdCount');
    const unitLabel = document.getElementById('sdUnitLabel');
    const periodLabel = document.getElementById('sdPeriodLabel');

    const ajaxUrl = <?= json_encode(base_url('list/service/dibatalkan/ajax'), JSON_UNESCAPED_SLASHES) ?>;
    const detailUrl = <?= json_encode(base_url('detail/riwayat_service'), JSON_UNESCAPED_SLASHES) ?>;
    const invoiceUrl = <?= json_encode(base_url('cetak/invoice_service'), JSON_UNESCAPED_SLASHES) ?>;

    const statusMap = {
        90: { text: 'Dibatalkan', variant: 'danger', note: 'Belum diambil' },
        91: { text: 'Dibatalkan (Sudah Diambil)', variant: 'success', note: '' }
    };
    const processMap = {
        1: 'Belum Dicek',
        2: 'Sedang Dicek',
        3: 'Sedang Dikerjakan',
        4: 'Sedang Testing',
        5: 'Menunggu Konfirmasi',
        6: 'Menunggu Sparepart'
    };
    const bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    const emptyState = '<div class="ps-empty"><span class="ps-empty__icon"><iconify-icon icon="solar:archive-linear" width="24" height="24"></iconify-icon></span><h3>Tidak ada service dibatalkan</h3><p>Tidak ada tiket pada filter ini. Coba ubah unit, status, tanggal, atau kata kunci.</p></div>';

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

    function isWarranty(row) {
        return Boolean(row.tanggal_claim_garansi) && row.tanggal_claim_garansi > '1971-01-01';
    }

    function syncMeta() {
        const awal = startDateInput.value ? formatDate(startDateInput.value) : '';
        const akhir = endDateInput.value ? formatDate(endDateInput.value) : '';
        periodLabel.textContent = awal && akhir
            ? `${awal} – ${akhir}`
            : (awal ? `Sejak ${awal}` : (akhir ? `Sampai ${akhir}` : 'Semua periode'));

        if (unitFilter) {
            const selected = unitFilter.options[unitFilter.selectedIndex];
            unitLabel.textContent = unitFilter.value ? selected.textContent : 'Semua unit';
        }
    }

    let searchTimeout;
    const table = $(tableElement).DataTable({
        serverSide: true,
        processing: true,
        searching: false,
        lengthChange: false,
        pageLength: 10,
        autoWidth: false,
        order: [[0, 'desc']],
        dom: "<'ps-table-scroll'rt><'ps-dt-foot'ip>",
        language: {
            processing: '<span class="spinner-border spinner-border-sm text-primary" role="status" aria-hidden="true"></span> Memuat data...',
            emptyTable: emptyState,
            zeroRecords: emptyState,
            info: 'Menampilkan _START_–_END_ dari _TOTAL_ tiket',
            infoEmpty: 'Tidak ada tiket',
            infoFiltered: '(difilter dari _MAX_ total tiket)',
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
                d.statusFilter = statusFilter.value;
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
                    const id = Number(row.idservice);
                    const masuk = formatDate(row.created_at);
                    const jam = formatTime(row.created_at);
                    const unit = row.nama_unit || ('Unit ' + (row.unit_idunit ?? '?'));
                    const jenis = isWarranty(row)
                        ? '<span class="ps-tag ps-tag--warranty"><iconify-icon icon="solar:shield-check-linear" width="14" height="14"></iconify-icon>Garansi</span>'
                        : '<span class="ps-tag ps-tag--new">Baru</span>';

                    return `<a class="ps-code" href="${detailUrl}/${id}">${escapeHtml(data || '-')}</a>
                        <span class="ps-sub">Masuk ${masuk}${jam ? ' · ' + jam : ''}</span>
                        <span class="ps-unit"><iconify-icon icon="solar:map-point-linear" width="12" height="12"></iconify-icon><span>${escapeHtml(unit)}</span></span>
                        ${jenis}`;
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
                            <span class="ps-sub">${escapeHtml(row.tipe_hp || '-')}</span>
                        </div>
                    </div>`;
                }
            },
            {
                data: 'lama_service_days',
                render: function(data) {
                    if (data === null || data === undefined || data === '') return '<span class="ps-sub">-</span>';
                    return `<span class="ps-age"><span class="ps-age__value">${Number(data)}</span><span class="ps-age__unit">hari</span></span>`;
                }
            },
            {
                data: 'status_service',
                render: function(data, type, row) {
                    const status = statusMap[Number(data)] || { text: 'Status tidak diketahui', variant: 'idle', note: '' };
                    const proses = processMap[Number(row.status_proses)] || 'Status proses tidak diketahui';
                    const meta = [status.note, 'Proses: ' + proses].filter(Boolean).join(' · ');
                    return `<span class="ps-status ps-status--${status.variant}">${status.text}</span>
                        <span class="ps-sub">${escapeHtml(meta)}</span>`;
                }
            },
            {
                data: null,
                orderable: false,
                searchable: false,
                render: function(data, type, row) {
                    const id = Number(row.idservice);
                    const service = escapeAttr(row.no_service || '');
                    const status = Number(row.status_service);

                    const takenBtn = status === 90
                        ? `<button type="button" class="ps-btn ps-btn--sm ps-btn--soft btn-taken"
                            data-bs-toggle="modal" data-bs-target="#takenModal"
                            data-idservice="${id}" data-service="${service}"
                            title="Tandai unit sudah diambil" aria-label="Tandai ${service} sudah diambil">
                            Tandai Diambil
                        </button>`
                        : '';

                    const activateBtn = `<button type="button" class="ps-btn ps-btn--sm ps-btn--primary btn-activate"
                        data-bs-toggle="modal" data-bs-target="#activateModal"
                        data-idservice="${id}" data-service="${service}"
                        title="Aktifkan kembali ke Proses Service" aria-label="Aktifkan kembali ${service}">
                        Aktifkan Kembali
                    </button>`;

                    const invoiceBtn = `<a href="${invoiceUrl}/${id}" target="_blank" rel="noopener noreferrer"
                        class="ps-btn ps-btn--sm ps-btn--soft js-service-print" data-print-mode="invoice"
                        title="Cetak nota (A4)" aria-label="Cetak nota ${service}">
                        <iconify-icon icon="solar:document-text-linear" width="16" height="16"></iconify-icon>Nota
                    </a>`;
                    const thermalBtn = `<a href="${invoiceUrl}/${id}?mode=thermal" target="_blank" rel="noopener noreferrer"
                        class="ps-btn ps-btn--sm ps-btn--soft js-service-print" data-print-mode="thermal"
                        title="Cetak struk thermal" aria-label="Cetak struk thermal ${service}">
                        <iconify-icon icon="solar:printer-minimalistic-broken" width="16" height="16"></iconify-icon>Struk
                    </a>`;

                    const waBtn = row.no_hp
                        ? `<button type="button" class="ps-btn ps-btn--sm ps-btn--icon ps-btn--soft btn-wa"
                            data-nohp="${escapeAttr(row.no_hp)}" data-nama="${escapeAttr(row.nama_pelanggan)}"
                            title="Hubungi via WhatsApp" aria-label="Hubungi ${escapeAttr(row.nama_pelanggan)} via WhatsApp">
                            <iconify-icon icon="solar:phone-bold" width="18" height="18"></iconify-icon>
                        </button>`
                        : `<button type="button" class="ps-btn ps-btn--sm ps-btn--icon ps-btn--soft" disabled
                            title="Nomor HP tidak tersedia" aria-label="Nomor HP tidak tersedia">
                            <iconify-icon icon="solar:phone-bold" width="18" height="18"></iconify-icon>
                        </button>`;

                    return `<div class="ps-actions">
                        <div class="ps-actions__row">${takenBtn}${activateBtn}</div>
                        <div class="ps-actions__row">${invoiceBtn}${thermalBtn}${waBtn}</div>
                    </div>`;
                }
            }
        ],
        columnDefs: [
            { targets: 0, createdCell: function(td) { td.setAttribute('data-label', 'Service'); } },
            { targets: 1, createdCell: function(td) { td.setAttribute('data-label', 'Pelanggan'); } },
            { targets: 2, createdCell: function(td) { td.setAttribute('data-label', 'Lama'); } },
            { targets: 3, createdCell: function(td) { td.setAttribute('data-label', 'Status'); } },
            { targets: 4, createdCell: function(td) { td.setAttribute('data-label', 'Aksi'); } }
        ]
    });

    syncMeta();

    searchBox.addEventListener('input', function() {
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(function() {
            table.ajax.reload();
        }, 400);
    });

    pageLength.addEventListener('change', function() {
        table.page.len(Number(this.value)).draw();
    });

    function reload() {
        syncMeta();
        table.ajax.reload();
    }

    startDateInput.addEventListener('change', reload);
    endDateInput.addEventListener('change', reload);
    statusFilter.addEventListener('change', reload);
    if (unitFilter) {
        unitFilter.addEventListener('change', reload);
    }

    document.getElementById('resetBtn').addEventListener('click', function() {
        startDateInput.value = '';
        endDateInput.value = '';
        statusFilter.value = '';
        searchBox.value = '';
        if (unitFilter) unitFilter.value = '';
        reload();
    });

    document.getElementById('takenModal').addEventListener('show.bs.modal', function(event) {
        const button = event.relatedTarget;
        if (!button) return;
        this.querySelector('input[name="idservice"]').value = button.getAttribute('data-idservice') || '';
        this.querySelector('.js-taken-service').textContent = button.getAttribute('data-service') || '-';
    });

    document.getElementById('activateModal').addEventListener('show.bs.modal', function(event) {
        const button = event.relatedTarget;
        if (!button) return;
        this.querySelector('input[name="idservice"]').value = button.getAttribute('data-idservice') || '';
        this.querySelector('.js-activate-service').textContent = button.getAttribute('data-service') || '-';
    });

    // Cetak invoice/thermal dibuka di tab baru; kunci link yang diklik agar
    // satu render tabel hanya mengirim satu permintaan cetak per tombol.
    $(document).on('click', '.js-service-print', function(event) {
        if (this.dataset.printing === '1') {
            event.preventDefault();
            return;
        }

        this.dataset.printing = '1';
        this.classList.add('is-loading');
        this.setAttribute('aria-disabled', 'true');
        this.setAttribute('aria-busy', 'true');
        this.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>'
            + (this.dataset.printMode === 'thermal' ? 'Struk' : 'Nota');
    });

    $(document).on('click', '.btn-wa', function() {
        if (!this.dataset.nohp) return;

        let nomor = this.dataset.nohp.trim();
        const nama = (this.dataset.nama ?? '').trim();

        if (nomor.startsWith('0')) {
            nomor = '62' + nomor.substring(1);
        } else if (nomor.startsWith('+62')) {
            nomor = nomor.substring(1);
        }

        const waUrl = 'https://wa.me/' + nomor + '?text=' + encodeURIComponent('Halo, Kami dari welldone group ingin melakukan konfirmasi untuk service handphone atas nama ' + nama);
        window.open(waUrl, '_blank');
    });
});
</script>
