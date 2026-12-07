<template>
  <q-page class="page">
    <div class="pageHead">
      <div>
        <h1>Anotaciones</h1>
        <p v-if="colegios.length === 1" class="colegio"><q-icon name="fas fa-school" /> {{ colegios[0].nombre }} · RBD {{ colegios[0].rbd }}</p>
        <p v-else-if="colegios.length > 1" class="colegio"><q-icon name="fas fa-school" /> {{ colegios.length }} colegios · elige uno en el filtro o en la barra superior</p>
        <p>
          Hoja de vida del estudiante: registra anotaciones positivas y negativas (con su gravedad según el Reglamento Interno).
          Cada anotación queda en la pestaña <b>ANOTAC.</b> del libro de clases del curso.
        </p>
      </div>
      <div class="row q-gutter-sm items-center">
        <q-select v-model="anio" :options="anios" dense outlined label="Año escolar" style="width: 130px" @update:model-value="cargarTodo" />
        <q-btn v-if="cursosAnotar.length" no-caps unelevated class="btnPrimary" icon="fas fa-plus" label="Nueva anotación" @click="nueva()" />
      </div>
    </div>

    <div class="kpis">
      <div class="kpi pos"><q-icon name="fas fa-thumbs-up" /><div><b>{{ resumen.positivas }}</b><span>Positivas</span></div></div>
      <div class="kpi neg"><q-icon name="fas fa-thumbs-down" /><div><b>{{ resumen.negativas }}</b><span>Negativas</span></div></div>
      <div class="kpi grave"><q-icon name="fas fa-triangle-exclamation" /><div><b>{{ resumen.graves }}</b><span>Graves o gravísimas</span></div></div>
      <div class="kpi"><q-icon name="fas fa-user-graduate" /><div><b>{{ resumen.estudiantes }}</b><span>Estudiantes con anotaciones</span></div></div>
    </div>

    <div class="card">
      <div class="cardHead">
        <div class="row q-gutter-sm items-center">
          <q-select
            v-if="colegios.length > 1" v-model="filtro.colegio" :options="colegios.map(c => ({ label: c.nombre, value: c.id }))" emit-value map-options
            dense outlined clearable label="Colegio" style="min-width: 220px" @update:model-value="filtro.curso = null"
          />
          <q-select
            v-model="filtro.curso" :options="opcionesCurso" emit-value map-options dense outlined clearable
            label="Curso" style="min-width: 170px"
          />
          <q-btn-toggle
            v-model="filtro.tipo" no-caps unelevated dense toggle-color="primary" color="grey-2" text-color="grey-9"
            :options="[{ label: 'Todas', value: null }, { label: 'Positivas', value: 'positiva' }, { label: 'Negativas', value: 'negativa' }]"
          />
          <q-checkbox v-if="cursosAnotar.length" v-model="filtro.mias" dense label="Solo las mías" />
        </div>
        <q-input v-model="filtro.texto" dense outlined clearable placeholder="Estudiante, RUN o texto" style="min-width: 240px">
          <template #prepend><q-icon name="fas fa-magnifying-glass" size="14px" /></template>
        </q-input>
      </div>

      <q-table
        :rows="filtradas" :columns="columns" row-key="id" flat :loading="loading"
        :pagination="{ rowsPerPage: 25, sortBy: 'fecha', descending: true }" class="adminTable"
        no-data-label="Sin anotaciones con estos filtros"
      >
        <template #body-cell-acciones="p">
          <q-td :props="p">
            <MenuAcciones :acciones="[
              { label: 'Editar', icon: 'fas fa-pen', si: p.row.puede_editar, click: () => editar(p.row) },
              { label: 'Ver libro del curso', icon: 'fas fa-book', permiso: ['libros.ver', 'clases.dictar'], to: `/libros/${p.row.curso_id}` },
              { label: 'Eliminar', icon: 'fas fa-trash', peligro: true, si: p.row.puede_eliminar, click: () => eliminar(p.row) },
            ]" />
          </q-td>
        </template>
        <template #body-cell-estudiante="p">
          <q-td :props="p">
            <b>{{ p.row.estudiante }}</b>
            <div class="subtle">{{ p.row.curso }}<template v-if="colegios.length > 1"> · {{ p.row.colegio }}</template> · {{ formatoRun(p.row.run) }}</div>
          </q-td>
        </template>
        <template #body-cell-tipo="p">
          <q-td :props="p">
            <span v-if="p.row.tipo === 'positiva'" class="badge ok"><q-icon name="fas fa-thumbs-up" size="10px" /> Positiva</span>
            <span v-else class="badge" :class="p.row.gravedad === 'leve' ? 'warn' : 'red'">
              <q-icon name="fas fa-thumbs-down" size="10px" /> Negativa<template v-if="p.row.gravedad"> · {{ gravedadTxt[p.row.gravedad] }}</template>
            </span>
          </q-td>
        </template>
        <template #body-cell-descripcion="p">
          <q-td :props="p" class="descripcion">
            <div class="cat">{{ p.row.categoria_label }}<template v-if="p.row.asignatura"> · {{ p.row.asignatura }}</template></div>
            {{ p.row.descripcion }}
          </q-td>
        </template>
      </q-table>
    </div>

    <!-- Nueva / editar anotación -->
    <q-dialog v-model="dialog">
      <q-card class="formCard" style="width: 620px; max-width: 95vw">
        <q-form @submit.prevent="guardar">
          <q-card-section>
            <div class="formTitle">{{ form.id ? 'Editar anotación' : 'Nueva anotación' }}</div>
            <div class="subtle">Queda registrada con tu nombre y la fecha en la hoja de vida del libro de clases.</div>
          </q-card-section>
          <q-card-section class="q-pt-none formGrid">
            <div class="full tipos">
              <button type="button" class="tipo pos" :class="{ activo: form.tipo === 'positiva' }" @click="cambiarTipo('positiva')">
                <q-icon name="fas fa-thumbs-up" /> Positiva
              </button>
              <button type="button" class="tipo neg" :class="{ activo: form.tipo === 'negativa' }" @click="cambiarTipo('negativa')">
                <q-icon name="fas fa-thumbs-down" /> Negativa
              </button>
            </div>
            <q-select
              v-model="form.curso_id" :options="opcionesCursoAnotar" emit-value map-options label="Curso" outlined dense
              :rules="[v => !!v || 'Elige el curso']" @update:model-value="cambiarCurso"
            />
            <q-input v-model="form.fecha" type="date" label="Fecha" stack-label outlined dense :max="hoy" :rules="[v => !!v || 'Indica la fecha']" />
            <q-select
              v-model="form.estudiante_id" :options="nomina.estudiantes" option-value="id" :option-label="e => `${e.numero_lista}. ${e.nombre}`"
              emit-value map-options label="Estudiante" outlined dense class="full" :loading="cargandoNomina" :disable="!form.curso_id"
              :rules="[v => !!v || 'Elige al estudiante']"
            />
            <q-select
              v-model="form.categoria" :options="catalogos.categorias?.[form.tipo] || []" emit-value map-options
              label="Categoría" outlined dense :rules="[v => !!v || 'Elige la categoría']"
            />
            <q-select
              v-model="form.asignatura_id" :options="nomina.asignaturas" option-value="id" option-label="nombre" emit-value map-options
              clearable label="Asignatura (opcional)" outlined dense :disable="!form.curso_id"
            />
            <div v-if="form.tipo === 'negativa'" class="full">
              <div class="fieldLabel">Gravedad de la falta (Reglamento Interno)</div>
              <q-btn-toggle
                v-model="form.gravedad" no-caps unelevated dense toggle-color="negative" color="grey-2" text-color="grey-9"
                :options="catalogos.gravedades || []"
              />
            </div>
            <q-input
              v-model="form.descripcion" type="textarea" autogrow label="Observación" outlined class="full" maxlength="2000" counter
              :placeholder="form.tipo === 'positiva' ? 'Describe la conducta o el logro que se destaca' : 'Describe objetivamente el hecho observado'"
              :rules="[v => (v || '').trim().length >= 5 || 'Describe la anotación']"
            />
          </q-card-section>
          <q-card-actions align="right">
            <q-btn flat no-caps label="Cancelar" v-close-popup />
            <q-btn type="submit" no-caps unelevated class="btnPrimary" label="Guardar anotación" :loading="guardando" />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { ref, computed, watch, onMounted, getCurrentInstance } from 'vue'
