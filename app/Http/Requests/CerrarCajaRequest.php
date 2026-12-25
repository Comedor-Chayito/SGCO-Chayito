<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CerrarCajaRequest extends FormRequest
{
    /**
     * Determina si el usuario está autorizado a realizar esta solicitud.
     * La autorización formal RBAC por rol se implementa en US-ADM-02.
     *
     * @autor  Jeferson De La Cruz
     *
     * @fecha  2026-09-22
     *
     * @módulo POS – RF-POS-002 / CC-41
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de validación para el cierre del turno abierto.
     * El turno lo determina el servicio (solo hay uno abierto); los totales de ventas y
     * retiros se calculan allí y el saldo inicial sale de la apertura del turno (CC-39).
     * es_cierre_dia marca el último turno del día: después no se abren más.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / CC-41
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'saldo_final' => ['required', 'numeric', 'min:0'],
            'observaciones' => ['nullable', 'string', 'max:500'],
            'es_cierre_dia' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Mensajes de error personalizados en español.
     *
     * @autor  Jeferson De La Cruz
     *
     * @fecha  2026-09-22
     *
     * @módulo POS – RF-POS-002 / CC-41
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'saldo_final.required' => 'El saldo final es obligatorio.',
            'saldo_final.numeric' => 'El saldo final debe ser un valor numérico.',
            'saldo_final.min' => 'El saldo final no puede ser negativo.',
            'observaciones.max' => 'Las observaciones no pueden exceder 500 caracteres.',
            'es_cierre_dia.boolean' => 'Indica con sí o no si es el último turno del día.',
        ];
    }
}
