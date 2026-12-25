<script setup>
/**
 * Paso 1 del Wizard POS: Selección de Canal y Mesa, o trabajo sobre una orden abierta.
 * En el comedor a la vista el cliente escoge en el mostrador y se sienta después: la mesa
 * es opcional al registrar, se asigna luego y varias cuentas pueden compartir mesa.
 *
 * @autor  Jeferson De La Cruz
 * @fecha  2026-09-18
 * @módulo POS – RF-POS-001
 */
import { useCarritoStore } from '@/features/pos/stores/useCarritoStore.js';
import { asignarMesaComanda } from '@/features/pos/services/posService.js';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Store, ShoppingBag, MessageCircle, PlusCircle, Armchair, X } from '@lucide/vue';
import { computed, markRaw, ref } from 'vue';
import { toast } from 'vue-sonner';
import EncabezadoOperacion from '@/shared/components/EncabezadoOperacion.vue';

const props = defineProps({
  mesas: {
    type: Array,
    required: true,
  }
});

const emit = defineEmits(['mesas-actualizadas']);

const carrito = useCarritoStore();

const CANALES = [
  { valor: 'mesa',       etiqueta: 'En Mesa',       icono: markRaw(Store),         desc: 'Comer en el local' },
  { valor: 'para_llevar', etiqueta: 'Para Llevar', icono: markRaw(ShoppingBag),   desc: 'Para retiro' },
  { valor: 'whatsapp',   etiqueta: 'WhatsApp',    icono: markRaw(MessageCircle), desc: 'Pedido por chat' },
];

// Número de la orden abierta sobre la que se trabaja (agregar platillos o asignar mesa)
const numeroOrdenDestino = ref('');

const ordenDestinoValida = computed(() => /^\d+$/.test(numeroOrdenDestino.value.trim()));

// Orden a la que se le está eligiendo mesa; null = la grilla elige mesa para una orden nueva
const ordenParaMesa = ref(null);

const asignandoMesa = ref(false);

const mostrarMesas = computed(() => ordenParaMesa.value !== null || carrito.canal === 'mesa');

/**
 * Fija el canal de la orden; si no es mesa, avanza directo al menú.
 *
 * @autor  alexis
 * @fecha  2026-09-18
 * @módulo POS – RF-POS-001
 *
 * @param   {string} valor Canal elegido: 'mesa', 'para_llevar' o 'whatsapp'.
 * @returns {void}
 */
function seleccionarCanal(valor) {
  carrito.comandaDestinoId = null;
  carrito.canal = valor;
  if (valor !== 'mesa') {
    carrito.mesaId = null;
    carrito.pasoActual = 2; // Avanza automático
  }
}

/**
 * Asigna la mesa a la orden nueva y avanza al menú. La mesa puede estar ocupada por otras cuentas.
 *
 * @autor  alexis
 * @fecha  2026-09-18
 * @módulo POS – RF-POS-001
 *
 * @param   {number} id Identificador de la mesa.
 * @returns {void}
 */
function seleccionarMesa(id) {
  carrito.comandaDestinoId = null;
  carrito.mesaId = id;
  carrito.pasoActual = 2; // Avanza automático
}

/**
 * Registra la orden en el mostrador sin mesa: el cliente todavía no se ha sentado.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo POS – RF-POS-001
 *
 * @returns {void}
 */
function continuarSinMesa() {
  carrito.comandaDestinoId = null;
  carrito.mesaId = null;
  carrito.pasoActual = 2;
}

/**
 * Pasa al menú para sumar ítems a una orden abierta en vez de registrar una nueva.
 * Si la orden no existe o ya se cobró, el servidor lo rechaza al confirmar.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo POS – RF-POS-001
 *
 * @returns {void}
 */
function agregarAOrdenAbierta() {
  if (!ordenDestinoValida.value) return;
  carrito.comandaDestinoId = Number(numeroOrdenDestino.value.trim());
  carrito.pasoActual = 2;
}

/**
 * Pone la grilla de mesas en modo "asignar mesa" para la orden escrita.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo POS – RF-POS-001
 *
 * @returns {void}
 */
function iniciarAsignacionMesa() {
  if (!ordenDestinoValida.value) return;
  ordenParaMesa.value = Number(numeroOrdenDestino.value.trim());
}

