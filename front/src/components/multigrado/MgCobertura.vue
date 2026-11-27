<template>
  <div class="card">
    <div class="cardHead">
      <div>
        <h3>Vista UTP · cobertura multigrado</h3>
        <p class="subtle">OA del nivel, planificados en aulas combinadas, trabajados (registrados en el libro) y evaluados, por curso de 1° a 6° Básico.</p>
      </div>
      <q-select
        v-model="asignaturaId" :options="asignaturas" option-value="id" option-label="nombre" emit-value map-options
        clearable dense outlined label="Asignatura" style="min-width: 240px"
      />
    </div>

    <q-linear-progress v-if="cargando" indeterminate color="positive" class="q-mb-sm" />

    <div v-if="datos" class="mgMatriz">
      <div class="head">Curso</div>
      <div class="head">OA del nivel</div>
      <div class="head">Planificados</div>
      <div class="head">Trabajados</div>
      <div class="head">Evaluados</div>
      <div class="head">Cobertura</div>
      <template v-for="f in datos.filas" :key="f.curso_id">
        <div><b :style="{ color: f.color }">{{ f.curso }}</b></div>
        <div>{{ f.oa_nivel }}</div>
        <div>{{ f.planificados }}</div>
        <div>{{ f.trabajados }}</div>
        <div>{{ f.evaluados }}</div>
        <div class="row items-center no-wrap">
          <span class="mgBarra"><i :style="{ width: f.cobertura + '%' }" /></span><b>{{ f.cobertura }}%</b>
        </div>
      </template>
      <div v-if="!datos.filas.length" class="vacio">No hay cursos de 1° a 6° Básico visibles este año.</div>
    </div>

    <div v-if="datos" class="mgStats">
      <div class="card"><h3>Planificaciones</h3><b>{{ datos.planificaciones }}</b><p class="subtle">{{ datos.publicadas }} registradas en el libro.</p></div>
      <div class="card"><h3>OA articulados</h3><b>{{ datos.articulados }}</b><p class="subtle">OA trabajados dentro de experiencias comunes.</p></div>
      <div class="card"><h3>OA pendientes</h3><b>{{ datos.pendientes }}</b><p class="subtle">Aún no trabajados; requieren experiencia específica o refuerzo.</p></div>
    </div>
    <div class="scopeNotice q-mt-md">
      La cobertura considera solo OA vigentes del catálogo oficial. "Trabajado" = la clase quedó registrada en el leccionario del curso.
    </div>
  </div>
</template>

<script setup>
import { getCurrentInstance, onMounted, ref, watch } from 'vue'
import { mensajeError } from '../../composables/useCrud'

defineProps({ asignaturas: { type: Array, default: () => [] } })

const { proxy } = getCurrentInstance()
const asignaturaId = ref(null)
const datos = ref(null)
const cargando = ref(false)

function cargar () {
  cargando.value = true
  proxy.$axios.get('multigrado/cobertura', { params: { asignatura_id: asignaturaId.value || undefined } })
    .then(res => { datos.value = res.data })
    .catch(err => proxy.$alert.error(mensajeError(err)))
    .finally(() => { cargando.value = false })
}

watch(asignaturaId, cargar)
onMounted(cargar)
</script>

<style scoped>
.cardHead { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap }
.cardHead h3 { margin: 0 0 4px }
.mgMatriz { display: grid; grid-template-columns: 150px repeat(5, minmax(90px, 1fr)); border: 1px solid #d9e4e0; border-radius: 12px; overflow: auto; margin-top: 10px }
.mgMatriz > div { padding: 9px 10px; border-bottom: 1px solid #e1e8e5; font-size: 12px }
.mgMatriz .head { background: #eaf5f0; color: #2b614f; font-weight: 900 }
.mgMatriz .vacio { grid-column: 1 / -1; color: #6d8090; text-align: center }
.mgBarra { display: inline-block; width: 90px; height: 7px; border-radius: 99px; background: #e5ece9; overflow: hidden; margin-right: 6px }
.mgBarra i { display: block; height: 100%; background: #2f8768 }
.mgStats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-top: 12px }
.mgStats h3 { margin: 0; font-size: 13px }
.mgStats b { font-size: 28px; color: #1f6d52 }
@media (max-width: 720px) { .mgStats { grid-template-columns: 1fr } }
</style>
