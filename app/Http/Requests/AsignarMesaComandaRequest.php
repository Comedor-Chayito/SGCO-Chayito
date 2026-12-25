<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AsignarMesaComandaRequest extends FormRequest
{
    /**
     * Determina si el usuario puede asignar mesa; el rol lo valida el middleware de la ruta.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de la mesa que se asigna a una cuenta abierta. La mesa puede estar ocupada:
     * varias cuentas (una por cliente) comparten mesa.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'mesa_id' => ['required', 'integer', Rule::exists('mesas', 'id')->where('activa', true)],
        ];
    }

    /**
     * Mensajes de error personalizados en español.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mesa_id.required' => 'Debes elegir una mesa.',
            'mesa_id.exists' => 'La mesa seleccionada no existe o está desactivada.',
        ];
    }
}
