<template>
  <q-page class="page densa">
    <!-- Mientras se pasa lista, los filtros esperan: cambiar de hoja perdería lo marcado -->
    <div v-if="edicion" class="card barra barraEdicion" role="region" aria-label="Pasar lista">
      <div>
        <span class="eyebrow">Pasando lista · {{ hoja.curso.nombre }}</span>
        <b class="diaEdicion">{{ fechaLarga(edicion.fecha) }}</b>
      </div>
      <span class="badge ok">{{ conteo.P }} {{ conteo.P === 1 ? 'presente' : 'presentes' }}</span>
      <span class="badge warn">{{ conteo.T }} {{ conteo.T === 1 ? 'atraso' : 'atrasos' }}</span>
      <span class="badge red">{{ conteo.A }} {{ conteo.A === 1 ? 'ausente' : 'ausentes' }}</span>
      <q-space />
      <q-btn v-if="edicion.tomada" no-caps flat color="negative" icon="fas fa-trash-can" label="Quitar lista" :disable="guardando" @click="quitar" />
      <q-btn no-caps flat color="primary" icon="fas fa-check-double" label="Todos presentes" :disable="guardando" @click="todosPresentes" />
      <q-btn no-caps outline color="primary" label="Cancelar" :disable="guardando" @click="edicion = null" />
      <q-btn no-caps unelevated class="btnPrimary" icon="fas fa-floppy-disk" label="Guardar asistencia" :loading="guardando" @click="guardar" />
    </div>

    <div v-else class="card barra">
      <ColegioSelect v-if="puedeCambiarColegio" style="width: 210px" @cambio="cargarFiltros" />
      <q-select v-model="anio" :options="anios" dense outlined label="Año" style="width: 90px" @update:model-value="cargarFiltros" />
      <q-select
        v-model="cursoId" :options="opcionesCurso" emit-value map-options dense outlined label="Curso"
        style="width: 200px" :loading="cargandoFiltros" @update:model-value="cargar"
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
      <q-select v-model="mes" :options="MESES" :buscar="false" emit-value map-options dense outlined label="Mes" style="width: 130px" @update:model-value="cargar" />
      <q-btn flat round dense icon="fas fa-chevron-left" :disable="mes <= 1" aria-label="Mes anterior" @click="moverMes(-1)" />
      <q-btn flat round dense icon="fas fa-chevron-right" :disable="mes >= 12" aria-label="Mes siguiente" @click="moverMes(1)" />
      <q-space />
      <q-btn
        v-if="hoja?.puede_tomar" no-caps unelevated dense class="btnPrimary q-px-md" icon="fas fa-clipboard-check" size="13px"
        label="Tomar asistencia" :loading="cargando" @click="tomarUltimoDia"
      />
      <q-btn
        outline dense color="positive" icon="far fa-file-excel" size="13px" class="q-px-sm" aria-label="Exportar Excel"
        :loading="exportando === 'excel'" :disable="!hoja || !!exportando" @click="exportar('excel')"
      ><q-tooltip>Exportar Excel</q-tooltip></q-btn>
      <q-btn
        outline dense color="negative" icon="far fa-file-pdf" size="13px" class="q-px-sm" aria-label="Exportar PDF"
        :loading="exportando === 'pdf'" :disable="!hoja || !!exportando" @click="exportar('pdf')"
      ><q-tooltip>Exportar PDF</q-tooltip></q-btn>
    </div>

    <div v-if="!cargandoFiltros && !cursos.length" class="card vacio">
      <q-icon name="fas fa-clipboard-user" size="30px" />
      <b>No hay cursos para mostrar</b>
      <span class="subtle">El docente ve los cursos de su carga o jefatura del año.</span>
    </div>

    <div v-else-if="cargando" class="card"><q-skeleton height="420px" /></div>

    <div v-else-if="hoja" class="card">
      <div class="hojaHead">
        <div>
          <h3>{{ hoja.curso.nombre }} · {{ hoja.mes_nombre }} {{ hoja.curso.anio }}</h3>
          <small class="subtle">
            {{ hoja.curso.colegio?.nombre }} · Profesor(a) jefe: {{ hoja.curso.profesor_jefe || '—' }} · {{ hoja.filas.length }} estudiantes
            <template v-if="edicion"> · <b>Toca la casilla para cambiar</b></template>
            <template v-else-if="hoja.puede_tomar"> · Toca un día para tomarlo o corregirlo</template>
          </small>
        </div>
        <div class="leyenda">
          <span class="badge blue">{{ hoja.resumen.lectivos }} días lectivos</span>
          <span class="badge" :class="colorPct(hoja.resumen.porcentaje)">Asistencia {{ pct(hoja.resumen.porcentaje) }}</span>
          <span v-if="bajo85" class="badge red">{{ bajo85 }} bajo 85 %</span>
          <span class="conMarca"><LiberMarca :size="16" label="" aria-hidden="true" /> presente</span>
          <span><b class="sim atr">T</b> atraso</span>
          <span><b class="sim aus">X</b> ausente</span>
          <span><i class="sw fin" /> sábado / domingo</span>
        </div>
      </div>

      <div v-if="!hoja.filas.length" class="vacio">
        <q-icon name="fas fa-users-slash" size="26px" />
        <b>El curso no tiene estudiantes matriculados en este mes.</b>
      </div>

      <div v-if="hoja.filas.length" ref="tablaWrap" class="tablaWrap">
        <table class="grilla">
          <thead>
            <tr>
              <th rowspan="2" class="num">N°</th>
              <th rowspan="2" class="nombre">Estudiante</th>
              <th rowspan="2" class="dato gt-sm">R.U.N.</th>
              <th rowspan="2" class="dato gt-sm">Sexo</th>
              <th
                v-for="d in hoja.dias" :key="d.dia" class="dia" :data-fecha="d.fecha"
                :class="{ fin: d.finde, lect: d.lectivo, editando: edicion?.fecha === d.fecha }"
              >
                <button
                  v-if="hoja.puede_tomar && d.editable && !edicion" type="button" class="diaBtn" :class="{ tomada: d.tomada_por }"
                  :aria-label="`Tomar asistencia del ${fechaLarga(d.fecha)}`" @click="editar(d.fecha)"
                >
                  {{ d.dia }}
                  <q-tooltip>{{ d.tomada_por ? `Lista tomada por ${d.tomada_por} · corregir` : 'Tomar asistencia' }}</q-tooltip>
                </button>
                <template v-else>{{ d.dia }}</template>
              </th>
              <th colspan="4" class="tot">Total mensual</th>
            </tr>
            <tr>
              <th v-for="d in hoja.dias" :key="d.dia" class="dia letra" :class="{ fin: d.finde }">{{ d.letra }}</th>
              <th class="tot">Asist.</th>
              <th class="tot">Inasist.</th>
              <th class="tot">Días</th>
              <th class="tot">%</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="f in hoja.filas" :key="f.estudiante_id" :class="{ retirado: f.estado !== 'activa' }">
              <td class="num">{{ f.orden }}</td>
              <td class="nombre">
                {{ f.apellidos }}, {{ f.nombres }}
                <small v-if="f.retiro" class="retiro">retiro {{ fecha(f.retiro) }}</small>
                <small v-else-if="ingresoEnMes(f)" class="retiro">ingreso {{ fecha(f.ingreso) }}</small>
              </td>
              <td class="dato gt-sm">{{ run(f.run) }}</td>
              <td class="dato gt-sm">{{ f.sexo }}</td>
              <td
                v-for="(v, i) in f.celdas" :key="i" class="celda"
                :class="{ fin: hoja.dias[i].finde, aus: valor(f, v, i) === 'A', atr: valor(f, v, i) === 'T', editando: enEdicion(i) }"
              >
                <button
                  v-if="enEdicion(i) && edicion.estados[f.estudiante_id]" type="button" class="marcaBtn" :disabled="guardando"
                  :aria-label="`${f.apellidos}, ${f.nombres}: ${ESTADOS[valor(f, v, i)]}`" @click="alternar(f.estudiante_id)"
                >
                  <LiberMarca v-if="valor(f, v, i) === 'P'" :size="18" label="" aria-hidden="true" />
                  <template v-else>{{ SIMBOLO[valor(f, v, i)] }}</template>
                </button>
                <LiberMarca v-else-if="v === 'P'" :size="15" label="Presente" class="marcaCelda" />
                <template v-else>{{ SIMBOLO[v] || '' }}</template>
              </td>
              <td class="tot">{{ f.asist }}</td>
              <td class="tot" :class="{ rojo: f.inasist }">{{ f.inasist || '-' }}</td>
              <td class="tot">{{ f.dias }}</td>
              <td class="tot" :class="colorTexto(f.porcentaje)">{{ pct(f.porcentaje) }}</td>
            </tr>
          </tbody>
          <tfoot>
            <tr v-for="t in TOTALES" :key="t.clave">
              <td class="num" />
              <td class="nombre">{{ t.titulo }}</td>
              <td class="dato gt-sm" />
              <td class="dato gt-sm" />
              <td v-for="(d, i) in hoja.totales_dia" :key="i" class="celda" :class="{ fin: hoja.dias[i].finde }">
                {{ hoja.dias[i].lectivo ? d[t.clave] : '' }}
              </td>
              <td class="tot">{{ t.clave === 'asist' ? hoja.resumen.asist : '' }}</td>
              <td class="tot">{{ t.clave === 'inasist' ? hoja.resumen.inasist : '' }}</td>
              <td class="tot">{{ t.clave === 'matric' ? hoja.resumen.matric : '' }}</td>
              <td class="tot">{{ t.clave === 'asist' ? pct(hoja.resumen.porcentaje) : '' }}</td>
            </tr>
          </tfoot>
        </table>
      </div>

      <p class="nota">
        <q-icon name="fas fa-tower-broadcast" size="11px" class="q-mr-xs" />
        Vale la lista tomada en el curso; en los días sin lista, las marcas de los lectores de acceso (primera entrada del día).
        Día lectivo = día con lista o con marcas. La asistencia oficial la valida el establecimiento.
        <template v-if="hoja.resumen.promedio_diario !== null"> Asistencia media diaria: <b>{{ String(hoja.resumen.promedio_diario).replace('.', ',') }}</b>.</template>
      </p>
    </div>
  </q-page>
