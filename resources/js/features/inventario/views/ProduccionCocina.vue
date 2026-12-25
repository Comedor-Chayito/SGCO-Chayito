<script setup>
/**
 * Vista de producción del día: cocina registra cada lote que prepara del menú del día
 * (platillo y porciones). El servidor descuenta la receta del inventario de Cocina y
 * rechaza el lote si falta algún insumo. Muestra producidas contra vendidas (informativo),
 * la merma al cierre y lo que tiene el inventario de Cocina.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Inventario – RF-INV-003
 */
import { computed, onMounted, reactive, ref } from 'vue';
import { toast, Toaster } from 'vue-sonner';
import { AlertTriangle, CookingPot } from '@lucide/vue';
import EncabezadoOperacion from '@/shared/components/EncabezadoOperacion.vue';
import { obtenerMenuDelDia } from '@/features/inventario/services/menuDelDiaService.js';
import {
  obtenerProduccionDelDia,
  obtenerResumenDelDia,
  obtenerExistenciasCocina,
  registrarLote,
  registrarMerma,
} from '@/features/inventario/services/produccionService.js';

const platillos = ref([]);
const lotes = ref([]);
const resumen = ref([]);
const existencias = ref([]);
const cargando = ref(true);
const errorCarga = ref(false);

// Porciones escritas por platillo y platillo con un registro en curso
const porciones = reactive({});
const registrando = ref(null);

// Faltantes del último lote rechazado, para mostrarlos completos junto al platillo
const faltantes = reactive({});

// Solo se produce lo que está en el menú de hoy
const platillosDelMenu = computed(() => platillos.value.filter((p) => p.disponible));

const resumenPorPlatillo = computed(
  () => Object.fromEntries(resumen.value.map((fila) => [fila.platillo_id, fila]))
);

// Merma escrita por platillo y platillo con un guardado en curso
const mermaEscrita = reactive({});
const guardandoMerma = ref(null);

// Al cierre se anota merma de lo que se produjo hoy
const platillosConProduccion = computed(() => resumen.value.filter((f) => f.producidas > 0));

/**
 * Carga el menú del día y los lotes registrados hoy.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Inventario – RF-INV-003
 *
 * @returns {Promise<void>}
 */
async function cargar() {
  cargando.value = true;

  try {
    [platillos.value, lotes.value, resumen.value, existencias.value] = await Promise.all([
      obtenerMenuDelDia(),
      obtenerProduccionDelDia(),
      obtenerResumenDelDia(),
      obtenerExistenciasCocina(),
    ]);
    resumen.value.forEach((fila) => { mermaEscrita[fila.platillo_id] = fila.merma; });
    errorCarga.value = false;
  } catch {
    errorCarga.value = true;
  } finally {
    cargando.value = false;
  }
}

/**
 * Vuelve a pedir el resumen y el inventario de Cocina después de un lote o una merma.
 * Si falla, se conservan los datos anteriores: el registro ya quedó guardado.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Inventario – RF-INV-003
 *
 * @returns {Promise<void>}
 */
async function refrescarIndicadores() {
  try {
    [resumen.value, existencias.value] = await Promise.all([
      obtenerResumenDelDia(),
      obtenerExistenciasCocina(),
    ]);
  } catch {
    // Se mantienen los indicadores vigentes
  }
}

/**
 * Guarda (o corrige) la merma de hoy de un platillo.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Inventario – RF-INV-003
 *
 * @param   {Object} fila Fila del resumen del platillo.
 * @returns {Promise<void>}
 */
async function guardarMerma(fila) {
  const valor = Number(mermaEscrita[fila.platillo_id]);
  if (guardandoMerma.value !== null || !Number.isInteger(valor) || valor < 0) return;
  guardandoMerma.value = fila.platillo_id;

  try {
    const respuesta = await registrarMerma(fila.platillo_id, valor);
    toast.success(respuesta.message);
    await refrescarIndicadores();
  } catch (error) {
    toast.error(error.response?.data?.message ?? 'No se pudo guardar la merma.');
  } finally {
    guardandoMerma.value = null;
  }
}

/**
 * Indica si las porciones escritas para un platillo son un entero válido.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Inventario – RF-INV-003
 *
 * @param   {number} idPlatillo Platillo de la fila.
 * @returns {boolean} true si se puede registrar.
 */
function porcionesValidas(idPlatillo) {
  const valor = Number(porciones[idPlatillo]);
  return Number.isInteger(valor) && valor >= 1 && valor <= 9999;
}

/**
 * Registra el lote de un platillo; si el servidor lo rechaza por faltantes, los muestra.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Inventario – RF-INV-003
 *
 * @param   {Object} platillo Platillo de la fila.
 * @returns {Promise<void>}
 */
