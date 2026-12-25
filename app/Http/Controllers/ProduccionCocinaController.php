<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListarProduccionesCocinaRequest;
use App\Http\Requests\RegistrarMermaCocinaRequest;
use App\Http\Requests\RegistrarProduccionCocinaRequest;
use App\Services\ProduccionCocinaService;
use Illuminate\Http\JsonResponse;

class ProduccionCocinaController extends Controller
{
    /**
     * Inicializa el controlador con el servicio de producción por lote.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @param  ProduccionCocinaService  $produccionCocinaService  Lógica de lotes y descuento de Cocina.
     */
    public function __construct(private readonly ProduccionCocinaService $produccionCocinaService) {}

    /**
     * Devuelve los lotes de una fecha (hoy por defecto).
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @param  ListarProduccionesCocinaRequest  $request  Filtro de fecha validado.
     * @return JsonResponse Lotes con platillo, usuario y consumos.
     */
    public function index(ListarProduccionesCocinaRequest $request): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'message' => 'Producción del día obtenida.',
            'data' => $this->produccionCocinaService->listarDelDia($request->validated()['fecha'] ?? null),
        ]);
    }

    /**
     * Registra un lote y descuenta sus insumos del inventario de Cocina.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @param  RegistrarProduccionCocinaRequest  $request  Platillo y porciones validados.
     * @return JsonResponse El lote registrado con lo que consumió.
     */
    public function store(RegistrarProduccionCocinaRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $produccion = $this->produccionCocinaService->registrar(
            (int) $datos['platillo_id'],
            (int) $datos['porciones'],
            $request->user()->id,
        );

        return response()->json([
            'status' => 'ok',
            'message' => "Lote registrado: {$produccion->porciones} porciones de {$produccion->platillo->nombre}.",
            'data' => $produccion,
        ], 201);
    }

    /**
     * Devuelve el resumen del día por platillo: producidas, vendidas, merma y sin cuadrar.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @param  ListarProduccionesCocinaRequest  $request  Filtro de fecha validado.
     * @return JsonResponse Resumen por platillo.
     */
    public function resumen(ListarProduccionesCocinaRequest $request): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'message' => 'Resumen de producción del día obtenido.',
            'data' => $this->produccionCocinaService->resumenDelDia($request->validated()['fecha'] ?? null),
        ]);
    }

    /**
     * Registra o corrige la merma de hoy de un platillo.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @param  RegistrarMermaCocinaRequest  $request  Platillo y porciones validados.
     * @return JsonResponse La merma guardada.
     */
    public function merma(RegistrarMermaCocinaRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $merma = $this->produccionCocinaService->registrarMerma(
            (int) $datos['platillo_id'],
            (int) $datos['porciones'],
            $request->user()->id,
        );

        return response()->json([
            'status' => 'ok',
            'message' => "Merma de {$merma->platillo->nombre}: {$merma->porciones} porciones.",
            'data' => $merma,
        ]);
    }

    /**
     * Devuelve lo que tiene el inventario de Cocina para producir.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003 / RF-INV-004
     *
     * @return JsonResponse Existencias de Cocina por insumo.
     */
    public function existencias(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'message' => 'Inventario de Cocina obtenido.',
            'data' => $this->produccionCocinaService->existenciasCocina(),
        ]);
    }
}
