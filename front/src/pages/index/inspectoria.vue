<template>
  <q-page class="page">
    <div class="pageHead">
      <div>
        <h1>Inspectoría digital</h1>
        <p>
          Autoriza ingresos fuera de horario y salidas durante la jornada. Cada autorización queda en la pestaña
          <b>INSPECT.</b> del libro de clases del curso; no modifica la asistencia.
        </p>
      </div>
      <div v-if="puedeAutorizar" class="row q-gutter-sm items-center">
        <q-btn no-caps unelevated class="btnPrimary" icon="fas fa-right-to-bracket" label="Autorizar ingreso" @click="nuevo('ingreso')" />
        <q-btn no-caps unelevated color="negative" icon="fas fa-right-from-bracket" label="Autorizar salida" @click="nuevo('salida')" />
      </div>
    </div>

    <q-tabs v-if="puedeCertificar" v-model="tab" no-caps dense inline-label align="left" active-color="primary" class="q-mb-md">
      <q-tab name="registro" icon="fas fa-clipboard-list" label="Registro diario" />
      <q-tab name="certificados" icon="fas fa-stamp" label="Certificados" />
    </q-tabs>

    <template v-if="tab === 'registro'">
      <div class="kpis">
        <div class="kpi pos"><q-icon name="fas fa-right-to-bracket" /><div><b>{{ resumen.ingresos }}</b><span>Ingresos autorizados</span></div></div>
        <div class="kpi neg"><q-icon name="fas fa-right-from-bracket" /><div><b>{{ resumen.salidas }}</b><span>Salidas autorizadas</span></div></div>
        <div class="kpi"><q-icon name="fas fa-rotate-left" /><div><b>{{ resumen.regresos }}</b><span>Con regreso registrado</span></div></div>
        <div class="kpi aviso"><q-icon name="fas fa-bell" /><div><b>{{ avisos.length }}</b><span>Avisos de retiro por atender</span></div></div>
      </div>

      <div v-if="avisos.length" class="card q-mb-md">
        <b>Avisos de retiro enviados por las familias</b>
        <div v-for="a in avisos" :key="a.id" class="avisoFila">
          <div>
            <b>{{ a.estudiante }}</b> · {{ a.curso }}
            <div class="subtle">{{ fechaCl(a.fecha) }}{{ a.hora ? ` · ${a.hora}` : '' }} · {{ a.autor }}: {{ a.mensaje }}</div>
          </div>
          <q-btn v-if="a.fecha <= hoy" no-caps dense outline color="negative" class="q-px-sm" label="Autorizar salida" @click="desdeAviso(a)" />
        </div>
      </div>

      <div class="card">
        <div class="cardHead">
          <div class="row q-gutter-sm items-center">
            <q-btn flat round dense icon="fas fa-chevron-left" aria-label="Anterior" @click="mover(-1)" />
            <q-input v-model="fecha" type="date" dense outlined :label="periodo === 'dia' ? 'Día' : 'Mes de'" stack-label style="width: 160px" />
            <q-btn flat round dense icon="fas fa-chevron-right" aria-label="Siguiente" @click="mover(1)" />
            <q-btn-toggle
              v-model="periodo" no-caps unelevated dense toggle-color="primary" color="grey-2" text-color="grey-9"
              :options="[{ label: 'Día', value: 'dia' }, { label: 'Mes', value: 'mes' }]"
            />
            <q-select v-model="filtro.curso" :options="opcionesCurso" emit-value map-options dense outlined clearable label="Curso" style="min-width: 170px" />
            <q-btn-toggle
              v-model="filtro.tipo" no-caps unelevated dense toggle-color="primary" color="grey-2" text-color="grey-9"
              :options="[{ label: 'Todos', value: null }, { label: 'Ingresos', value: 'ingreso' }, { label: 'Salidas', value: 'salida' }]"
            />
          </div>
          <q-input v-model="filtro.texto" dense outlined clearable placeholder="Estudiante o RUN" style="min-width: 210px">
            <template #prepend><q-icon name="fas fa-magnifying-glass" size="14px" /></template>
          </q-input>
        </div>

        <q-table
          :rows="filtrados" :columns="columns" row-key="id" flat :loading="loading" :pagination="{ rowsPerPage: 25 }"
          class="adminTable" no-data-label="Sin ingresos ni salidas con estos filtros"
        >
          <template #body-cell-acciones="p">
            <q-td :props="p">
              <MenuAcciones :acciones="[
                { label: 'Registrar regreso', icon: 'fas fa-rotate-left', si: p.row.puede_regreso, click: () => abrirRegreso(p.row) },
                { label: 'Corregir', icon: 'fas fa-pen', si: p.row.puede_editar, click: () => editar(p.row) },
                { label: 'Ver libro del curso', icon: 'fas fa-book', permiso: ['libros.ver', 'clases.dictar'], to: `/libros/${p.row.curso_id}` },
                { label: 'Anular', icon: 'fas fa-ban', peligro: true, si: p.row.puede_anular, click: () => abrirAnular(p.row) },
              ]" />
            </q-td>
          </template>
          <template #body-cell-hora="p">
            <q-td :props="p">
              <b>{{ p.row.hora }}</b>
              <div v-if="periodo === 'mes'" class="subtle">{{ fechaCl(p.row.fecha) }}</div>
            </q-td>
          </template>
          <template #body-cell-tipo="p">
            <q-td :props="p">
              <span v-if="p.row.anulado" class="badge">Anulada</span>
              <span v-else class="badge" :class="p.row.tipo === 'ingreso' ? 'ok' : 'warn'">{{ p.row.tipo === 'ingreso' ? 'Ingreso' : 'Salida' }}</span>
              <div v-if="p.row.hora_regreso" class="subtle">Regresa {{ p.row.hora_regreso }}</div>
            </q-td>
          </template>
          <template #body-cell-estudiante="p">
            <q-td :props="p">
              <b>{{ p.row.estudiante }}</b>
              <div class="subtle">{{ p.row.curso }}<template v-if="variosColegios"> · {{ p.row.colegio }}</template> · {{ formatoRun(p.row.run) }}</div>
            </q-td>
          </template>
          <template #body-cell-motivo="p">
            <q-td :props="p" class="texto">
              {{ p.row.motivo_label }}<template v-if="p.row.justificado"> · justificado</template>
              <div v-if="p.row.observacion" class="subtle">{{ p.row.observacion }}</div>
              <div v-if="p.row.anulado" class="text-negative">Anulada por {{ p.row.anulado_por }}: {{ p.row.motivo_anulacion }}</div>
            </q-td>
          </template>
          <template #body-cell-retira="p">
            <q-td :props="p" class="texto">
              <template v-if="p.row.tipo === 'salida'">
                {{ p.row.retira_nombre || p.row.retira_relacion_label }}
                <div v-if="p.row.retira_nombre" class="subtle">{{ p.row.retira_relacion_label }}{{ p.row.retira_documento ? ` · ${p.row.retira_documento}` : '' }}</div>
              </template>
              <template v-else>—</template>
            </q-td>
          </template>
        </q-table>
      </div>
    </template>

    <!-- Certificados -->
    <div v-else class="card certificados">
      <div class="formTitle">Emitir certificados</div>
      <p class="subtle">Un solo PDF con una hoja por estudiante, con espacio para la firma y timbre de Dirección.</p>
      <q-option-group v-model="cert.tipo" :options="catalogos.certificados || []" type="radio" class="q-mb-md" />
      <div class="formGrid">
        <q-select v-model="cert.curso_id" :options="opcionesCurso" emit-value map-options label="Curso" outlined dense @update:model-value="cursoCertificado" />
        <q-select
          v-model="cert.estudiantes" :options="nominaCert" option-value="id" :option-label="etiquetaEstudiante" emit-value map-options multiple use-chips
          label="Estudiantes (vacío = todos los activos)" outlined dense :disable="!cert.curso_id" :loading="cargandoCert"
        />
      </div>
      <q-btn
        no-caps unelevated class="btnPrimary q-mt-md" icon="fas fa-file-pdf" label="Generar PDF"
        :disable="!cert.curso_id || !cert.tipo" :loading="generando" @click="generar"
      />
    </div>

    <!-- Autorizar / corregir -->
    <q-dialog v-model="dialog">
      <q-card class="formCard" style="width: 640px; max-width: 95vw">
        <q-form @submit.prevent="guardar">
          <q-card-section>
            <div class="formTitle">{{ form.id ? 'Corregir' : 'Autorizar' }} {{ form.tipo }}</div>
            <div class="subtle">Queda registrado en el libro de clases con tu nombre.</div>
          </q-card-section>
          <q-card-section class="q-pt-none formGrid">
            <q-select
              v-model="form.curso_id" :options="opcionesCurso" emit-value map-options label="Curso" outlined dense
              :rules="[v => !!v || 'Elige el curso']" @update:model-value="cambiarCurso"
            />
            <q-select
              v-model="form.estudiante_id" :options="nomina" option-value="id" :option-label="etiquetaEstudiante" emit-value map-options
              label="Estudiante" outlined dense :loading="cargandoNomina" :disable="!form.curso_id" :rules="[v => !!v || 'Elige al estudiante']"
              @update:model-value="limpiarRetira"
            />
            <q-input v-model="form.fecha" type="date" label="Fecha" stack-label outlined dense :max="hoy" :rules="[v => !!v || 'Indica la fecha']" />
            <q-input v-model="form.hora" type="time" label="Hora" stack-label outlined dense :rules="[v => !!v || 'Indica la hora']" />
            <q-select
              v-model="form.motivo" :options="catalogos.motivos?.[form.tipo] || []" emit-value map-options label="Motivo" outlined dense class="full"
              :rules="[v => !!v || 'Elige el motivo']"
            />
            <q-checkbox v-if="form.tipo === 'ingreso'" v-model="form.justificado" class="full" label="Justificado por el apoderado o con documento" />
            <template v-else>
              <div v-if="apoderado?.apoderado_nombre" class="full apoderado">
                <div><span class="subtle">Apoderado registrado</span><br><b>{{ apoderado.apoderado_nombre }}</b> · {{ formatoRun(apoderado.apoderado_run) }}{{ apoderado.apoderado_telefono ? ` · ${apoderado.apoderado_telefono}` : '' }}</div>
                <q-btn v-if="form.retira_relacion !== 'solo'" no-caps dense flat color="primary" label="Retira el apoderado" @click="retiraApoderado" />
              </div>
              <q-select
                v-model="form.retira_relacion" :options="catalogos.relaciones || []" emit-value map-options label="Quién retira" outlined dense class="full"
                :rules="[v => !!v || 'Indica quién retira']"
              />
              <template v-if="form.retira_relacion !== 'solo'">
                <q-input v-model="form.retira_nombre" label="Nombre de quien retira" outlined dense maxlength="150" :rules="[v => !!v?.trim() || 'Indica el nombre']" />
                <q-input v-model="form.retira_documento" label="RUN o documento" outlined dense maxlength="30" :rules="[v => !!v?.trim() || 'Indica el documento']" />
                <q-checkbox v-model="form.identidad_verificada" class="full" label="Verifiqué su identidad con el documento y que está autorizado(a) a retirar al estudiante" />
              </template>
            </template>
            <q-input
              v-model="form.observacion" type="textarea" autogrow outlined class="full" maxlength="1000"
              :label="observacionObligatoria ? 'Observación' : 'Observación (opcional)'"
              :placeholder="form.retira_relacion === 'solo' ? 'Cómo y cuándo autorizó el apoderado' : ''"
              :rules="[v => !observacionObligatoria || !!v?.trim() || 'Completa la observación']"
            />
          </q-card-section>
          <q-card-actions align="right">
            <q-btn flat no-caps label="Cancelar" v-close-popup />
            <q-btn
              type="submit" no-caps unelevated class="btnPrimary" :label="form.id ? 'Guardar corrección' : `Autorizar ${form.tipo}`" :loading="guardando"
              :disable="form.tipo === 'salida' && form.retira_relacion !== 'solo' && !form.identidad_verificada"
            />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>

    <!-- Regreso / anulación -->
    <q-dialog v-model="accion.abierta">
      <q-card class="formCard" style="width: 440px; max-width: 95vw">
        <q-form @submit.prevent="confirmarAccion">
          <q-card-section>
            <div class="formTitle">{{ accion.tipo === 'regreso' ? 'Registrar regreso' : 'Anular autorización' }}</div>
            <div class="subtle">{{ accion.pase?.estudiante }} · {{ accion.pase?.tipo }} de las {{ accion.pase?.hora }}</div>
          </q-card-section>
          <q-card-section class="q-pt-none">
            <q-input v-if="accion.tipo === 'regreso'" v-model="accion.hora" type="time" label="Hora de regreso" stack-label outlined dense :rules="[v => !!v || 'Indica la hora']" />
            <q-input
              v-else v-model="accion.motivo" type="textarea" autogrow label="Motivo de la anulación" outlined maxlength="300"
              hint="El registro no se borra: queda anulado en el libro." :rules="[v => (v || '').trim().length >= 5 || 'Explica el motivo']"
            />
          </q-card-section>
          <q-card-actions align="right">
            <q-btn flat no-caps label="Cancelar" v-close-popup />
            <q-btn
              type="submit" no-caps unelevated :color="accion.tipo === 'regreso' ? 'primary' : 'negative'"
              :label="accion.tipo === 'regreso' ? 'Registrar' : 'Anular'" :loading="guardando"
            />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { ref, computed, watch, onMounted, getCurrentInstance } from 'vue'
