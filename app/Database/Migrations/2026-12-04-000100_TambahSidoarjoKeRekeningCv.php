<?php

namespace App\Database\Migrations;

use App\Services\Finance\EntitlementPolicyService;
use CodeIgniter\Database\Migration;
use RuntimeException;

/**
 * Hak pakai rekening CV (bank_idbank=2) untuk Unit 6 Sidoarjo.
 *
 * Latar: cabang Sidoarjo dibuka setelah M1-M4 dan memakai rekening bersama
 * yang sama dengan Probolinggo/Jember. Baris alokasi biasanya dibuat Finance
 * lewat form "Jatah cabang", tetapi policy resmi juga harus menyebut unit itu
 * supaya `EntitlementPolicyService::guardEntitlementSensif()` tidak menolak
 * transaksi karena drift data vs policy.
 *
 * Yang SENGAJA TIDAK dilakukan:
 *   - TIDAK menimpa nominal alokasi yang sudah ada. Nominal adalah keputusan
 *     Finance; migrasi hanya memastikan baris entitlementnya ada.
 *   - TIDAK mengubah saldo_awal_kas_bank, transaksi_kas_bank, atau jurnal.
 *   - TIDAK membuat master unit. Kalau Unit 6 belum ada, migrasi dilewati dan
 *     dicatat — master data tidak dikarang.
 *
 * Idempoten: dijalankan dua kali menghasilkan data yang sama.
 */
class TambahSidoarjoKeRekeningCv extends Migration
{
    private const IDBANK = '2';
    private const UNIT_ID = 6;

    public function up()
    {
        if (! $this->db->tableExists('akun_kas_bank') || ! $this->db->tableExists('alokasi_saldo_kas_bank')) {
            log_message('info', '[TambahSidoarjoKeRekeningCv] tabel belum ada — dilewati.');

            return;
        }

        $akunId = $this->akunCv();

        if (! $this->db->tableExists('unit')) {
            throw new RuntimeException(
                'Migration dihentikan: tabel unit tidak ada, tidak bisa memvalidasi Unit 6 Sidoarjo.'
            );
        }

        $unit = $this->db->table('unit')
            ->select('idunit')
            ->where('idunit', self::UNIT_ID)
            ->get()
            ->getRow();

        if ($unit === null) {
            log_message('info', '[TambahSidoarjoKeRekeningCv] Unit 6 belum ada di master — dilewati.');

            return;
        }

        $existing = $this->db->table('alokasi_saldo_kas_bank')
            ->select('id')
            ->where('akun_kas_bank_id', $akunId)
            ->where('unit_id', self::UNIT_ID)
            ->get()
            ->getRow();

        if ($existing === null) {
            $this->db->table('alokasi_saldo_kas_bank')->insert([
                'akun_kas_bank_id' => $akunId,
                'unit_id'          => self::UNIT_ID,
                'nominal'          => 0,
                'keterangan'       => 'Hak pakai rekening CV untuk Unit 6 Sidoarjo sesuai mapping resmi. '
                    . 'Nominal 0 = belum ada saldo yang dialokasikan, BUKAN tanpa hak.',
                'created_at'       => date('Y-m-d H:i:s'),
            ]);
        }

        $policy = new EntitlementPolicyService();

        if (! $policy->selarasDenganPolicy($akunId)) {
            throw new RuntimeException(
                'Migration GAGAL: entitlement rekening CV belum selaras dengan mapping resmi Finance. '
                . implode('; ', $policy->ringkasanDrift($akunId))
            );
        }
    }

    public function down()
    {
        // Baris entitlement tidak dihapus: menghapusnya akan mencabut hak pakai
        // rekening yang sudah dipakai transaksi. Rollback harus lewat keputusan
        // Finance, bukan tebakan migrasi.
    }

    /** Resolve akun dari bank_idbank: idakun_kas_bank berbeda antar dump. */
    private function akunCv(): int
    {
        $rows = $this->db->table('akun_kas_bank')
            ->select('idakun_kas_bank')
            ->where('tipe', 'BANK')
            ->where('bank_idbank', self::IDBANK)
            ->orderBy('idakun_kas_bank', 'ASC')
            ->get()
            ->getResultArray();

        if ($rows === []) {
            throw new RuntimeException(
                'Migration dihentikan: tidak ada rekening BANK dengan bank_idbank=' . self::IDBANK . ' (CV).'
            );
        }

        if (count($rows) > 1) {
            throw new RuntimeException(
                'Migration dihentikan: ada lebih dari satu rekening BANK dengan bank_idbank=' . self::IDBANK . '. '
                . 'Peta rekening ambigu — migration tidak memilih salah satu.'
            );
        }

        return (int) $rows[0]['idakun_kas_bank'];
    }
}