/**
 * Sale del modo "asignar mesa" sin cambiar nada.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo POS – RF-POS-001
 *
 * @returns {void}
 */
function cancelarAsignacionMesa() {
  ordenParaMesa.value = null;
}

/**
 * Asigna la mesa tocada a la orden abierta y refresca el estado de las mesas.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo POS – RF-POS-001
 *
 * @param   {Object} mesa Mesa elegida ({ id, numero }).
 * @returns {Promise<void>}
 */
async function asignarMesaAOrden(mesa) {
  if (asignandoMesa.value) return;
  asignandoMesa.value = true;

  try {
    await asignarMesaComanda(ordenParaMesa.value, mesa.id);
    toast.success(`Orden #${ordenParaMesa.value} en la mesa ${mesa.numero}`);
    ordenParaMesa.value = null;
    numeroOrdenDestino.value = '';
    emit('mesas-actualizadas');
  } catch (error) {
    toast.error(error.response?.data?.message ?? 'No se pudo asignar la mesa.');
  } finally {
    asignandoMesa.value = false;
  }
}

/**
 * Atiende el toque sobre una mesa según el modo: orden nueva o asignación a orden abierta.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo POS – RF-POS-001
 *
 * @param   {Object} mesa Mesa tocada.
 * @returns {void}
 */
function alTocarMesa(mesa) {
  if (ordenParaMesa.value !== null) {
    asignarMesaAOrden(mesa);
  } else {
    seleccionarMesa(mesa.id);
  }
}
</script>

