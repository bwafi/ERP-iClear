<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */
$routes->get('/', 'Home::index', ['filter' => 'auth']);
$routes->get('/template', 'Template::index');
$routes->get('/login', 'Auth::login');
$routes->post('/proses_login', 'Auth::proses_login');
$routes->get('/Logout', 'Auth::proses_logout');
$routes->post('auth/changePassword', 'Auth::changePassword');

//Dashboard
$routes->get('dashboard/pos', 'DashboardPOS::index', ['filter' => 'auth']);
$routes->get('dashboard/service', 'DashboardService::index', ['filter' => 'auth']);
$routes->get('dashboard/keuangan', 'DashboardKeuangan::index', ['filter' => 'auth']);
$routes->get('dashboard/hrd', 'DashboardHRD::index', ['filter' => 'auth']);
$routes->get('dashboard/laba-rugi', 'DashboardLabaRugi::index', ['filter' => 'auth']);

//Dashboard Finance + KPI Finance (Fase 1)
$routes->get('dashboard/finance', 'DashboardFinance::index', ['filter' => 'auth']);
$routes->post('finance/entry/omzet-sheet', 'DashboardFinance::entryOmzetSheet', ['filter' => 'auth']);
$routes->post('finance/entry/manual', 'DashboardFinance::entryManual', ['filter' => 'auth']);
$routes->post('finance/entry/payroll', 'DashboardFinance::entryPayroll', ['filter' => 'auth']);
$routes->get('finance/rekonsiliasi', 'DashboardFinance::rekonsiliasi', ['filter' => 'auth']);
$routes->post('finance/rekon/save', 'DashboardFinance::rekonSave', ['filter' => 'auth']);
$routes->post('finance/rekon/submit', 'DashboardFinance::rekonSubmit', ['filter' => 'auth']);
$routes->post('finance/rekon/approve', 'DashboardFinance::rekonApprove', ['filter' => 'auth']);



//Datamaster


$routes->get('/bank', 'Bank::index', ['filter' => 'auth']);

//produk
$routes->group('pegawai', ['filter' => 'auth'], function ($routes) {
    $routes->get('/', 'Pegawai::index');
    $routes->post('search', 'Pegawai::search');
    $routes->post('insert', 'Pegawai::insert');
    $routes->post('update', 'Pegawai::update');
    $routes->post('delete', 'Pegawai::delete');
    $routes->get('jabatan', 'Pegawai::jabatan');
    $routes->post('insert_jabatan', 'Pegawai::insert_jabatan');
    $routes->post('update_jabatan', 'Pegawai::update_jabatan');
    $routes->post('delete_jabatan', 'Pegawai::delete_jabatan');
});

$routes->group('unit', ['filter' => 'auth'], function ($routes) {
    $routes->get('/', 'Unit::index');
});

$routes->post('insert_unit', 'Unit::insert_unit', ['filter' => 'auth']);
$routes->post('update_unit', 'Unit::update_unit', ['filter' => 'auth']);
$routes->post('delete_unit', 'Unit::delete_unit', ['filter' => 'auth']);

//produk
$routes->group('produk', ['filter' => 'auth'], function ($routes) {
    $routes->get('/', 'Produk::index');
    $routes->get('export/produk', 'Produk::export_produk');
    $routes->post('import/produk', 'Produk::import_produk');
    $routes->post('insert_produk', 'Produk::insert_produk');
    $routes->post('update_produk', 'Produk::update_produk');
    $routes->post('delete_produk', 'Produk::delete_produk');
    $routes->get('get_sub_kategori/(:any)', 'Produk::get_sub_kategori/$1');
});

//Summary KPI Grading
$routes->group('SummaryPerformance', ['filter' => 'auth'], function ($routes) {
    $routes->get('summary_kpi', 'SummaryKPI::summary_kpi');
    $routes->get('summary_grading', 'SummaryKPI::summary_grading');
    $routes->post('summary_detail', 'SummaryKPI::summary_detail');
});

$routes->post('pegawai/reset', 'Pegawai::reset_password', ['filter' => 'auth']);

//supplier
$routes->get('/supplier', 'Supplier::index', ['filter' => 'auth']);
$routes->post('update_suplier', 'Supplier::update_suplier', ['filter' => 'auth']);
$routes->post('insert_suplier', 'Supplier::insert_suplier', ['filter' => 'auth']);
$routes->post('delete_suplier', 'Supplier::delete_suplier', ['filter' => 'auth']);

//kategori
$routes->group('kategori', ['filter' => 'auth'], function ($routes) {
    $routes->get('/', 'Kategori::index');
    // $routes->post('insert_kategori', 'Kategori::insert_kategori', ['filter' => 'auth']);
    // $routes->post('update_kategori', 'Kategori::update_kategori', ['filter' => 'auth']);
    // $routes->post('delete_kategori', 'Kategori::delete_kategori', ['filter' => 'auth']);
    $routes->post('insert_sub_kategori', 'Kategori::insert_sub_kategori', ['filter' => 'auth']);
    $routes->post('update_sub_kategori', 'Kategori::update_sub_kategori', ['filter' => 'auth']);
    $routes->post('delete_sub_kategori', 'Kategori::delete_sub_kategori', ['filter' => 'auth']);
});

//tarif jasa (master jasa; jenis_barang = 'jasa')
$routes->group('tarif_jasa', ['filter' => ['auth', 'csrf']], function ($routes) {
    $routes->get('/', 'TarifJasa::index');
    $routes->post('simpan', 'TarifJasa::simpan');
    $routes->post('ubah', 'TarifJasa::ubah');
});
//phone
$routes->get('/phone', 'Phone::index', ['filter' => 'auth']);
$routes->post('insert_phone', 'Phone::insert_phone', ['filter' => 'auth']);
$routes->post('update_phone', 'Phone::update_phone', ['filter' => 'auth']);
$routes->post('delete_phone', 'Phone::delete_phone', ['filter' => 'auth']);
$routes->get('export/phone', 'Phone::export_phone', ['filter' => 'auth']);
$routes->post('import/phone', 'Phone::import_phone', ['filter' => 'auth']);
$routes->get('import_phone', 'Phone::menuimport_phone', ['filter' => 'auth']);
$routes->post('insert-phone-ajax', 'Phone::insertnamahandphone', ['filter' => 'auth']);



//pelanggan
$routes->get('/pelanggan', 'Pelanggan::index', ['filter' => 'auth']);
$routes->post('insert_pelanggan', 'Pelanggan::insert_pelanggan', ['filter' => 'auth']);
$routes->post('update_pelanggan', 'Pelanggan::update_pelanggan', ['filter' => 'auth']);
$routes->post('delete_pelanggan', 'Pelanggan::delete_pelanggan', ['filter' => 'auth']);
$routes->get('export/pelanggan', 'Pelanggan::export_pelanggan', ['filter' => 'auth']);
$routes->post('import/pelanggan', 'Pelanggan::import_pelanggan', ['filter' => 'auth']);
$routes->post('simpan/pelanggan', 'Pelanggan::simpanPelanggan', ['filter' => 'auth']);
$routes->get('riwayat_transaksi_pelanggan/(:num)', 'Pelanggan::riwayat_transaksi_pelanggan/$1', ['filter' => 'auth']);
// $routes->get('search/pelanggan', 'Pelanggan::searchPelanggan', ['filter' => 'auth']); 
$routes->get('pelanggan/search', 'Pelanggan::searchPelanggan', ['filter' => 'auth']);

