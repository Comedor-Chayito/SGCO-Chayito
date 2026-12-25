<?php

namespace Tests\Feature\Api;

use App\Models\AperturaCaja;
use App\Models\CierreCaja;
use App\Models\Comanda;
use App\Models\RetiroParcial;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\Concerns\AbreCajaDelDia;
use Tests\TestCase;

/**
 * Pruebas del resumen de movimientos del turno de caja vigente (GET /api/movimientos-caja).
 */
class MovimientosCajaTest extends TestCase
{
    use AbreCajaDelDia;
    use RefreshDatabase;

    private User $cajero;

    /**
     * Prepara los roles y un cajero autenticado.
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

        foreach (['cajero', 'mesero', 'contadora', 'cocinero', 'administrador'] as $rol) {
            Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']);
        }

        $this->cajero = User::factory()->create(['name' => 'Cajero Uno']);
        $this->cajero->assignRole('cajero');
        Sanctum::actingAs($this->cajero);
    }

    /**
     * Registra una venta cobrada en un turno con el método indicado.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @param  AperturaCaja  $turno  Turno en que se cobró.
     * @param  float  $total  Total de la venta.
     * @param  string  $metodoPago  efectivo, tarjeta o transferencia.
     * @return Venta Venta creada.
     */
    private function crearVenta(AperturaCaja $turno, float $total, string $metodoPago): Venta
    {
        $comanda = Comanda::create([
            'usuario_id' => $this->cajero->id,
            'canal' => 'para_llevar',
            'estado' => 'pagada',
            'subtotal' => $total,
        ]);

        return Venta::create([
            'comanda_id' => $comanda->id,
            'usuario_id' => $this->cajero->id,
            'apertura_caja_id' => $turno->id,
            'total' => $total,
            'monto_recibido' => $total,
            'cambio' => 0,
            'metodo_pago' => $metodoPago,
        ]);
    }

    /**
     * Registra el cierre de un turno, sin pasar por la API.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @param  AperturaCaja  $turno  Turno a cerrar.
     * @param  bool  $esCierreDia  Si es el último turno del día.
     * @return void
     */
    private function cerrarTurno(AperturaCaja $turno, bool $esCierreDia = false): void
    {
        CierreCaja::create([
            'usuario_id' => $turno->usuario_id,
            'apertura_caja_id' => $turno->id,
            'fecha' => $turno->fecha->toDateString(),
            'es_cierre_dia' => $esCierreDia,
            'saldo_inicial' => $turno->saldo_inicial,
            'saldo_final' => $turno->saldo_inicial,
            'venta_del_dia' => 0,
        ]);
    }

    /**
     * Valida los totales por método, los retiros de cualquier usuario y el efectivo esperado
     * del turno abierto, sin sumar lo del turno anterior del mismo día.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @return void
     */
    public function test_resumen_del_turno_calcula_totales_y_efectivo_esperado(): void
    {
        $manana = $this->abrirCajaDelDia($this->cajero, 20.00);
        $this->crearVenta($manana, 100.00, 'efectivo');
        RetiroParcial::create([
            'usuario_id' => $this->cajero->id,
            'apertura_caja_id' => $manana->id,
            'monto' => 40.00,
            'motivo' => 'Caja fuerte',
        ]);
        $this->cerrarTurno($manana);

        $turno = $this->abrirCajaDelDia($this->cajero, 50.00);
        $this->crearVenta($turno, 10.50, 'efectivo');
        $this->crearVenta($turno, 4.25, 'efectivo');
        $this->crearVenta($turno, 8.00, 'tarjeta');
        $this->crearVenta($turno, 3.00, 'transferencia');

        $admin = User::factory()->create(['name' => 'Admin Dos']);
        foreach ([[$this->cajero, 5.00, 'Caja fuerte'], [$admin, 2.75, 'Cambio']] as [$usuario, $monto, $motivo]) {
            RetiroParcial::create([
                'usuario_id' => $usuario->id,
                'apertura_caja_id' => $turno->id,
                'monto' => $monto,
                'motivo' => $motivo,
            ]);
        }

        $respuesta = $this->getJson('/api/movimientos-caja');

        $respuesta->assertStatus(200)
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('data.estado', 'abierta')
            ->assertJsonPath('data.fecha', today()->toDateString())
            ->assertJsonPath('data.turno.id', $turno->id)
            ->assertJsonPath('data.turno.cajera', 'Cajero Uno')
            ->assertJsonPath('data.turno.cerrado_a', null);

        $totales = $respuesta->json('data.totales');
        $this->assertEquals(50.00, $totales['saldo_inicial']);
        $this->assertEquals(14.75, $totales['ventas_por_metodo']['efectivo']);
        $this->assertEquals(8.00, $totales['ventas_por_metodo']['tarjeta']);
        $this->assertEquals(3.00, $totales['ventas_por_metodo']['transferencia']);
        $this->assertEquals(25.75, $totales['total_ventas']);
        $this->assertSame(4, $totales['cantidad_ventas']);
        $this->assertEquals(7.75, $totales['total_retiros']);
        // 50.00 + 14.75 − 7.75
        $this->assertEquals(57.00, $totales['efectivo_esperado']);

        $movimientos = collect($respuesta->json('data.movimientos'));
        $this->assertSame(1, $movimientos->where('tipo', 'apertura')->count());
        $this->assertSame(4, $movimientos->where('tipo', 'venta')->count());
        $this->assertSame(2, $movimientos->where('tipo', 'retiro')->count());
        $this->assertContains('Admin Dos', $movimientos->pluck('usuario')->all());
    }