</template>

<script setup>
import { computed, getCurrentInstance, nextTick, onMounted, ref, watch } from 'vue'
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router'
import { mensajeError } from '../../composables/useCrud'
import { useColegioSesion } from '../../composables/colegio'
import ColegioSelect from '../../components/ColegioSelect.vue'
import LiberMarca from '../../components/LiberMarca.vue'

definePage({ meta: { title: 'Asistencia mensual', permiso: ['asistencia.ver', 'clases.dictar'] } })

const { proxy } = getCurrentInstance()
const route = useRoute()
const router = useRouter()
const { puedeCambiar: puedeCambiarColegio } = useColegioSesion()

const MESES = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre']
  .map((label, i) => ({ label, value: i + 1 }))
const SIMBOLO = { T: 'T', A: 'X' } // presente = LiberMarca
const ESTADOS = { P: 'presente', A: 'ausente', T: 'atraso' }
const SIGUIENTE = { P: 'A', A: 'T', T: 'P' }
const TOTALES = [{ clave: 'asist', titulo: 'Asistentes' }, { clave: 'inasist', titulo: 'Inasistentes' }, { clave: 'matric', titulo: 'Matrícula' }]

const actual = new Date().getFullYear()
const anio = ref(Number(route.query.anio) || actual)
const anios = ref([actual])
const cursos = ref([])
const cursoId = ref(Number(route.query.curso) || null)
const mes = ref(Number(route.query.mes) || null)
const hoja = ref(null)
const cargandoFiltros = ref(true)
const cargando = ref(false)
const exportando = ref(null)
const edicion = ref(null) // { fecha, tomada, estados: { estudiante_id: P|T|A } }
const guardando = ref(false)
const tablaWrap = ref(null)