$routes->get('region/kabupaten/(:any)', 'Pelanggan::getKabupaten/$1');
$routes->get('region/kecamatan/(:any)', 'Pelanggan::getKecamatan/$1');


//kerusakan
$routes->get('kerusakan', 'Kerusakan::index', ['filter' => 'auth']);
$routes->post('insert_kerusakan', 'Kerusakan::insert_kerusakan', ['filter' => 'auth']);
$routes->post('update_kerusakan', 'Kerusakan::update_kerusakan', ['filter' => 'auth']);
$routes->post('delete_kerusakan', 'Kerusakan::delete_kerusakan', ['filter' => 'auth']);

//Admin

//approval
$routes->get('/approval', 'Approval::index', ['filter' => 'auth']);
$routes->get('decline/phone/(:num)', 'Approval::decline/$1', ['filter' => 'auth']);
$routes->get('approve/phone/(:num)', 'Approval::approve/$1', ['filter' => 'auth']);

//Transaksi

//pembelian
$routes->post('insert_produk', 'Pembelian::insert_produk', ['filter' => 'auth']);
$routes->get('/pembelian', 'Pembelian::index', ['filter' => 'auth']);
$routes->post('insert_pembelian', 'Pembelian::insert', ['filter' => ['auth', 'csrf']]);

//penjualan
$routes->get('/penjualan', 'Penjualan::index', ['filter' => 'auth']);
$routes->post('insert_penjualan', 'Penjualan::insert_penjualan', ['filter' => 'auth']);
$routes->get('penjualan/search_by_hp', 'Penjualan::search_by_hp', ['filter' => 'auth']);

//service
$routes->get('service', 'Service::index', ['filter' => 'auth']);
$routes->get('service_kerusakan', 'Service::kerusakan_table', ['filter' => 'auth']);
$routes->get('service_sparepart', 'Service::sparepart_table', ['filter' => 'auth']);
$routes->post('insert/pelanggan_service', 'Service::insert_service', ['filter' => 'auth']);
$routes->post('service/search_sparepart', 'Service::search_sparepart_ajax', ['filter' => 'auth']);
$routes->post('service/search_pelanggan', 'Service::search_pelanggan_ajax', ['filter' => 'auth']);
$routes->get('service/cancel/(:num)', 'Service::cancel_service/$1', ['filter' => 'auth']);
$routes->get('service/clear_session', 'Service::clear_session', ['filter' => 'auth']);

$routes->get('proses_service', 'Riwayat_Service::proses_service', ['filter' => 'auth']);
$routes->post('proses_service/ajax', 'Riwayat_Service::proses_service_ajax', ['filter' => 'auth']);
$routes->get('dp_service', 'Riwayat_Service::dp_service', ['filter' => 'auth']);
$routes->post('dp_service/ajax', 'Riwayat_Service::dp_service_ajax', ['filter' => 'auth']);
$routes->post('dp_service/refund', 'Riwayat_Service::refund_dp_service', ['filter' => ['auth', 'csrf']]);
$routes->post('dp_service/koreksi', 'Riwayat_Service::koreksi_dp_service', ['filter' => ['auth', 'csrf']]);
$routes->post('service/toggle_prioritas', 'Riwayat_Service::togglePrioritas', ['filter' => 'auth']);
$routes->post('update_status_proses', 'Riwayat_Service::update_status_proses', ['filter' => 'auth']);
$routes->post('service/bisa_diambil', 'Riwayat_Service::update_bisa_diambil', ['filter' => 'auth']);
$routes->post('service/dibatalkan', 'Riwayat_Service::update_dibatalkan', ['filter' => 'auth']);
$routes->get('list/service/dibatalkan', 'Riwayat_Service::service_dibatalkan', ['filter' => 'auth']);
$routes->post('list/service/dibatalkan/ajax', 'Riwayat_Service::service_dibatalkan_ajax', ['filter' => 'auth']);
$routes->get('bisa_diambil', 'Riwayat_Service::service_bisa_diambil', ['filter' => 'auth']);
$routes->post('service/sudah_diambil', 'Riwayat_Service::update_sudah_diambil', ['filter' => 'auth']);
$routes->get('sudah_diambil', 'Riwayat_Service::service_sudah_diambil', ['filter' => 'auth']);
$routes->post('sudah_diambil/ajax', 'Riwayat_Service::service_sudah_diambil_ajax', ['filter' => 'auth']);
$routes->post('sudah_diambil/export', 'Riwayat_Service::export_sudah_diambil', ['filter' => 'auth']);
$routes->post('service/kembalikan_ke_proses', 'Riwayat_Service::kembalikanKeProses', ['filter' => ['auth', 'csrf']]);

$routes->post('diambil/dibtalkan', 'Riwayat_Service::dibatalkan_sudah_diambil', ['filter' => 'auth']);
$routes->post('aktifkan/dibatalkan', 'Riwayat_Service::dibatalkan_aktifkan_lagi', ['filter' => 'auth']);

//insertservice
$routes->post('service/saveKerusakan', 'Service::insert_kerusakan', ['filter' => 'auth']);
$routes->post('service/saveSparepart', 'Service::insert_sparepart', ['filter' => 'auth']);
$routes->post('insert/service/savePembayaran', 'Service::insert_pembayaran', ['filter' => 'auth']);

//updateservice
$routes->post('update/pelanggan_service', 'Riwayat_Service::update_service_pelanggan', ['filter' => 'auth']);
$routes->post('update_service/saveKerusakan', 'Riwayat_Service::insert_kerusakan', ['filter' => 'auth']);
$routes->post('update_service/saveSparepart', 'Riwayat_Service::insert_sparepart', ['filter' => 'auth']);
// DINONAKTIFKAN: `Riwayat_Service::insert_pembayaran` menulis `harus_dibayar`
// NET (`total - dp_bayar`), sementara alur UI yang aktif memakai handler GROSS
// (`Service::insert_pembayaran`, route `insert/service/savePembayaran`).
// View pemicu jalur ini (`riwayat/table/pembayaran.php`) sudah yatim di
// repository, jadi endpoint ini hanya bisa dipanggil lewat POST manual. Jika
// tetap aktif, `harus_dibayar` NET membuat integrasi DP di TutupKasir
// (`dpServiceSelesai()`) menghitung DP dua kali (undercount sebesar DP).
// $routes->post('update_insert/service/savePembayaran', 'Riwayat_Service::insert_pembayaran', ['filter' => 'auth']);

$routes->get('sparepart_keluar', 'Riwayat_Service::sparepart', ['filter' => 'auth']);
$routes->post('sparepart_keluar/ajax', 'Riwayat_Service::sparepart_keluar_ajax', ['filter' => 'auth']);
$routes->post('sparepart_keluar/edit', 'Riwayat_Service::edit_sparepart_keluar', ['filter' => 'auth']);
$routes->post('sparepart_keluar/delete', 'Riwayat_Service::delete_sparepart_keluar', ['filter' => 'auth']);

