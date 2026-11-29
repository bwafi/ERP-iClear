# Redesign Riwayat Service + Pemilih Status Proses

Tanggal: 2026-11-29
Status: disetujui (brainstorming)

## Intent

Halaman `/riwayat_service` masih memakai tampilan Bootstrap polos dan kolom status
read-only. Operator ingin halaman ini memakai bahasa visual Proses Service dan bisa
mengubah **status proses** (Belum Dicek s.d. Menunggu Sparepart) langsung dari daftar
riwayat, tanpa mengubah status siklus service (`status_service`).

## Goals

- `/riwayat_service` memakai tema visual yang sama dengan `/proses_service`.
- Chip status proses bisa diklik di setiap baris (termasuk tiket selesai/dibatalkan)
  dan membuka modal 6 tahap yang sama.
- Menyimpan status proses **hanya** menulis `service.status_proses` dan riwayat
  `proses_service`; `status_service` tidak berubah.
- Badge status service diperbaiki agar sesuai nilai DB.
- Filter tanggal/unit, search, export, edit, cetak, WA, dan hapus admin tetap berfungsi.

## Non-goals

- Tidak mengubah status siklus dari halaman ini (Bisa Diambil/Sudah Diambil/Batal).
- Tidak mengubah perilaku `/proses_service` atau endpoint `update_status_proses`.
- Tidak menambah filter status proses baru.
- Tidak mengubah schema database.

## Constraints

- `status_service`: `1` menunggu, `2` proses, `3` bisa diambil, `4` sudah diambil,
  `90/91` dibatalkan (lihat komentar kolom di dump `service`).
- `status_proses`: `1` belum dicek, `2` sedang dicek, `3` sedang dikerjakan,
  `4` sedang testing, `5` menunggu konfirmasi, `6` menunggu sparepart.
- `update_status_proses` lama selalu menulis `status_service = 2`, sehingga tidak boleh
  dipakai ulang untuk halaman riwayat.
- Scope unit harus divalidasi di server: HO semua unit, SPV cabang `spv_units`,
  role lain unit sesi (`ServiceUnitScopeService`).
- CSRF wajib untuk endpoint tulis baru (pola route `['auth', 'csrf']`).

## Approaches

1. **Pakai ulang endpoint lama `update_status_proses`** — paling sedikit kode, tetapi
   membuka kembali tiket selesai/dibatalkan. Ditolak user.
2. **Endpoint baru khusus status proses + tema bersama (dipilih)** — memisahkan
   tanggung jawab, tidak mengubah alur Proses Service, dan CSS tidak diduplikasi.
3. **Copy tema `ps-*` menjadi tema baru `rs-*`** — aman untuk halaman lain, tetapi
   menduplikasi ~1.200 baris CSS dan akan cepat menyimpang. Ditolak.

## Design

### Tema

- `app/Views/riwayat/_proses_service_theme.php` diekstrak menjadi
  `app/Views/riwayat/_service_theme.php`.
- `proses_service.php` dan `service.php` sama-sama me-render file tema bersama.
- Tidak ada perubahan nilai visual di `/proses_service`.

### Halaman `/riwayat_service`

- Header: breadcrumb, judul, deskripsi, chip jumlah/unit/periode.
- Panel: search di kepala panel; filter Unit, rentang tanggal service, jumlah baris,
  Reset, Export.
- Kolom: Service (no + tanggal masuk + unit), Pelanggan (avatar, nama, HP, tipe HP),
  Keterangan, Status proses (chip), Status service (badge), Aksi.
- DataTables tetap server-side. `getRiwayatServiceServerSide` menambah `status_proses`
  pada SELECT dan memetakan ulang indeks kolom.
- Modal status dirender dari JS seperti `/proses_service`; menyertakan token CSRF.

### Endpoint

- Route: `POST riwayat_service/status_proses` → `Riwayat_Service::riwayat_status_proses`,
  filter `['auth', 'csrf']`.
- Validasi: `idservice` ada, `status_proses` 1–6, scope unit.
- Transaksi: update `status_proses` + insert `proses_service`
  (`service_idservice`, `status_statusproses`, `updated_at` WIB).
- Redirect ke `/riwayat_service` dengan flash sukses/gagal.

## Testing

- Feature test endpoint: status berubah, `status_service` tetap untuk tiket `1/2/4/90`,
  riwayat proses tercatat, status invalid ditolak, unit di luar scope ditolak.
- View test: chip status, modal, label status service yang benar, URL endpoint, CSRF.
- Regresi: `tests/ProsesServiceViewTest.php`, `tests/DpServiceUnitFilterTest.php`,
  `tests/unit/ModelServiceUnitFilterListTest.php`.
