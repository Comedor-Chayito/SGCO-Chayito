<?php

namespace App\Services;

use App\Models\CierreCaja;
use App\Models\Comanda;
use App\Models\RetiroParcial;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class CierreCajaService
{
    /**
     * Relaciones que acompañan a un cierre en el reporte: quién cerró y quién abrió el turno.
     */
    private const RELACIONES_REPORTE = [
        'usuario:id,name',
        'apertura:id,usuario_id,created_at',
        'apertura.usuario:id,name',
    ];

    /**
     * Roles que pueden cerrar el turno de otra cajera (por ejemplo, si ella ya se fue).
     */
    private const ROLES_CIERRAN_CUALQUIER_TURNO = ['administrador', 'socio'];

    /**
     * Inicializa el servicio con la auditoría y la consulta del estado de caja inyectadas.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @param  AuditoriaService  $auditoriaService  Servicio para registrar la bitácora de auditoría.
     * @param  EstadoCajaService  $estadoCajaService  Servicio que sabe qué turno está abierto.
     */
    public function __construct(
        private readonly AuditoriaService $auditoriaService,
        private readonly EstadoCajaService $estadoCajaService,
    ) {}

    /**
     * Cierra el turno de caja abierto: consolida sus ventas y retiros y calcula el cuadre.
     * Cada cajera responde solo por su turno; las cuentas que siguen abiertas pasan al
     * siguiente, salvo en el cierre del día, que exige que no quede ninguna sin cobrar.
     * La bitácora es inalterable una vez creada.
     *
     * Fórmula: Venta del Día = (Suma de Retiros + Saldo Final) − Saldo Inicial, aplicada al turno.
     * Diferencia: venta_del_dia − total_ventas_efectivo, que equivale a efectivo contado menos
     * efectivo esperado en caja (positivo = sobrante, negativo = faltante).
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @param  array  $datos  Datos validados: saldo_final, observaciones, es_cierre_dia.
     * @param  User  $usuario  Cajera que abrió el turno, o administrador/socio.
     * @return CierreCaja Cierre con quien lo registró y el turno que cierra.
     *
     * @throws ValidationException Si no hay turno abierto o, en el cierre del día, quedan comandas abiertas.
     * @throws AccessDeniedHttpException Si quien cierra no abrió el turno ni es administrador o socio.
     * @throws \Throwable Si falla la transacción en base de datos.
     */
    public function cerrar(array $datos, User $usuario): CierreCaja
    {
        $cierre = DB::transaction(function () use ($datos, $usuario) {
            $turno = $this->estadoCajaService->bloquearTurnoAbierto();

            if (! $turno) {
                throw ValidationException::withMessages([
                    'caja' => 'No hay un turno de caja abierto para cerrar.',
                ]);
            }

            $abrioElTurno = (int) $turno->usuario_id === $usuario->id;

            if (! $abrioElTurno && ! $usuario->hasAnyRole(self::ROLES_CIERRAN_CUALQUIER_TURNO)) {
                throw new AccessDeniedHttpException(
                    'Solo la cajera que abrió el turno o un administrador puede cerrarlo.'
                );
            }

            $esCierreDia = (bool) ($datos['es_cierre_dia'] ?? false);

            if ($esCierreDia) {
                $this->asegurarSinComandasAbiertas($turno->fecha->copy()->endOfDay());
            }

            // Ventas del turno por método de pago: las cobró esta cajera, sin importar la hora
            $ventasPorMetodo = Venta::where('apertura_caja_id', $turno->id)
                ->selectRaw('metodo_pago, SUM(total) as total_metodo')
                ->groupBy('metodo_pago')
                ->pluck('total_metodo', 'metodo_pago');

            $totalVentasEfectivo = round((float) ($ventasPorMetodo['efectivo'] ?? 0), 2);
            $totalVentasTarjeta = round((float) ($ventasPorMetodo['tarjeta'] ?? 0), 2);
            $totalVentasTransferencia = round((float) ($ventasPorMetodo['transferencia'] ?? 0), 2);

            $totalRetiros = round(
                (float) RetiroParcial::where('apertura_caja_id', $turno->id)->sum('monto'),
                2
            );

            // El saldo inicial es el contado al abrir el turno (CC-39), no uno digitado al cerrar
            $saldoInicial = round((float) $turno->saldo_inicial, 2);
            $saldoFinal = round((float) $datos['saldo_final'], 2);

            // Fórmula del negocio (CLAUDE.md §8)
            $ventaDelDia = round(($totalRetiros + $saldoFinal) - $saldoInicial, 2);

            // Contado menos esperado: sobrante positivo, faltante negativo
            $diferencia = round($ventaDelDia - $totalVentasEfectivo, 2);

            $cierre = CierreCaja::create([
                'usuario_id' => $usuario->id,
                'apertura_caja_id' => $turno->id,
                'fecha' => $turno->fecha->toDateString(),
                'es_cierre_dia' => $esCierreDia,
                'saldo_inicial' => $saldoInicial,
                'total_ventas_efectivo' => $totalVentasEfectivo,
                'total_ventas_tarjeta' => $totalVentasTarjeta,
                'total_ventas_transferencia' => $totalVentasTransferencia,
                'total_retiros' => $totalRetiros,
                'saldo_final' => $saldoFinal,
                'venta_del_dia' => $ventaDelDia,
                'diferencia' => $diferencia,
                'observaciones' => $datos['observaciones'] ?? null,
            ]);

            // Registrar en la bitácora de auditoría
            $this->auditoriaService->registrar(
                'cierre_caja',
                $cierre,
                null,
                $cierre->toArray(),
            );

            return $cierre;
        });

        return $this->soloNombresDeUsuario($cierre->load(self::RELACIONES_REPORTE));
    }

    /**
     * Lista los cierres de turno de una fecha, del primero al último del día.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @param  string  $fecha  Fecha en formato Y-m-d.
     * @return Collection<int, CierreCaja> Cierres del día con quien cerró y el turno; vacía si no hay.
     */
    public function cierresDelDia(string $fecha): Collection
    {
        return CierreCaja::with(self::RELACIONES_REPORTE)
            ->whereDate('fecha', $fecha)
            ->orderBy('id')
            ->get()
            ->each(fn (CierreCaja $cierre) => $this->soloNombresDeUsuario($cierre));
    }

    /**
     * Lista el historial de cierres de turno paginado, del más reciente al más antiguo.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @param  int  $porPagina  Cantidad de registros por página.
     * @return LengthAwarePaginator Colección paginada de cierres.
     */
    public function listarCierres(int $porPagina = 15): LengthAwarePaginator
    {
        $cierres = CierreCaja::with(self::RELACIONES_REPORTE)
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->paginate($porPagina);

        $cierres->getCollection()->each(fn (CierreCaja $cierre) => $this->soloNombresDeUsuario($cierre));

        return $cierres;
    }

    /**
     * Impide el cierre del día mientras existan comandas registradas hasta el final del día
     * que no se han cobrado ni cancelado: esas ventas quedarían fuera del cuadre.
     * Incluye comandas de días anteriores que quedaron abiertas. Los cierres de turno
     * intermedios no la aplican: esas cuentas las cobra la cajera siguiente.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-11-18
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @param  Carbon  $finDia  Último instante del día que se cierra.
     * @return void
     *
     * @throws ValidationException Si hay comandas pendientes, en preparación o listas.
     */
    private function asegurarSinComandasAbiertas(Carbon $finDia): void
    {
        $abiertas = Comanda::whereIn('estado', ['pendiente', 'en_preparacion', 'lista'])
            ->where('created_at', '<=', $finDia)
            ->orderBy('id')
            ->pluck('id');

        if ($abiertas->isEmpty()) {
            return;
        }

        $numeros = $abiertas->map(fn (int $id) => "#{$id}")->implode(', ');

        throw ValidationException::withMessages([
            'caja' => "Hay comandas sin cobrar: {$numeros}. Cóbralas o cancélalas antes del cierre del día.",
        ]);
    }

    /**
     * Deja en los usuarios del cierre (quién cerró y quién abrió) solo su id y nombre,
     * sin roles ni permisos.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @param  CierreCaja  $cierre  Cierre con sus relaciones de reporte cargadas.
     * @return CierreCaja El mismo cierre, listo para serializar.
     */
    private function soloNombresDeUsuario(CierreCaja $cierre): CierreCaja
    {
        $cierre->usuario?->setAppends([]);
        $cierre->apertura?->usuario?->setAppends([]);

        return $cierre;
    }
}
