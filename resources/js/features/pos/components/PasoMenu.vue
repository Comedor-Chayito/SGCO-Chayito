<script setup>
/**
 * Paso 2 del Wizard POS: Menú de Comida.
 * Tres pestañas según la sección de la categoría de cada platillo: "Armar bandeja",
 * "A la carta" y "Bebidas".
 *
 * @autor  Jeferson De La Cruz
 * @fecha  2026-09-18
 * @módulo POS – RF-POS-001
 */
import { computed } from 'vue';
import { useCarritoStore } from '@/features/pos/stores/useCarritoStore.js';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { CupSoda, Soup, UtensilsCrossed, ArrowLeft } from '@lucide/vue';
import ArmadorPlato from '@/features/pos/components/ArmadorPlato.vue';
import TarjetaPlatillo from '@/features/pos/components/TarjetaPlatillo.vue';

const props = defineProps({
  platillos: {
    type: Array,
    required: true,
  },
  mesas: {
    type: Array,
    required: true,
  }
});

const carrito = useCarritoStore();

const tituloCanal = computed(() => {
  if (carrito.comandaDestinoId) return `Agregar a orden #${carrito.comandaDestinoId}`;
  if (carrito.canal === 'mesa') {
    const mesa = props.mesas.find(m => m.id === carrito.mesaId);
    return mesa ? `Mesa ${mesa.numero}` : 'En mesa · sin asignar';
  }
  if (carrito.canal === 'para_llevar') return 'Para Llevar';
  return 'WhatsApp';
});

// La sección de la categoría ubica al platillo; sin categoría se ofrece a la carta
const seccionDe = (platillo) => platillo.categoria?.seccion ?? 'carta';

const deSeccion = (seccion) => props.platillos.filter((p) => seccionDe(p) === seccion);

const platillosBandeja = computed(() => deSeccion('bandeja'));
const platillosALaCarta = computed(() => deSeccion('carta'));
const platillosBebida = computed(() => deSeccion('bebida'));

// Al agregar a una orden abierta lo usual es la bebida pedida en la mesa: abre en Bebidas
const pestanaInicial = carrito.comandaDestinoId ? 'bebidas' : 'armar';

/**
 * Regresa al paso de configuración de la orden (canal y mesa).
 *
 * @autor  alexis
 * @fecha  2026-09-18
 * @módulo POS – RF-POS-001
 *
 * @returns {void}
 */
function volver() {
  carrito.pasoActual = 1;
}
</script>

<template>
  <div class="flex h-full min-h-0 flex-col animate-in fade-in slide-in-from-right-4 duration-300">
    
    <!-- Encabezado de Navegación -->
    <header class="flex h-14 shrink-0 items-center justify-between border-b border-[#E5E0DB] bg-white px-3 sm:px-4">
      <div class="flex items-center gap-3">
        <Button variant="outline" size="sm" class="h-11 rounded-lg border-[#E5E0DB] px-3 font-bold text-zinc-700 shadow-none active:scale-[0.98]" @click="volver">
          <ArrowLeft class="size-4" :stroke-width="2.25" /> Volver
        </Button>
        <div class="flex flex-col">
          <span class="text-[11px] font-medium leading-none text-zinc-500">Orden actual</span>
          <span class="mt-0.5 text-sm font-black leading-tight text-zinc-900">{{ tituloCanal }}</span>
        </div>
      </div>
    </header>

    <!-- Sistema de Pestañas y Contenido -->
    <main class="flex min-h-0 flex-1 flex-col overflow-hidden bg-[#FAF7F4]">
      <Tabs :default-value="pestanaInicial" class="flex h-full min-h-0 flex-1 flex-col">
        <div class="shrink-0 border-b border-[#E5E0DB] bg-white px-3 py-2 sm:px-4">
          <TabsList class="grid w-full grid-cols-3 rounded-xl bg-zinc-100 p-1 group-data-horizontal/tabs:h-auto">
            <TabsTrigger value="armar" class="min-h-11 rounded-lg text-sm font-bold transition-all data-active:bg-white data-active:text-[#C24E12] data-active:shadow-sm sm:text-base">
              <UtensilsCrossed class="size-4 opacity-70" /> Armar bandeja
            </TabsTrigger>
            <TabsTrigger value="alacarta" class="min-h-11 rounded-lg text-sm font-bold transition-all data-active:bg-white data-active:text-[#C24E12] data-active:shadow-sm sm:text-base">
              <Soup class="size-4 opacity-70" /> A la carta
            </TabsTrigger>
            <TabsTrigger value="bebidas" class="min-h-11 rounded-lg text-sm font-bold transition-all data-active:bg-white data-active:text-[#C24E12] data-active:shadow-sm sm:text-base">
              <CupSoda class="size-4 opacity-70" /> Bebidas
            </TabsTrigger>
          </TabsList>
        </div>

        <!-- Pestaña: Armador de Platos (Bandeja) -->
        <TabsContent value="armar" class="m-0 min-h-0 flex-1 overflow-hidden p-0 data-[state=inactive]:hidden">
          <ArmadorPlato :platillos="platillosBandeja" />
        </TabsContent>

        <!-- Pestaña: A la Carta (sopas, pupusas y lo que no tenga categoría) -->
        <TabsContent value="alacarta" class="m-0 min-h-0 flex-1 overflow-y-auto p-3 pb-24 sm:p-4 sm:pb-24 data-[state=inactive]:hidden">
          <div class="grid grid-cols-[repeat(auto-fill,minmax(140px,1fr))] gap-2.5 sm:gap-3">
            <TarjetaPlatillo
              v-for="platillo in platillosALaCarta"
              :key="platillo.id"
              :platillo="platillo"
              @agregar="carrito.agregarItem"
            />
          </div>
        </TabsContent>

        <!-- Pestaña: Bebidas (lo que se pide ya sentado en la mesa) -->
        <TabsContent value="bebidas" class="m-0 min-h-0 flex-1 overflow-y-auto p-3 pb-24 sm:p-4 sm:pb-24 data-[state=inactive]:hidden">
          <div class="grid grid-cols-[repeat(auto-fill,minmax(140px,1fr))] gap-2.5 sm:gap-3">
            <TarjetaPlatillo
              v-for="platillo in platillosBebida"
              :key="platillo.id"
              :platillo="platillo"
              @agregar="carrito.agregarItem"
            />
          </div>
          <p v-if="platillosBebida.length === 0" class="py-8 text-center text-sm text-[#6B6B6B]">
            No hay bebidas en el menú de hoy.
          </p>
        </TabsContent>
      </Tabs>
    </main>

  </div>
</template>
