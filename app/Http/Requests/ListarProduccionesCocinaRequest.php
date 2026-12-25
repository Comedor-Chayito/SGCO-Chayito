<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ListarProduccionesCocinaRequest extends FormRequest
{
    /**
     * Determina si el usuario puede consultar lotes; el rol lo valida el middleware de la ruta.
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
     * Reglas del filtro de fecha; sin fecha se listan los lotes de hoy.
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
            'fecha' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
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
            'fecha.date_format' => 'La fecha debe tener el formato AAAA-MM-DD.',
            'fecha.before_or_equal' => 'No hay producción registrada en fechas futuras.',
        ];
    }
}
