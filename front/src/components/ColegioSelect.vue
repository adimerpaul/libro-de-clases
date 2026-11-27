<template>
  <!-- Colegio de la sesión (usuario global): el mismo de la barra superior; emite "cambio" al cambiarlo -->
  <q-select
    :model-value="actual" :options="opciones" option-value="id" option-label="label"
    emit-value map-options outlined dense :label="label" :loading="cargando || cambiando"
    @update:model-value="elegir"
  >
    <template #prepend><q-icon name="fas fa-school" size="13px" /></template>
    <template #option="scope">
      <q-item v-bind="scope.itemProps">
        <q-item-section>
          <q-item-label>{{ scope.opt.label }}</q-item-label>
          <q-item-label caption>{{ scope.opt.caption }}</q-item-label>
        </q-item-section>
      </q-item>
    </template>
  </q-select>
</template>

<script setup>
import { onMounted } from 'vue'
import { useColegioSesion } from '../composables/colegio'

defineProps({ label: { type: String, default: 'Colegio' } })
const emit = defineEmits(['cambio'])

const { actual, opciones, cargando, cambiando, cargarColegios, cambiarColegio } = useColegioSesion()

function elegir (id) {
  cambiarColegio(id).then(cambio => { if (cambio) emit('cambio', id) })
}

onMounted(cargarColegios)
</script>
