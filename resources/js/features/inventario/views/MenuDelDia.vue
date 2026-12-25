<script setup>
/**
 * Vista del menú del día: cocina (y administración) marca cada mañana qué platillos del
 * catálogo se preparan y ofrecen hoy. Solo lo marcado aparece en el punto de venta.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Inventario – US-ADM-03 / CC-106
 */
import { computed, onMounted, ref } from 'vue';
import { toast, Toaster } from 'vue-sonner';
import { CheckCircle2, ChefHat, CircleSlash, Search } from '@lucide/vue';
import EncabezadoOperacion from '@/shared/components/EncabezadoOperacion.vue';
import {
  obtenerMenuDelDia,
  cambiarDisponibilidad,
} from '@/features/inventario/services/menuDelDiaService.js';

const platillos = ref([]);
const cargando = ref(true);
const errorCarga = ref(false);
const busqueda = ref('');

// Platillos con un cambio en curso: su botón se deshabilita para evitar dobles toques
const enProceso = ref(new Set());

const totalEnMenu = computed(() => platillos.value.filter((p) => p.disponible).length);

// Grupos por categoría en el orden que entrega el servidor (orden del POS)
const grupos = computed(() => {
  const texto = busqueda.value.trim().toLowerCase();
  const mapa = new Map();

  platillos.value
    .filter((platillo) => !texto || platillo.nombre.toLowerCase().includes(texto))
    .forEach((platillo) => {
      const clave = platillo.categoria?.id ?? 'sin-categoria';
      if (!mapa.has(clave)) {
        const titulo = platillo.categoria?.nombre ?? 'Sin categoría';
        mapa.set(clave, { clave, titulo, platillos: [] });
      }
      mapa.get(clave).platillos.push(platillo);
    });

  return [...mapa.values()];
});

/**
 * Trae del servidor los platillos con su disponibilidad.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Inventario – US-ADM-03 / CC-106
 *
 * @returns {Promise<void>}
 */
async function cargar() {
  cargando.value = true;

  try {
    platillos.value = await obtenerMenuDelDia();
    errorCarga.value = false;
  } catch {
    errorCarga.value = true;
  } finally {
    cargando.value = false;
  }
}

/**
 * Mete o saca un platillo del menú del día y actualiza la fila con lo que confirma el servidor.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Inventario – US-ADM-03 / CC-106
 *
 * @param   {Object} platillo Platillo tocado.
 * @returns {Promise<void>}
 */
async function alternar(platillo) {
  if (enProceso.value.has(platillo.id)) return;
  enProceso.value = new Set(enProceso.value).add(platillo.id);

  try {
    const actualizado = await cambiarDisponibilidad(platillo.id, !platillo.disponible);
    platillo.disponible = actualizado.disponible;
  } catch (error) {
    toast.error(error.response?.data?.message ?? `No se pudo cambiar ${platillo.nombre}.`);
  } finally {
    const siguiente = new Set(enProceso.value);
    siguiente.delete(platillo.id);
    enProceso.value = siguiente;
  }
}

/**
 * Texto para lectores de pantalla con el nombre y el estado del platillo.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Inventario – US-ADM-03 / CC-106
 *
 * @param   {Object} platillo Platillo de la fila.
 * @returns {string} Ej. "Pollo Asado: en menú".
 */
function etiquetaAccesible(platillo) {
  return `${platillo.nombre}: ${platillo.disponible ? 'en menú' : 'fuera de menú'}`;
}

onMounted(cargar);
</script>