import { mensajeError } from '../../composables/useCrud'
import { formatoRun } from '../../composables/formato'
import { iso, fechaCl } from '../../composables/fechas'
import MenuAcciones from '../../components/MenuAcciones.vue'

definePage({ meta: { title: 'Inspectoría digital', permiso: ['inspectoria.ver', 'inspectoria.crear', 'clases.dictar'] } })

const { proxy } = getCurrentInstance()
const puedeAutorizar = computed(() => proxy.$auth.hasPermission('inspectoria.crear'))
// Los certificados los emite el libro: exigen ver los libros (o dictar clases, en sus cursos)
const puedeCertificar = computed(() => proxy.$auth.hasPermission(['libros.ver', 'clases.dictar']))
const tab = ref('registro')
const hoy = iso(new Date())
const horaActual = () => new Date().toTimeString().slice(0, 5)
const avisarError = err => proxy.$alert.error(mensajeError(err))

const columns = [
  { name: 'acciones', label: '', field: 'id', align: 'left', style: 'width: 44px' },
  { name: 'hora', label: 'Hora', field: r => `${r.fecha} ${r.hora}`, align: 'left', sortable: true },
  { name: 'tipo', label: 'Tipo', field: 'tipo', align: 'left', sortable: true },
  { name: 'estudiante', label: 'Estudiante', field: 'estudiante', align: 'left', sortable: true },
  { name: 'motivo', label: 'Motivo', field: 'motivo_label', align: 'left' },
  { name: 'retira', label: 'Retira', field: 'retira_nombre', align: 'left' },
  { name: 'autoriza', label: 'Autoriza', field: 'autorizado_por', align: 'left', sortable: true },
]

