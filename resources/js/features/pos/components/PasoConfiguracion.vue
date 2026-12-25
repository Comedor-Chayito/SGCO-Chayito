<script setup>
/**
 * Paso 1 del Wizard POS: Selección de Canal y Mesa.
 * Utiliza Cards de shadcn para canales y Buttons para mesas.
 * Avanza automáticamente al Paso 2 al seleccionar "Para Llevar/WhatsApp" o al tocar una Mesa.
 *
 * @autor  Jeferson De La Cruz
 * @fecha  2026-09-18
 * @módulo POS – RF-POS-001
 */
import { useCarritoStore } from '@/features/pos/stores/useCarritoStore.js';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Store, ShoppingBag, MessageCircle, PlusCircle } from '@lucide/vue';
import { computed, markRaw, ref } from 'vue';
import EncabezadoOperacion from '@/shared/components/EncabezadoOperacion.vue';

const props = defineProps({
  mesas: {
    type: Array,
    required: true,
  }
});

const carrito = useCarritoStore();

const CANALES = [
  { valor: 'mesa',       etiqueta: 'En Mesa',       icono: markRaw(Store),         desc: 'Comer en el local' },
  { valor: 'para_llevar', etiqueta: 'Para Llevar', icono: markRaw(ShoppingBag),   desc: 'Para retiro' },
  { valor: 'whatsapp',   etiqueta: 'WhatsApp',    icono: markRaw(MessageCircle), desc: 'Pedido por chat' },
];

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
 * Asigna la mesa a la orden y avanza al menú.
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

// Número de la orden abierta a la que el mesero quiere sumar ítems (ej. la bebida en la mesa)
const numeroOrdenDestino = ref('');

const ordenDestinoValida = computed(() => /^\d+$/.test(numeroOrdenDestino.value.trim()));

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

</script>

<template>
  <div class="flex min-h-full flex-col animate-in fade-in zoom-in-95 duration-300">
    <EncabezadoOperacion
      titulo="Punto de Venta"
      subtitulo="Registro de comanda"
      :icono="Store"
    />

    <div class="mx-auto w-full max-w-4xl space-y-8 p-4 md:p-6">

    <!-- Agregar a una orden abierta: la bebida que se pide ya sentado en la mesa -->
    <section
      id="seccion-agregar-orden"
      class="rounded-2xl border border-[#E5E0DB] bg-white p-4 shadow-xs"
    >
      <h2 class="mb-1 text-lg font-extrabold tracking-tight text-zinc-900">
        ¿Ya tiene orden?
      </h2>
      <p class="mb-3 text-sm text-[#6B6B6B]">
        Escribe el número de orden para agregarle bebidas u otros platillos.
      </p>
      <form class="flex gap-2" @submit.prevent="agregarAOrdenAbierta">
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
        <Button
          type="submit"
          data-testid="agregar-a-orden"
          class="min-h-[44px] shrink-0 gap-2 px-4
            rounded-xl bg-[#F26A21] hover:bg-[#e05e1c]
            font-bold text-white"
          :disabled="!ordenDestinoValida"
        >
          <PlusCircle class="size-5" :stroke-width="2.25" />
          Agregar
        </Button>
      </form>
    </section>

    <!-- Sección de Canales -->
    <section>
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

    <!-- Sección de Mesas -->
    <section v-if="carrito.canal === 'mesa'" class="animate-in fade-in slide-in-from-top-4 duration-300">
      <div class="flex items-baseline justify-between mb-4">
        <h2 class="text-2xl font-extrabold tracking-tight text-zinc-900">Selecciona la Mesa</h2>
        <span class="text-sm text-zinc-500 font-medium px-3 py-1 bg-zinc-100 rounded-full">
          {{ mesas.filter(m => m.estado === 'libre').length }} libres
        </span>
      </div>

      <div class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-5 gap-3 md:gap-4">
        <Button
          v-for="mesa in mesas"
          :key="mesa.id"
          variant="outline"
          class="h-24 text-2xl font-black rounded-2xl border-2 transition-all"
          :class="[
            mesa.estado === 'ocupada' 
              ? 'opacity-40 cursor-not-allowed bg-zinc-50' 
              : 'hover:border-[#F26A21] hover:text-[#F26A21] hover:bg-[#F26A21]/5',
            carrito.mesaId === mesa.id ? 'bg-[#F26A21] text-white border-[#F26A21] hover:bg-[#F26A21] hover:text-white' : ''
          ]"
          :disabled="mesa.estado === 'ocupada'"
          @click="seleccionarMesa(mesa.id)"
        >
          {{ mesa.numero }}
        </Button>
      </div>
    </section>
    </div>
  </div>
</template>
