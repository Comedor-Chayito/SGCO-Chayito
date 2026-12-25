<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RegistrarProduccionCocinaRequest extends FormRequest
{
    /**
     * Determina si el usuario puede registrar lotes; el rol lo valida el middleware de la ruta.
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
     * Reglas del lote: platillo existente y porciones enteras positivas.
     * La receta y las existencias de Cocina se verifican bajo bloqueo en el servicio.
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
            'porciones' => ['required', 'integer', 'min:1', 'max:9999'],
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
            'platillo_id.required' => 'Elige el platillo que se preparó.',
            'platillo_id.exists' => 'El platillo elegido no existe.',
            'porciones.required' => 'Indica cuántas porciones se prepararon.',
            'porciones.integer' => 'Las porciones deben ser un número entero.',
            'porciones.min' => 'El lote debe tener al menos 1 porción.',
            'porciones.max' => 'Un lote no puede superar 9999 porciones.',
        ];
    }
}