<template>
  <div id="vista-menu-del-dia" class="flex min-h-[100dvh] flex-col bg-[#FAF7F4]">
    <Toaster rich-colors position="top-center" />

    <EncabezadoOperacion
      titulo="Menú del día"
      subtitulo="Marca lo que se prepara hoy; solo eso aparece en el punto de venta"
      :icono="ChefHat"
    >
      <template #acciones>
        <span
          data-testid="contador-en-menu"
          class="flex items-center gap-1.5 px-3 py-1.5
            rounded-full bg-emerald-100
            text-xs font-bold text-[#2E7D4F]"
        >
          <CheckCircle2 :size="14" stroke-width="2.5" />
          {{ totalEnMenu }} en menú
        </span>
      </template>
    </EncabezadoOperacion>

    <main class="mx-auto w-full max-w-3xl space-y-5 p-4 md:p-6">
      <label for="buscar-platillo-menu" class="sr-only">Buscar platillo</label>
      <div class="relative">
        <Search
          :size="16"
          class="absolute left-3 top-1/2 -translate-y-1/2 text-[#6B6B6B]"
          stroke-width="2"
        />
        <input
          id="buscar-platillo-menu"
          v-model="busqueda"
          type="search"
          placeholder="Buscar platillo"
          class="min-h-[44px] w-full pl-9 pr-3
            rounded-xl border border-[#E5E0DB] bg-white
            text-base font-semibold text-[#3D3D3D]
            focus:outline-none focus:ring-2 focus:ring-[#F26A21]/30 focus:border-[#F26A21]"
        />
      </div>

      <p v-if="cargando" class="py-6 text-center text-sm text-[#6B6B6B]">Cargando platillos…</p>

      <div
        v-else-if="errorCarga"
        role="alert"
        class="flex flex-col items-center gap-3 py-6 text-center"
      >
        <p class="text-sm font-semibold text-[#C62828]">No se pudo cargar el menú.</p>
        <button
          type="button"
          class="min-h-[44px] px-4 rounded-xl bg-[#F26A21] text-sm font-bold text-white"
          @click="cargar"
        >
          Reintentar
        </button>
      </div>

      <p v-else-if="grupos.length === 0" class="py-6 text-center text-sm text-[#6B6B6B]">
        {{ busqueda
          ? 'Ningún platillo coincide con la búsqueda.'
          : 'No hay platillos en el catálogo.' }}
      </p>

      <template v-else>
        <section v-for="grupo in grupos" :key="grupo.clave">
          <h2 class="mb-2 text-sm font-black uppercase tracking-wide text-[#3D3D3D]">
            {{ grupo.titulo }}
          </h2>
          <ul class="divide-y divide-[#E5E0DB] rounded-2xl border border-[#E5E0DB] bg-white">
            <li
              v-for="platillo in grupo.platillos"
              :key="platillo.id"
              class="flex items-center justify-between gap-3 px-4 py-2"
            >
              <span class="min-w-0">
                <span class="block truncate font-semibold text-[#111111]">
                  {{ platillo.nombre }}
                </span>
                <span class="block text-xs tabular-nums text-[#6B6B6B]">
                  ${{ Number(platillo.precio_unitario).toFixed(2) }}
                </span>
              </span>
              <!-- Estado con texto e ícono, no solo color (CLAUDE.md §10) -->
              <button
                type="button"
                :data-testid="`alternar-menu-${platillo.id}`"
                :aria-pressed="platillo.disponible"
                :aria-label="etiquetaAccesible(platillo)"
                :disabled="enProceso.has(platillo.id)"
                class="flex min-h-[44px] min-w-[136px] shrink-0 items-center justify-center
                  gap-1.5 px-3
                  rounded-xl border-2
                  text-sm font-bold
                  transition-colors disabled:opacity-60"
                :class="platillo.disponible
                  ? 'border-[#2E7D4F] bg-[#2E7D4F] text-white'
                  : 'border-[#E5E0DB] bg-white text-[#6B6B6B]'"
                @click="alternar(platillo)"
              >
                <CheckCircle2 v-if="platillo.disponible" :size="18" stroke-width="2.5" />
                <CircleSlash v-else :size="18" stroke-width="2.25" />
                {{ platillo.disponible ? 'En menú' : 'Fuera de menú' }}
              </button>
            </li>
          </ul>
        </section>
      </template>
    </main>
  </div>
</template>
