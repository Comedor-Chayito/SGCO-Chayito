<?php

namespace App\Http\Requests;

use App\Models\Comanda;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListarComandasRequest extends FormRequest
{
    /** Roles que consultan cualquier estado; el resto (mesero) solo las cuentas abiertas. */
    private const ROLES_HISTORIAL = ['cajero', 'administrador', 'socio'];

    /**
     * Determina si el usuario puede listar con el filtro pedido. El mesero solo consulta las
     * cuentas abiertas para anotar el total o agregarles ítems; el historial es de caja.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001 / RF-ADM-008
     *
     * @return bool
     */
    public function authorize(): bool
    {
        if ($this->user()->hasAnyRole(self::ROLES_HISTORIAL)) {
            return true;
        }

        return $this->query('estado') === Comanda::FILTRO_ABIERTAS;
    }

    /**
     * Rechaza con un mensaje en español cuando el mesero pide algo distinto de las cuentas abiertas.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001 / RF-ADM-008
     *
     * @return void
     *
     * @throws AuthorizationException Siempre.
     */
    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('Solo puedes consultar las cuentas abiertas.');
    }

    /**
     * Reglas del filtro de estado. "abiertas" agrupa todo lo que aún no se cobra ni se cancela.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'estado' => [
                'nullable',
                'string',
                Rule::in([
                    Comanda::FILTRO_ABIERTAS,
                    ...Comanda::ESTADOS_ABIERTOS,
                    'pagada',
                    'cancelada',
                ]),
            ],
        ];
    }

    /**
     * Mensajes de error personalizados en español.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'estado.in' => 'El filtro de estado no es válido.',
        ];
    }
}
