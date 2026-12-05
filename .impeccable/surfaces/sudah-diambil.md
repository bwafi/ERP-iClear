---
version: 1
slug: "sudah-diambil"
primary_target: "sudah_diambil"
related_targets: ["app/Views/riwayat/sudah_diambil.php","app/Controllers/Riwayat_Service.php","app/Models/ModelService.php"]
---

# Surface brief — Service Sudah Diambil (/sudah_diambil)

## Scope & mode

- Scope: `/sudah_diambil` (route -> `Riwayat_Service::service_sudah_diambil`, view `app/Views/riwayat/sudah_diambil.php`, server-side DataTables endpoint `sudah_diambil/ajax`, export `sudah_diambil/export`).
- Visitor mode: Operate — service-counter archive of completed handovers.
- Audience: frontliner/CS and supervisor at the service counter; Indonesian UI, light/dark Modernize admin shell.
- Job: confirm a unit was already handed over, find it by pickup date/number/customer, reprint the A4 or thermal receipt, contact the customer, and read whether warranty is still active.
- Proof/content: real `service` rows with `status_service = 4` (`no_service`, `created_at`, `tanggal_selesai`, `pelanggan.nama`, `no_hp`, `unit.NAMA_UNIT`, `garansi_hari`); existing print routes and WhatsApp action.
- Constraints: this surface is read-only (no status mutation); preserve print URLs (`cetak/invoice_service/{id}`, `?mode=thermal`), the WhatsApp message behavior, server-side paging/search, and unit scoping that matches `/riwayat_service` (HO can pick, non-HO locked to the session unit). No new palette, fonts, or global components.

## Direction contract

THESIS: The archive is a handover ledger, not another service queue: every row reads as one completed handover — when the unit came in, when it left, how long the repair took, and whether its warranty still stands — so the counter can answer "diambil kapan / garansinya masih?" without opening another page. Refuses the incumbent nine-column table with two date columns, a growing "lama waktu", and three equal-weight action buttons.

OWN-WORLD: Committed Bootstrap Modernize admin shell, restrained palette: primary blue for controls and focus, success green only for active warranty, neutral hairlines for expired/none, danger reserved for nothing on this read-only page. Twelve-pixel radius, quiet card elevation, Solar icons, tabular numerals, light/dark from existing tokens. No new fonts, no gradients, no colored left borders.

STORY: The CS lands, sees the archive boundary ("Arsip · hanya baca"), narrows by pickup date and search, scans a row: No Service, customer + WhatsApp, unit, a two-stop handover rail with the repair duration, warranty state, then reprints the receipt in one click. The page states plainly that filtering uses the pickup date.

FIRST VIEWPORT: Header card (title "Service Sudah Diambil", one-line purpose, breadcrumb, read-only chip). Below, one command card: pickup-date range with quick presets (Hari ini / 7 hari / 30 hari / Bulan ini), search, unit, rows-per-page, Reset, Export. Below, the ledger card: header "Daftar service diambil" with the active period and a live count; a six-column table whose rows are the handover units. Primary scan targets are No Service and the warranty badge; primary action is "Struk".

FORM: Surface concept — handover ledger/docket inside the established world; narrow redesign of an existing surface, so the composition is derived directly and built code-led with no seed and no comp. The signature moment is the two-stop handover rail: masuk → diambil with a duration chip, replacing the two date columns and the misleading "Lama Waktu".

FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance.

## Unresolved decisions

- None blocking. The design keeps the existing WhatsApp copy and both receipt modes; only the filter semantics (pickup date), duration meaning, export scope, and unit scoping are corrected to match what the page claims to show.

## Realignment — 2026-12-05

User asked the archive to look like `/riwayat_service` and `/proses_service`. Direction changed: this surface now **inherits the shared `Views/riwayat/_service_theme.php` world** (`.ps-page`, `.ps-head`, `.ps-panel`, `.ps-filter`, `.ps-table`, `.ps-status`, `.ps-actions`, `.ps-dt-foot`) and drops the standalone `.sd-*` theme. The earlier thesis (handover ledger) survives as content structure, but no new visual system: the service module's established world wins. Behavior from the first pass stays — pickup-date filter, repair duration, warranty states, scoped export, and the CSRF-guarded Admin Root return action. Form: direct extension of an established surface, code-led, no seed. The standalone `app/Views/riwayat/_sudah_diambil_theme.php` (`.sd-*`) was removed and `DESIGN.md` now records only the shared `.ps-*` rules for this page.

## Verdict — 2026-12-04

**Status: shipped · direction honored (code-led handover ledger).**

Review was performed by the harness's fresh `reviewer` subagent as the declared substitute for the unavailable `impeccable-finish-reviewer`; the review ran on a separate context with the direction contract and nine captures. Final verdict: **ship** — F1 (duration chip collision), F3 (non-HO unit scope fails open), and F4 (icon-only print actions) resolved; F2 (native date-control locale) accepted as mitigated by the live Indonesian `d MMM yyyy` readout directly beneath the inputs; F5 tests automated for the model/controller contract, with warranty-state and geometry checks manual.

