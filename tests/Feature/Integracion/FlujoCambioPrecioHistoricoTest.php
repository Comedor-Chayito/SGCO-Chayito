<?php

namespace Tests\Feature\Integracion;

use App\Models\Comanda;
use App\Models\ComandaDetalle;
use App\Models\Platillo;
use App\Models\Venta;

/**
 * CP-Q2-05: BPMN cambio de precio → POS → comandas históricas sin alterar (CC-179).
 * El administrador sube el precio de un platillo; el POS lo ofrece con el precio nuevo,
 * pero las comandas y ventas anteriores conservan el precio con el que se registraron.
 *
 * @autor  Cristian Alexis Ventura Ventura
 *
 * @fecha  2026-11-29
 *
 * @módulo Catálogos / POS – US-ADM-03 / RF-POS-001 / RF-POS-002 / CC-179 / CC-150
 */
class FlujoCambioPrecioHistoricoTest extends IntegracionTestCase
{
    /**
     * Registra como mesero una comanda para llevar de Pollo Asado y devuelve su id.
     *
     * @autor  Cristian Alexis Ventura Ventura
     *
     * @fecha  2026-11-29
     *
     * @módulo POS – RF-POS-001 / CC-179
     *
     * @param  int  $platilloId  Platillo a pedir.
     * @param  int  $cantidad  Unidades.
     * @param  float  $precioEsperado  Precio que muestra el POS al mesero.
     * @return int Identificador de la comanda.
     */
    private function registrarComanda(int $platilloId, int $cantidad, float $precioEsperado): int
    {
        $this->como('mesero');

        return $this->assertContratoOk($this->postJson('/api/comandas', [
            'canal' => 'para_llevar',
            'items' => [[
                'platillo_id' => $platilloId,
                'cantidad' => $cantidad,
                'precio_esperado' => $precioEsperado,
            ]],
        ]), 201)->json('data.id');
    }

    /**
     * CP-Q2-05-E1, camino principal: el cambio de $2.50 a $3.00 se audita, el POS usa el nuevo precio
     * y la comanda cobrada y la pendiente conservan $2.50.
     *
     * @autor  Cristian Alexis Ventura Ventura
     *
     * @fecha  2026-11-29
     *
     * @módulo Catálogos / POS – US-ADM-03 / RF-POS-001 / RF-POS-002 / CC-179
     *
     * @return void
     */
    public function test_cp_q2_05_e1_cambio_de_precio_no_altera_comandas_ni_ventas_anteriores(): void
    {
        $pollo = Platillo::where('nombre', 'Pollo Asado')->firstOrFail();

        $this->como('cajero');
        $this->assertContratoOk($this->postJson('/api/aperturas-caja', [
            'denominaciones' => [['denominacion' => 20, 'tipo' => 'billete', 'cantidad' => 1]],
        ]), 201);

        // Antes del cambio: una comanda cobrada y otra pendiente, ambas a $2.50
        $comandaCobrada = $this->registrarComanda($pollo->id, 2, 2.50);
        $comandaPendiente = $this->registrarComanda($pollo->id, 2, 2.50);

        $this->como('cajero');
        $ventaId = $this->assertContratoOk($this->postJson('/api/cobros', [
            'comanda_id' => $comandaCobrada,
            'monto_recibido' => 5,
        ]), 201)->json('data.id');

        // Administrador: sube el precio a $3.00 y queda auditado
        $this->como('administrador');
        $this->assertContratoOk($this->putJson("/api/platillos/{$pollo->id}", [
            'nombre' => 'Pollo Asado',
            'descripcion' => $pollo->descripcion,
            'precio_unitario' => 3.00,
        ]))->assertJsonPath('data.precio_unitario', '3.00');

        $this->assertDatabaseHas('auditorias', [
            'accion' => 'precio_cambiado',
            'entidad_id' => $pollo->id,
        ]);

        // POS: el mesero ve $3.00; un pedido con el precio viejo se rechaza y con el nuevo entra
        $this->como('mesero');
        $menu = collect($this->assertContratoOk($this->getJson('/api/platillos'))->json('data'));
        $this->assertSame('3.00', $menu->firstWhere('id', $pollo->id)['precio_unitario']);

        $this->postJson('/api/comandas', [
            'canal' => 'para_llevar',
            'items' => [['platillo_id' => $pollo->id, 'cantidad' => 1, 'precio_esperado' => 2.50]],
        ])->assertStatus(422)->assertJsonValidationErrors(['items.0.precio_esperado']);

        $comandaNueva = $this->registrarComanda($pollo->id, 2, 3.00);
        $this->assertSame('6.00', Comanda::find($comandaNueva)->subtotal);

        // Históricos: la comanda cobrada, su venta y la comanda pendiente siguen a $2.50
        $this->assertSame('5.00', Comanda::find($comandaCobrada)->subtotal);
        $this->assertSame('2.50', ComandaDetalle::where('comanda_id', $comandaCobrada)->value('precio_unitario'));
        $this->assertSame('5.00', Venta::find($ventaId)->total);

        $this->como('cajero');
        $this->assertContratoOk($this->getJson("/api/cobros/{$ventaId}"))->assertJsonPath('data.total', '5.00');

        $this->assertContratoOk($this->postJson('/api/cobros', [
            'comanda_id' => $comandaPendiente,
            'monto_recibido' => 5,
        ]), 201)->assertJsonPath('data.total', '5.00')->assertJsonPath('data.cambio', '0.00');
    }

    /**
     * CP-Q2-05-E2, camino alterno: guardar el mismo precio no genera auditoría
     * y el mesero no puede cambiar precios del catálogo.
     *
     * @autor  Cristian Alexis Ventura Ventura
     *
     * @fecha  2026-11-29
     *
     * @módulo Catálogos – US-ADM-03 / RF-ADM-008 / CC-179
     *
     * @return void
     */
    public function test_cp_q2_05_e2_mismo_precio_no_audita_y_mesero_no_edita_catalogo(): void
    {
        $pollo = Platillo::where('nombre', 'Pollo Asado')->firstOrFail();

        $this->como('administrador');
        $this->assertContratoOk($this->putJson("/api/platillos/{$pollo->id}", [
            'nombre' => 'Pollo Asado',
            'descripcion' => $pollo->descripcion,
            'precio_unitario' => 2.5,
        ]));

        $this->assertDatabaseMissing('auditorias', ['accion' => 'precio_cambiado', 'entidad_id' => $pollo->id]);

        $this->como('mesero');
        $this->putJson("/api/platillos/{$pollo->id}", [
            'nombre' => 'Pollo Asado',
            'precio_unitario' => 1.00,
        ])->assertForbidden();

        $this->assertSame('2.50', $pollo->fresh()->precio_unitario);
    }
}
