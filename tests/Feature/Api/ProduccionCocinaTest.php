<?php

namespace Tests\Feature\Api;

use App\Models\Comanda;
use App\Models\ExistenciaAreaOperativa;
use App\Models\Insumo;
use App\Models\Platillo;
use App\Models\ProduccionCocina;
use App\Models\Receta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Pruebas de la producción por lote: cocina registra las porciones preparadas y se descuenta
 * la receta del inventario operativo de Cocina; si falta algo, el lote se rechaza completo.
 *
 * @autor  manuelmv15
 *
 * @fecha  2026-12-25
 *
 * @módulo Inventario – RF-INV-003
 */
class ProduccionCocinaTest extends TestCase
{
    use RefreshDatabase;

    protected User $cocinero;

    protected Platillo $pollo;

    protected Insumo $insumoPollo;

    protected Insumo $aceite;

    /**
     * Prepara un cocinero, el platillo Pollo Asado con receta (200 g de pollo y 10 ml de aceite
     * por porción) y el inventario de Cocina: 5 kg de pollo y 1 lt de aceite.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['cocinero', 'mesero', 'cajero'] as $rol) {
            Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']);
        }

        $this->cocinero = User::factory()->create();
        $this->cocinero->assignRole('cocinero');
        Sanctum::actingAs($this->cocinero);

        $this->insumoPollo = Insumo::create([
            'nombre' => 'Pollo en piezas', 'unidad_medida' => 'kg', 'stock_actual' => 20, 'stock_minimo' => 1,
        ]);
        $this->aceite = Insumo::create([
            'nombre' => 'Aceite vegetal', 'unidad_medida' => 'lt', 'stock_actual' => 10, 'stock_minimo' => 1,
        ]);
        $this->pollo = Platillo::create(['nombre' => 'Pollo Asado', 'precio_unitario' => 2.50]);

        Receta::create([
            'platillo_id' => $this->pollo->id, 'insumo_id' => $this->insumoPollo->id,
            'cantidad_por_porcion' => 200, 'unidad_consumo' => 'g',
        ]);
        Receta::create([
            'platillo_id' => $this->pollo->id, 'insumo_id' => $this->aceite->id,
            'cantidad_por_porcion' => 10, 'unidad_consumo' => 'ml',
        ]);

        $this->existenciaCocina($this->insumoPollo, 5);
        $this->existenciaCocina($this->aceite, 1);
    }

    /**
     * Crea o fija la existencia de un insumo en el inventario de Cocina.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @param  Insumo  $insumo  Insumo.
     * @param  float  $cantidad  Existencia en unidad de bodega.
     * @return ExistenciaAreaOperativa
     */
    private function existenciaCocina(Insumo $insumo, float $cantidad): ExistenciaAreaOperativa
    {
        return ExistenciaAreaOperativa::updateOrCreate(
            ['area' => ExistenciaAreaOperativa::AREA_COCINA, 'insumo_id' => $insumo->id],
            ['stock_actual' => $cantidad],
        );
    }

    /**
     * Devuelve la existencia actual de un insumo en Cocina.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @param  Insumo  $insumo  Insumo.
     * @return string Existencia con 6 decimales.
     */
    private function enCocina(Insumo $insumo): string
    {
        return ExistenciaAreaOperativa::where('area', 'cocina')->where('insumo_id', $insumo->id)->value('stock_actual');
    }

    /**
     * Valida que el lote descuenta la receta convertida a unidad de bodega solo de Cocina.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @return void
     */
    public function test_lote_descuenta_receta_convertida_del_inventario_de_cocina(): void
    {
        $response = $this->postJson('/api/producciones-cocina', ['platillo_id' => $this->pollo->id, 'porciones' => 20]);

        $response->assertCreated()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('message', 'Lote registrado: 20 porciones de Pollo Asado.')
            ->assertJsonPath('data.porciones', 20)
            ->assertJsonPath('data.fecha', today()->toDateString())
            ->assertJsonCount(2, 'data.consumos');

        // 20 × 200 g = 4 kg de pollo; 20 × 10 ml = 0.2 lt de aceite
        $this->assertSame('1.000000', $this->enCocina($this->insumoPollo));
        $this->assertSame('0.800000', $this->enCocina($this->aceite));

        // La bodega central no se toca: ya entregó el insumo a Cocina por requisición
        $this->assertSame('20.000000', $this->insumoPollo->fresh()->stock_actual);
        $this->assertDatabaseCount('movimientos_inventario', 0);
    }

