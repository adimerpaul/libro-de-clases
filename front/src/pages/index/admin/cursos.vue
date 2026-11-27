<template>
  <div>
    <div class="pageHead">
      <div>
        <h1>Cursos</h1>
        <p>Cursos de cada año escolar con su profesor(a) jefe. Desde aquí se accede a la nómina de estudiantes y a la carga de asignaturas y docentes.</p>
      </div>
      <div class="row q-gutter-sm">
        <q-btn
          v-if="$auth.hasPermission('cursos.crear')" flat no-caps icon="far fa-copy" :label="`Copiar cursos a ${anio + 1}`"
          :loading="copiando" @click="copiarCursos"
        >
          <q-tooltip>Crea en {{ anio + 1 }} los mismos cursos (nivel y letra) de {{ anio }}, sin profesor jefe ni estudiantes</q-tooltip>
        </q-btn>
        <q-btn v-if="$auth.hasPermission('cursos.crear')" label="+ Nuevo curso" no-caps unelevated class="btnPrimary" @click="nuevo({ anio })" />
      </div>
    </div>

    <div class="card">
      <div class="cardHead">
        <h3>
          Cursos {{ anio }} <span class="badge blue q-ml-sm">{{ filtrados.length }}</span>
          <span class="badge q-ml-sm"><q-icon name="fas fa-school" size="10px" class="q-mr-xs" />{{ $auth.user.colegio?.nombre || 'Todos los colegios' }}</span>
        </h3>
        <div class="row q-gutter-sm">
          <ColegioSelect v-if="$auth.user.colegio_global" style="min-width: 300px" @cambio="alCambiarColegio" />
          <NivelSelect v-model="filtroNivel" label="Curso / Nivel" clearable style="min-width: 220px" />
          <q-select v-model="anio" :options="anios" dense outlined label="Año escolar" style="min-width: 150px" @update:model-value="cargar" />
        </div>
      </div>

      <q-table
        :rows="filtrados" :columns="columns" row-key="id" flat :loading="loading"
        :pagination="{ rowsPerPage: 0 }" hide-pagination class="adminTable" no-data-label="Sin cursos para este año"
      >
        <template #body-cell-nombre="p">
          <q-td :props="p"><b>{{ p.row.nombre }}</b></q-td>
        </template>
        <template #body-cell-colegio="p">
          <q-td :props="p">
            {{ p.row.colegio?.nombre }}
            <div class="text-caption text-grey-7">RBD {{ p.row.colegio?.rbd }}</div>
          </q-td>
        </template>
        <template #body-cell-jefe="p">
          <q-td :props="p">
            <span v-if="p.row.profesor_jefe">{{ p.row.profesor_jefe.name }}</span>
            <span v-else class="badge red">Sin profesor jefe</span>
          </q-td>
        </template>
        <template #body-cell-acciones="p">
          <q-td :props="p">
            <MenuAcciones :acciones="[
              { label: 'Editar', icon: 'fas fa-pen', permiso: 'cursos.editar', click: () => editar(p.row) },
              { label: 'Estudiantes (nómina)', icon: 'fas fa-people-roof', permiso: 'matriculas.ver', to: { path: '/matriculas', query: { curso: p.row.id, anio: p.row.anio } } },
              { label: 'Asignaturas y docentes', icon: 'fas fa-clipboard-user', permiso: 'asignaciones.ver', to: { path: '/admin/asignaciones', query: { curso: p.row.id, anio: p.row.anio } } },
              { label: 'Eliminar', icon: 'far fa-trash-can', peligro: true, permiso: 'cursos.eliminar', click: () => eliminar(p.row, `¿Eliminar ${p.row.nombre} ${p.row.anio}? También se quitan sus ${p.row.estudiantes_count} matrículas y ${p.row.asignaciones_count} asignaciones docentes.`) },
            ]" />
          </q-td>
        </template>
      </q-table>
    </div>

    <q-dialog v-model="dialog">
      <q-card class="formCard">
        <q-form @submit.prevent="guardarCurso">
          <q-card-section class="formTitle">{{ form.id ? 'Editar curso' : 'Nuevo curso' }}</q-card-section>
          <q-card-section class="formGrid">
            <!-- Usuario global: elige el colegio del curso; los demás crean siempre en su colegio -->
            <q-select
              v-if="$auth.user.colegio_global" v-model="form.colegio_id" :options="colegiosForm" option-value="id" option-label="label"
              emit-value map-options outlined dense label="Colegio" class="full" :rules="[v => !!v || 'Elige el colegio del curso']"
              hide-bottom-space @update:model-value="alElegirColegioForm"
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
            <NivelSelect v-model="form.nivel" label="Curso / Nivel" :rules="[v => !!v || 'Requerido']" hide-bottom-space />
            <q-input v-model="form.letra" label="Letra" outlined dense maxlength="2" :rules="[v => !!v || 'Requerido']" hide-bottom-space />
            <q-input v-model.number="form.anio" label="Año" type="number" outlined dense :rules="[v => !!v || 'Requerido']" hide-bottom-space />
            <q-select
              v-model="form.profesor_jefe_id" :options="docentes" option-value="id" option-label="name"
              emit-value map-options clearable label="Profesor(a) jefe" outlined dense class="full"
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
import { useCrud, mensajeError } from '../../../composables/useCrud'
import MenuAcciones from '../../../components/MenuAcciones.vue'
import NivelSelect from '../../../components/NivelSelect.vue'
import ColegioSelect from '../../../components/ColegioSelect.vue'
import { useColegioSesion } from '../../../composables/colegio'