import { useRoute } from 'vue-router'
import { mensajeError } from '../../composables/useCrud'
import { formatoRun } from '../../composables/formato'
import { iso, fechaCl } from '../../composables/fechas'
import MenuAcciones from '../../components/MenuAcciones.vue'

definePage({ meta: { title: 'Anotaciones', permiso: ['anotaciones.ver', 'anotaciones.crear', 'clases.dictar'] } })

const { proxy } = getCurrentInstance()
const route = useRoute()

const actual = new Date().getFullYear()
const anios = [actual - 1, actual, actual + 1]
const anio = ref(actual)
const hoy = iso(new Date())
const gravedadTxt = { leve: 'Leve', grave: 'Grave', gravisima: 'Gravísima' }

const columns = [
  { name: 'acciones', label: '', field: 'id', align: 'left', style: 'width: 44px' },
  { name: 'fecha', label: 'Fecha', field: 'fecha', align: 'left', format: fechaCl, sortable: true },
  { name: 'estudiante', label: 'Estudiante', field: 'estudiante', align: 'left', sortable: true },
  { name: 'tipo', label: 'Tipo', field: 'tipo', align: 'left', sortable: true },
  { name: 'descripcion', label: 'Observación', field: 'descripcion', align: 'left' },
  { name: 'autor', label: 'Registra', field: 'autor', align: 'left', sortable: true },
]

