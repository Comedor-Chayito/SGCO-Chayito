<?php

namespace App\Services;

use App\Models\CategoriaPlatillo;
use Illuminate\Database\Eloquent\Collection;

class CategoriaPlatilloService
{
    /**
     * Lista todas las categorías en el orden en que aparecen en el POS, con cuántos platillos tienen.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @return Collection<int, CategoriaPlatillo>
     */
    public function listarTodas(): Collection
    {
        return CategoriaPlatillo::query()
            ->withCount('platillos')
            ->orderBy('orden')
            ->orderBy('nombre')
            ->get();
    }

    /**
     * Crea una categoría activa. Sin orden explícito queda al final.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @param  array<string, mixed>  $datos  Datos validados: nombre, seccion y orden opcional.
     * @return CategoriaPlatillo La categoría creada.
     */
    public function crear(array $datos): CategoriaPlatillo
    {
        $categoria = CategoriaPlatillo::create([
            'nombre' => trim($datos['nombre']),
            'seccion' => $datos['seccion'],
            'orden' => $datos['orden'] ?? ((int) CategoriaPlatillo::max('orden') + 1),
            'activa' => true,
        ]);

        return $categoria->refresh()->loadCount('platillos');
    }

    /**
     * Cambia nombre, sección u orden. Cambiar la sección mueve sus platillos de lugar en el POS.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @param  CategoriaPlatillo  $categoria  Categoría a modificar.
     * @param  array<string, mixed>  $datos  Datos validados.
     * @return CategoriaPlatillo La categoría actualizada.
     */
    public function actualizar(CategoriaPlatillo $categoria, array $datos): CategoriaPlatillo
    {
        $categoria->update([
            'nombre' => trim($datos['nombre']),
            'seccion' => $datos['seccion'],
            'orden' => $datos['orden'] ?? $categoria->orden,
        ]);

        return $categoria->refresh()->loadCount('platillos');
    }

    /**
     * Activa o desactiva una categoría. Desactivada no se ofrece al crear o editar platillos;
     * los platillos que ya la tienen la conservan y siguen en el POS.
     *
     * @autor  manuelmv15
     *
     * @fecha  2026-12-25
     *
     * @módulo Administración – US-ADM-03
     *
     * @param  CategoriaPlatillo  $categoria  Categoría a alternar.
     * @return CategoriaPlatillo La categoría con su nuevo estado.
     */
    public function alternarActiva(CategoriaPlatillo $categoria): CategoriaPlatillo
    {
        $categoria->update(['activa' => ! $categoria->activa]);

        return $categoria->refresh()->loadCount('platillos');
    }
}