const opcionesCurso = computed(() => cursos.value.map(c => ({
  value: c.id,
  label: c.nombre,
  caption: `${c.colegio ? c.colegio + ' · ' : ''}${c.estudiantes_count} estudiantes`,
})))
const bajo85 = computed(() => hoja.value?.filas.filter(f => f.porcentaje !== null && f.porcentaje < 85).length || 0)

const pct = v => v === null || v === undefined ? '—' : `${String(v).replace('.', ',')} %`
const colorPct = v => v === null ? 'blue' : v < 85 ? 'red' : v < 90 ? 'warn' : 'ok'
const colorTexto = v => v === null ? '' : v < 85 ? 'rojo' : v < 90 ? 'ambar' : ''
const fecha = f => f ? f.split('-').reverse().join('-') : ''
const ingresoEnMes = f => f.ingreso && Number(f.ingreso.slice(5, 7)) === hoja.value.mes && Number(f.ingreso.slice(0, 4)) === hoja.value.curso.anio
function run (v) {
  if (!v) return ''
  const [cuerpo, dv] = v.split('-')
  return `${Number(cuerpo).toLocaleString('es-CL')}${dv ? '-' + dv : ''}`
}

function cargarFiltros () {
  cargandoFiltros.value = true
  return proxy.$axios.get('asistencia/filtros', { params: { anio: anio.value } })
    .then(res => {
      cursos.value = res.data.cursos
      anios.value = [...new Set([...res.data.anios, actual, anio.value])].sort((a, b) => b - a)
      if (!mes.value) mes.value = res.data.mes
      if (!cursos.value.some(c => c.id === cursoId.value)) cursoId.value = cursos.value[0]?.id || null
      cargar()
    })
    .catch(err => proxy.$alert.error(mensajeError(err)))
    .finally(() => { cargandoFiltros.value = false })
}

