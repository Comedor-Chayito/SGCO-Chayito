<?php

namespace Tests\Feature\Api;

use App\Models\Comanda;
use App\Models\Mesa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Pruebas del cambio manual de estado de una comanda. En el comedor a la vista no hay cola
 * de cocina: el único cambio manual es cancelar una cuenta abierta, y lo hace caja.
 *
 * @autor  manuelmv15
 *
 * @fecha  2026-12-25
 *
 * @módulo POS – RF-POS-001
 */
class EstadoComandaTest extends TestCase
{
    use RefreshDatabase;

    protected User $cajero;

    /**
     * Prepara un cajero autenticado.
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

        foreach (['cajero', 'cocinero'] as $rol) {
            Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']);
        }

        $this->cajero = User::factory()->create();
        $this->cajero->assignRole('cajero');
        Sanctum::actingAs($this->cajero);
    }

    /**
     * Crea una cuenta en el estado indicado.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @param  string  $estado  Estado de la cuenta.
     * @param  int|null  $mesaId  Mesa de la cuenta, si tiene.
     * @return Comanda
     */
    private function crearComanda(string $estado, ?int $mesaId = null): Comanda
    {
        return Comanda::create([
            'usuario_id' => $this->cajero->id,
            'mesa_id' => $mesaId,
            'canal' => $mesaId ? 'mesa' : 'para_llevar',
            'estado' => $estado,
            'subtotal' => 5.00,
        ]);
    }

    /**
     * Valida que caja cancela una cuenta abierta y la mesa queda libre si no tiene otras.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @return void
     */
    public function test_caja_cancela_cuenta_abierta_y_libera_la_mesa(): void
    {
        $mesa = Mesa::create(['numero' => 1, 'capacidad' => 4, 'estado' => 'ocupada']);
        $comanda = $this->crearComanda('pendiente', $mesa->id);

        $response = $this->patchJson("/api/comandas/{$comanda->id}/estado", ['estado' => 'cancelada']);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('data.estado', 'cancelada');

        $this->assertSame('libre', $mesa->fresh()->estado);
    }

    /**
     * Valida que los estados de la antigua cola de cocina ya no se aceptan.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @return void
     */
    public function test_rechaza_estados_de_la_antigua_cola_de_cocina(): void
    {
        $comanda = $this->crearComanda('pendiente');

        foreach (['pendiente', 'en_preparacion', 'lista', 'pagada'] as $estado) {
            $this->patchJson("/api/comandas/{$comanda->id}/estado", ['estado' => $estado])
                ->assertStatus(422)
                ->assertJsonPath('status', 'error')
                ->assertJsonValidationErrors(['estado']);
        }

        $this->assertSame('pendiente', $comanda->fresh()->estado);
    }

    /**
     * Valida que una cuenta pagada no se puede cancelar.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @return void
     */
    public function test_comanda_pagada_no_puede_cancelarse(): void
    {
        $comanda = $this->crearComanda('pagada');

        $this->patchJson("/api/comandas/{$comanda->id}/estado", ['estado' => 'cancelada'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['estado']);

        $this->assertSame('pagada', $comanda->fresh()->estado);
    }

    /**
     * Valida que cocina ya no cambia el estado de las comandas.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001 / RF-ADM-008
     *
     * @return void
     */
    public function test_cocinero_no_cambia_estado_de_comandas(): void
    {
        $comanda = $this->crearComanda('pendiente');
        $cocinero = User::factory()->create();
        $cocinero->assignRole('cocinero');
        Sanctum::actingAs($cocinero);

        $this->patchJson("/api/comandas/{$comanda->id}/estado", ['estado' => 'cancelada'])
            ->assertStatus(403);
    }

    /**
     * Valida que la cola de cocina y el ticket de cocina ya no existen.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @return void
     */
    public function test_cola_y_ticket_de_cocina_ya_no_existen(): void
    {
        $uris = collect(Route::getRoutes()->getRoutes())->map(fn ($ruta) => $ruta->uri());

        $this->assertNotContains('api/comandas/cocina', $uris);
        $this->assertNotContains('api/comandas/{comanda}/impresion', $uris);
    }
}
