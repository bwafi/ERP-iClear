<?php

namespace Tests;

use CodeIgniter\Test\CIUnitTestCase;

class InvoiceInternalTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        helper(['terbilang', 'invoice_internal']);
    }

    /** @return array<string,mixed> */
    private function data(): array
    {
        return [
            'nama_usaha'        => 'CV. ICLEAR DIGITAL SOLUSI',
            'alamat_usaha'      => 'Jl. Hos Cokroaminoto No.06, Probolinggo',
            'telp_usaha'        => '085183270910',
            'unit_nama'         => 'ICLEAR Banyuwangi',
            'unit_alamat'       => 'Banyuwangi, Jawa Timur',
            'periode'           => '2026-09',
            'invoice_no'        => 'INT/202609/BWI',
            'invoice_date'      => '2026-10-01',
            'royalti'           => 28000000,
            'gaji_cabang_total' => 10000000,
            'gaji_cabang'       => [
                ['nama' => 'Arya', 'nominal' => 6000000, 'komponen' => [
                    ['nama' => 'Gaji Pokok', 'nominal' => 4000000],
                    ['nama' => 'Tunjangan Kinerja', 'nominal' => 1500000],
                    ['nama' => 'Lembur', 'nominal' => 500000],
                ]],
                ['nama' => 'Adji', 'nominal' => 4000000, 'komponen' => [
                    ['nama' => 'Gaji Pokok', 'nominal' => 3000000],
                    ['nama' => 'Penyesuaian payroll', 'nominal' => 1000000],
                ]],
            ],
            'ho_total'          => 7000000,
            'ho_employees'      => [
                [
                    'nama' => 'Huda HO', 'nominal' => 3000000,
                    'komponen' => [
                        ['nama' => 'Gaji Pokok', 'nominal' => 1800000],
                        ['nama' => 'Tunjangan Kinerja', 'nominal' => 1200000],
                    ],
                ],
                [
                    'nama' => 'Fahri HO', 'nominal' => 4000000,
                    'komponen' => [
                        ['nama' => 'Gaji Pokok', 'nominal' => 2500000],
                        ['nama' => 'Penyesuaian payroll', 'nominal' => 1500000],
                    ],
                ],
            ],
            'unit_trial'        => false,
            'finance_nama'      => 'Ira Kurniawati',
            'manager_nama'      => 'Nurul Huda',
            'bank' => [
                'nama'      => 'BCA',
                'norek'     => '039-377-8773',
                'atas_nama' => 'ICLEAR DIGITAL SOLUSI CV',
            ],
            'catatan' => 'Tagihan internal untuk pengelolaan cabang.',
        ];
    }

    public function testHoEmployeesGlobalDibagiDivisor(): void
    {
        $dist = [
            'employees' => [
                [
                    'nama' => 'Huda', 'perkiraan_gaji' => 3000000, 'gaji_dipotong' => 0,
                    'divisor' => 3, 'scope' => 'global', 'wilayah_unit_ids' => [],
                    'components' => [
                        ['component_code' => 'GAJI_POKOK', 'component_name' => 'Gaji Pokok', 'amount' => 1500000],
                        ['component_code' => 'TUNJANGAN_KINERJA', 'component_name' => 'Tunjangan Kinerja', 'amount' => 1500000],
                    ],
                ],
                [
                    'nama' => 'Fahri', 'perkiraan_gaji' => 1500000, 'gaji_dipotong' => 0,
                    'divisor' => 3, 'scope' => 'global', 'wilayah_unit_ids' => [],
                    'components' => [
                        ['component_code' => 'GAJI_POKOK', 'component_name' => 'Gaji Pokok', 'amount' => 900000],
                        ['component_code' => 'TUNJANGAN_KINERJA', 'component_name' => 'Tunjangan Kinerja', 'amount' => 600000],
                    ],
                ],
            ],
        ];

        $this->assertSame([
            [
                'nama' => 'Huda', 'nominal' => 1000000,
                'komponen' => [
                    ['nama' => 'Gaji Pokok', 'nominal' => 500000],
                    ['nama' => 'Tunjangan Kinerja', 'nominal' => 500000],
                ],
            ],
            [
                'nama' => 'Fahri', 'nominal' => 500000,
                'komponen' => [
                    ['nama' => 'Gaji Pokok', 'nominal' => 300000],
                    ['nama' => 'Tunjangan Kinerja', 'nominal' => 200000],
                ],
            ],
        ], invoice_ho_employees($dist, 5, 1500000));
    }

    public function testHoEmployeesSpvHanyaUnitWilayahnya(): void
    {
        $dist = [
            'employees' => [
                [
                    'nama' => 'Ira', 'perkiraan_gaji' => 2000000, 'gaji_dipotong' => 0,
                    'divisor' => 2, 'scope' => 'wilayah', 'wilayah_unit_ids' => [3, 4],
                    'components' => [
                        ['component_code' => 'GAJI_POKOK', 'component_name' => 'Gaji Pokok', 'amount' => 2000000],
                    ],
                ],
            ],
        ];

        $row = invoice_ho_employees($dist, 3, 1000000)[0];
        $this->assertSame('Ira', $row['nama']);
        $this->assertSame(1000000, $row['nominal']);
        $this->assertSame('Gaji Pokok', $row['komponen'][0]['nama']);
        $this->assertSame(1000000, $row['komponen'][0]['nominal']);
        $this->assertSame([], invoice_ho_employees($dist, 5, 1000000), 'SPV bukan wilayah unit 5');
    }

    public function testHoEmployeesKosongBilaUnitTidakMenanggung(): void
    {
        $dist = [
            'employees' => [
                ['nama' => 'Huda', 'perkiraan_gaji' => 3000000, 'gaji_dipotong' => 0, 'divisor' => 3, 'scope' => 'global', 'wilayah_unit_ids' => []],
            ],
        ];

        $this->assertSame([], invoice_ho_employees($dist, 5, 0), 'unit trial tidak menanggung HO');
    }

    public function testHoEmployeesDisesuaikanKeTotalUnit(): void
    {
        $dist = [
            'employees' => [
                [
                    'nama' => 'Huda', 'perkiraan_gaji' => 3000000, 'gaji_dipotong' => 0,
                    'divisor' => 3, 'scope' => 'global', 'wilayah_unit_ids' => [],
                    'components' => [
                        ['component_code' => 'GAJI_POKOK', 'component_name' => 'Gaji Pokok', 'amount' => 3000000],
                    ],
                ],
                [
                    'nama' => 'Fahri', 'perkiraan_gaji' => 1500000, 'gaji_dipotong' => 0,
                    'divisor' => 3, 'scope' => 'global', 'wilayah_unit_ids' => [],
                    'components' => [
                        ['component_code' => 'GAJI_POKOK', 'component_name' => 'Gaji Pokok', 'amount' => 1500000],
                    ],
                ],
            ],
        ];

        $rows = invoice_ho_employees($dist, 5, 1600000);

        $this->assertSame(1600000, array_sum(array_column($rows, 'nominal')));

        // Nominal tiap karyawan harus sama dengan jumlah komponennya.
        foreach ($rows as $row) {
            $this->assertSame($row['nominal'], array_sum(array_column($row['komponen'], 'nominal')), $row['nama']);
        }

        $akhir = $rows[array_key_last($rows)];
        $this->assertSame('Penyesuaian payroll', end($akhir['komponen'])['nama']);
    }

    public function testHoEmployeesSelisihPembulatanTidakMengubahGajiPokok(): void
    {
        $dist = [
            'employees' => [
                [
                    'nama' => 'Huda', 'perkiraan_gaji' => 3000000, 'gaji_dipotong' => 0,
                    'divisor' => 3, 'scope' => 'global', 'wilayah_unit_ids' => [],
                    'components' => [
                        ['component_code' => 'GAJI_POKOK', 'component_name' => 'Gaji Pokok', 'amount' => 3000000],
                    ],
                ],
                [
                    'nama' => 'Fahri', 'perkiraan_gaji' => 1500000, 'gaji_dipotong' => 0,
                    'divisor' => 3, 'scope' => 'global', 'wilayah_unit_ids' => [],
                    'components' => [
                        ['component_code' => 'GAJI_POKOK', 'component_name' => 'Gaji Pokok', 'amount' => 1500000],
                    ],
                ],
            ],
        ];

        $rows = invoice_ho_employees($dist, 5, 1500001);
        $akhir = $rows[array_key_last($rows)];

        $this->assertSame(1500001, array_sum(array_column($rows, 'nominal')));
        $this->assertSame($akhir['nominal'], array_sum(array_column($akhir['komponen'], 'nominal')));
        $this->assertSame(500000, $akhir['komponen'][0]['nominal'], 'Gaji Pokok tidak boleh jadi 499.999');
        $this->assertSame('Penyesuaian payroll', end($akhir['komponen'])['nama']);
        $this->assertSame(1, end($akhir['komponen'])['nominal']);
    }

    /** Aktual payroll 1 rupiah di bawah perkiraan tidak boleh memotong Gaji Pokok. */
    public function testHoEmployeesAktualMinusSatuTetapGajiPokokPenuh(): void
    {
        $dist = [
            'pribadi_unit_id' => 1,
            'employees'       => [[
                'nama' => 'Syahroni', 'perkiraan_gaji' => 1800000, 'gaji_dipotong' => 1799997,
                'gaji_dibebankan' => 1799997, 'placement' => 0,
                'divisor' => 3, 'scope' => 'global', 'wilayah_unit_ids' => [],
                'components' => [
                    ['component_code' => 'GAJI_POKOK', 'component_name' => 'Gaji Pokok', 'amount' => 1500000],
                    ['component_code' => 'TUNJANGAN_KINERJA', 'component_name' => 'Tunjangan Kinerja', 'amount' => 300000],
                ],
            ]],
        ];

        $row = invoice_ho_employees($dist, 3, 599999)[0];

        $this->assertSame(599999, $row['nominal']);
        $this->assertSame(500000, $row['komponen'][0]['nominal'], 'Gaji Pokok harus tetap 500.000');
        $this->assertSame(100000, $row['komponen'][1]['nominal']);
        $this->assertSame('Penyesuaian payroll', end($row['komponen'])['nama']);
        $this->assertSame(-1, end($row['komponen'])['nominal']);
    }

    /** Bonus/aktual di atas perkiraan tidak boleh menaikkan komponen gaji. */
    public function testHoEmployeesAktualBonusTidakMenaikkanGajiPokok(): void
    {
        $dist = [
            'employees' => [[
                'nama' => 'Syahroni', 'perkiraan_gaji' => 1500000, 'gaji_dipotong' => 4795243,
                'gaji_dibebankan' => 4795243, 'placement' => 0,
                'divisor' => 3, 'scope' => 'global', 'wilayah_unit_ids' => [],
                'components' => [
                    ['component_code' => 'GAJI_POKOK', 'component_name' => 'Gaji Pokok', 'amount' => 1500000],
                ],
            ]],
        ];

        $row = invoice_ho_employees($dist, 3, 1598414)[0];

        $this->assertSame(1598414, $row['nominal']);
        $this->assertSame(500000, $row['komponen'][0]['nominal'], 'Gaji Pokok tidak boleh ikut naik jadi 500.001');
        $this->assertSame('Penyesuaian payroll', end($row['komponen'])['nama']);
        $this->assertSame(1098414, end($row['komponen'])['nominal']);
        $this->assertSame($row['nominal'], array_sum(array_column($row['komponen'], 'nominal')));
    }

    /** Unit pribadi tambahan hanya menanggung SPV wilayahnya, bukan pool non-SPV. */
    public function testHoEmployeesUnitTakTercatatHanyaSpvWilayah(): void
    {
        $dist = [
            'pribadi_unit_id' => 1,
            'unit_detail'     => [
                ['idunit' => 1, 'is_counted' => true],
                ['idunit' => 2, 'is_counted' => false],
            ],
            'employees' => [
                [
                    'nama' => 'Huda', 'perkiraan_gaji' => 1800000, 'gaji_dibebankan' => 1800000,
                    'divisor' => 3, 'scope' => 'global', 'wilayah_unit_ids' => [],
                    'components' => [
                        ['component_code' => 'GAJI_POKOK', 'component_name' => 'Gaji Pokok', 'amount' => 1800000],
                    ],
                ],
                [
                    'nama' => 'Mario', 'perkiraan_gaji' => 1200000, 'gaji_dibebankan' => 1200000,
                    'divisor' => 2, 'scope' => 'wilayah', 'wilayah_unit_ids' => [2, 3],
                    'components' => [
                        ['component_code' => 'GAJI_POKOK', 'component_name' => 'Gaji Pokok', 'amount' => 1200000],
                    ],
                ],
            ],
        ];

        $rows = invoice_ho_employees($dist, 2, 600000);

        $this->assertCount(1, $rows);
        $this->assertSame('Mario', $rows[0]['nama']);
        $this->assertSame(600000, $rows[0]['nominal']);
        $this->assertSame(600000, $rows[0]['komponen'][0]['nominal']);
    }

    public function testHoEmployeesMemakaiAktualUntukYangSudahDibayar(): void
    {
        $dist = [
            'employees' => [
                [
                    'nama' => 'Huda', 'perkiraan_gaji' => 3000000, 'gaji_dipotong' => 0,
                    'gaji_dibebankan' => 3000000,
                    'divisor' => 3, 'scope' => 'global', 'wilayah_unit_ids' => [],
                    'components' => [
                        ['component_code' => 'GAJI_POKOK', 'component_name' => 'Gaji Pokok', 'amount' => 3000000],
                    ],
                ],
                [
                    // Sudah dibayar plus bonus: beban memakai total bersih aktual.
                    'nama' => 'Syahroni', 'perkiraan_gaji' => 1200000, 'gaji_dipotong' => 2400000,
                    'gaji_dibebankan' => 2400000,
                    'divisor' => 3, 'scope' => 'global', 'wilayah_unit_ids' => [],
                    'components' => [
                        ['component_code' => 'GAJI_POKOK', 'component_name' => 'Gaji Pokok', 'amount' => 1200000],
                    ],
                ],
            ],
        ];

        $rows = invoice_ho_employees($dist, 3, 1800000);

        $this->assertSame(1000000, $rows[0]['nominal']);
        $this->assertSame(800000, $rows[1]['nominal']);
        $this->assertSame(1800000, array_sum(array_column($rows, 'nominal')));
        $this->assertSame(800000, array_sum(array_column($rows[1]['komponen'], 'nominal')));
        $this->assertSame('Penyesuaian payroll', end($rows[1]['komponen'])['nama']);
    }

    public function testKomponenGajiCabangMenyesuaikanTotalAktual(): void
    {
        // Total aktual (setelah bonus/kasbon) menjadi acuan; selisihnya masuk
        // "Penyesuaian payroll" supaya jumlah komponen = total.
        $komponen = invoice_gaji_komponen([
            'gaji_pokok'           => 3000000,
            'tunjangan_kinerja'    => 500000,
            'tunjangan_absen'      => 0,
            'tunjangan_penempatan' => 250000,
            'insentif'             => 0,
            'lembur'               => 125000,
            'total'                => 4125000,
        ]);

        $this->assertSame(
            ['Gaji Pokok', 'Tunjangan Kinerja', 'Tunjangan Penempatan', 'Lembur', 'Penyesuaian payroll'],
            array_column($komponen, 'nama')
        );
        $this->assertSame(4125000, array_sum(array_column($komponen, 'nominal')));
        $this->assertSame(250000, end($komponen)['nominal']);
    }

    public function testKomponenGajiCabangTetapSamaSaatTanpaSelisih(): void
    {
        $komponen = invoice_gaji_komponen([
            'gaji_pokok' => 1000000,
            'total'      => 1000000,
        ]);

        $this->assertSame([['nama' => 'Gaji Pokok', 'nominal' => 1000000]], $komponen);
    }

    public function testKomponenGajiCabangMemisahkanBonusDanPotongan(): void
    {
        // Bonus menambah dan potongan mengurangi; sisa selisih tetap
        // "Penyesuaian payroll". Total komponen harus sama dengan total aktual.
        $komponen = invoice_gaji_komponen([
            'gaji_pokok'        => 1500000,
            'tunjangan_kinerja' => 300000,
            'bonus_lain'        => 100000,
            'potongan_lain'     => 200000,
            'total'             => 1700000,
        ]);

        $this->assertSame(
            ['Gaji Pokok', 'Tunjangan Kinerja', 'Bonus', 'Potongan'],
            array_column($komponen, 'nama')
        );
        $this->assertSame(-200000, $komponen[3]['nominal']);
        $this->assertSame(1700000, array_sum(array_column($komponen, 'nominal')));
    }

    public function testHoEmployeesMemisahkanBonusDanPotongan(): void
    {
        $dist = [
            'employees' => [[
                'nama' => 'Huda', 'perkiraan_gaji' => 3000000, 'gaji_dipotong' => 1425000,
                'gaji_dibebankan' => 2850000, 'potongan_lain' => 450000, 'bonus_lain' => 300000,
                'divisor' => 2, 'scope' => 'global', 'wilayah_unit_ids' => [],
                'components' => [
                    ['component_code' => 'GAJI_POKOK', 'component_name' => 'Gaji Pokok', 'amount' => 1500000],
                    ['component_code' => 'TUNJANGAN_KINERJA', 'component_name' => 'Tunjangan Kinerja', 'amount' => 1500000],
                ],
            ]],
        ];

        $row = invoice_ho_employees($dist, 3, 1425000)[0];

        $this->assertSame(
            ['Gaji Pokok', 'Tunjangan Kinerja', 'Bonus', 'Potongan'],
            array_column($row['komponen'], 'nama')
        );
        $this->assertSame(150000, $row['komponen'][2]['nominal'], 'bonus dibagi divisor');
        $this->assertSame(-225000, $row['komponen'][3]['nominal'], 'potongan dibagi divisor');
        $this->assertSame(1425000, $row['nominal']);
        $this->assertSame(1425000, array_sum(array_column($row['komponen'], 'nominal')));
    }

    public function testHoEmployeesCabangTanpaTunjanganPenempatan(): void
    {
        $dist = [
            'pribadi_unit_id' => 1,
            'employees'       => [[
                'nama' => 'Syahroni', 'perkiraan_gaji' => 1200000, 'gaji_dipotong' => 0,
                'gaji_dibebankan' => 1200000, 'placement' => 300000,
                'divisor' => 2, 'scope' => 'global', 'wilayah_unit_ids' => [],
                'components' => [
                    ['component_code' => 'GAJI_POKOK', 'component_name' => 'Gaji Pokok', 'amount' => 900000],
                ],
            ]],
        ];

        // Cabang: (1.200.000 - 300.000) / 2 = 450.000 tanpa komponen penempatan.
        $cabang = invoice_ho_employees($dist, 3, 450000);
        $this->assertSame(450000, $cabang[0]['nominal']);
        $this->assertSame(['Gaji Pokok'], array_column($cabang[0]['komponen'], 'nama'));

        // Pusat: 450.000 + penempatan penuh 300.000.
        $pusat = invoice_ho_employees($dist, 1, 750000);
        $this->assertSame(750000, $pusat[0]['nominal']);
        $this->assertSame(['Gaji Pokok', 'Tunjangan Penempatan'], array_column($pusat[0]['komponen'], 'nama'));
        $this->assertSame(750000, array_sum(array_column($pusat[0]['komponen'], 'nominal')));
    }

    public function testViewMenampilkanKomponenDanTotal(): void
    {
        $html = view('cetak/invoice_internal', $this->data());

        foreach ([
            'Tagihan Internal',
            'Invoice',
            'INT/202609/BWI',
            'ICLEAR Banyuwangi',
            'September 2026',
            'Royalti Perusahaan',
            'Gaji Karyawan Cabang',
            'Gaji Head Office',
            'Rincian per karyawan di halaman berikutnya.',
            // Lampiran halaman 2: matriks karyawan x komponen.
            'Lampiran Invoice',
            'Rincian Gaji Karyawan Cabang',
            'Rincian Gaji Head Office',
            'Karyawan',
            'Jumlah',
            'Arya',
            'Adji',
            'Huda HO',
            'Fahri HO',
            'Gaji Pokok',
            'Tunj. Kinerja',
            'Lembur',
            'Penyesuaian',
            'Ira Kurniawati',
            'Nurul Huda',
            '039-377-8773',
            'Rp 45.000.000',
            'Empat Puluh Lima Juta Rupiah',
        ] as $teks) {
            $this->assertStringContainsString($teks, $html, "tidak ditemukan: {$teks}");
        }

        // Nama karyawan cabang hanya di lampiran, tidak diulang di halaman 1.
        $this->assertSame(1, substr_count($html, 'Arya'));
        $this->assertSame(1, substr_count($html, 'Adji'));
    }

    public function testViewMenampilkanKolomBonusDanPotongan(): void
    {
        $data = $this->data();
        $data['gaji_cabang'] = [[
            'nama' => 'Arya', 'nominal' => 1700000,
            'komponen' => [
                ['nama' => 'Gaji Pokok', 'nominal' => 1500000],
                ['nama' => 'Tunjangan Kinerja', 'nominal' => 300000],
                ['nama' => 'Bonus', 'nominal' => 100000],
                ['nama' => 'Potongan', 'nominal' => -200000],
            ],
        ]];
        $data['gaji_cabang_total'] = 1700000;
        $data['ho_employees']      = [];
        $data['ho_total']          = 0;

        $html = view('cetak/invoice_internal', $data);

        $this->assertStringContainsString('<th>Bonus</th>', $html);
        $this->assertStringContainsString('<th>Potongan</th>', $html);
        $this->assertStringContainsString('100.000', $html);
        $this->assertStringContainsString('-200.000', $html);
    }

    public function testViewUnitTrialTanpaRincianHo(): void
    {
        $data = $this->data();
        $data['unit_nama']   = 'ICLEAR Genteng';
        $data['unit_trial']  = true;
        $data['ho_total']    = 0;
        $data['ho_employees'] = [];

        $html = view('cetak/invoice_internal', $data);

        $this->assertStringContainsString('tidak menanggung gaji HO', $html);
        $this->assertStringNotContainsString('Huda HO', $html);
        // Rincian HO tidak ada, tapi lampiran gaji cabang tetap dicetak.
        $this->assertStringNotContainsString('Rincian Gaji Head Office', $html);
        $this->assertStringContainsString('Rincian Gaji Karyawan Cabang', $html);
    }

    public function testViewTanpaRincianGajiTidakMembuatLampiran(): void
    {
        $data = $this->data();
        $data['gaji_cabang']       = [];
        $data['gaji_cabang_total'] = 0;
        $data['ho_total']          = 0;
        $data['ho_employees']      = [];

        $html = view('cetak/invoice_internal', $data);

        $this->assertStringNotContainsString('Lampiran Invoice', $html);
        $this->assertStringNotContainsString('Rincian Gaji Karyawan Cabang', $html);
        $this->assertStringNotContainsString('Rincian Gaji Head Office', $html);
    }

    public function testViewTidakMemunculkanWarningPhp(): void
    {
        $html = view('cetak/invoice_internal', $this->data());

        foreach (['Undefined array key', 'Undefined variable', 'Warning', 'Notice', 'Fatal error', 'Parse error'] as $pola) {
            $this->assertStringNotContainsString($pola, $html, "terdeteksi: {$pola}");
        }
    }

    public function testPdfTerbentuk(): void
    {
        $pdf = invoice_internal_pdf($this->data());

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertGreaterThan(1000, strlen($pdf));
    }

    public function testFooterInvoiceAdalahPageFooter(): void
    {
        $html = view('cetak/invoice_internal', $this->data());

        $posFooter = strpos($html, 'Dokumen ini dibuat otomatis oleh ERP iClear.');
        $posLembar = strpos($html, 'LEMBAR 1: INVOICE');

        $this->assertNotFalse($posFooter, 'footer invoice tidak ditemukan');
        $this->assertNotFalse($posLembar, 'lembar invoice tidak ditemukan');
        $this->assertLessThan($posLembar, $posFooter, 'footer harus didefinisikan sebelum konten agar tampil di halaman pertama');
        $this->assertSame(1, substr_count($html, 'Dokumen ini dibuat otomatis oleh ERP iClear.'));
        $this->assertStringContainsString('<htmlpagefooter name="docfooter">', $html);
        $this->assertStringContainsString('<sethtmlpagefooter name="docfooter" value="on" />', $html);
    }

    public function testViewRincianGajiTanpaRoyaltiDanNomorInvoice(): void
    {
        $data = $this->data();
        $data['rincian_gaji'] = true;

        $html = view('cetak/invoice_internal', $data);

        foreach ([
            'Rincian Gaji',
            'ICLEAR Banyuwangi',
            'September 2026',
            'Rincian Gaji Karyawan Cabang',
            'Rincian Gaji Head Office',
            'Arya',
            'Huda HO',
            'Total Gaji',
            'Rp 17.000.000',
            'Tujuh Belas Juta Rupiah',
            'Ira Kurniawati',
            'Nurul Huda',
        ] as $teks) {
            $this->assertStringContainsString($teks, $html, "tidak ditemukan: {$teks}");
        }

        foreach ([
            'Tagihan Internal',
            'Ditagihkan kepada',
            'Royalti Perusahaan',
            'INT/202609/BWI',
            'Lampiran Invoice',
            '039-377-8773',
            'Pembayaran',
        ] as $teks) {
            $this->assertStringNotContainsString($teks, $html, "seharusnya tidak ada: {$teks}");
        }
    }

    public function testPdfRincianGajiTerbentuk(): void
    {
        $data = $this->data();
        $data['rincian_gaji'] = true;

        $pdf = invoice_internal_pdf($data);

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertGreaterThan(1000, strlen($pdf));
    }
}
