<script setup>
/**
 * Comprobante de venta imprimible: datos de la venta, detalle de platillos, IVA implícito
 * y cobro. Lo usan la vista del ticket y el panel derecho de la pantalla de cobro. Todas
 * las medidas van en em: el modo amplio escala el ticket completo con el espacio disponible.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo POS – RF-POS-002 (CC-35)
 */
import { computed } from 'vue';
import { CheckCircle2 } from '@lucide/vue';

const props = defineProps({
  venta: {
    type: Object,
    required: true,
  },
  // Ocupa el ancho del contenedor y hereda su tamaño de letra, que escala todo el ticket
  amplio: {
    type: Boolean,
    default: false,
  },
});

// IVA implícito (El Salvador: 13%)
const TASA_IVA = 0.13;

const total = computed(() => Number(props.venta.total || 0));
const costoNeto = computed(() => Math.round((total.value / (1 + TASA_IVA)) * 100) / 100);
const montoIva = computed(() => Math.round(costoNeto.value * TASA_IVA * 100) / 100);

/**
 * Formatea un número como moneda en dólares.
 *
 * @autor  Equipo SGCO-Chayito
 * @fecha  2026-10-07
 * @módulo POS – US-POS-03 / RF-POS-002
 *
 * @param   {number} valor Valor a formatear.
 * @returns {string} Cadena formateada (ej. "$12.50").
 */
function formatearMoneda(valor) {
  return `$${Number(valor).toFixed(2)}`;
}

/**
 * Formatea una fecha ISO como cadena legible en hora local.
 *
 * @autor  Equipo SGCO-Chayito
 * @fecha  2026-10-07
 * @módulo POS – US-POS-03 / RF-POS-002
 *
 * @param   {string} fechaIso Cadena de fecha ISO 8601.
 * @returns {string} Fecha y hora formateadas.
 */
