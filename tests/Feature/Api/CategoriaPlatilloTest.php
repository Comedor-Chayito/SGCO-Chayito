<?php

namespace Tests\Feature\Api;

use App\Models\CategoriaPlatillo;
use App\Models\Platillo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Pruebas del catálogo de categorías de platillo y de la categoría en el alta y edición
 * de platillos. La sección de la categoría decide dónde aparece el platillo en el POS.
 *
 * @autor  manuelmv15
 *
 * @fecha  2026-12-25
 *
 * @módulo Administración – US-ADM-03
 */
class CategoriaPlatilloTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Autentica a un administrador; las cinco categorías iniciales las crea la migración.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['administrador', 'socio', 'mesero', 'cocinero'] as $rol) {
            Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']);
        }

        Sanctum::actingAs($this->usuarioConRol('administrador'));
    }

    /**
     * Crea un usuario con el rol indicado.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @param  string  $rol  Nombre del rol.
     * @return User
     */
    private function usuarioConRol(string $rol): User
    {
        $usuario = User::factory()->create();
        $usuario->assignRole($rol);

        return $usuario;
    }

    /**
     * Devuelve el id de una categoría por nombre.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @param  string  $nombre  Nombre de la categoría.
     * @return int
     */
    private function idCategoria(string $nombre): int
    {
        return CategoriaPlatillo::where('nombre', $nombre)->value('id');
    }

    /**
     * Valida que el catálogo trae las cinco categorías iniciales en orden y con su conteo.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @return void
     */
    public function test_lista_categorias_iniciales_en_orden_con_conteo(): void
    {
        Platillo::create([
            'nombre' => 'Refresco Natural',
            'precio_unitario' => 0.50,
            'categoria_platillo_id' => $this->idCategoria('Bebida'),
        ]);

        $response = $this->getJson('/api/categorias-platillo');

        $response->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonCount(5, 'data');

        $this->assertSame(
            ['Proteína', 'Base', 'Guarnición', 'A la carta', 'Bebida'],
            array_column($response->json('data'), 'nombre')
        );
        $this->assertSame(
            ['bandeja', 'bandeja', 'bandeja', 'carta', 'bebida'],
            array_column($response->json('data'), 'seccion')
        );
        $this->assertSame(1, $response->json('data.4.platillos_count'));
    }

    /**
     * Valida que una categoría nueva queda activa y, sin orden, al final de la lista.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @return void
     */
    public function test_crea_categoria_al_final_y_activa(): void
    {
        $this->postJson('/api/categorias-platillo', ['nombre' => '  Postre ', 'seccion' => 'carta'])
            ->assertCreated()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('data.nombre', 'Postre')
            ->assertJsonPath('data.seccion', 'carta')
            ->assertJsonPath('data.orden', 6)
            ->assertJsonPath('data.activa', true);
    }

    /**
     * Valida nombre único y sección permitida.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @return void
     */
    public function test_rechaza_nombre_repetido_o_seccion_invalida(): void
    {
        $this->postJson('/api/categorias-platillo', ['nombre' => 'Bebida', 'seccion' => 'bebida'])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonValidationErrors(['nombre']);

        $this->postJson('/api/categorias-platillo', ['nombre' => 'Postre', 'seccion' => 'cocina'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['seccion']);
    }

    /**
     * Valida que se edita sección y orden conservando el propio nombre.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @return void
     */
    public function test_edita_seccion_y_orden_con_el_mismo_nombre(): void
    {
        $id = $this->idCategoria('A la carta');

        $this->putJson("/api/categorias-platillo/{$id}", [
            'nombre' => 'A la carta',
            'seccion' => 'bandeja',
            'orden' => 10,
        ])
            ->assertOk()
            ->assertJsonPath('data.seccion', 'bandeja')
            ->assertJsonPath('data.orden', 10);
    }

    /**
     * Valida que desactivar y reactivar alterna el estado sin borrar la categoría.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @return void
     */
    public function test_desactiva_y_reactiva_categoria(): void
    {
        $id = $this->idCategoria('Guarnición');

        $this->patchJson("/api/categorias-platillo/{$id}/toggle-activo")
            ->assertOk()
            ->assertJsonPath('message', 'Categoría de platillo desactivada correctamente.')
            ->assertJsonPath('data.activa', false);

        $this->patchJson("/api/categorias-platillo/{$id}/toggle-activo")
            ->assertOk()
            ->assertJsonPath('data.activa', true);

        $this->assertDatabaseCount('categorias_platillo', 5);
    }

    /**
     * Valida que solo administración y socios gestionan el catálogo (CLAUDE.md §9).
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03 / RF-ADM-008
     *
     * @return void
     */
    public function test_solo_administracion_y_socios_gestionan_categorias(): void
    {
        foreach (['mesero', 'cocinero'] as $rol) {
            Sanctum::actingAs($this->usuarioConRol($rol));
            $this->getJson('/api/categorias-platillo')->assertForbidden();
            $this->postJson('/api/categorias-platillo', ['nombre' => 'X', 'seccion' => 'carta'])->assertForbidden();
        }

        Sanctum::actingAs($this->usuarioConRol('socio'));
        $this->getJson('/api/categorias-platillo')->assertOk();
    }

    /**
     * Valida que un platillo nuevo exige categoría activa.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @return void
     */
    public function test_crear_platillo_exige_categoria_activa(): void
    {
        $this->postJson('/api/platillos', ['nombre' => 'Horchata', 'precio_unitario' => 0.75])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['categoria_platillo_id']);

        $bebida = CategoriaPlatillo::find($this->idCategoria('Bebida'));
        $bebida->update(['activa' => false]);

        $this->postJson('/api/platillos', [
            'nombre' => 'Horchata',
            'precio_unitario' => 0.75,
            'categoria_platillo_id' => $bebida->id,
        ])->assertStatus(422)->assertJsonValidationErrors(['categoria_platillo_id']);

        $bebida->update(['activa' => true]);

        $this->postJson('/api/platillos', [
            'nombre' => 'Horchata',
            'precio_unitario' => 0.75,
            'categoria_platillo_id' => $bebida->id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.categoria.nombre', 'Bebida')
            ->assertJsonPath('data.categoria.seccion', 'bebida');
    }

    /**
     * Valida que al editar se conserva la categoría actual aunque esté desactivada,
     * pero no se puede pasar a otra categoría desactivada.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @return void
     */
    public function test_editar_platillo_admite_su_categoria_inactiva_pero_no_otra(): void
    {
        $guarnicion = CategoriaPlatillo::find($this->idCategoria('Guarnición'));
        $base = CategoriaPlatillo::find($this->idCategoria('Base'));
        $platillo = Platillo::create([
            'nombre' => 'Aguacate',
            'precio_unitario' => 0.50,
            'categoria_platillo_id' => $guarnicion->id,
        ]);
        $guarnicion->update(['activa' => false]);
        $base->update(['activa' => false]);

        $this->putJson("/api/platillos/{$platillo->id}", [
            'nombre' => 'Aguacate',
            'precio_unitario' => 0.60,
            'categoria_platillo_id' => $guarnicion->id,
        ])->assertOk()->assertJsonPath('data.precio_unitario', '0.60');

        $this->putJson("/api/platillos/{$platillo->id}", [
            'nombre' => 'Aguacate',
            'precio_unitario' => 0.60,
            'categoria_platillo_id' => $base->id,
        ])->assertStatus(422)->assertJsonValidationErrors(['categoria_platillo_id']);

        $this->putJson("/api/platillos/{$platillo->id}", ['nombre' => 'Aguacate', 'precio_unitario' => 0.70])
            ->assertOk();

        $this->assertSame($guarnicion->id, $platillo->fresh()->categoria_platillo_id);
    }

    /**
     * Valida que el catálogo de platillos de administración incluye la categoría.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @return void
     */
    public function test_catalogo_de_platillos_incluye_categoria(): void
    {
        Platillo::create([
            'nombre' => 'Sopa de res',
            'precio_unitario' => 2.00,
            'categoria_platillo_id' => $this->idCategoria('A la carta'),
        ]);

        $this->getJson('/api/platillos/catalogo')
            ->assertOk()
            ->assertJsonPath('data.0.categoria.nombre', 'A la carta')
            ->assertJsonPath('data.0.categoria.seccion', 'carta');
    }
}
