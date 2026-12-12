# Design: Preserve payment amount when switching sales payment method

## Intent
Kasir mengetik nominal pembayaran lebih dulu saat radio masih `Tunai`, lalu
mengganti ke `Transfer`. Nominalnya hilang tanpa peringatan, sehingga invoice
tersimpan `Belum Lunas` dan tidak masuk arus kas / Kas & Bank. Perbaikan ini
hanya mencegah terulang; koreksi data invoice lama bukan bagian dari sini.

## Goals
- Nominal yang sudah diketik dipindahkan ke zona metode baru, bukan dihapus.
- Berlaku untuk transisi Tunai → Transfer, Transfer → Tunai, dan
  Tunai+Transfer → salah satu zona tunggal.
- `metode_bayar` tetap sumber kebenaran di server (PRD Modul 02 BR 17).

## Non-goals / anti-goals
- Tidak mengubah aturan penjualan kredit / `Belum Lunas` (BR 11, BR 19).
- Tidak memblok transaksi dengan pembayaran 0.
- Tidak menyentuh struk, jurnal, schema, atau data historis.

## Constraints
- Perubahan hanya di `app/Views/transaksi/penjualan.php` (JS halaman).
- Tanpa dependency baru; pola `formatToRupiah` / `unformatRupiah` dipakai ulang.
- Harus punya regression test kecil dan verifikasi payload di browser.

## Approaches
1. **Pindahkan nominal di `applyMethod()` (pilihan).** Simpan metode sebelumnya,
   hitung total tunai + total bank, lalu pindahkan ke zona yang baru aktif
   sebelum zona lama dikosongkan. Dampak kecil, tidak menyentuh server.
2. Fallback server: memakai `bayar` sebagai bank saat `metode_bayar=transfer`.
   Ditolak karena melanggar BR 17 (transfer mengabaikan kolom tunai).
3. Blok simpan saat pembayaran 0. Ditolak karena melanggar BR 11/19.

## Design
- Tambah `let metodeSebelumnya = ''` dan helper murni
  `nominalGantiMetode(metodeLama, metodeBaru, tunai, daftarNominalBank)`
  yang mengembalikan `{tunai, bank}`.
- Di awal `applyMethod()`, hitung nominal saat ini, panggil helper bila metode
  berubah, tulis hasilnya ke `bayarInput` / `bank-amount` pertama (pastikan
  baris bank ada bila belum ada), lalu lanjut logika hide/show yang ada.
- Perbarui `metodeSebelumnya` di akhir fungsi sebelum `updatePayment()`.

## Verification
- `php -l` pada file yang diubah.
- `vendor/bin/phpunit -c phpunit.xml tests/PenjualanPageTest.php`.
- Browser: reproduce urutan Tunai → ketik 370.000 → Transfer; payload harus
  berisi `bank[0][jumlah]=Rp 370.000`, bukan `Rp 0`. Submit dicegah saat uji.
