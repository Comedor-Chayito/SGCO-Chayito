import api from '@/services/api.js';

/**
 * Servicio HTTP de la producción por lote de cocina.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Inventario – RF-INV-003
 */

/**
 * Obtiene los lotes registrados hoy, los más recientes primero.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Inventario – RF-INV-003
 *
 * @returns {Promise<Array>} Lotes con platillo, porciones, usuario y consumos.
 */
export async function obtenerProduccionDelDia() {
  const respuesta = await api.get('/producciones-cocina');
  return respuesta.data.data;
}

/**
 * Registra un lote; el servidor descuenta la receta del inventario de Cocina.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Inventario – RF-INV-003
 *
 * @param   {number} idPlatillo Platillo preparado.
 * @param   {number} porciones  Porciones preparadas.
 * @returns {Promise<Object>} Respuesta { message, data } con el lote registrado.
 */
export async function registrarLote(idPlatillo, porciones) {
  const respuesta = await api.post('/producciones-cocina', {
    platillo_id: idPlatillo,
    porciones,
  });
  return respuesta.data;
}

/**
 * Obtiene el resumen de hoy por platillo: producidas, vendidas, merma y sin cuadrar.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Inventario – RF-INV-003
 *
 * @returns {Promise<Array>} Filas { platillo_id, nombre, producidas, vendidas, merma, sin_cuadrar }.
 */
export async function obtenerResumenDelDia() {
  const respuesta = await api.get('/producciones-cocina/resumen');
  return respuesta.data.data;
}

/**
 * Registra o corrige la merma de hoy de un platillo.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Inventario – RF-INV-003
 *
 * @param   {number} idPlatillo Platillo del que sobraron porciones.
 * @param   {number} porciones  Porciones que sobraron.
 * @returns {Promise<Object>} Respuesta { message, data } con la merma guardada.
 */
export async function registrarMerma(idPlatillo, porciones) {
  const respuesta = await api.put('/mermas-cocina', { platillo_id: idPlatillo, porciones });
  return respuesta.data;
}

/**
 * Obtiene lo que tiene el inventario de Cocina para producir.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Inventario – RF-INV-003 / RF-INV-004
 *
 * @returns {Promise<Array>} Filas { insumo_id, nombre, unidad_medida, stock_actual }.
 */
export async function obtenerExistenciasCocina() {
  const respuesta = await api.get('/existencias-cocina');
  return respuesta.data.data;
}
