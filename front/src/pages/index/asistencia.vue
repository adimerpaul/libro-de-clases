<template>
  <q-page class="page">
    <div class="pageHead">
      <div>
        <h1>Asistencia mensual</h1>
        <p>
          Hoja de asistencia mensual del curso (control de subvenciones), como en el libro físico: un casillero por día,
          totales por estudiante y por día. Se exporta a Excel y PDF.
        </p>
      </div>
      <div class="row q-gutter-sm">
        <q-btn
          no-caps outline color="positive" icon="far fa-file-excel" label="Exportar Excel"
          :loading="exportando === 'excel'" :disable="!hoja || !!exportando" @click="exportar('excel')"
        />
        <q-btn
          no-caps outline color="negative" icon="far fa-file-pdf" label="Exportar PDF"
          :loading="exportando === 'pdf'" :disable="!hoja || !!exportando" @click="exportar('pdf')"
        />
      </div>
    </div>

    <div class="card barra">
      <ColegioSelect v-if="puedeCambiarColegio" style="min-width: 260px" @cambio="cargarFiltros" />
      <q-select v-model="anio" :options="anios" dense outlined label="Año" style="width: 110px" @update:model-value="cargarFiltros" />
      <q-select
        v-model="cursoId" :options="opcionesCurso" emit-value map-options dense outlined label="Curso"
        style="min-width: 240px" :loading="cargandoFiltros" @update:model-value="cargar"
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
      <q-select v-model="mes" :options="MESES" emit-value map-options dense outlined label="Mes" style="width: 150px" @update:model-value="cargar" />
      <q-btn flat round dense icon="fas fa-chevron-left" :disable="mes <= 1" aria-label="Mes anterior" @click="moverMes(-1)" />
      <q-btn flat round dense icon="fas fa-chevron-right" :disable="mes >= 12" aria-label="Mes siguiente" @click="moverMes(1)" />
      <q-space />
      <template v-if="hoja">
        <span class="badge blue">{{ hoja.resumen.lectivos }} días lectivos</span>
        <span class="badge" :class="colorPct(hoja.resumen.porcentaje)">Asistencia {{ pct(hoja.resumen.porcentaje) }}</span>
        <span v-if="bajo85" class="badge red">{{ bajo85 }} bajo 85 %</span>
      </template>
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
          <span class="eyebrow">Asistencia mensual · control de subvenciones</span>
          <h3>{{ hoja.curso.nombre }} · {{ hoja.mes_nombre }} {{ hoja.curso.anio }}</h3>
          <small class="subtle">
            {{ hoja.curso.colegio?.nombre }} · Profesor(a) jefe: {{ hoja.curso.profesor_jefe || '—' }} · {{ hoja.filas.length }} estudiantes
          </small>
        </div>
        <div class="leyenda">
          <span><b class="sim">•</b> presente</span>
          <span><b class="sim atr">T</b> atraso</span>
          <span><b class="sim aus">X</b> ausente</span>
          <span><i class="sw fin" /> sábado / domingo</span>
        </div>
      </div>

      <div v-if="!hoja.filas.length" class="vacio">
        <q-icon name="fas fa-users-slash" size="26px" />
        <b>El curso no tiene estudiantes matriculados en este mes.</b>
      </div>

      <div v-else class="tablaWrap">
        <table class="grilla">
          <thead>
            <tr>
              <th rowspan="2" class="num">N°</th>
              <th rowspan="2" class="nombre">Estudiante</th>
              <th rowspan="2" class="dato gt-sm">R.U.N.</th>
              <th rowspan="2" class="dato gt-sm">Sexo</th>
              <th v-for="d in hoja.dias" :key="d.dia" class="dia" :class="{ fin: d.finde, lect: d.lectivo }">{{ d.dia }}</th>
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
                :class="{ fin: hoja.dias[i].finde, aus: v === 'A', atr: v === 'T' }"
              >{{ SIMBOLO[v] || '' }}</td>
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
        Asistencia según las marcas de los lectores RFID (primera entrada de cada día hábil; día lectivo = día con marcas en el curso).
        Es la propuesta del motor: la asistencia oficial la valida el establecimiento.
        <template v-if="hoja.resumen.promedio_diario !== null"> Asistencia media diaria: <b>{{ String(hoja.resumen.promedio_diario).replace('.', ',') }}</b>.</template>
      </p>
    </div>
  </q-page>
</template>

