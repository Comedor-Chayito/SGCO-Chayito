<?php

namespace App\Services;

use App\Models\ComandaDetalle;
use App\Models\ExistenciaAreaOperativa;
use App\Models\MermaCocina;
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
     * Resume por platillo lo producido, lo vendido y la merma del día. Es informativo: no
     * bloquea ventas. Vendidas son las porciones de comandas del día no canceladas (cobradas
     * o abiertas), porque esa comida ya salió del buffet. "sin_cuadrar" es lo producido que
     * no aparece vendido ni como merma (negativo si se vendió más de lo registrado).
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @param  string|null  $fecha  Fecha Y-m-d; por defecto hoy.
     * @return array<int, array{platillo_id: int, nombre: string, producidas: int, vendidas: int,
     *                          merma: int, sin_cuadrar: int}>
     */
    public function resumenDelDia(?string $fecha = null): array
    {
        $dia = $fecha ?? today()->toDateString();

        $producidas = ProduccionCocina::query()
            ->whereDate('fecha', $dia)
            ->groupBy('platillo_id')
            ->selectRaw('platillo_id, SUM(porciones) AS total')
            ->pluck('total', 'platillo_id');

        $vendidas = ComandaDetalle::query()
            ->join('comandas', 'comandas.id', '=', 'comanda_detalles.comanda_id')
            ->where('comandas.estado', '!=', 'cancelada')
            ->whereDate('comandas.created_at', $dia)
            ->groupBy('comanda_detalles.platillo_id')
            ->selectRaw('comanda_detalles.platillo_id, SUM(comanda_detalles.cantidad) AS total')
            ->pluck('total', 'platillo_id');

        $mermas = MermaCocina::query()->whereDate('fecha', $dia)->pluck('porciones', 'platillo_id');

        $ids = $producidas->keys()->merge($vendidas->keys())->merge($mermas->keys())->unique();

        return Platillo::query()
            ->with('categoria:id,orden')
            ->whereIn('id', $ids)
            ->get(['id', 'nombre', 'categoria_platillo_id'])
            ->sortBy([
                fn ($a, $b) => ($a->categoria?->orden ?? PHP_INT_MAX) <=> ($b->categoria?->orden ?? PHP_INT_MAX),
                fn ($a, $b) => strcmp($a->nombre, $b->nombre),
            ])
            ->map(function (Platillo $platillo) use ($producidas, $vendidas, $mermas) {
                $producido = (int) ($producidas[$platillo->id] ?? 0);
                $vendido = (int) ($vendidas[$platillo->id] ?? 0);
                $merma = (int) ($mermas[$platillo->id] ?? 0);

                return [
                    'platillo_id' => $platillo->id,
                    'nombre' => $platillo->nombre,
                    'producidas' => $producido,
                    'vendidas' => $vendido,
                    'merma' => $merma,
                    'sin_cuadrar' => $producido - $vendido - $merma,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Registra o corrige la merma de hoy de un platillo (un registro por platillo y día).
     * No devuelve nada al inventario: es un dato para reportes.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003
     *
     * @param  int  $platilloId  Platillo del que sobraron porciones.
     * @param  int  $porciones  Porciones que sobraron (0 la deja en cero).
     * @param  int  $usuarioId  Usuario de cocina que la registra.
     * @return MermaCocina La merma guardada con su platillo.
     */
    public function registrarMerma(int $platilloId, int $porciones, int $usuarioId): MermaCocina
    {
        $merma = MermaCocina::updateOrCreate(
            ['fecha' => today()->toDateString(), 'platillo_id' => $platilloId],
            ['porciones' => $porciones, 'usuario_id' => $usuarioId],
        );

        return $merma->load('platillo:id,nombre');
    }

    /**
     * Lista lo que tiene el inventario operativo de Cocina para producir, por nombre de insumo.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Inventario – RF-INV-003 / RF-INV-004
     *
     * @return \Illuminate\Support\Collection<int, array{insumo_id: int, nombre: string, unidad_medida: string,
     *                                                 stock_actual: string}>
     */
    public function existenciasCocina(): \Illuminate\Support\Collection
    {
        return ExistenciaAreaOperativa::query()
            ->with('insumo:id,nombre,unidad_medida')
            ->where('area', ExistenciaAreaOperativa::AREA_COCINA)
            ->get()
            ->filter(fn (ExistenciaAreaOperativa $existencia) => $existencia->insumo !== null)
            ->sortBy(fn (ExistenciaAreaOperativa $existencia) => $existencia->insumo->nombre)
            ->map(fn (ExistenciaAreaOperativa $existencia) => [
                'insumo_id' => $existencia->insumo_id,
                'nombre' => $existencia->insumo->nombre,
                'unidad_medida' => $existencia->insumo->unidad_medida,
                'stock_actual' => $existencia->stock_actual,
            ])
            ->values();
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