//riwayat service garansi
$routes->get('riwayat_service_garansi', 'Riwayat_Service::index2', ['filter' => 'auth']);

//service_by_garansi
$routes->get('service_by_garansi/(:num)', 'StatusGaransi::service_by_garansi/$1', ['filter' => 'auth']);
$routes->post('update/pelanggan_service_garansi', 'StatusGaransi::update_service_pelanggan_garansi', ['filter' => ['auth', 'csrf']]);
$routes->post('update_garansi_service/saveKerusakan', 'StatusGaransi::insert_kerusakan_garansi', ['filter' => ['auth', 'csrf']]);
$routes->post('update_service_garansi/saveSparepart', 'StatusGaransi::insert_sparepart_garansi', ['filter' => ['auth', 'csrf']]);
$routes->post('update_service_garansi/savePembayaran', 'StatusGaransi::insert_pembayaran_garansi', ['filter' => ['auth', 'csrf']]);

//garansiservice
$routes->get('garansi_service', 'StatusGaransi::index', ['filter' => 'auth']);
$routes->post('garansi_service/ajax', 'StatusGaransi::garansi_service_ajax', ['filter' => 'auth']);
$routes->get('claim_garansi/detail/(:num)', 'StatusGaransi::claim_detail/$1', ['filter' => 'auth']);
$routes->post('claim_garansi', 'StatusGaransi::claim_garansi', ['filter' => ['auth', 'csrf']]);
$routes->get('garansi_service/refund/detail/(:num)', 'StatusGaransi::refund_detail/$1', ['filter' => 'auth']);
$routes->post('garansi_service/refund', 'StatusGaransi::refund', ['filter' => ['auth', 'csrf']]);
$routes->get('riwayat-klaim/(:num)', 'StatusGaransi::getRiwayatKlaim/$1', ['filter' => 'auth']);

//status service
$routes->get('status_service/(:num)', 'Status_Service::index/$1');

// $routes->post('insert/sparepart_service', 'Service::insert_sparepart', ['filter' => 'auth']);
//riwayat service
$routes->get('riwayat_service', 'Riwayat_Service::index', ['filter' => 'auth']);
$routes->post('riwayat_service/ajax', 'Riwayat_Service::riwayat_service_ajax', ['filter' => 'auth']);
$routes->post('riwayat_service/status_proses', 'Riwayat_Service::riwayat_status_proses', ['filter' => ['auth', 'csrf']]);
$routes->get('detail/riwayat_service/(:num)', 'Riwayat_Service::detail_service/$1', ['filter' => 'auth']);
$routes->get('cetak/invoice_service/(:num)', 'Riwayat_Service::cetak_invoice/$1', ['filter' => 'auth']);
$routes->post('riwayat_service/export', 'Riwayat_Service::export', ['filter' => 'auth']);
$routes->post('riwayat_service_garansi/export', 'Riwayat_Service::export2', ['filter' => 'auth']);
$routes->post('delete_service', 'Riwayat_Service::delete_service', ['filter' => 'auth']);

//expired service
$routes->get('expired_service', 'Expired_service::index', ['filter' => 'auth']);
$routes->post('riwayat_expired_service/export', 'Expired_service::export', ['filter' => 'auth']);
$routes->get('expired_proses', 'Expired_service::expired_proses', ['filter' => 'auth']);

//stokawal
$routes->get('stok_awal', 'StokAwal::index', ['filter' => 'auth']);
$routes->get('input_stokawal', 'StokAwal::input_stokawal', ['filter' => 'auth']);
$routes->post('insert/stokawal', 'StokAwal::insert', ['filter' => 'auth']);
$routes->get('/stok/getBarang', 'StokAwal::getBarang');

$routes->get('input_stokawal/(:any)', 'StokAwal::input_stokawal/$1', ['filter' => 'auth']);

$routes->get('stok', 'StokAwal::stok', ['filter' => 'auth']);

//stokopname
// CSRF diaktifkan lewat group (CI4 4.4 hanya menerima satu filter per route,
// sedangkan group bisa menerima array filter). Sengaja TIDAK mengaktifkan
// 'csrf' di $globals, karena form lain di aplikasi belum punya token-nya.
$routes->get('stok_opname', 'StokOpname::index', ['filter' => 'auth']);
$routes->group('stok_opname', ['filter' => ['auth', 'csrf']], static function ($routes) {
    $routes->post('mulai', 'StokOpname::mulai');
    $routes->post('simpan', 'StokOpname::simpan');
    $routes->post('finalisasi', 'StokOpname::finalisasi');
    $routes->post('reopen', 'StokOpname::reopen');
    $routes->post('batal', 'StokOpname::batal');
});
$routes->post('insert/stokopname', 'StokOpname::simpan', ['filter' => ['auth', 'csrf']]);
$routes->post('insert/stokopnamefix', 'StokOpname::finalisasi', ['filter' => ['auth', 'csrf']]);


//kartu stok
$routes->get('kartu_stok', 'Kartu_Stok::index', ['filter' => 'auth']);
$routes->post('export/kartu_stock', 'Kartu_Stok::export', ['filter' => 'auth']);
$routes->get('kartu_stok/dt', 'Kartu_Stok::dt', ['filter' => 'auth']);
$routes->post('kartu_stok/hpp', 'Kartu_Stok::updateHpp', ['filter' => ['auth', 'csrf']]);
$routes->post('kartu_stok/harga-jual', 'Kartu_Stok::updateHargaJual', ['filter' => ['auth', 'csrf']]);
$routes->post('kartu_stok/status', 'Kartu_Stok::updateStatus', ['filter' => ['auth', 'csrf']]);

//stok hp
$routes->get('stok_hp', 'StokHP::index', ['filter' => 'auth']);

//kartu stok
$routes->get('produk_terlaris', 'Produk_Terlaris::index', ['filter' => 'auth']);

//mutasi stok
$routes->get('mutasi_stok', 'MutasiStok::index', ['filter' => 'auth']);
$routes->get('mutasi_stok/produk', 'MutasiStok::produk', ['filter' => 'auth']);
$routes->get('mutasi_stok/masuk', 'MutasiStok::masuk', ['filter' => 'auth']);
$routes->post('mutasi_stok/terima/(:num)', 'MutasiStok::terima/$1', ['filter' => 'auth']);
$routes->post('mutasi_stok/batal-terima/(:num)', 'MutasiStok::batalTerima/$1', ['filter' => 'auth']);
$routes->post('insert_mutasi', 'MutasiStok::insert', ['filter' => 'auth']);

//riwayat pembelian
$routes->get('riwayat_pembelian', 'Riwayat_pembelian::index', ['filter' => 'auth']);
$routes->post('riwayat_pembelian/ajax', 'Riwayat_pembelian::ajax', ['filter' => 'auth']);
$routes->get('riwayat_pembelian/detail/(:num)', 'Riwayat_pembelian::detail/$1', ['filter' => 'auth']);
$routes->post('riwayat_pembelian/export', 'Riwayat_pembelian::export', ['filter' => 'auth']);

