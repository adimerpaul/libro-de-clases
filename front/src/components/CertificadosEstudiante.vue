<template>
  <div class="q-gutter-y-md">
    <q-select
      v-model="tipo" :options="tipos" emit-value map-options label="Documento" outlined dense :loading="cargando"
      :hint="tipos.find(t => t.value === tipo)?.categoria"
    >
      <template #option="{ itemProps, opt }">
        <q-item v-bind="itemProps">
          <q-item-section>
            <q-item-label>{{ opt.label }}</q-item-label>
            <q-item-label caption>{{ opt.categoria }}</q-item-label>
          </q-item-section>
        </q-item>
      </template>
    </q-select>
    <q-select v-if="!cursoId" v-model="curso" :options="opcionesCurso" emit-value map-options label="Curso" outlined dense :loading="cargando" />
    <q-select
      v-model="estudiantes" :options="nomina" option-value="id" :option-label="etiqueta" emit-value map-options multiple use-chips
      label="Estudiantes" outlined dense :disable="!curso" :loading="cargandoNomina"
      :hint="tipo === 'retiro' ? 'Vacío = todos los retirados y trasladados del curso' : 'Vacío = todos los activos con registros para el documento'"
    />
    <div class="subtle">Un solo PDF con una hoja por estudiante, con espacio para la firma y timbre de Dirección.</div>
    <q-btn
      no-caps unelevated class="btnPrimary" icon="fas fa-file-pdf" label="Generar PDF"
      :disable="!curso || !tipo" :loading="generando" @click="generar"
    />
  </div>
</template>

<script setup>
import { ref, computed, watch, getCurrentInstance } from 'vue'
import { mensajeError } from '../composables/useCrud'
import { descargarPdf } from '../composables/descargas'

// Certificados y constancias de los estudiantes de un curso (API certificados/*).
// cursoId fija el curso (libro de clases); sin él se elige entre los del año.
const props = defineProps({
  cursoId: { type: [Number, String], default: null },
  anio: { type: Number, default: () => new Date().getFullYear() },
})
const emit = defineEmits(['generado'])

const { proxy } = getCurrentInstance()
const avisarError = err => proxy.$alert.error(mensajeError(err))

const tipos = ref([])
const cursos = ref([])
const nomina = ref([])
const tipo = ref('alumno_regular')
const curso = ref(props.cursoId)
const estudiantes = ref([])
const cargando = ref(false)
const cargandoNomina = ref(false)
const generando = ref(false)

const variosColegios = computed(() => new Set(cursos.value.map(c => c.colegio_id)).size > 1)
const opcionesCurso = computed(() => cursos.value.map(c => ({ label: variosColegios.value ? `${c.nombre} · ${c.colegio}` : c.nombre, value: c.id })))
const etiqueta = e => `${e.numero_lista ?? '—'}. ${e.nombre}${e.estado !== 'activa' ? ` (${e.estado})` : ''}`

watch(() => props.anio, anio => {
  if (!props.cursoId) curso.value = null
  cargando.value = true
  proxy.$axios.get('certificados/catalogos', { params: { anio } })
    .then(({ data }) => {
      if (anio !== props.anio) return
      tipos.value = data.tipos
      cursos.value = data.cursos
      if (!data.tipos.some(t => t.value === tipo.value)) tipo.value = data.tipos[0]?.value || null
    })
    .catch(avisarError)
    .finally(() => { cargando.value = false })
}, { immediate: true })

watch(curso, id => {
  estudiantes.value = []
  nomina.value = []
  if (!id) return
  cargandoNomina.value = true
  proxy.$axios.get(`certificados/cursos/${id}/nomina`)
    .then(res => { if (curso.value === id) nomina.value = res.data })
    .catch(avisarError)
    .finally(() => { cargandoNomina.value = false })
}, { immediate: true })

function generar () {
  const doc = tipos.value.find(t => t.value === tipo.value)
  const nombreCurso = cursos.value.find(c => c.id === Number(curso.value))?.nombre || `curso ${curso.value}`
  generando.value = true
  descargarPdf(proxy.$axios, `certificados/cursos/${curso.value}`, { tipo: tipo.value, estudiantes: estudiantes.value || [] }, `${doc.label} ${nombreCurso}`)
    .then(() => emit('generado'))
    .catch(avisarError)
    .finally(() => { generando.value = false })
}
</script>