function cargar () {
  edicion.value = null
  router.replace({ query: { ...route.query, curso: cursoId.value || undefined, mes: mes.value || undefined, anio: anio.value } })
  if (!cursoId.value || !mes.value) { hoja.value = null; return Promise.resolve() }
  cargando.value = true
  return proxy.$axios.get(`asistencia/${cursoId.value}`, { params: { mes: mes.value } })
    .then(res => { hoja.value = res.data })
    .catch(err => { hoja.value = null; proxy.$alert.error(mensajeError(err)) })
    .finally(() => { cargando.value = false })
}

function moverMes (d) {
  mes.value = Math.min(12, Math.max(1, mes.value + d))
  cargar()
}

// ── Pasar lista: se edita la columna de un día y se guarda toda la nómina junta ──

const conteo = computed(() => {
  const c = { P: 0, T: 0, A: 0 }
  Object.values(edicion.value?.estados || {}).forEach(e => { c[e]++ })
  return c
})
const enEdicion = i => !!edicion.value && hoja.value.dias[i].fecha === edicion.value.fecha
const valor = (f, v, i) => enEdicion(i) ? edicion.value.estados[f.estudiante_id] : v
const fechaLarga = f => new Date(`${f}T12:00:00`).toLocaleDateString('es-CL', { weekday: 'long', day: 'numeric', month: 'long' })

function editar (fecha) {
  const i = hoja.value.dias.findIndex(d => d.fecha === fecha)
  // Solo quienes estaban matriculados ese día; parte de lo ya registrado o, si no hay nada, todos presentes
  const nomina = hoja.value.filas.filter(f => (!f.ingreso || f.ingreso <= fecha) && (!f.retiro || fecha < f.retiro))
  if (!nomina.length) return proxy.$alert.error('El curso no tenía estudiantes matriculados ese día.')
  edicion.value = {
    fecha,
    tomada: !!hoja.value.dias[i].tomada_por,
    estados: Object.fromEntries(nomina.map(f => [f.estudiante_id, f.celdas[i] || 'P'])),
  }
  nextTick(() => {
    // Deja la columna a la vista, junto a la del nombre (que es fija)
    const wrap = tablaWrap.value
    const th = wrap?.querySelector(`th[data-fecha="${fecha}"]`)
    const nombre = wrap?.querySelector('thead .nombre')
    if (!th || !nombre) return
    const r = th.getBoundingClientRect()
    const izquierda = nombre.getBoundingClientRect().right
    if (r.left < izquierda || r.right > wrap.getBoundingClientRect().right) wrap.scrollLeft += r.left - izquierda - 8
  })
}

// Botón "Tomar asistencia": hoy (o el último día hábil); en un curso de otro año, el último del mes a la vista
async function tomarUltimoDia () {
  const hoy = new Date()
  if (hoja.value.curso.anio === actual && mes.value !== hoy.getMonth() + 1) {
    mes.value = hoy.getMonth() + 1
    await cargar()
  }
  const dia = hoja.value?.dias.filter(d => d.editable).at(-1)
  if (dia) editar(dia.fecha)
  else if (hoja.value) proxy.$alert.error('Este mes aún no tiene días hábiles para tomar asistencia.')
}

