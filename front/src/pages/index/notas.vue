<template>
  <q-page class="page">
    <div class="pageHead">
      <div>
        <h1>Notas</h1>
        <p>
          Planilla de evaluaciones por curso y asignatura, como en el libro físico. Escala 1,0 a 7,0: escribe <b>65</b> o <b>6,5</b>.
          Los promedios los calcula el sistema y quedan en el libro de clases.
        </p>
      </div>
      <div class="row q-gutter-sm">
        <q-btn v-if="planilla" flat no-caps icon="fas fa-book" label="Ver en el libro" :to="`/libros/${planilla.asignacion.curso.id}`" />
        <q-btn v-if="planilla?.puede.crear" no-caps unelevated class="btnPrimary" icon="fas fa-plus" label="Evaluación" @click="nuevaEvaluacion" />
      </div>
    </div>

    <div class="card barra">
      <!-- Usuario global: el colegio de la página es el de la sesión (barra superior) -->
      <ColegioSelect v-if="$auth.user.colegio_global" style="min-width: 260px" @cambio="cambiarColegio" />
      <q-select v-model="anio" :options="anios" dense outlined label="Año" style="width: 110px" @update:model-value="cargarAsignaciones" />
      <q-select
        v-model="asignacionId" :options="opciones" emit-value map-options dense outlined label="Curso y asignatura"
        style="min-width: 320px" :loading="cargandoLista" @update:model-value="abrir"
      >
        <template #option="{ opt, itemProps }">
          <q-item v-bind="itemProps">
            <q-item-section>
              <q-item-label>{{ opt.label }}</q-item-label>
              <q-item-label caption>{{ opt.caption }}</q-item-label>
            </q-item-section>
          </q-item>
        </template>
      </q-select>
      <q-btn-toggle
        v-model="periodo" no-caps unelevated dense toggle-color="primary" color="grey-2" text-color="grey-9"
        :options="[...periodos.map(p => ({ label: p.nombre, value: p.numero })), { label: 'Año completo', value: 0 }]"
      />
      <q-space />
      <template v-if="planilla">
        <span class="badge blue">Promedio curso {{ fmt(planilla.resumen.promedio_curso) }}</span>
        <span v-if="planilla.resumen.bajo_aprobacion" class="badge red">{{ planilla.resumen.bajo_aprobacion }} bajo 4,0</span>
      </template>
    </div>

    <div v-if="!cargandoLista && !asignaciones.length" class="card vacio">
      <q-icon name="fas fa-table-list" size="30px" />
      <b>No hay asignaturas para mostrar</b>
      <span class="subtle">El docente ve las de su carga del año (Administrador → Asignación docente).</span>
    </div>

    <div v-else-if="planilla" class="card hoja">
      <div class="hojaHead">
        <div>
          <span class="eyebrow">Evaluaciones · {{ planilla.asignacion.curso.nombre }} · {{ planilla.asignacion.curso.anio }}</span>
          <h3>{{ planilla.asignacion.asignatura.nombre }}</h3>
          <small class="subtle">Docente: {{ planilla.asignacion.docente || '—' }}<template v-if="!planilla.puede.editar"> · <q-icon name="fas fa-lock" size="10px" /> solo lectura</template></small>
        </div>
        <div v-if="planilla.puede.editar" class="row items-center q-gutter-sm">
          <span v-if="errores" class="badge red">{{ errores }} nota(s) inválida(s)</span>
          <span v-if="cambios" class="badge warn">{{ cambios }} cambio(s) sin guardar</span>
          <q-btn flat no-caps label="Descartar" :disable="!cambios" @click="descartar" />
          <q-btn no-caps unelevated class="btnPrimary" icon="far fa-floppy-disk" label="Guardar notas" :disable="!cambios || errores > 0" :loading="guardando" @click="guardar" />
        </div>
      </div>

      <q-linear-progress v-if="cargando" indeterminate color="primary" />

      <div class="tablaWrap">
        <table class="planilla">
          <thead>
            <tr>
              <th class="num">N°</th>
              <th class="nombre">Lista completa de alumnos(as)</th>
              <th
                v-for="c in columnas" :key="c.clave" class="col" :class="{ instr: c.tipo === 'instrumento', nopromedia: !c.promedia }"
                @click="editarColumna(c)"
              >
                <div class="vertical">{{ c.nombre }}</div>
                <div class="colMeta">
                  <span>{{ c.fecha ? fechaCorta(c.fecha) : 'sin fecha' }}</span>
                  <span v-if="c.coeficiente > 1" class="coef">×{{ c.coeficiente }}</span>
                  <q-icon v-if="c.tipo === 'instrumento'" name="fas fa-flask" size="9px" />
                </div>
                <q-tooltip max-width="260px">
                  <b>{{ c.nombre }}</b><br>
                  {{ nombrePeriodo(c.periodo) }}<template v-if="c.coeficiente > 1"> · coeficiente {{ c.coeficiente }}</template><template v-if="!c.promedia"> · no promedia</template>
                  <template v-if="c.oa"><br>OA {{ c.oa }}</template>
                  <br>{{ c.tipo === 'instrumento' ? 'Instrumento: sus notas se registran en Evaluaciones.' : (planilla.puede.editar ? 'Clic para editar la evaluación.' : '') }}
                </q-tooltip>
              </th>
              <th v-if="!columnas.length" class="col vacia">Sin evaluaciones</th>
              <th v-for="p in periodosVisibles" :key="p.numero" class="prom">X̄ {{ p.corto }}</th>
              <th v-if="periodo === 0" class="prom final">Anual</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(e, fila) in planilla.estudiantes" :key="e.id" :class="{ retirado: e.estado !== 'activa' }">
              <td class="num">{{ e.numero }}</td>
              <td class="nombre">
                {{ e.nombre }}
                <span v-if="e.estado !== 'activa'" class="badge q-ml-xs">{{ e.estado }}</span>
              </td>
              <td v-for="(c, col) in columnas" :key="c.clave" class="celda" :class="claseCelda(e, c)">
                <input
                  v-if="editable(e, c)" :ref="el => registrar(fila, col, el)" :value="valorCelda(e, c)" inputmode="decimal" maxlength="4"
                  :aria-label="`Nota de ${e.nombre} en ${c.nombre}`"
                  @input="escribir(e, c, $event.target.value)" @keydown="mover($event, fila, col)" @focus="$event.target.select()"
                >
                <span v-else>{{ fmt(e.notas[c.clave]) }}</span>
              </td>
              <td v-if="!columnas.length" />
              <td v-for="p in periodosVisibles" :key="p.numero" class="prom" :class="{ rojo: bajo(e.promedios.periodos[p.numero]) }">{{ fmt(e.promedios.periodos[p.numero]) }}</td>
              <td v-if="periodo === 0" class="prom final" :class="{ rojo: bajo(e.promedios.final) }">{{ fmt(e.promedios.final) }}</td>
            </tr>
          </tbody>
          <tfoot>
            <tr>
              <td class="num" />
              <td class="nombre"><b>X̄ curso</b></td>
              <td v-for="c in columnas" :key="c.clave" class="celda" :class="{ rojo: bajo(c.promedio) }">{{ fmt(c.promedio) }}</td>
              <td v-if="!columnas.length" />
              <td v-for="p in periodosVisibles" :key="p.numero" class="prom" />
              <td v-if="periodo === 0" class="prom final">{{ fmt(planilla.resumen.promedio_curso) }}</td>
            </tr>
          </tfoot>
        </table>
      </div>

      <div class="scopeNotice q-mt-md">
        Promedio de cada período = promedio ponderado por coeficiente de las evaluaciones que promedian (un diagnóstico puede no promediar);
        anual = promedio de los {{ planilla.regimen === 'trimestral' ? 'trimestres' : 'semestres' }} (régimen del colegio, en Administrador → Colegios). Los promedios se actualizan al guardar. Las columnas con <q-icon name="fas fa-flask" size="10px" /> vienen de
        Evaluaciones + corrector. Cada nota queda registrada en la auditoría con quién y cuándo la cambió.
      </div>
    </div>

    <!-- Evaluación (columna de la planilla) -->
    <q-dialog v-model="dlg">
      <q-card style="width: 520px; max-width: 95vw; border-radius: 18px">
        <q-form @submit.prevent="guardarEvaluacion">
          <q-card-section>
            <div class="text-h6">{{ form.id ? 'Editar evaluación' : 'Nueva evaluación' }}</div>
            <div class="subtle">{{ planilla?.asignacion.asignatura.nombre }} · {{ planilla?.asignacion.curso.nombre }}</div>
          </q-card-section>
          <q-card-section class="formGrid">
            <q-input v-model="form.nombre" label="Nombre o contenido evaluado" outlined dense class="full" autofocus :rules="[v => !!v || 'Requerido']" hide-bottom-space :readonly="!planilla?.puede.editar && !!form.id" />
            <q-input v-model="form.fecha" type="date" label="Fecha" outlined dense stack-label @update:model-value="periodoSegunFecha" />
            <q-select v-model="form.periodo" :options="periodos.map(p => ({ label: p.nombre, value: p.numero }))" emit-value map-options label="Período" outlined dense />
            <q-select v-model="form.coeficiente" :options="[1, 2, 3]" label="Coeficiente" outlined dense />
            <q-toggle v-model="form.promedia" label="Promedia (desmarcar en diagnósticos)" />
            <q-select
              v-model="form.objetivo_aprendizaje_id" :options="oas" option-value="id" :option-label="o => `${o.codigo} · ${o.unidad || ''}`"
              emit-value map-options clearable label="OA evaluado (opcional)" outlined dense class="full"
            >
              <template #option="{ opt, itemProps }">
                <q-item v-bind="itemProps">
                  <q-item-section>
                    <q-item-label><b>{{ opt.codigo }}</b> · {{ opt.unidad }}</q-item-label>
                    <q-item-label caption lines="2">{{ opt.texto }}</q-item-label>
                  </q-item-section>
                </q-item>
              </template>
            </q-select>
          </q-card-section>
          <q-card-actions class="q-px-md q-pb-md">
            <q-btn v-if="form.id && planilla?.puede.eliminar" flat no-caps color="negative" icon="far fa-trash-can" label="Eliminar" @click="eliminarEvaluacion" />
            <q-space />
            <q-btn flat no-caps label="Cancelar" v-close-popup />
            <q-btn type="submit" no-caps unelevated class="btnPrimary" label="Guardar" :loading="guardandoEv" />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { computed, getCurrentInstance, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router'
import { mensajeError } from '../../composables/useCrud'
import ColegioSelect from '../../components/ColegioSelect.vue'

definePage({ meta: { title: 'Notas', permiso: ['notas.ver', 'clases.dictar'] } })

const { proxy } = getCurrentInstance()
const route = useRoute()
const router = useRouter()

const actual = new Date().getFullYear()
const anios = [actual - 1, actual, actual + 1]
const anio = ref(actual)
const asignaciones = ref([])
const asignacionId = ref(null)
const planilla = ref(null)
const cargandoLista = ref(true)
const cargando = ref(false)
const guardando = ref(false)
const periodo = ref(null) // número de período, 0 = año completo

// Períodos del régimen del colegio (semestres o trimestres), con el último mes de cada uno
const periodos = computed(() => planilla.value?.periodos || [])
const periodosVisibles = computed(() => periodos.value.filter(p => !periodo.value || p.numero === periodo.value))
const nombrePeriodo = n => periodos.value.find(p => p.numero === n)?.nombre || ''
/** Período de una fecha 'AAAA-MM-DD' (o de hoy) según el régimen. */
function periodoDeFecha (f) {
  const mes = f ? Number(f.slice(5, 7)) : new Date().getMonth() + 1
  return (periodos.value.find(p => mes <= p.hasta) || periodos.value[0])?.numero || 1
}
// Al abrir una planilla (o cambiar de colegio/régimen) se muestra el período en curso
watch(periodos, lista => {
  if (periodo.value !== 0 && !lista.some(p => p.numero === periodo.value)) periodo.value = periodoDeFecha()
})

const opciones = computed(() => asignaciones.value.map(a => ({
  value: a.id,
  label: `${a.curso.nombre} · ${a.asignatura.nombre}`,
  caption: `${a.colegio ? a.colegio + ' · ' : ''}${a.docente || 'Sin docente'} · ${a.evaluaciones} evaluación(es)${a.propia ? ' · tu carga' : ''}`,
})))

const columnas = computed(() => (planilla.value?.columnas || []).filter(c => !periodo.value || c.periodo === periodo.value))

// ── Formato y lectura de notas (la escala la valida el servidor) ──
const fmt = n => (n === null || n === undefined || n === '' ? '—' : Number(n).toFixed(1).replace('.', ','))
const bajo = n => n !== null && n !== undefined && n < (planilla.value?.aprobacion || 4)
const fechaCorta = f => f.split('-').reverse().slice(0, 2).join('-')

/** "65" → 6.5 · "6,5" → 6.5 · "7" → 7 · "" → null · inválido → NaN */
function leer (texto) {
  const t = String(texto ?? '').trim().replace(',', '.')
  if (t === '') return null
  let n
  if (/^\d{2}$/.test(t)) n = Number(t) / 10
  else if (/^\d(\.\d)?$/.test(t)) n = Number(t)
  else return NaN
  return n >= 1 && n <= 7 ? n : NaN
}

// ── Edición: borrador local por celda ──
const borrador = reactive({}) // "estudiante|clave" → texto
const k = (e, c) => `${e.id}|${c.clave}`
const editable = (e, c) => planilla.value?.puede.editar && c.tipo === 'evaluacion' && e.estado === 'activa'
const valorCelda = (e, c) => (k(e, c) in borrador ? borrador[k(e, c)] : (e.notas[c.clave] != null ? fmt(e.notas[c.clave]) : ''))

const pendientes = computed(() => Object.entries(borrador).map(([clave, texto]) => {
  const [est, col] = clave.split('|')
  const e = planilla.value?.estudiantes.find(x => String(x.id) === est)
  const original = e?.notas[col] ?? null
  return { est: Number(est), col, nota: leer(texto), original }
}).filter(p => !(p.nota === p.original || (p.nota !== null && p.original !== null && Math.abs(p.nota - p.original) < 1e-9))))

const cambios = computed(() => pendientes.value.length)
const errores = computed(() => pendientes.value.filter(p => Number.isNaN(p.nota)).length)

function escribir (e, c, texto) {
  borrador[k(e, c)] = texto
}

function claseCelda (e, c) {
  const clave = k(e, c)
  const n = clave in borrador ? leer(borrador[clave]) : e.notas[c.clave]
  return {
    instr: c.tipo === 'instrumento',
    nopromedia: !c.promedia,
    sucia: pendientes.value.some(p => p.est === e.id && p.col === c.clave),
    invalida: Number.isNaN(n),
    rojo: typeof n === 'number' && !Number.isNaN(n) && bajo(n),
  }
}

function descartar () {
  Object.keys(borrador).forEach(x => delete borrador[x])
}

// Navegación con teclado: Enter baja (se llena por columna, como el libro), flechas mueven
const celdas = {}
function registrar (fila, col, el) {
  if (el) celdas[`${fila}|${col}`] = el
}
function mover (ev, fila, col) {
  const destino = { Enter: [fila + 1, col], ArrowDown: [fila + 1, col], ArrowUp: [fila - 1, col] }[ev.key]
    || (ev.key === 'ArrowRight' && ev.target.selectionStart === ev.target.value.length ? [fila, col + 1] : null)
    || (ev.key === 'ArrowLeft' && ev.target.selectionStart === 0 ? [fila, col - 1] : null)
  if (!destino) return
  ev.preventDefault()
  // Salta filas sin celda editable (retirados)
  for (let f = destino[0]; f >= 0 && f < (planilla.value?.estudiantes.length || 0); f += destino[0] < fila ? -1 : 1) {
    const el = celdas[`${f}|${destino[1]}`]
    if (el) { el.focus(); return }
    if (destino[0] === fila) break
  }
}

function guardar () {
  guardando.value = true
  const notas = pendientes.value.map(p => ({ evaluacion_id: Number(p.col.slice(1)), estudiante_id: p.est, nota: p.nota }))
  proxy.$axios.put(`notas/planilla/${asignacionId.value}`, { notas })
    .then(res => {
      planilla.value = res.data
      descartar()
      proxy.$alert.success(`${notas.length} nota(s) guardada(s)`, 'Promedios actualizados en el libro')
      cargarAsignaciones(false)
    })
    .catch(err => proxy.$alert.error(mensajeError(err)))
    .finally(() => { guardando.value = false })
}

// ── Carga ──
function cargarAsignaciones (abrirPrimera = true) {
  cargandoLista.value = true
  return proxy.$axios.get('notas/asignaciones', { params: { anio: anio.value } })
    .then(res => {
      asignaciones.value = res.data
      if (!abrirPrimera) return
      const pedida = Number(route.query.asignacion)
      const inicial = res.data.find(a => a.id === pedida) || res.data.find(a => a.propia) || res.data[0]
      if (inicial) abrir(inicial.id, true)
      else planilla.value = null
    })
    .catch(err => proxy.$alert.error(mensajeError(err)))
    .finally(() => { cargandoLista.value = false })
}

function abrir (id, sinPreguntar = false) {
  const ir = () => {
    descartar()
    asignacionId.value = id
    cargando.value = true
    router.replace({ query: { ...route.query, asignacion: id } })
    proxy.$axios.get(`notas/planilla/${id}`)
      .then(res => { planilla.value = res.data })
      .catch(err => proxy.$alert.error(mensajeError(err)))
      .finally(() => { cargando.value = false })
  }
  if (cambios.value && !sinPreguntar) {
    const anterior = planilla.value?.asignacion.id
    asignacionId.value = anterior
    proxy.$alert.confirm('Hay notas sin guardar. ¿Descartarlas y cambiar de asignatura?').onOk(ir)
  } else ir()
}

// Otro colegio (= colegio de la sesión): sus cursos y asignaturas; la planilla abierta era del anterior
function cambiarColegio () {
  descartar()
  planilla.value = null
  asignacionId.value = null
  router.replace({ query: { ...route.query, asignacion: undefined } })
  cargarAsignaciones()
}

// ── Evaluaciones (columnas) ──
const dlg = ref(false)
const guardandoEv = ref(false)
const form = ref({})
const oas = ref([])

function cargarOa () {
  if (!asignacionId.value) return
  proxy.$axios.get(`notas/planilla/${asignacionId.value}/oa`).then(res => { oas.value = res.data }).catch(() => { oas.value = [] })
}

function nuevaEvaluacion () {
  const hoy = new Date().toISOString().slice(0, 10)
  form.value = { nombre: '', fecha: hoy, periodo: periodo.value || periodoDeFecha(hoy), coeficiente: 1, promedia: true, objetivo_aprendizaje_id: null }
  cargarOa()
  dlg.value = true
}

function editarColumna (c) {
  if (c.tipo !== 'evaluacion' || !planilla.value?.puede.editar) return
  form.value = { id: c.id, nombre: c.nombre, fecha: c.fecha, periodo: c.periodo, coeficiente: c.coeficiente, promedia: c.promedia, objetivo_aprendizaje_id: c.objetivo_aprendizaje_id }
  cargarOa()
  dlg.value = true
}

function periodoSegunFecha (f) {
  if (f) form.value.periodo = periodoDeFecha(f)
}

function guardarEvaluacion () {
  guardandoEv.value = true
  const datos = { ...form.value, fecha: form.value.fecha || null }
  const req = form.value.id
    ? proxy.$axios.put(`notas/evaluaciones/${form.value.id}`, datos)
    : proxy.$axios.post(`notas/planilla/${asignacionId.value}/evaluaciones`, datos)
  req
    .then(res => {
      planilla.value = res.data
      dlg.value = false
      if (!form.value.id) periodo.value = datos.periodo
      proxy.$alert.success(form.value.id ? 'Evaluación actualizada' : 'Evaluación agregada a la planilla')
    })
    .catch(err => proxy.$alert.error(mensajeError(err)))
    .finally(() => { guardandoEv.value = false })
}

function eliminarEvaluacion () {
  proxy.$alert.confirm(`¿Eliminar "${form.value.nombre}" y todas sus notas? Queda registrado en la auditoría.`).onOk(() => {
    proxy.$axios.delete(`notas/evaluaciones/${form.value.id}`)
      .then(res => {
        planilla.value = res.data
        dlg.value = false
        proxy.$alert.success('Evaluación eliminada')
      })
      .catch(err => proxy.$alert.error(mensajeError(err)))
  })
}

// Aviso al salir con notas sin guardar
const antesDeSalir = ev => { if (cambios.value) { ev.preventDefault(); ev.returnValue = '' } }
onBeforeRouteLeave((to, from, next) => {
  if (!cambios.value) return next()
  proxy.$alert.confirm('Hay notas sin guardar. ¿Salir de todas formas?').onOk(() => next()).onCancel(() => next(false))
})
onMounted(() => {
  window.addEventListener('beforeunload', antesDeSalir)
  cargarAsignaciones()
})
onBeforeUnmount(() => window.removeEventListener('beforeunload', antesDeSalir))
</script>

<style scoped>
.barra { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 14px; padding: 10px 14px }
.vacio { display: flex; flex-direction: column; align-items: center; gap: 6px; padding: 40px; text-align: center; color: #486477 }
.hojaHead { display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; flex-wrap: wrap; margin-bottom: 10px }
.hojaHead h3 { margin: 2px 0; font-size: 20px; line-height: 1.2; font-weight: 800 }

.tablaWrap { overflow: auto; max-height: 70vh; border: 1px solid #9fb6cf; border-radius: 10px }
.planilla { border-collapse: separate; border-spacing: 0; font-size: 12px; background: #fbfdff }
.planilla th, .planilla td { border-right: 1px solid #c9d8e8; border-bottom: 1px solid #c9d8e8; padding: 0; text-align: center }
.planilla thead th { position: sticky; top: 0; background: #e8f0f8; color: #1d4f7c; z-index: 2; font-weight: 800 }
.planilla tfoot td { position: sticky; bottom: 0; background: #eef4fa; font-weight: 800; z-index: 2; padding: 6px 2px }
.planilla .num { position: sticky; left: 0; z-index: 3; background: #e8f0f8; width: 34px; min-width: 34px; color: #1d4f7c; font-weight: 800; padding: 0 4px }
.planilla .nombre { position: sticky; left: 34px; z-index: 3; background: #fbfdff; min-width: 250px; max-width: 280px; text-align: left; padding: 5px 8px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; border-right: 2px solid #9fb6cf }
.planilla thead .nombre, .planilla tfoot .nombre { background: #e8f0f8; z-index: 4; font-size: 11px; text-transform: uppercase; letter-spacing: .04em }
.planilla thead .num { z-index: 4 }
.planilla th.col { width: 50px; min-width: 50px; height: 150px; vertical-align: bottom; padding: 6px 2px; cursor: pointer }
.planilla th.col:hover { background: #dbe8f5 }
.planilla th.vacia { min-width: 140px; color: #7b8fa3; font-weight: 600 }
.vertical { writing-mode: vertical-rl; transform: rotate(180deg); margin: 0 auto; max-height: 110px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 11px; font-weight: 700; color: #213e5c }
.colMeta { display: flex; flex-direction: column; align-items: center; gap: 1px; margin-top: 4px; font-size: 9px; color: #567089; font-weight: 600 }
.coef { background: #fff5e6; color: #a35f00; border-radius: 4px; padding: 0 3px }
.planilla th.instr, .planilla td.instr { background: #f6f3ff }
.planilla th.nopromedia, .planilla td.nopromedia { background: repeating-linear-gradient(135deg, transparent 0 6px, #eef2f6 6px 7px) }

.celda { height: 30px }
.celda input { width: 48px; height: 29px; border: 0; background: transparent; text-align: center; font: inherit; font-weight: 700; color: #16324a; outline: none }
.celda input:focus { background: #fff; box-shadow: inset 0 0 0 2px #0f4f85 }
.celda.sucia { background: #fff8db }
.celda.invalida { background: #fdeef0 }
.celda.invalida input { color: #bd1f2d }
.celda.rojo, .celda.rojo input, .prom.rojo { color: #bd1f2d !important }
.prom { min-width: 64px; font-weight: 800; background: #f0f6fc; padding: 0 6px; white-space: nowrap }
.prom.final { background: #e3eef9; color: #0f4f85 }
tr.retirado td { color: #9aabb8; background: #f6f7f9 }
tbody tr:hover td:not(.num) { background-color: #f3f8fd }

.formGrid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px }
.formGrid .full { grid-column: 1 / -1 }
</style>
