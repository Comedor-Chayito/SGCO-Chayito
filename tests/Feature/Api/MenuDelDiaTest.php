<?php

namespace Tests\Feature\Api;

use App\Models\Auditoria;
use App\Models\CategoriaPlatillo;
use App\Models\Platillo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Pruebas del menú del día: cocina, administración y socios marcan qué platillos se
 * ofrecen hoy. Cocina no puede tocar el resto del catálogo (precios, altas, bajas).
 *
 * @autor  manuelmv15
 *
 * @fecha  2026-12-25
 *
 * @módulo Inventario – US-ADM-03 / CC-106
 */
class MenuDelDiaTest extends TestCase
{
    use RefreshDatabase;

    protected User $cocinero;

    protected Platillo $pollo;

    protected Platillo $refresco;

    /**
     * Prepara un cocinero autenticado y dos platillos de categorías distintas.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – US-ADM-03 / CC-106
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['cocinero', 'cocinera', 'mesero', 'cajero', 'contadora', 'socio'] as $rol) {
            Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']);
        }

        $this->cocinero = $this->usuarioConRol('cocinero');
        Sanctum::actingAs($this->cocinero);

        $this->refresco = Platillo::create([
            'nombre' => 'Refresco Natural',
            'precio_unitario' => 0.50,
            'disponible' => false,
            'categoria_platillo_id' => CategoriaPlatillo::where('nombre', 'Bebida')->value('id'),
        ]);
        $this->pollo = Platillo::create([
            'nombre' => 'Pollo Asado',
            'precio_unitario' => 2.50,
            'disponible' => true,
            'categoria_platillo_id' => CategoriaPlatillo::where('nombre', 'Proteína')->value('id'),
        ]);
    }

    /**
     * Crea un usuario con el rol indicado.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – US-ADM-03 / CC-106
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
     * Valida que cocina lista todos los platillos, disponibles o no, en el orden del POS.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – US-ADM-03 / CC-106
     *
     * @return void
     */
    public function test_cocina_lista_el_menu_ordenado_por_categoria(): void
    {
        $response = $this->getJson('/api/menu-del-dia');

        $response->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.nombre', 'Pollo Asado')
            ->assertJsonPath('data.0.categoria.nombre', 'Proteína')
            ->assertJsonPath('data.1.nombre', 'Refresco Natural')
            ->assertJsonPath('data.1.disponible', false);
    }

    /**
     * Valida que cocina mete y saca platillos del menú y queda registro en la bitácora.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – US-ADM-03 / CC-106 / CC-109
     *
     * @return void
     */
    public function test_cocina_cambia_la_disponibilidad_y_queda_auditado(): void
    {
        $this->patchJson("/api/platillos/{$this->refresco->id}/disponibilidad", ['disponible' => true])
            ->assertOk()
            ->assertJsonPath('message', 'Platillo activado en el menú del día.')
            ->assertJsonPath('data.disponible', true);

        $this->patchJson("/api/platillos/{$this->pollo->id}/disponibilidad", ['disponible' => false])
            ->assertOk()
            ->assertJsonPath('data.disponible', false);

        $this->assertTrue($this->refresco->fresh()->disponible);
        $this->assertFalse($this->pollo->fresh()->disponible);
        $this->assertSame(
            2,
            Auditoria::where('accion', 'disponibilidad_cambiada')->where('usuario_id', $this->cocinero->id)->count()
        );
    }

    /**
     * Valida que la cocinera y el socio también arman el menú.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – US-ADM-03 / CC-106
     *
     * @return void
     */
    public function test_cocinera_y_socio_tambien_arman_el_menu(): void
    {
        foreach (['cocinera', 'socio'] as $rol) {
            Sanctum::actingAs($this->usuarioConRol($rol));

            $this->getJson('/api/menu-del-dia')->assertOk();
            $this->patchJson("/api/platillos/{$this->pollo->id}/disponibilidad", ['disponible' => true])
                ->assertOk();
        }
    }

    /**
     * Valida que mesero, cajero y contadora no arman el menú (CLAUDE.md §9).
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – US-ADM-03 / RF-ADM-008
     *
     * @return void
     */
    public function test_otros_roles_no_arman_el_menu(): void
    {
        foreach (['mesero', 'cajero', 'contadora'] as $rol) {
            Sanctum::actingAs($this->usuarioConRol($rol));

            $this->getJson('/api/menu-del-dia')->assertForbidden();
            $this->patchJson("/api/platillos/{$this->pollo->id}/disponibilidad", ['disponible' => false])
                ->assertForbidden();
        }

        $this->assertTrue($this->pollo->fresh()->disponible);
    }

    /**
     * Valida que cocina no edita precios, ni crea ni borra platillos.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – US-ADM-03 / RF-ADM-008
     *
     * @return void
     */
    public function test_cocina_no_toca_el_resto_del_catalogo(): void
    {
        $datos = ['nombre' => 'Pollo Asado', 'precio_unitario' => 9.99];

        $this->getJson('/api/platillos/catalogo')->assertForbidden();
        $this->putJson("/api/platillos/{$this->pollo->id}", $datos)->assertForbidden();
        $this->postJson('/api/platillos', $datos)->assertForbidden();
        $this->deleteJson("/api/platillos/{$this->pollo->id}")->assertForbidden();

        $this->assertSame('2.50', $this->pollo->fresh()->precio_unitario);
    }
}