**Defects found and fixed during verification:**
1. The duration chip was painted over both handover dates on desktop/tablet. Fix: two-column rail with the chip on its own row beneath the dates; Playwright bounding-box check on all 10 rows at 1440/1280/1040 now returns zero intersection and no hidden table scroll.
2. A non-HO user with `ID_UNIT <= 0` fell through the model's empty-filter guard and could see every unit. Fix: `-1` sentinel in the AJAX and export branches, matching the existing DP pattern; zero rows in both paths.
3. Struk and Thermal were two near-identical printer glyphs at the icon-only breakpoint. Fix: Struk uses `solar:document-text-bold`, Thermal keeps `solar:printer-minimalistic-bold`.
4. The card layout was over-wide at 768–1024 and the floating theme control touched the card edge. Fix: centered card list, capped at `48rem` and narrowed by the floating control's width; unit/warranty chips shrink-wrap and actions stay left-aligned on tablet.

**Verification evidence:** `php -l` clean on all changed PHP; Impeccable detector `[]`; `tests/ServiceSudahDiambilArsipTest.php` OK 7 tests / 18 assertions; `tests/ServicePengambilanDpTest.php` OK 10 / 41; `app/Scripts/service_unit_nama_smoke.php` all PASS. Playwright checks: 741 default rows, pickup-date presets/search/reset, designed empty state, unit 1 = 123 rows, forged unit ignored for non-HO, export XLSX 741 rows with the correct headers, print/thermal hrefs, no page-level overflow at 390/768/1024/1040/1280/1440, light/dark captures.

**Provenance — shipping rasters** (captured 2026-12-04, Chromium headless, full-page):
- `.impeccable/review/sudah-diambil-desktop.png` — 1440 light.
- `.impeccable/review/sudah-diambil-mobile.png` — 390 light.
- `.impeccable/review/sudah-diambil-dark.png` — 1440 dark.
- `.impeccable/review/sudah-diambil-empty.png` — 1440 light, empty range.
- `.impeccable/review/sudah-diambil-1280.png`, `-1040.png`, `-1024.png`, `-768.png` — responsive checks.

## Port ke main — 2026-12-05

- Dipindah ke `main` sebagai perubahan terpisah (issue #271). Commit `feat(nota-service)` di branch asal dan direktori `backups/` sengaja tidak ikut.
- Disesuaikan dengan `main` yang lebih baru: fitur **Kembalikan ke Proses** (Admin Root, form CSRF, konfirmasi alasan) tetap ada di tiap baris, dan scope unit memakai aturan Service `main` — HO `0/1/34/42`, SPV `40` lewat `spv_units`, role lain terkunci ke unit sesi dengan sentinel `-1` bila kosong.
- Daftar unit untuk filter role lintas unit dibatasi ke unit operasional (`is_operational = 1`); filter SPV memakai `ServiceUnitScopeService::spvUnits()` / `resolveSpvFilter()`.

## Verdict — 2026-12-05 (realignment, issue #272)

**Status: shipped · shared service theme honored.**

Finish review compared the render against `/riwayat_service` and `/proses_service` goldens: identical header/panel/filter/table/footer grammar, `.ps-*` classes throughout, standalone `.sd-*` theme deleted, `DESIGN.md` reduced to a short shared-theme note. Verdict **ship**, no material findings. Content differences (`Diambil`, `Lama`, `Garansi` instead of `Keterangan`/status columns) are correct for a read-only archive.

Residual risks resolved in code/browser: the floating theme gear does not intercept any Admin Root return button center at 1440 (`elementFromPoint` hits the button on all visible rows); expired-warranty tooltip now formats the date correctly (`ps-status--warn` renders `Garansi berakhir` / `Berakhir 23 Nov 2026`); `ORDER BY lama_service_days` returns durations descending (`28, 22, 20, 19, 14`). Verification: `php -l`, detector `[]`, `git diff --check`, PHPUnit 8/20 + 2/6 + 11/38 + 13/55, Playwright no overflow at 390–1440. Rasters recaptured after the fix.

## Perbaikan kolom Lama — 2026-12-05 (issue #273)

`Sama hari` dihapus. Kolom Lama sekarang dihitung dari selisih penuh `created_at` → `tanggal_selesai` dan menampilkan satuan terkecil yang bermakna — menit untuk <1 jam, jam untuk <24 jam, hari untuk ≥24 jam — dengan rincian rentang waktu di baris kedua (`21:18 → 22:11`, atau `2 jam · 29 Nov 17:16 → 30 Nov 19:54`). Sorting server-side tetap memakai `lama_service_days` (hari); tidak ada perubahan query atau export.

## Perapian jarak Lama / Garansi / Aksi — 2026-12-05 (issue #274)

Kolom Lama melebar mengikuti baris waktu, sehingga jarak ke Garansi (≈195px) jauh lebih besar daripada jarak Garansi ke Aksi (≈48px). Perbaikan: pada desktop ≥1200px, header dan sel Lama/Garansi dirata kanan dan padding samping ketiga kolom dirapikan (10px, dengan 24px di ujung kanan). Keduanya kini menjadi satu cluster dengan gutter ≈35px yang konsisten. Aturan discoped ke `#sdTable`, jadi `/riwayat_service` (`#rsTable`) dan `/proses_service` (`#psTable`) tidak berubah; di bawah 1200px kartu mobile tetap seperti semula.
