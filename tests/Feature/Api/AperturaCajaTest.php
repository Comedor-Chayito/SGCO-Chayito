<?php

namespace Tests\Feature\Api;

use App\Models\AperturaCaja;
use App\Models\CierreCaja;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Pruebas del registro y consulta de apertura de caja y saldo inicial por denominación
 * (US-POS-04 / RF-POS-002 / CC-39).
 *
 * @autor  Equipo SGCO-Chayito
 *
 * @fecha  2026-10-15
 *
 * @módulo POS – US-POS-04 / RF-POS-002 (CC-39)
 */
class AperturaCajaTest extends TestCase
{
    use RefreshDatabase;

    protected User $cajero;

    protected User $mesero;

    /**
     * Configuración inicial antes de cada prueba.
     *
     * @autor  Equipo SGCO-Chayito
     *
     * @fecha  2026-10-15
     *
     * @módulo POS – US-POS-04 / RF-POS-002 (CC-39)
     */
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['cajero', 'mesero', 'administrador'] as $rol) {
            Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']);
        }

        $this->cajero = User::factory()->create();
        $this->cajero->assignRole('cajero');

        $this->mesero = User::factory()->create();
        $this->mesero->assignRole('mesero');

        Sanctum::actingAs($this->cajero);
    }

    /**
     * Valida que un cajero registra la apertura con denominaciones y calcula el saldo inicial exacto.
     */
    public function test_cajero_registra_apertura_con_saldo_inicial_por_denominacion(): void
    {
        $payload = [
            'fecha' => today()->toDateString(),
            'denominaciones' => [
                ['denominacion' => 100, 'tipo' => 'billete', 'cantidad' => 1], // $100.00
                ['denominacion' => 50,  'tipo' => 'billete', 'cantidad' => 2], // $100.00
                ['denominacion' => 20,  'tipo' => 'billete', 'cantidad' => 3], // $60.00
                ['denominacion' => 10,  'tipo' => 'billete', 'cantidad' => 2], // $20.00
                ['denominacion' => 5,   'tipo' => 'billete', 'cantidad' => 2], // $10.00
                ['denominacion' => 1,   'tipo' => 'billete', 'cantidad' => 5], // $5.00
                ['denominacion' => 0.25, 'tipo' => 'moneda',  'cantidad' => 10], // $2.50
                ['denominacion' => 0.10, 'tipo' => 'moneda',  'cantidad' => 10], // $1.00
                ['denominacion' => 0.05, 'tipo' => 'moneda',  'cantidad' => 8], // $0.40
                ['denominacion' => 0.01, 'tipo' => 'moneda',  'cantidad' => 10], // $0.10
            ],
            'observaciones' => 'Apertura con fondo de cambio completo',
        ];

        // Total esperado: 100 + 100 + 60 + 20 + 10 + 5 + 2.50 + 1.00 + 0.40 + 0.10 = 299.00
        $response = $this->postJson('/api/aperturas-caja', $payload);

        $response->assertStatus(201)
            ->assertJson([
                'status' => 'ok',
                'message' => 'Apertura de caja registrada correctamente.',
                'data' => [
                    'usuario_id' => $this->cajero->id,
                    'fecha' => today()->toDateString(),
                    'saldo_inicial' => '299.00',
                    'observaciones' => 'Apertura con fondo de cambio completo',
                ],
            ]);

        $this->assertDatabaseHas('aperturas_caja', [
            'usuario_id' => $this->cajero->id,
            'fecha' => today()->toDateString(),
            'saldo_inicial' => 299.00,
        ]);

        $this->assertDatabaseHas('auditorias', [
            'usuario_id' => $this->cajero->id,
            'accion' => 'apertura_caja',
            'entidad_type' => AperturaCaja::class,
        ]);
    }

    /**
     * Valida que no se abre un turno mientras otro sigue abierto: hay una sola gaveta.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – US-POS-04 / RF-POS-002
     *
     * @return void
     */
    public function test_no_permite_abrir_turno_con_otro_abierto(): void
    {
        $this->abrirTurno($this->cajero, 100.00);

        $otraCajera = User::factory()->create(['name' => 'Cajera Tarde']);
        $otraCajera->assignRole('cajero');
        Sanctum::actingAs($otraCajera);

        $response = $this->postJson('/api/aperturas-caja', [
            'denominaciones' => [
                ['denominacion' => 20, 'tipo' => 'billete', 'cantidad' => 5],
            ],
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['caja']);
        $this->assertStringContainsString('Ya hay un turno abierto de '.$this->cajero->name, $response->json('message'));
        $this->assertDatabaseCount('aperturas_caja', 1);
    }

    /**
     * Valida que, cerrado el turno de la mañana, la cajera de la tarde abre el suyo contando
     * de nuevo y la respuesta trae el saldo que dejó la anterior para compararlo.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – US-POS-04 / RF-POS-002
     *
     * @return void
     */
    public function test_permite_segundo_turno_tras_cerrar_el_primero(): void
    {
        $manana = $this->abrirTurno($this->cajero, 50.00);
        $this->cerrarTurno($manana, 75.00);

        $cajeraTarde = User::factory()->create();
        $cajeraTarde->assignRole('cajero');
        Sanctum::actingAs($cajeraTarde);

        $this->postJson('/api/aperturas-caja', [
            'denominaciones' => [
                ['denominacion' => 20, 'tipo' => 'billete', 'cantidad' => 3],
                ['denominacion' => 10, 'tipo' => 'billete', 'cantidad' => 1],
            ],
        ])->assertStatus(201)
            ->assertJsonPath('data.usuario_id', $cajeraTarde->id)
            ->assertJsonPath('data.saldo_inicial', '70.00')
            ->assertJsonPath('data.saldo_turno_anterior', 75);

        $this->assertDatabaseCount('aperturas_caja', 2);
    }

    /**
     * Valida que no se abre otro turno después del cierre del día.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – US-POS-04 / RF-POS-002
     *
     * @return void
     */
    public function test_no_permite_apertura_si_la_caja_del_dia_ya_fue_cerrada(): void
    {
        $turno = $this->abrirTurno($this->cajero, 50.00);
        $this->cerrarTurno($turno, 130.00, true);

        $response = $this->postJson('/api/aperturas-caja', [
            'fecha' => today()->toDateString(),
            'denominaciones' => [
                ['denominacion' => 50, 'tipo' => 'billete', 'cantidad' => 1],
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['caja'])
            ->assertJsonPath('message', 'La caja de esta fecha ya fue cerrada; no se puede abrir otro turno.');
    }

    /**
     * Valida que el cajero consulta el turno abierto; en el primer turno no hay anterior.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – US-POS-04 / RF-POS-002
     *
     * @return void
     */
    public function test_cajero_obtiene_el_turno_abierto(): void
    {
        $apertura = $this->abrirTurno($this->cajero, 150.00, 'Turno mañana');

        $this->getJson('/api/aperturas-caja/turno')
            ->assertStatus(200)
            ->assertJson([
                'status' => 'ok',
                'message' => 'Hay un turno de caja abierto.',
                'data' => [
                    'fecha' => today()->toDateString(),
                    'turno' => [
                        'id' => $apertura->id,
                        'saldo_inicial' => '150.00',
                        'observaciones' => 'Turno mañana',
                        'saldo_turno_anterior' => null,
                        'usuario' => ['id' => $this->cajero->id],
                    ],
                    'dia_cerrado' => false,
                    'turno_anterior' => null,
                ],
            ])
            ->assertJsonMissingPath('data.turno.usuario.roles');
    }

    /**
     * Valida el estado del turno entre turnos y tras el cierre del día: sin turno abierto,
     * con el saldo que dejó la cajera saliente y, al final, el día cerrado.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – US-POS-04 / RF-POS-002
     *
     * @return void
     */
    public function test_estado_del_turno_entre_turnos_y_tras_el_cierre_del_dia(): void
    {
        $manana = $this->abrirTurno($this->cajero, 50.00);
        $this->cerrarTurno($manana, 64.25);

        $this->getJson('/api/aperturas-caja/turno')
            ->assertStatus(200)
            ->assertJsonPath('message', 'No hay un turno de caja abierto.')
            ->assertJsonPath('data.turno', null)
            ->assertJsonPath('data.dia_cerrado', false)
            ->assertJsonPath('data.turno_anterior.saldo_final', 64.25)
            ->assertJsonPath('data.turno_anterior.cajera', $this->cajero->name);

        $tarde = $this->abrirTurno($this->cajero, 64.25);

        $this->getJson('/api/aperturas-caja/turno')
            ->assertJsonPath('data.turno.id', $tarde->id)
            ->assertJsonPath('data.turno.saldo_turno_anterior', 64.25);

        $this->cerrarTurno($tarde, 90.00, true);

        $this->getJson('/api/aperturas-caja/turno')
            ->assertJsonPath('data.turno', null)
            ->assertJsonPath('data.dia_cerrado', true)
            ->assertJsonPath('data.turno_anterior.saldo_final', 90);
    }

    /**
     * Valida que roles sin permiso de caja (ej. mesero) reciben 403 Forbidden.
     */
    public function test_mesero_no_puede_registrar_apertura_de_caja(): void
    {
        Sanctum::actingAs($this->mesero);

        $payload = [
            'denominaciones' => [
                ['denominacion' => 10, 'tipo' => 'billete', 'cantidad' => 1],
            ],
        ];

        $response = $this->postJson('/api/aperturas-caja', $payload);

        $response->assertStatus(403);
    }

    /**
     * Abre un turno hoy para la cajera indicada, sin pasar por la API.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – US-POS-04 / RF-POS-002
     *
     * @param  User  $cajera  Quien abre el turno.
     * @param  float  $saldoInicial  Saldo inicial contado.
     * @param  string|null  $observaciones  Observaciones de la apertura.
     * @return AperturaCaja Turno abierto.
     */
    private function abrirTurno(User $cajera, float $saldoInicial, ?string $observaciones = null): AperturaCaja
    {
        return AperturaCaja::create([
            'usuario_id' => $cajera->id,
            'fecha' => today()->toDateString(),
            'saldo_inicial' => $saldoInicial,
            'denominaciones' => [
                ['denominacion' => $saldoInicial, 'tipo' => 'billete', 'cantidad' => 1, 'subtotal' => $saldoInicial],
            ],
            'observaciones' => $observaciones,
        ]);
    }

    /**
     * Registra el cierre de un turno con el saldo final contado, sin pasar por la API.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – US-POS-04 / RF-POS-002
     *
     * @param  AperturaCaja  $turno  Turno a cerrar.
     * @param  float  $saldoFinal  Efectivo contado al cerrar.
     * @param  bool  $esCierreDia  Si es el último turno del día.
     * @return void
     */
    private function cerrarTurno(AperturaCaja $turno, float $saldoFinal, bool $esCierreDia = false): void
    {
        CierreCaja::create([
            'usuario_id' => $turno->usuario_id,
            'apertura_caja_id' => $turno->id,
            'fecha' => $turno->fecha->toDateString(),
            'es_cierre_dia' => $esCierreDia,
            'saldo_inicial' => $turno->saldo_inicial,
            'saldo_final' => $saldoFinal,
            'venta_del_dia' => round($saldoFinal - (float) $turno->saldo_inicial, 2),
        ]);
    }
}
