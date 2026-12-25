<script setup>
/**
 * Pestaña de categorías de platillo del panel de configuración: listar, crear, editar
 * y activar o desactivar. La sección decide dónde aparece cada platillo en el POS.
 * No se borran porque los platillos las referencian.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Admin – US-ADM-03
 */
import { onMounted, reactive, ref } from 'vue';
import { toast } from 'vue-sonner';
import { Plus, Pencil, Power } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import ModalCatalogo from './ModalCatalogo.vue';
import {
  obtenerCategoriasPlatillo,
  crearCategoriaPlatillo,
  actualizarCategoriaPlatillo,
  alternarCategoriaPlatillo,
  interpretarError,
} from '../services/catalogoService.js';

// Secciones del POS; el texto explica al administrador dónde cae el platillo
const SECCIONES = [
  { valor: 'bandeja', etiqueta: 'Armar bandeja' },
  { valor: 'carta', etiqueta: 'A la carta' },
  { valor: 'bebida', etiqueta: 'Bebidas' },
];

const categorias = ref([]);
const cargando = ref(true);
const guardando = ref(false);
const modalAbierto = ref(false);
const errores = ref({});
const formulario = reactive({ id: null, nombre: '', seccion: 'bandeja', orden: '' });

onMounted(cargar);

/**
 * Trae del backend el catálogo completo de categorías.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Admin – US-ADM-03
 *
 * @returns {Promise<void>}
 */
async function cargar() {
  cargando.value = true;

  try {
    categorias.value = await obtenerCategoriasPlatillo();
  } catch (error) {
    toast.error(interpretarError(error, 'No se pudieron cargar las categorías.').mensaje);
  } finally {
    cargando.value = false;
  }
}

/**
 * Devuelve el texto de la sección del POS para mostrarlo en la tabla.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Admin – US-ADM-03
 *
 * @param   {string} seccion Valor de la sección.
 * @returns {string} Etiqueta legible.
 */
function etiquetaSeccion(seccion) {
  return SECCIONES.find((s) => s.valor === seccion)?.etiqueta ?? seccion;
}

/**
 * Abre el formulario vacío para crear, o con los datos de la categoría para editar.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Admin – US-ADM-03
 *
 * @param   {object|null} categoria Categoría a editar, o null para crear.
 * @returns {void}
 */
function abrirFormulario(categoria = null) {
  formulario.id = categoria?.id ?? null;
  formulario.nombre = categoria?.nombre ?? '';
  formulario.seccion = categoria?.seccion ?? 'bandeja';
  formulario.orden = categoria?.orden ?? '';
  errores.value = {};
  modalAbierto.value = true;
}

/**
 * Crea o edita la categoría según el formulario y recarga la tabla.
 * Sin orden, una categoría nueva queda al final.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Admin – US-ADM-03
 *
 * @returns {Promise<void>}
 */
async function guardar() {
  guardando.value = true;
  errores.value = {};

  try {
    const datos = { nombre: formulario.nombre, seccion: formulario.seccion };
    if (formulario.orden !== '' && formulario.orden !== null) {
      datos.orden = Number(formulario.orden);
    }

    const respuesta = formulario.id
      ? await actualizarCategoriaPlatillo(formulario.id, datos)
      : await crearCategoriaPlatillo(datos);

    toast.success(respuesta.message);
    modalAbierto.value = false;
    await cargar();
  } catch (error) {
    const { campos, mensaje } = interpretarError(error, 'No se pudo guardar la categoría.');
    errores.value = campos;
    toast.error(mensaje);
  } finally {
    guardando.value = false;
  }
}

/**
 * Activa o desactiva una categoría y recarga la tabla.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Admin – US-ADM-03
 *
 * @param   {object} categoria Categoría a alternar.
 * @returns {Promise<void>}
 */
