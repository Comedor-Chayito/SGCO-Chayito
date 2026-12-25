<?php

namespace App\Http\Controllers;

use App\Http\Requests\CerrarCajaRequest;
use App\Services\CierreCajaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CierreCajaController extends Controller
{
    /**
     * Inicializa el controlador con el servicio de cierre de caja inyectado.
     *
     * @autor  Jeferson De La Cruz
     *
     * @fecha  2026-09-22
     *
     * @módulo POS – RF-POS-002 / CC-41
     *
     * @param  CierreCajaService  $cierreCajaService  Servicio de lógica de negocio para cierres.
     */
    public function __construct(private readonly CierreCajaService $cierreCajaService) {}

    /**
     * Cierra el turno de caja abierto y genera la bitácora inalterable.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @param  CerrarCajaRequest  $request  Datos validados del cierre.
     * @return JsonResponse Respuesta estructurada con el cierre creado (201).
     */
    public function cerrar(CerrarCajaRequest $request): JsonResponse
    {
        $cierre = $this->cierreCajaService->cerrar($request->validated(), $request->user());

        return response()->json([
            'status' => 'ok',
            'message' => $cierre->es_cierre_dia
                ? 'Caja del día cerrada correctamente.'
                : 'Turno cerrado correctamente.',
            'data' => $cierre,
        ], 201);
    }

    /**
     * Devuelve los cierres de turno de una fecha, del primero al último del día.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @param  string  $fecha  Fecha de los cierres en formato Y-m-d.
     * @return JsonResponse Respuesta estructurada con la lista de cierres, vacía si no hay (200).
     */
    public function mostrar(string $fecha): JsonResponse
    {
        $cierres = $this->cierreCajaService->cierresDelDia($fecha);

        return response()->json([
            'status' => 'ok',
            'message' => $cierres->isEmpty()
                ? 'No hay cierres registrados en esta fecha.'
                : 'Cierres del día obtenidos.',
            'data' => $cierres,
        ]);
    }

    /**
     * Lista el historial de cierres de caja de forma paginada.
     *
     * @autor  Jeferson De La Cruz
     *
     * @fecha  2026-09-22
     *
     * @módulo POS – RF-POS-002 / CC-41
     *
     * @param  Request  $request  Solicitud HTTP con parámetro opcional 'por_pagina'.
     * @return JsonResponse Respuesta estructurada con la colección paginada (200).
     */
    public function historial(Request $request): JsonResponse
    {
        $porPagina = (int) $request->query('por_pagina', 15);
        $cierres = $this->cierreCajaService->listarCierres($porPagina);

        return response()->json([
            'status' => 'ok',
            'message' => 'Historial de cierres obtenido.',
            'data' => $cierres,
        ]);
    }
}
