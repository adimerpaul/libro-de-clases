<template>
  <q-page class="page">
    <div class="pageHead">
      <div>
        <h1>Certificados</h1>
        <p>Certificados, constancias e informes en PDF con los datos registrados en Liber. Los documentos con información sensible aparecen solo si tu perfil los puede emitir.</p>
      </div>
      <q-select v-model="anio" :options="anios" label="Año escolar" outlined dense style="width: 130px" />
    </div>

    <q-tabs v-if="verEstudiantes && verDocentes" v-model="tab" no-caps dense inline-label align="left" active-color="primary" class="q-mb-md">
      <q-tab name="estudiantes" icon="fas fa-user-graduate" label="Estudiantes" />
      <q-tab name="docentes" icon="fas fa-chalkboard-user" label="Docentes" />
    </q-tabs>

    <div class="card formulario">
      <CertificadosEstudiante v-if="tab === 'estudiantes'" :anio="anio" />
      <div v-else class="q-gutter-y-md">
        <q-select v-model="tipo" :options="tipos" emit-value map-options label="Documento" outlined dense />
        <q-select v-model="docente" :options="docentes" option-value="id" option-label="name" emit-value map-options label="Docente" outlined dense />
        <q-btn
          no-caps unelevated class="btnPrimary" icon="fas fa-file-pdf" label="Generar PDF"
          :disable="!tipo || !docente" :loading="generando" @click="generar"
        />
      </div>
    </div>
  </q-page>
</template>

<script setup>
import { ref, computed, onMounted, getCurrentInstance } from 'vue'
import { mensajeError } from '../../composables/useCrud'
import { descargarPdf } from '../../composables/descargas'
import CertificadosEstudiante from '../../components/CertificadosEstudiante.vue'

definePage({ meta: { title: 'Certificados', permiso: ['libros.ver', 'clases.dictar', 'pie.ver', 'emocional.ver', 'anotaciones.ver', 'docentes.ver'] } })

const { proxy } = getCurrentInstance()
const avisarError = err => proxy.$alert.error(mensajeError(err))

const actual = new Date().getFullYear()
const anios = [0, 1, 2, 3, 4].map(n => actual - n)
const anio = ref(actual)

const verDocentes = computed(() => proxy.$auth.hasPermission('docentes.ver'))
const verEstudiantes = computed(() => proxy.$auth.hasPermission(['libros.ver', 'clases.dictar', 'pie.ver', 'emocional.ver', 'anotaciones.ver']))
const tab = ref(verEstudiantes.value ? 'estudiantes' : 'docentes')

const tipos = ref([])
const docentes = ref([])
const tipo = ref(null)
const docente = ref(null)
const generando = ref(false)

function generar () {
  const doc = tipos.value.find(t => t.value === tipo.value).label
  const nombre = docentes.value.find(d => d.id === docente.value).name
  generando.value = true
  descargarPdf(proxy.$axios, `certificados/funcionarios/${docente.value}`, { tipo: tipo.value, anio: anio.value }, `${doc} ${nombre} ${anio.value}`)
    .catch(avisarError)
    .finally(() => { generando.value = false })
}

onMounted(() => {
  if (!verDocentes.value) return
  proxy.$axios.get('certificados/catalogos')
    .then(({ data }) => {
      tipos.value = data.tipos_funcionario
      docentes.value = data.docentes
      tipo.value = tipos.value[0]?.value || null
    })
    .catch(avisarError)
})
</script>

<style scoped>
.formulario { max-width: 760px }
</style>
