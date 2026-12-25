<?php

namespace App\Services;

use App\Models\AperturaCaja;
use App\Models\CierreCaja;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AperturaCajaService
{
    /**
     * Inicializa el servicio con la auditoría y la consulta del estado de caja inyectadas.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04 (CC-39)
     *
     * @param  AuditoriaService  $auditoriaService  Servicio para registrar bitácora de auditoría.
     * @param  EstadoCajaService  $estadoCajaService  Servicio que sabe qué turno está abierto.
     */
    public function __construct(
        private readonly AuditoriaService $auditoriaService,
        private readonly EstadoCajaService $estadoCajaService,
    ) {}

    /**
     * Abre el turno de una cajera con el saldo inicial contado por denominación.
     * Un día admite varios turnos, pero solo uno abierto a la vez, y ninguno después del
     * cierre del día. La bitácora generada es inalterable.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04 (CC-39)
     *
     * @param  array  $datos  Datos validados: fecha (opcional), denominaciones, observaciones.
     * @param  int  $usuarioId  ID de la cajera o administrador que abre el turno.
     * @return AperturaCaja Turno creado con su cajera y el saldo que dejó el turno anterior.
     *
     * @throws ValidationException Si el día ya se cerró o hay otro turno abierto.
     * @throws \Throwable Si falla la transacción en base de datos.
     */
    public function abrirCaja(array $datos, int $usuarioId): AperturaCaja
    {
        $fecha = isset($datos['fecha']) ? Carbon::parse($datos['fecha'])->toDateString() : today()->toDateString();

        if ($this->estadoCajaService->diaCerrado($fecha)) {
            throw ValidationException::withMessages([
                'caja' => 'La caja de esta fecha ya fue cerrada; no se puede abrir otro turno.',
            ]);
        }

        $turnoAbierto = $this->estadoCajaService->turnoAbierto();

        if ($turnoAbierto) {
            $hora = $turnoAbierto->created_at->format('H:i');
            $cajera = $turnoAbierto->usuario?->name ?? 'otra cajera';

            throw ValidationException::withMessages([
                'caja' => "Ya hay un turno abierto de {$cajera} desde las {$hora}. Debe cerrarse antes de abrir otro.",
            ]);
        }

        $apertura = DB::transaction(function () use ($datos, $fecha, $usuarioId) {
            $totalSaldoInicial = 0.00;
            $denominacionesDetalle = [];

            foreach ($datos['denominaciones'] as $item) {
                $denominacion = round((float) $item['denominacion'], 2);
                $cantidad = (int) $item['cantidad'];
                $subtotal = round($denominacion * $cantidad, 2);

                $totalSaldoInicial += $subtotal;

                $denominacionesDetalle[] = [
                    'denominacion' => $denominacion,
                    'tipo' => $item['tipo'],
                    'cantidad' => $cantidad,
                    'subtotal' => $subtotal,
                ];
            }

            $apertura = AperturaCaja::create([
                'usuario_id' => $usuarioId,
                'fecha' => $fecha,
                'saldo_inicial' => round($totalSaldoInicial, 2),
                'denominaciones' => $denominacionesDetalle,
                'observaciones' => $datos['observaciones'] ?? null,
            ]);

            $this->auditoriaService->registrar(
                'apertura_caja',
                $apertura,
                null,
                $apertura->toArray()
            );

            return $apertura;
        });

        $apertura->load('usuario:id,name');
        $apertura->usuario?->setAppends([]);

        return $this->conSaldoDelTurnoAnterior($apertura);
    }

    /**
     * Describe el estado de la caja para la pantalla de la cajera: el turno abierto (si lo
     * hay), si el día ya se cerró y lo que dejó en la gaveta el último turno cerrado del día.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04 (CC-39)
     *
     * @param  string|null  $fecha  Día comercial en formato Y-m-d (por defecto hoy).
     * @return array{fecha: string, turno: AperturaCaja|null, dia_cerrado: bool, turno_anterior: array|null}
     */
    public function estadoDelTurno(?string $fecha = null): array
    {
        $dia = $fecha ?? today()->toDateString();
        $turno = $this->estadoCajaService->turnoAbierto();

        return [
            'fecha' => $dia,
            'turno' => $turno ? $this->conSaldoDelTurnoAnterior($turno) : null,
            'dia_cerrado' => $this->estadoCajaService->diaCerrado($dia),
            'turno_anterior' => $this->resumirCierre($this->estadoCajaService->ultimoCierreDelDia($dia)),
        ];
    }

    /**
     * Agrega al turno el saldo final contado por la cajera anterior del mismo día, para que
     * la entrante vea si su conteo coincide. Es null en el primer turno del día.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04 (CC-39)
     *
     * @param  AperturaCaja  $turno  Turno abierto.
     * @return AperturaCaja El mismo turno con 'saldo_turno_anterior'.
     */
    private function conSaldoDelTurnoAnterior(AperturaCaja $turno): AperturaCaja
    {
        $saldoAnterior = CierreCaja::whereDate('fecha', $turno->fecha)
            ->where('apertura_caja_id', '<', $turno->id)
            ->latest('id')
            ->value('saldo_final');

        return $turno->setAttribute(
            'saldo_turno_anterior',
            $saldoAnterior === null ? null : round((float) $saldoAnterior, 2)
        );
    }

    /**
     * Reduce un cierre a lo que la cajera entrante necesita ver de él.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04 (CC-39)
     *
     * @param  CierreCaja|null  $cierre  Último cierre del día.
     * @return array{saldo_final: float, cajera: string|null, cerrado_a: string}|null
     */
    private function resumirCierre(?CierreCaja $cierre): ?array
    {
        if (! $cierre) {
            return null;
        }

        return [
            'saldo_final' => round((float) $cierre->saldo_final, 2),
            'cajera' => $cierre->usuario?->name,
            'cerrado_a' => $cierre->created_at->toIso8601String(),
        ];
    }
}
