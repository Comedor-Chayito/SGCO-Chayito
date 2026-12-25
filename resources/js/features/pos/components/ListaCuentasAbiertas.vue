<script setup>
/**
 * Lista de cuentas abiertas para el mesero en el comedor a la vista.
 * Muestra número de orden y total en grande para anotarlos en el papel del cliente,
 * el detalle de ítems y las acciones sobre la cuenta (agregar platillos, asignar mesa).
 * Arranca plegada para que registrar una orden nueva no exija desplazarse.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo POS – RF-POS-001
 */
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Armchair, ChevronDown, PlusCircle, Search } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { obtenerComandas } from '@/features/pos/services/posService.js';

const emit = defineEmits(['agregar', 'asignar-mesa']);

// Cada cuánto se refrescan las cuentas mientras el mesero está en esta pantalla
const INTERVALO_REFRESCO_MS = 15000;
let temporizador = null;

const cuentas = ref([]);
const cargando = ref(true);
const errorCarga = ref(false);
const busqueda = ref('');
const cuentaExpandidaId = ref(null);

// Plegada por defecto: el caso más común es registrar una orden nueva debajo
const plegada = ref(true);

const cuentasFiltradas = computed(() => {
  const termino = busqueda.value.trim().replace(/^#/, '');
  if (termino === '') return cuentas.value;

  return cuentas.value.filter((cuenta) =>
    String(cuenta.id) === termino || String(cuenta.mesa?.numero ?? '') === termino
  );
});

/**
 * Pide al servidor las cuentas abiertas (sin cobrar ni cancelar).
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo POS – RF-POS-001
 *
 * @returns {Promise<void>}
 */
async function recargar() {
  try {
    cuentas.value = await obtenerComandas('abiertas');
    errorCarga.value = false;
  } catch {
    errorCarga.value = true;
  } finally {
    cargando.value = false;
  }
}

/**
 * Abre o cierra el detalle de una cuenta.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo POS – RF-POS-001
 *
 * @param   {number} id Número de la orden.
 * @returns {void}
 */
function alternarDetalle(id) {
  cuentaExpandidaId.value = cuentaExpandidaId.value === id ? null : id;
}

/**
 * Describe dónde está la cuenta: mesa, sin mesa, para llevar o WhatsApp.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo POS – RF-POS-001
 *
 * @param   {Object} cuenta Comanda abierta.
 * @returns {string} Texto corto para la tarjeta.
 */
function describirUbicacion(cuenta) {
  if (cuenta.canal === 'para_llevar') return 'Para llevar';
  if (cuenta.canal === 'whatsapp') return 'WhatsApp';
  return cuenta.mesa ? `Mesa ${cuenta.mesa.numero}` : 'Sin mesa';
}

/**
 * Formatea un monto como dólares con dos decimales.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo POS – RF-POS-001
 *
 * @param   {number|string} valor Monto a formatear.
 * @returns {string} Ej. "$3.50".
 */
function formatearMoneda(valor) {
  return `$${Number(valor).toFixed(2)}`;
}

onMounted(() => {
  recargar();
  temporizador = setInterval(recargar, INTERVALO_REFRESCO_MS);
});

onUnmounted(() => {
  clearInterval(temporizador);
});

defineExpose({ recargar });
</script>

<template>
  <section
    id="seccion-cuentas-abiertas"
    class="rounded-2xl border border-[#E5E0DB] bg-white p-4 shadow-xs"
  >
    <h2>
      <button
        type="button"
        data-testid="alternar-cuentas"
        class="flex min-h-[44px] w-full items-center justify-between gap-2 text-left"
        :aria-expanded="!plegada"
        aria-controls="contenido-cuentas-abiertas"
        @click="plegada = !plegada"
      >
        <span class="text-lg font-extrabold tracking-tight text-zinc-900">Cuentas abiertas</span>
        <span class="flex items-center gap-2">
          <span class="rounded-full bg-blue-100 px-2.5 py-0.5 text-xs font-bold text-[#2B6CB0]">
            {{ cuentas.length }}
          </span>
          <ChevronDown
            :size="20"
            class="text-[#6B6B6B] transition-transform"
            :class="plegada ? '' : 'rotate-180'"
          />
        </span>
      </button>
    </h2>

    <div v-show="!plegada" id="contenido-cuentas-abiertas" class="mt-3">
      <label for="buscar-cuenta-mesero" class="sr-only">Buscar por número de orden o de mesa</label>
      <div class="relative mb-3">
        <Search
          :size="16"
          class="absolute left-3 top-1/2 -translate-y-1/2 text-[#6B6B6B]"
          stroke-width="2"
        />
        <input
          id="buscar-cuenta-mesero"
          v-model="busqueda"
          type="search"
          inputmode="numeric"
          placeholder="N.º de orden o de mesa"
          class="min-h-[44px] w-full pl-9 pr-3
            rounded-xl border border-[#E5E0DB] bg-white
            text-base font-semibold text-[#3D3D3D]
            focus:outline-none focus:ring-2 focus:ring-[#F26A21]/30 focus:border-[#F26A21]"
        />
      </div>

      <p v-if="cargando" class="py-4 text-center text-sm text-[#6B6B6B]">Cargando cuentas…</p>

      <p
        v-else-if="errorCarga && cuentas.length === 0"
        role="alert"
        class="py-4 text-center text-sm font-semibold text-[#C62828]"
      >
        No se pudieron cargar las cuentas. Se reintentará en unos segundos.
      </p>

      <p v-else-if="cuentasFiltradas.length === 0" class="py-4 text-center text-sm text-[#6B6B6B]">
        {{ cuentas.length === 0
          ? 'No hay cuentas abiertas.'
          : `No hay una cuenta abierta con la orden o mesa «${busqueda}».` }}
      </p>

      <ul v-else class="max-h-[50vh] space-y-2 overflow-y-auto">
        <li
          v-for="cuenta in cuentasFiltradas"
          :key="cuenta.id"
          class="rounded-xl border border-[#E5E0DB]"
          :class="cuentaExpandidaId === cuenta.id ? 'border-[#F26A21] bg-[#FAF7F4]' : 'bg-white'"
        >
          <button
            type="button"
            :data-testid="`cuenta-${cuenta.id}`"
            class="flex min-h-[44px] w-full items-center justify-between gap-3 p-3 text-left"
            :aria-expanded="cuentaExpandidaId === cuenta.id"
            @click="alternarDetalle(cuenta.id)"
          >
            <span class="min-w-0">
              <span class="block text-xl font-black text-[#3D3D3D]">Orden #{{ cuenta.id }}</span>
              <span class="block truncate text-xs text-[#6B6B6B]">
                {{ describirUbicacion(cuenta) }} · {{ cuenta.detalles?.length || 0 }} ítem(s)
                <template v-if="cuenta.usuario"> · {{ cuenta.usuario.name }}</template>
              </span>
            </span>
            <span class="flex shrink-0 items-center gap-2">
              <span class="text-2xl font-black tabular-nums text-[#C24E12]">
                {{ formatearMoneda(cuenta.subtotal) }}
              </span>
              <ChevronDown
                :size="18"
                class="text-[#6B6B6B] transition-transform"
                :class="cuentaExpandidaId === cuenta.id ? 'rotate-180' : ''"
              />
            </span>
          </button>

          <div v-if="cuentaExpandidaId === cuenta.id" class="border-t border-[#E5E0DB] p-3">
            <ul class="mb-3 space-y-1 text-sm">
              <li
                v-for="detalle in cuenta.detalles"
                :key="detalle.id"
                class="flex justify-between gap-2"
              >
                <span class="truncate text-[#3D3D3D]">
                  {{ detalle.cantidad }}× {{ detalle.platillo?.nombre || 'Platillo' }}
                </span>
                <span class="shrink-0 font-semibold tabular-nums text-[#3D3D3D]">
                  {{ formatearMoneda(detalle.cantidad * detalle.precio_unitario) }}
                </span>
              </li>
            </ul>

            <div
              class="grid gap-2"
              :class="cuenta.canal === 'mesa' ? 'grid-cols-2' : 'grid-cols-1'"
            >
              <Button
                type="button"
                :data-testid="`agregar-a-orden-${cuenta.id}`"
                class="min-h-[44px] gap-2
                  rounded-xl bg-[#F26A21] hover:bg-[#e05e1c]
                  font-bold text-white"
                @click="emit('agregar', cuenta)"
              >
                <PlusCircle class="size-5" :stroke-width="2.25" />
                Agregar
              </Button>
              <Button
                v-if="cuenta.canal === 'mesa'"
                type="button"
                variant="outline"
                :data-testid="`asignar-mesa-orden-${cuenta.id}`"
                class="min-h-[44px] gap-2
                  rounded-xl border-[#E5E0DB] bg-white
                  font-bold text-[#3D3D3D]"
                @click="emit('asignar-mesa', cuenta)"
              >
                <Armchair class="size-5" :stroke-width="2.25" />
                {{ cuenta.mesa ? 'Cambiar mesa' : 'Asignar mesa' }}
              </Button>
            </div>
          </div>
        </li>
      </ul>
    </div>
  </section>
</template>
