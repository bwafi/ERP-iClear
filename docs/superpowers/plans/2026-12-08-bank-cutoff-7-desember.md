# Bank Cut-off 7 Desember 2026 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Geser baseline rekening bank ke 7 Desember 2026 dan batas bawah movement bank ke 8 Desember 2026, tanpa mengubah cut-off laci KAS maupun cut-off global.

**Architecture:** Dua konstanta di `Config\Finance` adalah source of truth; `FinanceScopeService` hanya meneruskannya. Perubahan ini mengikuti pola commit `de3e1eb`/`b2c91e3`: config + PRD + assertion test. Tidak ada skema, migrasi, atau DML.

**Tech Stack:** CodeIgniter 4.4.8, PHP 8.5, PHPUnit dengan `phpunit.xml` (DB `erp_test`).

**Spec:** Issue [#278](https://github.com/bwafi/ERP-iClear/issues/278) — disetujui user 8 Des 2026 dengan penekanan "hanya bank, bukan cash".

## Global Constraints

- Ubah **hanya** `Finance::$bankCutoffDate` dan `Finance::$bankPeriodeMulaiDate`.
- `cutoffDate = 2026-10-05`, `periodeMulaiDate = 2026-10-06`, `kasBankCutoffDate = 2026-10-09`, `kasBankPeriodeMulaiDate = 2026-10-10` harus tetap.
- `bankPeriodeMulaiDate` harus tepat `bankCutoffDate + 1 hari`.
- Tidak ada DDL/DML, tidak ada penulisan ulang data historis.
- Commit message berbahasa Inggris dengan `(refs #278)`; **jangan commit tanpa instruksi eksplisit user**.

## Review Focus

- Rekening KAS tetap memakai cut-off 9 Okt — test: assertion `kasBankCutoffDate`/`kasBankPeriodeMulaiDate` di `tests/KasBankControllerTest.php:3798-3799` tidak diubah.
- Cut-off global tetap 5 Okt — test: assertion `cutoffDate`/`periodeMulaiDate` di baris 3797-3798 tidak diubah.
- `FinanceScopeService` mengembalikan nilai baru — test: assertion baris 3809-3810 tidak diubah, jadi otomatis mengikuti config.
- PRD butir 25 tidak boleh masih menyebut 1 November — test: `grep` pada file PRD setelah edit.
- Statement 7 Des belum ada di DB — bukan diubah di sini; Finance menginput lewat form yang sudah ada (dicatat sebagai risiko).

---

### Task 1: Geser konstanta bank dan sinkronkan PRD/test

**Files:**
- Modify: `app/Config/Finance.php:146-171`
- Modify: `docs/prd/modul/PRD_MODUL_05_Keuangan_KasBank_Aset.md:91,119`
- Modify: `tests/KasBankControllerTest.php:3802-3803`

**Interfaces:**
- Consumes: `Config\Finance` properties; `FinanceScopeService::bankCutoffDate()/bankPeriodeMulaiDate()`.
- Produces: konstanta bank `2026-12-07` / `2026-12-08`; semua pemanggil mengikuti otomatis.

- [ ] **Step 1: Ubah dua assertion di `tests/KasBankControllerTest.php:3802-3803` menjadi `2026-12-07` dan `2026-12-08`**
- [ ] **Step 2: Jalankan `vendor/bin/phpunit -c phpunit.xml tests/KasBankControllerTest.php --filter testKonfigurasiCutoffTidakBerubah` dan pastikan GAGAL** — expected nilai lama vs baru.
- [ ] **Step 3: Ubah `bankCutoffDate`/`bankPeriodeMulaiDate` di `app/Config/Finance.php` ke `2026-12-07`/`2026-12-08`, sesuaikan komentar: mutasi bank 2 Nov s.d. 7 Des terserap di statement 7 Des, movement mulai 8 Des. Jangan sentuh konstanta KAS/global.**
- [ ] **Step 4: Perbarui PRD butir 25 dan checklist baris 119 dengan tanggal baru dan keterangan serapan.**
- [ ] **Step 5: Jalankan test yang sama dan pastikan LULUS.**
- [ ] **Step 6: Jalankan `php -l app/Config/Finance.php tests/KasBankControllerTest.php` dan `git diff --check`.**
- [ ] **Step 7: Jalankan `vendor/bin/phpunit -c phpunit.xml tests/KasBankKonfigurasiTest.php tests/KasBankCutoffFoundationTest.php` dan pastikan LULUS.**
- [ ] **Step 8: Commit ditunda sampai user memerintahkan.**
