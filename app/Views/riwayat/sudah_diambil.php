<?= view('riwayat/_sudah_diambil_theme') ?>

<?php
$isHO = !empty($is_ho);
$isSpv = !empty($is_spv);
$canFilter = $isHO || $isSpv;
$isAdminRoot = !empty($is_admin_root);
$userUnit = (int) ($user_unit ?? 0);
$userUnitName = trim((string) (session()->get('NAMA_UNIT') ?? ''));
if ($userUnitName === '') {
    $userUnitName = $userUnit > 0 ? 'Unit ' . $userUnit : 'Unit Anda';
}
?>

<div class="sudah-diambil">

    <header class="card sd-head mb-3">
        <div class="card-body d-flex flex-wrap align-items-start justify-content-between gap-3">
            <div class="pe-lg-4">
                <h4 class="fw-semibold mb-1">Service Sudah Diambil</h4>
                <p class="mb-0">Arsip serah-terima unit yang sudah diambil pelanggan &mdash; cetak ulang struk dan cek sisa garansi.</p>
            </div>
            <div class="d-flex flex-column align-items-lg-end gap-2">
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item">
                            <a class="text-decoration-none" href="<?= base_url('/') ?>">Pengambilan</a>
                        </li>
                        <li class="breadcrumb-item active" aria-current="page">Sudah Diambil</li>
                    </ol>
                </nav>
                <span class="sd-archive-chip">
                    <iconify-icon icon="solar:archive-check-bold" width="15" height="15"></iconify-icon>
                    Arsip &middot; hanya baca
                </span>
            </div>
        </div>
    </header>

    <section class="card sd-command mb-3" aria-label="Filter arsip service">
        <div class="card-body">
            <div class="sd-command__row">
                <div class="sd-field sd-field--range">
                    <label class="sd-label" for="startDate">Tanggal diambil</label>
                    <div class="sd-range">
                        <input type="date" id="startDate" class="form-control" lang="id-ID" aria-label="Tanggal diambil, dari">
                        <span class="sd-range__sep" aria-hidden="true">&rarr;</span>
                        <input type="date" id="endDate" class="form-control" lang="id-ID" aria-label="Tanggal diambil, sampai">
                    </div>
                    <p class="sd-range__readout" id="sdRangeReadout" aria-live="polite">30 hari terakhir</p>
                    <div class="sd-presets" role="group" aria-label="Rentang cepat">
                        <button type="button" class="sd-preset" data-sd-range="today" aria-pressed="false">Hari ini</button>
                        <button type="button" class="sd-preset" data-sd-range="7" aria-pressed="false">7 hari</button>
                        <button type="button" class="sd-preset" data-sd-range="30" aria-pressed="false">30 hari</button>
                        <button type="button" class="sd-preset" data-sd-range="month" aria-pressed="false">Bulan ini</button>
                    </div>
                </div>

                <div class="sd-field sd-field--search">
                    <label class="sd-label" for="searchBox">Cari service</label>
                    <div class="sd-search">
                        <iconify-icon icon="solar:magnifer-linear" width="16" height="16"></iconify-icon>
                        <input type="search" id="searchBox" class="form-control"
                            placeholder="No service, nama, atau no HP..." autocomplete="off">
                    </div>
                </div>

                <div class="sd-field sd-field--unit">
                    <label class="sd-label" for="unitFilter">
                        Unit
                        <?php if (!$canFilter): ?>
                            <iconify-icon icon="solar:lock-keyhole-minimalistic-bold" width="13" height="13"
                                title="Terkunci ke unit Anda"></iconify-icon>
                        <?php endif; ?>
                    </label>
                    <?php if ($canFilter): ?>
                        <select id="unitFilter" class="form-select">
                            <option value=""><?= $isSpv ? 'Semua cabang binaan' : 'Semua unit' ?></option>
                            <?php foreach (($unit ?? []) as $u): ?>
                                <option value="<?= (int) $u->idunit ?>"><?= esc($u->NAMA_UNIT) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <input type="text" class="form-control" value="<?= esc($userUnitName) ?>" disabled aria-label="Unit Anda">
                        <input type="hidden" id="unitFilter" value="<?= $userUnit > 0 ? $userUnit : -1 ?>">
                    <?php endif; ?>
                </div>

                <div class="sd-field sd-field--page">
                    <label class="sd-label" for="pageLength">Tampil</label>
                    <select id="pageLength" class="form-select">
                        <option value="10">10</option>
                        <option value="25">25</option>
                        <option value="50">50</option>
                        <option value="100">100</option>
                    </select>
                </div>

                <div class="sd-field sd-field--actions">
                    <button type="button" class="btn btn-outline-secondary" data-sd-reset>
                        <iconify-icon icon="solar:refresh-linear" width="16" height="16"></iconify-icon>
                        <span>Reset</span>
                    </button>
                    <form action="<?= base_url('sudah_diambil/export') ?>" method="post" id="exportForm" class="mb-0">
                        <input type="hidden" name="tanggal_awal" id="exportStartDate">
                        <input type="hidden" name="tanggal_akhir" id="exportEndDate">
                        <input type="hidden" name="unit" id="exportUnit">
                        <button type="submit" class="btn btn-outline-primary">
                            <iconify-icon icon="solar:download-minimalistic-bold" width="16" height="16"></iconify-icon>
                            <span>Export</span>
                        </button>
                    </form>
                </div>
            </div>

            <p class="sd-hint">
                <iconify-icon icon="solar:info-circle-bold" width="15" height="15"></iconify-icon>
                <span>Filter memakai <strong>tanggal unit diambil</strong>. Daftar diurutkan dari pengambilan terbaru.</span>
            </p>
        </div>
    </section>

    <section class="card sd-ledger <?= $isAdminRoot ? 'sd-ledger--return' : '' ?>" aria-labelledby="sdLedgerTitle">
        <div class="card-header">
            <div>
                <h5 class="mb-0" id="sdLedgerTitle">Daftar service diambil</h5>
                <p class="sd-period mb-0" id="sdPeriod">30 hari terakhir</p>
            </div>
            <span class="sd-count" aria-live="polite">
                <strong id="sdCount">0</strong> service
            </span>
        </div>

        <div class="card-body p-0">
            <table class="table sd-table align-middle mb-0" id="zero_config" aria-describedby="sdLedgerTitle">
                <caption class="visually-hidden">Arsip service yang sudah diambil pelanggan</caption>
                <thead>
                    <tr>
                        <th scope="col">No. Service</th>
                        <th scope="col">Pelanggan</th>
                        <th scope="col">Unit</th>
                        <th scope="col">Serah terima</th>
                        <th scope="col">Garansi</th>
                        <th scope="col" class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </section>

