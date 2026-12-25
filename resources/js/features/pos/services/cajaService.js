import api from '@/services/api.js';

/**
 * Servicio HTTP del módulo Caja — retiros parciales de efectivo.
 * Todas las llamadas al backend pasan por este módulo.
 *
 * @autor  Jeferson De La Cruz
 * @fecha  2026-09-19
 * @módulo POS – RF-POS-002
 */

/**
 * Registra un retiro parcial de efectivo en el turno actual.
 *
 * @autor  Jeferson De La Cruz
 * @fecha  2026-09-19
 * @módulo POS – RF-POS-002 (CC-37)
 *
 * @param   {{ monto: number, motivo: string }} datos Datos del retiro a registrar.
 * @returns {Promise<Object>} Retiro creado con id, monto, motivo y created_at.
 */
export async function registrarRetiro(datos) {
  const respuesta = await api.post('/retiros', datos);
  return respuesta.data.data;
}

/**
 * Obtiene todos los retiros del turno actual (día comercial), con el usuario que los hizo.
 *
 * @autor  Jeferson De La Cruz
 * @fecha  2026-09-19
 * @módulo POS – RF-POS-002 (CC-37)
 *
 * @returns {Promise<Array>} Lista de retiros con id, monto, motivo y created_at.
 */
export async function obtenerRetirosTurno() {
  const respuesta = await api.get('/retiros');
  return respuesta.data.data;
}

/**
 * Abre el turno de la cajera con el saldo inicial contado por denominación.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo POS – US-POS-04 / RF-POS-002 (CC-39)
 *
 * @param   {{ fecha?: string, denominaciones: Array<{denominacion: number, tipo: string, cantidad: number}>, observaciones?: string }} datos
 * @returns {Promise<Object>} Turno creado con saldo_inicial, denominaciones, usuario y
 *   saldo_turno_anterior (lo que dejó la cajera anterior del día, o null).
 */
export async function registrarAperturaCaja(datos) {
  const respuesta = await api.post('/aperturas-caja', datos);
  return respuesta.data.data;
}

/**
 * Consulta el estado del turno: el turno abierto (si lo hay), si el día ya se cerró y lo
 * que dejó en la gaveta el último turno cerrado del día.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo POS – US-POS-04 / RF-POS-002 (CC-39)
 *
 * @param   {string} [fecha] Fecha opcional a consultar (YYYY-MM-DD).
 * @returns {Promise<{ fecha: string, turno: Object|null, dia_cerrado: boolean,
 *   turno_anterior: { saldo_final: number, cajera: string|null, cerrado_a: string }|null }>}
 */
export async function obtenerEstadoTurno(fecha) {
  const params = fecha ? { fecha } : {};
  const respuesta = await api.get('/aperturas-caja/turno', { params });
  return respuesta.data.data;
}

/**
 * Obtiene el resumen del turno vigente de un día (el abierto o el último): estado, cajera,
 * saldo inicial, ventas por método de pago, retiros, efectivo esperado en gaveta y la
 * lista de movimientos en orden de hora.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo POS – US-POS-04 / RF-POS-002
 *
 * @param   {string} [fecha] Día a consultar (YYYY-MM-DD); por defecto hoy.
 * @returns {Promise<{ fecha: string, estado: string, turno: Object|null, totales: Object,
 *   movimientos: Array }>}
 */
export async function obtenerMovimientosCaja(fecha) {
  const params = fecha ? { fecha } : {};
  const respuesta = await api.get('/movimientos-caja', { params });
  return respuesta.data.data;
}

/**
 * Traduce el estado del turno al estado operativo de la caja. Solo con un turno de hoy
 * abierto se puede cobrar o retirar efectivo.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo POS – US-POS-04 / RF-POS-002
 *
 * @param   {Object} estadoTurno Estado devuelto por obtenerEstadoTurno().
 * @returns {{ estado: string, operable: boolean, mensaje: string }} Estado y texto para la vista.
 */
export function describirEstadoCaja(estadoTurno) {
  const { turno, dia_cerrado: diaCerrado, turno_anterior: turnoAnterior, fecha } = estadoTurno;

  if (diaCerrado) {
    return {
      estado: 'cerrada',
      operable: false,
      mensaje: 'La caja de hoy ya se cerró. No se admiten más cobros ni retiros.',
    };
  }

  if (turno && turno.fecha !== fecha) {
    return {
      estado: 'turno_pendiente',
      operable: false,
      mensaje: `Quedó abierto el turno del ${turno.fecha}. Ciérralo antes de cobrar.`,
    };
  }

  if (!turno) {
    return {
      estado: 'sin_abrir',
      operable: false,
      mensaje: turnoAnterior
        ? 'El turno anterior ya se cerró. Abre tu turno contando el efectivo para poder cobrar.'
        : 'La caja de hoy no se ha abierto. Registra el saldo inicial para poder cobrar.',
    };
  }

  return { estado: 'abierta', operable: true, mensaje: '' };
}

/**
 * Cierra el turno abierto con el efectivo contado. Si es el último turno del día, exige
 * que no queden cuentas sin cobrar y ya no se podrán abrir más turnos hoy.
 * El backend consolida ventas y retiros del turno y toma el saldo inicial de su apertura.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo POS – US-POS-04 / RF-POS-002 (CC-42)
 *
 * @param   {{ saldo_final: number, observaciones?: string|null, es_cierre_dia: boolean }} datos
 * @returns {Promise<Object>} Cierre creado con los totales del turno.
 */
export async function cerrarCaja(datos) {
  const respuesta = await api.post('/cierres-caja', datos);
  return respuesta.data.data;
}

/**
 * Obtiene los cierres de turno registrados en una fecha, del primero al último.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo POS – US-POS-04 / RF-POS-002 (CC-42)
 *
 * @param   {string} fecha Fecha en formato YYYY-MM-DD.
 * @returns {Promise<Array>} Cierres del día con quien cerró y el turno; vacío si no hay.
 */
export async function obtenerCierresDelDia(fecha) {
  const respuesta = await api.get(`/cierres-caja/${fecha}`);
  return respuesta.data.data;
}

/**
 * Obtiene el historial paginado de cierres de turno.
 *
 * @autor  Cristian Alexis
 * @fecha  2026-10-15
 * @módulo POS – US-POS-04 / RF-POS-002 (CC-42)
 *
 * @param   {number} [porPagina=15] Cantidad de registros por página.
 * @param   {number} [pagina=1] Número de página a consultar.
 * @returns {Promise<Object>} Objeto paginado con la colección de cierres de caja.
 */
export async function historialCierres(porPagina = 15, pagina = 1) {
  const respuesta = await api.get('/cierres-caja', {
    params: { por_pagina: porPagina, page: pagina },
  });
  return respuesta.data.data;
}
