<?php

namespace Database\Seeders;

use App\Models\Egreso;
use App\Models\SubcategoriaEgreso;
use App\Models\User;
use App\Services\EgresoService;
use Illuminate\Database\Seeder;

/**
 * Datos de prueba del Cuadrante 2 (pruebas de integración y E2E).
 * Reúne los seeders oficiales y agrega facturas de ejemplo para el flujo contable.
 * Todos los datos son ficticios: ningún proveedor ni empleado es real.
 *
 * @autor  Cristian Alexis Ventura Ventura
 *
 * @fecha  2026-11-29
 *
 * @módulo Plan de pruebas – CC-180 (B4 Cuadrante 2)
 */
class PruebasIntegracionSeeder extends Seeder
{
    /**
     * Facturas de ejemplo: [subcategoría, proveedor, comprobante, monto total con IVA].
     */
    public const FACTURAS_EJEMPLO = [
        ['Aves', 'Proveedor de prueba A', 'CCF-PRUEBA-0001', 113.00],
        ['Verduras y frutas', 'Proveedor de prueba B', 'CCF-PRUEBA-0002', 56.50],
        ['Lácteos', 'Proveedor de prueba C', 'CCF-PRUEBA-0003', 22.60],
    ];

    /**
     * Siembra usuarios de cada rol, mesas, platillos, insumos con recetas,
     * subcategorías de egreso y facturas de ejemplo del día.
     *
     * @autor  Cristian Alexis Ventura Ventura
     *
     * @fecha  2026-11-29
     *
     * @módulo Plan de pruebas – CC-180
     *
     * @return void
     */
    public function run(): void
    {
        // Usuarios de cada rol (administrador, socio, cajero, mesero, cocinero/a, contadora)
        $this->call(RolePermissionSeeder::class);

        // Mesas y platillos del menú; insumos con recetas; catálogo de egresos
        $this->call(PosSeeder::class);
        $this->call(InventarioSeeder::class);
        $this->call(SubcategoriaEgresoSeeder::class);

        $this->sembrarFacturasEjemplo();
    }

    /**
     * Registra las facturas de ejemplo con el servicio real, para que lleven
     * correlativo y desglose de IVA igual que una captura de la contadora.
     * No duplica una factura que ya exista.
     *
     * @autor  Cristian Alexis Ventura Ventura
     *
     * @fecha  2026-11-29
     *
     * @módulo Plan de pruebas – CC-180 / RF-CON-005
     *
     * @return void
     */
    private function sembrarFacturasEjemplo(): void
    {
        $contadora = User::where('email', 'contadora@sgco-chayito.local')->firstOrFail();
        $egresoService = app(EgresoService::class);

        foreach (self::FACTURAS_EJEMPLO as [$subcategoria, $proveedor, $comprobante, $montoTotal]) {
            $existe = Egreso::where('proveedor', $proveedor)
                ->where('numero_comprobante', $comprobante)
                ->exists();

            if ($existe) {
                continue;
            }

            $egresoService->registrar([
                'subcategoria_egreso_id' => SubcategoriaEgreso::where('nombre', $subcategoria)->value('id'),
                'proveedor' => $proveedor,
                'numero_comprobante' => $comprobante,
                'fecha_comprobante' => today()->toDateString(),
                'monto_total' => $montoTotal,
                'descripcion' => 'Factura de ejemplo para pruebas de integración',
            ], $contadora);
        }
    }
}