    /**
     * Valida que el estado recorre sin abrir, abierta, turno cerrado (esperando a la
     * siguiente cajera) y cerrada (cierre del día).
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @return void
     */
    public function test_estado_refleja_caja_sin_abrir_turno_cerrado_y_cerrada(): void
    {
        $this->getJson('/api/movimientos-caja')
            ->assertStatus(200)
            ->assertJsonPath('data.estado', 'sin_abrir')
            ->assertJsonPath('data.turno', null)
            ->assertJsonPath('data.movimientos', []);

        $manana = $this->abrirCajaDelDia($this->cajero);
        $this->getJson('/api/movimientos-caja')->assertJsonPath('data.estado', 'abierta');

        $this->cerrarTurno($manana);
        $this->getJson('/api/movimientos-caja')->assertJsonPath('data.estado', 'turno_cerrado');

        $tarde = $this->abrirCajaDelDia($this->cajero);
        $this->cerrarTurno($tarde, true);

        $respuesta = $this->getJson('/api/movimientos-caja')
            ->assertJsonPath('data.estado', 'cerrada')
            ->assertJsonPath('data.turno.id', $tarde->id);
        $this->assertSame(
            ['apertura', 'cierre'],
            collect($respuesta->json('data.movimientos'))->pluck('tipo')->all()
        );
    }

    /**
     * Valida la consulta de un día anterior y el rechazo de fechas futuras o mal formadas.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @return void
     */
    public function test_filtra_por_fecha_y_rechaza_fechas_invalidas(): void
    {
        $turnoAyer = AperturaCaja::create([
            'usuario_id' => $this->cajero->id,
            'fecha' => today()->subDay()->toDateString(),
            'saldo_inicial' => 0,
            'denominaciones' => [],
        ]);
        $this->crearVenta($turnoAyer, 9.00, 'efectivo');

        $this->getJson('/api/movimientos-caja?fecha='.today()->subDay()->toDateString())
            ->assertStatus(200)
            ->assertJsonPath('data.totales.cantidad_ventas', 1);

        $this->getJson('/api/movimientos-caja')
            ->assertStatus(200)
            ->assertJsonPath('data.totales.cantidad_ventas', 0);

        $this->getJson('/api/movimientos-caja?fecha='.today()->addDay()->toDateString())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['fecha']);

        $this->getJson('/api/movimientos-caja?fecha=18-11-2026')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['fecha']);
    }

    /**
     * Valida que sin sesión responde 401 y los roles fuera de caja reciben 403 (CLAUDE.md §9).
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-11-18
     *
     * @módulo POS – RF-POS-002 / RF-ADM-008
     *
     * @return void
     */
    public function test_acceso_restringido_a_roles_de_caja(): void
    {
        foreach (['mesero', 'contadora', 'cocinero'] as $rol) {
            $usuario = User::factory()->create();
            $usuario->assignRole($rol);
            Sanctum::actingAs($usuario);

            $this->getJson('/api/movimientos-caja')->assertStatus(403);
        }

        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        Sanctum::actingAs($admin);
        $this->getJson('/api/movimientos-caja')->assertStatus(200);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/movimientos-caja')->assertStatus(401);
    }
}