// ── Catálogos ──
const catalogos = ref({})
const cursos = computed(() => catalogos.value.cursos || [])
const variosColegios = computed(() => new Set(cursos.value.map(c => c.colegio_id)).size > 1)
const opcionesCurso = computed(() => cursos.value.map(c => ({ label: variosColegios.value ? `${c.nombre} · ${c.colegio}` : c.nombre, value: c.id })))
const etiquetaEstudiante = e => `${e.numero_lista}. ${e.nombre}${e.estado && e.estado !== 'activa' ? ' (no vigente)' : ''}`

// ── Registro diario ──
const fecha = ref(hoy)
const periodo = ref('dia')
const pases = ref([])
const avisos = ref([])
const loading = ref(false)
const filtro = ref({ curso: null, tipo: null, texto: '' })

const rango = computed(() => {
  if (periodo.value === 'dia') return { desde: fecha.value, hasta: fecha.value }
  const [a, m] = fecha.value.split('-').map(Number)
  return { desde: iso(new Date(a, m - 1, 1)), hasta: iso(new Date(a, m, 0)) }
})
const sinTildes = s => (s || '').toString().normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
const filtrados = computed(() => {
  const q = sinTildes(filtro.value.texto)
  return pases.value.filter(p =>
    (!filtro.value.curso || p.curso_id === filtro.value.curso) &&
    (!filtro.value.tipo || p.tipo === filtro.value.tipo) &&
    (!q || sinTildes(`${p.estudiante} ${p.run} ${formatoRun(p.run)}`).includes(q)))
})
const resumen = computed(() => {
  const v = filtrados.value.filter(p => !p.anulado)
  return {
    ingresos: v.filter(p => p.tipo === 'ingreso').length,
    salidas: v.filter(p => p.tipo === 'salida').length,
    regresos: v.filter(p => p.hora_regreso).length,
  }
})

