<?php

namespace Tests\Feature\Api;

use App\Models\AperturaCaja;
use App\Models\CierreCaja;
use App\Models\Comanda;
use App\Models\Platillo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\Concerns\AbreCajaDelDia;
use Tests\TestCase;

/**
 * Pruebas de la validación del estado de la caja: no se cobra ni se retira sin turno
 * abierto o con la caja cerrada, no se toman comandas tras el cierre del día, "pagada" solo
 * se alcanza cobrando, el cierre del día no procede con comandas sin cobrar y las cuentas
 * abiertas pasan de un turno al siguiente.
 */
class EstadoCajaTest extends TestCase
{
    use AbreCajaDelDia;
    use RefreshDatabase;

    private User $cajero;

    private Platillo $platillo;

    /**
     * Prepara un cajero autenticado y un platillo disponible.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-11-18
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['cajero', 'mesero'] as $rol) {
            Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']);
        }

        $this->cajero = User::factory()->create();
        $this->cajero->assignRole('cajero');
        Sanctum::actingAs($this->cajero);

        $this->platillo = Platillo::create([
            'nombre' => 'Pupusa revuelta',
            'descripcion' => 'Platillo de prueba',
            'precio_unitario' => 1.00,
            'disponible' => true,
        ]);
    }

    /**
     * Crea una comanda para llevar con un platillo en el estado indicado.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-11-18
     *
     * @módulo POS – RF-POS-001
     *
     * @param  string  $estado  Estado inicial de la comanda.
     * @return Comanda Comanda creada.
     */
    private function crearComanda(string $estado = 'lista'): Comanda
    {
        return Comanda::create([
            'usuario_id' => $this->cajero->id,
            'canal' => 'para_llevar',
            'estado' => $estado,
            'subtotal' => 1.00,
        ]);
    }

    /**
     * Registra el cierre de caja de hoy directamente en la base.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-11-18
     *
     * @módulo POS – RF-POS-002 / CC-41
     *
     * @return void
     */
    private function cerrarCajaDeHoy(): void
    {
        CierreCaja::create([
            'usuario_id' => $this->cajero->id,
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
    }

    /**
     * Valida que no se puede cobrar si la caja de hoy no se ha abierto.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-11-18
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @return void
     */
    public function test_rechaza_cobro_sin_apertura_de_caja(): void
    {
        $comanda = $this->crearComanda();

        $this->postJson('/api/cobros', ['comanda_id' => $comanda->id, 'monto_recibido' => 5])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['caja']);

        $this->assertSame('lista', $comanda->fresh()->estado);
        $this->assertDatabaseCount('ventas', 0);
    }

    /**
     * Valida que no se puede cobrar después del cierre de caja del día.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-11-18
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @return void
     */
    public function test_rechaza_cobro_con_caja_cerrada(): void
    {
        $this->abrirCajaDelDia($this->cajero);
        $this->cerrarCajaDeHoy();
        $comanda = $this->crearComanda();

        $this->postJson('/api/cobros', ['comanda_id' => $comanda->id, 'monto_recibido' => 5])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['caja']);

        $this->assertDatabaseCount('ventas', 0);
    }

    /**
     * Valida que con la caja abierta el cobro se registra normalmente.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-11-18
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @return void
     */
    public function test_permite_cobro_con_caja_abierta(): void
    {
        $this->abrirCajaDelDia($this->cajero);
        $comanda = $this->crearComanda();

        $this->postJson('/api/cobros', ['comanda_id' => $comanda->id, 'monto_recibido' => 5])
            ->assertStatus(201);

        $this->assertSame('pagada', $comanda->fresh()->estado);
    }

