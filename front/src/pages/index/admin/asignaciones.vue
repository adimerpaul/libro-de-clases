<template>
  <div>
    <div class="pageHead">
      <div>
        <h1>Asignación docente</h1>
        <p>Qué docente dicta cada asignatura en cada curso. Cada asignatura tiene un solo docente responsable por curso; esta carga alimenta el libro de clases.</p>
      </div>
      <q-btn v-if="$auth.hasPermission('asignaciones.crear')" label="+ Asignar asignatura" no-caps unelevated class="btnPrimary" @click="nuevaAsignacion" />
    </div>

    <div class="card">
      <div class="cardHead">
        <div class="filtros">
          <ColegioSelect v-if="$auth.user.colegio_global" style="min-width: 280px" @cambio="alCambiarColegio" />
          <q-select v-model="anio" :options="anios" dense outlined label="Año" style="width: 110px" @update:model-value="cambiarAnio" />
          <q-select
            v-model="cursoId" :options="cursos" option-value="id" option-label="nombre" emit-value map-options
            clearable dense outlined label="Curso" style="min-width: 180px" @update:model-value="filtrar"
          />
          <q-select
            v-model="docenteId" :options="docentes" option-value="id" option-label="name" emit-value map-options
            clearable dense outlined label="Docente" style="min-width: 240px" @update:model-value="filtrar"
          />
        </div>
        <div class="resumen">
          <span class="badge blue">{{ rows.length }} asignaciones</span>
          <span class="badge">{{ totalHoras }} h semanales</span>
          <span v-if="cursoSel" class="badge" :class="cursoSel.profesor_jefe ? 'ok' : 'red'">
            Jefatura: {{ cursoSel.profesor_jefe?.name || 'sin asignar' }}
          </span>
        </div>
      </div>

      <q-table
        :rows="rows" :columns="columns" row-key="id" flat :loading="loading"
        :pagination="{ rowsPerPage: 25 }" class="adminTable" no-data-label="Sin asignaciones con estos filtros"
      >
        <template #body-cell-asignatura="p">
          <q-td :props="p">
            <AsignaturaIcono :nombre="p.row.asignatura.nombre" :color="p.row.asignatura.color" />
            <b>{{ p.row.asignatura.nombre }}</b>
            <span class="subtle q-ml-xs">{{ p.row.asignatura.codigo }}</span>
          </q-td>
        </template>
        <template #body-cell-acciones="p">
          <q-td :props="p">
            <MenuAcciones :acciones="[
              { label: 'Cambiar docente u horas', icon: 'fas fa-pen', permiso: 'asignaciones.editar', click: () => editar(p.row) },
              { label: 'Quitar asignación', icon: 'far fa-trash-can', peligro: true, permiso: 'asignaciones.eliminar', click: () => eliminar(p.row, `¿Quitar ${p.row.asignatura.nombre} de ${p.row.curso.nombre} a ${p.row.docente.name}?`) },
            ]" />
          </q-td>
        </template>
      </q-table>
    </div>

    <q-dialog v-model="dialog">
      <q-card class="formCard">
        <q-form @submit.prevent="guardarAsignacion">
          <q-card-section class="formTitle">{{ form.id ? 'Editar asignación' : 'Asignar asignatura' }}</q-card-section>
          <q-card-section class="formGrid">
            <!-- Usuario global: el colegio filtra cursos, asignaturas y docentes del formulario -->
            <q-select
              v-if="$auth.user.colegio_global" v-model="form.colegio_id" :options="colegiosForm" option-value="id" option-label="label"
              emit-value map-options outlined dense label="Colegio" class="full" :disable="!!form.id"
              :rules="[v => !!v || 'Elige el colegio']" hide-bottom-space @update:model-value="alElegirColegioForm"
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
            <div v-else class="full text-caption text-grey-7">
              <q-icon name="fas fa-school" size="12px" class="q-mr-xs" />Colegio: <b>{{ $auth.user.colegio?.nombre }}</b>
            </div>
            <q-select
              v-model="form.curso_id" :options="cursosForm" option-value="id" option-label="nombre" emit-value map-options
              label="Curso" outlined dense :disable="!!form.id" :rules="[v => !!v || 'Requerido']" hide-bottom-space
            />
            <q-select v-model="form.horas_semanales" :options="HORAS" label="Horas semanales" clearable outlined dense />
            <q-select
              v-model="form.asignatura_id" :options="asignaturasDisponibles" option-value="id" option-label="nombre"
              emit-value map-options label="Asignatura" outlined dense class="full" :disable="!!form.id"
              :rules="[v => !!v || 'Requerido']" hide-bottom-space
              :hint="form.curso_id && !form.id ? 'Las que ya tienen docente en el curso aparecen bloqueadas' : ''"
            >
              <template #option="{ itemProps, opt }">
                <q-item v-bind="itemProps">
                  <q-item-section>
                    <q-item-label>{{ opt.nombre }}</q-item-label>
                    <q-item-label v-if="opt.motivo" caption>{{ opt.motivo }}</q-item-label>
                  </q-item-section>
                </q-item>
              </template>
            </q-select>
            <q-select
              v-model="form.docente_id" :options="docentesForm" option-value="id" option-label="name"
              emit-value map-options label="Docente" outlined dense class="full"
              :rules="[v => !!v || 'Requerido']" hide-bottom-space
              hint="Solo docentes de este colegio. Si trabaja en otro, agrégale este colegio en Usuarios → Colegios adicionales"
            />
          </q-card-section>
          <q-card-actions align="right">
            <q-btn flat no-caps label="Cancelar" v-close-popup />
            <q-btn type="submit" no-caps unelevated label="Guardar" class="btnPrimary" :loading="saving" />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, getCurrentInstance } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useCrud } from '../../../composables/useCrud'