let pedido = 0
function cargar () {
  if (!fecha.value) return
  const n = ++pedido
  loading.value = true
  return proxy.$axios.get('inspectoria', { params: rango.value })
    .then(res => {
      if (n !== pedido) return // llegó tarde: ya se pidió otra fecha
      pases.value = res.data.pases
      avisos.value = res.data.avisos
    })
    .catch(avisarError)
    .finally(() => { if (n === pedido) loading.value = false })
}
watch([fecha, periodo], cargar)

function mover (d) {
  const [a, m, dia] = (fecha.value || hoy).split('-').map(Number)
  fecha.value = iso(periodo.value === 'dia' ? new Date(a, m - 1, dia + d) : new Date(a, m - 1 + d, 1))
}

// ── Autorizar / corregir ──
const dialog = ref(false)
const guardando = ref(false)
const form = ref({})
const nomina = ref([])
const cargandoNomina = ref(false)
const apoderado = computed(() => nomina.value.find(e => e.id === form.value.estudiante_id))
const observacionObligatoria = computed(() => form.value.motivo === 'otro' || (form.value.tipo === 'salida' && form.value.retira_relacion === 'solo'))

function cargarNomina (cursoId) {
  nomina.value = []
  if (!cursoId) return
  cargandoNomina.value = true
  proxy.$axios.get(`inspectoria/cursos/${cursoId}/nomina`)
    .then(res => { if (form.value.curso_id === cursoId) nomina.value = res.data })
    .catch(avisarError)
    .finally(() => { cargandoNomina.value = false })
}

