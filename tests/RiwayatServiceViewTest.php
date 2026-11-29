<?php

namespace Tests;

use CodeIgniter\Test\CIUnitTestCase;

final class RiwayatServiceViewTest extends CIUnitTestCase
{
    private function render(array $override = []): string
    {
        return view('riwayat/service', array_merge([
            'unit' => [(object) ['idunit' => 1, 'NAMA_UNIT' => 'Unit Tes']],
            'is_admin' => false,
            'is_ho' => true,
            'is_spv' => false,
            'can_filter_units' => true,
            'user_unit' => 1,
        ], $override));
    }

    public function testMemakaiTemaServiceDanPemilihStatusProses(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('class="ps-page"', $html);
        $this->assertStringContainsString('id="rsTable"', $html);
        $this->assertStringContainsString('riwayat_service/ajax', $html);
        $this->assertStringContainsString('riwayat_service/status_proses', $html);
        $this->assertStringContainsString('riwayat_service/export', $html);
        $this->assertStringContainsString('js-status-chip', $html);
        $this->assertStringContainsString('Status proses', $html);
        $this->assertStringContainsString('Status service', $html);
        $this->assertStringContainsString('Sudah Diambil', $html);
        $this->assertStringContainsString('Bisa Diambil', $html);
        $this->assertStringContainsString('Menunggu Sparepart', $html);
        $this->assertStringContainsString('Status tidak diketahui', $html);
        $this->assertStringContainsString('csrf_test_name', $html);
    }

    public function testUnitTerkunciUntukRoleUnit(): void
    {
        $html = $this->render([
            'is_ho' => false,
            'can_filter_units' => false,
        ]);

        $this->assertStringNotContainsString('id="unitFilter"', $html);
        $this->assertStringContainsString('ps-locked', $html);
    }
}