import AsignaturaIcono from '../../../components/AsignaturaIcono.vue'
import MenuAcciones from '../../../components/MenuAcciones.vue'
import ColegioSelect from '../../../components/ColegioSelect.vue'
import { useColegioSesion } from '../../../composables/colegio'

definePage({ meta: { title: 'Asignación docente', permiso: 'asignaciones.ver' } })

const { proxy } = getCurrentInstance()
const route = useRoute()
const router = useRouter()

const actual = new Date().getFullYear()
const anios = [actual - 1, actual, actual + 1]
const HORAS = Array.from({ length: 45 }, (_, i) => i + 1) // horas semanales: 1 a 45
const anio = ref(route.query.anio ? Number(route.query.anio) : actual)
const cursoId = ref(route.query.curso ? Number(route.query.curso) : null)
const docenteId = ref(route.query.docente ? Number(route.query.docente) : null)

// Listas de los filtros de la página (colegio de la sesión)
const cursos = ref([])
const asignaturas = ref([])
const docentes = ref([])

const { rows, loading, dialog, saving, form, cargar, nuevo, editar, guardar, eliminar } = useCrud(
  'admin/asignaciones',
  () => ({ curso_id: null, asignatura_id: null, docente_id: null, horas_semanales: null, colegio_id: proxy.$auth.user.colegio?.id ?? null }),
  {
    nombre: 'Asignación',
    params: () => ({ anio: anio.value, curso_id: cursoId.value || undefined, docente_id: docenteId.value || undefined }),
    aForm: a => ({ id: a.id, curso_id: a.curso_id, asignatura_id: a.asignatura_id, docente_id: a.docente_id, horas_semanales: a.horas_semanales, colegio_id: a.colegio_id }),
  },
)

// Sin colegio elegido (usuario global) se muestra a qué colegio pertenece cada asignación
const columns = computed(() => [
  { name: 'acciones', label: '', field: 'id', align: 'left', style: 'width: 44px' },
  ...(proxy.$auth.user.colegio ? [] : [{ name: 'colegio', label: 'Colegio', field: r => r.curso?.colegio?.nombre, align: 'left', sortable: true }]),
  { name: 'curso', label: 'Curso', field: r => r.curso?.nombre, align: 'left', sortable: true },
  { name: 'asignatura', label: 'Asignatura', field: r => r.asignatura?.nombre, align: 'left', sortable: true },
  { name: 'docente', label: 'Docente', field: r => r.docente?.name, align: 'left', sortable: true },
  { name: 'horas', label: 'Horas', field: 'horas_semanales', align: 'center', format: v => v ?? '—' },
])

const cursoSel = computed(() => cursos.value.find(c => c.id === cursoId.value))
const totalHoras = computed(() => rows.value.reduce((s, r) => s + (r.horas_semanales || 0), 0))

// ── Formulario: cursos, asignaturas y docentes del colegio elegido ──
const { opciones: opcionesColegio, cargarColegios, cambiarColegio } = useColegioSesion()
const colegiosForm = computed(() => opcionesColegio.value.filter(o => o.id !== null))
const cursosForm = ref([])
const asignaturasForm = ref([])
const docentesForm = ref([])