</div>

<script>
    let dataTable;
    let searchTimeout;

    const SD_MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    const IS_ADMIN_ROOT = <?= $isAdminRoot ? 'true' : 'false' ?>;
    const CSRF_FIELD = <?= json_encode(csrf_field()) ?>;

    function sdEscape(value) {
        return String(value ?? '').replace(/[&<>"']/g, function(ch) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            }[ch];
        });
    }

    function sdParseDate(value) {
        if (!value) return null;

        const match = String(value).match(/^(\d{4})-(\d{2})-(\d{2})/);
        if (!match) return null;

        const date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
        return isNaN(date.getTime()) ? null : date;
    }

    function sdToInput(date) {
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    }

    function sdFormatDate(value) {
        const date = value instanceof Date ? value : sdParseDate(value);
        if (!date) return '&mdash;';

        return `${date.getDate()} ${SD_MONTHS[date.getMonth()]} ${date.getFullYear()}`;
    }

    function sdFormatRange(startValue, endValue) {
        const start = sdParseDate(startValue);
        const end = sdParseDate(endValue);

        if (!start && !end) return 'Semua tanggal pengambilan';
        if (start && end && sdToInput(start) === sdToInput(end)) return sdFormatDate(start);

        return `${start ? sdFormatDate(start) : 'Awal'} &ndash; ${end ? sdFormatDate(end) : 'Sekarang'}`;
    }

    function sdDurationText(days) {
        const value = Number(days);
        if (!Number.isFinite(value) || value < 0) return '&mdash;';
        if (value === 0) return 'Hari yang sama';
        return `${value} hari`;
    }

    function sdTimeline(row) {
        const masuk = sdParseDate(row.created_at);
        const diambil = sdParseDate(row.tanggal_selesai);
        const duration = sdDurationText(row.lama_service_days);
        const durationTitle = Number(row.lama_service_days) > 0 ?
            `Durasi pengerjaan ${Number(row.lama_service_days)} hari` :
            'Durasi pengerjaan';

        return `
            <div class="sd-timeline">
                <span class="sd-timeline__rail" aria-hidden="true">
                    <span class="sd-timeline__dot sd-timeline__dot--in"></span>
                    <span class="sd-timeline__dot sd-timeline__dot--out"></span>
                </span>
                <span class="sd-timeline__items">
                    <span class="sd-timeline__item">
                        <span class="sd-timeline__label">Masuk</span>
                        <span class="sd-timeline__value">${masuk ? sdFormatDate(masuk) : '&mdash;'}</span>
                    </span>
                    <span class="sd-timeline__item">
                        <span class="sd-timeline__label">Diambil</span>
                        <span class="sd-timeline__value">${diambil ? sdFormatDate(diambil) : '&mdash;'}</span>
                    </span>
                </span>
                <span class="sd-duration" title="${durationTitle}">${duration}</span>
            </div>
        `;
    }

    function sdWarranty(row) {
        const garansiHari = parseInt(row.garansi_hari, 10) || 0;
        const selesai = sdParseDate(row.tanggal_selesai);

        if (!selesai || garansiHari <= 0) {
            return `
                <span class="sd-warranty is-none">
                    <iconify-icon icon="solar:shield-off-bold" width="16" height="16"></iconify-icon>
                    <span class="sd-warranty__text">
                        <span class="sd-warranty__title">Tanpa garansi</span>
                        <span class="sd-warranty__detail">Tidak ada masa garansi</span>
                    </span>
                </span>
            `;
        }

        const akhir = new Date(selesai);
        akhir.setDate(akhir.getDate() + garansiHari);

        const today = new Date();
        today.setHours(0, 0, 0, 0);

        const akhirHari = new Date(akhir);
        akhirHari.setHours(0, 0, 0, 0);

        if (today > akhirHari) {
            return `
                <span class="sd-warranty is-expired">
                    <iconify-icon icon="solar:shield-x-bold" width="16" height="16"></iconify-icon>
                    <span class="sd-warranty__text">
                        <span class="sd-warranty__title">Garansi berakhir</span>
                        <span class="sd-warranty__detail">Berakhir ${sdFormatDate(akhir)}</span>
                    </span>
                </span>
            `;
        }

        const sisaHari = Math.round((akhirHari - today) / 86400000);
        const sisaText = sisaHari <= 0 ? 'Hari terakhir' : `Sisa ${sisaHari} hari`;

        return `
            <span class="sd-warranty is-active">
                <iconify-icon icon="solar:shield-check-bold" width="16" height="16"></iconify-icon>
                <span class="sd-warranty__text">
                    <span class="sd-warranty__title">Garansi aktif</span>
                    <span class="sd-warranty__detail">${sisaText}</span>
                    <span class="sd-warranty__detail">s/d ${sdFormatDate(akhir)}</span>
                </span>
            </span>
        `;
    }

    function sdActions(row) {
        const id = encodeURIComponent(row.idservice);
        const noService = sdEscape(row.no_service);

        const tombolKembali = IS_ADMIN_ROOT ? `
            <form action="<?= base_url('service/kembalikan_ke_proses') ?>" method="post" class="form-kembalikan-service" style="display:inline-block;">
                ${CSRF_FIELD}
                <input type="hidden" name="idservice" value="${id}">
                <input type="hidden" name="konfirmasi_tutup_kasir" value="1">
                <input type="hidden" name="alasan" value="">
                <button type="submit" class="btn btn-sm btn-warning" title="Kembalikan ke Proses" aria-label="Kembalikan ke Proses ${noService}">
                    <iconify-icon icon="solar:undo-left-round-bold" width="15" height="15"></iconify-icon>
                    <span>Kembalikan</span>
                </button>
            </form>` : '';

        return `
            <div class="sd-row-actions">
                ${tombolKembali}
                <a class="sd-action" href="<?= base_url('cetak/invoice_service/') ?>${id}"
                    target="_blank" rel="noopener noreferrer"
                    aria-label="Cetak struk ${noService}" title="Cetak struk">
                    <iconify-icon icon="solar:document-text-bold" width="16" height="16"></iconify-icon>
                    <span>Struk</span>
                </a>
                <a class="sd-action" href="<?= base_url('cetak/invoice_service/') ?>${id}?mode=thermal"
                    target="_blank" rel="noopener noreferrer"
                    aria-label="Cetak struk thermal ${noService}" title="Cetak struk thermal">
                    <iconify-icon icon="solar:printer-minimalistic-bold" width="16" height="16"></iconify-icon>
                    <span>Thermal</span>
                </a>
            </div>
        `;
    }

    function sdCustomer(row) {
        const nama = row.nama_pelanggan || '';
        const hp = row.no_hp || '';
        const wa = hp ? `
            <button type="button" class="sd-wa"
                data-nohp="${sdEscape(hp)}" data-nama="${sdEscape(nama)}"
                aria-label="Chat WhatsApp ${sdEscape(nama)}" title="Chat WhatsApp">
                <iconify-icon icon="solar:chat-round-line-bold" width="17" height="17"></iconify-icon>
            </button>
        ` : '';

        return `
            <div class="sd-customer">
                <span class="sd-customer__text">
                    <span class="sd-customer__name" title="${sdEscape(nama)}">${sdEscape(nama || 'Tanpa nama')}</span>
                    <span class="sd-customer__phone">${sdEscape(hp || 'Tanpa no. HP')}</span>
                </span>
                ${wa}
            </div>
        `;
    }

    function sdSyncExportFields() {
        $('#exportStartDate').val($('#startDate').val() || '');
        $('#exportEndDate').val($('#endDate').val() || '');
        $('#exportUnit').val($('#unitFilter').val() || '');
    }

    function sdSyncPresets() {
        const today = new Date();
        const todayValue = sdToInput(today);
        const startValue = $('#startDate').val();
        const endValue = $('#endDate').val();

        $('#sdRangeReadout').html(sdFormatRange(startValue, endValue));

        $('#startDate, #endDate').each(function() {
            const date = sdParseDate(this.value);
            this.title = date ? sdFormatDate(date) : '';
        });

        $('[data-sd-range]').each(function() {
            const range = this.dataset.sdRange;
            let expectedStart;

            if (range === 'today') {
                expectedStart = todayValue;
            } else if (range === 'month') {
                expectedStart = sdToInput(new Date(today.getFullYear(), today.getMonth(), 1));
            } else {
                const start = new Date(today);
                start.setDate(start.getDate() - (Number(range) - 1));
                expectedStart = sdToInput(start);
            }

            this.setAttribute(
                'aria-pressed',
                (startValue === expectedStart && endValue === todayValue) ? 'true' : 'false'
            );
        });
    }

    function sdUpdateMeta() {
        if (!dataTable) return;

        const info = dataTable.page.info();
        const period = sdFormatRange($('#startDate').val(), $('#endDate').val());

        $('#sdCount').text(Number(info.recordsDisplay || 0).toLocaleString('id-ID'));
        $('#sdPeriod').html(period);
    }

    function sdFilterData(resetPage) {
        sdSyncExportFields();
        sdSyncPresets();

        if (dataTable) {
            dataTable.ajax.reload(null, resetPage !== false);
        }
    }

    function sdResetFilter() {
        const today = new Date();
        const start = new Date(today);
        start.setDate(start.getDate() - 29);

        $('#startDate').val(sdToInput(start));
        $('#endDate').val(sdToInput(today));
        $('#searchBox').val('');

        const unitFilter = $('#unitFilter');
        if (unitFilter.length && !unitFilter.prop('disabled')) {
            unitFilter.val('');
        }

        sdSyncExportFields();
        sdSyncPresets();

        if (dataTable) {
            dataTable.page.len(parseInt($('#pageLength').val(), 10) || 10);
            dataTable.ajax.reload(null, true);
        }
    }

    $(function() {
        const today = new Date();
        const start = new Date(today);
        start.setDate(start.getDate() - 29);

        $('#startDate').val(sdToInput(start));
        $('#endDate').val(sdToInput(today));

        sdSyncExportFields();
        sdSyncPresets();

        if ($.fn.DataTable.isDataTable('#zero_config')) {
            $('#zero_config').DataTable().destroy();
        }

        const emptyState = `
            <div class="sd-empty">
                <span class="sd-empty__icon">
                    <iconify-icon icon="solar:archive-linear" width="30" height="30"></iconify-icon>
                </span>
                <p class="sd-empty__title">Belum ada service yang diambil pada rentang ini</p>
                <p class="sd-empty__text">Lebarkan tanggal pengambilan atau hapus kata kunci pencarian.</p>
                <button type="button" class="btn btn-sm btn-outline-primary" data-sd-reset>
                    Tampilkan 30 hari terakhir
                </button>
            </div>
        `;

        dataTable = $('#zero_config').DataTable({
            serverSide: true,
            processing: true,
            searching: false,
            lengthChange: false,
            pageLength: 10,
            pagingType: 'simple_numbers',
            autoWidth: false,
            order: [
                [3, 'desc']
            ],
            dom: '<"sd-table-wrap"t><"sd-foot"ip>',
            language: {
                processing: '<span class="spinner-border spinner-border-sm text-primary" role="status" aria-hidden="true"></span><span>Memuat arsip...</span>',
                emptyTable: emptyState,
                zeroRecords: emptyState,
                info: 'Menampilkan _START_&ndash;_END_ dari _TOTAL_ service',
                infoEmpty: 'Tidak ada service',
                infoFiltered: '(difilter dari _MAX_ total)',
                thousands: '.',
                decimal: ',',
                paginate: {
                    next: 'Berikutnya',
                    previous: 'Sebelumnya'
                }
            },
            ajax: {
                url: '<?= base_url('sudah_diambil/ajax') ?>',
                type: 'POST',
                data: function(d) {
                    d.startDate = $('#startDate').val();
                    d.endDate = $('#endDate').val();
                    d.unitFilter = $('#unitFilter').val();
                    d.search = {
                        value: $('#searchBox').val()
                    };
                }
            },
            columns: [{
                    data: 'no_service',
                    createdCell: function(td) {
                        td.setAttribute('data-label', 'No. Service');
                    },
                    render: function(data) {
                        return `<span class="sd-id">${sdEscape(data)}</span>`;
                    }
                },
                {
                    data: 'nama_pelanggan',
                    createdCell: function(td) {
                        td.setAttribute('data-label', 'Pelanggan');
                    },
                    render: function(data, type, row) {
                        return sdCustomer(row);
                    }
                },
                {
                    data: 'nama_unit',
                    createdCell: function(td) {
                        td.setAttribute('data-label', 'Unit');
                    },
                    render: function(data, type, row) {
                        const unit = data || ('Unit ' + (row.unit_idunit ?? '?'));
                        return `<span class="sd-unit" title="${sdEscape(unit)}">${sdEscape(unit)}</span>`;
                    }
                },
                {
                    data: 'tanggal_selesai',
                    createdCell: function(td) {
                        td.setAttribute('data-label', 'Serah terima');
                    },
                    render: function(data, type, row) {
                        return sdTimeline(row);
                    }
                },
                {
                    data: 'garansi_hari',
                    createdCell: function(td) {
                        td.setAttribute('data-label', 'Garansi');
                    },
                    render: function(data, type, row) {
                        return sdWarranty(row);
                    }
                },
                {
                    data: null,
                    orderable: false,
                    createdCell: function(td) {
                        td.setAttribute('data-label', 'Aksi');
                    },
                    render: function(data, type, row) {
                        return sdActions(row);
                    }
                }
            ],
            drawCallback: sdUpdateMeta
        });

        sdUpdateMeta();

        $('#searchBox').on('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(function() {
                sdFilterData(true);
            }, 450);
        });

        $('#pageLength').on('change', function() {
            const length = parseInt(this.value, 10) || 10;
            dataTable.page.len(length).draw();
        });

        $('#startDate, #endDate, #unitFilter').on('change', function() {
            sdFilterData(true);
        });

        $('[data-sd-range]').on('click', function() {
            const range = this.dataset.sdRange;
            const now = new Date();
            let from = new Date(now);

            if (range === 'month') {
                from = new Date(now.getFullYear(), now.getMonth(), 1);
            } else if (range !== 'today') {
                from.setDate(now.getDate() - (Number(range) - 1));
            }

            $('#startDate').val(sdToInput(from));
            $('#endDate').val(sdToInput(now));
            sdFilterData(true);
        });

        $(document).on('click', '[data-sd-reset]', function() {
            sdResetFilter();
        });

        $(document).on('click', '.sd-wa', function() {
            let nomor = String($(this).attr('data-nohp') || '').replace(/\D/g, '');
            const nama = String($(this).attr('data-nama') || '').trim();

            if (!nomor) return;

            if (nomor.startsWith('0')) {
                nomor = '62' + nomor.substring(1);
            }

            const waUrl = 'https://wa.me/' + nomor + '?text=' +
                encodeURIComponent("Halo, Kami dari welldone group ingin melakukan konfirmasi untuk service handphone atas nama " + nama);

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
