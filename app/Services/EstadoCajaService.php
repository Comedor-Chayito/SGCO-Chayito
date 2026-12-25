<?php

namespace App\Services;

use App\Models\AperturaCaja;
use App\Models\CierreCaja;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class EstadoCajaService
{
    /**
     * Devuelve el turno de caja abierto (apertura sin cierre), de cualquier fecha.
     * Solo hay una gaveta: a lo sumo un turno está abierto a la vez.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @return AperturaCaja|null Turno abierto con su cajera, o null si no hay ninguno.
     */
    public function turnoAbierto(): ?AperturaCaja
    {
        $turno = AperturaCaja::with('usuario:id,name')
            ->whereDoesntHave('cierre')
            ->latest('id')
            ->first();

        // De la cajera solo interesa el nombre; sin rol ni permisos en la respuesta
        $turno?->usuario?->setAppends([]);

        return $turno;
    }

    /**
     * Bloquea y devuelve el turno abierto dentro de la transacción en curso, para que un
     * cobro, un retiro y el cierre del mismo turno no se crucen. Las lecturas son de
     * bloqueo para ver el último estado confirmado aunque otra transacción acabe de cerrar.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @return AperturaCaja|null Turno abierto bloqueado, o null si no hay ninguno.
     */
    public function bloquearTurnoAbierto(): ?AperturaCaja
    {
        $turno = AperturaCaja::whereDoesntHave('cierre')
            ->latest('id')
            ->lockForUpdate()
            ->first();

        // Otra transacción pudo cerrarlo mientras se esperaba el bloqueo
        if ($turno && CierreCaja::where('apertura_caja_id', $turno->id)->lockForUpdate()->exists()) {
            return null;
        }

        return $turno;
    }

    /**
     * Exige un turno de caja abierto hoy antes de mover dinero (cobros y retiros) y lo
     * devuelve bloqueado, para ligarle el movimiento. Debe llamarse dentro de la transacción.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @return AperturaCaja Turno abierto de hoy.
     *
     * @throws ValidationException Si el día ya se cerró, no hay turno abierto o el abierto es de otro día.
     */
    public function asegurarAbierta(): AperturaCaja
    {
        $this->asegurarNoCerrada();

        $turno = $this->bloquearTurnoAbierto();

        if (! $turno) {
            throw ValidationException::withMessages([
                'caja' => 'No hay un turno de caja abierto. Registra la apertura de tu turno antes de continuar.',
            ]);
        }

        if ($turno->fecha->toDateString() !== today()->toDateString()) {
            throw ValidationException::withMessages([
                'caja' => "Quedó abierto el turno del {$turno->fecha->toDateString()}. Ciérralo antes de continuar.",
            ]);
        }

        return $turno;
    }

    /**
     * Exige que el día no tenga cierre del día registrado. Se usa al tomar comandas, que
     * pueden registrarse entre turnos o antes de la primera apertura y cobrarse después.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-001 / US-POS-04
     *
     * @param  string|null  $fecha  Día comercial (YYYY-MM-DD); por defecto hoy.
     * @return void
     *
     * @throws ValidationException Si el último turno del día ya se cerró.
     */
    public function asegurarNoCerrada(?string $fecha = null): void
    {
        if ($this->diaCerrado($fecha)) {
            throw ValidationException::withMessages([
                'caja' => 'La caja de hoy ya fue cerrada; no se admiten más operaciones.',
            ]);
        }
    }

    /**
     * Indica si el día ya tiene registrado el cierre de su último turno.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @param  string|null  $fecha  Día comercial (YYYY-MM-DD); por defecto hoy.
     * @return bool true si el día está cerrado.
     */
    public function diaCerrado(?string $fecha = null): bool
    {
        return CierreCaja::whereDate('fecha', $this->normalizarFecha($fecha))
            ->where('es_cierre_dia', true)
            ->exists();
    }

    /**
     * Devuelve el último cierre de turno registrado en un día: de él sale el efectivo que
     * la cajera saliente dejó en la gaveta y con el que se compara la siguiente apertura.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @param  string|null  $fecha  Día comercial (YYYY-MM-DD); por defecto hoy.
     * @return CierreCaja|null Último cierre del día con quien lo registró, o null.
     */
    public function ultimoCierreDelDia(?string $fecha = null): ?CierreCaja
    {
        $cierre = CierreCaja::with('usuario:id,name')
            ->whereDate('fecha', $this->normalizarFecha($fecha))
            ->latest('id')
            ->first();

        $cierre?->usuario?->setAppends([]);

        return $cierre;
    }

    /**
     * Convierte la fecha recibida al día comercial en formato YYYY-MM-DD.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-11-18
     *
     * @módulo POS – RF-POS-002 / US-POS-04
     *
     * @param  string|null  $fecha  Fecha en cualquier formato reconocible o null para hoy.
     * @return string Fecha normalizada.
     */
    private function normalizarFecha(?string $fecha): string
    {
        return $fecha === null ? today()->toDateString() : Carbon::parse($fecha)->toDateString();
    }
}