    /**
     * Valida que se pueden registrar varios lotes del mismo platillo en el día.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @return void
     */
    public function test_varios_lotes_del_mismo_platillo_en_el_dia(): void
    {
        $this->postJson('/api/producciones-cocina', ['platillo_id' => $this->pollo->id, 'porciones' => 10])
            ->assertCreated();
        $this->postJson('/api/producciones-cocina', ['platillo_id' => $this->pollo->id, 'porciones' => 5])
            ->assertCreated();

        $this->assertSame(15, (int) ProduccionCocina::where('platillo_id', $this->pollo->id)->sum('porciones'));
        $this->assertSame('2.000000', $this->enCocina($this->insumoPollo));

        $this->getJson('/api/producciones-cocina')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.porciones', 5)
            ->assertJsonPath('data.0.platillo.nombre', 'Pollo Asado');
    }

    /**
     * Valida que si un insumo no alcanza se rechaza el lote completo, sin descontar nada,
     * y el mensaje dice qué falta y cuánto.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @return void
     */
    public function test_rechaza_lote_si_cocina_no_tiene_suficiente(): void
    {
        $response = $this->postJson('/api/producciones-cocina', ['platillo_id' => $this->pollo->id, 'porciones' => 30]);

        $response->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath(
                'errors.porciones.0',
                'Falta Pollo en piezas: el lote necesita 6 kg y Cocina tiene 5 kg. Pide una requisición.'
            );

        $this->assertSame('5.000000', $this->enCocina($this->insumoPollo));
        $this->assertSame('1.000000', $this->enCocina($this->aceite));
        $this->assertDatabaseCount('producciones_cocina', 0);
    }

    /**
     * Valida que un insumo que Cocina nunca recibió cuenta como existencia cero y lista
     * todos los faltantes a la vez.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @return void
     */
    public function test_insumo_sin_existencia_en_cocina_cuenta_como_cero(): void
    {
        ExistenciaAreaOperativa::where('insumo_id', $this->aceite->id)->delete();
        $this->existenciaCocina($this->insumoPollo, 0.5);

        $response = $this->postJson('/api/producciones-cocina', ['platillo_id' => $this->pollo->id, 'porciones' => 5]);

        $response->assertStatus(422)->assertJsonCount(2, 'errors.porciones');
        $this->assertStringContainsString('Cocina tiene 0 lt', $response->json('errors.porciones.1'));
    }

    /**
     * Valida que el descuento conserva la precisión de 6 decimales de las existencias.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @return void
     */
    public function test_descuento_con_seis_decimales(): void
    {
        Receta::where('insumo_id', $this->aceite->id)->update(['cantidad_por_porcion' => 10.333]);

        $this->postJson('/api/producciones-cocina', ['platillo_id' => $this->pollo->id, 'porciones' => 3])
            ->assertCreated();

        // Aceite: 3 × 10.333 ml = 30.999 ml = 0.030999 lt
        $this->assertSame('0.969001', $this->enCocina($this->aceite));
    }

    /**
     * Valida que un platillo sin receta no se puede producir.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @return void
     */
    public function test_rechaza_platillo_sin_receta(): void
    {
        $soda = Platillo::create(['nombre' => 'Soda Lata', 'precio_unitario' => 0.75]);

        $this->postJson('/api/producciones-cocina', ['platillo_id' => $soda->id, 'porciones' => 10])
            ->assertStatus(422)
            ->assertJsonPath('errors.platillo_id.0', 'Soda Lata no tiene receta. Regístrala en Inventario antes de producir.');
    }

    /**
     * Valida las reglas de entrada y el filtro de fecha.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @return void
     */
    public function test_valida_entrada_y_fecha(): void
    {
        $this->postJson('/api/producciones-cocina', ['platillo_id' => $this->pollo->id, 'porciones' => 0])
            ->assertStatus(422)->assertJsonValidationErrors(['porciones']);
        $this->postJson('/api/producciones-cocina', ['platillo_id' => 99999, 'porciones' => 1])
            ->assertStatus(422)->assertJsonValidationErrors(['platillo_id']);
        $this->getJson('/api/producciones-cocina?fecha='.today()->addDay()->toDateString())
            ->assertStatus(422)->assertJsonValidationErrors(['fecha']);
    }

    /**
     * Valida que mesero y cajero no registran producción (CLAUDE.md §9).
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003 / RF-ADM-008
     *
     * @return void
     */
    public function test_solo_cocina_y_administracion_registran_produccion(): void
    {
        foreach (['mesero', 'cajero'] as $rol) {
            $usuario = User::factory()->create();
            $usuario->assignRole($rol);
            Sanctum::actingAs($usuario);

            $this->postJson('/api/producciones-cocina', ['platillo_id' => $this->pollo->id, 'porciones' => 1])
                ->assertForbidden();
            $this->getJson('/api/producciones-cocina')->assertForbidden();
        }
    }