//riwayat penjualan
$routes->get('riwayat_penjualan', 'Riwayat_Penjualan::index', ['filter' => 'auth']);
$routes->post('riwayat_penjualan/ajax', 'Riwayat_Penjualan::ajax', ['filter' => 'auth']);
$routes->get('riwayat_penjualan/detail/(:segment)', 'Riwayat_Penjualan::detail/$1', ['filter' => 'auth']);
$routes->post('riwayat_penjualan/export', 'Riwayat_Penjualan::export', ['filter' => 'auth']);
$routes->get('riwayat_penjualan/struk/(:segment)', 'Riwayat_Penjualan::cetak_struk/$1', ['filter' => 'auth']);

//riwayat retur pembelian 
$routes->get('riwayat_retur_pembelian', 'Riwayat_ReturPembelian::index', ['filter' => 'auth']);
$routes->post('riwayat_retur_pembelian/export', 'Riwayat_ReturPembelian::export', ['filter' => 'auth']);

//riwayat retur penjualan
$routes->get('riwayat_retur_penjualan', 'Riwayat_ReturPenjualan::index', ['filter' => 'auth']);
$routes->post('riwayat_retur_penjualan/export', 'Riwayat_ReturPenjualan::export', ['filter' => 'auth']);



//riwayat stok opname
$routes->get('riwayat_stok_opname', 'Riwayat_StokOpname::index', ['filter' => 'auth']);
$routes->post('riwayat_stok_opname/export', 'Riwayat_StokOpname::export', ['filter' => 'auth']);


//riwayat mutasi
$routes->get('riwayat_mutasi', 'Riwayat_MutasiStok::index', ['filter' => 'auth']);
$routes->post('riwayat_mutasi/export', 'Riwayat_MutasiStok::export', ['filter' => 'auth']);
$routes->get('cetak/invoice_mutasi/(:num)', 'MutasiStok::cetak_notamutasi/$1', ['filter' => 'auth']);

//retur
$routes->get('retur_suplier', 'Retur_Suplier::index', ['filter' => 'auth']);
$routes->post('insert_retur_suplier', 'Retur_Suplier::insert', ['filter' => 'auth']);
$routes->get('retur_barang_rusak', 'ReturBarangRusak::index', ['filter' => 'auth']);
$routes->post('retur_barang_rusak/simpan', 'ReturBarangRusak::simpan', ['filter' => ['auth', 'csrf']]);
$routes->post('retur_barang_rusak/ubah-status/(:num)', 'ReturBarangRusak::ubahStatus/$1', ['filter' => ['auth', 'csrf']]);
$routes->post('retur_barang_rusak/batal/(:num)', 'ReturBarangRusak::batal/$1', ['filter' => ['auth', 'csrf']]);

//retur customer
$routes->get('retur_customer', 'Retur_Customer::index', ['filter' => 'auth']);
$routes->post('insert_retur_customer', 'Retur_Customer::insert', ['filter' => 'auth']);


//promosi whatsapp 
$routes->get('promosi_whatsapp', 'PromosiWhatsapp::index', ['filter' => 'auth']);

//stok minimum
$routes->get('stok_minimum', 'StokMinimum::index', ['filter' => 'auth']);
$routes->post('update_stokminimum', 'StokMinimum::update', ['filter' => 'auth']);


//notifikasi pengambilan service
$routes->get('notif_service', 'NotifikasiService::index', ['filter' => 'auth']);

//riwayat laba service
$routes->get('laba_service', 'RiwayatLabaService::index', ['fileter' => 'auth']);
$routes->post('laba_service/export', 'RiwayatLabaService::export', ['fileter' => 'auth']);

//fee service
$routes->get('fee_service', 'Fee_Service::index', ['fileter' => 'auth']);

//tugas
$routes->get('tugas', 'Tugas::index', ['filter' => 'auth']);
$routes->get('alltugas', 'Tugas::index2', ['filter' => 'auth']);
$routes->post('add_tugas', 'Tugas::insert', ['filter' => 'auth']);
$routes->post('update_tugas', 'Tugas::update', ['filter' => 'auth']);
$routes->post('delete_tugas', 'Tugas::delete', ['filter' => 'auth']);
$routes->post('clear_all_tugas', 'Tugas::clear_all', ['filter' => 'auth']);

$routes->post('tugas/updateStatus', 'Tugas::updateStatus');


//tugas
$routes->get('riwayat_tugas', 'Riwayat_Tugas::index', ['filter' => 'auth']);

$routes->get('template_tugas', 'TemplateTugas::index');
$routes->post('insert_tugas_template', 'TemplateTugas::insert');
$routes->post('update_tugas_template', 'TemplateTugas::update');

//roster absensi
$routes->get('jadwal_masuk', 'JadwalMasuk::index', ['filter' => 'auth']);
$routes->post('jadwal_masuk/terapkan', 'JadwalMasuk::terapkan', ['filter' => 'auth']);
$routes->post('jadwal_masuk/simpan', 'JadwalMasuk::simpan', ['filter' => 'auth']);

//jadwal mobile (read-only)
$routes->get('jadwal', 'JadwalMobile::index', ['filter' => 'auth']);

//absen mobile
$routes->get('absen', 'AbsenMobile::index', ['filter' => 'auth']);
$routes->post('absen/masuk', 'AbsenMobile::masuk', ['filter' => 'auth']);
$routes->post('absen/pulang', 'AbsenMobile::pulang', ['filter' => 'auth']);
$routes->post('absen/break', 'AbsenMobile::istirahat', ['filter' => 'auth']);
$routes->get('absen/foto/(:num)', 'AbsenMobile::foto/$1', ['filter' => 'auth']);
$routes->get('absen/foto/(:num)/pulang', 'AbsenMobile::fotoPulang/$1', ['filter' => 'auth']);

// PWA mobile + profil pegawai (halaman absen/izin/profil)
$routes->get('manifest.webmanifest', 'Pwa::manifest');
$routes->get('profil', 'Profil::index', ['filter' => 'auth']);


//absensi
$routes->get('absensi', 'Absensi::index', ['filter' => 'auth']);
$routes->post('kirim/lokasi_masuk', 'Absensi::kirim_lokasi_masuk', ['filter' => 'auth']);
$routes->post('kirim/lokasi_pulang', 'Absensi::kirim_lokasi_pulang', ['filter' => 'auth']);

//jenis payroll
$routes->get('jenis_payroll', 'Jenis_Payroll::index', ['filter' => 'auth']);
$routes->post('insert_payroll', 'Jenis_Payroll::insert_Payroll', ['filter' => 'auth']);

//riwayat presensi
$routes->get('riwayat_presensi', 'RiwayatPresensi::index', ['filter' => 'auth']);
$routes->get('semua_riwayat_presensi', 'RiwayatPresensi::semua_riwayat', ['filter' => 'auth']);
$routes->post('riwayat_presensi/seragam', 'RiwayatPresensi::seragam', ['filter' => ['auth', 'csrf']]);
$routes->post('export/semua_presensi', 'RiwayatPresensi::export_semua_presensi', ['filter' => 'auth']);

//approval presensi (hanya izin/sakit/cuti; absensi langsung final)
$routes->get('approval_presensi', 'Izin::approval', ['filter' => 'auth']);
$routes->post('approval_presensi/putuskan', 'Izin::putuskan', ['filter' => 'auth']);