function formatearFecha(fechaIso) {
  if (!fechaIso) return '';
  return new Date(fechaIso).toLocaleString('es-SV', {
    year: 'numeric',
    month: 'long',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

/**
 * Devuelve la etiqueta del canal de la comanda.
 *
 * @autor  Equipo SGCO-Chayito
 * @fecha  2026-10-07
 * @módulo POS – US-POS-03 / RF-POS-002
 *
 * @param   {Object} comanda Objeto comanda.
 * @returns {string} Etiqueta descriptiva del canal.
 */
function etiquetaCanal(comanda) {
  if (!comanda) return '';
  if (comanda.canal === 'mesa') {
    return comanda.mesa ? `Mesa ${comanda.mesa.numero}` : 'Mesa sin asignar';
  }
  if (comanda.canal === 'para_llevar') return 'Para llevar';
  if (comanda.canal === 'whatsapp') return 'WhatsApp';
  return comanda.canal;
}
</script>

<template>
  <div
    id="ticket-imprimible"
    class="w-full overflow-hidden
      rounded-[1em] border border-[#E5E0DB] bg-white shadow-sm"
    :class="amplio ? 'max-w-none' : 'max-w-sm text-base'"
  >
    <!-- Encabezado del ticket -->
    <div class="px-[1.5em] pt-[1.5em] pb-[1em] text-center border-b border-dashed border-[#E5E0DB]">
      <div class="flex items-center justify-center gap-[0.5em] mb-[0.25em]">
        <div class="size-[2em] rounded-[0.5em] bg-[#F26A21] flex items-center justify-center">
          <span class="text-white font-black text-[0.75em]">C</span>
        </div>
        <span class="font-black text-[1.125em] text-[#3D3D3D] tracking-tight">Comedor Chayito</span>
      </div>
      <p class="text-[0.75em] text-[#6B6B6B]">UES-FMO · Sistema de Gestión Operativa</p>
      <div class="mt-[0.75em] flex items-center justify-center gap-[0.5em]">
        <CheckCircle2 class="size-[1em] text-[#2E7D4F]" stroke-width="2.5" />
        <span class="text-[0.75em] font-bold uppercase tracking-wide text-[#2E7D4F]">
          Venta Completada
        </span>
      </div>
    </div>

    <!-- Datos de la venta -->
    <div class="px-[2em] py-[1em] space-y-[0.5em]
      border-b border-dashed border-[#E5E0DB]
      text-[0.75em]">
      <div class="flex justify-between text-[#6B6B6B]">
        <span>N.° Venta</span>
        <span class="font-bold text-[#3D3D3D]">#{{ venta.id }}</span>
      </div>
      <div class="flex justify-between text-[#6B6B6B]">
        <span>N.° Orden</span>
        <span class="font-bold text-[#3D3D3D]">#{{ venta.comanda?.id }}</span>
      </div>
      <div class="flex justify-between text-[#6B6B6B]">
        <span>Canal</span>
        <span class="font-semibold text-[#3D3D3D]">{{ etiquetaCanal(venta.comanda) }}</span>
      </div>
      <div class="flex justify-between text-[#6B6B6B]">
        <span>Fecha</span>
        <span class="font-semibold text-[#3D3D3D]">{{ formatearFecha(venta.created_at) }}</span>
      </div>
      <div v-if="venta.usuario" class="flex justify-between text-[#6B6B6B]">
        <span>Cajero/a</span>
        <span class="font-semibold text-[#3D3D3D]">{{ venta.usuario.name }}</span>
      </div>
    </div>

    <!-- Detalle de platillos -->
    <div class="px-[1.5em] py-[0.75em] border-b border-dashed border-[#E5E0DB]">
      <p class="mb-[0.8em] text-[0.625em] font-bold uppercase tracking-wider text-[#6B6B6B]">
        Detalle
      </p>
      <div class="space-y-[0.5em]">
        <div
          v-for="detalle in venta.comanda?.detalles"
          :key="detalle.id"
          class="flex items-start justify-between gap-[0.667em] text-[0.75em]"
        >
          <div class="flex items-center gap-[0.375em] min-w-0">
            <span class="shrink-0 text-[#6B6B6B] font-bold">{{ detalle.cantidad }}×</span>
            <span class="font-medium text-[#3D3D3D] truncate">{{ detalle.platillo?.nombre }}</span>
          </div>
          <span class="shrink-0 font-semibold text-[#3D3D3D]">
            {{ formatearMoneda(detalle.precio_unitario * detalle.cantidad) }}
          </span>
        </div>
      </div>
    </div>

    <!-- Totales -->
    <div class="px-[2em] py-[1em] space-y-[0.5em]
      border-b border-dashed border-[#E5E0DB]
      text-[0.75em]">
      <div class="flex justify-between text-[#6B6B6B]">
        <span>Costo neto</span>
        <span>{{ formatearMoneda(costoNeto) }}</span>
      </div>
      <div class="flex justify-between text-[#6B6B6B]">
        <span>IVA (13% implícito)</span>
        <span>{{ formatearMoneda(montoIva) }}</span>
      </div>
      <div
        class="flex justify-between pt-[0.25em]
          border-t border-[#E5E0DB]
          text-[1.1667em] font-black text-[#3D3D3D]"
      >
        <span>Total</span>
        <span class="text-[#F26A21]">{{ formatearMoneda(total) }}</span>
      </div>
    </div>

    <!-- Cobro -->
    <div class="px-[2em] py-[1em] space-y-[0.5em]
      border-b border-dashed border-[#E5E0DB]
      text-[0.75em]">
      <div class="flex justify-between text-[#6B6B6B]">
        <span>Método de pago</span>
        <span class="font-semibold text-[#3D3D3D] capitalize">{{ venta.metodo_pago }}</span>
      </div>
      <div class="flex justify-between text-[#6B6B6B]">
        <span>Recibido</span>
        <span class="font-semibold text-[#3D3D3D]">
          {{ formatearMoneda(venta.monto_recibido) }}
        </span>
      </div>
      <div class="flex justify-between text-[1.1667em] font-bold">
        <span class="text-[#3D3D3D]">Cambio</span>
        <span class="text-[#2E7D4F]">{{ formatearMoneda(venta.cambio) }}</span>
      </div>
    </div>

    <!-- Pie del ticket -->
    <div class="px-[2.4em] py-[1.6em] space-y-[0.2em] text-center text-[0.625em] text-[#6B6B6B]">
      <p class="font-semibold">¡Gracias por su preferencia!</p>
      <p>Este comprobante no tiene valor fiscal.</p>
    </div>
  </div>
</template>

<style scoped>
@media print {
  #ticket-imprimible {
    box-shadow: none;
    border: none;
    border-radius: 0;
    max-width: 100%;
  }
}
</style>
