<?php

namespace Tests;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Regresi alur "Tambah Produk Baru" di /pembelian.
 *
 * Dulu modal memakai POST + redirect penuh ke /pembelian, sehingga produk
 * yang sudah dipilih di tabel nota hilang setiap kali menyimpan produk baru.
 * Endpoint harus mengembalikan JSON untuk request AJAX agar halaman tidak
 * reload, dan tetap redirect untuk request non-AJAX.
 */
final class PembelianTambahProdukAjaxTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const URI = 'insert_produk';

    // BaseController memuat notifikasi stok/service saat request masuk, jadi
    // tabel pendukung itu ikut dibuat minimal supaya test tidak menyentuh
    // tabel nyata.
    private const TABEL = [
        'kategori', 'barang', 'stok_barang', 'service', 'pelanggan',
        'akun', 'jabatan', 'unit',
    ];

    protected $db;
    private string $prefixAsli = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = \Config\Database::connect();
        $this->prefixAsli = (string) $this->db->DBPrefix;
        $this->db->setPrefix('');

        foreach (self::TABEL as $tabel) {
            $this->db->query('DROP TABLE IF EXISTS ' . $tabel);
        }

        $this->db->query('CREATE TABLE kategori (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            idkategori VARCHAR(20) NULL,
            nama_kategori VARCHAR(100) NULL,
            `delete` INT NULL DEFAULT 0,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB');

        $this->db->query('CREATE TABLE barang (
            idbarang INT UNSIGNED NOT NULL AUTO_INCREMENT,
            kode_barang VARCHAR(64) NULL,
            nama_barang VARCHAR(255) NULL,
            harga BIGINT NULL DEFAULT 0,
            harga_beli BIGINT NULL DEFAULT 0,
            input VARCHAR(100) NULL,
            idkategori INT NULL,
            id_sub_kategori INT NULL,
            imei VARCHAR(64) NULL,
            stok_minimum INT NULL DEFAULT 0,
            jenis_hp VARCHAR(100) NULL,
            internal VARCHAR(100) NULL,
            warna VARCHAR(64) NULL,
            status VARCHAR(2) NULL,
            status_barang VARCHAR(2) NULL,
            status_ppn VARCHAR(2) NULL,
            nama_barang_id INT NULL,
            deleted VARCHAR(2) NULL DEFAULT \'0\',
            PRIMARY KEY (idbarang)
        ) ENGINE=InnoDB');

        $this->db->query(
            "INSERT INTO kategori (id, idkategori, nama_kategori, `delete`)
             VALUES (3, 'SP', 'Sparepart', 0)"
        );

        // Nota pembelian memakai kode berurutan per kategori.
        $this->db->query(
            "INSERT INTO barang (kode_barang, nama_barang, harga, harga_beli, idkategori, deleted)
             VALUES ('SP01', 'LCD Lama', 200000, 150000, 3, '0')"
        );

        $this->db->query('CREATE TABLE stok_barang (
            idbarang INT NULL,
            id_unit INT NULL,
            stok_akhir REAL NULL DEFAULT 0,
            stok_minimum REAL NULL DEFAULT 0,
            aktif_unit INT NULL DEFAULT 1
        ) ENGINE=InnoDB');

        $this->db->query('CREATE TABLE pelanggan (
            id_pelanggan INT UNSIGNED NOT NULL AUTO_INCREMENT,
            nama VARCHAR(150) NULL,
            PRIMARY KEY (id_pelanggan)
        ) ENGINE=InnoDB');

        $this->db->query('CREATE TABLE unit (
            idunit INT UNSIGNED NOT NULL AUTO_INCREMENT,
            NAMA_UNIT VARCHAR(150) NULL,
            PRIMARY KEY (idunit)
        ) ENGINE=InnoDB');

        $this->db->query('CREATE TABLE service (
            idservice INT UNSIGNED NOT NULL AUTO_INCREMENT,
            pelanggan_id_pelanggan INT NULL,
            unit_idunit INT NULL,
            status_service INT NULL,
            status_proses INT NULL,
            created_at DATETIME NULL,
            tanggal_selesai DATE NULL,
            tanggal_bisa_diambil DATE NULL,
            PRIMARY KEY (idservice)
        ) ENGINE=InnoDB');

        $this->db->query('CREATE TABLE jabatan (
            ID_JABATAN INT UNSIGNED NOT NULL AUTO_INCREMENT,
            NAMA_JABATAN VARCHAR(100) NULL,
            ROLES_JABATAN TEXT NULL,
            PRIMARY KEY (ID_JABATAN)
        ) ENGINE=InnoDB');

        $this->db->query('CREATE TABLE akun (
            ID_AKUN INT UNSIGNED NOT NULL AUTO_INCREMENT,
            ID_UNIT INT NULL,
            ID_JABATAN INT NULL,
            NAMA_AKUN VARCHAR(150) NULL,
            PRIMARY KEY (ID_AKUN)
        ) ENGINE=InnoDB');

        $this->db->query(
            "INSERT INTO akun (ID_AKUN, ID_UNIT, ID_JABATAN, NAMA_AKUN)
             VALUES (43, 1, 1, 'Kasir Satu')"
        );
        $this->db->query(
            "INSERT INTO jabatan (ID_JABATAN, NAMA_JABATAN, ROLES_JABATAN)
             VALUES (1, 'Kasir', '[]')"
        );
    }

    protected function tearDown(): void
    {
        foreach (self::TABEL as $tabel) {
            $this->db->query('DROP TABLE IF EXISTS ' . $tabel);
        }

        $this->db->close();
        $this->db->setPrefix($this->prefixAsli);
        parent::tearDown();
    }

    private function inputProduk(): array
    {
        return [
            'nama_barang'   => 'Kabel Charger',
            'kategori'      => 'Sparepart',
            'kondisi'       => '0',
            'harga'         => '25.000',
            'harga_beli'    => '15.000',
            'imei'          => '',
            'type'          => '',
            'size'          => '',
            'warna'         => 'Hitam',
            'stok_minimum'  => '0',
            'status_ppn'    => '0',
            'input_by'      => 'Kasir Satu',
        ];
    }

    private function sesi(): self
    {
        return $this->withSession([
            'logged_in'  => true,
            'ID_AKUN'    => 43,
            'ID_UNIT'    => 1,
            'ID_JABATAN' => 1,
        ]);
    }

    public function testRequestAjaxMengembalikanJsonProdukBaru(): void
    {
        $result = $this->sesi()
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post(self::URI, $this->inputProduk());

        $result->assertStatus(200);

        $json = json_decode((string) $result->getJSON(), true);

        $this->assertIsArray($json, 'insert_produk harus mengembalikan JSON untuk AJAX');
        $this->assertTrue($json['success'] ?? false, 'simpan produk harus sukses');
        $this->assertSame('Kabel Charger', $json['data']['nama'] ?? null);
        $this->assertSame('SP02', $json['data']['kode'] ?? null, 'kode barang melanjutkan urutan kategori');
        $this->assertSame(25000, $json['data']['harga'] ?? null);
        $this->assertSame(15000, $json['data']['harga_beli'] ?? null);
        $this->assertSame('Sparepart', $json['data']['kategori'] ?? null);
        $this->assertGreaterThan(0, (int) ($json['data']['id'] ?? 0));

        $this->assertSame(
            'Kabel Charger',
            $this->db->table('barang')->where('idbarang', (int) $json['data']['id'])->get()->getRow()->nama_barang
        );
    }

    public function testRequestNonAjaxTetapRedirectKePembelian(): void
    {
        $result = $this->sesi()->post(self::URI, $this->inputProduk());

        $result->assertRedirect();
        $this->assertStringEndsWith('/pembelian', $result->getRedirectUrl());
    }
}