function abrir (datos) {
  form.value = {
    tipo: 'ingreso', curso_id: null, estudiante_id: null, motivo: null, fecha: hoy, hora: horaActual(), justificado: false,
    retira_relacion: null, retira_nombre: '', retira_documento: '', identidad_verificada: false, observacion: '', ...datos,
  }
  cargarNomina(form.value.curso_id)
  dialog.value = true
}

const nuevo = tipo => abrir({ tipo, curso_id: filtro.value.curso, motivo: tipo === 'ingreso' ? 'atraso' : null })
// La hora es la de la salida real (ahora), no la que anunció la familia
const desdeAviso = a => abrir({ tipo: 'salida', curso_id: a.curso_id, estudiante_id: a.estudiante_id, fecha: a.fecha,
  hora: a.fecha === hoy ? horaActual() : a.hora || '', observacion: `Aviso de la familia: ${a.mensaje}`.slice(0, 1000) })
const editar = p => abrir({
  id: p.id, tipo: p.tipo, curso_id: p.curso_id, estudiante_id: p.estudiante_id, motivo: p.motivo, fecha: p.fecha, hora: p.hora,
  justificado: p.justificado, retira_relacion: p.retira_relacion, retira_nombre: p.retira_nombre || '', retira_documento: p.retira_documento || '',
  observacion: p.observacion || '',
})

function limpiarRetira () {
  Object.assign(form.value, { retira_relacion: null, retira_nombre: '', retira_documento: '', identidad_verificada: false })
}
function cambiarCurso (id) {
  form.value.estudiante_id = null
  limpiarRetira()
  cargarNomina(id)
}
function retiraApoderado () {
  form.value.retira_nombre = apoderado.value.apoderado_nombre
  form.value.retira_documento = apoderado.value.apoderado_run || ''
  form.value.identidad_verificada = false
}

function guardar () {
  guardando.value = true
  const f = form.value
  const req = f.id ? proxy.$axios.put(`inspectoria/${f.id}`, f) : proxy.$axios.post('inspectoria', f)
  req
    .then(() => {
      proxy.$alert.success(f.id ? 'Autorización corregida' : `${f.tipo === 'ingreso' ? 'Ingreso autorizado' : 'Salida autorizada'} y registrado en el libro`)
      dialog.value = false
      cargar()
    })
    .catch(avisarError)
    .finally(() => { guardando.value = false })
}

