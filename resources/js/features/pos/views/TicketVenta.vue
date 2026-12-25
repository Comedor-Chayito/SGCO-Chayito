<script setup>
/**
 * Ticket / Comprobante digital de venta (CC-35).
 * Carga los datos de una venta por su ID y muestra el desglose completo.
 * Permite imprimir con window.print() via estilos @media print.
 *
 * @autor  Equipo SGCO-Chayito
 * @fecha  2026-10-07
 * @módulo POS – US-POS-03 / RF-POS-002
 */
import { ref, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ArrowLeft, Printer, ShoppingCart } from '@lucide/vue';
import { obtenerComprobante } from '@/features/pos/services/posService.js';
import ComprobanteVenta from '@/features/pos/components/ComprobanteVenta.vue';

const route  = useRoute();
const router = useRouter();

const venta    = ref(null);
const cargando = ref(true);
const error    = ref(null);

/**
 * Carga los datos del comprobante desde el backend al montar la vista.
 *
 * @autor  Equipo SGCO-Chayito
 * @fecha  2026-10-07
 * @módulo POS – US-POS-03 / RF-POS-002
 */
onMounted(async () => {
  try {
    venta.value = await obtenerComprobante(route.params.id);
  } catch {
    error.value = 'No se pudo cargar el comprobante.';
  } finally {
    cargando.value = false;
  }
});

/**
 * Abre el diálogo de impresión del navegador para el comprobante.
 * Los estilos print ocultan la barra de acciones y dejan solo el ticket.
 *
 * @autor  manuelmv15
 * @fecha  2026-10-14
 * @módulo POS – US-POS-03 / RF-POS-002 (CC-35)
 */
function imprimirTicket() {
  window.print();
}
</script>

<template>
  <div class="min-h-[100dvh] bg-[#FAF7F4] flex flex-col" id="vista-ticket-venta">

    <!-- Barra de acciones (oculta al imprimir) -->
    <header class="sticky top-[var(--alto-shell,0px)] z-10 flex items-center justify-between gap-3 border-b border-[#E5E0DB] bg-white/95 px-4 py-3 backdrop-blur-md shadow-xs print:hidden">
      <div class="flex items-center gap-3">
        <RouterLink
          to="/caja"
          class="flex h-11 w-11 items-center justify-center rounded-xl border border-[#E5E0DB] bg-[#FAF7F4] text-[#3D3D3D] hover:bg-zinc-100 active:scale-95 transition-all"
          title="Volver a Caja"
        >
          <ArrowLeft :size="20" stroke-width="2" />
        </RouterLink>
        <h1 class="text-lg font-bold text-[#3D3D3D]">Comprobante de Venta</h1>
      </div>

      <div class="flex items-center gap-2" v-if="venta">
        <!-- Imprimir -->
        <button
          type="button"
          id="btn-imprimir-ticket"
          class="flex h-11 items-center gap-2 rounded-xl border border-[#E5E0DB] bg-white px-4 text-sm font-semibold text-[#3D3D3D] hover:bg-zinc-50 active:scale-95 transition-all cursor-pointer shadow-xs"
          @click="imprimirTicket"
        >
          <Printer :size="16" stroke-width="2.2" />
          <span class="hidden sm:inline">Imprimir</span>
        </button>

        <!-- Nueva venta -->
        <RouterLink
          to="/pos"
          id="btn-nueva-venta"
          class="flex h-11 items-center gap-2 rounded-xl bg-[#F26A21] px-4 text-sm font-semibold text-white hover:bg-[#FF8C42] active:scale-95 transition-all shadow-xs"
        >
          <ShoppingCart :size="16" stroke-width="2.2" />
          <span>Nueva venta</span>
        </RouterLink>
      </div>
    </header>

    <!-- Carga -->
    <div v-if="cargando" class="flex-1 flex items-center justify-center">
      <div class="flex flex-col items-center gap-3 text-[#6B6B6B]">
        <div class="w-8 h-8 rounded-full border-2 border-[#F26A21] border-t-transparent animate-spin"></div>
        <span class="text-sm">Cargando comprobante...</span>
      </div>
    </div>

    <!-- Error -->
    <div v-else-if="error" class="flex-1 flex flex-col items-center justify-center p-8 text-center">
      <p class="text-[#C62828] font-semibold">{{ error }}</p>
      <button
        type="button"
        class="mt-4 px-4 py-2 rounded-xl border border-[#E5E0DB] bg-white text-sm font-semibold hover:bg-zinc-50 cursor-pointer"
        @click="router.push('/caja')"
      >
        Regresar
      </button>
    </div>

    <!-- Ticket imprimible -->
    <main v-else-if="venta" class="flex-1 flex items-start justify-center p-4 md:p-8">
      <ComprobanteVenta :venta="venta" />
    </main>
  </div>
</template>

<style scoped>
@media print {
  @page {
    margin: 0;
  }

  #vista-ticket-venta {
    background: white;
  }

  main {
    padding: 0;
  }
}
</style>
