<?php

namespace Tests\Feature\Integracion;

use App\Models\Insumo;

/**
 * CP-Q2-02: BPMN requisición → aprobación → transferencia y entrada a bodega → stock → alerta (CC-146).
 * Cocina pide insumos, administración aprueba y transfiere, la bodega baja del mínimo y
 * aparece la alerta; una entrada a bodega repone el saldo y la alerta desaparece.
 *
 * @autor  Cristian Alexis Ventura Ventura
 *
 * @fecha  2026-11-29
 *
 * @módulo Inventario – RF-INV-004 / RF-INV-003 / CC-146 / CC-150
 */
class FlujoRequisicionStockAlertaTest extends IntegracionTestCase
{
    /**
     * CP-Q2-02-E1, camino principal: la transferencia deja el arroz en alerta y la entrada la quita.
     *
     * @autor  Cristian Alexis Ventura Ventura
     *
     * @fecha  2026-11-29
     *
     * @módulo Inventario – RF-INV-004 / RF-INV-003 / CC-146
     *
     * @return void
     */
    public function test_cp_q2_02_e1_requisicion_aprobada_transfiere_alerta_y_entrada_repone(): void
    {
        $arroz = Insumo::where('nombre', 'Arroz')->firstOrFail();

        // Cocinero: solicita 14 kg de arroz (bodega 22 kg, mínimo 10 kg)
        $this->como('cocinero');
        $requisicion = $this->assertContratoOk($this->postJson('/api/requisiciones', [
            'area_solicitante' => 'cocina',
            'detalles' => [['insumo_id' => $arroz->id, 'cantidad_solicitada' => 14]],
        ]), 201)->assertJsonPath('data.estado', 'pendiente')->json('data');

        // Administrador: la ve en la bandeja, aprueba 13 kg y transfiere
        $this->como('administrador');
        $bandeja = $this->assertContratoOk($this->getJson('/api/requisiciones'))->json('data');
        $this->assertContains($requisicion['id'], array_column($bandeja, 'id'));

        $this->assertContratoOk($this->patchJson("/api/requisiciones/{$requisicion['id']}/resolucion", [
            'estado' => 'aprobada',
            'detalles' => [['id' => $requisicion['detalles'][0]['id'], 'cantidad_aprobada' => 13]],
        ]))->assertJsonPath('data.estado', 'aprobada');

        $this->assertContratoOk($this->postJson("/api/requisiciones/{$requisicion['id']}/transferir"))
            ->assertJsonPath('data.estado', 'transferida');

        // Sistema: bodega 22 − 13 = 9 kg, el área cocina recibe 13 kg y queda un movimiento de requisición
        $this->assertSame('9.000000', $arroz->fresh()->stock_actual);
        $this->assertDatabaseHas('existencias_area_operativa', [
            'area' => 'cocina',
            'insumo_id' => $arroz->id,
            'stock_actual' => 13,
        ]);
        $this->assertDatabaseHas('movimientos_inventario', [
            'insumo_id' => $arroz->id,
            'tipo' => 'requisicion',
            'requisicion_id' => $requisicion['id'],
        ]);

        // Cocinero: el arroz aparece en las alertas con estado bajo (9 ≤ 10)
        $this->como('cocinero');
        $alertas = collect($this->assertContratoOk($this->getJson('/api/insumos/alertas'))->json('data'));
        $this->assertSame('bajo', $alertas->firstWhere('id', $arroz->id)['estado_stock'] ?? null);

        // Administrador: entrada a bodega de 10 kg; el saldo sube a 19 kg y sale de alerta
        $this->como('administrador');
        $this->assertContratoOk($this->postJson("/api/insumos/{$arroz->id}/entradas", [
            'cantidad' => 10,
            'motivo' => 'Reposición de bodega',
        ]), 201);

        $this->assertSame('19.000000', $arroz->fresh()->stock_actual);

        $this->como('cocinero');
        $alertas = collect($this->assertContratoOk($this->getJson('/api/insumos/alertas'))->json('data'));
        $this->assertNull($alertas->firstWhere('id', $arroz->id));
    }

    /**
     * CP-Q2-02-E2, camino alterno: una requisición rechazada no se transfiere ni mueve la bodega.
     *
     * @autor  Cristian Alexis Ventura Ventura
     *
     * @fecha  2026-11-29
     *
     * @módulo Inventario – RF-INV-004 / CC-146
     *
     * @return void
     */
    public function test_cp_q2_02_e2_requisicion_rechazada_no_mueve_la_bodega(): void
    {
        $arroz = Insumo::where('nombre', 'Arroz')->firstOrFail();

        $this->como('cocinero');
        $requisicionId = $this->assertContratoOk($this->postJson('/api/requisiciones', [
            'area_solicitante' => 'cocina',
            'detalles' => [['insumo_id' => $arroz->id, 'cantidad_solicitada' => 5]],
        ]), 201)->json('data.id');

        $this->como('administrador');
        $this->assertContratoOk($this->patchJson("/api/requisiciones/{$requisicionId}/resolucion", [
            'estado' => 'rechazada',
        ]))->assertJsonPath('data.estado', 'rechazada');

        $this->postJson("/api/requisiciones/{$requisicionId}/transferir")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['estado']);

        $this->assertSame('22.000000', $arroz->fresh()->stock_actual);
        $this->assertDatabaseCount('existencias_area_operativa', 0);
        $this->assertDatabaseMissing('movimientos_inventario', ['requisicion_id' => $requisicionId]);
    }
}