    /**
     * Valida que no se registran retiros si la caja de hoy no se ha abierto.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-11-18
     *
     * @módulo POS – US-POS-03 / CC-37
     *
     * @return void
     */
    public function test_rechaza_retiro_sin_apertura_de_caja(): void
    {
        $this->postJson('/api/retiros', ['monto' => 10, 'motivo' => 'Depósito a caja fuerte'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['caja']);

        $this->assertDatabaseCount('retiros_parciales', 0);
    }

    /**
     * Valida que se pueden tomar comandas antes de abrir la caja.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-11-18
     *
     * @módulo POS – RF-POS-001 / US-POS-04
     *
     * @return void
     */
    public function test_permite_registrar_comanda_sin_apertura(): void
    {
        $this->postJson('/api/comandas', [
            'canal' => 'para_llevar',
            'items' => [['platillo_id' => $this->platillo->id, 'cantidad' => 1]],
        ])->assertStatus(201);
    }

    /**
     * Valida que no se toman comandas después del cierre de caja del día.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-11-18
     *
     * @módulo POS – RF-POS-001 / US-POS-04
     *
     * @return void
     */
    public function test_rechaza_registrar_comanda_con_caja_cerrada(): void
    {
        $this->abrirCajaDelDia($this->cajero);
        $this->cerrarCajaDeHoy();

        $this->postJson('/api/comandas', [
            'canal' => 'para_llevar',
            'items' => [['platillo_id' => $this->platillo->id, 'cantidad' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors(['caja']);

        $this->assertDatabaseCount('comandas', 0);
    }

    /**
     * Valida que el PATCH de estado no acepta "pagada": solo el cobro la registra.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-11-18
     *
     * @módulo POS – RF-POS-002 / US-POS-02
     *
     * @return void
     */
    public function test_rechaza_marcar_pagada_por_endpoint_de_estado(): void
    {
        $this->abrirCajaDelDia($this->cajero);
        $comanda = $this->crearComanda();

        $this->patchJson("/api/comandas/{$comanda->id}/estado", ['estado' => 'pagada'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['estado']);

        $this->assertSame('lista', $comanda->fresh()->estado);
        $this->assertDatabaseCount('ventas', 0);
    }

    /**
     * Valida que no se cierra la caja con comandas sin cobrar y que el mensaje las enumera.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-11-18
     *
     * @módulo POS – RF-POS-002 / CC-41
     *
     * @return void
     */
    public function test_rechaza_cierre_con_comandas_sin_cobrar(): void
    {
        $this->abrirCajaDelDia($this->cajero);
        $pendiente = $this->crearComanda('pendiente');
        $lista = $this->crearComanda('lista');

        $respuesta = $this->postJson('/api/cierres-caja', [
            'es_cierre_dia' => true,
            'saldo_final' => 0,
        ]);

        $respuesta->assertStatus(422)->assertJsonValidationErrors(['caja']);
        $this->assertStringContainsString("#{$pendiente->id}", $respuesta->json('errors.caja.0'));
        $this->assertStringContainsString("#{$lista->id}", $respuesta->json('errors.caja.0'));
        $this->assertDatabaseCount('cierres_caja', 0);
    }

    /**
     * Valida que una comanda de un día anterior sin cobrar también bloquea el cierre.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-11-18
     *
     * @módulo POS – RF-POS-002 / CC-41
     *
     * @return void
     */
    public function test_rechaza_cierre_con_comanda_abierta_de_dia_anterior(): void
    {
        $this->abrirCajaDelDia($this->cajero);
        $antigua = $this->crearComanda('pendiente');
        $antigua->forceFill(['created_at' => now()->subDay()])->save();

        $this->postJson('/api/cierres-caja', [
            'es_cierre_dia' => true,
            'saldo_final' => 0,
        ])->assertStatus(422)->assertJsonValidationErrors(['caja']);
    }

    /**
     * Valida que el cierre procede cuando todas las comandas están cobradas o canceladas.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-11-18
     *
     * @módulo POS – RF-POS-002 / CC-41
     *
     * @return void
     */
    public function test_permite_cierre_con_comandas_cobradas_o_canceladas(): void
    {
        $this->abrirCajaDelDia($this->cajero);
        $this->crearComanda('pagada');
        $this->crearComanda('cancelada');

        $this->postJson('/api/cierres-caja', [
            'es_cierre_dia' => true,
            'saldo_final' => 0,
        ])->assertStatus(201);
    }

    /**
     * Valida que una cuenta abierta en el turno de la mañana sigue abierta tras el cierre de
     * ese turno y, cobrada en la tarde, cuenta para la cajera de la tarde.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @return void
     */
    public function test_cuenta_abierta_pasa_al_siguiente_turno(): void
    {
        $manana = $this->abrirCajaDelDia($this->cajero, 20.00);
        $cuenta = $this->crearComanda('pendiente');

        $this->postJson('/api/cierres-caja', ['saldo_final' => 20.00])
            ->assertStatus(201)
            ->assertJsonPath('data.total_ventas_efectivo', '0.00');

        $cajeraTarde = User::factory()->create();
        $cajeraTarde->assignRole('cajero');
        Sanctum::actingAs($cajeraTarde);
        $tarde = $this->abrirCajaDelDia($cajeraTarde, 20.00);

        $this->postJson('/api/cobros', ['comanda_id' => $cuenta->id, 'monto_recibido' => 1.00])
            ->assertStatus(201);

        $this->assertDatabaseHas('ventas', ['comanda_id' => $cuenta->id, 'apertura_caja_id' => $tarde->id]);
        $this->assertDatabaseMissing('ventas', ['apertura_caja_id' => $manana->id]);

        $this->postJson('/api/cierres-caja', ['saldo_final' => 21.00, 'es_cierre_dia' => true])
            ->assertStatus(201)
            ->assertJsonPath('data.total_ventas_efectivo', '1.00')
            ->assertJsonPath('data.diferencia', '0.00');
    }

    /**
     * Valida que entre un turno cerrado y el siguiente no se cobra, pero sí se toman comandas.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @return void
     */
    public function test_entre_turnos_no_se_cobra_pero_si_se_toman_comandas(): void
    {
        $this->abrirCajaDelDia($this->cajero);
        $this->postJson('/api/cierres-caja', ['saldo_final' => 0])->assertStatus(201);
        $comanda = $this->crearComanda();

        $this->postJson('/api/cobros', ['comanda_id' => $comanda->id, 'monto_recibido' => 5])
            ->assertStatus(422)
            ->assertJsonPath('errors.caja.0', 'No hay un turno de caja abierto. Registra la apertura de tu turno antes de continuar.');

        $this->postJson('/api/comandas', [
            'canal' => 'para_llevar',
            'items' => [['platillo_id' => $this->platillo->id, 'cantidad' => 1]],
        ])->assertStatus(201);
    }

    /**
     * Valida que un turno de ayer que quedó abierto impide cobrar hoy hasta que se cierre.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @return void
     */
    public function test_turno_de_ayer_sin_cerrar_impide_cobrar_hoy(): void
    {
        AperturaCaja::create([
            'usuario_id' => $this->cajero->id,
            'fecha' => today()->subDay()->toDateString(),
            'saldo_inicial' => 0,
            'denominaciones' => [],
        ]);
        $comanda = $this->crearComanda();

        $respuesta = $this->postJson('/api/cobros', ['comanda_id' => $comanda->id, 'monto_recibido' => 5])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['caja']);

        $this->assertStringContainsString(today()->subDay()->toDateString(), $respuesta->json('errors.caja.0'));
        $this->assertDatabaseCount('ventas', 0);
    }
}