    /**
     * Crea una comanda con un detalle del platillo indicado.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @param  Platillo  $platillo  Platillo vendido.
     * @param  int  $cantidad  Porciones vendidas.
     * @param  string  $estado  Estado de la comanda.
     * @return Comanda
     */
    private function venta(Platillo $platillo, int $cantidad, string $estado = 'pagada'): Comanda
    {
        $comanda = Comanda::create([
            'usuario_id' => $this->cocinero->id,
            'canal' => 'para_llevar',
            'estado' => $estado,
            'subtotal' => $cantidad * (float) $platillo->precio_unitario,
        ]);
        $comanda->detalles()->create([
            'platillo_id' => $platillo->id,
            'cantidad' => $cantidad,
            'precio_unitario' => $platillo->precio_unitario,
        ]);

        return $comanda;
    }

    /**
     * Valida el resumen del día: producidas por lotes, vendidas de comandas no canceladas
     * de hoy (cobradas o abiertas), merma y lo que queda sin cuadrar.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @return void
     */
    public function test_resumen_cruza_producidas_vendidas_y_merma(): void
    {
        $this->postJson('/api/producciones-cocina', ['platillo_id' => $this->pollo->id, 'porciones' => 10]);
        $this->postJson('/api/producciones-cocina', ['platillo_id' => $this->pollo->id, 'porciones' => 5]);

        $this->venta($this->pollo, 6);
        $this->venta($this->pollo, 3, 'pendiente');
        $this->venta($this->pollo, 4, 'cancelada');
        $ayer = $this->venta($this->pollo, 50);
        $ayer->forceFill(['created_at' => now()->subDay()])->save();

        // Platillo vendido sin lote registrado: aparece con sin_cuadrar negativo
        $sopa = Platillo::create(['nombre' => 'Sopa de res', 'precio_unitario' => 2.00]);
        $this->venta($sopa, 2);

        $this->putJson('/api/mermas-cocina', ['platillo_id' => $this->pollo->id, 'porciones' => 4])->assertOk();

        $response = $this->getJson('/api/producciones-cocina/resumen')->assertOk()->assertJsonCount(2, 'data');

        $pollo = collect($response->json('data'))->firstWhere('platillo_id', $this->pollo->id);
        $this->assertSame(
            ['producidas' => 15, 'vendidas' => 9, 'merma' => 4, 'sin_cuadrar' => 2],
            array_intersect_key($pollo, array_flip(['producidas', 'vendidas', 'merma', 'sin_cuadrar']))
        );

        $sopaResumen = collect($response->json('data'))->firstWhere('platillo_id', $sopa->id);
        $this->assertSame(-2, $sopaResumen['sin_cuadrar']);
    }

    /**
     * Valida que la merma es una por platillo y día: guardarla otra vez la corrige.
     * No devuelve nada al inventario de Cocina.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @return void
     */
    public function test_merma_se_corrige_y_no_vuelve_al_inventario(): void
    {
        $this->putJson('/api/mermas-cocina', ['platillo_id' => $this->pollo->id, 'porciones' => 5])
            ->assertOk()
            ->assertJsonPath('message', 'Merma de Pollo Asado: 5 porciones.');
        $this->putJson('/api/mermas-cocina', ['platillo_id' => $this->pollo->id, 'porciones' => 3])
            ->assertOk()
            ->assertJsonPath('data.porciones', 3);

        $this->assertDatabaseCount('mermas_cocina', 1);
        $this->assertSame('5.000000', $this->enCocina($this->insumoPollo));

        $this->putJson('/api/mermas-cocina', ['platillo_id' => $this->pollo->id, 'porciones' => -1])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['porciones']);
    }

    /**
     * Valida que cocina ve su inventario operativo, sin los de otras áreas.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003 / RF-INV-004
     *
     * @return void
     */
    public function test_cocina_ve_su_inventario_operativo(): void
    {
        ExistenciaAreaOperativa::create(['area' => 'servicio', 'insumo_id' => $this->aceite->id, 'stock_actual' => 9]);

        $this->getJson('/api/existencias-cocina')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.nombre', 'Aceite vegetal')
            ->assertJsonPath('data.0.stock_actual', '1.000000')
            ->assertJsonPath('data.1.unidad_medida', 'kg');
    }

    /**
     * Valida que resumen, merma e inventario de Cocina son de cocina y administración.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003 / RF-ADM-008
     *
     * @return void
     */
    public function test_resumen_merma_y_existencias_protegidos_por_rol(): void
    {
        $mesero = User::factory()->create();
        $mesero->assignRole('mesero');
        Sanctum::actingAs($mesero);

        $this->getJson('/api/producciones-cocina/resumen')->assertForbidden();
        $this->putJson('/api/mermas-cocina', ['platillo_id' => $this->pollo->id, 'porciones' => 1])
            ->assertForbidden();
        $this->getJson('/api/existencias-cocina')->assertForbidden();
    }
}
