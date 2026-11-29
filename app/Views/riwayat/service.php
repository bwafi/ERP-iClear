<?= view('riwayat/_service_theme') ?>
<?php
$showUnitFilter = !empty($can_filter_units) || (!empty($is_ho) && $is_ho);
$unitLabel = $showUnitFilter ? 'Semua unit' : (session('NAMA_UNIT') ?: 'Unit Anda');
?>

<style>
    .ps-page .rs-note {
        display: block;
        max-width: 30ch;
        overflow: hidden;
        color: var(--ps-ink);
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .ps-page .ps-status.rs-readonly {
        cursor: default;
    }

    .ps-page .ps-status.rs-readonly:hover {
        border-color: transparent;
        filter: none;
    }

    @media (max-width: 1199.98px) {
        .ps-page .rs-note {
            max-width: none;
            white-space: normal;
        }
    }
</style>

<div class="ps-page">
    <header class="ps-head">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="ps-crumb">
                    <li><a href="<?= base_url('/') ?>">Riwayat</a></li>
                    <li aria-hidden="true">/</li>
                    <li aria-current="page">Service</li>
                </ol>
            </nav>
            <h1 class="ps-title">Riwayat Service</h1>
            <p>Semua service yang pernah masuk. Status proses bisa diperbarui tanpa mengubah status service.</p>
        </div>
        <div class="ps-head__meta">
            <span class="ps-chip ps-chip--accent">
                <iconify-icon icon="solar:clipboard-list-linear" width="16" height="16"></iconify-icon>
                <strong id="rsCount">–</strong> service
            </span>
            <span class="ps-chip">
                <iconify-icon icon="<?= $showUnitFilter ? 'solar:map-point-linear' : 'solar:lock-keyhole-minimalistic-linear' ?>" width="16" height="16"></iconify-icon>
                <span id="rsUnitLabel"><?= esc($unitLabel) ?></span>
            </span>
            <span class="ps-chip">
                <iconify-icon icon="solar:calendar-linear" width="16" height="16"></iconify-icon>
                <span id="rsPeriodLabel">30 hari terakhir</span>
            </span>
        </div>
    </header>

    <section class="ps-panel" aria-labelledby="rs-panel-title">
        <div class="ps-panel__head">
            <div>
                <h2 id="rs-panel-title">Daftar service</h2>
                <p>Perbarui status proses, buka detail, atau cetak nota.</p>
            </div>
            <div class="ps-search">
                <iconify-icon icon="solar:magnifer-linear" width="18" height="18"></iconify-icon>
                <input type="search" id="searchBox"
                    placeholder="Cari no service, nama, HP, tipe HP..."
                    aria-label="Cari service" autocomplete="off">
            </div>
        </div>

        <div class="ps-filter">
            <div class="ps-field">
                <span class="ps-field__label" id="rsUnitFieldLabel">Unit</span>
                <?php if ($showUnitFilter): ?>
                    <select id="unitFilter" class="ps-input" aria-labelledby="rsUnitFieldLabel">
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
                <span class="ps-field__label" id="rsDateFieldLabel">Tanggal service</span>
                <div class="ps-range">
                    <input type="date" id="startDate" class="ps-input" aria-label="Tanggal service dari">
                    <span aria-hidden="true">s.d.</span>
                    <input type="date" id="endDate" class="ps-input" aria-label="Tanggal service sampai">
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
                <form action="<?= base_url('riwayat_service/export') ?>" method="post" id="exportForm" class="mb-0">
                    <input type="hidden" name="tanggal_awal" id="exportStartDate">
                    <input type="hidden" name="tanggal_akhir" id="exportEndDate">
                    <button type="submit" class="ps-btn ps-btn--export">
                        <iconify-icon icon="solar:export-broken" width="18" height="18"></iconify-icon>
                        Export
                    </button>
                </form>
            </div>
        </div>

        <table class="ps-table" id="rsTable">
            <caption class="visually-hidden">Riwayat service</caption>
            <thead>
                <tr>
                    <th scope="col">Service</th>
                    <th scope="col">Pelanggan</th>
                    <th scope="col">Keterangan</th>
                    <th scope="col">Status proses</th>
                    <th scope="col">Status service</th>
                    <th scope="col">Aksi</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </section>
</div>

<!-- Modal Hapus Service (Admin Root Only) -->
<div class="modal fade" id="hapusServiceModal" tabindex="-1" aria-labelledby="hapusServiceModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header d-flex align-items-center">
                <h4 class="modal-title" id="hapusServiceModalLabel">Konfirmasi Hapus Service</h4>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="<?= base_url('delete_service') ?>" method="post">
                <?= csrf_field() ?>
                <div class="modal-body">
                    <input type="hidden" name="idservice" id="modal-hapus-service-idservice">
                    <div class="alert alert-danger">
                        <i class="ti ti-alert-triangle me-2"></i>
                        <strong>Peringatan!</strong> Data service akan dihapus permanen. Stok sparepart akan dikembalikan.
                    </div>
                    <p>Apakah Anda yakin ingin menghapus service <strong id="modal-hapus-service-no"></strong>?</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger">Hapus Permanen</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
$(function() {
    const tableElement = document.getElementById('rsTable');
    const startDateInput = document.getElementById('startDate');
    const endDateInput = document.getElementById('endDate');
    const unitFilter = document.getElementById('unitFilter');
    const searchBox = document.getElementById('searchBox');
    const pageLength = document.getElementById('pageLength');
    const countLabel = document.getElementById('rsCount');
    const unitLabel = document.getElementById('rsUnitLabel');
    const periodLabel = document.getElementById('rsPeriodLabel');
    const exportForm = document.getElementById('exportForm');

    const isAdmin = <?= !empty($is_admin) ? 'true' : 'false' ?>;
    const csrfName = <?= json_encode(csrf_token()) ?>;
    const csrfHash = <?= json_encode(csrf_hash()) ?>;

    const ajaxUrl = <?= json_encode(base_url('riwayat_service/ajax'), JSON_UNESCAPED_SLASHES) ?>;
    const statusUrl = <?= json_encode(base_url('riwayat_service/status_proses'), JSON_UNESCAPED_SLASHES) ?>;
    const detailUrl = <?= json_encode(base_url('detail/riwayat_service'), JSON_UNESCAPED_SLASHES) ?>;
    const garansiUrl = <?= json_encode(base_url('service_by_garansi'), JSON_UNESCAPED_SLASHES) ?>;
    const invoiceUrl = <?= json_encode(base_url('cetak/invoice_service'), JSON_UNESCAPED_SLASHES) ?>;

    const statusProsesMap = {
        1: { text: 'Belum Dicek', variant: 'idle' },
        2: { text: 'Sedang Dicek', variant: 'info' },
        3: { text: 'Sedang Dikerjakan', variant: 'progress' },
        4: { text: 'Sedang Testing', variant: 'success' },
        5: { text: 'Menunggu Konfirmasi', variant: 'danger' },
        6: { text: 'Menunggu Sparepart', variant: 'warn' }
    };
    const statusServiceMap = {
        1: { text: 'Menunggu', variant: 'idle' },
        2: { text: 'Diproses', variant: 'info' },
        3: { text: 'Bisa Diambil', variant: 'warn' },
        4: { text: 'Sudah Diambil', variant: 'success' },
        90: { text: 'Dibatalkan', variant: 'danger' },
        91: { text: 'Dibatalkan (Sudah Diambil)', variant: 'danger' }
    };
    const statusFallback = { text: 'Status tidak diketahui', variant: 'idle' };
    const bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    const emptyState = '<div class="ps-empty"><span class="ps-empty__icon"><iconify-icon icon="solar:clipboard-list-linear" width="24" height="24"></iconify-icon></span><h3>Belum ada service</h3><p>Tidak ada service pada filter ini. Coba ubah tanggal, unit, atau kata kunci.</p></div>';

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

    function syncExport() {
        document.getElementById('exportStartDate').value = startDateInput.value;
        document.getElementById('exportEndDate').value = endDateInput.value;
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
            unitLabel.textContent = unitFilter.value ? selected.textContent : 'Semua unit';
        }
    }

    const [defaultStart, defaultEnd] = defaultRange();
    startDateInput.value = defaultStart;
    endDateInput.value = defaultEnd;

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
                    const masuk = formatDate(row.created_at);
                    const jam = formatTime(row.created_at);
                    const unit = row.nama_unit || ('Unit ' + (row.unit_idunit ?? '?'));
                    return `<span class="ps-code">${escapeHtml(data || '-')}</span>
                        <span class="ps-sub">Masuk ${masuk}${jam ? ' · ' + jam : ''}</span>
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
                            <span class="ps-sub">${escapeHtml(row.tipe_hp || '-')}</span>
                        </div>
                    </div>`;
                }
            },
            {
                data: 'keterangan',
                render: function(data) {
                    const text = data || '-';
                    return `<span class="rs-note" title="${escapeAttr(text)}">${escapeHtml(text)}</span>`;
                }
            },
            {
                data: 'status_proses',
                render: function(data, type, row) {
                    const status = statusProsesMap[Number(data)] || statusFallback;
                    return `<button type="button" class="ps-status ps-status--${status.variant} js-status-chip"
                        data-idservice="${Number(row.idservice)}" data-status="${Number(data) || 0}"
                        title="Ubah status proses" aria-label="Ubah status proses: ${escapeAttr(status.text)}">
                        <span>${status.text}</span>
                        <iconify-icon icon="solar:alt-arrow-down-linear" width="14" height="14"></iconify-icon>
                    </button>`;
                }
            },
            {
                data: 'status_service',
                render: function(data) {
                    const status = statusServiceMap[Number(data)] || statusFallback;
                    return `<span class="ps-status ps-status--${status.variant} rs-readonly">${status.text}</span>`;
                }
            },
            {
                data: null,
                orderable: false,
                render: function(data, type, row) {
                    const id = Number(row.idservice);
                    const warranty = isWarranty(row);

                    let editBtn;
                    if (warranty) {
                        editBtn = `<a href="${garansiUrl}/${id}" class="ps-btn ps-btn--sm ps-btn--icon ps-btn--soft" title="Edit service garansi" aria-label="Edit service garansi">
                            <iconify-icon icon="solar:clapperboard-edit-broken" width="18" height="18"></iconify-icon>
                        </a>`;
                    } else if (Number(row.status_service) === 4) {
                        editBtn = `<button type="button" class="ps-btn ps-btn--sm ps-btn--icon ps-btn--soft" disabled title="Service sudah selesai" aria-label="Edit service terkunci">
                            <iconify-icon icon="solar:clapperboard-edit-broken" width="18" height="18"></iconify-icon>
                        </button>`;
                    } else {
                        editBtn = `<a href="${detailUrl}/${id}?tab=sparepart" class="ps-btn ps-btn--sm ps-btn--icon ps-btn--soft" title="Edit kerusakan & sparepart" aria-label="Edit kerusakan dan sparepart">
                            <iconify-icon icon="solar:clapperboard-edit-broken" width="18" height="18"></iconify-icon>
                        </a>`;
                    }

                    const invoiceBtn = `<a href="${invoiceUrl}/${id}" target="_blank" rel="noopener noreferrer"
                        class="ps-btn ps-btn--sm ps-btn--soft js-service-print" data-print-mode="invoice"
                        title="Cetak nota (A4)" aria-label="Cetak nota">
                        <iconify-icon icon="solar:document-text-linear" width="16" height="16"></iconify-icon>Nota
                    </a>`;
                    const thermalBtn = `<a href="${invoiceUrl}/${id}?mode=thermal" target="_blank" rel="noopener noreferrer"
                        class="ps-btn ps-btn--sm ps-btn--soft js-service-print" data-print-mode="thermal"
                        title="Cetak struk thermal" aria-label="Cetak struk thermal">
                        <iconify-icon icon="solar:printer-minimalistic-broken" width="16" height="16"></iconify-icon>Struk
                    </a>`;

                    const waBtn = row.no_hp
                        ? `<button type="button" class="ps-btn ps-btn--sm ps-btn--icon ps-btn--soft btn-wa"
                            data-nohp="${escapeAttr(row.no_hp)}" data-nama="${escapeAttr(row.nama_pelanggan)}"
                            title="Hubungi via WhatsApp" aria-label="Hubungi ${escapeAttr(row.nama_pelanggan)} via WhatsApp">
                            <iconify-icon icon="solar:phone-bold" width="18" height="18"></iconify-icon>
                        </button>`
                        : `<button type="button" class="ps-btn ps-btn--sm ps-btn--icon ps-btn--soft" disabled title="Nomor HP tidak tersedia" aria-label="Nomor HP tidak tersedia">
                            <iconify-icon icon="solar:phone-bold" width="18" height="18"></iconify-icon>
                        </button>`;

                    const hapusBtn = isAdmin
                        ? `<button type="button" class="ps-btn ps-btn--sm ps-btn--danger btn-hapus-service" data-idservice="${id}" data-no_service="${escapeAttr(row.no_service)}">
                            <iconify-icon icon="solar:trash-bin-trash-broken" width="16" height="16"></iconify-icon>Hapus
                        </button>`
                        : '';

                    return `<div class="ps-actions">
                        <div class="ps-actions__row">
                            ${editBtn}
                            ${invoiceBtn}
                            ${thermalBtn}
                            ${waBtn}
                        </div>
                        ${hapusBtn ? `<div class="ps-actions__row">${hapusBtn}</div>` : ''}
                    </div>`;
                }
            }
        ],
        columnDefs: [
            { targets: 0, createdCell: function(td) { td.setAttribute('data-label', 'Service'); } },
            { targets: 1, createdCell: function(td) { td.setAttribute('data-label', 'Pelanggan'); } },
            { targets: 2, createdCell: function(td) { td.setAttribute('data-label', 'Keterangan'); } },
            { targets: 3, createdCell: function(td) { td.setAttribute('data-label', 'Status proses'); } },
            { targets: 4, createdCell: function(td) { td.setAttribute('data-label', 'Status service'); } },
            { targets: 5, createdCell: function(td) { td.setAttribute('data-label', 'Aksi'); } },
            { targets: 5, orderable: false, searchable: false }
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
    if (unitFilter) {
        unitFilter.addEventListener('change', reload);
    }

    document.getElementById('resetBtn').addEventListener('click', function() {
        const [start, end] = defaultRange();
        startDateInput.value = start;
        endDateInput.value = end;
        searchBox.value = '';
        if (unitFilter) unitFilter.value = '';
        reload();
    });

    exportForm.addEventListener('submit', syncExport);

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

    $(document).on('click', '.btn-hapus-service', function() {
        $('#modal-hapus-service-idservice').val(this.dataset.idservice);
        $('#modal-hapus-service-no').text(this.dataset.no_service);
        bootstrap.Modal.getOrCreateInstance(document.getElementById('hapusServiceModal')).show();
    });

    $(document).on('click', '.js-status-chip', function() {
        const idservice = Number(this.dataset.idservice);
        const currentStatus = Number(this.dataset.status);
        const modalId = 'statusModal-' + idservice;

        document.getElementById(modalId)?.remove();

        const modalHtml = `
            <div class="modal fade ps-modal" id="${modalId}" tabindex="-1" aria-labelledby="${modalId}Label" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <div class="ps-modal__title">
                                <span class="ps-modal__icon">
                                    <iconify-icon icon="solar:refresh-circle-linear" width="22" height="22"></iconify-icon>
                                </span>
                                <div>
                                    <h5 class="modal-title" id="${modalId}Label">Ubah Status Proses</h5>
                                    <p>Pilih tahap pengerjaan service saat ini. Status service tidak berubah.</p>
                                </div>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                        </div>
                        <form action="${statusUrl}" method="post">
                            <div class="modal-body">
                                <input type="hidden" name="idservice" value="${idservice}">
                                <input type="hidden" name="${csrfName}" value="${csrfHash}">
                                <div class="ps-choice-grid" role="radiogroup" aria-label="Status proses">
                                    ${Object.entries(statusProsesMap).map(([value, info]) => `
                                        <label class="ps-choice">
                                            <input type="radio" name="status_proses" value="${value}" ${Number(value) === currentStatus ? 'checked' : ''}>
                                            <span class="ps-choice__dot" style="color: var(--ps-${info.variant === 'idle' ? 'muted' : (info.variant === 'progress' ? 'accent-ink' : info.variant)})"></span>
                                            <span>${info.text}</span>
                                        </label>
                                    `).join('')}
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="ps-btn ps-btn--ghost" data-bs-dismiss="modal">Batal</button>
                                <button type="submit" class="ps-btn ps-btn--primary">Simpan Status</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>`;

        $('body').append(modalHtml);
        const modalElement = document.getElementById(modalId);
        bootstrap.Modal.getOrCreateInstance(modalElement).show();
        modalElement.addEventListener('hidden.bs.modal', function() {
            this.remove();
        });
    });
});
</script>
