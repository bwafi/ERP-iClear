# Kartu Stok — Ringkasan Mengikuti Unit Terpilih

Tanggal: 2026-12-06
Status: menunggu persetujuan

## Intent

Kartu ringkasan di `/kartu_stok` (Total Barang, Total Unit, Stok Akhir,
Nilai Stok HPP) harus menunjukkan angka unit yang sedang dipilih. Saat filter
Unit = "Semua unit", angka tetap konsolidasi seperti sekarang.

## Perilaku

- **Satu unit dipilih**: keempat kartu dihitung hanya dari baris unit itu.
  `Total Unit` otomatis bernilai 1 bila ada baris; 0 bila tidak ada.
- **Semua unit**: tetap konsolidasi seluruh unit dalam scope akun.
- **Filter lain** (kategori, status PPN, kondisi stok akhir, dan pencarian)
  ikut memengaruhi kartu, supaya angka kartu selalu sama dengan isi tabel
  yang sedang tampil. Ini keputusan desain, bukan permintaan eksplisit.
- **Scope unit tetap berlaku**: akun cabang tidak bisa melihat angka unit di
  luar scope-nya, sama seperti tabel dan export.
- Kartu diperbarui tanpa reload halaman setiap tabel digambar (ganti filter,
  pencarian, pagination). Pagination tidak mengubah nilai karena filternya
  sama.

## Non-goals

- Tidak menambah tabel/section ringkasan per unit di halaman.
- Tidak mengubah isi tabel, kolom, export, atau endpoint tulis.
- Tidak mengubah definisi HPP (tetap `hpp_unit` → `hpp_barang` →
  `barang.harga_beli`).

## Pendekatan

Tiga cara dipertimbangkan:

1. **Ringkasan ikut respons `kartu_stok/dt`** (dipilih). Satu request, angka
   dijamin memakai filter yang sama dengan tabel, tanpa race condition.
2. Endpoint ringkasan terpisah. Dua round-trip dan bisa sesaat tidak sinkron.
3. Render ulang halaman saat filter berubah. Kehilangan state tabel dan
   terasa lambat.

## Rancangan Implementasi

- `ModelKartuStok::getSummaryKartuStok()` menerima filter yang sama dengan
  `getKartuStokDT()`: pencarian, unit, PPN, kategori, kondisi stok, dan
  daftar `unitIds` scope. Query agregat memakai join dan filter yang sama
  dengan builder tabel.
- `Kartu_Stok::dt()` menambahkan objek `summary` ke JSON respons.
- `Kartu_Stok::index()` menghitung ringkasan awal memakai unit terpilih dari
  query string, agar render pertama tidak menampilkan angka salah sebelum
  tabel selesai dimuat.
- View memakai `dataSrc` DataTables untuk memperbarui teks keempat kartu dari
  `summary` setiap draw. Format angka tetap `id-ID` dan rupiah seperti
  sekarang.

## Test

- `dt` tanpa unit → ringkasan konsolidasi seluruh scope.
- `dt?unit=N` → ringkasan hanya unit N (total barang, stok, nilai).
- `dt?unit=N&kategori=...&stok=...&search=...` → ringkasan mengikuti filter.
- Render awal `?unit=N` → kartu berisi angka unit N.
- Regresi scope: akun cabang dengan `unit` di luar scope tetap mendapat angka
  unit sendiri; scope kosong menghasilkan nol, bukan seluruh unit.
- Regresi: ringkasan sama dengan jumlah baris/kolom tabel untuk filter yang
  sama.

## Risiko

- Satu query agregat tambahan per draw tabel. Dataset kartu stok per unit
  relatif kecil; dampak dianggap dapat diterima.
- Pencarian ikut memengaruhi kartu; bila user hanya ingin pencarian
  menyaring tabel, perilaku ini perlu diubah.
