import { defineStore } from 'pinia';
import { ref, computed } from 'vue';
import { agregarItemsComanda, registrarComanda } from '@/features/pos/services/posService.js';

// Largo máximo de la observación de un ítem que acepta el backend
const MAX_OBSERVACION_ITEM = 200;

/**
 * Store Pinia del carrito de la comanda activa en el POS.
 * Gestiona los ítems seleccionados, el canal, la mesa y el subtotal calculado.
 *
 * @autor  Jeferson De La Cruz
 * @fecha  2026-09-18
 * @módulo POS – RF-POS-001
 */
export const useCarritoStore = defineStore('carrito', () => {
  // Estado
  const items = ref([]);
  const canal = ref('mesa');
  const mesaId = ref(null);
  const observaciones = ref('');
  const cargando = ref(false);
  const error = ref(null);
  const requiereRevision = ref(false); // true si el servidor rechazó por un precio que cambió

  // Flujo del POS
  const pasoActual = ref(1); // 1 = Configuración, 2 = Menú
  const platoEnConstruccion = ref([]); // Para el Armador de Bandejas

  // Cuenta abierta a la que se suman los ítems; null = se registra una comanda nueva
  const comandaDestinoId = ref(null);


  // Getters
  const totalItems = computed(() =>
    items.value.reduce((acc, item) => acc + item.cantidad, 0)
  );

  const subtotal = computed(() =>
    items.value.reduce((acc, item) => acc + (item.precio_unitario * item.cantidad), 0)
  );

  const subtotalFormateado = computed(() =>
    `$${subtotal.value.toFixed(2)}`
  );

  const estaVacio = computed(() => items.value.length === 0);

  const subtotalPlato = computed(() =>
    platoEnConstruccion.value.reduce((acc, sel) => acc + (sel.platillo.precio_unitario * sel.cantidad), 0)
  );

  /**
   * Agrega un platillo a la carta al ticket o suma una unidad si ya estaba.
   *
   * @autor  alexis
   * @fecha  2026-09-18
   * @módulo POS – RF-POS-001
   *
   * @param   {Object} platillo Platillo del menú con id, nombre y precio_unitario.
   * @returns {void}
   */
  function agregarItem(platillo) {
    const existente = items.value.find((i) => i.tipo === 'individual' && i.platillo_id === platillo.id);

    if (existente) {
      existente.cantidad += 1;
    } else {
      items.value.push({
        id: 'ind_' + platillo.id,
        tipo: 'individual',
        platillo_id: platillo.id,
        nombre: platillo.nombre,
        precio_unitario: parseFloat(platillo.precio_unitario),
        cantidad: 1,
        observaciones: '',
      });
    }
  }

  /**
   * Agrega al ticket una bandeja armada con su precio total.
   *
   * @autor  alexis
   * @fecha  2026-09-18
   * @módulo POS – RF-POS-001
   *
   * @param   {Array} selecciones Lista de { platillo, cantidad } que forman la bandeja.
   * @returns {void}
   */
  function agregarPlato(selecciones) {
    const precio = selecciones.reduce((acc, sel) => acc + (sel.platillo.precio_unitario * sel.cantidad), 0);
    items.value.push({
      id: 'plato_' + Date.now(),
      tipo: 'plato',
      nombre: 'Bandeja Personalizada',
      precio_unitario: precio,
      cantidad: 1,
      observaciones: '',
      sub_items: [...selecciones], // Array de { platillo, cantidad }
    });
  }

  /**
   * Suma una unidad a un ítem del ticket.
   *
   * @autor  alexis
   * @fecha  2026-09-18
   * @módulo POS – RF-POS-001
   *
   * @param   {string} itemId Identificador del ítem en el ticket.
   * @returns {void}
   */
  function incrementar(itemId) {
    const item = items.value.find((i) => i.id === itemId);
    if (item) item.cantidad += 1;
  }

  /**
   * Resta una unidad a un ítem del ticket y lo quita si llega a cero.
   *
   * @autor  alexis
   * @fecha  2026-09-18
   * @módulo POS – RF-POS-001
   *
   * @param   {string} itemId Identificador del ítem en el ticket.
   * @returns {void}
   */
  function decrementar(itemId) {
    const indice = items.value.findIndex((i) => i.id === itemId);
    if (indice === -1) return;

    if (items.value[indice].cantidad <= 1) {
      items.value.splice(indice, 1);
    } else {
      items.value[indice].cantidad -= 1;
    }
  }

  /**
   * Actualiza las observaciones de un ítem del ticket.
   *
   * @autor  alexis
   * @fecha  2026-09-18
   * @módulo POS – RF-POS-001
   *
   * @param   {string} itemId Identificador del ítem en el ticket.
   * @param   {string} nuevasObservaciones Texto de las observaciones.
   * @returns {void}
   */
  function actualizarObservaciones(itemId, nuevasObservaciones) {
    const item = items.value.find((i) => i.id === itemId);
    if (item) item.observaciones = nuevasObservaciones;
  }

  /**
   * Agrega un platillo a la bandeja en construcción o suma una porción si ya estaba.
   *
   * @autor  alexis
   * @fecha  2026-09-18
   * @módulo POS – RF-POS-001
   *
   * @param   {Object} platillo Platillo del menú elegido para la bandeja.
   * @returns {void}
   */
  function toggleSeleccionPlato(platillo) {
    const index = platoEnConstruccion.value.findIndex(s => s.platillo.id === platillo.id);
    if (index !== -1) {
      platoEnConstruccion.value[index].cantidad++;
    } else {
      platoEnConstruccion.value.push({ platillo, cantidad: 1 });
    }
  }

  /**
   * Quita un platillo de la bandeja en construcción.
   *
   * @autor  alexis
   * @fecha  2026-09-18
   * @módulo POS – RF-POS-001
   *
   * @param   {number} index Posición del platillo dentro de la bandeja.
   * @returns {void}
   */
  function quitarSeleccionPlato(index) {
    platoEnConstruccion.value.splice(index, 1);
  }

  /**
   * Vacía la bandeja en construcción.
   *
   * @autor  alexis
   * @fecha  2026-09-18
   * @módulo POS – RF-POS-001
   *
   * @returns {void}
   */
  function vaciarPlato() {
    platoEnConstruccion.value = [];
  }

  /**
   * Reinicia el carrito para empezar una orden nueva desde el paso 1.
   *
   * @autor  alexis
   * @fecha  2026-09-18
   * @módulo POS – RF-POS-001
   *
   * @returns {void}
   */
  function limpiar() {
    items.value        = [];
    canal.value        = 'mesa';
    mesaId.value       = null;
    observaciones.value = '';
    error.value        = null;
    pasoActual.value   = 1;
    platoEnConstruccion.value = [];
    comandaDestinoId.value = null;
  }

  /**
   * Reconcilia el carrito y la bandeja en curso con el menú vigente del servidor:
   * quita platillos que ya no están disponibles y actualiza los precios cambiados.
   *
   * @autor  Jeferson De La Cruz
   * @fecha  2026-11-17
   * @módulo POS – RF-POS-001 / US-ADM-03 (CC-104, CC-106)
   *
   * @param   {Array} menu Platillos disponibles devueltos por GET /platillos.
   * @returns {Array<{tipo: string, nombre: string, anterior?: number, nuevo?: number}>}
   *          Cambios aplicados; vacío si el carrito ya coincidía con el menú.
   */
  function reconciliarConMenu(menu) {
    const vigentes = new Map(menu.map((p) => [p.id, p]));
    const cambios = [];

    /**
     * Devuelve el platillo vigente (o null si ya no está) y registra el cambio de precio.
     *
     * @autor  alexis
     * @fecha  2026-11-17
     * @módulo POS – RF-POS-001
     *
     * @param   {Object} platillo Platillo del carrito con id, nombre y precio_unitario.
     * @returns {Object|null} Platillo vigente del menú; null si se retiró.
     */
    const sincronizar = (platillo) => {
      const vigente = vigentes.get(platillo.id);

      if (!vigente) {
        cambios.push({ tipo: 'no_disponible', nombre: platillo.nombre });
        return null;
      }

      const anterior = parseFloat(platillo.precio_unitario);
      const nuevo = parseFloat(vigente.precio_unitario);
      if (anterior !== nuevo) {
        cambios.push({ tipo: 'precio', nombre: vigente.nombre, anterior, nuevo });
      }

      return vigente;
    };

    items.value = items.value.flatMap((item) => {
      if (item.tipo === 'individual') {
        const vigente = sincronizar({
          id: item.platillo_id,
          nombre: item.nombre,
          precio_unitario: item.precio_unitario,
        });
        if (!vigente) return [];
        return [{ ...item, nombre: vigente.nombre, precio_unitario: parseFloat(vigente.precio_unitario) }];
      }

      const subItems = item.sub_items
        .map((sub) => {
          const vigente = sincronizar(sub.platillo);
          return vigente ? { ...sub, platillo: vigente } : null;
        })
        .filter(Boolean);

      if (subItems.length === 0) return [];

      const precio = subItems.reduce((acc, sub) => acc + (sub.platillo.precio_unitario * sub.cantidad), 0);
      return [{ ...item, sub_items: subItems, precio_unitario: precio }];
    });

    platoEnConstruccion.value = platoEnConstruccion.value
      .map((sel) => {
        const vigente = sincronizar(sel.platillo);
        return vigente ? { ...sel, platillo: vigente } : null;
      })
      .filter(Boolean);

    return cambios;
  }

  /**
   * Arma el payload del ticket y lo envía: registra una comanda nueva o, si hay una
   * orden destino, suma los ítems a esa cuenta abierta (ej. la bebida pedida en la mesa).
   *
   * @autor  manuelmv15
   * @fecha  2026-12-25
   * @módulo POS – RF-POS-001
   *
   * @returns {Promise<Object|null>} Comanda creada o actualizada; null si el servidor la rechazó.
   */
  async function enviarComanda() {
    cargando.value = true;
    error.value    = null;
    requiereRevision.value = false;

    const listaObservaciones = [];
    if (observaciones.value && observaciones.value.trim()) {
      listaObservaciones.push(observaciones.value.trim());
    }

    const payloadDetalles = [];
    items.value.forEach(i => {
      if (i.tipo === 'plato') {
        // La observación del plato se eleva a nivel general de la comanda
        if (i.observaciones && i.observaciones.trim()) {
          listaObservaciones.push(i.observaciones.trim());
        }
        i.sub_items.forEach(sub => {
          // Flatten plato sub_items para compatibilidad con el backend
          payloadDetalles.push({
            platillo_id: sub.platillo.id,
            cantidad: sub.cantidad * i.cantidad,
            observaciones: null,
            precio_esperado: parseFloat(sub.platillo.precio_unitario),
          });
        });
      } else {
        payloadDetalles.push({
          platillo_id: i.platillo_id,
          cantidad: i.cantidad,
          observaciones: i.observaciones ? i.observaciones.trim() : null,
          precio_esperado: i.precio_unitario,
        });
      }
    });

    const obsUnicas = [...new Set(listaObservaciones)];
    const textoObservaciones = obsUnicas.length > 0 ? obsUnicas.join(' · ') : null;

    let peticion;
    if (comandaDestinoId.value) {
      // Una cuenta ya registrada no admite observación general: va en el primer ítem agregado
      if (textoObservaciones && !payloadDetalles[0].observaciones) {
        payloadDetalles[0].observaciones = textoObservaciones.slice(0, MAX_OBSERVACION_ITEM);
      }
      peticion = agregarItemsComanda(comandaDestinoId.value, payloadDetalles);
    } else {
      peticion = registrarComanda({
        canal:         canal.value,
        mesa_id:       canal.value === 'mesa' ? mesaId.value : null,
        observaciones: textoObservaciones,
        items:         payloadDetalles,
      });
    }

    const comanda = await peticion.catch((err) => {
      error.value = err.response?.data?.message ?? 'Error al registrar la comanda.';

      // El servidor rechaza sin crear la comanda si el precio vigente difiere del confirmado
      const errores = err.response?.data?.errors ?? {};
      requiereRevision.value = err.response?.status === 422
        && Object.keys(errores).some((campo) => campo.endsWith('precio_esperado'));
      return null;
    });

    if (comanda) limpiar();

    cargando.value = false;

    return comanda;
  }

  return {
    // Estado
    items,
    canal,
    mesaId,
    observaciones,
    cargando,
    error,
    requiereRevision,
    pasoActual,
    platoEnConstruccion,
    comandaDestinoId,
    // Getters

    totalItems,
    subtotal,
    subtotalFormateado,
    estaVacio,
    subtotalPlato,
    // Acciones
    agregarItem,
    agregarPlato,
    incrementar,
    decrementar,
    actualizarObservaciones,
    toggleSeleccionPlato,
    quitarSeleccionPlato,
    vaciarPlato,
    limpiar,
    reconciliarConMenu,
    enviarComanda,
  };
});