//pengajuan izin/sakit/cuti
$routes->get('pengajuan_izin', 'Izin::index', ['filter' => 'auth']);
$routes->post('pengajuan_izin/simpan', 'Izin::simpan', ['filter' => 'auth']);
$routes->get('pengajuan_izin/surat/(:num)', 'Izin::surat/$1', ['filter' => 'auth']);

//absen manual
$routes->post('kirim/lokasi_masuk_manual', 'RiwayatPresensi::submit_absen_manual', ['filter' => 'auth']);
$routes->post('kirim/lokasi_pulang_manual', 'RiwayatPresensi::kirim_lokasi_pulang_manual', ['filter' => 'auth']);


//Noakun data master
$routes->get('datamaster_akun', 'NoAkun::index', ['filter' => 'auth']);
$routes->post('insert_noakun', 'NoAkun::insert', ['filter' => 'auth']);
$routes->post('update_noakun', 'NoAkun::update', ['filter' => 'auth']);


//laporan jurnal
$routes->get('laporan_jurnal', 'Jurnal::index', ['filter' => 'auth']);
$routes->post('export_jurnal', 'Jurnal::export_jurnal', ['filter' => 'auth']);

//sisikeuangan
$routes->get('sisi_keuangan', 'SisiKeuangan::index', ['filter' => 'auth']);
$routes->get('cetak/posisi_keuangan', 'SisiKeuangan::export_pdf', ['filter' => 'auth']);

$routes->get('sisi_keuangan/export_excel', 'SisiKeuangan::export_excel', ['filter' => 'auth']);

//laba rugi
$routes->group('LaporanKeuangan', ['filter' => 'auth'], function ($routes) {
    $routes->get('laba_rugi', 'LabaRugi::index', ['filter' => 'auth']);
    $routes->get('laba_rugi_unit', 'LabaRugi::laporan_unit', ['filter' => 'auth']);
    $routes->get('laba_rugi_perbandingan_periode', 'LabaRugi::laporan_perbandingan_periode', ['filter' => 'auth']);
    $routes->get('laba_rugi_standar/cetak', 'LabaRugi::cetak_standar', ['filter' => 'auth']);
    $routes->get('laba_rugi_perbandingan/cetak', 'LabaRugi::cetak_perbandingan', ['filter' => 'auth']);
    $routes->get('laba_rugi_perbandingan_periode/cetak', 'LabaRugi::cetak_perbandingan_periode', ['filter' => 'auth']);
});
//kategorikas
$routes->get('/kategori_kas', 'Kategori_Kas::index');
$routes->post('insert_kategori', 'Kategori_Kas::insert_kategori', ['filter' => 'auth']);
$routes->post('update_kategori', 'Kategori_Kas::update_kategori', ['filter' => 'auth']);
$routes->post('delete_kategori', 'Kategori_Kas::delete_kategori', ['filter' => 'auth']);

//kas keluar
$routes->get('/kas_keluar', 'Kas_Keluar::index', ['filter' => 'auth']);
$routes->get('kas_keluar/datatables', 'Kas_Keluar::datatable', ['filter' => 'auth']);
$routes->post('insert_kas_keluar', 'Kas_Keluar::insert_kas_keluar', ['filter' => 'auth']);
$routes->post('update_kas_keluar', 'Kas_Keluar::update_kas_keluar', ['filter' => 'auth']);
$routes->post('delete_kas_keluar', 'Kas_Keluar::delete_kas_keluar', ['filter' => 'auth']);
$routes->post('export_kas_keluar', 'Kas_Keluar::export', ['filter' => 'auth']);

//kas masuk
$routes->get('/kas_masuk', 'Kas_Masuk::index', ['filter' => 'auth']);
$routes->get('kas_masuk/datatables', 'Kas_Masuk::datatable', ['filter' => 'auth']);
$routes->post('insert_kas_masuk', 'Kas_Masuk::insert_kas_Masuk', ['filter' => 'auth']);
$routes->post('update_kas_masuk', 'Kas_Masuk::update_kas_Masuk', ['filter' => 'auth']);
$routes->post('delete_kas_masuk', 'Kas_Masuk::delete_kas_Masuk', ['filter' => 'auth']);
$routes->post('export_kas_masuk', 'Kas_Masuk::export', ['filter' => 'auth']);

//Kas & Bank + Pembayaran Antar Unit
$routes->group('kas_bank', ['filter' => 'auth'], function ($routes) {
    $routes->get('', 'KasBank::index');
    $routes->get('akun', 'KasBank::akun');
    $routes->post('akun/save', 'KasBank::saveAkun', ['filter' => 'auth']);
    $routes->post('saldo-awal/save', 'KasBank::saveSaldoAwal', ['filter' => 'auth']);
    $routes->post('saldo-alokasi/save', 'KasBank::saveAlokasiSaldo', ['filter' => 'auth']);

    // Opening KAS: baseline saldo riil laci kas yang ditetapkan Finance pada
    // tanggal cut-off. Berdiri sendiri dari statement bank: rekening KAS tidak
    // punya statement.
    $routes->post('opening-kas/save', 'KasBank::saveOpeningKas', ['filter' => 'auth']);
    $routes->get('transfer', 'KasBank::transfer');
    $routes->post('transfer/save', 'KasBank::saveTransfer', ['filter' => 'auth']);
    $routes->post('transfer/reversal/(:num)', 'KasBank::reversalTransfer/$1', ['filter' => 'auth']);
    $routes->get('antar-unit', 'KasBank::antar_unit');
    $routes->get('antar_unit', 'KasBank::antar_unit');
    $routes->post('antar-unit/save', 'KasBank::saveAntarUnit', ['filter' => 'auth']);
    $routes->post('antar-unit/reversal/(:num)', 'KasBank::reversalAntarUnit/$1', ['filter' => 'auth']);
    $routes->post('antar-unit/reversal-atribusi/(:num)', 'KasBank::reversalAtribusi/$1', ['filter' => 'auth']);

    // =====================================================================
    // SETOR TUNAI & PENARIKAN TUNAI
    //
    // Dipisah dari Transfer Internal karena model datanya berbeda: Transfer
    // Internal memindahkan antara dua rekening yang sama-sama milik sendiri
    // tanpa_analysis posisi unit, sedangkan Setor/Penarik TUNAI selalu punya
    // satu kaki KAS unit — jadi posisi unit dan entitlement ikut bergerak.
    //
    // POST (bukan hanya GET) pada path form dipakai untuk PREVIEW: halaman
    // dirender ulang dengan angka saldo/entitlement sebelum user menekan
    // simpan. Tidak ada AJAX, sama seperti halaman lain di modul ini.
    //
    // Route simpan memakai filter `csrf` secara eksplisit. Modul ini
    // sebelumnya hanya mengandalkan submit_token; untuk route yang menulis
    // ke ledger, CSRF Filter layak diaktifkan langsung di route-nya.
    // =====================================================================
    $routes->get('setor-tunai', 'KasBank::setorTunai');
    $routes->post('setor-tunai', 'KasBank::setorTunai', ['filter' => ['auth', 'csrf']]);
    $routes->post('setor-tunai/save', 'KasBank::saveSetorTunai', ['filter' => ['auth', 'csrf']]);

    $routes->get('penarikan-tunai', 'KasBank::penarikanTunai');
    $routes->post('penarikan-tunai', 'KasBank::penarikanTunai', ['filter' => ['auth', 'csrf']]);
    $routes->post('penarikan-tunai/save', 'KasBank::savePenarikanTunai', ['filter' => ['auth', 'csrf']]);
});

