<?php

namespace Tests\Feature\Api;

use App\Models\AperturaCaja;
use App\Models\CierreCaja;
use App\Models\Comanda;
use App\Models\Mesa;
use App\Models\Platillo;
use App\Models\RetiroParcial;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Pruebas del cierre de cada turno de caja, del cierre del día y de la bitácora inalterable
 * (US-POS-04 / RF-POS-002 / CC-41).
 *
 * @autor  Jeferson De La Cruz
 *
 * @fecha  2026-09-22
 *
 * @módulo POS – RF-POS-002
 */
class CierreCajaTest extends TestCase
{
    use RefreshDatabase;

    protected User $cajero;

    protected Mesa $mesa;

    protected Platillo $platillo;

    protected ?AperturaCaja $turno = null;

    /**
     * Configuración inicial antes de cada prueba de cierre.
     *
     * @autor  Jeferson De La Cruz
     *
     * @fecha  2026-09-22
     *
     * @módulo POS – RF-POS-002 / CC-41
     */
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['administrador', 'cajero', 'mesero', 'cocinero', 'contadora'] as $rol) {
            Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']);
        }

        $this->cajero = User::factory()->create();
        $this->cajero->assignRole('cajero');
        Sanctum::actingAs($this->cajero);

        $this->mesa = Mesa::create([
            'numero' => 1,
            'capacidad' => 4,
            'estado' => 'libre',
        ]);

        $this->platillo = Platillo::create([
            'nombre' => 'Pupusa de Queso',
            'descripcion' => 'Pupusa artesanal de queso',
            'precio_unitario' => 0.75,
            'disponible' => true,
        ]);
    }

    /**
     * Crea ventas y retiros de prueba para un día dado.
     *
     * @autor  Jeferson De La Cruz
     *
     * @fecha  2026-09-22
     *
     * @módulo POS – RF-POS-002 / CC-41
     *
     * @param  string  $fecha  Fecha en formato Y-m-d.
     * @param  array  $ventasData  Arreglo de [total, metodo_pago].
     * @param  array  $retirosData  Arreglo de montos de retiro.
     * @param  string  $hora  Hora de registro en formato H:i:s.
     * @param  AperturaCaja|null  $turno  Turno al que se ligan; por defecto el último abierto.
     */
    private function crearDatosDia(
        string $fecha,
        array $ventasData = [],
        array $retirosData = [],
        string $hora = '12:00:00',
        ?AperturaCaja $turno = null
    ): void {
        $fechaHora = $fecha.' '.$hora;
        $turnoId = ($turno ?? $this->turno)?->id;

        foreach ($ventasData as $ventaInfo) {
            $comanda = Comanda::create([
                'mesa_id' => $this->mesa->id,
                'usuario_id' => $this->cajero->id,
                'canal' => 'mesa',
                'estado' => 'pagada',
                'subtotal' => $ventaInfo[0],
            ]);

            $venta = Venta::forceCreate([
                'comanda_id' => $comanda->id,
                'usuario_id' => $this->cajero->id,
                'apertura_caja_id' => $turnoId,
                'total' => $ventaInfo[0],
                'monto_recibido' => $ventaInfo[0],
                'cambio' => 0.00,
                'metodo_pago' => $ventaInfo[1] ?? 'efectivo',
                'created_at' => $fechaHora,
                'updated_at' => $fechaHora,
            ]);
        }

        foreach ($retirosData as $monto) {
            RetiroParcial::forceCreate([
                'usuario_id' => $this->cajero->id,
                'apertura_caja_id' => $turnoId,
                'monto' => $monto,
                'motivo' => 'Retiro de prueba',
                'created_at' => $fechaHora,
                'updated_at' => $fechaHora,
            ]);
        }
    }

    /**
     * Abre un turno de caja en una fecha con el saldo inicial indicado; queda como turno actual.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – US-POS-04 / RF-POS-002
     *
     * @param  string  $fecha  Fecha en formato Y-m-d.
     * @param  float  $saldoInicial  Saldo inicial contado en la apertura.
     * @param  User|null  $cajera  Quien abre el turno; por defecto el cajero de la prueba.
     * @return AperturaCaja Turno abierto.
     */
    private function abrirCaja(string $fecha, float $saldoInicial = 100.00, ?User $cajera = null): AperturaCaja
    {
        return $this->turno = AperturaCaja::create([
            'usuario_id' => ($cajera ?? $this->cajero)->id,
            'fecha' => $fecha,
            'saldo_inicial' => $saldoInicial,
            'denominaciones' => [[
                'denominacion' => $saldoInicial,
                'tipo' => 'billete',
                'cantidad' => 1,
                'subtotal' => $saldoInicial,
            ]],
        ]);
    }

    /**
     * Valida que un cierre de caja se procesa correctamente con ventas y retiros del día.
     *
     * @autor  Jeferson De La Cruz
     *
     * @fecha  2026-09-22
     *
     * @módulo POS – RF-POS-002 / CC-41
     */
    public function test_cierre_caja_exitoso_con_ventas_y_retiros(): void
    {
        $fecha = '2026-09-21';

        // Ventas del día: $50 efectivo + $20 transferencia = $70 total
        // Retiros: $30
        $turno = $this->abrirCaja($fecha, 100.00);
        $this->crearDatosDia($fecha, [
            [50.00, 'efectivo'],
            [20.00, 'transferencia'],
        ], [30.00]);

        // Saldo inicial (apertura): $100, Saldo final: $120
        // Venta del día = (30 + 120) − 100 = 50
        // Diferencia = 50 (venta_del_dia) − 50 (efectivo) = 0
        $payload = [
            'saldo_final' => 120.00,
        ];

        $response = $this->postJson('/api/cierres-caja', $payload);

        $response->assertStatus(201)
            ->assertJson([
                'status' => 'ok',
                'message' => 'Turno cerrado correctamente.',
                'data' => [
                    'fecha' => $fecha,
                    'apertura_caja_id' => $turno->id,
                    'es_cierre_dia' => false,
                    'saldo_inicial' => '100.00',
                    'total_ventas_efectivo' => '50.00',
                    'total_ventas_transferencia' => '20.00',
                    'total_retiros' => '30.00',
                    'saldo_final' => '120.00',
                    'venta_del_dia' => '50.00',
                    'diferencia' => '0.00',
                ],
            ]);

        $this->assertDatabaseHas('cierres_caja', [
            'fecha' => $fecha,
            'venta_del_dia' => 50.00,
            'diferencia' => 0.00,
        ]);
    }

    /**
     * Valida que un cierre sin ventas ni retiros produce totales en cero.
     *
     * @autor  Jeferson De La Cruz
     *
     * @fecha  2026-09-22
     *
     * @módulo POS – RF-POS-002 / CC-41
     */
    public function test_cierre_caja_sin_ventas_ni_retiros(): void
    {
        $fecha = '2026-09-21';

        // Sin ventas ni retiros; saldo inicial = saldo final = 100
        // Venta del día = (0 + 100) − 100 = 0
        $this->abrirCaja($fecha, 100.00);
        $payload = [
            'saldo_final' => 100.00,
        ];

        $response = $this->postJson('/api/cierres-caja', $payload);

        $response->assertStatus(201)
            ->assertJson([
                'data' => [
                    'total_ventas_efectivo' => '0.00',
                    'total_ventas_transferencia' => '0.00',
                    'total_retiros' => '0.00',
                    'venta_del_dia' => '0.00',
                    'diferencia' => '0.00',
                ],
            ]);
    }

    /**
     * Valida que un turno se cierra una sola vez: cerrado el único turno, no queda nada que cerrar.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – US-POS-04 / RF-POS-002
     */
    public function test_turno_cerrado_no_se_puede_cerrar_otra_vez(): void
    {
        $this->abrirCaja('2026-09-21');

        $this->postJson('/api/cierres-caja', ['saldo_final' => 100.00])->assertStatus(201);

        $this->postJson('/api/cierres-caja', ['saldo_final' => 100.00])
            ->assertStatus(422)
            ->assertJsonFragment([
                'caja' => ['No hay un turno de caja abierto para cerrar.'],
            ]);

        $this->assertDatabaseCount('cierres_caja', 1);
    }

    /**
     * Valida que dos turnos del mismo día se cierran por separado: cada cierre suma solo
     * sus ventas y retiros, y el faltante de la mañana no pasa a la cajera de la tarde.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – US-POS-04 / RF-POS-002
     */
    public function test_dos_turnos_del_dia_se_cierran_por_separado(): void
    {
        $fecha = '2026-09-21';
        $cajeraTarde = User::factory()->create();
        $cajeraTarde->assignRole('cajero');

        $this->abrirCaja($fecha, 50.00);
        $this->crearDatosDia($fecha, [[30.00, 'efectivo']], [10.00], '10:00:00');

        // Mañana: esperado 50 + 30 − 10 = 70; contado 68 → faltante de 2 solo para ella
        $this->postJson('/api/cierres-caja', ['saldo_final' => 68.00])
            ->assertStatus(201)
            ->assertJsonPath('data.total_ventas_efectivo', '30.00')
            ->assertJsonPath('data.diferencia', '-2.00');

        Sanctum::actingAs($cajeraTarde);
        $this->abrirCaja($fecha, 68.00, $cajeraTarde);
        $this->crearDatosDia($fecha, [[12.00, 'efectivo'], [8.00, 'tarjeta']], [], '14:00:00');

        // Tarde: esperado 68 + 12 = 80; contado 80 → cuadra, no hereda el faltante
        $this->postJson('/api/cierres-caja', ['saldo_final' => 80.00, 'es_cierre_dia' => true])
            ->assertStatus(201)
            ->assertJsonPath('message', 'Caja del día cerrada correctamente.')
            ->assertJsonPath('data.es_cierre_dia', true)
            ->assertJsonPath('data.saldo_inicial', '68.00')
            ->assertJsonPath('data.total_ventas_efectivo', '12.00')
            ->assertJsonPath('data.total_ventas_tarjeta', '8.00')
            ->assertJsonPath('data.total_retiros', '0.00')
            ->assertJsonPath('data.diferencia', '0.00')
            ->assertJsonPath('data.usuario.id', $cajeraTarde->id);

        $this->getJson('/api/cierres-caja/'.$fecha)
            ->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.diferencia', '-2.00')
            ->assertJsonPath('data.1.diferencia', '0.00')
            ->assertJsonPath('data.1.apertura.usuario.name', $cajeraTarde->name);
    }

    /**
     * Valida que una cajera no puede cerrar el turno que abrió otra.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – US-POS-04 / RF-POS-002
     */
    public function test_cajera_no_puede_cerrar_turno_de_otra(): void
    {
        $this->abrirCaja('2026-09-21');

        $otraCajera = User::factory()->create();
        $otraCajera->assignRole('cajero');
        Sanctum::actingAs($otraCajera);

        $this->postJson('/api/cierres-caja', ['saldo_final' => 100.00])
            ->assertStatus(403)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'Solo la cajera que abrió el turno o un administrador puede cerrarlo.');

        $this->assertDatabaseCount('cierres_caja', 0);
    }

    /**
     * Valida que cuando hay más efectivo del esperado se refleja como diferencia positiva (sobrante).
     *
     * @autor  Jeferson De La Cruz
     *
     * @fecha  2026-09-22
     *
     * @módulo POS – RF-POS-002 / CC-41
     */
    public function test_cierre_calcula_diferencia_sobrante(): void
    {
        $fecha = '2026-09-21';

        // Ventas en efectivo: $50
        $this->abrirCaja($fecha, 100.00);
        $this->crearDatosDia($fecha, [[50.00, 'efectivo']]);

        // Esperado en caja: 100 + 50 = 150; contado: 160 (hay $10 de más)
        // Venta del día = (0 + 160) − 100 = 60
        // Diferencia = 60 − 50 = +10 (positivo = sobrante)
        $payload = [
            'saldo_final' => 160.00,
        ];

        $response = $this->postJson('/api/cierres-caja', $payload);

        $response->assertStatus(201)
            ->assertJson([
                'data' => [
                    'venta_del_dia' => '60.00',
                    'diferencia' => '10.00',
                ],
            ]);
    }

    /**
     * Valida que cuando falta efectivo se refleja como diferencia negativa (faltante).
     *
     * @autor  Jeferson De La Cruz
     *
     * @fecha  2026-09-22
     *
     * @módulo POS – RF-POS-002 / CC-41
     */
    public function test_cierre_calcula_diferencia_faltante(): void
    {
        $fecha = '2026-09-21';

        // Ventas en efectivo: $50
        $this->abrirCaja($fecha, 100.00);
        $this->crearDatosDia($fecha, [[50.00, 'efectivo']]);

        // Esperado en caja: 100 + 50 = 150; contado: 140 (faltan $10)
        // Venta del día = (0 + 140) − 100 = 40
        // Diferencia = 40 − 50 = −10 (negativo = faltante)
        $payload = [
            'saldo_final' => 140.00,
        ];

        $response = $this->postJson('/api/cierres-caja', $payload);

        $response->assertStatus(201)
            ->assertJson([
                'data' => [
                    'venta_del_dia' => '40.00',
                    'diferencia' => '-10.00',
                ],
            ]);
    }

    /**
     * Valida que el cierre de caja genera un registro de auditoría.
     *
     * @autor  Jeferson De La Cruz
     *
     * @fecha  2026-09-22
     *
     * @módulo POS – RF-POS-002 / CC-41
     */
    public function test_cierre_registra_auditoria(): void
    {
        $fecha = '2026-09-21';
        $this->abrirCaja($fecha);

        $payload = [
            'saldo_final' => 100.00,
        ];

        $response = $this->postJson('/api/cierres-caja', $payload);
        $response->assertStatus(201);

        $this->assertDatabaseHas('auditorias', [
            'accion' => 'cierre_caja',
            'entidad_type' => 'App\\Models\\CierreCaja',
        ]);
    }

    /**
     * Valida la consulta de un cierre existente por fecha.
     *
     * @autor  Jeferson De La Cruz
     *
     * @fecha  2026-09-22
     *
     * @módulo POS – RF-POS-002 / CC-41
     */
    public function test_consultar_cierre_por_fecha(): void
    {
        $fecha = '2026-09-21';

        CierreCaja::create([
            'usuario_id' => $this->cajero->id,
            'fecha' => $fecha,
            'saldo_inicial' => 200.00,
            'total_ventas_efectivo' => 80.00,
            'total_ventas_transferencia' => 30.00,
            'total_retiros' => 50.00,
            'saldo_final' => 230.00,
            'venta_del_dia' => 80.00,
            'diferencia' => 0.00,
        ]);

        $response = $this->getJson('/api/cierres-caja/'.$fecha);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'ok',
                'message' => 'Cierres del día obtenidos.',
                'data' => [[
                    'fecha' => $fecha,
                    'saldo_inicial' => '200.00',
                    'total_ventas_efectivo' => '80.00',
                    'total_ventas_transferencia' => '30.00',
                    'total_retiros' => '50.00',
                    'saldo_final' => '230.00',
                    'venta_del_dia' => '80.00',
                    'diferencia' => '0.00',
                ]],
            ])
            ->assertJsonStructure([
                'data' => [[
                    'id',
                    'fecha',
                    'saldo_inicial',
                    'total_ventas_efectivo',
                    'total_ventas_transferencia',
                    'total_retiros',
                    'saldo_final',
                    'venta_del_dia',
                    'diferencia',
                    'observaciones',
                    'usuario' => ['id', 'name'],
                ]],
            ]);
    }

    /**
     * Valida que el historial de cierres devuelve una respuesta paginada.
     *
     * @autor  Jeferson De La Cruz
     *
     * @fecha  2026-09-22
     *
     * @módulo POS – RF-POS-002 / CC-41
     */
    public function test_historial_cierres_paginado(): void
    {
        $baseData = [
            'usuario_id' => $this->cajero->id,
            'saldo_inicial' => 100.00,
            'total_ventas_efectivo' => 0.00,
            'total_ventas_transferencia' => 0.00,
            'total_retiros' => 0.00,
            'saldo_final' => 100.00,
            'venta_del_dia' => 0.00,
            'diferencia' => 0.00,
        ];

        CierreCaja::create(array_merge($baseData, ['fecha' => '2026-09-19']));
        CierreCaja::create(array_merge($baseData, ['fecha' => '2026-09-20']));
        CierreCaja::create(array_merge($baseData, ['fecha' => '2026-09-21']));

        $response = $this->getJson('/api/cierres-caja?por_pagina=2');

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'ok',
                'message' => 'Historial de cierres obtenido.',
            ])
            ->assertJsonStructure([
                'data' => [
                    'current_page',
                    'data',
                    'last_page',
                    'per_page',
                    'total',
                ],
            ])
            ->assertJsonPath('data.per_page', 2)
            ->assertJsonPath('data.total', 3);
    }

    /**
     * Valida que sin sesión no se puede cerrar ni consultar la caja.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-10-19
     *
     * @módulo POS – US-POS-04 / RF-POS-002 (CC-43)
     *
     * @return void
     */
    public function test_cierre_requiere_sesion(): void
    {
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/cierres-caja', [
            'saldo_final' => 100.00,
        ])->assertStatus(401)->assertJsonPath('status', 'error');

        $this->getJson('/api/cierres-caja')->assertStatus(401);
        $this->getJson('/api/cierres-caja/2026-09-21')->assertStatus(401);

        $this->assertDatabaseCount('cierres_caja', 0);
    }

    /**
     * Roles que según la matriz RBAC no pueden cerrar la caja (CLAUDE.md §9).
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-10-19
     *
     * @módulo POS – US-POS-04 / RF-POS-002 (CC-43)
     *
     * @return array<string, array{string}>
     */
    public static function rolesSinAccesoACaja(): array
    {
        return [
            'mesero' => ['mesero'],
            'cocinero' => ['cocinero'],
            'contadora' => ['contadora'],
        ];
    }

    /**
     * Valida que mesero, cocinero y contadora no pueden cerrar ni consultar cierres.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-10-19
     *
     * @módulo POS – US-POS-04 / RF-POS-002 (CC-43)
     *
     * @param  string  $rol  Rol sin acceso a la caja.
     * @return void
     */
    #[DataProvider('rolesSinAccesoACaja')]
    public function test_rol_sin_acceso_no_puede_cerrar_caja(string $rol): void
    {
        $usuario = User::factory()->create();
        $usuario->assignRole($rol);
        Sanctum::actingAs($usuario);

        $this->postJson('/api/cierres-caja', [
            'saldo_final' => 100.00,
        ])->assertStatus(403)->assertJsonPath('status', 'error');

        $this->getJson('/api/cierres-caja')->assertStatus(403);

        $this->assertDatabaseCount('cierres_caja', 0);
    }

    /**
     * Valida que el administrador puede cerrar el turno que abrió una cajera, por ejemplo
     * si ella se fue sin cerrarlo.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – US-POS-04 / RF-POS-002
     *
     * @return void
     */
    public function test_administrador_puede_cerrar_turno_de_una_cajera(): void
    {
        $this->abrirCaja('2026-09-21');
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        Sanctum::actingAs($admin);

        $this->postJson('/api/cierres-caja', [
            'saldo_final' => 100.00,
        ])->assertStatus(201)
            ->assertJsonPath('data.usuario.id', $admin->id);
    }

    /**
     * Valida que el cierre y su auditoría quedan a nombre del usuario autenticado.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-10-19
     *
     * @módulo POS – US-POS-04 / RF-POS-002 (CC-43)
     *
     * @return void
     */
    public function test_cierre_queda_a_nombre_del_usuario_autenticado(): void
    {
        User::factory()->create();
        $this->abrirCaja('2026-09-21');

        $response = $this->postJson('/api/cierres-caja', [
            'saldo_final' => 100.00,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.usuario.id', $this->cajero->id)
            ->assertJsonPath('data.usuario.name', $this->cajero->name)
            ->assertJsonMissingPath('data.usuario.roles')
            ->assertJsonMissingPath('data.usuario.permisos');

        $this->assertDatabaseHas('auditorias', [
            'usuario_id' => $this->cajero->id,
            'accion' => 'cierre_caja',
            'entidad_id' => $response->json('data.id'),
        ]);
    }

    /**
     * Valida que el cuadre solo considera ventas y retiros ligados al turno, sin importar
     * la hora: los de otro día quedan fuera y los del primer y último segundo del día dentro.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – US-POS-04 / RF-POS-002
     *
     * @return void
     */
    public function test_cierre_solo_considera_movimientos_del_turno(): void
    {
        $turnoAyer = AperturaCaja::create([
            'usuario_id' => $this->cajero->id,
            'fecha' => '2026-09-20',
            'saldo_inicial' => 0,
            'denominaciones' => [],
        ]);
        CierreCaja::create([
            'usuario_id' => $this->cajero->id,
            'apertura_caja_id' => $turnoAyer->id,
            'fecha' => '2026-09-20',
            'es_cierre_dia' => true,
            'saldo_inicial' => 0,
            'saldo_final' => 0,
            'venta_del_dia' => 0,
        ]);
        $this->crearDatosDia('2026-09-20', [[99.00, 'efectivo']], [40.00], '23:59:59', $turnoAyer);

        $this->abrirCaja('2026-09-21', 100.00);
        $this->crearDatosDia('2026-09-21', [[10.00, 'efectivo']], [5.00], '00:00:00');
        $this->crearDatosDia('2026-09-21', [[15.00, 'efectivo']], [5.00], '23:59:59');

        // Venta del día = (10 + 115) − 100 = 25; diferencia = 25 − 25 = 0
        $this->postJson('/api/cierres-caja', [
            'saldo_final' => 115.00,
        ])->assertStatus(201)
            ->assertJsonPath('data.total_ventas_efectivo', '25.00')
            ->assertJsonPath('data.total_retiros', '10.00')
            ->assertJsonPath('data.venta_del_dia', '25.00')
            ->assertJsonPath('data.diferencia', '0.00');
    }

    /**
     * Valida que el cierre registra lo vendido por cada método de pago y que solo
     * el efectivo entra al cuadre de caja.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-10-19
     *
     * @módulo POS – US-POS-04 / RF-POS-002 (CC-43)
     *
     * @return void
     */
    public function test_cierre_registra_ventas_por_metodo_de_pago(): void
    {
        $fecha = '2026-09-21';

        $this->abrirCaja($fecha, 100.00);
        $this->crearDatosDia($fecha, [
            [50.00, 'efectivo'],
            [30.00, 'tarjeta'],
            [12.50, 'tarjeta'],
            [20.00, 'transferencia'],
        ]);

        // Solo los $50 en efectivo entran a la gaveta: esperado 150, contado 150
        $this->postJson('/api/cierres-caja', [
            'saldo_final' => 150.00,
        ])->assertStatus(201)
            ->assertJsonPath('data.total_ventas_efectivo', '50.00')
            ->assertJsonPath('data.total_ventas_tarjeta', '42.50')
            ->assertJsonPath('data.total_ventas_transferencia', '20.00')
            ->assertJsonPath('data.venta_del_dia', '50.00')
            ->assertJsonPath('data.diferencia', '0.00');

        $this->assertDatabaseHas('cierres_caja', [
            'fecha' => $fecha,
            'total_ventas_tarjeta' => 42.50,
        ]);
    }

    /**
     * Valida que montos con centavos se suman sin errores de punto flotante.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-10-19
     *
     * @módulo POS – US-POS-04 / RF-POS-002 (CC-43)
     *
     * @return void
     */
    public function test_cierre_suma_centavos_con_precision_de_dos_decimales(): void
    {
        $fecha = '2026-09-21';

        $this->abrirCaja($fecha, 100.00);
        $this->crearDatosDia($fecha, [
            [10.10, 'efectivo'],
            [20.20, 'efectivo'],
            [0.70, 'efectivo'],
        ], [0.10, 0.20]);

        // Venta del día = (0.30 + 130.70) − 100.00 = 31.00
        $this->postJson('/api/cierres-caja', [
            'saldo_final' => 130.70,
        ])->assertStatus(201)
            ->assertJsonPath('data.total_ventas_efectivo', '31.00')
            ->assertJsonPath('data.total_retiros', '0.30')
            ->assertJsonPath('data.venta_del_dia', '31.00')
            ->assertJsonPath('data.diferencia', '0.00');
    }

    /**
     * Valida que el cierre rechaza datos faltantes, negativos o no numéricos.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-10-19
     *
     * @módulo POS – US-POS-04 / RF-POS-002 (CC-43)
     *
     * @return void
     */
    public function test_cierre_rechaza_datos_invalidos(): void
    {
        $this->postJson('/api/cierres-caja', [])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonValidationErrors(['saldo_final']);

        $this->postJson('/api/cierres-caja', [
            'saldo_final' => 'cien',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['saldo_final']);

        $this->postJson('/api/cierres-caja', [
            'saldo_final' => -1,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['saldo_final']);

        $this->postJson('/api/cierres-caja', [
            'saldo_final' => 100.00,
            'observaciones' => str_repeat('a', 501),
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['observaciones']);

        $this->postJson('/api/cierres-caja', [
            'saldo_final' => 100.00,
            'es_cierre_dia' => 'tal vez',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['es_cierre_dia']);

        $this->assertDatabaseCount('cierres_caja', 0);
    }

    /**
     * Valida que la bitácora de cierre no expone forma de modificarla ni eliminarla.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-10-19
     *
     * @módulo POS – US-POS-04 / RF-POS-002 (CC-43)
     *
     * @return void
     */
    public function test_bitacora_de_cierre_es_inalterable(): void
    {
        $fecha = '2026-09-21';
        $this->abrirCaja($fecha);

        $this->postJson('/api/cierres-caja', [
            'saldo_final' => 100.00,
        ])->assertStatus(201);

        $cambios = ['saldo_final' => 999.00];

        $this->putJson('/api/cierres-caja/'.$fecha, $cambios)->assertStatus(405);
        $this->patchJson('/api/cierres-caja/'.$fecha, $cambios)->assertStatus(405);
        $this->deleteJson('/api/cierres-caja/'.$fecha)->assertStatus(405);

        $this->assertDatabaseHas('cierres_caja', [
            'fecha' => $fecha,
            'saldo_final' => 100.00,
        ]);
    }

    /**
     * Valida que consultar una fecha sin cierres responde una lista vacía con el contrato de la API.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – US-POS-04 / RF-POS-002
     *
     * @return void
     */
    public function test_consultar_fecha_sin_cierre_devuelve_lista_vacia(): void
    {
        $this->getJson('/api/cierres-caja/2026-09-21')
            ->assertStatus(200)
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('data', []);
    }

    /**
     * Valida que de noche el cierre queda con la fecha del turno en hora de El Salvador
     * y no con la de UTC: a las 7:30 p. m. del 19 ya es 20 en UTC.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-10-19
     *
     * @módulo POS – US-POS-04 / RF-POS-002 (CC-43)
     *
     * @return void
     */
    public function test_cierre_nocturno_usa_la_fecha_local(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-19 19:30:00', 'America/El_Salvador'));

        $this->abrirCaja(today()->toDateString(), 100.00);
        $this->crearDatosDia('2026-10-19', [[12.00, 'efectivo']], [], '19:00:00');

        $this->postJson('/api/cierres-caja', [
            'saldo_final' => 112.00,
        ])->assertStatus(201)
            ->assertJsonPath('data.fecha', '2026-10-19')
            ->assertJsonPath('data.total_ventas_efectivo', '12.00')
            ->assertJsonPath('data.diferencia', '0.00');

        Carbon::setTestNow();
    }

    /**
     * Valida que el saldo inicial del cierre es el de la apertura, aunque se envíe otro.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-10-19
     *
     * @módulo POS – US-POS-04 / RF-POS-002 (CC-43)
     *
     * @return void
     */
    public function test_cierre_toma_el_saldo_inicial_de_la_apertura(): void
    {
        $fecha = '2026-09-21';

        $this->abrirCaja($fecha, 80.00);
        $this->crearDatosDia($fecha, [[20.00, 'efectivo']]);

        // Un saldo inicial enviado desde el cliente se ignora: no puede maquillar el cuadre
        $this->postJson('/api/cierres-caja', [
            'saldo_inicial' => 999.00,
            'saldo_final' => 100.00,
        ])->assertStatus(201)
            ->assertJsonPath('data.saldo_inicial', '80.00')
            ->assertJsonPath('data.venta_del_dia', '20.00')
            ->assertJsonPath('data.diferencia', '0.00');
    }

    /**
     * Valida que no se puede cerrar si no hay un turno abierto.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – US-POS-04 / RF-POS-002
     *
     * @return void
     */
    public function test_cierre_sin_apertura_es_rechazado(): void
    {
        $this->postJson('/api/cierres-caja', [
            'saldo_final' => 100.00,
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonFragment([
                'caja' => ['No hay un turno de caja abierto para cerrar.'],
            ]);

        $this->assertDatabaseCount('cierres_caja', 0);
    }
}
