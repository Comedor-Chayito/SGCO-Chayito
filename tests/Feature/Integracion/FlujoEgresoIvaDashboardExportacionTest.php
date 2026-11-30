<?php

namespace Tests\Feature\Integracion;

use App\Models\SubcategoriaEgreso;

/**
 * CP-Q2-03: BPMN egreso → IVA → dashboard → exportación (CC-147).
 * La contadora captura una factura, el sistema desglosa el IVA crédito fiscal,
 * el socio lo ve en los KPIs del dashboard y la contadora lo exporta para el llenado manual.
 *
 * @autor  Cristian Alexis Ventura Ventura
 *
 * @fecha  2026-11-29
 *
 * @módulo Contabilidad / Reportes – RF-CON-005 / RF-CON-006 / RF-REP-007 / CC-147 / CC-150
 */
class FlujoEgresoIvaDashboardExportacionTest extends IntegracionTestCase
{
    /**
     * CP-Q2-03-E1, camino principal: la factura de $226.00 llega con su IVA al dashboard y al CSV.
     * Las tres facturas del seeder suman $192.10 (neto $170.00, IVA $22.10).
     *
     * @autor  Cristian Alexis Ventura Ventura
     *
     * @fecha  2026-11-29
     *
     * @módulo Contabilidad / Reportes – RF-CON-005 / RF-CON-006 / RF-REP-007 / CC-147
     *
     * @return void
     */
    public function test_cp_q2_03_e1_egreso_con_iva_llega_al_dashboard_y_a_la_exportacion(): void
    {
        $hoy = today()->toDateString();
        $carnes = SubcategoriaEgreso::where('nombre', 'Carnes')->firstOrFail();

        // Contadora: captura la factura y el sistema desglosa neto e IVA (226.00 / 1.13 = 200.00)
        $this->como('contadora');
        $this->assertContratoOk($this->postJson('/api/egresos', [
            'subcategoria_egreso_id' => $carnes->id,
            'proveedor' => 'Proveedor de prueba D',
            'numero_comprobante' => 'CCF-Q2-0001',
            'fecha_comprobante' => $hoy,
            'monto_total' => 226.00,
        ]), 201)
            ->assertJsonPath('data.costo_neto', '200.00')
            ->assertJsonPath('data.iva_credito_fiscal', '26.00');

        $this->assertContratoOk($this->getJson("/api/egresos?desde={$hoy}&hasta={$hoy}"))
            ->assertJsonPath('data.totales.cantidad', 4)
            ->assertJsonPath('data.totales.iva_credito_fiscal', 48.1);

        // Socio: el dashboard del día refleja el gasto neto y el IVA acumulado
        $this->como('socio');
        $this->assertContratoOk($this->getJson("/api/reportes/dashboard?fecha_desde={$hoy}&fecha_hasta={$hoy}"))
            ->assertJsonPath('data.kpis.gastos_netos', 370)
            ->assertJsonPath('data.kpis.iva_credito_fiscal', 48.1)
            ->assertJsonPath('data.kpis.egresos_registrados', 4);

        // Contadora: exporta el CSV del día y la factura aparece con su desglose
        $this->como('contadora');
        $respuesta = $this->get("/api/reportes/exportar?fecha_desde={$hoy}&fecha_hasta={$hoy}&formato=csv");
        $respuesta->assertOk();
        $this->assertStringContainsString('text/csv', $respuesta->headers->get('Content-Type'));

        $contenido = $respuesta->getContent();
        $this->assertStringContainsString('CCF-Q2-0001', $contenido);
        $this->assertStringContainsString('Proveedor de prueba D', $contenido);
        $this->assertMatchesRegularExpression('/226[.,]00.*200[.,]00.*26[.,]00/', $contenido);
    }

    /**
     * CP-Q2-03-E2, camino alterno: una factura repetida se rechaza y la contadora no entra al dashboard.
     *
     * @autor  Cristian Alexis Ventura Ventura
     *
     * @fecha  2026-11-29
     *
     * @módulo Contabilidad / Reportes – RF-CON-005 / RF-ADM-008 / CC-147
     *
     * @return void
     */
    public function test_cp_q2_03_e2_factura_repetida_se_rechaza_y_dashboard_exige_rol_de_socio(): void
    {
        $this->como('contadora');
        $this->postJson('/api/egresos', [
            'subcategoria_egreso_id' => SubcategoriaEgreso::where('nombre', 'Aves')->value('id'),
            'proveedor' => 'Proveedor de prueba A',
            'numero_comprobante' => 'CCF-PRUEBA-0001',
            'fecha_comprobante' => today()->toDateString(),
            'monto_total' => 113.00,
        ])->assertStatus(422)->assertJsonValidationErrors(['numero_comprobante']);

        $this->assertDatabaseCount('egresos', 3);

        $this->getJson('/api/reportes/dashboard')->assertForbidden();
    }
}
