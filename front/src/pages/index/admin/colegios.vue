<template>
  <div>
    <div class="pageHead">
      <div>
        <h1>Colegios</h1>
        <p>Establecimientos registrados por RBD. Cada curso, asignatura propia, docente, usuario y estudiante pertenece a un colegio; los usuarios de un colegio solo ven sus datos.</p>
      </div>
      <q-btn
        v-if="$auth.hasPermission('colegios.crear') && $auth.user.colegio_global"
        label="+ Nuevo colegio" no-caps unelevated class="btnPrimary" @click="nuevo()"
      />
    </div>

    <div class="card">
      <div class="cardHead">
        <h3>Colegios <span class="badge blue q-ml-sm">{{ filtrados.length }}</span></h3>
        <div class="row q-gutter-sm">
          <q-select v-model="filtroRegion" :options="regiones" label="Región" dense outlined clearable style="min-width: 180px" />
          <q-input v-model="buscar" dense outlined clearable placeholder="Buscar por nombre, RBD o comuna" style="min-width: 260px">
            <template #prepend><q-icon name="fas fa-magnifying-glass" size="13px" /></template>
          </q-input>
        </div>
      </div>

      <q-table
        :rows="filtrados" :columns="columns" row-key="id" flat :loading="loading"
        :pagination="{ rowsPerPage: 0 }" hide-pagination class="adminTable" no-data-label="Sin colegios"
      >
        <template #body-cell-nombre="p">
          <q-td :props="p">
            <div class="row items-center no-wrap q-gutter-sm">
              <div class="logo">{{ iniciales(p.row.nombre) }}</div>
              <div>
                <b>{{ p.row.nombre }}</b>
                <div class="sub">{{ p.row.direccion }}<span v-if="p.row.comuna"> · {{ p.row.comuna }}</span></div>
              </div>
            </div>
          </q-td>
        </template>
        <template #body-cell-dependencia="p">
          <q-td :props="p">
            {{ p.row.dependencia || '—' }}
            <div class="sub">{{ p.row.sostenedor || 'Sin sostenedor registrado' }}</div>
          </q-td>
        </template>
        <template #body-cell-niveles="p">
          <q-td :props="p">
            <span v-for="n in (p.row.niveles || []).slice(0, 3)" :key="n" class="badge q-mr-xs q-mb-xs">{{ n }}</span>
            <span v-if="(p.row.niveles || []).length > 3" class="badge blue">
              +{{ p.row.niveles.length - 3 }}
              <q-tooltip>{{ p.row.niveles.slice(3).join(' · ') }}</q-tooltip>
            </span>
          </q-td>
        </template>
        <template #body-cell-estado="p">
          <q-td :props="p">
            <span v-if="p.row.activo" class="badge ok">Activo</span>
            <span v-else class="badge red">Inactivo</span>
            <span v-if="p.row.es_demo" class="badge q-ml-xs">Demo</span>
          </q-td>
        </template>
        <template #body-cell-acciones="p">
          <q-td :props="p">
            <MenuAcciones :acciones="[
              { label: 'Editar', icon: 'fas fa-pen', permiso: 'colegios.editar', click: () => editar(p.row) },
              ...(p.row.ficha_mineduc ? [{ label: 'Ficha Mineduc', icon: 'fas fa-arrow-up-right-from-square', click: () => abrir(p.row.ficha_mineduc) }] : []),
              ...(p.row.referencia_visual ? [{ label: 'Documento de referencia', icon: 'far fa-file-lines', click: () => abrir(p.row.referencia_visual) }] : []),
              ...($auth.user.colegio_global ? [{ label: 'Eliminar', icon: 'far fa-trash-can', peligro: true, permiso: 'colegios.eliminar', click: () => eliminar(p.row, `¿Eliminar ${p.row.nombre} (RBD ${p.row.rbd})? Solo se puede si no tiene usuarios, cursos ni estudiantes.`) }] : []),
            ]" />
          </q-td>
        </template>
      </q-table>
    </div>

    <q-dialog v-model="dialog">
      <q-card class="formCard" style="width: 720px; max-width: 95vw">
        <q-form @submit.prevent="guardar(payload())">
          <q-card-section class="formTitle">{{ form.id ? 'Editar colegio' : 'Nuevo colegio' }}</q-card-section>
          <q-card-section class="formGrid">
            <q-input v-model.number="form.rbd" label="RBD" type="number" outlined dense :rules="[v => !!v || 'Requerido']" hide-bottom-space />
            <q-input v-model.number="form.matricula_referencial" label="Matrícula referencial" type="number" outlined dense />
            <q-input v-model="form.nombre" label="Nombre del establecimiento" outlined dense class="full" :rules="[v => !!v || 'Requerido']" hide-bottom-space />
            <q-input v-model="form.direccion" label="Dirección" outlined dense />
            <q-input v-model="form.comuna" label="Comuna" outlined dense />
            <q-input v-model="form.region" label="Región" outlined dense />
            <q-input v-model="form.dependencia" label="Dependencia" outlined dense />
            <q-input v-model="form.sostenedor" label="Sostenedor" outlined dense class="full" />
            <q-select
              v-model="form.regimen_evaluacion" :options="REGIMENES" emit-value map-options outlined dense class="full"
              label="Régimen de evaluación (planilla de notas y libro)"
              hint="Semestral: marzo–julio y agosto–diciembre · Trimestral: marzo–mayo, junio–agosto y septiembre–diciembre. Al cambiarlo, las evaluaciones con fecha pasan a su nuevo período."
            />
            <q-input v-model="form.niveles" label="Niveles de enseñanza (separados por |)" type="textarea" autogrow outlined dense class="full" />
            <q-input v-model="form.ficha_mineduc" label="Ficha Mineduc (URL)" outlined dense class="full" />
            <q-input v-model="form.referencia_visual" label="Documento de referencia (URL)" outlined dense class="full" />
            <q-toggle v-model="form.activo" label="Activo (sus usuarios pueden iniciar sesión)" />
            <q-toggle v-model="form.es_demo" label="Colegio de demostración" />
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
import { ref, computed, onMounted } from 'vue'
import { useCrud } from '../../../composables/useCrud'
import MenuAcciones from '../../../components/MenuAcciones.vue'