<template>
  <div class="flex min-h-full flex-col animate-in fade-in zoom-in-95 duration-300">
    <EncabezadoOperacion
      titulo="Punto de Venta"
      subtitulo="Registro de comanda"
      :icono="Store"
    />

    <div class="mx-auto w-full max-w-4xl space-y-8 p-4 md:p-6">

    <!-- Orden abierta: agregar la bebida pedida en la mesa o asignar la mesa donde se sentó -->
    <section
      id="seccion-agregar-orden"
      class="rounded-2xl border border-[#E5E0DB] bg-white p-4 shadow-xs"
    >
      <h2 class="mb-1 text-lg font-extrabold tracking-tight text-zinc-900">
        ¿Ya tiene orden?
      </h2>
      <p class="mb-3 text-sm text-[#6B6B6B]">
        Escribe el número de orden para agregarle platillos o asignarle mesa.
      </p>
      <form class="flex flex-col gap-2 sm:flex-row" @submit.prevent="agregarAOrdenAbierta">
        <label for="numero-orden-destino" class="sr-only">Número de orden abierta</label>
        <input
          id="numero-orden-destino"
          v-model="numeroOrdenDestino"
          type="text"
          inputmode="numeric"
          pattern="[0-9]*"
          placeholder="N.º de orden"
          class="min-h-[44px] w-full min-w-0 flex-1 px-4
            rounded-xl border border-[#E5E0DB] bg-white
            text-base font-semibold text-[#3D3D3D]
            focus:outline-none focus:ring-2 focus:ring-[#F26A21]/30 focus:border-[#F26A21]"
        />
        <div class="grid grid-cols-2 gap-2">
          <Button
            type="submit"
            data-testid="agregar-a-orden"
            class="min-h-[44px] gap-2 px-4
              rounded-xl bg-[#F26A21] hover:bg-[#e05e1c]
              font-bold text-white"
            :disabled="!ordenDestinoValida"
          >
            <PlusCircle class="size-5" :stroke-width="2.25" />
            Agregar
          </Button>
          <Button
            type="button"
            variant="outline"
            data-testid="asignar-mesa-orden"
            class="min-h-[44px] gap-2 px-4
              rounded-xl border-[#E5E0DB] bg-white
              font-bold text-[#3D3D3D]"
            :disabled="!ordenDestinoValida"
            @click="iniciarAsignacionMesa"
          >
            <Armchair class="size-5" :stroke-width="2.25" />
            Asignar mesa
          </Button>
        </div>
      </form>
    </section>

    <!-- Sección de Canales (oculta mientras se asigna mesa a una orden abierta) -->
    <section v-if="ordenParaMesa === null">
      <h2 class="text-2xl font-extrabold tracking-tight mb-4 text-zinc-900">¿Dónde comerá el cliente?</h2>

      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <Card
          v-for="c in CANALES" :key="c.valor"
          class="group cursor-pointer transition-all duration-200 hover:border-[#F26A21] hover:shadow-md"
          :class="{ 'border-[#F26A21] ring-2 ring-[#F26A21]/20 bg-[#F26A21]/5': carrito.canal === c.valor }"
          @click="seleccionarCanal(c.valor)"
        >
          <CardContent class="p-6 flex flex-row sm:flex-col items-center sm:text-center gap-4 sm:gap-2">
            <component
              :is="c.icono"
              class="w-10 h-10 shrink-0 transition-colors duration-200"
              :class="carrito.canal === c.valor ? 'text-[#F26A21]' : 'text-zinc-400 group-hover:text-[#F26A21]'"
            />
            <div class="flex flex-col">
              <h3 class="font-bold text-lg text-zinc-800">{{ c.etiqueta }}</h3>
              <p class="text-sm text-zinc-500">{{ c.desc }}</p>
            </div>
          </CardContent>
        </Card>
      </div>
    </section>

    <!-- Sección de Mesas: para una orden nueva o para asignar a una orden abierta -->
    <section v-if="mostrarMesas" class="animate-in fade-in slide-in-from-top-4 duration-300">
      <div
        v-if="ordenParaMesa !== null"
        id="aviso-asignar-mesa"
        class="mb-4 flex items-center justify-between gap-3 rounded-xl border border-[#2B6CB0]/30 bg-blue-50 px-4 py-3"
      >
        <p class="text-sm font-bold text-[#2B6CB0]">
          Elige la mesa de la orden #{{ ordenParaMesa }}
        </p>
        <Button
          type="button"
          variant="outline"
          class="min-h-[44px] gap-1 rounded-xl border-[#E5E0DB] bg-white font-bold text-[#3D3D3D]"
          @click="cancelarAsignacionMesa"
        >
          <X class="size-4" :stroke-width="2.5" />
          Cancelar
        </Button>
      </div>

      <div class="flex items-baseline justify-between mb-4">
        <h2 class="text-2xl font-extrabold tracking-tight text-zinc-900">Selecciona la Mesa</h2>
        <span class="text-sm text-zinc-500 font-medium px-3 py-1 bg-zinc-100 rounded-full">
          {{ mesas.filter(m => m.estado === 'libre').length }} libres
        </span>
      </div>

      <!-- Las mesas ocupadas también se eligen: cada cliente tiene su propia cuenta -->
      <div class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-5 gap-3 md:gap-4">
        <Button
          v-for="mesa in mesas"
          :key="mesa.id"
          variant="outline"
          class="flex h-24 flex-col gap-0.5 rounded-2xl border-2 transition-all"
          :class="[
            mesa.estado === 'ocupada'
              ? 'border-dashed bg-zinc-50 text-zinc-500'
              : '',
            'hover:border-[#F26A21] hover:text-[#F26A21] hover:bg-[#F26A21]/5',
            carrito.mesaId === mesa.id && ordenParaMesa === null
              ? 'bg-[#F26A21] text-white border-[#F26A21] hover:bg-[#F26A21] hover:text-white'
              : ''
          ]"
          :aria-label="`Mesa ${mesa.numero}${mesa.estado === 'ocupada' ? ', ocupada' : ''}`"
          :disabled="asignandoMesa"
          @click="alTocarMesa(mesa)"
        >
          <span class="text-2xl font-black">{{ mesa.numero }}</span>
          <span v-if="mesa.estado === 'ocupada'" class="text-xs font-semibold">ocupada</span>
        </Button>
      </div>

      <Button
        v-if="ordenParaMesa === null"
        type="button"
        variant="outline"
        data-testid="continuar-sin-mesa"
        class="mt-4 min-h-[44px] w-full rounded-xl border-[#E5E0DB] bg-white font-bold text-[#3D3D3D]"
        @click="continuarSinMesa"
      >
        Sin mesa todavía (se asigna después)
      </Button>
    </section>
    </div>
  </div>
</template>