<script setup>
import { computed, getCurrentInstance, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { mensajeError } from '../../composables/useCrud'
import { useColegioSesion } from '../../composables/colegio'
import ColegioSelect from '../../components/ColegioSelect.vue'

definePage({ meta: { title: 'Asistencia mensual', permiso: ['asistencia.ver', 'clases.dictar'] } })

const { proxy } = getCurrentInstance()
const route = useRoute()
const router = useRouter()
const { puedeCambiar: puedeCambiarColegio } = useColegioSesion()

const MESES = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre']
  .map((label, i) => ({ label, value: i + 1 }))
const SIMBOLO = { P: '•', T: 'T', A: 'X' }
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
  router.replace({ query: { ...route.query, curso: cursoId.value || undefined, mes: mes.value || undefined, anio: anio.value } })
  if (!cursoId.value || !mes.value) { hoja.value = null; return }
  cargando.value = true
  proxy.$axios.get(`asistencia/${cursoId.value}`, { params: { mes: mes.value } })
    .then(res => { hoja.value = res.data })
    .catch(err => { hoja.value = null; proxy.$alert.error(mensajeError(err)) })
    .finally(() => { cargando.value = false })
}

function moverMes (d) {
  mes.value = Math.min(12, Math.max(1, mes.value + d))
  cargar()
}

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
.barra { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 14px; padding: 10px 14px }
.vacio { display: flex; flex-direction: column; align-items: center; gap: 6px; padding: 40px; text-align: center; color: #486477 }
.hojaHead { display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; flex-wrap: wrap; margin-bottom: 10px }
.hojaHead h3 { margin: 2px 0; font-size: 20px; line-height: 1.2; font-weight: 800 }
.leyenda { display: flex; gap: 14px; flex-wrap: wrap; font-size: 12px; color: #486477; align-items: center }
.sim { display: inline-block; width: 18px; text-align: center; color: #16324a }
.sim.aus { color: #bd1f2d }
.sim.atr { background: #fff1d6; border-radius: 4px }
.sw { display: inline-block; width: 14px; height: 12px; border-radius: 3px; vertical-align: middle }
.sw.fin { background: #e6e9ec }

.tablaWrap { overflow: auto; max-height: 72vh; border: 1px solid #9fb6cf; border-radius: 10px }
.grilla { border-collapse: separate; border-spacing: 0; font-size: 12px; background: #fbfdff }
.grilla th, .grilla td { border-right: 1px solid #c9d8e8; border-bottom: 1px solid #c9d8e8; text-align: center; padding: 3px 2px; white-space: nowrap }
.grilla thead th { position: sticky; top: 0; background: #e8f0f8; color: #1d4f7c; z-index: 2; font-weight: 800 }
.grilla thead tr:nth-child(2) th { top: 25px }
.grilla tfoot td { position: sticky; background: #eef4fa; font-weight: 800; z-index: 2 }
.grilla tfoot tr:nth-child(1) td { bottom: 50px }
.grilla tfoot tr:nth-child(2) td { bottom: 25px }
.grilla tfoot tr:nth-child(3) td { bottom: 0 }
.grilla .num { position: sticky; left: 0; z-index: 3; background: #e8f0f8; min-width: 34px; color: #1d4f7c; font-weight: 800 }
.grilla .nombre { position: sticky; left: 34px; z-index: 3; background: #fbfdff; min-width: 240px; max-width: 280px; text-align: left; padding: 4px 8px; overflow: hidden; text-overflow: ellipsis; border-right: 2px solid #9fb6cf }
.grilla thead .num, .grilla thead .nombre, .grilla tfoot .num, .grilla tfoot .nombre { z-index: 4; background: #e8f0f8 }
.grilla thead .nombre { font-size: 11px; text-transform: uppercase; letter-spacing: .04em }
.grilla .dato { color: #486477; padding: 3px 8px }
.grilla .dia { min-width: 24px; height: 25px }
.grilla .dia.letra { font-size: 10px; font-weight: 700 }
.grilla .dia.lect { color: #0b2440 }
.grilla .fin { background: #e6e9ec !important; color: #8796a5 }
.grilla .celda { min-width: 24px; height: 25px; font-weight: 700; color: #16324a }
.grilla .celda.aus { color: #bd1f2d; background: #fdeef0 }
.grilla .celda.atr { background: #fff1d6; color: #a35f00 }
.grilla .tot { background: #eef4fa; font-weight: 800; min-width: 52px; color: #16324a }
.grilla .rojo { color: #bd1f2d }
.grilla .ambar { color: #b56b12 }
.grilla tr.retirado .nombre, .grilla tr.retirado .dato { color: #8a96a3 }
.retiro { display: block; font-size: 10px; color: #8a6a1f; font-weight: 600 }
.nota { margin: 10px 2px 0; font-size: 12px; color: #486477 }
</style>