definePage({ meta: { title: 'Colegios', permiso: 'colegios.ver' } })

const buscar = ref('')
const filtroRegion = ref(null)

const { rows, loading, dialog, saving, form, cargar, nuevo, editar, guardar, eliminar } = useCrud(
  'admin/colegios',
  () => ({
    rbd: null, nombre: '', direccion: '', comuna: '', region: '', dependencia: '', sostenedor: '', niveles: '',
    ficha_mineduc: '', referencia_visual: '', matricula_referencial: null, activo: true, es_demo: false, regimen_evaluacion: 'semestral',
  }),
  {
    nombre: 'Colegio',
    aForm: c => ({ ...c, niveles: (c.niveles || []).join(' | ') }),
  },
)

// Campos vacíos como null (las URL se validan solo si vienen)
function payload () {
  const f = { ...form.value }
  for (const k of ['direccion', 'comuna', 'region', 'dependencia', 'sostenedor', 'ficha_mineduc', 'referencia_visual']) f[k] = f[k] || null
  return f
}

const normalizar = t => (t || '').toString().normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
const regiones = computed(() => [...new Set(rows.value.map(c => c.region).filter(Boolean))].sort())
const filtrados = computed(() => {
  const q = normalizar(buscar.value)
  return rows.value.filter(c => (!filtroRegion.value || c.region === filtroRegion.value) &&
    (!q || normalizar(`${c.nombre} ${c.rbd} ${c.comuna}`).includes(q)))
})

const REGIMENES = [{ label: 'Semestral (2 semestres)', value: 'semestral' }, { label: 'Trimestral (3 trimestres)', value: 'trimestral' }]

const columns = [
  { name: 'acciones', label: '', field: 'id', align: 'left', style: 'width: 44px' },
  { name: 'rbd', label: 'RBD', field: 'rbd', align: 'left', sortable: true },
  { name: 'nombre', label: 'Colegio', field: 'nombre', align: 'left', sortable: true },
  { name: 'region', label: 'Región', field: 'region', align: 'left', sortable: true },
  { name: 'dependencia', label: 'Dependencia', field: 'dependencia', align: 'left' },
  { name: 'niveles', label: 'Niveles', field: r => (r.niveles || []).length, align: 'left' },
  { name: 'regimen', label: 'Régimen', field: r => (r.regimen_evaluacion === 'trimestral' ? 'Trimestral' : 'Semestral'), align: 'left', sortable: true },
  { name: 'usuarios', label: 'Usuarios', field: 'usuarios_count', align: 'center', sortable: true },
  { name: 'cursos', label: 'Cursos', field: 'cursos_count', align: 'center', sortable: true },
  { name: 'estudiantes', label: 'Estudiantes', field: 'estudiantes_count', align: 'center', sortable: true },
  { name: 'estado', label: 'Estado', field: 'activo', align: 'left' },
]

function iniciales (nombre) {
  return (nombre || '').split(' ').filter(w => w.length > 3).slice(0, 2).map(w => w[0]).join('').toUpperCase()
}

function abrir (url) {
  window.open(url, '_blank', 'noopener')
}

onMounted(cargar)
</script>

<style scoped>
.logo {
  width: 34px; height: 34px; border-radius: 10px; flex: none;
  display: grid; place-items: center;
  background: #e6eef6; color: #0f4f85; font-weight: 900; font-size: 11px;
}
.sub { color: #6d8090; font-size: 11px }
</style>
