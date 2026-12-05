<?php

/**
 * Tema halaman arsip pengambilan service (/sudah_diambil).
 *
 * Semua warna, ukuran, dan komponen halaman ini tinggal di satu tempat.
 * Nilai warna memakai token template (var(--bs-*)) supaya ikut mode
 * terang/gelap dan tema warna aplikasi. Tidak ada palet baru, tidak ada
 * gradien; hijau hanya untuk garansi aktif, abu-abu untuk yang berakhir
 * atau tanpa garansi.
 */
?>

<style>
    /* ===== 1. Token ===== */
    .sudah-diambil {
        --sd-surface: var(--bs-card-bg, var(--bs-body-bg, #fff));
        --sd-rule: var(--bs-border-color, #e6ecf1);
        --sd-hair: rgba(var(--bs-body-color-rgb, 33, 37, 41), .09);
        --sd-muted: #5b6672;
        --sd-ink: #626d7b;
        --sd-accent: var(--bs-primary-text-emphasis, #005083);
        --sd-primary: #0077c4;
        --sd-primary-hover: #006fb6;
        --sd-primary-soft: rgba(var(--bs-primary-rgb, 0, 133, 219), .08);
        --sd-primary-line: rgba(var(--bs-primary-rgb, 0, 133, 219), .3);
        --sd-radius: .75rem;
    }

    html[data-bs-theme="dark"] .sudah-diambil {
        --sd-muted: #8fa0b8;
        --sd-ink: var(--bs-body-color, #cfd8e3);
    }

    .sudah-diambil {
        color: var(--sd-ink);
    }

    .sudah-diambil .text-muted {
        color: var(--sd-muted) !important;
    }

    .sudah-diambil .form-control,
    .sudah-diambil .form-select,
    .sudah-diambil .card,
    .sudah-diambil .breadcrumb-item,
    .sudah-diambil .breadcrumb-item.active {
        color: var(--sd-ink);
    }

    .sudah-diambil .breadcrumb-item > a,
    .sudah-diambil .breadcrumb-item.active {
        color: var(--sd-muted);
    }

    .sudah-diambil .form-control::placeholder {
        color: var(--sd-muted);
        opacity: 1;
    }

    .sudah-diambil ::selection {
        background: rgba(var(--bs-primary-rgb, 0, 133, 219), .22);
    }

    .sudah-diambil :focus-visible {
        outline: 2px solid var(--sd-accent);
        outline-offset: 2px;
    }

    .sudah-diambil iconify-icon {
        flex: 0 0 auto;
        vertical-align: -.12em;
    }

    /* ===== 2. Header halaman ===== */
    .sudah-diambil .sd-head .card-body {
        padding: 1.1rem 1.25rem;
    }

    .sudah-diambil .sd-head h4 {
        font-size: 1.25rem;
        letter-spacing: -.015em;
    }

    .sudah-diambil .sd-head p {
        font-size: .8125rem;
        max-width: 70ch;
    }

    .sudah-diambil .sd-archive-chip {
        display: inline-flex;
        align-items: center;
        gap: .4rem;
        padding: .3rem .65rem;
        border: 1px solid var(--sd-rule);
        border-radius: 999px;
        background: rgba(var(--bs-body-color-rgb, 33, 37, 41), .03);
        color: var(--sd-muted);
        font-size: .75rem;
        font-weight: 600;
        line-height: 1.3;
    }

    .sudah-diambil .sd-archive-chip iconify-icon {
        color: var(--sd-accent);
    }

    /* ===== 3. Baris perintah / filter ===== */
    .sudah-diambil .sd-command .card-body {
        padding: 1rem 1.25rem 1.05rem;
    }

    .sudah-diambil .sd-command__row {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        gap: .85rem 1rem;
    }

    .sudah-diambil .sd-field {
        display: flex;
        flex-direction: column;
        gap: .3rem;
        min-width: 0;
    }

    .sudah-diambil .sd-field--range {
        flex: 2 1 23rem;
    }

    .sudah-diambil .sd-field--search {
        flex: 1.4 1 14rem;
    }

    .sudah-diambil .sd-field--unit {
        flex: 0 1 10rem;
    }

    .sudah-diambil .sd-field--page {
        flex: 0 1 5.5rem;
    }

    .sudah-diambil .sd-field--actions {
        flex: 0 0 auto;
        margin-left: auto;
    }

    .sudah-diambil .sd-label {
        display: flex;
        align-items: center;
        gap: .35rem;
        margin: 0;
        font-size: .75rem;
        font-weight: 600;
        color: var(--sd-muted);
        line-height: 1.2;
    }

    .sudah-diambil .sd-label iconify-icon {
        color: var(--sd-muted);
    }

    .sudah-diambil .sd-range {
        display: flex;
        align-items: center;
        gap: .45rem;
    }

    .sudah-diambil .sd-range .form-control {
        flex: 1 1 0;
        min-width: 0;
        font-size: .8125rem;
        font-variant-numeric: tabular-nums;
    }

    .sudah-diambil .sd-range__sep {
        color: var(--sd-muted);
        font-size: .75rem;
        line-height: 1;
    }

    .sudah-diambil .sd-range__readout {
        margin: .1rem 0 0;
        color: var(--sd-muted);
        font-size: .6875rem;
        line-height: 1.4;
        font-variant-numeric: tabular-nums;
    }

    .sudah-diambil .sd-presets {
        display: flex;
        flex-wrap: wrap;
        gap: .3rem;
        margin-top: .1rem;
    }

    .sudah-diambil .sd-preset {
        padding: .18rem .55rem;
        border: 1px solid var(--sd-rule);
        border-radius: 999px;
        background: transparent;
        color: var(--sd-muted);
        font-size: .6875rem;
        font-weight: 600;
        line-height: 1.4;
        transition: color .15s ease, border-color .15s ease, background-color .15s ease;
    }

    .sudah-diambil .sd-preset:hover {
        color: var(--sd-ink);
        border-color: var(--sd-primary-line);
        background: var(--sd-primary-soft);
    }

    .sudah-diambil .sd-preset[aria-pressed="true"] {
        color: var(--sd-accent);
        border-color: var(--sd-primary-line);
        background: var(--sd-primary-soft);
    }

    .sudah-diambil .sd-search {
        position: relative;
    }

    .sudah-diambil .sd-search iconify-icon {
        position: absolute;
        top: 50%;
        left: .75rem;
        transform: translateY(-50%);
        color: var(--sd-muted);
        pointer-events: none;
    }

    .sudah-diambil .sd-search .form-control {
        padding-left: 2.15rem;
        font-size: .8125rem;
    }

    .sudah-diambil .sd-command .form-control,
    .sudah-diambil .sd-command .form-select {
        min-height: 2.35rem;
        border-color: var(--sd-rule);
        color: var(--sd-ink);
    }

    .sudah-diambil .sd-command .form-control:focus,
    .sudah-diambil .sd-command .form-select:focus {
        border-color: var(--sd-primary-line);
        box-shadow: 0 0 0 .2rem var(--sd-primary-soft);
    }

    .sudah-diambil .sd-field--actions {
        display: flex;
        flex-direction: row;
        align-items: center;
        gap: .5rem;
    }

    .sudah-diambil .sd-field--actions .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .35rem;
        padding: .42rem .75rem;
        font-size: .8125rem;
        font-weight: 600;
        white-space: nowrap;
    }

    .sudah-diambil .sd-field--actions .btn-outline-primary {
        color: var(--sd-primary);
        border-color: var(--sd-primary);
    }

    .sudah-diambil .sd-field--actions .btn-outline-primary:hover,
    .sudah-diambil .sd-field--actions .btn-outline-primary:focus {
        color: #fff;
        background: var(--sd-primary-hover);
        border-color: var(--sd-primary-hover);
    }

    .sudah-diambil #exportForm {
        display: flex;
        flex: 1 1 auto;
    }

    .sudah-diambil #exportForm .btn {
        width: 100%;
    }

    .sudah-diambil .sd-hint {
        display: flex;
        align-items: flex-start;
        gap: .4rem;
        margin: .7rem 0 0;
        color: var(--sd-muted);
        font-size: .75rem;
        line-height: 1.45;
    }

    .sudah-diambil .sd-hint iconify-icon {
        margin-top: .1rem;
        color: var(--sd-accent);
    }

    /* ===== 4. Kartu ledger ===== */
    .sudah-diambil .sd-ledger .card-header {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: .75rem;
        padding: 1rem 1.25rem;
        background: transparent;
    }

    .sudah-diambil .sd-ledger h5 {
        font-size: 1rem;
        letter-spacing: -.01em;
    }

    .sudah-diambil .sd-period {
        font-size: .75rem;
        color: var(--sd-muted);
        font-variant-numeric: tabular-nums;
    }

    .sudah-diambil .sd-count {
        display: inline-flex;
        align-items: baseline;
        gap: .35rem;
        padding: .25rem .65rem;
        border: 1px solid var(--sd-rule);
        border-radius: 999px;
        color: var(--sd-muted);
        font-size: .75rem;
        white-space: nowrap;
    }

    .sudah-diambil .sd-count strong {
        color: var(--sd-ink);
        font-size: .9375rem;
        font-weight: 650;
        font-variant-numeric: tabular-nums;
    }

    .sudah-diambil .sd-table-wrap {
        overflow-x: auto;
        scrollbar-width: thin;
        scrollbar-color: rgba(var(--bs-body-color-rgb, 33, 37, 41), .3) transparent;
    }

    .sudah-diambil .sd-table-wrap::-webkit-scrollbar {
        width: 10px;
        height: 10px;
    }

    .sudah-diambil .sd-table-wrap::-webkit-scrollbar-thumb {
        border: 3px solid transparent;
        border-radius: 999px;
        background: rgba(var(--bs-body-color-rgb, 33, 37, 41), .28);
        background-clip: content-box;
    }

    .sudah-diambil .sd-table {
        --bs-table-bg: transparent;
        --bs-table-hover-bg: transparent;
        width: 100%;
        margin: 0;
        font-size: .8125rem;
        color: var(--sd-ink);
    }

    .sudah-diambil .sd-table thead th {
        padding: .65rem 1rem;
        border-bottom: 1px solid var(--sd-rule);
        background: rgba(var(--bs-body-color-rgb, 33, 37, 41), .03);
        color: var(--sd-muted);
        font-size: .6875rem;
        font-weight: 600;
        letter-spacing: .04em;
        text-transform: uppercase;
        white-space: nowrap;
    }

    .sudah-diambil .sd-table tbody td {
        padding: .85rem 1rem;
        border-bottom: 1px solid var(--sd-hair);
        vertical-align: middle;
    }

    .sudah-diambil .sd-table tbody tr:last-child td {
        border-bottom: 0;
    }

    .sudah-diambil .sd-table tbody tr:hover td {
        background: rgba(var(--bs-body-color-rgb, 33, 37, 41), .025);
    }

    /* Sisakan ruang dari tombol pengaturan tema yang melayang di kanan. */
    .sudah-diambil .sd-table th:last-child,
    .sudah-diambil .sd-table td:last-child {
        padding-right: 3.5rem;
    }

    .sudah-diambil .sd-id {
        color: var(--sd-ink);
        font-weight: 650;
        letter-spacing: -.01em;
        font-variant-numeric: tabular-nums;
    }

    /* Pelanggan + WhatsApp */
    .sudah-diambil .sd-customer {
        display: flex;
        align-items: center;
        gap: .55rem;
        min-width: 0;
    }

    .sudah-diambil .sd-customer__text {
        min-width: 0;
    }

    .sudah-diambil .sd-customer__name {
        display: block;
        max-width: 16rem;
        overflow: hidden;
        color: var(--sd-ink);
        font-weight: 600;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .sudah-diambil .sd-customer__phone {
        display: block;
        color: var(--sd-muted);
        font-size: .75rem;
        font-variant-numeric: tabular-nums;
    }

    .sudah-diambil .sd-wa {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 2rem;
        height: 2rem;
        border: 1px solid var(--sd-rule);
        border-radius: .5rem;
        background: transparent;
        color: var(--sd-muted);
        transition: color .15s ease, border-color .15s ease, background-color .15s ease;
    }

    .sudah-diambil .sd-wa:hover,
    .sudah-diambil .sd-wa:focus {
        color: var(--bs-success-text-emphasis);
        border-color: var(--bs-success-border-subtle);
        background: var(--bs-success-bg-subtle);
    }

    .sudah-diambil .sd-unit {
        display: inline-block;
        max-width: 10rem;
        padding: .2rem .5rem;
        overflow: hidden;
        border-radius: .4rem;
        background: rgba(var(--bs-body-color-rgb, 33, 37, 41), .055);
        color: var(--sd-ink);
        font-size: .75rem;
        font-weight: 600;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    /* Rail serah-terima: masuk -> diambil + durasi */
    .sudah-diambil .sd-timeline {
        display: grid;
        grid-template-columns: .65rem minmax(0, 1fr);
        align-items: center;
        gap: .2rem .55rem;
        min-width: 0;
    }

    .sudah-diambil .sd-timeline__rail {
        position: relative;
        align-self: stretch;
        min-height: 2.1rem;
    }

    .sudah-diambil .sd-timeline__rail::before {
        content: "";
        position: absolute;
        top: .35rem;
        bottom: .35rem;
        left: 50%;
        width: 1px;
        background: var(--sd-rule);
        transform: translateX(-50%);
    }

    .sudah-diambil .sd-timeline__dot {
        position: absolute;
        left: 50%;
        width: .45rem;
        height: .45rem;
        border: 1.5px solid var(--sd-muted);
        border-radius: 50%;
        background: var(--sd-surface);
        transform: translateX(-50%);
    }

    .sudah-diambil .sd-timeline__dot--in {
        top: .3rem;
    }

    .sudah-diambil .sd-timeline__dot--out {
        bottom: .3rem;
        border-color: var(--bs-success);
        background: var(--bs-success);
    }

    .sudah-diambil .sd-timeline__items {
        display: flex;
        flex-direction: column;
        gap: .2rem;
        min-width: 0;
    }

    .sudah-diambil .sd-timeline__item {
        display: flex;
        align-items: baseline;
        gap: .4rem;
        font-size: .75rem;
        white-space: nowrap;
    }

    .sudah-diambil .sd-timeline__label {
        flex: 0 0 auto;
        width: 3.5rem;
        color: var(--sd-muted);
    }

    .sudah-diambil .sd-timeline__value {
        color: var(--sd-ink);
        font-weight: 600;
        font-variant-numeric: tabular-nums;
    }

    .sudah-diambil .sd-duration {
        grid-column: 2;
        justify-self: start;
        margin-top: .1rem;
        padding: .2rem .45rem;
        border: 1px solid var(--sd-hair);
        border-radius: 999px;
        background: rgba(var(--bs-body-color-rgb, 33, 37, 41), .035);
        color: var(--sd-muted);
        font-size: .6875rem;
        font-weight: 650;
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
    }

    /* Garansi */
    .sudah-diambil .sd-warranty {
        display: inline-flex;
        align-items: center;
        gap: .45rem;
        max-width: 100%;
        padding: .3rem .55rem;
        border: 1px solid transparent;
        border-radius: .5rem;
        line-height: 1.2;
    }

    .sudah-diambil .sd-warranty__text {
        display: flex;
        flex-direction: column;
        min-width: 0;
    }

    .sudah-diambil .sd-warranty__title {
        font-size: .75rem;
        font-weight: 650;
    }

    .sudah-diambil .sd-warranty__detail {
        font-size: .6875rem;
        color: inherit;
        opacity: .85;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }

    .sudah-diambil .sd-warranty.is-active {
        border-color: var(--bs-success-border-subtle);
        background: var(--bs-success-bg-subtle);
        color: var(--bs-success-text-emphasis);
    }

    .sudah-diambil .sd-warranty.is-expired {
        border-color: var(--sd-rule);
        background: rgba(var(--bs-body-color-rgb, 33, 37, 41), .04);
        color: var(--sd-muted);
    }

    .sudah-diambil .sd-warranty.is-none {
        border-color: var(--sd-hair);
        background: transparent;
        color: var(--sd-muted);
    }

    /* Aksi baris */
    .sudah-diambil .sd-row-actions {
        display: flex;
        justify-content: flex-end;
        gap: .35rem;
    }

    .sudah-diambil .sd-row-actions .form-kembalikan-service {
        flex: 0 0 auto;
    }

    .sudah-diambil .sd-row-actions .form-kembalikan-service .btn {
        font-size: .75rem;
        font-weight: 600;
        white-space: nowrap;
    }

    .sudah-diambil .sd-action {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .35rem;
        padding: .32rem .55rem;
        border: 1px solid var(--sd-rule);
        border-radius: .45rem;
        background: transparent;
        color: var(--sd-ink);
        font-size: .75rem;
        font-weight: 600;
        text-decoration: none;
        white-space: nowrap;
        transition: color .15s ease, border-color .15s ease, background-color .15s ease;
    }

    .sudah-diambil .sd-action:hover,
    .sudah-diambil .sd-action:focus {
        color: var(--sd-accent);
        border-color: var(--sd-primary-line);
        background: var(--sd-primary-soft);
    }

    /* ===== 5. Footer DataTables ===== */
    .sudah-diambil .sd-ledger .dataTables_wrapper {
        position: relative;
    }

    .sudah-diambil .sd-foot {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: .5rem .75rem;
        padding: .7rem 1rem;
        border-top: 1px solid var(--sd-rule);
    }

    .sudah-diambil .dataTables_info {
        padding: 0;
        color: var(--sd-muted);
        font-size: .75rem;
        font-variant-numeric: tabular-nums;
        white-space: normal;
    }

    .sudah-diambil .dataTables_paginate {
        padding: 0;
        display: flex;
        align-items: center;
        gap: .15rem;
    }

    .sudah-diambil .dataTables_paginate > span {
        display: inline-flex;
        align-items: center;
        gap: .15rem;
    }

    .sudah-diambil .dataTables_paginate .paginate_button {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 1.7rem;
        padding: .28rem .5rem;
        border: 0;
        border-radius: .4rem;
        background: transparent;
        color: var(--sd-muted);
        font-size: .75rem;
        font-weight: 600;
        line-height: 1.4;
        text-decoration: none;
        cursor: pointer;
    }

    .sudah-diambil .dataTables_paginate .paginate_button:hover {
        background: var(--sd-primary-soft);
        color: var(--sd-accent);
    }

    .sudah-diambil .dataTables_paginate .paginate_button.current {
        background: var(--sd-primary);
        color: #fff;
    }

    .sudah-diambil .dataTables_paginate .paginate_button.disabled {
        opacity: .45;
        cursor: default;
    }

    .sudah-diambil .dataTables_paginate .ellipsis {
        padding: 0 .1rem;
        color: var(--sd-muted);
        font-size: .75rem;
    }

    .sudah-diambil .dataTables_processing {
        position: absolute;
        top: 50%;
        left: 50%;
        z-index: 3;
        display: flex;
        align-items: center;
        gap: .5rem;
        padding: .55rem .9rem;
        border: 1px solid var(--sd-rule);
        border-radius: .6rem;
        background: var(--sd-surface);
        box-shadow: 0 2px 6px rgba(37, 83, 185, .1);
        color: var(--sd-muted);
        font-size: .75rem;
        transform: translate(-50%, -50%);
    }

    /* Empty state dari DataTables */
    .sudah-diambil .sd-table td.dataTables_empty {
        padding: 2.5rem 1rem;
        border-bottom: 0;
        text-align: center;
    }

    .sudah-diambil .sd-empty {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: .35rem;
        max-width: 30rem;
        margin: 0 auto;
    }

    .sudah-diambil .sd-empty__icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 2.75rem;
        height: 2.75rem;
        margin-bottom: .35rem;
        border: 1px solid var(--sd-rule);
        border-radius: 50%;
        background: rgba(var(--bs-body-color-rgb, 33, 37, 41), .035);
        color: var(--sd-muted);
    }

    .sudah-diambil .sd-empty__title {
        margin: 0;
        color: var(--sd-ink);
        font-size: .875rem;
        font-weight: 650;
    }

    .sudah-diambil .sd-empty__text {
        margin: 0;
        color: var(--sd-muted);
        font-size: .75rem;
    }

    .sudah-diambil .sd-empty .btn {
        margin-top: .45rem;
        font-size: .75rem;
    }

    /* ===== 6. Responsif ===== */
    @media (max-width: 1199.98px) {
        .sudah-diambil .sd-action span {
            display: none;
        }

        .sudah-diambil .sd-action {
            width: 2rem;
            padding: .35rem;
        }
    }

    /* Admin Root membawa aksi tambahan, jadi label cetak dikompresi lebih awal. */
    @media (max-width: 1599.98px) {
        .sudah-diambil .sd-ledger--return .sd-action span {
            display: none;
        }

        .sudah-diambil .sd-ledger--return .sd-action {
            width: 2rem;
            padding: .35rem;
        }
    }

    @media (max-width: 1199.98px) {
        .sudah-diambil .sd-ledger--return .form-kembalikan-service .btn span {
            display: none;
        }

        .sudah-diambil .sd-ledger--return .form-kembalikan-service .btn {
            width: 2rem;
            padding: .35rem;
            justify-content: center;
        }
    }

    @media (max-width: 991.98px) {
        .sudah-diambil .sd-table thead th,
        .sudah-diambil .sd-table tbody td {
            padding-right: .65rem;
            padding-left: .65rem;
        }

        .sudah-diambil .sd-customer__name {
            max-width: 11rem;
        }
    }

    @media (max-width: 1039.98px) {
        .sudah-diambil .sd-head .card-body,
        .sudah-diambil .sd-command .card-body {
            padding: .9rem 1rem;
        }

        .sudah-diambil .sd-ledger .card-header {
            padding-right: 4rem;
        }

        .sudah-diambil .sd-table th:last-child,
        .sudah-diambil .sd-table td:last-child {
            padding-right: 0;
        }

        .sudah-diambil .sd-table-wrap {
            overflow: visible;
        }

        .sudah-diambil .sd-table,
        .sudah-diambil .sd-table tbody,
        .sudah-diambil .sd-table tr,
        .sudah-diambil .sd-table td {
            display: block;
            width: 100%;
        }

        .sudah-diambil .sd-table {
            max-width: 48rem;
            margin-right: auto;
            margin-left: auto;
        }

        .sudah-diambil .sd-warranty,
        .sudah-diambil .sd-unit {
            justify-self: start;
        }

        .sudah-diambil .sd-table thead {
            display: none;
        }

        .sudah-diambil .sd-table tbody tr {
            margin: 0 0 .75rem;
            padding: .85rem 1rem;
            border: 1px solid var(--sd-rule);
            border-radius: var(--sd-radius);
            background: var(--sd-surface);
        }

        .sudah-diambil .sd-table tbody tr:last-child {
            margin-bottom: 0;
        }

        .sudah-diambil .sd-table tbody td {
            display: grid;
            grid-template-columns: 6.25rem minmax(0, 1fr);
            align-items: start;
            gap: .75rem;
            padding: .3rem 0;
            border: 0;
            text-align: left;
        }

        .sudah-diambil .sd-table tbody td::before {
            content: attr(data-label);
            color: var(--sd-muted);
            font-size: .6875rem;
            font-weight: 600;
            letter-spacing: .04em;
            text-transform: uppercase;
        }

        .sudah-diambil .sd-table tbody td[data-label="No. Service"] {
            display: block;
            margin-bottom: .45rem;
            padding: 0 0 .5rem;
            border-bottom: 1px solid var(--sd-hair);
        }

        .sudah-diambil .sd-table tbody td[data-label="No. Service"]::before,
        .sudah-diambil .sd-table tbody td[data-label="Aksi"]::before {
            display: none;
        }

        .sudah-diambil .sd-table tbody td[data-label="No. Service"] .sd-id {
            font-size: 1rem;
        }

        .sudah-diambil .sd-table tbody td[data-label="Aksi"] {
            display: block;
            padding-top: .6rem;
        }

        .sudah-diambil .sd-table tbody tr:hover td {
            background: transparent;
        }

        .sudah-diambil .sd-customer__name {
            max-width: 100%;
        }

        .sudah-diambil .sd-timeline {
            grid-template-columns: .65rem minmax(0, 1fr);
        }

        .sudah-diambil .sd-duration {
            grid-column: 1 / -1;
            justify-self: start;
            margin-left: 1.2rem;
        }

        .sudah-diambil .sd-row-actions {
            justify-content: stretch;
            gap: .5rem;
        }

        .sudah-diambil .sd-row-actions .sd-action {
            flex: 1 1 0;
            width: auto;
            padding: .42rem .55rem;
        }

        .sudah-diambil .sd-row-actions .form-kembalikan-service {
            flex: 1 1 0;
        }

        .sudah-diambil .sd-row-actions .form-kembalikan-service .btn {
            width: 100%;
        }

        .sudah-diambil .sd-action span {
            display: inline;
        }

        .sudah-diambil .sd-ledger--return .sd-action span {
            display: inline;
        }

        .sudah-diambil .sd-ledger--return .sd-row-actions .sd-action {
            width: auto;
            padding: .42rem .55rem;
        }

        .sudah-diambil .sd-ledger--return .form-kembalikan-service .btn span {
            display: inline;
        }

        .sudah-diambil .sd-ledger--return .form-kembalikan-service .btn {
            width: 100%;
            justify-content: center;
        }

        .sudah-diambil .sd-unit {
            max-width: 100%;
        }

        .sudah-diambil .sd-table td.dataTables_empty {
            display: block;
            padding: 2rem 1rem;
        }

        .sudah-diambil .sd-table td.dataTables_empty::before {
            display: none;
        }

        .sudah-diambil .sd-foot {
            flex-direction: column;
            align-items: stretch;
            padding: .75rem 1rem;
        }

        .sudah-diambil .dataTables_paginate {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
        }
    }

    @media (min-width: 768px) and (max-width: 1039.98px) {
        .sudah-diambil .sd-table {
            max-width: 48rem;
            width: calc(100% - 7.5rem);
        }

        .sudah-diambil .sd-row-actions {
            justify-content: flex-start;
        }

        .sudah-diambil .sd-row-actions .sd-action {
            flex: 0 0 auto;
            min-width: 9rem;
        }
    }

    @media (max-width: 767.98px) {
        .sudah-diambil .sd-field--range,
        .sudah-diambil .sd-field--search,
        .sudah-diambil .sd-field--unit,
        .sudah-diambil .sd-field--page {
            flex: 1 1 100%;
        }

        .sudah-diambil .sd-field--actions {
            flex: 1 1 100%;
            margin-left: 0;
        }

        .sudah-diambil .sd-field--actions .btn {
            flex: 1 1 0;
        }
    }

    @media (max-width: 479.98px) {
        .sudah-diambil .sd-range {
            flex-wrap: wrap;
        }

        .sudah-diambil .sd-range .form-control {
            flex: 1 1 100%;
        }

        .sudah-diambil .sd-range__sep {
            display: none;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .sudah-diambil *,
        .sudah-diambil *::before,
        .sudah-diambil *::after {
            transition-duration: .01ms !important;
            animation-duration: .01ms !important;
            animation-iteration-count: 1 !important;
        }
    }
</style>
