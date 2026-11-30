<?php

namespace Tests\Feature\Integracion;

use App\Models\Auditoria;
use App\Models\User;

/**
 * CP-Q2-04: BPMN login → rol → acceso o 403 → bitácora de auditoría (CC-178).
 * Usa tokens reales de inicio de sesión: el rol del token decide si la acción entra
 * o recibe 403, y solo las acciones permitidas quedan en la bitácora.
 *
 * @autor  Cristian Alexis Ventura Ventura
 *
 * @fecha  2026-11-29
 *
 * @módulo Administración y Seguridad – RF-ADM-008 / Sec 3.5.1 / CC-178 / CC-150
 */
class FlujoLoginRolAccesoBitacoraTest extends IntegracionTestCase
{
    /**
     * Inicia sesión por la API y devuelve el token Bearer emitido.
     *
     * @autor  Cristian Alexis Ventura Ventura
     *
     * @fecha  2026-11-29
     *
     * @módulo Administración y Seguridad – Sec 3.5.1 / CC-178
     *
     * @param  string  $correo  Correo del usuario.
     * @param  string  $contrasena  Contraseña en texto plano.
     * @return string Token de sesión.
     */
    private function iniciarSesion(string $correo, string $contrasena): string
    {
        $this->app['auth']->forgetGuards();

        return $this->assertContratoOk($this->postJson('/api/auth/login', [
            'email' => $correo,
            'password' => $contrasena,
        ]), 201)->json('data.token');
    }

    /**
     * Usa el token indicado en las peticiones siguientes, sin arrastrar el usuario anterior.
     *
     * @autor  Cristian Alexis Ventura Ventura
     *
     * @fecha  2026-11-29
     *
     * @módulo Administración y Seguridad – Sec 3.5.1 / CC-178
     *
     * @param  string  $token  Token Bearer.
     * @return static
     */
    private function conToken(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    /**
     * CP-Q2-04-E1, camino principal: el administrador entra, crea y desactiva un usuario
     * y la bitácora registra ambas acciones a su nombre.
     *
     * @autor  Cristian Alexis Ventura Ventura
     *
     * @fecha  2026-11-29
     *
     * @módulo Administración y Seguridad – RF-ADM-008 / Sec 3.5.1 / CC-178
     *
     * @return void
     */
    public function test_cp_q2_04_e1_administrador_accede_y_sus_acciones_quedan_en_bitacora(): void
    {
        $administrador = User::where('email', 'admin@sgco-chayito.local')->firstOrFail();

        // Login y rol: el token pertenece al administrador
        $token = $this->iniciarSesion('admin@sgco-chayito.local', 'Admin1234!');
        $this->assertContratoOk($this->conToken($token)->getJson('/api/auth/usuario'))
            ->assertJsonPath('data.roles.0.name', 'administrador');

        // Acceso permitido: crea un mesero con contraseña cifrada
        $nuevoId = $this->assertContratoOk($this->conToken($token)->postJson('/api/usuarios', [
            'name' => 'Mesero de prueba Q2',
            'email' => 'mesero.q2@sgco-chayito.local',
            'password' => 'ClaveSegura2026',
            'rol' => 'mesero',
        ]), 201)->json('data.id');

        $this->assertNotSame('ClaveSegura2026', User::find($nuevoId)->password);

        $this->assertContratoOk($this->conToken($token)->patchJson("/api/usuarios/{$nuevoId}/toggle-activo"))
            ->assertJsonPath('data.activo', false);

        // Bitácora: creación y desactivación con el administrador como responsable
        $bitacora = collect($this->assertContratoOk(
            $this->conToken($token)->getJson("/api/auditorias?usuario_id={$administrador->id}")
        )->json('data.data'));

        $acciones = $bitacora->where('entidad_id', $nuevoId)->pluck('accion')->all();
        $this->assertContains('creado', $acciones);
        $this->assertContains('desactivado', $acciones);

        // El usuario desactivado ya no puede iniciar sesión
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/login', [
            'email' => 'mesero.q2@sgco-chayito.local',
            'password' => 'ClaveSegura2026',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);
    }

    /**
     * CP-Q2-04-E2, camino alterno: el cajero recibe 403 en administración y nada llega a la bitácora;
     * una contraseña equivocada no emite token.
     *
     * @autor  Cristian Alexis Ventura Ventura
     *
     * @fecha  2026-11-29
     *
     * @módulo Administración y Seguridad – RF-ADM-008 / Sec 3.5.1 / CC-178
     *
     * @return void
     */
    public function test_cp_q2_04_e2_rol_sin_permiso_recibe_403_y_no_deja_rastro(): void
    {
        $this->postJson('/api/auth/login', [
            'email' => 'cajero@sgco-chayito.local',
            'password' => 'ClaveIncorrecta1',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);

        $token = $this->iniciarSesion('cajero@sgco-chayito.local', 'Password123!');
        $registrosAntes = Auditoria::count();

        $this->conToken($token)->getJson('/api/usuarios')
            ->assertForbidden()
            ->assertJsonPath('status', 'error');

        $this->conToken($token)->postJson('/api/usuarios', [
            'name' => 'Intruso',
            'email' => 'intruso@sgco-chayito.local',
            'password' => 'ClaveSegura2026',
            'rol' => 'administrador',
        ])->assertForbidden();

        $this->conToken($token)->getJson('/api/auditorias')->assertForbidden();

        // Su propia vista sí responde: el rol cajero entra a caja
        $this->assertContratoOk($this->conToken($token)->getJson('/api/aperturas-caja/turno'));

        $this->assertSame($registrosAntes, Auditoria::count());
        $this->assertDatabaseMissing('users', ['email' => 'intruso@sgco-chayito.local']);
    }
}
