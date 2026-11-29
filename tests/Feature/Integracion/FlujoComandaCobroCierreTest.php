<?php

namespace Tests\Feature\Integracion;

use App\Models\Comanda;
use App\Models\Insumo;
use App\Models\Mesa;
use App\Models\Platillo;

/**
 * CP-Q2-01: BPMN comanda → cocina → cobro → deducción → cierre de caja (CC-145).
 * El mesero registra, cocina prepara, el cajero cobra, el sistema descuenta la bodega
 * y el cajero cierra la caja con el cuadre del día.
 *
 * @autor  Cristian Alexis Ventura Ventura
 *
 * @fecha  2026-11-29
 *
 * @módulo POS – RF-POS-001 / RF-POS-002 / RF-INV-003 / CC-145 / CC-150
 */
class FlujoComandaCobroCierreTest extends IntegracionTestCase
{
    /**
     * CP-Q2-01-E1, camino principal: el flujo completo deja la venta, el stock y el cuadre correctos.
     *
     * @autor  Cristian Alexis Ventura Ventura
     *
     * @fecha  2026-11-29
     *
     * @módulo POS – RF-POS-001 / RF-POS-002 / RF-INV-003 / CC-145
     *
     * @return void
     */
    public function test_cp_q2_01_e1_comanda_recorre_cocina_cobro_deduccion_y_cierre(): void
    {
        $pollo = Platillo::where('nombre', 'Pollo Asado')->firstOrFail();
        $arroz = Platillo::where('nombre', 'Arroz Blanco')->firstOrFail();
        $mesa = Mesa::where('numero', 1)->firstOrFail();

        // Cajero: apertura con $50.00 (2 billetes de $20 y 1 de $10)
        $this->como('cajero');
        $this->assertContratoOk($this->postJson('/api/aperturas-caja', [
            'denominaciones' => [
                ['denominacion' => 20, 'tipo' => 'billete', 'cantidad' => 2],
                ['denominacion' => 10, 'tipo' => 'billete', 'cantidad' => 1],
            ],
        ]), 201)->assertJsonPath('data.saldo_inicial', '50.00');

        // Mesero: 2 Pollo Asado ($2.50) + 2 Arroz Blanco ($0.50) en la mesa 1
        $this->como('mesero');
        $comandaId = $this->assertContratoOk($this->postJson('/api/comandas', [
            'canal' => 'mesa',
            'mesa_id' => $mesa->id,
            'items' => [
                ['platillo_id' => $pollo->id, 'cantidad' => 2, 'precio_esperado' => 2.50],
                ['platillo_id' => $arroz->id, 'cantidad' => 2, 'precio_esperado' => 0.50],
            ],
        ]), 201)->assertJsonPath('data.subtotal', '6.00')->json('data.id');

        $this->assertSame('ocupada', $mesa->fresh()->estado);

        // Cocinero: la comanda entra a la cola y pasa a preparación y a lista
        $this->como('cocinero');
        $cola = $this->assertContratoOk($this->getJson('/api/comandas/cocina'))->json('data.activas');
        $this->assertContains($comandaId, array_column($cola, 'id'));

        $this->assertContratoOk($this->patchJson("/api/comandas/{$comandaId}/estado", ['estado' => 'en_preparacion']));
        $this->assertContratoOk($this->patchJson("/api/comandas/{$comandaId}/estado", ['estado' => 'lista']));

        // Cajero: cobra con $10.00 y entrega $4.00 de cambio
        $this->como('cajero');
        $this->assertContratoOk($this->postJson('/api/cobros', [
            'comanda_id' => $comandaId,
            'monto_recibido' => 10,
            'metodo_pago' => 'efectivo',
        ]), 201)->assertJsonPath('data.total', '6.00')->assertJsonPath('data.cambio', '4.00');

        $this->assertSame('pagada', Comanda::find($comandaId)->estado);
        $this->assertSame('libre', $mesa->fresh()->estado);

        // Sistema: deducción por receta (2 × 0.300 kg de pollo; aceite 2 × 0.010 + 2 × 0.005 lt; 2 × 0.080 kg de arroz)
        $this->assertSame('17.900000', Insumo::where('nombre', 'Pollo en piezas')->value('stock_actual'));
        $this->assertSame('8.970000', Insumo::where('nombre', 'Aceite vegetal')->value('stock_actual'));
        $this->assertSame('21.840000', Insumo::where('nombre', 'Arroz')->value('stock_actual'));

        // Cajero: retiro parcial de $3.00 y cierre con $53.00 en gaveta
        $this->assertContratoOk($this->postJson('/api/retiros', ['monto' => 3.00, 'motivo' => 'Compra de hielo']), 201);

        $this->assertContratoOk($this->postJson('/api/cierres-caja', [
            'fecha' => today()->toDateString(),
            'saldo_final' => 53.00,
        ]), 201)
            ->assertJsonPath('data.saldo_inicial', '50.00')
            ->assertJsonPath('data.total_ventas_efectivo', '6.00')
            ->assertJsonPath('data.total_retiros', '3.00')
            ->assertJsonPath('data.venta_del_dia', '6.00')
            ->assertJsonPath('data.diferencia', '0.00');
    }

    /**
     * CP-Q2-01-E2, camino alterno: con una comanda sin cobrar la caja no se cierra
     * y la bodega no se descuenta hasta que la comanda se paga.
     *
     * @autor  Cristian Alexis Ventura Ventura
     *
     * @fecha  2026-11-29
     *
     * @módulo POS – RF-POS-002 / RF-INV-003 / CC-145
     *
     * @return void
     */
    public function test_cp_q2_01_e2_comanda_pendiente_impide_el_cierre_y_no_descuenta_bodega(): void
    {
        $pollo = Platillo::where('nombre', 'Pollo Asado')->firstOrFail();

        $this->como('cajero');
        $this->assertContratoOk($this->postJson('/api/aperturas-caja', [
            'denominaciones' => [['denominacion' => 20, 'tipo' => 'billete', 'cantidad' => 1]],
        ]), 201);

        $this->como('mesero');
        $comandaId = $this->assertContratoOk($this->postJson('/api/comandas', [
            'canal' => 'para_llevar',
            'items' => [['platillo_id' => $pollo->id, 'cantidad' => 1]],
        ]), 201)->json('data.id');

        // Cajero: intenta cerrar con la comanda pendiente
        $this->como('cajero');
        $this->postJson('/api/cierres-caja', [
            'fecha' => today()->toDateString(),
            'saldo_final' => 20.00,
        ])->assertStatus(422)->assertJsonValidationErrors(['caja']);

        $this->assertDatabaseCount('cierres_caja', 0);
        $this->assertSame('18.500000', Insumo::where('nombre', 'Pollo en piezas')->value('stock_actual'));
        $this->assertSame('pendiente', Comanda::find($comandaId)->estado);
    }
}
