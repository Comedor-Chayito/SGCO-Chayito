<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegistrarAperturaCajaRequest;
use App\Services\AperturaCajaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AperturaCajaController extends Controller
{
    /**
     * Inicializa el controlador con el servicio de apertura de caja inyectado.
     *
     * @autor  Equipo SGCO-Chayito
     *
     * @fecha  2026-10-15
     *
     * @módulo POS – RF-POS-002 / US-POS-04 (CC-39)
     *
     * @param  AperturaCajaService  $aperturaCajaService  Servicio de lógica de negocio para aperturas.
     */
    public function __construct(private readonly AperturaCajaService $aperturaCajaService) {}

    /**
     * Registra la apertura de caja y el saldo inicial del día por denominación.
     *
     * @autor  Equipo SGCO-Chayito
     *
     * @fecha  2026-10-15
     *
     * @módulo POS – RF-POS-002 / US-POS-04 (CC-39)
     *
     * @param  RegistrarAperturaCajaRequest  $request  Datos validados de la apertura.
     * @return JsonResponse Respuesta estructurada con la apertura creada (201).
     */
    public function store(RegistrarAperturaCajaRequest $request): JsonResponse
    {
        $apertura = $this->aperturaCajaService->abrirCaja($request->validated(), $request->user()->id);

        return response()->json([
            'status' => 'ok',
            'message' => 'Apertura de caja registrada correctamente.',
            'data' => $apertura,
        ], 201);
    }

    /**
     * Devuelve el estado del turno: el turno abierto, si el día ya se cerró y el saldo que
     * dejó el último turno cerrado del día.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04 (CC-39)
     *
     * @param  Request  $request  Solicitud HTTP con parámetro opcional 'fecha'.
     * @return JsonResponse Respuesta estructurada con el estado del turno.
     */
    public function obtenerDelTurno(Request $request): JsonResponse
    {
        $estado = $this->aperturaCajaService->estadoDelTurno($request->query('fecha'));

        return response()->json([
            'status' => 'ok',
            'message' => $estado['turno'] ? 'Hay un turno de caja abierto.' : 'No hay un turno de caja abierto.',
            'data' => $estado,
        ]);
    }
}
