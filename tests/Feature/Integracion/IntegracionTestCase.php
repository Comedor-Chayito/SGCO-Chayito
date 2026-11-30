<?php

namespace Tests\Feature\Integracion;

use App\Models\User;
use Database\Seeders\PruebasIntegracionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Base de los scripts de integración del Cuadrante 2 (Big Bang sobre BPMN).
 * Cada script recorre un flujo de inicio a fin por la API real, cambiando de rol
 * en cada carril del diagrama, sobre los datos de PruebasIntegracionSeeder.
 *
 * @autor  Cristian Alexis Ventura Ventura
 *
 * @fecha  2026-11-29
 *
 * @módulo Plan de pruebas – CC-150 (B4 Cuadrante 2)
 */
abstract class IntegracionTestCase extends TestCase
{
    use RefreshDatabase;

    /**
     * Prepara los datos de prueba antes de recorrer el flujo (CC-180).
     *
     * @autor  Cristian Alexis Ventura Ventura
     *
     * @fecha  2026-11-29
     *
     * @módulo Plan de pruebas – CC-150 / CC-180
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PruebasIntegracionSeeder::class);
    }

    /**
     * Cambia la sesión al usuario sembrado del rol indicado, como si entrara a su carril del BPMN.
     *
     * @autor  Cristian Alexis Ventura Ventura
     *
     * @fecha  2026-11-29
     *
     * @módulo Plan de pruebas – CC-150 / RF-ADM-008
     *
     * @param  string  $rol  Rol del usuario sembrado: administrador, socio, cajero, mesero, cocinero o contadora.
     * @return User Usuario con la sesión activa.
     */
    protected function como(string $rol): User
    {
        $correo = $rol === 'administrador' ? 'admin@sgco-chayito.local' : "{$rol}@sgco-chayito.local";
        $usuario = User::where('email', $correo)->firstOrFail();

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($usuario);

        return $usuario;
    }

    /**
     * Afirma el contrato de la API: código HTTP esperado y JSON con status ok, message y data.
     *
     * @autor  Cristian Alexis Ventura Ventura
     *
     * @fecha  2026-11-29
     *
     * @módulo Plan de pruebas – CC-150
     *
     * @param  TestResponse  $respuesta  Respuesta del paso del flujo.
     * @param  int  $codigo  Código HTTP esperado.
     * @return TestResponse La misma respuesta, para encadenar afirmaciones.
     */
    protected function assertContratoOk(TestResponse $respuesta, int $codigo = 200): TestResponse
    {
        return $respuesta->assertStatus($codigo)
            ->assertJsonStructure(['status', 'message', 'data'])
            ->assertJsonPath('status', 'ok');
    }
}
