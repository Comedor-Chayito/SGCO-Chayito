import api from '@/services/api.js';

/**
 * Servicio HTTP del módulo POS.
 * Todas las llamadas al backend pasan por este módulo, nunca directamente desde componentes.
 *
 * @autor  Jeferson De La Cruz
 * @fecha  2026-09-18
 * @módulo POS – RF-POS-001
 */

/**
 * Obtiene la lista de platillos disponibles en el menú del día.
 *
 * @autor  Jeferson De La Cruz
 * @fecha  2026-09-18
 * @módulo POS – RF-POS-001
 *
 * @returns {Promise<Array>} Lista de platillos con id, nombre, descripcion, precio_unitario.
 */
export async function obtenerPlatillos() {
  const respuesta = await api.get('/platillos');
  return respuesta.data.data;
}

/**
 * Obtiene la lista de mesas del comedor con su estado actual.
 *
 * @autor  Jeferson De La Cruz
 * @fecha  2026-09-18
 * @módulo POS – RF-POS-001
 *
 * @returns {Promise<Array>} Lista de mesas con id, numero, capacidad, estado.
 */
export async function obtenerMesas() {
  const respuesta = await api.get('/mesas');
  return respuesta.data.data;
}

/**
 * Envía una comanda al backend para registrarla en estado "pendiente".
 *
 * @autor  Jeferson De La Cruz
 * @fecha  2026-09-18
 * @módulo POS – RF-POS-001
 *
 * @param   {{
 *   canal: string,
 *   mesa_id: number|null,
 *   observaciones: string,
 *   items: Array<{platillo_id: number, cantidad: number, observaciones: string}>
 * }} payload Datos de la comanda a registrar.
 * @returns {Promise<Object>} Comanda creada con sus detalles.
 */
export async function registrarComanda(payload) {
  const respuesta = await api.post('/comandas', payload);
  return respuesta.data.data;
}

/**
 * Suma ítems a una cuenta abierta (ej. la bebida que el cliente pide ya en la mesa).
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo POS – RF-POS-001
 *
 * @param   {number} idComanda Número de la orden abierta.
 * @param   {Array<{platillo_id: number, cantidad: number, observaciones: string|null,
 *   precio_esperado: number}>} items Ítems a agregar.
 * @returns {Promise<Object>} Comanda con todos sus detalles y el subtotal actualizado.
 */
export async function agregarItemsComanda(idComanda, items) {
  const respuesta = await api.post(`/comandas/${idComanda}/items`, { items });
  return respuesta.data.data;
}

/**
 * Asigna o cambia la mesa de una orden abierta (el cliente se sentó después de pedir).
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo POS – RF-POS-001
 *
 * @param   {number} idComanda Número de la orden abierta.
 * @param   {number} idMesa    Mesa elegida; puede estar ocupada por otras cuentas.
 * @returns {Promise<Object>} Comanda con su mesa actualizada.
 */
export async function asignarMesaComanda(idComanda, idMesa) {
  const respuesta = await api.patch(`/comandas/${idComanda}/mesa`, { mesa_id: idMesa });
  return respuesta.data.data;
}

/**
 * Obtiene las comandas registradas, con filtro opcional por estado (ej. 'abiertas' para caja).
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo POS – RF-POS-002
 *
 * @param   {string|null} [estado=null] Estado puntual o 'abiertas' (sin cobrar ni cancelar).
 * @returns {Promise<Array>} Lista de comandas con detalles, mesa y usuario.
 */
export async function obtenerComandas(estado = null) {
  const params = estado ? { estado } : {};
  const respuesta = await api.get('/comandas', { params });
  return respuesta.data.data;
}

/**
 * Procesa el cobro de una comanda en caja y genera el comprobante de venta.
 *
 * @autor  Equipo SGCO-Chayito
 * @fecha  2026-09-19
 * @módulo POS – RF-POS-002
 *
 * @param   {{ comanda_id: number, monto_recibido: number, metodo_pago?: string }} payload
 * @returns {Promise<Object>} Datos del comprobante de venta, total y cambio calculado.
 */
export async function procesarCobro(payload) {
  const respuesta = await api.post('/cobros', payload);
  return respuesta.data.data;
}

/**
 * Obtiene los detalles de un comprobante de venta o ticket por su ID.
 *
 * @autor  Equipo SGCO-Chayito
 * @fecha  2026-09-19
 * @módulo POS – RF-POS-002
 *
 * @param   {number} ventaId Identificador de la venta.
 * @returns {Promise<Object>} Comprobante con desglose de ítems, totales y cambio.
 */
export async function obtenerComprobante(ventaId) {
  const respuesta = await api.get(`/cobros/${ventaId}`);
  return respuesta.data.data;
}