// ── Regreso y anulación ──
const accion = ref({ abierta: false })
const abrirRegreso = pase => { accion.value = { abierta: true, tipo: 'regreso', pase, hora: pase.fecha === hoy ? horaActual() : '' } }
const abrirAnular = pase => { accion.value = { abierta: true, tipo: 'anular', pase, motivo: '' } }
function confirmarAccion () {
  const { tipo, pase, hora, motivo } = accion.value
  guardando.value = true
  proxy.$axios.post(`inspectoria/${pase.id}/${tipo}`, tipo === 'regreso' ? { hora } : { motivo })
    .then(() => {
      proxy.$alert.success(tipo === 'regreso' ? 'Regreso registrado' : 'Autorización anulada')
      accion.value.abierta = false
      cargar()
    })
    .catch(avisarError)
    .finally(() => { guardando.value = false })
}

// ── Certificados (los arma el libro: GET libros/{curso}/certificados) ──
const cert = ref({ tipo: 'alumno_regular', curso_id: null, estudiantes: [] })
const nominaCert = ref([])
const cargandoCert = ref(false)
const generando = ref(false)

function cursoCertificado (id) {
  cert.value.estudiantes = []
  nominaCert.value = []
  if (!id) return
  cargandoCert.value = true
  proxy.$axios.get(`inspectoria/cursos/${id}/nomina`, { params: { todas: 1 } })
    .then(res => { if (cert.value.curso_id === id) nominaCert.value = res.data })
    .catch(avisarError)
    .finally(() => { cargandoCert.value = false })
}

function generar () {
  const { tipo, curso_id: curso, estudiantes } = cert.value
  generando.value = true
  proxy.$axios.get(`libros/${curso}/certificados`, { params: { tipo, estudiantes: estudiantes || [] }, responseType: 'blob' })
    .then(res => {
      const url = URL.createObjectURL(res.data)
      const a = document.createElement('a')
      a.href = url
      a.download = `certificados-${tipo}-${cursos.value.find(c => c.id === curso)?.nombre || curso}.pdf`
        .normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9.]+/g, '-')
      a.click()
      setTimeout(() => URL.revokeObjectURL(url), 1000)
    })
    .catch(async err => {
      // Con responseType blob el error también llega como blob
      if (err.response?.data instanceof Blob) {
        try { err.response.data = JSON.parse(await err.response.data.text()) } catch { err.response.data = null }
      }
      avisarError(err)
    })
    .finally(() => { generando.value = false })
}

onMounted(() => {
  proxy.$axios.get('inspectoria/catalogos').then(res => { catalogos.value = res.data }).catch(avisarError)
  cargar()
})
</script>

<style scoped>
.kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; margin-bottom: 14px }
.kpi { display: flex; align-items: center; gap: 12px; background: #fff; border: 1px solid #d9e3ec; border-radius: 18px; padding: 14px 16px; box-shadow: 0 7px 22px rgba(22, 52, 80, .055) }
.kpi .q-icon { font-size: 18px; width: 40px; height: 40px; border-radius: 12px; background: #eaf3fb; color: #0f4f85 }
.kpi b { display: block; font-size: 24px; line-height: 1 }
.kpi span { font-size: 12px; color: #6d8090 }
.kpi.pos .q-icon { background: #eaf8f1; color: #17703f }
.kpi.neg .q-icon { background: #fdeef0; color: #bd1f2d }
.kpi.aviso .q-icon { background: #fff5e7; color: #b56b12 }
@media (max-width: 800px) { .kpis { grid-template-columns: 1fr 1fr } }

.avisoFila { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 0; border-top: 1px solid #e5edf3 }
.avisoFila:first-of-type { margin-top: 8px }
.texto { white-space: normal; min-width: 170px; max-width: 360px }
.apoderado { display: flex; align-items: center; justify-content: space-between; gap: 10px; background: #f4f8fb; border-radius: 12px; padding: 10px 12px }
.formGrid > * { min-width: 0 }
.certificados { max-width: 760px }
</style>