$routes->get('asset', 'Asset::index', ['filter' => 'auth']);
$routes->post('insert_asset', 'Asset::insert_asset', ['filter' => 'auth']);
$routes->post('update_asset', 'Asset::update_asset', ['filter' => 'auth']);
$routes->post('delete_asset', 'Asset::delete_asset', ['filter' => 'auth']);
$routes->get('export/asset', 'Asset::export_asset', ['filter' => 'auth']);
$routes->get('pulihkan_asset/(:num)', 'Asset::pulihkan_asset/$1', ['filter' => 'auth']);


//template_penilaian
$routes->get('template_penilaian', 'TemplatePenilaian::index', ['filter' => 'auth']);
$routes->post('insert_template_penilaian', 'TemplatePenilaian::insert', ['filter' => 'auth']);
$routes->post('update_template_penilaian', 'TemplatePenilaian::update', ['filter' => 'auth']);
$routes->post('delete_template_penilaian', 'TemplatePenilaian::delete', ['filter' => 'auth']);

//template_kpi
$routes->get('template_kpi', 'TemplateKPI::index', ['filter' => 'auth']);
$routes->get('template_grading', 'TemplateKPI::index2', ['filter' => 'auth']);
$routes->post('templatekpi/insert', 'TemplateKPI::insert', ['filter' => 'auth']);
$routes->post('templatekpi/update', 'TemplateKPI::update', ['filter' => 'auth']);
$routes->post('templatekpi/delete', 'TemplateKPI::delete', ['filter' => 'auth']);


//penilaian
$routes->get('penilaian', 'Penilaian::index', ['filter' => 'auth']);
$routes->post('insert_penilaian', 'Penilaian::insert_penilaian', ['filter' => 'auth']);
$routes->post('update_penilaian', 'Penilaian::update_penilaian', ['filter' => 'auth']);
$routes->post('delete_penilaian', 'Penilaian::delete_penilaian', ['filter' => 'auth']);
$routes->post('export_penilaian', 'Penilaian::export_penilaian', ['filter' => 'auth']);
$routes->get('penilaian/get_template_by_jabatan/(:num)', 'Penilaian::get_template_by_jabatan/$1');
$routes->get('penilaian/spv_kpi', 'Penilaian::spv_kpi_index', ['filter' => 'auth']);
$routes->post('penilaian/save_spv_kpi', 'Penilaian::save_spv_kpi', ['filter' => 'auth']);

//payroll
$routes->get('payroll', 'Payroll::index', ['filter' => 'auth']);
$routes->post('payroll/generate', 'Payroll::generateRegister', ['filter' => 'auth']);
$routes->post('payroll/update-register', 'Payroll::updateRegister', ['filter' => 'auth']);
$routes->post('payroll/insert', 'Payroll::insert', ['filter' => 'auth']);
$routes->post('payroll/update', 'Payroll::update', ['filter' => 'auth']);
$routes->post('payroll/delete', 'Payroll::delete', ['filter' => 'auth']);
$routes->post('payroll/lock', 'Payroll::lockPayroll', ['filter' => 'auth']);
$routes->post('payroll/unlock', 'Payroll::unlockPayroll', ['filter' => 'auth']);
$routes->post('payroll/bayar', 'Payroll::bayar', ['filter' => 'auth']);
$routes->post('payroll/batalkan-draft', 'Payroll::batalkanDraft', ['filter' => ['auth', 'csrf']]);

//penilaian kpi
$routes->get('penilaian_kpi', 'PenilaianKPI::index', ['filter' => 'auth']);
$routes->get('penilaian/kpi', 'PenilaianKPI::kpi_index', ['filter' => 'auth']);
$routes->get('penilaian/kpi/detail/(:num)', 'PenilaianKPI::kpi_detail/$1', ['filter' => 'auth']);
$routes->post('penilaian/kpi/save', 'PenilaianKPI::save_kualitas', ['filter' => 'auth']);
$routes->post('penilaian/kpi/save_daily', 'PenilaianKPI::save_manual_daily', ['filter' => 'auth']);
$routes->post('penilaian/kpi/save_customer_satisfaction', 'PenilaianKPI::save_customer_satisfaction', ['filter' => 'auth']);
$routes->post('penilaian/kpi/save_manager_manual', 'PenilaianKPI::save_manager_manual', ['filter' => 'auth']);

// Asset Master (Finance/Root/Direktur/Manager: 0,1,2,34)
$routes->get('penilaian/kpi/aset_master', 'PenilaianKPI::aset_master_index', ['filter' => 'auth']);
// Editor Target KPI (khusus Admin Root — guard di Controller TargetKpi)
$routes->group('penilaian/kpi/target', ['filter' => 'auth'], function ($routes) {
    $routes->get('/', 'TargetKpi::index');
    $routes->post('simpan', 'TargetKpi::simpan');
    $routes->post('hapus', 'TargetKpi::hapus');
});
$routes->post('penilaian/kpi/aset_master/insert', 'PenilaianKPI::aset_master_insert', ['filter' => 'auth']);
$routes->post('penilaian/kpi/aset_master/update', 'PenilaianKPI::aset_master_update', ['filter' => 'auth']);
$routes->post('penilaian/kpi/aset_master/toggle', 'PenilaianKPI::aset_master_toggle', ['filter' => 'auth']);
$routes->post('penilaian/kpi/aset_master/delete', 'PenilaianKPI::aset_master_delete', ['filter' => 'auth']);

// Kontrol Aset (SPV: 40)
$routes->get('penilaian/kpi/kontrol_aset', 'PenilaianKPI::kontrol_aset_index', ['filter' => 'auth']);
$routes->post('penilaian/kpi/kontrol_aset/save', 'PenilaianKPI::kontrol_aset_save', ['filter' => 'auth']);
$routes->post('penilaian/kpi/kontrol_aset/finalize', 'PenilaianKPI::kontrol_aset_finalize', ['filter' => 'auth']);
$routes->post('penilaian/kpi/kontrol_aset/reopen', 'PenilaianKPI::kontrol_aset_reopen', ['filter' => 'auth']);
$routes->get('penilaian/absen', 'PenilaianKPI::penilaian_absen', ['filter' => 'auth']);
$routes->post('penilaian/absen/save', 'PenilaianKPI::save_absen', ['filter' => 'auth']);

// Customer Satisfaction (Kepala Toko input review Google Maps, SPV lihat area)
$routes->get('penilaian/customer_satisfaction', 'CustomerSatisfaction::index', ['filter' => 'auth']);
$routes->post('penilaian/customer_satisfaction/save', 'CustomerSatisfaction::save', ['filter' => 'auth']);

$routes->get('penilaian-kpi/attendance-input', 'PenilaianKPI::attendance_input', ['filter' => 'auth']);
$routes->post('penilaian-kpi/attendance-save', 'PenilaianKPI::attendance_save', ['filter' => 'auth']);