async function alternar(categoria) {
  try {
    const respuesta = await alternarCategoriaPlatillo(categoria.id);
    toast.success(respuesta.message);
    await cargar();
  } catch (error) {
    toast.error(interpretarError(error, 'No se pudo cambiar el estado.').mensaje);
  }
}
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h2 class="text-lg font-bold text-[#3D3D3D]">Categorías de Platillo</h2>
        <p class="text-sm text-[#6B6B6B]">
          La sección decide dónde aparece cada platillo en el punto de venta. Las inactivas no
          se ofrecen al crear platillos, pero los que ya las tienen las conservan.
        </p>
      </div>
      <Button
        id="btn-nueva-categoria-platillo"
        class="h-10 rounded-xl bg-[#F26A21] px-4 text-white hover:bg-[#C24E12]"
        @click="abrirFormulario()"
      >
        <Plus :size="16" />
        Nueva categoría
      </Button>
    </div>

    <div class="overflow-hidden rounded-2xl border border-[#E5E0DB] bg-white">
      <p v-if="cargando" class="p-6 text-sm text-[#6B6B6B]">Cargando categorías…</p>
      <p v-else-if="categorias.length === 0" class="p-6 text-sm text-[#6B6B6B]">
        No hay categorías registradas.
      </p>

      <table v-else class="w-full text-left text-sm">
        <thead
          class="border-b border-[#E5E0DB] bg-[#FAF7F4]
            text-xs font-semibold uppercase text-[#6B6B6B]"
        >
          <tr>
            <th class="px-6 py-3">Orden</th>
            <th class="px-6 py-3">Nombre</th>
            <th class="px-6 py-3">Sección del POS</th>
            <th class="px-6 py-3 text-right">Platillos</th>
            <th class="px-6 py-3">Estado</th>
            <th class="px-6 py-3 text-right">Acciones</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-[#E5E0DB]">
          <tr v-for="categoria in categorias" :key="categoria.id">
            <td class="px-6 py-3 tabular-nums text-[#6B6B6B]">{{ categoria.orden }}</td>
            <td class="px-6 py-3 font-medium text-[#111111]">{{ categoria.nombre }}</td>
            <td class="px-6 py-3 text-[#3D3D3D]">{{ etiquetaSeccion(categoria.seccion) }}</td>
            <td class="px-6 py-3 text-right tabular-nums text-[#3D3D3D]">
              {{ categoria.platillos_count }}
            </td>
            <td class="px-6 py-3">
              <span
                class="rounded-full px-2.5 py-1 text-xs font-semibold"
                :class="categoria.activa
                  ? 'bg-[#2E7D4F]/10 text-[#2E7D4F]'
                  : 'bg-[#6B6B6B]/10 text-[#6B6B6B]'"
              >
                {{ categoria.activa ? 'Activa' : 'Inactiva' }}
              </span>
            </td>
            <td class="px-6 py-3">
              <div class="flex justify-end gap-2">
                <Button
                  variant="outline"
                  class="h-9 rounded-lg"
                  @click="abrirFormulario(categoria)"
                >
                  <Pencil :size="14" />
                  Editar
                </Button>
                <Button variant="outline" class="h-9 rounded-lg" @click="alternar(categoria)">
                  <Power :size="14" />
                  {{ categoria.activa ? 'Desactivar' : 'Activar' }}
                </Button>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <ModalCatalogo
      :abierto="modalAbierto"
      :titulo="formulario.id ? 'Editar categoría' : 'Nueva categoría'"
      :procesando="guardando"
      @confirmar="guardar"
      @cerrar="modalAbierto = false"
    >
      <div class="space-y-4">
        <div>
          <label
            for="categoria-nombre"
            class="mb-1 block text-xs font-semibold uppercase text-[#3D3D3D]"
          >
            Nombre
          </label>
          <Input
            id="categoria-nombre"
            v-model="formulario.nombre"
            maxlength="60"
            placeholder="Ej: Postre"
            class="h-10 rounded-xl"
            :aria-invalid="Boolean(errores.nombre)"
          />
          <p v-if="errores.nombre" class="mt-1 text-xs text-[#C62828]">{{ errores.nombre }}</p>
        </div>
        <div>
          <label
            for="categoria-seccion"
            class="mb-1 block text-xs font-semibold uppercase text-[#3D3D3D]"
          >
            Sección del POS
          </label>
          <select
            id="categoria-seccion"
            v-model="formulario.seccion"
            class="h-10 w-full px-3
              rounded-xl border border-[#E5E0DB] bg-white
              text-sm text-[#111111]"
            :aria-invalid="Boolean(errores.seccion)"
          >
            <option v-for="seccion in SECCIONES" :key="seccion.valor" :value="seccion.valor">
              {{ seccion.etiqueta }}
            </option>
          </select>
          <p v-if="errores.seccion" class="mt-1 text-xs text-[#C62828]">{{ errores.seccion }}</p>
        </div>
        <div>
          <label
            for="categoria-orden"
            class="mb-1 block text-xs font-semibold uppercase text-[#3D3D3D]"
          >
            Orden (opcional)
          </label>
          <Input
            id="categoria-orden"
            v-model="formulario.orden"
            type="number"
            min="0"
            max="999"
            step="1"
            placeholder="Vacío = al final"
            class="h-10 rounded-xl"
            :aria-invalid="Boolean(errores.orden)"
          />
          <p v-if="errores.orden" class="mt-1 text-xs text-[#C62828]">{{ errores.orden }}</p>
        </div>
      </div>
    </ModalCatalogo>
  </div>
</template>
