<?php

namespace Tests\Feature\Api;

use App\Models\CierreCaja;
use App\Models\Comanda;
use App\Models\Mesa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Pruebas de asignar o cambiar la mesa de una cuenta abierta: en el comedor a la vista
 * el cliente escoge en el mostrador y se sienta después; varias cuentas comparten mesa.
 *
 * @autor  manuelmv15
 *
 * @fecha  2026-12-25
 *
 * @módulo POS – RF-POS-001
 */
class AsignarMesaComandaTest extends TestCase
{
    use RefreshDatabase;

    protected User $mesero;

    protected Mesa $mesaUno;

    protected Mesa $mesaDos;

    /**
     * Prepara un mesero autenticado y dos mesas libres.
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

        $this->mesaUno = Mesa::create(['numero' => 1, 'capacidad' => 4, 'estado' => 'libre']);
        $this->mesaDos = Mesa::create(['numero' => 2, 'capacidad' => 4, 'estado' => 'libre']);
    }

    /**
     * Crea una cuenta con los datos indicados.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @param  int|null  $mesaId  Mesa de la cuenta, o null si aún no se sienta.
     * @param  string  $estado  Estado de la cuenta.
     * @param  string  $canal  Canal de venta.
     * @return Comanda
     */
    private function crearCuenta(?int $mesaId = null, string $estado = 'pendiente', string $canal = 'mesa'): Comanda
    {
        return Comanda::create([
            'mesa_id' => $mesaId,
            'usuario_id' => $this->mesero->id,
            'canal' => $canal,
            'estado' => $estado,
            'subtotal' => 3.00,
        ]);
    }

    /**
     * Valida que una cuenta registrada sin mesa recibe su mesa y la ocupa.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @return void
     */
    public function test_asigna_mesa_a_cuenta_sin_mesa_y_la_ocupa(): void
    {
        $cuenta = $this->crearCuenta();

        $response = $this->patchJson("/api/comandas/{$cuenta->id}/mesa", ['mesa_id' => $this->mesaUno->id]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('message', "Orden #{$cuenta->id} asignada a la mesa 1.")
            ->assertJsonPath('data.mesa.numero', 1);

        $this->assertSame($this->mesaUno->id, $cuenta->fresh()->mesa_id);
        $this->assertSame('ocupada', $this->mesaUno->fresh()->estado);
    }

    /**
     * Valida que al mover la única cuenta de una mesa, esa mesa queda libre.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @return void
     */
    public function test_cambiar_de_mesa_libera_la_anterior_si_queda_vacia(): void
    {
        $this->mesaUno->update(['estado' => 'ocupada']);
        $cuenta = $this->crearCuenta($this->mesaUno->id);

        $this->patchJson("/api/comandas/{$cuenta->id}/mesa", ['mesa_id' => $this->mesaDos->id])
            ->assertStatus(200);

        $this->assertSame('libre', $this->mesaUno->fresh()->estado);
        $this->assertSame('ocupada', $this->mesaDos->fresh()->estado);
    }

    /**
     * Valida que la mesa anterior sigue ocupada si otra cuenta abierta la usa.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @return void
     */
    public function test_cambiar_de_mesa_no_libera_la_anterior_si_hay_otra_cuenta(): void
    {
        $this->mesaUno->update(['estado' => 'ocupada']);
        $cuenta = $this->crearCuenta($this->mesaUno->id);
        $this->crearCuenta($this->mesaUno->id);

        $this->patchJson("/api/comandas/{$cuenta->id}/mesa", ['mesa_id' => $this->mesaDos->id])
            ->assertStatus(200);

        $this->assertSame('ocupada', $this->mesaUno->fresh()->estado);
    }

    /**
     * Valida que se puede asignar una mesa ya ocupada: varias cuentas comparten mesa.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @return void
     */
    public function test_permite_mesa_ocupada_por_otra_cuenta(): void
    {
        $this->mesaUno->update(['estado' => 'ocupada']);
        $this->crearCuenta($this->mesaUno->id);
        $cuenta = $this->crearCuenta();

        $this->patchJson("/api/comandas/{$cuenta->id}/mesa", ['mesa_id' => $this->mesaUno->id])
            ->assertStatus(200);

        $this->assertSame(2, Comanda::where('mesa_id', $this->mesaUno->id)->count());
    }

    /**
     * Valida que no se asigna mesa a una cuenta cobrada, cancelada o para llevar.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @return void
     */
    public function test_rechaza_cuenta_cerrada_o_que_no_es_de_mesa(): void
    {
        $cuentas = [
            $this->crearCuenta(null, 'pagada'),
            $this->crearCuenta(null, 'cancelada'),
            $this->crearCuenta(null, 'pendiente', 'para_llevar'),
        ];

        foreach ($cuentas as $cuenta) {
            $this->patchJson("/api/comandas/{$cuenta->id}/mesa", ['mesa_id' => $this->mesaUno->id])
                ->assertStatus(422)
                ->assertJsonPath('status', 'error')
                ->assertJsonValidationErrors(['comanda']);

            $this->assertNull($cuenta->fresh()->mesa_id);
        }

        $this->assertSame('libre', $this->mesaUno->fresh()->estado);
    }

    /**
     * Valida que la mesa debe existir y estar activa.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @return void
     */
    public function test_rechaza_mesa_inexistente_o_desactivada(): void
    {
        $cuenta = $this->crearCuenta();
        $this->mesaDos->update(['activa' => false]);

        $this->patchJson("/api/comandas/{$cuenta->id}/mesa", ['mesa_id' => 99999])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['mesa_id']);

        $this->patchJson("/api/comandas/{$cuenta->id}/mesa", ['mesa_id' => $this->mesaDos->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['mesa_id']);

        $this->patchJson("/api/comandas/{$cuenta->id}/mesa", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['mesa_id']);
    }

    /**
     * Valida que no se cambia la mesa después del cierre de caja del día.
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
        $cuenta = $this->crearCuenta();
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

        $this->patchJson("/api/comandas/{$cuenta->id}/mesa", ['mesa_id' => $this->mesaUno->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['caja']);
    }

    /**
     * Valida que cocina no puede asignar mesas (matriz RBAC, CLAUDE.md §9).
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001 / RF-ADM-008
     *
     * @return void
     */
    public function test_cocinero_no_puede_asignar_mesa(): void
    {
        $cuenta = $this->crearCuenta();
        $cocinero = User::factory()->create();
        $cocinero->assignRole('cocinero');
        Sanctum::actingAs($cocinero);

        $this->patchJson("/api/comandas/{$cuenta->id}/mesa", ['mesa_id' => $this->mesaUno->id])
            ->assertStatus(403);
    }
}