function cargarListasForm (colegioId) {
  // Sin colegio propio en el formulario (usuario de un colegio) se usan las de la página
  if (!proxy.$auth.user.colegio_global) {
    cursosForm.value = cursos.value
    asignaturasForm.value = asignaturas.value
    docentesForm.value = docentes.value
    return
  }
  if (!colegioId) {
    cursosForm.value = []; asignaturasForm.value = []; docentesForm.value = []
    return
  }
  const params = { colegio_id: colegioId }
  proxy.$axios.get('admin/cursos', { params: { ...params, anio: anio.value } }).then(res => { cursosForm.value = res.data }).catch(() => {})
  proxy.$axios.get('admin/asignaturas', { params }).then(res => { asignaturasForm.value = res.data }).catch(() => {})
  proxy.$axios.get('admin/usuarios', { params: { ...params, permiso: 'clases.dictar' } })
    .then(res => { docentesForm.value = res.data.map(d => ({ ...d, disable: d.bloqueado })) })
    .catch(() => {})
}

function nuevaAsignacion () {
  // Con un curso filtrado, el colegio es el de ese curso
  nuevo({ curso_id: cursoId.value, docente_id: docenteId.value, colegio_id: cursoSel.value?.colegio_id ?? proxy.$auth.user.colegio?.id ?? null })
}

// Otro colegio en el formulario: se vacían curso, asignatura y docente
function alElegirColegioForm (id) {
  form.value.curso_id = null
  form.value.asignatura_id = null
  form.value.docente_id = null
  cargarListasForm(id)
}

// Se listan todas las asignaturas; las que ya tienen docente en el curso elegido (una por
// curso) o están inactivas aparecen bloqueadas, con el motivo.
const ocupadas = ref({}) // asignatura_id → nombre del docente
const asignaturasDisponibles = computed(() => {
  if (form.value.id) return asignaturasForm.value
  return asignaturasForm.value.map(a => {
    const docente = ocupadas.value[a.id]
    const motivo = docente ? `Ya asignada a ${docente}` : (!a.activo ? 'Inactiva' : '')
    return { ...a, motivo, disable: !!motivo }
  })
})

function filtrar () {
  router.replace({ query: { anio: anio.value, curso: cursoId.value || undefined, docente: docenteId.value || undefined } })
  cargar()
}

function cambiarAnio () {
  cursoId.value = null
  cargarCursos()
  filtrar()
}

function cargarCursos () {
  return proxy.$axios.get('admin/cursos', { params: { anio: anio.value } })
    .then(res => { cursos.value = res.data })
}

function cargarListas () {
  cargarCursos().catch(() => {})
  proxy.$axios.get('admin/asignaturas').then(res => { asignaturas.value = res.data }).catch(() => {})
  proxy.$axios.get('admin/usuarios', { params: { permiso: 'clases.dictar' } })
    .then(res => { docentes.value = res.data.map(d => ({ ...d, disable: d.bloqueado })) })
    .catch(() => {})
}

// Otro colegio en el filtro de la página (= colegio de la sesión): sus cursos, docentes y asignaciones
function alCambiarColegio () {
  cursoId.value = null
  docenteId.value = null
  cargarListas()
  filtrar()
}

// Si la asignación quedó en otro colegio que el de la sesión, se pasa a ese colegio para verla
function guardarAsignacion () {
  const colegio = form.value.colegio_id
  guardar().then(() => {
    const sesion = proxy.$auth.user.colegio?.id ?? null
    if (!dialog.value && proxy.$auth.user.colegio_global && sesion !== null && colegio && colegio !== sesion) {
      cambiarColegio(colegio).then(cambio => { if (cambio) alCambiarColegio() })
    }
  })
}

// Al abrir el formulario: las listas de su colegio
watch(dialog, abierto => {
  if (!abierto) return
  cargarColegios()
  cargarListasForm(form.value.colegio_id)
})

// Al elegir curso en el formulario se consultan sus asignaturas ya cubiertas
watch(() => [dialog.value, form.value.curso_id], ([abierto, curso]) => {
  ocupadas.value = {}
  if (!abierto || !curso || form.value.id) return
  proxy.$axios.get('admin/asignaciones', { params: { curso_id: curso } })
    .then(res => { ocupadas.value = Object.fromEntries(res.data.map(a => [a.asignatura_id, a.docente?.name || 'otro docente'])) })
})

onMounted(() => {
  cargar()
  cargarListas()
})
</script>

<style scoped>
.filtros { display: flex; gap: 10px; flex-wrap: wrap }
.resumen { display: flex; gap: 6px; flex-wrap: wrap }
</style>
