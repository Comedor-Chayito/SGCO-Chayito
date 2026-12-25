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