definePage({ meta: { title: 'Cursos', permiso: 'cursos.ver' } })

const { proxy } = getCurrentInstance()
const filtroNivel = ref(null)

const actual = new Date().getFullYear()
const anio = ref(actual)
const anios = [actual - 1, actual, actual + 1, actual + 2]
const docentes = ref([])
const copiando = ref(false)

// Prepara el año siguiente con los mismos cursos (sin jefaturas, asignaciones ni estudiantes)
function copiarCursos () {
  const hacia = anio.value + 1
  proxy.$alert.confirm(`¿Crear en ${hacia} los cursos de ${anio.value} que aún no existan? No se copian profesores jefe, asignaturas ni estudiantes.`).onOk(() => {
    copiando.value = true
    proxy.$axios.post('admin/cursos/copiar', { desde_anio: anio.value, hacia_anio: hacia })
      .then(res => {
        proxy.$alert.success(res.data.message)
        anio.value = hacia
        cargar()
      })
      .catch(err => proxy.$alert.error(mensajeError(err)))
      .finally(() => { copiando.value = false })
  })
}

const { rows, loading, dialog, saving, form, cargar, nuevo, editar, guardar, eliminar } = useCrud(
  'admin/cursos',
  // Un curso nuevo va al colegio de la sesión (el usuario global puede elegir otro en el formulario)
  () => ({ anio: anio.value, nivel: null, letra: 'A', profesor_jefe_id: null, colegio_id: proxy.$auth.user.colegio?.id ?? null }),
  {
    nombre: 'Curso',
    params: () => ({ anio: anio.value }),
    aForm: c => ({ id: c.id, anio: c.anio, nivel: c.nivel, letra: c.letra, profesor_jefe_id: c.profesor_jefe_id, colegio_id: c.colegio_id }),
  },
)

const filtrados = computed(() => filtroNivel.value ? rows.value.filter(c => c.nivel === filtroNivel.value) : rows.value)

// Sin colegio elegido (usuario global) se muestra a qué colegio pertenece cada curso
const columns = computed(() => [
  { name: 'acciones', label: '', field: 'id', align: 'left', style: 'width: 44px' },
  { name: 'nombre', label: 'Curso', field: 'nombre', align: 'left' },
  ...(proxy.$auth.user.colegio ? [] : [{ name: 'colegio', label: 'Colegio', field: r => r.colegio?.nombre, align: 'left', sortable: true }]),
  { name: 'jefe', label: 'Profesor(a) jefe', field: r => r.profesor_jefe?.name, align: 'left' },
  { name: 'estudiantes', label: 'Estudiantes', field: 'estudiantes_count', align: 'center' },
  { name: 'asignaturas', label: 'Asignaturas', field: 'asignaciones_count', align: 'center' },
])

// ── Colegio del curso (formulario) ──
const { opciones: opcionesColegio, cargarColegios, cambiarColegio } = useColegioSesion()
const colegiosForm = computed(() => opcionesColegio.value.filter(o => o.id !== null))

// Docentes que pueden ser profesor(a) jefe: los del colegio del curso
function cargarDocentes (colegioId = null) {
  const params = { permiso: 'clases.dictar', ...(colegioId ? { colegio_id: colegioId } : {}) }
  return proxy.$axios.get('admin/usuarios', { params })
    .then(res => { docentes.value = res.data.filter(d => !d.bloqueado) })
    .catch(() => {})
}

// Al abrir el formulario: los docentes de su colegio
watch(dialog, abierto => {
  if (!abierto) return
  cargarColegios()
  cargarDocentes(form.value.colegio_id)
})

// Otro colegio en el formulario: el profesor jefe debe ser de ese colegio
function alElegirColegioForm (id) {
  form.value.profesor_jefe_id = null
  cargarDocentes(id)
}

// Si el curso quedó en otro colegio que el de la sesión, se pasa a ese colegio para verlo en la lista
function guardarCurso () {
  const colegio = form.value.colegio_id
  guardar().then(() => {
    const sesion = proxy.$auth.user.colegio?.id ?? null
    if (!dialog.value && proxy.$auth.user.colegio_global && sesion !== null && colegio && colegio !== sesion) {
      cambiarColegio(colegio).then(cambio => { if (cambio) cargar() })
    }
  })
}

// Otro colegio en el filtro de la página (= colegio de la sesión): sus cursos y docentes
function alCambiarColegio () {
  cargar()
  cargarDocentes()
}

onMounted(() => {
  cargar()
  cargarDocentes()
})
</script>