// ── Catálogos y listado ──
const catalogos = ref({})
const cursos = computed(() => catalogos.value.cursos || [])
const cursosAnotar = computed(() => catalogos.value.cursos_anotar || [])
// Colegios de los cursos visibles (un usuario global con "Todos los colegios" ve varios)
const colegios = computed(() => [...new Map(cursos.value.filter(c => c.colegio_id).map(c => [c.colegio_id, { id: c.colegio_id, nombre: c.colegio, rbd: c.rbd }])).values()])
const opcionesCurso = computed(() => cursos.value
  .filter(c => !filtro.value.colegio || c.colegio_id === filtro.value.colegio)
  .map(c => ({ label: colegios.value.length > 1 ? `${c.nombre} · ${c.colegio}` : c.nombre, value: c.id })))
const opcionesCursoAnotar = computed(() => opcionesCurso.value.filter(c => cursosAnotar.value.includes(c.value)))

const rows = ref([])
const loading = ref(false)
const filtro = ref({ colegio: null, curso: route.query.curso ? Number(route.query.curso) : null, tipo: null, mias: false, texto: '' })

const sinTildes = s => (s || '').toString().normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
const filtradas = computed(() => {
  const q = sinTildes(filtro.value.texto)
  return rows.value.filter(r =>
    (!filtro.value.colegio || r.colegio_id === filtro.value.colegio) &&
    (!filtro.value.curso || r.curso_id === filtro.value.curso) &&
    (!filtro.value.tipo || r.tipo === filtro.value.tipo) &&
    (!q || sinTildes(`${r.estudiante} ${r.run} ${r.descripcion} ${r.categoria_label}`).includes(q)))
})
const resumen = computed(() => {
  const f = filtradas.value
  return {
    positivas: f.filter(r => r.tipo === 'positiva').length,
    negativas: f.filter(r => r.tipo === 'negativa').length,
    graves: f.filter(r => ['grave', 'gravisima'].includes(r.gravedad)).length,
    estudiantes: new Set(f.map(r => r.estudiante_id)).size,
  }
})

function cargar () {
  loading.value = true
  return proxy.$axios.get('anotaciones', { params: { anio: anio.value, mias: filtro.value.mias ? 1 : undefined } })
    .then(res => { rows.value = res.data })
    .catch(err => proxy.$alert.error(mensajeError(err)))
    .finally(() => { loading.value = false })
}

function cargarTodo () {
  const catalogo = proxy.$axios.get('anotaciones/catalogos', { params: { anio: anio.value } })
    .then(res => { catalogos.value = res.data })
    .catch(err => proxy.$alert.error(mensajeError(err)))
  return Promise.all([catalogo, cargar()])
}

// "Solo las mías" se filtra en el servidor (las del docente en todos sus cursos)
watch(() => filtro.value.mias, cargar)

// ── Formulario ──
const dialog = ref(false)
const guardando = ref(false)
const form = ref({})
const nomina = ref({ estudiantes: [], asignaturas: [] })
const cargandoNomina = ref(false)

function cargarNomina (cursoId) {
  nomina.value = { estudiantes: [], asignaturas: [] }
  if (!cursoId) return
  cargandoNomina.value = true
  return proxy.$axios.get(`anotaciones/cursos/${cursoId}/nomina`)
    .then(res => { nomina.value = res.data })
    .catch(err => proxy.$alert.error(mensajeError(err)))
    .finally(() => { cargandoNomina.value = false })
}