function alternar (id) {
  edicion.value.estados[id] = SIGUIENTE[edicion.value.estados[id]]
}

function todosPresentes () {
  Object.keys(edicion.value.estados).forEach(id => { edicion.value.estados[id] = 'P' })
}

function enviar (peticion, aviso) {
  guardando.value = true
  return peticion
    .then(res => { hoja.value = res.data; edicion.value = null; proxy.$alert.success(aviso) })
    .catch(err => proxy.$alert.error(mensajeError(err)))
    .finally(() => { guardando.value = false })
}

function guardar () {
  const { fecha, estados } = edicion.value
  const registros = Object.entries(estados).map(([id, estado]) => ({ estudiante_id: Number(id), estado }))
  enviar(proxy.$axios.put(`asistencia/${hoja.value.curso.id}`, { fecha, registros }), `Asistencia del ${fechaLarga(fecha)} guardada`)
}

function quitar () {
  const { fecha } = edicion.value
  proxy.$alert.confirm(`¿Quitar la lista del ${fechaLarga(fecha)}? El día volverá a lo que registraron los lectores.`)
    .onOk(() => enviar(proxy.$axios.delete(`asistencia/${hoja.value.curso.id}`, { params: { fecha } }), 'Lista quitada'))
}

onBeforeRouteLeave(() => !edicion.value || window.confirm('Hay una asistencia sin guardar. ¿Salir de todas formas?'))

// El archivo lo arma Laravel; se pide como blob porque la ruta exige el token
function exportar (tipo) {
  exportando.value = tipo
  proxy.$axios.get(`asistencia/${cursoId.value}/${tipo}`, { params: { mes: mes.value }, responseType: 'blob' })
    .then(res => {
      const url = URL.createObjectURL(res.data)
      const a = document.createElement('a')
      a.href = url
      a.download = `asistencia-${hoja.value.curso.nombre}-${hoja.value.mes_nombre}-${hoja.value.curso.anio}`
        .normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-') + (tipo === 'pdf' ? '.pdf' : '.xlsx')
      a.click()
      setTimeout(() => URL.revokeObjectURL(url), 1000)
    })
    .catch(async err => {
      // Con responseType blob el error también llega como blob: se lee para mostrar el mensaje real
      const data = err.response?.data
      if (data instanceof Blob) {
        try { err.response.data = JSON.parse(await data.text()) } catch { err.response.data = null }
      }
      proxy.$alert.error(mensajeError(err))
    })
    .finally(() => { exportando.value = null })
}

// Cambio de colegio desde la barra superior
watch(() => proxy.$auth.user?.colegio?.id, () => cargarFiltros())

onMounted(cargarFiltros)
</script>

