<?php

namespace App\Http\Requests;

use App\Models\CategoriaPlatillo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarCategoriaPlatilloRequest extends FormRequest
{
    /**
     * Determina si el usuario puede guardar categorías; el rol lo valida el middleware de la ruta.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas para crear o editar una categoría. La sección decide dónde aparece en el POS.
     * Al editar, el nombre propio no cuenta como duplicado.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nombre' => [
                'required',
                'string',
                'max:60',
                Rule::unique('categorias_platillo', 'nombre')->ignore($this->route('categoriaPlatillo')),
            ],
            'seccion' => ['required', Rule::in(CategoriaPlatillo::SECCIONES)],
            'orden' => ['sometimes', 'integer', 'min:0', 'max:999'],
        ];
    }

    /**
     * Mensajes de error personalizados en español.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre de la categoría es obligatorio.',
            'nombre.max' => 'El nombre no puede superar los 60 caracteres.',
            'nombre.unique' => 'Ya existe una categoría con ese nombre.',
            'seccion.required' => 'Indica en qué sección del POS aparece la categoría.',
            'seccion.in' => 'La sección debe ser bandeja, carta o bebida.',
            'orden.integer' => 'El orden debe ser un número entero.',
            'orden.min' => 'El orden no puede ser negativo.',
            'orden.max' => 'El orden no puede superar 999.',
        ];
    }
}
