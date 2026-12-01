<?php

namespace Tests;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * Halaman Service Dibatalkan memakai tema .ps-*, server-side DataTables,
 * filter unit/status, serta aksi aktivasi dan cetak Nota/Struk.
 */
final class RiwayatServiceDibatalkanViewTest extends CIUnitTestCase
{
    private function render(array $override = []): string
    {
        return view('riwayat/service_dibatalkan', array_merge([
            'unit' => [(object) ['idunit' => 1, 'NAMA_UNIT' => 'Unit Tes']],
            'is_ho' => true,
            'is_spv' => false,
            'can_filter_units' => true,
            'user_unit' => 1,
            'service' => [],
        ], $override));
    }

    public function testMemakaiTemaServiceDanDataTablesServerSide(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('class="ps-page sd-page"', $html);
        $this->assertStringContainsString('id="sdTable"', $html);
        $this->assertStringContainsString('serverSide: true', $html);
        $this->assertStringContainsString('list/service/dibatalkan/ajax', $html);
        $this->assertStringContainsString('id="statusFilter"', $html);
        $this->assertStringContainsString('Belum Diambil', $html);
        $this->assertStringContainsString('Sudah Diambil', $html);
        $this->assertStringContainsString('id="takenModal"', $html);
        $this->assertStringContainsString('id="activateModal"', $html);
        $this->assertStringContainsString('diambil/dibtalkan', $html);
        $this->assertStringContainsString('aktifkan/dibatalkan', $html);
        $this->assertStringContainsString('cetak/invoice_service', $html);
        $this->assertStringContainsString('?mode=thermal', $html);
        $this->assertStringContainsString('>Nota', $html);
        $this->assertStringContainsString('>Struk', $html);
        $this->assertStringContainsString("data-label', 'Service'", $html);
        $this->assertStringContainsString("data-label', 'Aksi'", $html);
        $this->assertStringContainsString('csrf_test_name', $html);
    }

    public function testRoleLintasUnitMendapatFilterUnit(): void
    {
        $html = $this->render([
            'unit' => [
                (object) ['idunit' => 1, 'NAMA_UNIT' => 'Unit Tes'],
                (object) ['idunit' => 2, 'NAMA_UNIT' => 'Unit Dua'],
            ],
        ]);

        $this->assertStringContainsString('<select id="unitFilter"', $html);
        $this->assertStringContainsString('<option value="1">Unit Tes</option>', $html);
        $this->assertStringContainsString('<option value="2">Unit Dua</option>', $html);
        $this->assertStringContainsString('Semua unit', $html);
    }

    public function testRoleUnitTerkunciTidakMendapatSelectUnit(): void
    {
        $html = $this->render([
            'unit' => [],
            'is_ho' => false,
            'can_filter_units' => false,
        ]);

        $this->assertStringNotContainsString('<select id="unitFilter"', $html);
        $this->assertStringContainsString('class="ps-locked"', $html);
    }
}
