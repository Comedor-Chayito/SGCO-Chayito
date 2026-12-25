<?php

namespace App\Services;

use App\Models\RetiroParcial;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RetiroService
{
    /**
     * Inicializa el servicio con el registro de auditoría y la verificación de caja inyectados.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-10-14
     *
     * @módulo POS – US-POS-03 / RF-POS-002 (CC-37)
     *
     * @param  AuditoriaService  $auditoriaService  Servicio de bitácora de auditoría.
     * @param  EstadoCajaService  $estadoCajaService  Servicio que valida apertura y cierre de caja.
     */
    public function __construct(
        private readonly AuditoriaService $auditoriaService,
        private readonly EstadoCajaService $estadoCajaService,
    ) {}

    /**
     * Registra un retiro parcial de efectivo en el turno abierto de la caja.
     * Sin turno abierto no hay efectivo que retirar, y un turno cerrado ya consolidó sus
     * retiros: el retiro queda ligado al turno del que sale el dinero.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – US-POS-03 / RF-POS-002 (CC-37)
     *
     * @param  array  $datos  Datos validados: monto y motivo.
     * @param  User  $usuario  Cajero o administrador que realiza el retiro.
     * @return RetiroParcial Retiro creado con el usuario cargado.
     *
     * @throws ValidationException Si no hay turno de caja abierto hoy o el día ya se cerró.
     * @throws \Throwable Si falla la transacción en base de datos.
     */
    public function registrar(array $datos, User $usuario): RetiroParcial
    {
        return DB::transaction(function () use ($datos, $usuario) {
            $turno = $this->estadoCajaService->asegurarAbierta();

            $retiro = RetiroParcial::create([
                'usuario_id' => $usuario->id,
                'apertura_caja_id' => $turno->id,
                'monto' => round((float) $datos['monto'], 2),
                'motivo' => trim($datos['motivo']),
            ]);

            $this->auditoriaService->registrar('retiro_registrado', $retiro, null, $retiro->toArray());

            return $retiro->load('usuario:id,name');
        });
    }

    /**
     * Lista los retiros del turno abierto, de cualquier usuario, del más reciente al más
     * antiguo. Son los mismos que restará su cierre. Sin turno abierto la lista está vacía.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo POS – US-POS-03 / RF-POS-002 (CC-37)
     *
     * @return Collection<int, RetiroParcial> Retiros con el id y nombre de quien los registró.
     */
    public function listarDelTurno(): Collection
    {
        $turno = $this->estadoCajaService->turnoAbierto();

        if (! $turno) {
            return new Collection;
        }

        $retiros = RetiroParcial::with('usuario:id,name')
            ->where('apertura_caja_id', $turno->id)
            ->latest()
            ->get();

        // Del usuario solo interesa el nombre; sin rol ni permisos en la respuesta
        $retiros->each(fn (RetiroParcial $retiro) => $retiro->usuario?->setAppends([]));

        return $retiros;
    }
}
