import api from '@/services/api.js';

/**
 * Servicio HTTP del menú del día: cocina y administración marcan qué platillos se ofrecen hoy.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Inventario – US-ADM-03 / CC-106
 */

/**
 * Obtiene todos los platillos con su disponibilidad y categoría, en el orden del POS.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Inventario – US-ADM-03 / CC-106
 *
 * @returns {Promise<Array>} Platillos con id, nombre, precio_unitario, disponible y categoria.
 */
export async function obtenerMenuDelDia() {
  const respuesta = await api.get('/menu-del-dia');
  return respuesta.data.data;
}

/**
 * Mete o saca un platillo del menú del día.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Inventario – US-ADM-03 / CC-106
 *
 * @param   {number}  idPlatillo Identificador del platillo.
 * @param   {boolean} disponible true para ofrecerlo hoy, false para sacarlo.
 * @returns {Promise<Object>} Platillo actualizado.
 */
export async function cambiarDisponibilidad(idPlatillo, disponible) {
  const respuesta = await api.patch(`/platillos/${idPlatillo}/disponibilidad`, { disponible });
  return respuesta.data.data;
}
