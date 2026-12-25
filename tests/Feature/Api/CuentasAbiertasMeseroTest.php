<?php

namespace Tests\Feature\Api;

use App\Models\Comanda;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Pruebas de la consulta de cuentas abiertas por el mesero: ve número y total para anotarlo
 * en el papel del cliente, pero no el historial de cuentas cobradas o canceladas.
 *
 * @autor  manuelmv15
 *
 * @fecha  2026-12-25
 *
 * @módulo POS – RF-POS-001 / RF-ADM-008
 */
class CuentasAbiertasMeseroTest extends TestCase
{
    use RefreshDatabase;

    protected User $mesero;

    /**
     * Prepara un mesero autenticado y una cuenta por cada estado posible.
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

        $this->mesero = User::factory()->create(['name' => 'Mesero Prueba']);
        $this->mesero->assignRole('mesero');
        Sanctum::actingAs($this->mesero);

        foreach (['pendiente', 'en_preparacion', 'lista', 'pagada', 'cancelada'] as $estado) {
            Comanda::create([
                'usuario_id' => $this->mesero->id,
                'canal' => 'mesa',
                'estado' => $estado,
                'subtotal' => 3.50,
            ]);
        }
    }

    /**
     * Valida que el mesero obtiene solo las cuentas abiertas, con quién las registró.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @return void
     */
    public function test_mesero_lista_cuentas_abiertas(): void
    {
        $response = $this->getJson('/api/comandas?estado=abiertas');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'ok')
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.usuario.name', 'Mesero Prueba');

        $estados = array_column($response->json('data'), 'estado');
        $this->assertEqualsCanonicalizing(Comanda::ESTADOS_ABIERTOS, $estados);
    }

    /**
     * Valida que el mesero no consulta el historial ni otros estados.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001 / RF-ADM-008
     *
     * @return void
     */
    public function test_mesero_no_consulta_historial_ni_otros_estados(): void
    {
        foreach (['/api/comandas', '/api/comandas?estado=pagada', '/api/comandas?estado=pendiente'] as $url) {
            $this->getJson($url)
                ->assertStatus(403)
                ->assertJsonPath('status', 'error')
                ->assertJsonPath('message', 'Solo puedes consultar las cuentas abiertas.');
        }
    }

    /**
     * Valida que cocina sigue sin acceso al listado de cuentas (matriz RBAC, CLAUDE.md §9).
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001 / RF-ADM-008
     *
     * @return void
     */
    public function test_cocinero_no_lista_cuentas(): void
    {
        $cocinero = User::factory()->create();
        $cocinero->assignRole('cocinero');
        Sanctum::actingAs($cocinero);

        $this->getJson('/api/comandas?estado=abiertas')->assertStatus(403);
    }
}
