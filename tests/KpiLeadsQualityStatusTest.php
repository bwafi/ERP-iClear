<?php

namespace Tests;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * Status komponen "Leads & Kualitas Leads" (KPI Kepala Divisi) harus
 * memecah dua sub-kriteria: volume leads vs target, dan kualitas qualified
 * vs leads. Status tidak boleh hanya "Target tercapai" saat volume sudah
 * lewat target padahal rasio qualified sangat rendah.
 *
 * @internal
 */
final class KpiLeadsQualityStatusTest extends CIUnitTestCase
{
    /**
     * @param array<string,mixed> $kpi
     */
    private function render(array $kpi): string
    {
        return (string) view('penilaian/_status_leads_quality', ['kpi' => $kpi]);
    }

    public function testVolumeTercapaiTapiKualitasRendahTidakDitulisTercapai(): void
    {
        $html = $this->render([
            'code'      => 'LEADS_QUALITY',
            'target'    => 3000,
            'actual'    => 4564,
            'qualified' => 35,
            'shortfall' => 0,
            'nilai'     => 50.38,
        ]);

        $this->assertStringContainsString('Leads 4.564 / 3.000', $html);
        $this->assertStringContainsString('Kualitas 0,77% (35 dari 4.564)', $html);
        $this->assertStringNotContainsString('Target tercapai', $html);
        $this->assertStringContainsString('text-success', $html, 'Volume leads tercapai');
        $this->assertStringContainsString('text-danger', $html, 'Kualitas belum 100%');
    }

    public function testVolumeBelumTercapaiMenampilkanKekurangan(): void
    {
        $html = $this->render([
            'code'      => 'LEADS_QUALITY',
            'target'    => 3000,
            'actual'    => 2000,
            'qualified' => 2000,
            'shortfall' => 1000,
            'nilai'     => 83.33,
        ]);

        $this->assertStringContainsString('Leads 2.000 / 3.000', $html);
        $this->assertStringContainsString('kurang 1.000', $html);
        $this->assertStringContainsString('Kualitas 100,00% (2.000 dari 2.000)', $html);
    }

    public function testTanpaLeadsTidakMembagiNol(): void
    {
        $html = $this->render([
            'code'      => 'LEADS_QUALITY',
            'target'    => 3000,
            'actual'    => 0,
            'qualified' => 0,
            'shortfall' => 3000,
            'nilai'     => 0,
        ]);

        $this->assertStringContainsString('Leads 0 / 3.000', $html);
        $this->assertStringContainsString('Kualitas 0,00% (0 dari 0)', $html);
        $this->assertStringContainsString('kurang 3.000', $html);
    }
}
