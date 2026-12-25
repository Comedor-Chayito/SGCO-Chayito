<?php

namespace App\Http\Controllers;

use App\Http\Requests\ActualizarEstadoComandaRequest;
use App\Http\Requests\AgregarItemsComandaRequest;
use App\Http\Requests\AsignarMesaComandaRequest;
use App\Http\Requests\ListarComandasRequest;
use App\Http\Requests\RegistrarComandaRequest;
use App\Models\Comanda;
use App\Services\ComandaService;
use App\Services\TicketImpresionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ComandaController extends Controller
{
    /**
     * Inicializa el controlador con los servicios requeridos.
     *
     * @autor  Jeferson De La Cruz / Equipo SGCO-Chayito
     *
     * @fecha  2026-09-18
     *
     * @módulo POS – RF-POS-001
     *
     * @param  ComandaService  $comandaService  Servicio de lógica de negocio de comandas.
     * @param  TicketImpresionService  $ticketImpresionService  Servicio de formateo térmico para cocina.
     */
    public function __construct(
        private readonly ComandaService $comandaService,
        private readonly TicketImpresionService $ticketImpresionService
    ) {}

    /**
     * Devuelve la lista de platillos disponibles en el menú del día.
     *
     * @autor  Jeferson De La Cruz
     *
     * @fecha  2026-09-18
     *
     * @módulo POS – RF-POS-001
     *
     * @return JsonResponse Lista de platillos con id, nombre, descripción y precio.
     */
    public function platillos(): JsonResponse
    {
        $platillos = $this->comandaService->listarPlatillosDisponibles();

        return response()->json([
            'status' => 'ok',
            'message' => 'Platillos disponibles obtenidos.',
            'data' => $platillos,
        ]);
    }

    /**
     * Devuelve la lista de mesas del comedor con su estado actual.
     *
     * @autor  Jeferson De La Cruz
     *
     * @fecha  2026-09-18
     *
     * @módulo POS – RF-POS-001
     *
     * @return JsonResponse Lista de mesas con id, número, capacidad y estado.
     */
    public function mesas(): JsonResponse
    {
        $mesas = $this->comandaService->listarMesas();

        return response()->json([
            'status' => 'ok',
            'message' => 'Mesas obtenidas.',
            'data' => $mesas,
        ]);
    }

    /**
     * Devuelve el listado de comandas, con filtro opcional por estado (ej. ?estado=abiertas para caja).
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002
     *
     * @param  ListarComandasRequest  $request  Solicitud con filtro de estado opcional y validado.
     * @return JsonResponse Lista de comandas con detalles, mesa y usuario.
     */
    public function index(ListarComandasRequest $request): JsonResponse
    {
        $comandas = $this->comandaService->listarComandas($request->validated()['estado'] ?? null);

        return response()->json([
            'status' => 'ok',
            'message' => 'Comandas obtenidas.',
            'data' => $comandas,
        ]);
    }

    /**
     * Registra una nueva comanda en estado "pendiente".
     * Valida la entrada, delega la lógica al servicio y devuelve la comanda creada.
     *
     * @autor  Jeferson De La Cruz
     *
     * @fecha  2026-09-18
     *
     * @módulo POS – RF-POS-001
     *
     * @param  RegistrarComandaRequest  $request  Datos validados de la comanda.
     * @return JsonResponse La comanda creada con sus detalles.
     */
    public function registrar(RegistrarComandaRequest $request): JsonResponse
    {
        $comanda = $this->comandaService->registrar($request, $request->user()->id);

        return response()->json([
            'status' => 'ok',
            'message' => 'Comanda registrada correctamente.',
            'data' => $comanda,
        ], 201);
    }

    /**
     * Agrega ítems a una cuenta abierta y devuelve la comanda con el nuevo total.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @param  AgregarItemsComandaRequest  $request  Ítems validados a sumar.
     * @param  Comanda  $comanda  Cuenta abierta a la que se agregan.
     * @return JsonResponse La comanda con todos sus detalles y el subtotal actualizado.
     */
    public function agregarItems(AgregarItemsComandaRequest $request, Comanda $comanda): JsonResponse
    {
        $comanda = $this->comandaService->agregarItems($comanda, $request->validated()['items']);

        return response()->json([
            'status' => 'ok',
            'message' => "Ítems agregados a la orden #{$comanda->id}.",
            'data' => $comanda,
        ]);
    }

    /**
     * Asigna o cambia la mesa de una cuenta abierta.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001
     *
     * @param  AsignarMesaComandaRequest  $request  Mesa validada.
     * @param  Comanda  $comanda  Cuenta abierta a la que se asigna.
     * @return JsonResponse La comanda con su mesa actualizada.
     */
    public function asignarMesa(AsignarMesaComandaRequest $request, Comanda $comanda): JsonResponse
    {
        $comanda = $this->comandaService->asignarMesa($comanda, (int) $request->validated()['mesa_id']);

        return response()->json([
            'status' => 'ok',
            'message' => "Orden #{$comanda->id} asignada a la mesa {$comanda->mesa->numero}.",
            'data' => $comanda,
        ]);
    }

    /**
     * Retorna la lista de comandas activas para la pantalla de cocina en orden FIFO.
     *
     * @autor  Equipo SGCO-Chayito
     *
     * @fecha  2026-09-19
     *
     * @módulo POS – US-POS-02 / RF-POS-001
     *
     * @param  Request  $request  Solicitud con filtro de estado opcional.
     * @return JsonResponse Lista de comandas activas para cocina.
     */
    public function colaCocina(Request $request): JsonResponse
    {
        $estado = $request->query('estado');

        if ($estado === 'pagada') {
            $completadas = $this->comandaService->listarCompletadasRecientes();

            return response()->json([
                'status' => 'ok',
                'message' => 'Comandas completadas obtenidas.',
                'data' => $completadas,
            ]);
        }

        $activas = $this->comandaService->listarColaCocina($estado);
        $completadas = $this->comandaService->listarCompletadasRecientes();

        return response()->json([
            'status' => 'ok',
            'message' => 'Cola de cocina obtenida.',
            'data' => [
                'activas' => $activas,
                'completadas' => $completadas,
            ],
        ]);
    }

    /**
     * Actualiza el estado de una comanda específica.
     *
     * @autor  Equipo SGCO-Chayito
     *
     * @fecha  2026-09-19
     *
     * @módulo POS – US-POS-02 / RF-POS-001
     *
     * @param  ActualizarEstadoComandaRequest  $request  Datos validados con el nuevo estado.
     * @param  Comanda  $comanda  Instancia del modelo a actualizar.
     * @return JsonResponse Comanda actualizada con relaciones.
     */
    public function actualizarEstado(ActualizarEstadoComandaRequest $request, Comanda $comanda): JsonResponse
    {
        $comandaActualizada = $this->comandaService->actualizarEstado(
            $comanda,
            $request->validated()['estado']
        );

        return response()->json([
            'status' => 'ok',
            'message' => 'Estado de la comanda actualizado correctamente.',
            'data' => $comandaActualizada,
        ]);
    }

    /**
     * Devuelve el formato de impresión térmica de la comanda para cocina (58 mm / 80 mm).
     *
     * @autor  Equipo SGCO-Chayito
     *
     * @fecha  2026-09-20
     *
     * @módulo POS – US-POS-02 / RF-POS-001 / Sec. 3.1.2
     *
     * @param  Request  $request  Solicitud con parámetro ?ancho=58|80
     * @param  Comanda  $comanda  Instancia de la comanda.
     * @return JsonResponse Payload con líneas formateadas, texto plano y comandos ESC/POS.
     */
    public function impresion(Request $request, Comanda $comanda): JsonResponse
    {
        $ancho = (int) $request->query('ancho', 58);
        $ticket = $this->ticketImpresionService->generarTicketCocina($comanda, $ancho);

        return response()->json([
            'status' => 'ok',
            'message' => 'Ticket de cocina generado correctamente.',
            'data' => $ticket,
        ]);
    }
}
