<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RegistrarMermaCocinaRequest extends FormRequest
{
    /**
     * Determina si el usuario puede registrar merma; el rol lo valida el middleware de la ruta.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de la merma del día: platillo existente y porciones enteras (0 la deja en cero).
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'platillo_id' => ['required', 'integer', 'exists:platillos,id'],
            'porciones' => ['required', 'integer', 'min:0', 'max:9999'],
        ];
    }

    /**
     * Mensajes de error personalizados en español.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'platillo_id.required' => 'Elige el platillo.',
            'platillo_id.exists' => 'El platillo elegido no existe.',
            'porciones.required' => 'Indica cuántas porciones sobraron.',
            'porciones.integer' => 'Las porciones deben ser un número entero.',
            'porciones.min' => 'Las porciones no pueden ser negativas.',
            'porciones.max' => 'La merma no puede superar 9999 porciones.',
        ];
    }
}
