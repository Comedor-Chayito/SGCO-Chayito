<?php

namespace App\Http\Requests;

use App\Models\Comanda;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListarComandasRequest extends FormRequest
{
    /**
     * Determina si el usuario puede listar comandas; el rol lo valida el middleware de la ruta.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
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
