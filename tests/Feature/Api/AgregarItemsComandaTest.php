<?php

namespace Tests\Feature\Api;

use App\Models\CierreCaja;
use App\Models\Comanda;
use App\Models\Mesa;
use App\Models\Platillo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Pruebas de agregar ítems a una cuenta abierta: comedor a la vista, la bebida
 * se pide ya sentado en la mesa y se suma a la misma comanda.
 *
 * @autor  manuelmv15
 *
 * @fecha  2026-12-25
 *
 * @módulo POS – RF-POS-001
 */
class AgregarItemsComandaTest extends TestCase
{
    use RefreshDatabase;

    protected User $mesero;

    protected Platillo $pollo;

    protected Platillo $refresco;

    protected Comanda $comanda;

    /**
     * Prepara un mesero autenticado y una cuenta abierta con un plato del buffet.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['mesero', 'cocinero'] as $rol) {
            Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']);
        }

        $this->mesero = User::factory()->create();
        $this->mesero->assignRole('mesero');
        Sanctum::actingAs($this->mesero);

        $mesa = Mesa::create(['numero' => 1, 'capacidad' => 4, 'estado' => 'ocupada']);

        $this->pollo = Platillo::create([
            'nombre' => 'Pollo Asado',
            'precio_unitario' => 2.50,
            'disponible' => true,
        ]);

        $this->refresco = Platillo::create([
            'nombre' => 'Refresco Natural',
            'precio_unitario' => 0.75,
            'disponible' => true,
        ]);

        $this->comanda = Comanda::create([
            'mesa_id' => $mesa->id,
            'usuario_id' => $this->mesero->id,
            'canal' => 'mesa',
            'estado' => 'pendiente',
            'subtotal' => 2.50,
        ]);

        $this->comanda->detalles()->create([
            'platillo_id' => $this->pollo->id,
            'cantidad' => 1,
            'precio_unitario' => 2.50,
        ]);
    }

    /**
     * Valida que la bebida se suma a la cuenta y el subtotal incluye lo anterior y lo nuevo.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @return void
     */
    public function test_agrega_items_a_cuenta_abierta_y_recalcula_subtotal(): void
    {
        $response = $this->postJson("/api/comandas/{$this->comanda->id}/items", [
            'items' => [
                ['platillo_id' => $this->refresco->id, 'cantidad' => 2, 'precio_esperado' => 0.75],
            ],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('message', "Ítems agregados a la orden #{$this->comanda->id}.")
            ->assertJsonPath('data.subtotal', '4.00')
            ->assertJsonCount(2, 'data.detalles');

        $this->assertDatabaseHas('comanda_detalles', [
            'comanda_id' => $this->comanda->id,
            'platillo_id' => $this->refresco->id,
            'cantidad' => 2,
            'precio_unitario' => 0.75,
        ]);
        $this->assertSame('4.00', $this->comanda->fresh()->subtotal);
    }

    /**
     * Valida que no se agregan ítems a una cuenta ya cobrada o cancelada.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @return void
     */
    public function test_rechaza_agregar_a_cuenta_pagada_o_cancelada(): void
    {
        foreach (['pagada', 'cancelada'] as $estado) {
            $this->comanda->update(['estado' => $estado]);

            $response = $this->postJson("/api/comandas/{$this->comanda->id}/items", [
                'items' => [['platillo_id' => $this->refresco->id, 'cantidad' => 1]],
            ]);

            $response->assertStatus(422)
                ->assertJsonPath('status', 'error')
                ->assertJsonValidationErrors(['comanda']);
        }

        $this->assertSame(1, $this->comanda->detalles()->count());
        $this->assertSame('2.50', $this->comanda->fresh()->subtotal);
    }

    /**
     * Valida que no se agrega un platillo fuera del menú del día.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @return void
     */
    public function test_rechaza_platillo_no_disponible(): void
    {
        $this->refresco->update(['disponible' => false]);

        $response = $this->postJson("/api/comandas/{$this->comanda->id}/items", [
            'items' => [['platillo_id' => $this->refresco->id, 'cantidad' => 1]],
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['items.0.platillo_id']);
        $this->assertSame(1, $this->comanda->detalles()->count());
    }

    /**
     * Valida que si el precio cambió desde que el mesero lo vio, no se agrega nada.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @return void
     */
    public function test_rechaza_si_el_precio_cambio(): void
    {
        $response = $this->postJson("/api/comandas/{$this->comanda->id}/items", [
            'items' => [['platillo_id' => $this->refresco->id, 'cantidad' => 1, 'precio_esperado' => 0.50]],
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['items.0.precio_esperado']);
        $this->assertSame('2.50', $this->comanda->fresh()->subtotal);
    }

    /**
     * Valida que no se agregan ítems después del cierre de caja del día.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001 / US-POS-04
     *
     * @return void
     */
    public function test_rechaza_si_la_caja_del_dia_esta_cerrada(): void
    {
        CierreCaja::create([
            'usuario_id' => $this->mesero->id,
            'fecha' => today()->toDateString(),
            'es_cierre_dia' => true,
            'saldo_inicial' => 0,
            'total_ventas_efectivo' => 0,
            'total_ventas_tarjeta' => 0,
            'total_ventas_transferencia' => 0,
            'total_retiros' => 0,
            'saldo_final' => 0,
            'venta_del_dia' => 0,
            'diferencia' => 0,
        ]);

        $response = $this->postJson("/api/comandas/{$this->comanda->id}/items", [
            'items' => [['platillo_id' => $this->refresco->id, 'cantidad' => 1]],
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['caja']);
    }

    /**
     * Valida las reglas de entrada: sin ítems o con cantidad cero no se acepta.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @return void
     */
    public function test_rechaza_items_vacios_o_cantidad_invalida(): void
    {
        $this->postJson("/api/comandas/{$this->comanda->id}/items", ['items' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items']);

        $this->postJson("/api/comandas/{$this->comanda->id}/items", [
            'items' => [['platillo_id' => $this->refresco->id, 'cantidad' => 0]],
        ])->assertStatus(422)->assertJsonValidationErrors(['items.0.cantidad']);
    }

    /**
     * Valida que una orden inexistente responde 404 con el contrato de error.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @return void
     */
    public function test_orden_inexistente_responde_404(): void
    {
        $this->postJson('/api/comandas/99999/items', [
            'items' => [['platillo_id' => $this->refresco->id, 'cantidad' => 1]],
        ])->assertStatus(404)->assertJsonPath('status', 'error');
    }

    /**
     * Valida que cocina no puede agregar ítems a una cuenta (matriz RBAC, CLAUDE.md §9).
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001 / RF-ADM-008
     *
     * @return void
     */
    public function test_cocinero_no_puede_agregar_items(): void
    {
        $cocinero = User::factory()->create();
        $cocinero->assignRole('cocinero');
        Sanctum::actingAs($cocinero);

        $this->postJson("/api/comandas/{$this->comanda->id}/items", [
            'items' => [['platillo_id' => $this->refresco->id, 'cantidad' => 1]],
        ])->assertStatus(403);
    }
}
