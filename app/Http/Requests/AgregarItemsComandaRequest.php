<?php

namespace App\Http\Requests;

use App\Models\Platillo;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class AgregarItemsComandaRequest extends FormRequest
{
    /**
     * Determina si el usuario puede agregar ítems; el rol lo valida el middleware de la ruta.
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
     * Reglas de los ítems que se suman a una cuenta abierta (ej. la bebida que se pide en la mesa).
     * El estado de la cuenta y el precio vigente se verifican bajo bloqueo en ComandaService.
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
            'items' => ['required', 'array', 'min:1'],
            'items.*.platillo_id' => [
                'required',
                'integer',
                'exists:platillos,id',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (Platillo::whereKey($value)->where('disponible', false)->exists()) {
                        $fail('El platillo seleccionado no está disponible en el menú del día.');
                    }
                },
            ],
            'items.*.cantidad' => ['required', 'integer', 'min:1'],
            'items.*.precio_esperado' => ['nullable', 'numeric', 'gt:0'],
            'items.*.observaciones' => ['nullable', 'string', 'max:200'],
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
            'items.required' => 'Debes agregar al menos un platillo.',
            'items.min' => 'Debes agregar al menos un platillo.',
            'items.*.platillo_id.required' => 'Cada ítem debe tener un platillo asignado.',
            'items.*.platillo_id.exists' => 'Uno de los platillos seleccionados no existe.',
            'items.*.cantidad.required' => 'La cantidad de cada ítem es obligatoria.',
            'items.*.cantidad.min' => 'La cantidad mínima por ítem es 1.',
        ];
    }
}
