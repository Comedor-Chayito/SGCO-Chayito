<?php

namespace App\Http\Controllers;

use App\Http\Requests\GuardarCategoriaPlatilloRequest;
use App\Models\CategoriaPlatillo;
use App\Services\CategoriaPlatilloService;
use Illuminate\Http\JsonResponse;

class CategoriaPlatilloController extends Controller
{
    /**
     * Inicializa el controlador con el servicio del catálogo de categorías.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @param  CategoriaPlatilloService  $categoriaPlatilloService  Lógica del catálogo.
     */
    public function __construct(private readonly CategoriaPlatilloService $categoriaPlatilloService) {}

    /**
     * Devuelve el catálogo completo de categorías, activas e inactivas.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @return JsonResponse Categorías ordenadas como aparecen en el POS.
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'message' => 'Categorías de platillo obtenidas.',
            'data' => $this->categoriaPlatilloService->listarTodas(),
        ]);
    }

    /**
     * Crea una categoría de platillo.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @param  GuardarCategoriaPlatilloRequest  $request  Datos validados.
     * @return JsonResponse La categoría creada.
     */
    public function store(GuardarCategoriaPlatilloRequest $request): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'message' => 'Categoría de platillo creada correctamente.',
            'data' => $this->categoriaPlatilloService->crear($request->validated()),
        ], 201);
    }

    /**
     * Edita nombre, sección u orden de una categoría.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @param  GuardarCategoriaPlatilloRequest  $request  Datos validados.
     * @param  CategoriaPlatillo  $categoriaPlatillo  Categoría a editar.
     * @return JsonResponse La categoría actualizada.
     */
    public function update(GuardarCategoriaPlatilloRequest $request, CategoriaPlatillo $categoriaPlatillo): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'message' => 'Categoría de platillo actualizada correctamente.',
            'data' => $this->categoriaPlatilloService->actualizar($categoriaPlatillo, $request->validated()),
        ]);
    }

    /**
     * Activa o desactiva una categoría; no se borra porque los platillos la referencian.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @param  CategoriaPlatillo  $categoriaPlatillo  Categoría a alternar.
     * @return JsonResponse La categoría con su nuevo estado.
     */
    public function toggleActivo(CategoriaPlatillo $categoriaPlatillo): JsonResponse
    {
        $categoria = $this->categoriaPlatilloService->alternarActiva($categoriaPlatillo);

        return response()->json([
            'status' => 'ok',
            'message' => $categoria->activa
                ? 'Categoría de platillo reactivada correctamente.'
                : 'Categoría de platillo desactivada correctamente.',
            'data' => $categoria,
        ]);
    }
}