async function registrar(platillo) {
  if (registrando.value !== null || !porcionesValidas(platillo.id)) return;
  registrando.value = platillo.id;
  delete faltantes[platillo.id];

  try {
    const respuesta = await registrarLote(platillo.id, Number(porciones[platillo.id]));
    lotes.value = [respuesta.data, ...lotes.value];
    porciones[platillo.id] = '';
    toast.success(respuesta.message);
    await refrescarIndicadores();
  } catch (error) {
    const errores = error.response?.data?.errors ?? {};
    const mensajes = [...(errores.porciones ?? []), ...(errores.platillo_id ?? [])];

    if (mensajes.length > 0) {
      faltantes[platillo.id] = mensajes;
    } else {
      toast.error(error.response?.data?.message ?? 'No se pudo registrar el lote.');
    }
  } finally {
    registrando.value = null;
  }
}

/**
 * Da formato de hora corta a la fecha de registro de un lote.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Inventario – RF-INV-003
 *
 * @param   {string} fechaIso Fecha ISO del lote.
 * @returns {string} Ej. "11:05".
 */
function hora(fechaIso) {
  return new Date(fechaIso).toLocaleTimeString('es-SV', { hour: '2-digit', minute: '2-digit' });
}

onMounted(cargar);
</script>

<template>
  <div id="vista-produccion" class="flex min-h-[100dvh] flex-col bg-[#FAF7F4]">
    <Toaster rich-colors position="top-center" />

    <EncabezadoOperacion
      titulo="Producción del día"
      subtitulo="Registra cada lote; se descuenta del inventario de Cocina"
      :icono="CookingPot"
    />

    <main class="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
      <p v-if="cargando" class="py-6 text-center text-sm text-[#6B6B6B]">Cargando…</p>

      <div v-else-if="errorCarga" role="alert" class="flex flex-col items-center gap-3 py-6">
        <p class="text-sm font-semibold text-[#C62828]">No se pudo cargar la producción.</p>
        <button
          type="button"
          class="min-h-[44px] px-4 rounded-xl bg-[#F26A21] text-sm font-bold text-white"
          @click="cargar"
        >
          Reintentar
        </button>
      </div>

      <template v-else>
        <section>
          <h2 class="mb-2 text-sm font-black uppercase tracking-wide text-[#3D3D3D]">
            Menú de hoy
          </h2>
          <p
            v-if="platillosDelMenu.length === 0"
            class="rounded-2xl border border-[#E5E0DB] bg-white p-4 text-sm text-[#6B6B6B]"
          >
            No hay platillos en el menú de hoy. Márcalos primero en «Menú del día».
          </p>

          <ul v-else class="divide-y divide-[#E5E0DB] rounded-2xl border border-[#E5E0DB] bg-white">
            <li v-for="platillo in platillosDelMenu" :key="platillo.id" class="px-4 py-3">
              <form
                class="flex flex-wrap items-center gap-2"
                @submit.prevent="registrar(platillo)"
              >
                <span class="min-w-0 flex-1">
                  <span class="block truncate font-semibold text-[#111111]">
                    {{ platillo.nombre }}
                  </span>
                  <span
                    :data-testid="`indicadores-${platillo.id}`"
                    class="block text-xs text-[#6B6B6B]"
                  >
                    Producidas: {{ resumenPorPlatillo[platillo.id]?.producidas ?? 0 }}
                    · Vendidas: {{ resumenPorPlatillo[platillo.id]?.vendidas ?? 0 }}
                  </span>
                </span>
                <label :for="`porciones-${platillo.id}`" class="sr-only">
                  Porciones de {{ platillo.nombre }}
                </label>
                <input
                  :id="`porciones-${platillo.id}`"
                  v-model="porciones[platillo.id]"
                  type="number"
                  inputmode="numeric"
                  min="1"
                  max="9999"
                  step="1"
                  placeholder="Porciones"
                  class="min-h-[44px] w-28 px-3
                    rounded-xl border border-[#E5E0DB] bg-white
                    text-base font-semibold text-[#3D3D3D]
                    focus:outline-none focus:ring-2 focus:ring-[#F26A21]/30"
                />
                <button
                  type="submit"
                  :data-testid="`registrar-lote-${platillo.id}`"
                  :disabled="!porcionesValidas(platillo.id) || registrando !== null"
                  class="min-h-[44px] px-4
                    rounded-xl bg-[#F26A21] hover:bg-[#C24E12]
                    text-sm font-bold text-white
                    disabled:opacity-50"
                >
                  {{ registrando === platillo.id ? 'Registrando…' : 'Registrar lote' }}
                </button>
              </form>

              <!-- Faltantes con ícono y texto, no solo color (CLAUDE.md §10) -->
              <ul
                v-if="faltantes[platillo.id]"
                role="alert"
                :data-testid="`faltantes-${platillo.id}`"
                class="mt-2 space-y-1 rounded-xl border border-[#C62828]/30 bg-red-50 p-3"
              >
                <li
                  v-for="mensaje in faltantes[platillo.id]"
                  :key="mensaje"
                  class="flex gap-2 text-sm text-[#C62828]"
                >
                  <AlertTriangle :size="16" class="mt-0.5 shrink-0" />
                  {{ mensaje }}
                </li>
              </ul>
            </li>
          </ul>
        </section>

        <section>
          <h2 class="mb-1 text-sm font-black uppercase tracking-wide text-[#3D3D3D]">
            Merma al cierre
          </h2>
          <p class="mb-2 text-xs text-[#6B6B6B]">
            Porciones que sobraron. Es solo un dato: no vuelve al inventario.
          </p>
          <p
            v-if="platillosConProduccion.length === 0"
            class="rounded-2xl border border-[#E5E0DB] bg-white p-4 text-sm text-[#6B6B6B]"
          >
            Registra un lote para poder anotar su merma.
          </p>
          <ul
            v-else
            class="divide-y divide-[#E5E0DB] rounded-2xl border border-[#E5E0DB] bg-white"
          >
            <li v-for="fila in platillosConProduccion" :key="fila.platillo_id" class="px-4 py-3">
              <form class="flex flex-wrap items-center gap-2" @submit.prevent="guardarMerma(fila)">
                <span class="min-w-0 flex-1">
                  <span class="block truncate font-semibold text-[#111111]">{{ fila.nombre }}</span>
                  <span :data-testid="`cuadre-${fila.platillo_id}`" class="block text-xs">
                    <span class="text-[#6B6B6B]">
                      {{ fila.producidas }} producidas · {{ fila.vendidas }} vendidas
                      · {{ fila.merma }} merma ·
                    </span>
                    <!-- Texto explícito además del color (CLAUDE.md §10) -->
                    <span
                      class="font-semibold"
                      :class="fila.sin_cuadrar === 0 ? 'text-[#2E7D4F]' : 'text-[#C24E12]'"
                    >
                      {{ fila.sin_cuadrar === 0 ? 'cuadra' : `${fila.sin_cuadrar} sin cuadrar` }}
                    </span>
                  </span>
                </span>
                <label :for="`merma-${fila.platillo_id}`" class="sr-only">
                  Merma de {{ fila.nombre }}
                </label>
                <input
                  :id="`merma-${fila.platillo_id}`"
                  v-model="mermaEscrita[fila.platillo_id]"
                  type="number"
                  inputmode="numeric"
                  min="0"
                  max="9999"
                  step="1"
                  class="min-h-[44px] w-24 px-3
                    rounded-xl border border-[#E5E0DB] bg-white
                    text-base font-semibold text-[#3D3D3D]
                    focus:outline-none focus:ring-2 focus:ring-[#F26A21]/30"
                />
                <button
                  type="submit"
                  :data-testid="`guardar-merma-${fila.platillo_id}`"
                  :disabled="guardandoMerma !== null"
                  class="min-h-[44px] px-4
                    rounded-xl border border-[#E5E0DB] bg-white
                    text-sm font-bold text-[#3D3D3D]
                    disabled:opacity-50"
                >
                  Guardar merma
                </button>
              </form>
            </li>
          </ul>
        </section>

        <section>
          <h2 class="mb-2 text-sm font-black uppercase tracking-wide text-[#3D3D3D]">
            Inventario de Cocina
          </h2>
          <p
            v-if="existencias.length === 0"
            class="rounded-2xl border border-[#E5E0DB] bg-white p-4 text-sm text-[#6B6B6B]"
          >
            Cocina no tiene insumos. Pídelos con una requisición.
          </p>
          <ul
            v-else
            data-testid="inventario-cocina"
            class="divide-y divide-[#E5E0DB] rounded-2xl border border-[#E5E0DB] bg-white"
          >
            <li
              v-for="existencia in existencias"
              :key="existencia.insumo_id"
              class="flex justify-between gap-3 px-4 py-2 text-sm"
            >
              <span class="truncate text-[#111111]">{{ existencia.nombre }}</span>
              <span class="shrink-0 tabular-nums font-semibold text-[#3D3D3D]">
                {{ Number(existencia.stock_actual) }} {{ existencia.unidad_medida }}
              </span>
            </li>
          </ul>
        </section>

        <section>
          <h2 class="mb-2 text-sm font-black uppercase tracking-wide text-[#3D3D3D]">
            Lotes de hoy
          </h2>
          <p
            v-if="lotes.length === 0"
            class="rounded-2xl border border-[#E5E0DB] bg-white p-4 text-sm text-[#6B6B6B]"
          >
            Todavía no se registra ningún lote hoy.
          </p>
          <ul
            v-else
            data-testid="lotes-de-hoy"
            class="divide-y divide-[#E5E0DB] rounded-2xl border border-[#E5E0DB] bg-white"
          >
            <li
              v-for="lote in lotes"
              :key="lote.id"
              class="flex items-center justify-between gap-3 px-4 py-3 text-sm"
            >
              <span class="min-w-0">
                <span class="block truncate font-semibold text-[#111111]">
                  {{ lote.porciones }} × {{ lote.platillo?.nombre }}
                </span>
                <span class="block text-xs text-[#6B6B6B]">{{ lote.usuario?.name }}</span>
              </span>
              <span class="shrink-0 tabular-nums text-[#6B6B6B]">{{ hora(lote.created_at) }}</span>
            </li>
          </ul>
        </section>
      </template>
    </main>
  </div>
</template>
