<?php

namespace App\Services;

use App\Models\AperturaCaja;
use App\Models\CierreCaja;
use App\Models\RetiroParcial;
use App\Models\Venta;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class MovimientoCajaService
{
    /**
     * Inicializa el servicio con la consulta del estado de caja inyectada.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @param  EstadoCajaService  $estadoCajaService  Servicio que sabe qué turno está abierto.
     */
    public function __construct(private readonly EstadoCajaService $estadoCajaService) {}

    /**
     * Arma el resumen del turno vigente de un día: estado, saldo inicial, ventas por método
     * de pago, retiros, efectivo esperado en gaveta y la lista cronológica de movimientos.
     * El turno vigente es el abierto o, si no hay, el último del día: el efectivo de la
     * gaveta es por turno, no por día.
     * Efectivo esperado = Saldo Inicial + Ventas en Efectivo − Retiros.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @param  string|null  $fecha  Día comercial (YYYY-MM-DD); por defecto hoy.
     * @return array Resumen con 'fecha', 'estado', 'turno', 'totales' y 'movimientos'.
     */
    public function resumenDelTurno(?string $fecha = null): array
    {
        $dia = $fecha === null ? today()->toDateString() : Carbon::parse($fecha)->toDateString();
        $apertura = $this->turnoVigente($dia);
        $cierre = $apertura?->cierre;

        $ventas = $apertura
            ? Venta::with('usuario:id,name')
                ->where('apertura_caja_id', $apertura->id)
                ->get(['id', 'comanda_id', 'usuario_id', 'total', 'metodo_pago', 'created_at'])
            : collect();
        $retiros = $apertura
            ? RetiroParcial::with('usuario:id,name')
                ->where('apertura_caja_id', $apertura->id)
                ->get(['id', 'usuario_id', 'monto', 'motivo', 'created_at'])
            : collect();

        $ventasPorMetodo = [];
        foreach (Venta::METODOS_PAGO as $metodo) {
            $ventasPorMetodo[$metodo] = round(
                (float) $ventas->where('metodo_pago', $metodo)->sum('total'),
                2
            );
        }
        $saldoInicial = round((float) ($apertura?->saldo_inicial ?? 0), 2);
        $totalRetiros = round((float) $retiros->sum('monto'), 2);
        $efectivoEsperado = round(
            $saldoInicial + $ventasPorMetodo[Venta::METODO_EFECTIVO] - $totalRetiros,
            2
        );

        return [
            'fecha' => $dia,
            'estado' => $this->estado($dia, $apertura),
            'turno' => $apertura ? [
                'id' => $apertura->id,
                'cajera' => $apertura->usuario?->name,
                'abierto_a' => $apertura->created_at->toIso8601String(),
                'cerrado_a' => $cierre?->created_at->toIso8601String(),
            ] : null,
            'totales' => [
                'saldo_inicial' => $saldoInicial,
                'ventas_por_metodo' => $ventasPorMetodo,
                'total_ventas' => round(array_sum($ventasPorMetodo), 2),
                'cantidad_ventas' => $ventas->count(),
                'total_retiros' => $totalRetiros,
                'efectivo_esperado' => $efectivoEsperado,
            ],
            'movimientos' => $this->listarMovimientos($apertura, $cierre, $ventas, $retiros),
        ];
    }

    /**
     * Devuelve el turno que interesa ver en un día: el abierto si es de ese día, o el
     * último que se abrió ese día.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @param  string  $dia  Día comercial (YYYY-MM-DD).
     * @return AperturaCaja|null Turno con su cajera y su cierre, o null si el día no tuvo turnos.
     */
    private function turnoVigente(string $dia): ?AperturaCaja
    {
        return AperturaCaja::with(['usuario:id,name', 'cierre.usuario:id,name'])
            ->whereDate('fecha', $dia)
            ->latest('id')
            ->first();
    }

    /**
     * Traduce el turno vigente al estado de la caja: sin abrir, abierta, turno cerrado
     * (esperando a la siguiente cajera) o cerrada (cierre del día registrado).
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @param  string  $dia  Día comercial (YYYY-MM-DD).
     * @param  AperturaCaja|null  $apertura  Turno vigente del día.
     * @return string sin_abrir, abierta, turno_cerrado o cerrada.
     */
    private function estado(string $dia, ?AperturaCaja $apertura): string
    {
        return match (true) {
            $this->estadoCajaService->diaCerrado($dia) => 'cerrada',
            $apertura === null => 'sin_abrir',
            $apertura->cierre === null => 'abierta',
            default => 'turno_cerrado',
        };
    }

    /**
     * Une apertura, ventas, retiros y cierre en una sola lista ordenada por hora.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-11-18
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @param  AperturaCaja|null  $apertura  Apertura del turno, si existe.
     * @param  CierreCaja|null  $cierre  Cierre del turno, si existe.
     * @param  Collection  $ventas  Ventas del turno con su cajero.
     * @param  Collection  $retiros  Retiros del turno con su usuario.
     * @return array<int, array{tipo: string, hora: string, descripcion: string, monto: float, usuario: string|null}>
     */
    private function listarMovimientos(
        ?AperturaCaja $apertura,
        ?CierreCaja $cierre,
        $ventas,
        $retiros,
    ): array {
        $movimientos = collect();

        if ($apertura) {
            $movimientos->push($this->movimiento(
                'apertura',
                $apertura->created_at,
                'Apertura del turno (saldo inicial)',
                (float) $apertura->saldo_inicial,
                $apertura->usuario?->name,
            ));
        }

        foreach ($ventas as $venta) {
            $movimientos->push($this->movimiento(
                'venta',
                $venta->created_at,
                "Venta #{$venta->id} · Comanda #{$venta->comanda_id} · ".ucfirst($venta->metodo_pago),
                (float) $venta->total,
                $venta->usuario?->name,
                $venta->metodo_pago,
            ));
        }

        foreach ($retiros as $retiro) {
            $movimientos->push($this->movimiento(
                'retiro',
                $retiro->created_at,
                "Retiro: {$retiro->motivo}",
                (float) $retiro->monto,
                $retiro->usuario?->name,
            ));
        }

        if ($cierre) {
            $movimientos->push($this->movimiento(
                'cierre',
                $cierre->created_at,
                'Cierre del turno (saldo final contado)',
                (float) $cierre->saldo_final,
                $cierre->usuario?->name,
            ));
        }

        return $movimientos->sortBy('hora')->values()->all();
    }

    /**
     * Da forma uniforme a un renglón de la lista de movimientos.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-11-18
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @param  string  $tipo  apertura, venta, retiro o cierre.
     * @param  Carbon  $momento  Fecha y hora del movimiento.
     * @param  string  $descripcion  Texto legible del movimiento.
     * @param  float  $monto  Monto positivo del movimiento.
     * @param  string|null  $usuario  Nombre de quien lo registró.
     * @param  string|null  $metodoPago  Método de pago, solo para ventas.
     * @return array Renglón del movimiento.
     */
    private function movimiento(
        string $tipo,
        Carbon $momento,
        string $descripcion,
        float $monto,
        ?string $usuario,
        ?string $metodoPago = null,
    ): array {
        return [
            'tipo' => $tipo,
            'hora' => $momento->toIso8601String(),
            'descripcion' => $descripcion,
            'monto' => round($monto, 2),
            'usuario' => $usuario,
            'metodo_pago' => $metodoPago,
        ];
    }
}