<style scoped>
.densa { padding-top: 10px; padding-bottom: 10px }
.densa .card { padding: 8px 12px }
.densa .badge { padding: 2px 8px }
.barra { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 8px }
.barra :deep(.q-field--dense .q-field__control), .barra :deep(.q-field--dense .q-field__marginal) { height: 36px; min-height: 36px }
.vacio { display: flex; flex-direction: column; align-items: center; gap: 6px; padding: 40px; text-align: center; color: #486477 }
.hojaHead { display: flex; justify-content: space-between; align-items: flex-end; gap: 4px 12px; flex-wrap: wrap; margin-bottom: 6px }
.hojaHead h3 { display: inline; margin: 0 8px 0 0; font-size: 16px; line-height: 1.2; font-weight: 800 }
.leyenda { display: flex; gap: 4px 10px; flex-wrap: wrap; font-size: 12px; color: #486477; align-items: center }
.conMarca { display: inline-flex; align-items: center; gap: 4px }
.barraEdicion { border-color: #0f4f85; background: #f2f8fd; position: sticky; top: 58px; z-index: 6 }
@media (max-width: 800px) { .barraEdicion { position: static } }
.barraEdicion .eyebrow { margin-right: 8px }
.diaEdicion { display: inline-block; font-size: 15px; color: #0b2440 }
.diaEdicion::first-letter { text-transform: uppercase }
.sim { display: inline-block; width: 18px; text-align: center; color: #16324a }
.sim.aus { color: #bd1f2d }
.sim.atr { background: #fff1d6; border-radius: 4px }
.sw { display: inline-block; width: 14px; height: 12px; border-radius: 3px; vertical-align: middle }
.sw.fin { background: #e6e9ec }

.tablaWrap { overflow: auto; max-height: calc(100vh - 230px); min-height: 260px; border: 1px solid #9fb6cf; border-radius: 10px }
.grilla { border-collapse: separate; border-spacing: 0; font-size: 12px; background: #fbfdff }
.grilla th, .grilla td { border-right: 1px solid #c9d8e8; border-bottom: 1px solid #c9d8e8; text-align: center; padding: 1px 2px; line-height: 19px; white-space: nowrap }
.grilla thead th { position: sticky; top: 0; background: #e8f0f8; color: #1d4f7c; z-index: 2; font-weight: 800 }
.grilla thead tr:nth-child(2) th { top: 22px }
.grilla tfoot td { position: sticky; background: #eef4fa; font-weight: 800; z-index: 2 }
.grilla tfoot tr:nth-child(1) td { bottom: 44px }
.grilla tfoot tr:nth-child(2) td { bottom: 22px }
.grilla tfoot tr:nth-child(3) td { bottom: 0 }
.grilla .num { position: sticky; left: 0; z-index: 3; background: #e8f0f8; min-width: 34px; color: #1d4f7c; font-weight: 800 }
.grilla .nombre { position: sticky; left: 34px; z-index: 3; background: #fbfdff; min-width: 240px; max-width: 280px; text-align: left; padding: 1px 8px; overflow: hidden; text-overflow: ellipsis; border-right: 2px solid #9fb6cf }
.grilla thead .num, .grilla thead .nombre, .grilla tfoot .num, .grilla tfoot .nombre { z-index: 4; background: #e8f0f8 }
.grilla thead .nombre { font-size: 11px; text-transform: uppercase; letter-spacing: .04em }
.grilla .dato { color: #486477; padding: 1px 8px }
.grilla .dia { min-width: 24px; height: 22px }
.grilla .dia.letra { font-size: 10px; font-weight: 700 }
.grilla .dia.lect { color: #0b2440 }
.grilla .fin { background: #e6e9ec !important; color: #8796a5 }
.grilla .celda { min-width: 24px; height: 22px; font-weight: 700; color: #16324a }
.grilla .celda.aus { color: #bd1f2d; background: #fdeef0 }
.grilla .celda.atr { background: #fff1d6; color: #a35f00 }
.marcaCelda { margin: 0 auto }
.diaBtn { all: unset; box-sizing: border-box; display: block; width: 100%; cursor: pointer; border-radius: 4px; line-height: 18px }
.diaBtn:hover, .diaBtn:focus-visible { background: #0f4f85; color: #fff }
.diaBtn.tomada { box-shadow: inset 0 -2px 0 #e4522b }
.grilla th.dia.editando { background: #0f4f85; color: #fff }
.grilla td.editando { padding: 0; border-left: 2px solid #0f4f85; border-right: 2px solid #0f4f85; min-width: 44px }
.marcaBtn { all: unset; box-sizing: border-box; display: flex; align-items: center; justify-content: center; width: 100%; min-width: 40px; height: 21px; cursor: pointer; font-size: 15px; font-weight: 800 }
@media (pointer: coarse), (max-width: 800px) { .marcaBtn { height: 34px } }
.marcaBtn:hover { background: rgba(15, 79, 133, .1) }
.marcaBtn:focus-visible { outline: 2px solid #0f4f85; outline-offset: -2px }
.grilla .tot { background: #eef4fa; font-weight: 800; min-width: 52px; color: #16324a }
.grilla .rojo { color: #bd1f2d }
.grilla .ambar { color: #b56b12 }
.grilla tr.retirado .nombre, .grilla tr.retirado .dato { color: #8a96a3 }
.retiro { margin-left: 4px; font-size: 10px; color: #8a6a1f; font-weight: 600 }
.nota { margin: 6px 2px 0; font-size: 11px; color: #486477 }
</style>