$routes->post('insert_penilaian_KPI', 'PenilaianKPI::insert_penilaian', ['filter' => 'auth']);
$routes->post('update_penilaian_KPI', 'PenilaianKPI::update_penilaian', ['filter' => 'auth']);
$routes->post('delete_penilaian_KPI', 'PenilaianKPI::delete_penilaian', ['filter' => 'auth']);
$routes->post('export_penilaian_KPI', 'PenilaianKPI::export_penilaian', ['filter' => 'auth']);
$routes->post('export_riwayat_garding', 'PenilaianKPI::export_penilaian_detail', ['filter' => 'auth']);
$routes->get('riwayat_penilaian_KPI', 'PenilaianKPI::index_riwayat', ['filter' => 'auth']);

$routes->get('penilaian_kinerja', 'PenilaianKPI::penilaian_kinerja', ['filter' => 'auth']);

// KPI Saya — read-only, hanya skor KPI milik pegawai cabang yang login.
$routes->get('kpi_saya', 'PenilaianKPI::kpi_saya', ['filter' => 'auth']);

$routes->get('gaji', 'PenilaianKPI::gaji', ['filter' => 'auth']);

$routes->get('penilaian/slip_gaji/(:num)', 'PenilaianKPI::slip_gaji/$1', ['filter' => 'auth']);

//riwayat penyusutan asset
$routes->get('riwayat_penyusutan_asset', 'RiwayatPenyusutanAsset::index', ['filter' => 'auth']);

//cronjob
$routes->get('penyusutan_cronjob', 'Asset::prosesPenyusutan');

//kategori asset
$routes->get('kategori_asset', 'KategoriAsset::index', ['filter' => 'auth']);
$routes->post('insert_kategori_asset', 'KategoriAsset::insert', ['filter' => 'auth']);
$routes->post('update_kategori_asset', 'KategoriAsset::udpatekategori', ['filter' => 'auth']);
$routes->post('delete_kategori_asset', 'KategoriAsset::deletekategori', ['filter' => 'auth']);

//template Jurnal Asset
$routes->get('template_jurnal_asset', 'TemplateJurnalAsset::index', ['filter' => 'auth']);
$routes->post('insert_template_jurnal_asset', 'TemplateJurnalAsset::insert', ['filter' => 'auth']);
$routes->post('delete_template_jurnal', 'TemplateJurnalAsset::delete', ['filter' => 'auth']);

//pembayaran hutang
$routes->get('riwayat_pembayaran_hutang', 'PembayaranHutang::riwayat_pembayaran', ['filter' => 'auth']);
$routes->get('daftar_tagihan', 'PembayaranHutang::daftar_tagihan', ['filter' => 'auth']);
$routes->get('umur_hutang', 'PembayaranHutang::umur_hutang', ['filter' => 'auth']);
$routes->post('update_cicilan_hutang', 'PembayaranHutang::insert_cicilan', ['filter' => 'auth']);
$routes->post('export_riwayat_cicilan', 'PembayaranHutang::export_riwayat_cicilan', ['filter' => 'auth']);
$routes->post('export_umur_hutang', 'PembayaranHutang::export_umur_hutang', ['filter' => 'auth']);
$routes->post('export_daftar_hutang', 'PembayaranHutang::export_daftar_hutang', ['filter' => 'auth']);


//bundle
$routes->get('bundle', 'Bundle::index',  ['filter' => 'auth']);
$routes->get('input_bundle', 'Bundle::input',  ['filter' => 'auth']);
$routes->post('insert_bundle', 'Bundle::insert',  ['filter' => 'auth']);
$routes->get('edit_bundle/(:num)', 'Bundle::edit/$1',  ['filter' => 'auth']);
$routes->post('update_bundle', 'Bundle::update',  ['filter' => 'auth']);
$routes->post('delete_bundle', 'Bundle::delete',  ['filter' => 'auth']);

//Piutang
$routes->get('piutang', 'Piutang::index',  ['filter' => 'auth']);
$routes->post('input_piutang', 'Piutang::insert',  ['filter' => 'auth']);
$routes->get('riwayat_pembayaran_piutang', 'Piutang::riwayat_pembayaran_piutang',  ['filter' => 'auth']);
$routes->get('daftar_piutang', 'Piutang::daftar_tagihan',  ['filter' => 'auth']);
$routes->post('update_cicilan_piutang', 'Piutang::bayar_piutang',  ['filter' => 'auth']);
$routes->post('export_riwayat_ciputang', 'Piutang::export_riwayat_piutang',  ['filter' => 'auth']);
$routes->post('export_daftar_piutang', 'Piutang::export_daftar_piutang',  ['filter' => 'auth']);
$routes->get('umur_piutang', 'Piutang::umur_piutang',  ['filter' => 'auth']);
$routes->post('export_aging_piutang', 'Piutang::export_aging_piutang',  ['filter' => 'auth']);

//Hutang Piutang (modul terpusat)
$routes->get('hutangpiutang/dashboard', 'HutangPiutang::dashboard', ['filter' => 'auth']);
$routes->get('hutangpiutang/piutang', 'HutangPiutang::piutang', ['filter' => 'auth']);
$routes->get('hutangpiutang/hutang', 'HutangPiutang::hutang', ['filter' => 'auth']);
$routes->get('hutangpiutang/riwayat', 'HutangPiutang::riwayat', ['filter' => 'auth']);
$routes->get('hutangpiutang/form', 'HutangPiutang::form', ['filter' => 'auth']);
$routes->post('hutangpiutang/store', 'HutangPiutang::store', ['filter' => 'auth']);
$routes->get('hutangpiutang/detail/(:num)', 'HutangPiutang::detail/$1', ['filter' => 'auth']);
$routes->post('hutangpiutang/ubah-jatuh-tempo', 'HutangPiutang::ubahJatuhTempo', ['filter' => ['auth', 'csrf']]);
$routes->post('hutangpiutang/bayar', 'HutangPiutang::bayar', ['filter' => 'auth']);
$routes->post('hutangpiutang/kompensasi', 'HutangPiutang::kompensasi', ['filter' => 'auth']);
// Pelunasan legacy: settle TANPA pembayaran (tidak ada jurnal / movement kas-bank).
$routes->post('hutangpiutang/tandai-lunas-legacy', 'HutangPiutang::tandaiLunasLegacy', ['filter' => 'auth']);
$routes->post('hutangpiutang/batalkan-lunas-legacy', 'HutangPiutang::batalkanLunasLegacy', ['filter' => 'auth']);
$routes->get('hutangpiutang/cetak/(:num)', 'HutangPiutang::cetak/$1', ['filter' => 'auth']);

