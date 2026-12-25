<?php

namespace App\Services;

use App\Models\ExistenciaAreaOperativa;
use App\Models\Platillo;
use App\Models\ProduccionCocina;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProduccionCocinaService
{
    /** Escala de trabajo: las existencias se guardan con 6 decimales y se suman en millonésimos. */
    private const ESCALA = 1000000;

    /**
     * Inicializa el servicio con la conversión de porciones de receta a unidad de bodega.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @param  RecetaService  $recetaService  Convierte la porción de receta a la unidad del insumo.
     */
    public function __construct(private readonly RecetaService $recetaService) {}

    /**
     * Registra un lote del menú del día: multiplica la porción de receta por las porciones
     * preparadas y lo descuenta del inventario operativo de Cocina. Si algún insumo no
     * alcanza, rechaza el lote completo y no descuenta nada.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @param  int  $platilloId  Platillo preparado.
     * @param  int  $porciones  Porciones preparadas en el lote.
     * @param  int  $usuarioId  Usuario de cocina que registra.
     * @return ProduccionCocina El lote con platillo, usuario y consumos cargados.
     *
     * @throws ValidationException Si el platillo no tiene receta o falta algún insumo en Cocina.
     */
    public function registrar(int $platilloId, int $porciones, int $usuarioId): ProduccionCocina
    {
        return DB::transaction(function () use ($platilloId, $porciones, $usuarioId) {
            $platillo = Platillo::with('recetas.insumo')->findOrFail($platilloId);
            $consumos = $this->calcularConsumos($platillo, $porciones);

            $existencias = ExistenciaAreaOperativa::query()
                ->where('area', ExistenciaAreaOperativa::AREA_COCINA)
                ->whereIn('insumo_id', array_keys($consumos))
                ->orderBy('insumo_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('insumo_id');

            $this->asegurarExistencias($consumos, $existencias);

            $produccion = ProduccionCocina::create([
                'platillo_id' => $platillo->id,
                'usuario_id' => $usuarioId,
                'porciones' => $porciones,
                'fecha' => today()->toDateString(),
            ]);

            foreach ($consumos as $insumoId => $consumo) {
                $existencia = $existencias->get($insumoId);
                $saldo = $this->aEscala($existencia->stock_actual) - $consumo['cantidad'];
                $existencia->update(['stock_actual' => $this->deEscala($saldo)]);

                $produccion->consumos()->create([
                    'insumo_id' => $insumoId,
                    'cantidad' => $this->deEscala($consumo['cantidad']),
                ]);
            }

            return $produccion->load([
                'platillo:id,nombre',
                'usuario:id,name',
                'consumos.insumo:id,nombre,unidad_medida',
            ]);
        });
    }

    /**
     * Lista los lotes de una fecha, los más recientes primero.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @param  string|null  $fecha  Fecha Y-m-d; por defecto hoy.
     * @return Collection<int, ProduccionCocina>
     */
    public function listarDelDia(?string $fecha = null): Collection
    {
        return ProduccionCocina::query()
            ->with(['platillo:id,nombre', 'usuario:id,name', 'consumos.insumo:id,nombre,unidad_medida'])
            ->whereDate('fecha', $fecha ?? today()->toDateString())
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Calcula lo que consume el lote por insumo, en millonésimos de la unidad de bodega.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @param  Platillo  $platillo  Platillo con recetas e insumos cargados.
     * @param  int  $porciones  Porciones preparadas.
     * @return array<int, array{nombre: string, unidad: string, cantidad: int}> Consumo por insumo_id.
     *
     * @throws ValidationException Si el platillo no tiene receta.
     */
    private function calcularConsumos(Platillo $platillo, int $porciones): array
    {
        $consumos = [];

        foreach ($platillo->recetas as $receta) {
            if (! $receta->insumo) {
                continue;
            }

            $cantidad = $this->aEscala($this->recetaService->descuentoEnBase($receta, $porciones));
            $consumos[$receta->insumo_id] ??= [
                'nombre' => $receta->insumo->nombre,
                'unidad' => $receta->insumo->unidad_medida,
                'cantidad' => 0,
            ];
            $consumos[$receta->insumo_id]['cantidad'] += $cantidad;
        }

        $consumos = array_filter($consumos, fn (array $consumo) => $consumo['cantidad'] > 0);

        if ($consumos === []) {
            throw ValidationException::withMessages([
                'platillo_id' => "{$platillo->nombre} no tiene receta. Regístrala en Inventario antes de producir.",
            ]);
        }

        return $consumos;
    }

    /**
     * Verifica que Cocina tenga cada insumo del lote; si no, rechaza listando todos los faltantes.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @param  array<int, array{nombre: string, unidad: string, cantidad: int}>  $consumos  Consumo por insumo.
     * @param  \Illuminate\Support\Collection<int, ExistenciaAreaOperativa>  $existencias  Existencias bloqueadas.
     * @return void
     *
     * @throws ValidationException Si algún insumo no alcanza.
     */
    private function asegurarExistencias(array $consumos, \Illuminate\Support\Collection $existencias): void
    {
        $faltantes = [];

        foreach ($consumos as $insumoId => $consumo) {
            $disponible = $this->aEscala($existencias->get($insumoId)?->stock_actual ?? 0);

            if ($disponible < $consumo['cantidad']) {
                $faltantes[] = sprintf(
                    'Falta %s: el lote necesita %s %s y Cocina tiene %s %s. Pide una requisición.',
                    $consumo['nombre'],
                    $this->formatear($consumo['cantidad']),
                    $consumo['unidad'],
                    $this->formatear($disponible),
                    $consumo['unidad'],
                );
            }
        }

        if ($faltantes !== []) {
            throw ValidationException::withMessages(['porciones' => $faltantes]);
        }
    }

    /**
     * Convierte una cantidad decimal a millonésimos enteros para sumar sin perder precisión.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @param  float|int|string  $cantidad  Cantidad en la unidad de bodega.
     * @return int Cantidad en millonésimos.
     */
    private function aEscala(float|int|string $cantidad): int
    {
        return (int) round((float) $cantidad * self::ESCALA);
    }

    /**
     * Convierte millonésimos a texto decimal con 6 cifras, como se guarda en la base.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @param  int  $millonesimos  Cantidad en millonésimos.
     * @return string Ej. "1.250000".
     */
    private function deEscala(int $millonesimos): string
    {
        return number_format($millonesimos / self::ESCALA, 6, '.', '');
    }

    /**
     * Da formato legible a una cantidad en millonésimos, sin ceros sobrantes.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @param  int  $millonesimos  Cantidad en millonésimos.
     * @return string Ej. "1.25".
     */
    private function formatear(int $millonesimos): string
    {
        return rtrim(rtrim($this->deEscala($millonesimos), '0'), '.') ?: '0';
    }
}
