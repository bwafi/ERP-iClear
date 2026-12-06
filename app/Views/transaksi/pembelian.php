<?= $this->include('transaksi/_pembelian_theme') ?>

<div class="pembelian-page">
    <header class="pb-head">
        <ol class="pb-crumb">
            <li><a href="<?= base_url('/') ?>">Transaksi</a></li>
            <li aria-current="page">Pembelian</li>
        </ol>
        <div class="pb-head__row">
            <div>
                <h1>Pembelian</h1>
                <p class="pb-sub">Catat barang masuk, atur harga beli per unit, lalu tentukan pembayaran supplier.</p>
            </div>
            <?php
            $unitTerpilih = (int) ($unit_terpilih ?? session('ID_UNIT'));
            $unitList = $unit_list ?? [];
            $bolehPilihUnit = !empty($boleh_pilih_unit) && $unitList !== [];
            $unitTerpilihNama = $unit_terpilih_nama ?? ('Unit ' . $unitTerpilih);
            ?>
            <?php if ($unitTerpilih > 0): ?>
            <?php if ($bolehPilihUnit): ?>
            <div class="pb-scope">
                <span class="pb-scope__label" id="pb-scope-label">Unit pembelian</span>
                <div class="dropdown pb-scope__picker" id="unit_idunit">
                    <button type="button" class="pb-scope__field" data-bs-toggle="dropdown" aria-expanded="false"
                        aria-controls="pb-unit-menu" aria-labelledby="pb-scope-label pb-scope-name">
                        <iconify-icon icon="solar:shop-2-outline" width="16" height="16" class="pb-scope__icon"
                            aria-hidden="true"></iconify-icon>
                        <span class="pb-scope__name" id="pb-scope-name"><?= esc($unitTerpilihNama) ?></span>
                        <iconify-icon icon="solar:alt-arrow-down-outline" width="16" height="16"
                            class="pb-scope__chevron" aria-hidden="true"></iconify-icon>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end pb-scope__menu" id="pb-unit-menu">
                        <div class="pb-scope__menu-head">
                            <span>Pilih unit</span>
                            <span class="pb-scope__menu-count"><?= count($unitList) ?> unit</span>
                        </div>
                        <?php foreach ($unitList as $u): ?>
                        <?php $unitAktif = (int) $u->idunit === $unitTerpilih; ?>
                        <a class="dropdown-item pb-scope__option<?= $unitAktif ? ' is-active' : '' ?>"
                            href="<?= base_url('pembelian') ?>?unit=<?= (int) $u->idunit ?>"
                            <?= $unitAktif ? 'aria-current="true"' : '' ?>>
                            <span class="pb-scope__option-name"><?= esc((string) $u->NAMA_UNIT) ?></span>
                            <?php if ($unitAktif): ?>
                            <iconify-icon icon="solar:check-circle-bold" width="16" height="16"
                                class="pb-scope__option-mark" aria-hidden="true"></iconify-icon>
                            <?php endif; ?>
                        </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <span class="pb-scope__hint">Stok &amp; HPP mengikuti unit ini.</span>
            </div>
            <?php else: ?>
            <div class="pb-scope pb-scope--static">
                <span class="pb-scope__label">Unit pembelian</span>
                <span class="pb-scope__value">
                    <iconify-icon icon="solar:shop-2-outline" width="16" height="16" aria-hidden="true"></iconify-icon>
                    <?= esc($unitTerpilihNama) ?>
                </span>
            </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>
    </header>

    <form action="<?= base_url('insert_pembelian') ?>" method="post" id="form_pembelian" class="pb-sheet"
        enctype="multipart/form-data">
        <?= csrf_field() ?>
        <?php // Unit adalah konteks halaman (dipilih di header), bukan field nota. ?>
        <input type="hidden" name="unit_idunit" value="<?= $unitTerpilih ?>">

        <section class="pb-section pb-parties" aria-labelledby="pb-pihak-title">
            <div class="pb-section__head">
                <div>
                    <h2 id="pb-pihak-title">Pihak &amp; Dokumen</h2>
                    <p class="pb-section__hint">Asal barang, tanggal masuk, dan bukti nota dalam satu baris.</p>
                </div>
            </div>

            <?php $idUnit = $unitTerpilih; $tanggalHariIni = date('Y-m-d'); ?>
            <div class="pb-party-grid">
                <div class="pb-field">
                    <label for="tipe_pihak">Sumber</label>
                    <select id="tipe_pihak" class="form-select" required>
                        <option value="">Pilih Tipe</option>
                        <option value="suplier">Suplier</option>
                        <option value="pelanggan">Pelanggan</option>
                    </select>
                </div>

                <div class="pb-field">
                    <label for="suplier" id="suplier-label">Nama Suplier</label>
                    <select disabled class="form-select" id="suplier" name="suplier" required
                        onchange="tampilkanIdSuplier()">
                        <option value="" disabled selected>Pilih Suplier</option>
                        <?php foreach ($suplier as $b): ?>
                        <option value="<?= $b->id_suplier; ?>"><?= $b->nama_suplier; ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input name="id_suplier_text" type="hidden" id="id_suplier_text">

                    <div id="pelanggan-container" style="display: none;" class="mt-2">
                        <label for="pelanggan">Pelanggan</label>
                        <input type="text" class="form-control" id="pelanggan" name="pelanggan" readonly>
                    </div>
                    <div id="pelanggan-section" style="display: none;" class="mt-2">
                        <button type="button" class="pb-btn pb-btn--outline" data-bs-toggle="modal"
                            data-bs-target="#pelangganModal">
                            <iconify-icon icon="solar:user-rounded-outline" width="18" height="18"></iconify-icon>
                            Pilih Pelanggan
                        </button>
                    </div>
                </div>

                <div class="pb-field">
                    <label for="tanggal_masuk">Tanggal Masuk</label>
                    <?php if ($idUnit == 1): ?>
                    <input type="date" class="form-control" id="tanggal_masuk" name="tanggal_masuk"
                        value="<?= $tanggalHariIni ?>" required>
                    <?php else: ?>
                    <input type="date" class="form-control" id="tanggal_masuk" name="tanggal_masuk"
                        value="<?= $tanggalHariIni ?>" min="<?= $tanggalHariIni ?>" max="<?= $tanggalHariIni ?>"
                        readonly required>
                    <?php endif; ?>
                </div>

                <div class="pb-field">
                    <label for="frontliner">Frontliner</label>
                    <input type="text" class="form-control" id="frontliner"
                        value="<?= esc($akun->NAMA_AKUN ?? session('NAMA')) ?>" readonly>
                </div>

                <div class="pb-field pb-doc__nota">
                    <label for="notaFileInput">Upload Gambar Nota</label>
                    <div class="pb-file">
                        <input type="file" name="nota_file" id="notaFileInput" class="pb-file__input"
                            accept="image/*" aria-label="Upload gambar nota, maksimal 10 MB">
                        <span class="pb-file__icon">
                            <iconify-icon icon="solar:cloud-upload-outline" width="20" height="20"></iconify-icon>
                        </span>
                        <div class="pb-file__body">
                            <p class="pb-file__title">Klik untuk memilih foto nota</p>
                            <p class="pb-file__hint">JPG atau PNG, maksimal 10 MB.</p>
                        </div>
                        <img id="previewNota" class="pb-file__preview" src="#" alt="Preview gambar nota">
                    </div>
                </div>
            </div>
        </section>

        <section class="pb-section pb-products" aria-labelledby="pb-produk-title">
            <div class="pb-section__head">
                <div>
                    <h2 id="pb-produk-title">Produk</h2>
                    <p class="pb-section__hint">HPP mengikuti harga beli terakhir untuk unit ini, bukan rata-rata.<?= !empty($can_manage_harga_jual) ? ' Harga jual yang diubah berlaku untuk unit ini.' : '' ?></p>
                </div>
                <div class="pb-toolbar">
                    <button type="button" class="pb-btn pb-btn--primary" data-bs-toggle="modal"
                        data-bs-target="#pilih-produk-modal">
                        <iconify-icon icon="solar:password-minimalistic-input-outline" width="18" height="18">
                        </iconify-icon>
                        Pilih Produk
                    </button>
                    <button type="button" class="pb-btn pb-btn--outline" data-bs-toggle="modal"
                        data-bs-target="#input-produk-modal">
                        <iconify-icon icon="solar:add-circle-outline" width="18" height="18"></iconify-icon>
                        Tambah Produk
                    </button>
                </div>
            </div>

            <div class="pb-table-wrap table-responsive" id="produk-table-wrap">
                <table class="pb-table">
                    <thead>
                        <tr>
                            <th>Barang</th>
                            <th>Hrg. Jual</th>
                            <th>Hrg. Beli</th>
                            <th>Qty</th>
                            <th>Biaya</th>
                            <th>Keterangan</th>
                            <th>Diskon</th>
                            <th class="text-center">
                                <input type="checkbox" id="select-all-ppn" class="form-check-input"> PPN 11%
                            </th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="selected-produk-table">
                        <tr class="pb-empty" id="produk-empty">
                            <td colspan="9">
                                <span class="pb-empty__title">Belum ada produk dipilih</span>
                                Gunakan Pilih Produk untuk menambahkan barang dari master.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="pb-section pb-payment" aria-labelledby="pb-bayar-title">
            <div class="pb-section__head">
                <div>
                    <h2 id="pb-bayar-title">Pembayaran</h2>
                    <p class="pb-section__hint">Lunas bisa tunai, transfer, atau keduanya. Total harus tepat sama.</p>
                </div>
            </div>

            <div class="pb-pay-band">
                <div class="pb-pay-head">
                    <div class="pb-field">
                        <label for="jenis_pembayaran">Jenis Pembayaran</label>
                        <select id="jenis_pembayaran" name="jenis_pembayaran" class="form-select" required>
                            <option value="" disabled selected>Pilih Jenis</option>
                            <option value="lunas">Lunas</option>
                            <option value="tempo">Tempo</option>
                        </select>
                    </div>

                    <div class="pb-field" id="jatuh-tempo-field">
                        <label for="jatuh_tempo">Jatuh Tempo</label>
                        <input type="date" class="form-control" id="jatuh_tempo" name="jatuh_tempo" required>
                    </div>
                </div>

                <div class="lunas-section pb-method-switch">
                    <div class="pb-method-tabs" id="pb-method-tabs" role="tablist" aria-label="Metode pembayaran">
                        <button type="button" class="pb-method-tab" id="pb-tab-tunai" data-metode="tunai" role="tab"
                            aria-selected="false" aria-controls="pb-pay-split" tabindex="0">
                            <iconify-icon icon="solar:wad-of-money-outline" width="17" height="17"></iconify-icon>
                            <span>Tunai</span>
                        </button>
                        <button type="button" class="pb-method-tab" id="pb-tab-transfer" data-metode="transfer" role="tab"
                            aria-selected="false" aria-controls="pb-pay-split" tabindex="-1" <?= empty($bank) ? 'disabled' : '' ?>>
                            <iconify-icon icon="solar:card-transfer-outline" width="17" height="17"></iconify-icon>
                            <span>Transfer</span>
                        </button>
                        <button type="button" class="pb-method-tab" id="pb-tab-tunai_transfer" data-metode="tunai_transfer" role="tab"
                            aria-selected="false" aria-controls="pb-pay-split" tabindex="-1" <?= empty($bank) ? 'disabled' : '' ?>>
                            <iconify-icon icon="solar:transfer-horizontal-bold-duotone" width="17" height="17"></iconify-icon>
                            <span>Tunai + Transfer</span>
                        </button>
                    </div>

                    <label class="pb-method-native-label" for="metode_bayar">Metode Pembayaran</label>
                    <select id="metode_bayar" name="metode_bayar" class="form-select pb-method-native">
                        <option value="" disabled selected>Pilih Metode</option>
                        <option value="tunai">Tunai</option>
                        <option value="transfer" <?= empty($bank) ? 'disabled' : '' ?>>Transfer</option>
                        <option value="tunai_transfer" <?= empty($bank) ? 'disabled' : '' ?>>Tunai + Transfer</option>
                    </select>
                </div>

                <div class="pb-pay-split" id="pb-pay-split" role="tabpanel" aria-labelledby="pb-method-tabs">
                    <div class="pb-cash-panel tunai-section">
                        <div class="pb-panel-head">
                            <span class="pb-panel__label">Tunai</span>
                            <span class="pb-panel__hint">Uang dari laci</span>
                        </div>
                        <label class="pb-subfield__label" for="bayar">Nominal tunai</label>
                        <input type="text" class="form-control pb-num pb-cash-input" id="bayar" name="bayar" value="Rp 0"
                            inputmode="numeric" autocomplete="off">
                        <div class="pb-cash-actions">
                            <button type="button" class="pb-btn pb-btn--outline" id="uang-pas">
                                Uang pas
                            </button>
                            <?php if (! empty($bank)): ?>
                            <button type="button" class="pb-btn pb-btn--outline" id="isi-sisa" hidden>
                                Isi sisa
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="pb-bank-panel transfer-section">
                        <div class="pb-bank-head">
                            <span class="pb-panel__label">Transfer</span>
                            <span class="pb-panel__hint">Masuk ke rekening bank</span>
                        </div>
                        <div id="bank-payment-container" class="pb-bank-list"></div>
                        <?php if (! empty($bank)): ?>
                        <button type="button" class="pb-btn pb-btn--outline pb-bank-add" id="tambah-bank">
                            <iconify-icon icon="solar:add-circle-outline" width="16" height="16"></iconify-icon>
                            Tambah rekening
                        </button>
                        <?php endif; ?>
                    </div>
                </div>

                <p class="pb-pay-empty" id="pb-pay-empty" hidden>Pilih metode untuk membuka kolom nominal.</p>

                <?php if (empty($bank)): ?>
                <div class="lunas-section pb-bank-note-wrap">
                    <p class="pb-bank-note">
                        <iconify-icon icon="solar:danger-triangle-outline" width="15" height="15"></iconify-icon>
                        Belum ada rekening aktif untuk unit ini.
                    </p>
                </div>
                <?php endif; ?>

                <div class="pb-alloc">
                    <div class="pb-alloc__figures">
                        <span class="pb-alloc__fig">Total <b id="pb-alloc-total">Rp 0</b></span>
                        <span class="pb-alloc__fig">Dibayar <b id="pb-alloc-dibayar">Rp 0</b></span>
                        <span class="pb-alloc__fig">Sisa <b id="pb-alloc-sisa">Rp 0</b></span>
                    </div>
                    <p class="pb-pay-status" id="pb-pay-status" aria-live="polite"></p>
                    <span class="pb-meter" aria-hidden="true"><i id="pb-meter"></i></span>
                </div>

                <p class="pb-pay-note" id="pb-pay-note">
                    <b>Lunas</b> langsung dicatat sebagai Kas Keluar per komponen pembayaran (tunai dan/atau bank).
                    <b>Tempo</b> menjadikan seluruh total sebagai hutang supplier dan wajib punya jatuh tempo.
                </p>
            </div>
        </section>

        <div class="pb-dock" role="group" aria-label="Ringkasan pembayaran">
            <div class="pb-dock__figures">
                <label class="pb-figure" for="total-diskon">
                    <span>Diskon</span>
                    <input type="text" id="total-diskon" name="total-diskon" class="pb-num" value="Rp 0" readonly>
                </label>
                <label class="pb-figure" for="total-ppn">
                    <span>PPN</span>
                    <input type="text" id="total-ppn" name="total-ppn" class="pb-num" value="Rp 0" readonly>
                </label>
                <label class="pb-figure pb-figure--total" for="total-harga">
                    <span>Total</span>
                    <input type="text" id="total-harga" name="total-harga" class="pb-num" value="Rp 0" readonly>
                </label>
                <div class="pb-figure" data-dock="lunas">
                    <span>Dibayar</span>
                    <span class="pb-figure__value pb-num" id="pb-dibayar">Rp 0</span>
                </div>
                <div class="pb-figure" data-dock="lunas">
                    <span>Sisa</span>
                    <span class="pb-figure__value pb-figure__value--danger pb-num" id="pb-dock-sisa">Rp 0</span>
                </div>
                <label class="pb-figure pb-figure--debt" data-dock="tempo" for="hutang">
                    <span>Hutang</span>
                    <input type="text" id="hutang" name="hutang" class="pb-num" value="Rp 0" readonly>
                </label>
                <label class="pb-figure" for="kembalian" hidden>
                    <span>Kembalian</span>
                    <input type="text" id="kembalian" name="kembalian" class="pb-num" value="Rp 0" readonly>
                </label>
            </div>
            <button type="submit" class="pb-btn pb-btn--primary pb-dock__save">
                <iconify-icon icon="solar:check-circle-outline" width="18" height="18"></iconify-icon>
                Simpan Pembelian
            </button>
        </div>
    </form>

    <!-- Modal Pilih Produk -->
    <div class="modal fade pb-modal" id="pilih-produk-modal" tabindex="-1" aria-labelledby="produkModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content pb-picker">
                <div class="modal-header">
                    <div class="pb-picker__head">
                        <span class="pb-picker__icon" aria-hidden="true">
                            <iconify-icon icon="solar:box-bold" width="20" height="20"></iconify-icon>
                        </span>
                        <div>
                            <h5 class="modal-title" id="produkModalLabel">Pilih Produk</h5>
                            <p class="pb-picker__hint mb-0">Cari nama atau kode, lalu centang
                                yang masuk nota.</p>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="pb-picker__toolbar">
                        <label class="pb-search" for="pb-produk-search">
                            <iconify-icon icon="solar:magnifer-linear" width="18" height="18"></iconify-icon>
                            <input type="search" id="pb-produk-search"
                                placeholder="Cari nama, kode, IMEI, atau kategori..." autocomplete="off">
                        </label>
                        <?php if (session('NAMA_UNIT')): ?>
                        <span class="pb-picker__unit d-none d-sm-inline-flex">
                            <iconify-icon icon="solar:shop-outline" width="15" height="15"></iconify-icon>
                            <?= esc(session('NAMA_UNIT')) ?>
                        </span>
                        <?php endif; ?>
                    </div>
                    <div class="pb-produk-list" id="pb-produk-list" aria-live="polite">
                        <?php foreach ($produk as $p): ?>
                        <?php
                        $hpp = (int) ($p->hpp_unit ?? $p->harga_beli);
                        $nonaktif = isset($p->aktif_unit) && (int) $p->aktif_unit === 0;
                        $meta = trim(implode(' ', [
                            $p->nama_barang,
                            $p->kode_barang,
                            $p->nama_kategori ?? '',
                            $p->imei ?? '',
                            $p->internal ?? '',
                            $p->warna ?? '',
                            $p->input ?? '',
                        ]));
                        ?>
                        <label class="pb-produk-card<?= $nonaktif ? ' is-nonaktif' : '' ?>"
                            data-search="<?= esc(strtolower($meta), 'attr') ?>">
                            <input type="checkbox" class="pb-produk-card__input produk-checkbox"
                                aria-label="Pilih <?= esc($p->nama_barang) ?>"
                                data-id="<?= $p->idbarang ?>" data-kode="<?= esc($p->kode_barang) ?>"
                                data-nama="<?= esc($p->nama_barang) ?>" data-harga="<?= $p->harga_jual ?>"
                                data-harga_beli="<?= $hpp ?>"
                                data-kategori="<?= esc($p->nama_kategori) ?>" data-input="<?= esc($p->input) ?>"
                                data-imei="<?= esc($p->imei) ?>">
                            <span class="pb-produk-card__box">
                                <span class="pb-produk-card__tick" aria-hidden="true">
                                    <iconify-icon icon="solar:check-read-bold" width="13" height="13"></iconify-icon>
                                </span>
                                <span class="pb-produk-card__main">
                                    <span class="pb-produk-card__name"><?= esc($p->nama_barang) ?></span>
                                    <?php if ($nonaktif): ?>
                                    <span class="pb-produk-card__badge">
                                        <iconify-icon icon="solar:eye-closed-outline" width="12" height="12"></iconify-icon>
                                        Nonaktif &middot; aktif otomatis saat dibeli
                                    </span>
                                    <?php endif; ?>
                                    <span class="pb-produk-card__meta">
                                        <span class="pb-produk-card__code"><?= esc($p->kode_barang) ?></span>
                                        <?php if (!empty($p->nama_kategori)): ?>
                                        <span class="pb-produk-card__meta-item">
                                            <iconify-icon icon="solar:tag-outline" width="13" height="13"></iconify-icon>
                                            <?= esc($p->nama_kategori) ?>
                                        </span>
                                        <?php endif; ?>
                                        <?php if (!empty($p->imei)): ?>
                                        <span class="pb-produk-card__meta-item">
                                            <iconify-icon icon="solar:smartphone-outline" width="13" height="13"></iconify-icon>
                                            <?= esc($p->imei) ?>
                                        </span>
                                        <?php endif; ?>
                                        <?php if (!empty($p->internal)): ?>
                                        <span class="pb-produk-card__meta-item">
                                            <iconify-icon icon="solar:card-2-outline" width="13" height="13"></iconify-icon>
                                            <?= esc($p->internal) ?>
                                        </span>
                                        <?php endif; ?>
                                        <?php if (!empty($p->warna)): ?>
                                        <span class="pb-produk-card__meta-item">
                                            <iconify-icon icon="solar:palette-outline" width="13" height="13"></iconify-icon>
                                            <?= esc($p->warna) ?>
                                        </span>
                                        <?php endif; ?>
                                    </span>
                                </span>
                                <span class="pb-produk-card__side">
                                    <span class="pb-produk-card__price">Rp
                                        <?= number_format($hpp, 0, ',', '.') ?></span>
                                    <span class="pb-produk-card__sub">HPP · jual Rp
                                        <?= number_format($p->harga_jual, 0, ',', '.') ?></span>
                                </span>
                            </span>
                        </label>
                        <?php endforeach; ?>
                        <div class="pb-picker__state" id="pb-produk-empty" hidden>
                            <iconify-icon icon="solar:magnifer-zoom-out-outline" width="26" height="26"></iconify-icon>
                            <p>Tidak ada produk yang cocok. Coba kata kunci lain.</p>
                        </div>
                    </div>
                </div>
                <div class="modal-footer pb-picker__foot">
                    <div class="pb-picker__status">
                        <span id="pb-produk-summary">Belum ada yang dipilih</span>
                        <span id="pb-produk-total-hpp">Total HPP Rp 0</span>
                    </div>
                    <div class="pb-picker__actions">
                        <button type="button" class="pb-btn pb-btn--outline" data-bs-dismiss="modal">Batal</button>
                        <button type="button" id="confirm-produk-btn" class="pb-btn pb-btn--primary" disabled>
                            <iconify-icon icon="solar:add-circle-outline" width="18" height="18"></iconify-icon>
                            Tambahkan
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Input Produk -->
    <div class="modal fade pb-modal" id="input-produk-modal" tabindex="-1" aria-labelledby="inputProdukModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title" id="inputProdukModalLabel">Tambah Produk Baru</h5>
                        <p class="pb-section__hint mb-0">Produk baru langsung masuk ke master barang.</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <form action="<?= base_url('insert_produk') ?>" enctype="multipart/form-data" method="post"
                    id="formInputProduk">
                    <div class="modal-body">
                        <div class="pb-grid pb-grid--2">
                            <div class="pb-field pb-field--span2">
                                <label for="nama_barang">Nama Barang</label>
                                <input type="text" class="form-control" id="nama_barang" name="nama_barang">
                            </div>

                            <div class="pb-field">
                                <label for="id_kategori">Kategori</label>
                                <select class="form-select" id="id_kategori" name="kategori" required>
                                    <option value="">Pilih Kategori</option>
                                    <?php foreach ($kategori as $k): ?>
                                    <option data-idkategori="<?= $k->id ?>" value="<?= $k->nama_kategori; ?>">
                                        <?= $k->nama_kategori; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="pb-field">
                                <label for="kondisi">Kondisi</label>
                                <select id="kondisi" name="kondisi" class="form-select" required>
                                    <option value="0">Baru</option>
                                    <option value="1">Second</option>
                                </select>
                            </div>

                            <div class="pb-field">
                                <label for="harga">Harga PL</label>
                                <div class="input-group">
                                    <span class="input-group-text">Rp</span>
                                    <input type="text" class="form-control currency" id="harga" name="harga" required>
                                </div>
                            </div>

                            <div class="pb-field">
                                <label for="harga_beli">HPP</label>
                                <div class="input-group">
                                    <span class="input-group-text">Rp</span>
                                    <input type="text" class="form-control currency" id="harga_beli" name="harga_beli"
                                        required>
                                </div>
                            </div>

                            <div class="pb-field">
                                <label for="imei">IMEI</label>
                                <input type="text" class="form-control" id="imei" name="imei">
                            </div>

                            <div class="pb-field">
                                <label for="type">Tipe</label>
                                <input type="text" class="form-control" id="type" name="type">
                            </div>

                            <div class="pb-field">
                                <label for="size">Spesifikasi</label>
                                <input type="text" class="form-control" id="size" name="size">
                            </div>

                            <div class="pb-field">
                                <label for="warna">Warna</label>
                                <input type="text" class="form-control" id="warna" name="warna" required>
                            </div>

                            <div class="pb-field">
                                <label for="stok_minim">Stok Minimum</label>
                                <input type="text" class="form-control" id="stok_minim" value="0" name="stok_minimum"
                                    required>
                            </div>

                            <div class="pb-field">
                                <label for="ppn_status">Status PPN</label>
                                <select class="form-select" id="ppn_status" name="status_ppn">
                                    <option value="">Pilih Status PPN</option>
                                    <option value="1">PPN</option>
                                    <option value="0">Non PPN</option>
                                </select>
                            </div>

                            <div class="pb-field">
                                <label for="input_by">Input Oleh</label>
                                <input type="text" class="form-control"
                                    value="<?= session()->get('NAMA') ?? '' ?>" id="input_by" name="input_by" required>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="pb-btn pb-btn--outline" data-bs-dismiss="modal">Tutup</button>
                        <button type="submit" class="pb-btn pb-btn--primary">Simpan Produk</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Pilih Pelanggan -->
    <div class="modal fade pb-modal" id="pelangganModal" tabindex="-1" aria-labelledby="pelangganModalLabel">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title" id="pelangganModalLabel">Cari Data Pelanggan</h5>
                        <p class="pb-section__hint mb-0">Pilih pelanggan yang sudah terdaftar atau tambahkan baru.</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="pb-field">
                        <label for="pelanggan-select">Pelanggan</label>
                        <select id="pelanggan-select" name="selectedidpelanggan" class="select2 form-select"
                            style="width: 100%;">
                            <option disabled selected>Pilih pelanggan</option>
                            <?php foreach ($pelanggan as $p): ?>
                            <option value="<?= htmlspecialchars($p->id_pelanggan) ?>">
                                <?= htmlspecialchars($p->nama) ?> : <?= htmlspecialchars($p->no_hp) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button id="btnTambahPelanggan" type="button" class="pb-btn pb-btn--outline">Tambah
                        Pelanggan</button>
                    <button id="btnPilihPelanggan" type="button" class="pb-btn pb-btn--primary">Pilih</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Pelanggan -->
    <div class="modal fade pb-modal" id="modalTambahPelanggan" tabindex="-1"
        aria-labelledby="modalTambahPelangganLabel">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <form id="formTambahPelanggan">
                    <div class="modal-header">
                        <h5 class="modal-title" id="modalTambahPelangganLabel">Tambah Pelanggan Baru</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        <div class="pb-grid pb-grid--2">
                            <div class="pb-field">
                                <label for="nik">NIK</label>
                                <input type="text" id="nik" name="nik" class="form-control" required>
                            </div>
                            <div class="pb-field">
                                <label for="nama">Nama</label>
                                <input type="text" id="nama" name="nama" class="form-control" required>
                            </div>
                            <div class="pb-field pb-field--span2">
                                <label for="no_hp">No HP</label>
                                <input type="text" id="no_hp" name="no_hp" class="form-control" required>
                            </div>
                            <div class="pb-field pb-field--span2">
                                <label for="alamat">Alamat</label>
                                <textarea id="alamat" name="alamat" class="form-control" rows="3"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="pb-btn pb-btn--outline" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="pb-btn pb-btn--primary">Simpan Pelanggan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
    function formatToRupiah(angka) {
        const cleaned = angka.replace(/[^\d]/g, '');
        const number = parseInt(cleaned) || 0;
        return 'Rp ' + number.toLocaleString('id-ID');
    }

    function unformatRupiah(rupiah) {
        return parseInt(rupiah.replace(/[^\d]/g, '')) || 0;
    }

    function totalPembelian() {
        const totalInput = document.getElementById('total-harga');
        return totalInput ? unformatRupiah(totalInput.value || 'Rp 0') : 0;
    }

    // Tab metode hanya tersedia saat JS aktif; tanpa JS, select native tetap
    // terlihat dan menjadi kontrol pembayaran.
    document.documentElement.classList.add('pb-js');
    const metodeNative = document.getElementById('metode_bayar');
    if (metodeNative) metodeNative.setAttribute('tabindex', '-1');

    function setMetode(value) {
        const select = document.getElementById('metode_bayar');
        if (!select || select.value === value) return;
        select.value = value;
        $(select).trigger('change');
    }

    function syncTabMetode() {
        const select = document.getElementById('metode_bayar');
        const aktif = select ? select.value : '';
        const split = document.getElementById('pb-pay-split');
        const tabs = Array.from(document.querySelectorAll('#pb-method-tabs [data-metode]'));
        const firstEnabled = tabs.find(function(tab) {
            return !tab.disabled;
        }) || tabs[0] || null;

        tabs.forEach(function(tab) {
            const selected = tab.getAttribute('data-metode') === aktif;
            const tabStop = selected || (!aktif && tab === firstEnabled);
            tab.setAttribute('aria-selected', selected ? 'true' : 'false');
            tab.setAttribute('tabindex', tabStop ? '0' : '-1');
            if (selected && split && tab.id) {
                split.setAttribute('aria-labelledby', tab.id);
            }
        });

        if (!aktif && split) {
            split.setAttribute('aria-labelledby', firstEnabled && firstEnabled.id ? firstEnabled.id : 'pb-method-tabs');
        }
    }

    function updateAlokasi() {
        const total = totalPembelian();
        let dibayar = unformatRupiah((document.getElementById('bayar') || {}).value || 'Rp 0');
        document.querySelectorAll('.bank-amount').forEach(function(input) {
            dibayar += unformatRupiah(input.value || 'Rp 0');
        });

        const sisa = Math.max(total - dibayar, 0);
        const lebih = Math.max(dibayar - total, 0);

        const totalEl = document.getElementById('pb-alloc-total');
        const dibayarEl = document.getElementById('pb-alloc-dibayar');
        const sisaEl = document.getElementById('pb-alloc-sisa');
        const dockSisaEl = document.getElementById('pb-dock-sisa');
        if (totalEl) totalEl.textContent = 'Rp ' + total.toLocaleString('id-ID');
        if (dibayarEl) dibayarEl.textContent = 'Rp ' + dibayar.toLocaleString('id-ID');
        if (sisaEl) sisaEl.textContent = 'Rp ' + sisa.toLocaleString('id-ID');
        if (dockSisaEl) dockSisaEl.textContent = 'Rp ' + sisa.toLocaleString('id-ID');

        const meter = document.getElementById('pb-meter');
        if (meter) {
            const rasio = total > 0 ? Math.min(dibayar / total, 1) : 0;
            meter.style.width = (rasio * 100) + '%';
            meter.classList.toggle('is-pas', dibayar === total);
            meter.classList.toggle('is-lebih', lebih > 0);
        }

        const isiSisa = document.getElementById('isi-sisa');
        if (isiSisa) isiSisa.disabled = sisa === 0;
    }

    function updateDockMode() {
        const jenis = (document.getElementById('jenis_pembayaran') || {}).value || '';
        document.querySelectorAll('.pb-dock [data-dock]').forEach(function(el) {
            const mode = el.getAttribute('data-dock');
            el.hidden = !(jenis === 'lunas' && mode === 'lunas') &&
                !(jenis === 'tempo' && mode === 'tempo');
        });
    }

    function tampilkanErrorPembayaran(pesan, fokusEl) {
        const status = document.getElementById('pb-pay-status');
        if (status) {
            status.textContent = pesan;
            status.classList.remove('is-pas', 'is-lebih');
            status.classList.add('is-kurang');
        }
        if (fokusEl && typeof fokusEl.focus === 'function') fokusEl.focus();
    }

    /**
     * Untuk Lunas, nominal pembayaran mengikuti total pembelian. Pada
     * Tunai + Transfer, isian pengguna tidak ditimpa; hanya baris bank yang
     * dipastikan ada oleh aturPembayaran().
     */
    function sinkronPembayaranOtomatis() {
        const jenisEl = document.getElementById('jenis_pembayaran');
        const metodeEl = document.getElementById('metode_bayar');
        if (!jenisEl || !metodeEl || jenisEl.value !== 'lunas') {
            return;
        }

        const total = totalPembelian();
        if (metodeEl.value === 'tunai') {
            const bayar = document.getElementById('bayar');
            if (bayar) {
                bayar.value = formatToRupiah(String(total));
            }
            return;
        }

        if (metodeEl.value === 'transfer') {
            const amounts = document.querySelectorAll('#bank-payment-container .bank-amount');
            // Hanya satu rekening: aman mengikuti total. Lebih dari satu
            // rekening jangan ditimpa, supaya alokasi pengguna tidak hilang
            // saat total berubah.
            if (amounts.length === 1) {
                amounts[0].value = formatToRupiah(String(total));
            }
        }
    }

    function updateEmptyState() {
        const empty = document.getElementById('produk-empty');
        if (!empty) return;
        empty.hidden = document.querySelectorAll('#selected-produk-table tr:not(#produk-empty)').length > 0;
    }

    const pickerSelected = new Map();
    const canEditHargaJual = <?= !empty($can_manage_harga_jual) ? 'true' : 'false' ?>;

    function pickerData(cb) {
        return {
            id: cb.getAttribute('data-id'),
            kode: cb.getAttribute('data-kode'),
            nama: cb.getAttribute('data-nama'),
            harga: parseInt(cb.getAttribute('data-harga')) || 0,
            harga_beli: parseInt(cb.getAttribute('data-harga_beli')) || 0,
            kategori: cb.getAttribute('data-kategori'),
            imei: cb.getAttribute('data-imei'),
        };
    }

    function rememberPick(cb) {
        const data = pickerData(cb);
        if (cb.checked) {
            pickerSelected.set(data.id, data);
        } else {
            pickerSelected.delete(data.id);
        }
    }

    function updatePickerCount() {
        const picks = Array.from(pickerSelected.values());
        const count = picks.length;
        const total = picks.reduce((sum, p) => sum + (parseInt(p.harga_beli, 10) || 0), 0);

        const summaryEl = document.getElementById('pb-produk-summary');
        if (summaryEl) {
            summaryEl.textContent = count === 0 ? 'Belum ada yang dipilih' : count + ' produk dipilih';
        }

        const totalEl = document.getElementById('pb-produk-total-hpp');
        if (totalEl) totalEl.textContent = 'Total HPP Rp ' + total.toLocaleString('id-ID');

        const confirmBtn = document.getElementById('confirm-produk-btn');
        if (confirmBtn) confirmBtn.disabled = count === 0;
    }

    document.addEventListener('DOMContentLoaded', function() {
        const selectedTable = document.getElementById('selected-produk-table');
        const confirmBtn = document.getElementById('confirm-produk-btn');
        const modalEl = document.getElementById('pilih-produk-modal');
        const modalInstance = new bootstrap.Modal(modalEl);
        const bayarInput = document.getElementById('bayar');
        const pickerSearch = document.getElementById('pb-produk-search');
        const pickerList = document.getElementById('pb-produk-list');
        const pickerEmpty = document.getElementById('pb-produk-empty');

        function filterPicker() {
            const query = pickerSearch.value.trim().toLowerCase();
            let visible = 0;

            pickerList.querySelectorAll('.pb-produk-card').forEach(card => {
                const match = !query || (card.getAttribute('data-search') || '').includes(query);
                card.hidden = !match;
                if (match) visible++;
            });

            pickerEmpty.hidden = visible > 0;
        }

        pickerSearch.addEventListener('input', filterPicker);
        modalEl.addEventListener('shown.bs.modal', function() {
            pickerSearch.value = '';
            filterPicker();
            pickerSearch.focus();
        });

        modalEl.addEventListener('change', function(e) {
            if (e.target.classList.contains('produk-checkbox')) {
                rememberPick(e.target);
                updatePickerCount();
            }
        });

        confirmBtn.addEventListener('click', function() {
            pickerSelected.forEach(pick => {
                const id = pick.id;
                const kode = pick.kode;
                const nama = pick.nama;
                const harga = pick.harga;
                const harga_beli = pick.harga_beli;
                const kategori = pick.kategori;

                const imeiAttr = pick.imei;
                const hasImei = imeiAttr !== null && imeiAttr.trim() !== '';
                const imei = hasImei ? imeiAttr : 'tidak ada imei';

                if (!document.getElementById('produk-row-' + id)) {
                    const row = document.createElement('tr');
                    row.id = 'produk-row-' + id;
                    row.innerHTML = `
                        <td class="pb-cell-item">
                            <span class="pb-item__name">${nama}</span>
                            <span class="pb-item__meta">
                                <span class="pb-item__code">${kode}</span>
                                ${kategori ? `<span>${kategori}</span>` : ''}
                                ${hasImei ? `<span>${imei}</span>` : ''}
                            </span>
                            <input type="hidden" name="produk[${id}][id]" value="${id}">
                            <input type="hidden" name="produk[${id}][kode]" value="${kode}">
                            <input type="hidden" name="produk[${id}][nama]" value="${nama}">
                            <input type="hidden" name="produk[${id}][kategori]" value="${kategori}">
                            <input type="hidden" name="produk[${id}][imei]" value="${imei}">
                        </td>
                        <td>
                            ${canEditHargaJual
                                ? `<input class="form-control harga-jual-input" data-id="${id}" value="Rp ${parseInt(harga).toLocaleString('id-ID')}" aria-label="Harga jual">
                                   <input type="hidden" name="produk[${id}][harga]" id="harga-jual-hidden-${id}" value="${harga}">`
                                : `<span class="pb-money">Rp ${parseInt(harga).toLocaleString('id-ID')}</span>
                                   <input type="hidden" name="produk[${id}][harga]" value="${harga}">`}
                        </td>
                        <td>
                            <input class="form-control harga-beli-input" data-id="${id}" value="Rp ${parseInt(harga_beli).toLocaleString('id-ID')}" aria-label="Harga beli">
                            <input type="hidden" name="produk[${id}][harga_beli]" id="harga-beli-hidden-${id}" value="${parseInt(harga_beli)}">
                        </td>
                        <td>
                            <input type="number" name="produk[${id}][jumlah]" class="form-control jumlah-input" data-id="${id}" value="1" min="1">
                        </td>
                        <td>
                            <input class="form-control biaya-tambahan-input" data-id="${id}" value="Rp 0" aria-label="Biaya tambahan">
                            <input type="hidden" name="produk[${id}][biaya_tambahan]" id="biaya-tambahan-hidden-${id}" value="0">
                        </td>
                        <td>
                            <input type="text" name="produk[${id}][keterangan]" class="form-control keterangan-input" data-id="${id}" placeholder="Opsional" aria-label="Keterangan">
                        </td>
                        <td>
                            <input class="form-control diskon-input" data-id="${id}" value="Rp 0" aria-label="Diskon">
                            <input type="hidden" name="produk[${id}][diskon]" id="diskon-hidden-${id}" value="0">
                        </td>
                        <td class="text-center">
                            <input type="checkbox" name="produk[${id}][ppn]" class="form-check-input ppn-checkbox" data-id="${id}" aria-label="PPN 11%">
                        </td>
                        <td>
                            <button type="button" class="pb-btn pb-btn--danger pb-btn--icon" onclick="hapusProduk('${id}')" aria-label="Hapus ${nama}">
                                <iconify-icon icon="solar:trash-bin-minimalistic-outline" width="18" height="18"></iconify-icon>
                            </button>
                        </td>
                    `;

                    selectedTable.appendChild(row);

                    const jumlahInput = row.querySelector('.jumlah-input');
                    jumlahInput.value = 1;
                    if (hasImei) {
                        jumlahInput.setAttribute('readonly', true);
                    }

                    row.querySelector('.jumlah-input').addEventListener('input', updateTotals);
                    row.querySelector('.ppn-checkbox').addEventListener('change', updateTotals);

                    const hargaBeliInput = row.querySelector('.harga-beli-input');
                    hargaBeliInput.addEventListener('input', function() {
                        const id = this.getAttribute('data-id');
                        const numeric = this.value.replace(/[^\d]/g, '');
                        this.value = formatToRupiah(numeric);
                        document.getElementById(`harga-beli-hidden-${id}`).value = numeric;
                        updateTotals();
                    });

                    const hargaJualInput = row.querySelector('.harga-jual-input');
                    if (hargaJualInput) {
                        hargaJualInput.addEventListener('input', function() {
                            const id = this.getAttribute('data-id');
                            const numeric = this.value.replace(/[^\d]/g, '');
                            this.value = formatToRupiah(numeric);
                            document.getElementById(`harga-jual-hidden-${id}`).value = numeric;
                        });
                    }

                    const biayaTambahanInput = row.querySelector('.biaya-tambahan-input');
                    biayaTambahanInput.addEventListener('input', function() {
                        const id = this.getAttribute('data-id');
                        const numeric = this.value.replace(/[^\d]/g, '');
                        this.value = formatToRupiah(numeric);
                        document.getElementById(`biaya-tambahan-hidden-${id}`).value = numeric;
                        updateTotals();
                    });

                    const diskonInput = row.querySelector('.diskon-input');
                    diskonInput.addEventListener('input', function() {
                        const id = this.getAttribute('data-id');
                        const numeric = this.value.replace(/[^\d]/g, '');
                        this.value = formatToRupiah(numeric);
                        document.getElementById(`diskon-hidden-${id}`).value = numeric;
                        updateTotals();
                    });
                }
            });

            updateEmptyState();
            modalInstance.hide();
            setTimeout(() => {
                document.body.classList.remove('modal-open');
                document.body.style.removeProperty('padding-right');
                document.body.style.removeProperty('overflow');
                document.querySelectorAll('.modal-backdrop').forEach(b => b.remove());
            }, 500);

            pickerSelected.clear();
            document.querySelectorAll('.produk-checkbox').forEach(cb => cb.checked = false);
            updatePickerCount();

            updateTotals();
        });

        bayarInput.addEventListener('input', function() {
            const numeric = this.value.replace(/[^\d]/g, '');
            this.value = formatToRupiah(numeric);
            updateHutang();
        });

        const totalDiskonInput = document.getElementById('total-diskon');
        totalDiskonInput.addEventListener('input', function() {
            const numeric = this.value.replace(/[^\d]/g, '');
            this.value = formatToRupiah(numeric);
            updateTotals();
        });
    });

    function hapusProduk(id) {
        const row = document.getElementById('produk-row-' + id);
        if (row) row.remove();
        updateEmptyState();
        updateTotals();
    }

    function updateTotals() {
        let total = 0;
        let totalDiskon = 0;
        let totalPPN = 0;

        document.querySelectorAll('#selected-produk-table tr:not(#produk-empty)').forEach(row => {
            const hargaBeliHiddenInput = row.querySelector('input[id^="harga-beli-hidden-"]');
            const jumlahInput = row.querySelector('.jumlah-input');
            const diskonHiddenInput = row.querySelector('input[id^="diskon-hidden-"]');
            const biayaTambahanHiddenInput = row.querySelector('input[id^="biaya-tambahan-hidden-"]');
            const ppnCheckbox = row.querySelector('.ppn-checkbox');

            if (hargaBeliHiddenInput && jumlahInput && diskonHiddenInput) {
                const hargaBeli = parseInt(hargaBeliHiddenInput.value) || 0;
                const jumlah = parseInt(jumlahInput.value) || 0;
                const diskon = parseInt(diskonHiddenInput.value) || 0;
                const biayaTambahan = parseInt(biayaTambahanHiddenInput?.value) || 0;
                const isPpn = ppnCheckbox?.checked;

                let subtotal = hargaBeli * jumlah;
                // PPN hanya dari (subtotal - diskon). Biaya tambahan masuk
                // nilai persediaan/total, bukan dasar PPN.
                let dasarPpn = subtotal - diskon;
                let ppnAmount = isPpn ? Math.round(dasarPpn * 0.11) : 0;

                totalDiskon += diskon;
                totalPPN += ppnAmount;
                total += dasarPpn + biayaTambahan + ppnAmount;
            }
        });

        const totalDiskonInput = document.getElementById('total-diskon');
        totalDiskonInput.min = totalDiskon;

        let manualDiskon = unformatRupiah(totalDiskonInput.value);

        if (manualDiskon !== totalDiskon) {
            manualDiskon = totalDiskon;
        }

        totalDiskonInput.value = formatToRupiah(totalDiskon.toString());

        document.getElementById('total-ppn').value = 'Rp ' + totalPPN.toLocaleString('id-ID');
        document.getElementById('total-harga').value = 'Rp ' + total.toLocaleString('id-ID');

        sinkronPembayaranOtomatis();
        updateHutang();
    }

    function updateHutang() {
        const totalInput = document.getElementById('total-harga');
        const bayarEl = document.getElementById('bayar');
        const hutangInput = document.getElementById('hutang');
        const kembalianInput = document.getElementById('kembalian');

        if (!totalInput || !bayarEl || !hutangInput || !kembalianInput) return;

        const total = unformatRupiah(totalInput.value || 'Rp 0');
        const bayar = unformatRupiah(bayarEl.value || 'Rp 0');

        let bankTotal = 0;
        document.querySelectorAll('.bank-amount').forEach(input => {
            bankTotal += unformatRupiah(input.value || 'Rp 0');
        });

        const selisih = (bayar + bankTotal) - total;
        const hutang = Math.max(total - (bayar + bankTotal), 0);
        const kembalian = selisih > 0 ? selisih : 0;

        hutangInput.value = 'Rp ' + hutang.toLocaleString('id-ID');
        kembalianInput.value = 'Rp ' + kembalian.toLocaleString('id-ID');

        const debtRow = hutangInput.closest('.pb-figure--debt');
        if (debtRow) {
            debtRow.classList.toggle('is-zero', hutang === 0);
        }

        const dibayarEl = document.getElementById('pb-dibayar');
        if (dibayarEl) {
            dibayarEl.textContent = 'Rp ' + (bayar + bankTotal).toLocaleString('id-ID');
        }

        updateAlokasi();
        updateDockMode();
        updateStatusPembayaran();
    }

    /**
     * Status Pas/Kurang/Lebih untuk Lunas. Kurang dan lebih sama-sama tidak
     * boleh dikirim karena Lunas wajib tepat sama dengan total pembelian.
     */
    function updateStatusPembayaran() {
        const statusEl = document.getElementById('pb-pay-status');
        if (!statusEl) return;

        const jenisEl = document.getElementById('jenis_pembayaran');
        if (!jenisEl || jenisEl.value !== 'lunas') {
            statusEl.textContent = '';
            statusEl.classList.remove('is-pas', 'is-kurang', 'is-lebih');
            return;
        }

        const total = totalPembelian();
        let dibayar = unformatRupiah((document.getElementById('bayar') || {}).value || 'Rp 0');
        document.querySelectorAll('.bank-amount').forEach(input => {
            dibayar += unformatRupiah(input.value || 'Rp 0');
        });

        const selisih = dibayar - total;
        statusEl.classList.remove('is-pas', 'is-kurang', 'is-lebih');

        if (selisih === 0) {
            statusEl.textContent = 'Pas';
            statusEl.classList.add('is-pas');
        } else if (selisih < 0) {
            statusEl.textContent = 'Kurang Rp ' + Math.abs(selisih).toLocaleString('id-ID');
            statusEl.classList.add('is-kurang');
        } else {
            statusEl.textContent = 'Lebih Rp ' + selisih.toLocaleString('id-ID') + ' — Lunas tidak menerima kelebihan';
            statusEl.classList.add('is-lebih');
        }
    }
    </script>

    <script>
    function tampilkanIdSuplier() {
        const select = document.getElementById('suplier');
        const idSuplierInput = document.getElementById('id_suplier_text');
        idSuplierInput.value = select.value;
    }
    </script>

    <script>
    document.getElementById('notaFileInput').addEventListener('change', function(event) {
        const file = event.target.files[0];
        const preview = document.getElementById('previewNota');

        if (file && file.type.startsWith('image/')) {
            const reader = new FileReader();
            reader.onload = function(e) {
                preview.src = e.target.result;
                preview.style.display = 'block';
            };
            reader.readAsDataURL(file);
        } else {
            preview.src = '#';
            preview.style.display = 'none';
        }
    });
    </script>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const pelangganModalEl = document.getElementById('pelangganModal');
        const pelangganModal = bootstrap.Modal.getOrCreateInstance(pelangganModalEl);
        const modalTambah = new bootstrap.Modal(document.getElementById('modalTambahPelanggan'));
        const tipePihak = document.getElementById('tipe_pihak');

        let pelangganSelect2Inited = false;

        $('#pelangganModal').on('shown.bs.modal', function() {
            if (!pelangganSelect2Inited) {
                $('#pelanggan-select').select2({
                    dropdownParent: $('#pelangganModal .modal-content')
                });
                pelangganSelect2Inited = true;
            }

            document.body.classList.add('modal-open');
            document.documentElement.classList.add('modal-open');
        });

        $('#pelangganModal').on('hidden.bs.modal', function() {
            $('.modal-backdrop').remove();
            document.body.classList.remove('modal-open');
            document.documentElement.classList.remove('modal-open');
            document.body.style.removeProperty('overflow');
            document.documentElement.style.removeProperty('overflow');
        });

        function checkForHandphone() {
            const rows = document.querySelectorAll('#selected-produk-table tr:not(#produk-empty)');
            let show = false;

            rows.forEach(row => {
                if (tipePihak.value === 'pelanggan') {
                    show = true;
                }
            });

            document.getElementById('pelanggan-button')?.remove();

            if (show) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.id = 'pelanggan-button';
                btn.style = 'display:none;margin:0;padding:0;width:0;height:0;';
                btn.onclick = () => pelangganModal.show();

                const container = document.getElementById('produk-table-wrap');
                if (container) container.appendChild(btn);
            }
        }

        const confirmBtn = document.getElementById('confirm-produk-btn');
        if (confirmBtn) {
            confirmBtn.addEventListener('click', () => {
                setTimeout(checkForHandphone, 500);
            });
        }

        tipePihak.addEventListener('change', function() {
            checkForHandphone();

            const suplierSelect = document.getElementById('suplier');

            if (this.value === 'pelanggan') {
                suplierSelect.disabled = true;
                suplierSelect.hidden = true;
                suplierSelect.value = '';
                document.getElementById('suplier-label').style.display = 'none';
                document.getElementById('id_suplier_text').value = '';
                document.getElementById('pelanggan-container').style.display = 'block';
                document.getElementById('pelanggan-section').style.display = 'block';
            } else if (this.value === 'suplier') {
                suplierSelect.disabled = false;
                suplierSelect.hidden = false;
                document.getElementById('suplier-label').style.display = 'block';
                document.getElementById('pelanggan-container').style.display = 'none';
                document.getElementById('pelanggan-section').style.display = 'none';
            }
        });

        document.getElementById('btnTambahPelanggan').addEventListener('click', function() {
            modalTambah.show();
        });

        document.getElementById('btnPilihPelanggan').addEventListener('click', function() {
            const select = document.getElementById('pelanggan-select');
            const selectedOption = select.options[select.selectedIndex];

            if (!selectedOption || selectedOption.disabled) {
                alert('Silakan pilih pelanggan terlebih dahulu.');
                return;
            }

            document.getElementById('pelanggan-container').style.display = 'block';
            document.getElementById('pelanggan').value = selectedOption.text;

            pelangganModal.hide();

            setTimeout(() => {
                $('.modal-backdrop').remove();
                document.body.classList.remove('modal-open');
                document.documentElement.classList.remove('modal-open');
                document.body.style.removeProperty('overflow');
                document.documentElement.style.removeProperty('overflow');
            }, 300);
        });

        $('#formTambahPelanggan').on('submit', function(e) {
            e.preventDefault();

            const formData = $(this).serialize();

            $.ajax({
                url: '<?= base_url('simpan/pelanggan') ?>',
                method: 'POST',
                data: formData,
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        modalTambah.hide();
                        $('#formTambahPelanggan')[0].reset();

                        const newOption = new Option(
                            response.data.nama + ' : ' + response.data.no_hp,
                            response.data.id_pelanggan,
                            true,
                            true
                        );

                        $('#pelanggan-select').append(newOption).trigger('change');

                        alert('Pelanggan berhasil ditambahkan');
                    } else {
                        alert('Error: ' + response.message);
                    }
                },
                error: function() {
                    alert('Terjadi kesalahan saat menyimpan data.');
                }
            });
        });
    });
    </script>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const selectAllPPN = document.getElementById('select-all-ppn');

        selectAllPPN.addEventListener('change', function() {
            document.querySelectorAll('.ppn-checkbox').forEach(cb => cb.checked = selectAllPPN.checked);
            updateTotals();
        });
    });
    </script>

    <script>
    $(document).ready(function() {
        function tambahBarisBank() {
            const container = $('#bank-payment-container');
            // Index baru harus lebih besar dari index yang sudah ada, supaya
            // menghapus baris tengah tidak membuat name bank[i] bertabrakan.
            let index = 0;
            container.children('.bank-row').each(function() {
                const cocok = ($(this).find('.bank-select').attr('name') || '').match(/bank\[(\d+)\]/);
                if (cocok) {
                    index = Math.max(index, parseInt(cocok[1], 10) + 1);
                }
            });

            const newRow = $(`
            <div class="pb-bank-row bank-row">
                <button type="button" class="pb-row-del hapus-bank" aria-label="Hapus rekening">
                    <iconify-icon icon="solar:close-circle-outline" width="18" height="18"></iconify-icon>
                </button>
                <div class="pb-subfield">
                    <label class="pb-subfield__label" for="bank-rekening-${index}">Rekening Bank</label>
                    <select id="bank-rekening-${index}" name="bank[${index}][id]" class="select2 form-select bank-select" style="width: 100%;">
                        <option disabled selected>Pilih Bank</option>
                        <?php foreach ($bank as $p): ?>
                            <option value="<?= htmlspecialchars($p->idbank) ?>">
                                <?= htmlspecialchars($p->nama_bank) . ' ' . ($p->atas_nama)?> : <?= htmlspecialchars($p->norek) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="pb-subfield">
                    <label class="pb-subfield__label" for="bank-nominal-${index}">Nominal</label>
                    <input type="text" id="bank-nominal-${index}" class="form-control bank-amount" name="bank[${index}][jumlah]" value="Rp 0" inputmode="numeric" autocomplete="off">
                </div>
            </div>
        `);

            container.append(newRow);

            newRow.find('.bank-select').select2({
                dropdownParent: $('body')
            });
        }

        function kosongkanBank() {
            $('#bank-payment-container').empty();
        }

        function formatNominal(input) {
            input.value = formatToRupiah(input.value || 'Rp 0');
        }

        function totalBankTerisi() {
            let total = 0;
            $('#bank-payment-container .bank-amount').each(function() {
                total += unformatRupiah(this.value || 'Rp 0');
            });
            return total;
        }

        $('#bank-payment-container').on('input', '.bank-amount', function() {
            formatNominal(this);
            updateHutang();
        });

        $('#bank-payment-container').on('click', '.hapus-bank', function() {
            $(this).closest('.bank-row').remove();
            updateHutang();
        });

        $('#tambah-bank').on('click', function() {
            tambahBarisBank();
            updateHutang();
        });

        $('#uang-pas').on('click', function() {
            $('#bayar').val(formatToRupiah(String(totalPembelian())));
            updateHutang();
        });

        $('#isi-sisa').on('click', function() {
            const sisa = Math.max(totalPembelian() - totalBankTerisi(), 0);
            $('#bayar').val(formatToRupiah(String(sisa)));
            updateHutang();
        });

        $('#pb-method-tabs').on('click', '[data-metode]', function() {
            if (this.disabled) return;
            setMetode(this.getAttribute('data-metode'));
        });

        $('#pb-method-tabs').on('keydown', '[data-metode]', function(e) {
            const tabs = Array.from(document.querySelectorAll('#pb-method-tabs [data-metode]:not(:disabled)'));
            const index = tabs.indexOf(this);
            if (index < 0) return;
            let next = null;
            if (e.key === 'ArrowRight') next = tabs[(index + 1) % tabs.length];
            if (e.key === 'ArrowLeft') next = tabs[(index - 1 + tabs.length) % tabs.length];
            if (e.key === 'Home') next = tabs[0];
            if (e.key === 'End') next = tabs[tabs.length - 1];
            if (!next) return;
            e.preventDefault();
            next.focus();
            setMetode(next.getAttribute('data-metode'));
        });

        /**
         * Tempo: tanpa pembayaran, jatuh tempo wajib.
         * Lunas: tunai, transfer, atau tunai + transfer (beberapa rekening).
         */
        function aturPembayaran() {
            const jenis = $('#jenis_pembayaran').val() || '';
            const metode = $('#metode_bayar').val() || '';
            const lunas = jenis === 'lunas';
            const split = document.getElementById('pb-pay-split');
            const empty = document.getElementById('pb-pay-empty');

            // Required dilepas saat field disembunyikan supaya browser tidak
            // memblokir submit karena kontrol tidak terlihat.
            $('#jatuh-tempo-field').toggle(jenis === 'tempo');
            $('#jatuh_tempo').prop('required', jenis === 'tempo');
            // #metode_bayar diklip (bukan display:none), jadi required native
            // akan memblokir submit sebelum guard inline sempat tampil.
            $('.lunas-section').toggle(lunas);
            $('.pb-alloc').toggle(lunas);

            if (!lunas) {
                $('.tunai-section, .transfer-section').hide();
                if (split) split.hidden = true;
                if (empty) empty.hidden = true;
                kosongkanBank();
                $('#bayar').val('Rp 0').prop('readonly', true);
                $('#uang-pas, #isi-sisa').prop('hidden', true);
                syncTabMetode();
                updateHutang();
                return;
            }

            const pakaiTunai = metode === 'tunai' || metode === 'tunai_transfer';
            const pakaiBank = metode === 'transfer' || metode === 'tunai_transfer';

            $('.tunai-section').toggle(pakaiTunai);
            $('.transfer-section').toggle(pakaiBank);
            $('#bayar').prop('readonly', !pakaiTunai);
            $('#uang-pas').prop('hidden', metode !== 'tunai');
            $('#isi-sisa').prop('hidden', metode !== 'tunai_transfer');

            if (split) {
                split.hidden = !(pakaiTunai || pakaiBank);
                split.classList.toggle('is-tunai', pakaiTunai && !pakaiBank);
                split.classList.toggle('is-transfer', pakaiBank && !pakaiTunai);
            }
            if (empty) empty.hidden = pakaiTunai || pakaiBank;

            if (!pakaiBank) {
                kosongkanBank();
            } else if ($('#bank-payment-container .bank-row').length === 0) {
                tambahBarisBank();
            }

            if (metode === 'tunai') {
                $('#bayar').val(formatToRupiah(String(totalPembelian())));
            } else if (metode === 'transfer') {
                $('#bayar').val('Rp 0');
                sinkronPembayaranOtomatis();
            } else if (metode === 'tunai_transfer') {
                // Isi sisa awal; pengguna tetap bisa mengetik ulang.
                $('#bayar').val(formatToRupiah(String(Math.max(totalPembelian() - totalBankTerisi(), 0))));
            } else {
                kosongkanBank();
                $('#bayar').val('Rp 0');
            }

            syncTabMetode();
            updateHutang();
        }

        $('#jenis_pembayaran').on('change', aturPembayaran);
        $('#metode_bayar').on('change', aturPembayaran);

        // Belum ada jenis terpilih: sembunyikan semua section pembayaran
        // dan lepas required jatuh tempo.
        aturPembayaran();
    });
    </script>

    <script>
    let pembelianTersimpan = false;

    document.getElementById('form_pembelian').addEventListener('submit', function(e) {
        const tipe = document.getElementById('tipe_pihak').value;
        const pelanggan = document.getElementById('pelanggan').value.trim();

        if (tipe === 'pelanggan' && pelanggan === '') {
            e.preventDefault();
            alert('Pelanggan belum dipilih!');
            return false;
        }

        const jenisPembayaran = document.getElementById('jenis_pembayaran').value;
        if (jenisPembayaran === 'lunas') {
            const metode = document.getElementById('metode_bayar').value;
            if (!metode) {
                e.preventDefault();
                tampilkanErrorPembayaran(
                    'Pilih metode pembayaran Lunas.',
                    document.querySelector('#pb-method-tabs [data-metode]')
                );
                return false;
            }

            const total = totalPembelian();
            let dibayar = unformatRupiah(document.getElementById('bayar').value || 'Rp 0');
            document.querySelectorAll('.bank-amount').forEach(input => {
                dibayar += unformatRupiah(input.value || 'Rp 0');
            });

            // Baris dengan nominal tetapi tanpa rekening tidak boleh lolos ke
            // server; pesan inline menyebut field yang salah.
            const barisBank = Array.from(document.querySelectorAll('#bank-payment-container .bank-row'));
            for (const baris of barisBank) {
                const nominalEl = baris.querySelector('.bank-amount');
                const rekeningEl = baris.querySelector('.bank-select');
                const nominal = unformatRupiah((nominalEl || {}).value || 'Rp 0');
                if (nominal > 0 && rekeningEl && !rekeningEl.value) {
                    e.preventDefault();
                    tampilkanErrorPembayaran(
                        'Rekening bank wajib dipilih untuk nominal transfer.',
                        rekeningEl
                    );
                    return false;
                }
            }

            if (dibayar !== total) {
                e.preventDefault();
                const fokus = metode === 'transfer'
                    ? (document.querySelector('#bank-payment-container .bank-amount') || document.getElementById('bayar'))
                    : document.getElementById('bayar');
                tampilkanErrorPembayaran(
                    'Pembayaran Lunas harus tepat Rp ' + total.toLocaleString('id-ID') + '.',
                    fokus
                );
                return false;
            }
        }

        const adaProduk = document.querySelectorAll('#selected-produk-table tr:not(#produk-empty)').length > 0;
        if (!adaProduk) {
            e.preventDefault();
            alert('Pilih minimal satu produk sebelum menyimpan pembelian.');
            return false;
        }

        // Cegah double submit: submit kedua diabaikan dan tombol dikunci.
        if (pembelianTersimpan) {
            e.preventDefault();
            return false;
        }
        pembelianTersimpan = true;

        const tombol = this.querySelector('button[type="submit"]');
        if (tombol) {
            tombol.disabled = true;
            tombol.setAttribute('aria-busy', 'true');
        }
    });
    </script>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const kategori = document.getElementById('id_kategori');
        const namaBarangInput = document.getElementById('nama_barang');

        const typeInput = document.getElementById('type');
        const sizeInput = document.getElementById('size');
        const imeiInput = document.getElementById('imei');

        const typeWrapper = typeInput.parentElement;
        const sizeWrapper = sizeInput.parentElement;
        const imeiWrapper = imeiInput.parentElement;

        imeiWrapper.style.display = 'none';
        typeWrapper.style.display = 'none';
        sizeWrapper.style.display = 'none';

        // Harga PL & HPP di modal: tampilkan pemisah ribuan titik. Tanpa "Rp "
        // di dalam value karena server hanya membuang titik (Pembelian::insert_produk).
        document.querySelectorAll('#input-produk-modal .currency').forEach(function (el) {
            el.addEventListener('input', function () {
                const numeric = this.value.replace(/[^\d]/g, '');
                this.value = numeric ? Number(numeric).toLocaleString('id-ID') : '';
            });
        });

        function escapeHtml(value) {
            return String(value === null || value === undefined ? '' : value).replace(/[&<>"']/g, function (c) {
                return {
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;'
                }[c];
            });
        }

        /**
         * Feedback simpan produk memakai toastr yang sudah dipakai flash
         * message aplikasi, bukan alert() bawaan browser.
         */
        function tampilkanNotifikasi(tipe, judul, pesan) {
            if (typeof toastr === 'undefined') return;

            toastr[tipe](pesan, judul, {
                showMethod: 'slideDown',
                hideMethod: 'slideUp',
                progressBar: true,
                timeOut: 3400
            });
        }

        /**
         * Produk yang baru disimpan lewat AJAX langsung masuk daftar modal
         * Pilih Produk. Halaman tidak di-reload, jadi baris nota yang sudah
         * dipilih beserta qty, harga, diskon, dan PPN tetap utuh.
         */
        function tambahKartuProduk(data) {
            const list = document.getElementById('pb-produk-list');
            if (!list || !data) return;

            const id = String(data.id || '');
            if (id === '' || list.querySelector('.produk-checkbox[data-id="' + id + '"]')) return;

            const nama = escapeHtml(data.nama || '');
            const kode = escapeHtml(data.kode || '');
            const harga = parseInt(data.harga, 10) || 0;
            const hargaBeli = parseInt(data.harga_beli, 10) || 0;
            const kategori = escapeHtml(data.kategori || '');
            const imei = escapeHtml(data.imei || '');
            const internal = escapeHtml(data.internal || '');
            const warna = escapeHtml(data.warna || '');
            const search = escapeHtml([
                data.nama, data.kode, data.kategori, data.imei, data.internal, data.warna
            ].filter(Boolean).join(' ').toLowerCase());

            const metaItems = [
                kategori ? '<span class="pb-produk-card__meta-item"><iconify-icon icon="solar:tag-outline" width="13" height="13"></iconify-icon> ' + kategori + '</span>' : '',
                imei ? '<span class="pb-produk-card__meta-item"><iconify-icon icon="solar:smartphone-outline" width="13" height="13"></iconify-icon> ' + imei + '</span>' : '',
                internal ? '<span class="pb-produk-card__meta-item"><iconify-icon icon="solar:card-2-outline" width="13" height="13"></iconify-icon> ' + internal + '</span>' : '',
                warna ? '<span class="pb-produk-card__meta-item"><iconify-icon icon="solar:palette-outline" width="13" height="13"></iconify-icon> ' + warna + '</span>' : ''
            ].join('');

            const card = document.createElement('label');
            card.className = 'pb-produk-card';
            card.setAttribute('data-search', search);
            card.innerHTML = `
                <input type="checkbox" class="pb-produk-card__input produk-checkbox"
                    aria-label="Pilih ${nama}"
                    data-id="${escapeHtml(id)}" data-kode="${kode}" data-nama="${nama}"
                    data-harga="${harga}" data-harga_beli="${hargaBeli}"
                    data-kategori="${kategori}" data-input="${internal}" data-imei="${imei}">
                <span class="pb-produk-card__box">
                    <span class="pb-produk-card__tick" aria-hidden="true">
                        <iconify-icon icon="solar:check-read-bold" width="13" height="13"></iconify-icon>
                    </span>
                    <span class="pb-produk-card__main">
                        <span class="pb-produk-card__name">${nama}</span>
                        <span class="pb-produk-card__meta">
                            <span class="pb-produk-card__code">${kode}</span>
                            ${metaItems}
                        </span>
                    </span>
                    <span class="pb-produk-card__side">
                        <span class="pb-produk-card__price">Rp ${hargaBeli.toLocaleString('id-ID')}</span>
                        <span class="pb-produk-card__sub">HPP &middot; jual Rp ${harga.toLocaleString('id-ID')}</span>
                    </span>
                </span>
            `;

            list.insertBefore(card, list.firstChild);

            // Produk baru harus terlihat walau kolom pencarian masih berisi teks.
            const searchInput = document.getElementById('pb-produk-search');
            if (searchInput) searchInput.value = '';
            list.querySelectorAll('.pb-produk-card').forEach(function (item) {
                item.hidden = false;
            });
            const emptyState = document.getElementById('pb-produk-empty');
            if (emptyState) emptyState.hidden = true;
        }

        const formInputProduk = document.getElementById('formInputProduk');
        if (formInputProduk) {
            formInputProduk.addEventListener('submit', function(e) {
                e.preventDefault();

                const tombol = this.querySelector('button[type="submit"]');
                if (tombol) tombol.disabled = true;

                $.ajax({
                    url: this.action,
                    method: 'POST',
                    data: new FormData(this),
                    processData: false,
                    contentType: false,
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            tambahKartuProduk(response.data);
                            formInputProduk.reset();

                            const modalEl = document.getElementById('input-produk-modal');
                            const modal = modalEl ? bootstrap.Modal.getInstance(modalEl) : null;
                            if (modal) modal.hide();

                            tampilkanNotifikasi(
                                'success',
                                'Berhasil!',
                                'Produk baru berhasil disimpan. Buka Pilih Produk untuk memasukkannya ke nota.'
                            );
                        } else {
                            tampilkanNotifikasi(
                                'warning',
                                'Gagal!',
                                response.message || 'Gagal menyimpan produk.'
                            );
                        }
                    },
                    error: function(xhr) {
                        const pesan = xhr.responseJSON && xhr.responseJSON.message
                            ? xhr.responseJSON.message
                            : 'Terjadi kesalahan saat menyimpan produk.';
                        tampilkanNotifikasi('warning', 'Gagal!', pesan);
                    },
                    complete: function() {
                        if (tombol) tombol.disabled = false;
                    }
                });
            });
        }

        kategori.addEventListener('change', function() {
            if (this.value === 'Handphone') {
                namaBarangInput.parentElement.style.display = 'block';
                namaBarangInput.setAttribute('required', 'required');
                namaBarangInput.placeholder = 'Masukkan nama handphone';

                imeiWrapper.style.display = 'block';
                typeWrapper.style.display = 'block';
                sizeWrapper.style.display = 'block';
            } else {
                namaBarangInput.parentElement.style.display = 'block';
                namaBarangInput.setAttribute('required', 'required');
                namaBarangInput.placeholder = 'Masukkan nama barang';

                imeiWrapper.style.display = 'none';
                typeWrapper.style.display = 'none';
                sizeWrapper.style.display = 'none';

                typeInput.value = '';
                sizeInput.value = '';
                imeiInput.value = '';
            }
        });
    });
    </script>
</div>