// =====================================================================
// TUTUP KASIR
// ---------------------------------------------------------------------
// `tutup` MEMERIKSA auth + CSRF. Alasannya, bukan sekadar formalitas:
//   - endpoint ini menulis angka SALDO AWAL laci besok, jadi harus milik
//     kasir yang login;
//   - tanpa CSRF, request sah bisa di-replay atau dipaksa dari halaman lain,
//     sehingga closing bisa dibuat tanpa pengetahuan kasir;
//   - Global CSRF dimatikan di Config/Filters.php, jadi per-route adalah
//     satu-satunya mekanisme yang tersedia tanpa mengubah perilaku seluruh
//     aplikasi.
//
// Pola `['filter' => ['auth', 'csrf']]` ini sama dengan route Setor/Tarik
// di modul Kas & Bank (lihat blok `setor-tunai/save` di file ini).
// AuthFilter TIDAK diubah secara global — cukup per-route.
//
// `cetak_tutup_kasir` juga wajib auth: tanpa itu, PDF closing (laci +
// transfer + selisih) terbuka untuk siapa pun yang menebak id. Pembatasan
// unit sudah ada di `ModelTutupKasir::getById()` dan tidak diubah di sini.
// =====================================================================
$routes->get('tutup_kasir', 'TutupKasir::index',  ['filter' => 'auth']);
$routes->get('cetak-tutup-kasir/(:num)', 'TutupKasir::cetak_tutup_kasir/$1', ['filter' => 'auth']);
$routes->post('tutupkasir/tutup', 'TutupKasir::tutup', ['filter' => ['auth', 'csrf']]);
$routes->get('kasir_bulanan', 'TutupKasir::kasirbulanan',  ['filter' => 'auth']);

$routes->get('omset_bulanan', 'TutupKasir::omsetbulanan',  ['filter' => 'auth']);
$routes->get('omset_bulanan/arus_kas', 'TutupKasir::arusKasHarian', ['filter' => 'auth']);
$routes->get('omset_bulanan/value_harian', 'TutupKasir::valueHarian', ['filter' => 'auth']);

$routes->get('asset_berjalan', 'TutupKasir::assetberjalan',  ['filter' => 'auth']);
$routes->post('asset_berjalan', 'TutupKasir::assetberjalan', ['filter' => ['auth', 'csrf']]);
$routes->get('asset_berjalan/detail-pengeluaran', 'TutupKasir::detailPengeluaran', ['filter' => 'auth']);

//nama handphone
$routes->get('namahandphone', 'NamaHandphone::index', ['filter' => 'auth']);
$routes->post('insert_namahandphone', 'NamaHandphone::insertNamaHandphone', ['filter' => 'auth']);
$routes->post('update_namahandphone', 'NamaHandphone::udpateNamaHandphone', ['filter' => 'auth']);
$routes->post('delete_namahandphone', 'NamaHandphone::deleteNamaHandphone', ['filter' => 'auth']);
$routes->get('nama_handphone/export', 'NamaHandphone::export_handphone', ['filter' => 'auth']);
$routes->post('nama_handphone/import', 'NamaHandphone::import_handphone', ['filter' => 'auth']);
//Digital Marketing — Dashboard Content Management (KPI Multimedia/Creative)
$routes->group('konten', ['filter' => 'auth'], function ($routes) {
    $routes->get('dashboard', 'Konten::dashboard');
    $routes->get('/', 'Konten::index');
    $routes->get('dt', 'Konten::dt');
    $routes->get('tambah', 'Konten::form');
    $routes->get('edit/(:num)', 'Konten::form/$1');
    $routes->get('detail/(:num)', 'Konten::detail/$1');
    $routes->get('delete/(:num)', 'Konten::hapus/$1');
    $routes->post('simpan', 'Konten::simpan');
    $routes->post('status', 'Konten::setStatus');
    $routes->post('qc', 'Konten::qc');
    $routes->post('brief/verdict', 'Konten::brief_verdict');
    $routes->get('channel', 'Konten::channel');
    $routes->post('channel/simpan', 'Konten::channel_simpan');
    $routes->post('channel/hapus', 'Konten::channel_hapus');
    $routes->get('campaigns', 'Konten::campaigns');
    $routes->post('campaign/simpan', 'Konten::campaign_simpan');
    $routes->post('campaign/hapus', 'Konten::campaign_hapus');
    $routes->get('improvements', 'Konten::improvements');
    $routes->post('improvement/simpan', 'Konten::improvement_simpan');
    $routes->post('improvement/status', 'Konten::improvement_status');
    $routes->post('improvement/hapus', 'Konten::improvement_hapus');
});

// Social Media KPI
$routes->group('sosial', ['filter' => 'auth'], function ($routes) {
    $routes->get('kpi', 'Sosial::kpi');
    $routes->get('account', 'Sosial::account');
    $routes->post('account/simpan', 'Sosial::account_simpan');
    $routes->post('account/toggle', 'Sosial::account_toggle');
    $routes->post('account/hapus', 'Sosial::account_hapus');
    $routes->get('target', 'Sosial::target');
    $routes->post('target/simpan', 'Sosial::target_simpan');
    $routes->post('target/hapus', 'Sosial::target_hapus');
});

// Marketing Digital (KPI Kepala Divisi)
$routes->group('marketing', ['filter' => 'auth'], function ($routes) {
    $routes->get('', 'Marketing::index');
    $routes->get('rekap', 'Marketing::rekap');
    $routes->post('rekap/simpan', 'Marketing::rekap_simpan');
    $routes->get('leads', 'Marketing::leads');
    $routes->post('leads/simpan', 'Marketing::leads_simpan');
    $routes->post('leads/status', 'Marketing::leads_status');
    $routes->post('leads/hapus', 'Marketing::leads_hapus');
    $routes->get('search_service', 'Marketing::search_service');
    $routes->get('ads_performa', 'Marketing::ads_performa');
    $routes->post('ads_performa/simpan', 'Marketing::ads_performa_simpan');
    $routes->post('ads_performa/hapus', 'Marketing::ads_performa_hapus');
    $routes->get('laporan', 'Marketing::laporan');
    $routes->get('campaign', 'Marketing::campaign');
    $routes->post('campaign/simpan', 'Marketing::campaign_simpan');
    $routes->post('campaign/hapus', 'Marketing::campaign_hapus');
});

$routes->post('api/kommo/webhook', 'KommoWebhook::handle');

// Jalur internal baca-saja untuk CRM. Tidak memakai session ERP dan setiap
// permintaan wajib membawa signature HMAC.
$routes->get('api/crm/lead-summary', 'CrmLeadBridge::leadSummary');
$routes->get('api/crm/lead-list', 'CrmLeadBridge::leadList');
$routes->get('api/crm/lead-list', 'CrmLeadBridge::leadList');
$routes->get('api/crm/price-catalog', 'CrmLeadBridge::priceCatalog');
$routes->get('api/crm/service-summary', 'CrmLeadBridge::serviceSummary');
$routes->get('api/crm/service-search', 'CrmLeadBridge::serviceSearch');
$routes->get('api/customer-chat/invoice-progress', 'CustomerChatInvoiceBridge::progress');

//Barang Rusak1
$routes->get('barang_rusak', 'BarangRusak::index', ['filter' => 'auth']);
$routes->get('input_barang_rusak', 'BarangRusak::input', ['filter' => 'auth']);

$routes->post('insert_barang_rusak', 'BarangRusak::insert_barang_rusak', ['filter' => 'auth']);

//penilaian kpi
$routes->get('key_performance', 'KeyPerformance::index', ['filter' => 'auth']);
$routes->post('insert_penilaian_Key', 'KeyPerformance::insert_penilaian', ['filter' => 'auth']);
$routes->post('update_penilaian_Key', 'KeyPerformance::update_penilaian', ['filter' => 'auth']);
$routes->post('delete_penilaian_KPI', 'KeyPerformance::delete_penilaian', ['filter' => 'auth']);

$routes->get('ai-os/chat', 'AiOsChat::enter', ['filter' => 'auth']);