function nueva () {
  const curso = cursosAnotar.value.includes(filtro.value.curso) ? filtro.value.curso : (cursosAnotar.value.length === 1 ? cursosAnotar.value[0] : null)
  form.value = { tipo: 'positiva', curso_id: curso, estudiante_id: null, asignatura_id: null, categoria: null, gravedad: null, fecha: hoy, descripcion: '' }
  cargarNomina(curso)
  dialog.value = true
}

function editar (r) {
  form.value = {
    id: r.id, tipo: r.tipo, curso_id: r.curso_id, estudiante_id: r.estudiante_id, asignatura_id: r.asignatura_id,
    categoria: r.categoria, gravedad: r.gravedad, fecha: r.fecha, descripcion: r.descripcion,
  }
  cargarNomina(r.curso_id)
  dialog.value = true
}

function cambiarTipo (tipo) {
  if (form.value.tipo === tipo) return
  form.value = { ...form.value, tipo, categoria: null, gravedad: tipo === 'negativa' ? 'leve' : null }
}

function cambiarCurso (id) {
  form.value.estudiante_id = null
  form.value.asignatura_id = null
  cargarNomina(id)
}

function guardar () {
  if (form.value.tipo === 'negativa' && !form.value.gravedad) {
    proxy.$alert.warning('Indica la gravedad de la falta.')
    return
  }
  guardando.value = true
  const payload = { ...form.value, descripcion: form.value.descripcion.trim() }
  const req = form.value.id ? proxy.$axios.put(`anotaciones/${form.value.id}`, payload) : proxy.$axios.post('anotaciones', payload)
  req
    .then(() => {
      proxy.$alert.success(form.value.id ? 'Anotación actualizada' : 'Anotación registrada en el libro')
      dialog.value = false
      cargar()
    })
    .catch(err => proxy.$alert.error(mensajeError(err)))
    .finally(() => { guardando.value = false })
}

function eliminar (r) {
  proxy.$alert.confirm(`¿Eliminar la anotación ${r.tipo} de ${r.estudiante} del ${fechaCl(r.fecha)}? Queda en el registro de auditoría.`).onOk(() => {
    proxy.$axios.delete(`anotaciones/${r.id}`)
      .then(res => { proxy.$alert.success(res.data.message); cargar() })
      .catch(err => proxy.$alert.error(mensajeError(err)))
  })
}

// Desde el libro de clases (?curso=ID&nueva=1): abre el formulario con ese curso
onMounted(() => cargarTodo().then(() => {
  if (route.query.nueva && cursosAnotar.value.length) nueva()
}))
</script>

<style scoped>
.kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; margin-bottom: 14px }
.kpi { display: flex; align-items: center; gap: 12px; background: #fff; border: 1px solid #d9e3ec; border-radius: 18px; padding: 14px 16px; box-shadow: 0 7px 22px rgba(22, 52, 80, .055) }
.kpi .q-icon { font-size: 18px; width: 40px; height: 40px; border-radius: 12px; background: #eaf3fb; color: #0f4f85 }
.kpi b { display: block; font-size: 24px; line-height: 1 }
.kpi span { font-size: 12px; color: #6d8090 }
.kpi.pos .q-icon { background: #eaf8f1; color: #17703f }
.kpi.neg .q-icon { background: #fdeef0; color: #bd1f2d }
.kpi.grave .q-icon { background: #fff5e7; color: #b56b12 }
@media (max-width: 800px) { .kpis { grid-template-columns: 1fr 1fr } }

.colegio { color: #0b2440; font-weight: 700; margin: 2px 0 4px }
.colegio .q-icon { color: #0f4f85; margin-right: 4px }

.descripcion { white-space: normal; min-width: 260px; max-width: 520px }
.descripcion .cat { font-size: 11px; font-weight: 800; color: #486477; margin-bottom: 2px }

.tipos { display: grid; grid-template-columns: 1fr 1fr; gap: 10px }
.tipo { border: 2px solid #d9e3ec; background: #fff; border-radius: 14px; padding: 12px; font: inherit; font-weight: 800; font-size: 14px; cursor: pointer; color: #486477 }
.tipo .q-icon { margin-right: 6px }
.tipo.pos.activo { border-color: #17703f; background: #eaf8f1; color: #17703f }
.tipo.neg.activo { border-color: #bd1f2d; background: #fdeef0; color: #bd1f2d }
.formGrid > * { min-width: 0 }
.fieldLabel { font-size: 12px; font-weight: 700; color: #486477; margin-bottom: 4px }
</style>
