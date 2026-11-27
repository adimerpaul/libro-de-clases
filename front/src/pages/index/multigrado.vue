<template>
  <q-page class="page">
    <div class="mgHero">
      <div>
        <span class="eyebrow mgEyebrow">Aula multigrado rural</span>
        <h1>Una experiencia común. OA y desafíos diferenciados.</h1>
        <p>
          Para aulas donde un mismo docente atiende varios cursos simultáneamente, manteniendo la trazabilidad curricular
          por nivel sin multiplicar el trabajo administrativo.
        </p>
        <div class="mgPills">
          <span v-if="$auth.user?.colegio"><q-icon name="fas fa-school" size="11px" /> {{ $auth.user.colegio.nombre }}</span>
          <span><q-icon name="fas fa-chalkboard-user" size="11px" /> {{ $auth.user?.name }}</span>
          <span v-if="form.cursos?.length"><q-icon name="fas fa-layer-group" size="11px" /> {{ form.cursos.map(c => c.nivel).join(' + ') }}</span>
        </div>
      </div>
      <div class="mgScore">
        <b>{{ form.cursos?.length || 0 }}</b><small>niveles en la planificación abierta</small>
        <b>{{ planes.length }}</b><small>{{ puede.ver ? 'planificaciones del año' : 'planificaciones articuladas' }}</small>
      </div>
    </div>

    <div class="mgTabs">
      <button v-for="t in tabsVisibles" :key="t.value" type="button" class="mgTab" :class="{ active: tab === t.value }" @click="tab = t.value">
        <q-icon :name="t.icon" size="12px" class="q-mr-xs" />{{ t.label }}
      </button>
    </div>

    <!-- ── Listado ── -->
    <div v-if="tab === 'lista'" class="card">
      <div class="cardHead">
        <div>
          <h3>{{ puede.ver ? 'Planificaciones multigrado del establecimiento' : 'Mis planificaciones multigrado' }}</h3>
          <p class="subtle">No son planificaciones independientes por curso: es una experiencia compartida con OA, tareas y evidencias por nivel.</p>
        </div>
        <div class="row q-gutter-sm items-center">
          <q-select v-model="filtroEstado" :options="cat.estados" emit-value map-options clearable dense outlined label="Estado" style="min-width: 190px" />
          <q-btn v-if="puede.crear" no-caps unelevated class="btnPrimary" icon="fas fa-plus" label="Nueva planificación" @click="nueva" />
        </div>
      </div>

      <q-linear-progress v-if="cargando" indeterminate color="positive" />

      <div class="mgLista">
        <div v-for="p in planesFiltrados" :key="p.id" class="mgPlan" @click="abrir(p)">
          <div class="row items-center justify-between no-wrap q-gutter-x-sm">
            <b class="mgPlanTema">{{ p.tema }}</b>
            <span class="badge" :class="ESTADO_CLASE[p.estado]">{{ estadoTxt(p.estado) }}</span>
          </div>
          <small class="subtle">
            {{ fechaTxt(p.fecha) }}<template v-if="p.hora_inicio"> · {{ p.hora_inicio.slice(0, 5) }}</template>
            · {{ p.asignatura?.nombre }}<template v-if="puede.ver"> · {{ p.docente?.name }}</template>
          </small>
          <div class="row q-gutter-xs q-mt-xs">
            <span v-for="n in p.niveles" :key="n.id" class="badge" :style="{ color: colorNivel(n.nivel), borderColor: colorNivel(n.nivel) + '55' }">
              {{ n.curso ? `${n.curso.nivel} ${n.curso.letra}` : n.nivel }}<template v-if="n.oa_codigo"> · {{ n.oa_codigo }}</template>
            </span>
            <span v-if="p.en_microcentro" class="badge ok"><q-icon name="fas fa-share-nodes" size="9px" /> Microcentro</span>
          </div>
          <div v-if="p.estado === 'observada' && p.observacion_utp" class="mgObs q-mt-xs">
            <b>Observación UTP:</b> {{ p.observacion_utp }}
          </div>
        </div>
        <div v-if="!cargando && !planesFiltrados.length" class="vacio">
          <q-icon name="fas fa-seedling" size="28px" />
          <b>Sin planificaciones multigrado</b>
          <span class="subtle">Crea una combinando dos o más cursos de 1° a 6° Básico en los que dictas la misma asignatura.</span>
        </div>
      </div>
    </div>

    <!-- ── Editor (Planificar / Gestión simultánea / Metodologías / Evaluación) ── -->
    <template v-else-if="TABS_EDITOR.includes(tab)">
      <div v-if="!abierta" class="card vacio">
        <q-icon name="far fa-folder-open" size="28px" />
        <b>No hay una planificación abierta</b>
        <span class="subtle">Abre una desde el listado o crea una nueva.</span>
        <div class="row q-gutter-sm q-mt-sm">
          <q-btn flat no-caps label="Ir al listado" @click="tab = 'lista'" />
          <q-btn v-if="puede.crear" no-caps unelevated class="btnPrimary" label="Nueva planificación" @click="nueva" />
        </div>
      </div>

      <template v-else>
        <div class="card mgBarra">
          <div class="col">
            <b>{{ form.id ? form.tema || 'Planificación multigrado' : 'Nueva planificación multigrado' }}</b>
            <div class="row items-center q-gutter-x-sm">
              <span class="badge" :class="ESTADO_CLASE[form.estado || 'borrador']">{{ estadoTxt(form.estado || 'borrador') }}</span>
              <small v-if="form.docente && !esPropia" class="subtle">Docente: {{ form.docente.name }}</small>
              <small v-if="form.revisor" class="subtle">Revisó: {{ form.revisor.name }}</small>
              <small v-if="soloLectura" class="subtle"><q-icon name="fas fa-lock" size="10px" /> Solo lectura</small>
            </div>
          </div>
          <div class="row q-gutter-sm">
            <q-btn flat no-caps icon="fas fa-xmark" label="Cerrar" @click="cerrar" />
            <q-btn v-if="puede.revisar && form.id && ['enviada', 'aprobada', 'observada'].includes(form.estado)" no-caps outline color="primary" icon="fas fa-clipboard-check" label="Revisar (UTP)" @click="dlgRevisar = true" />
            <q-btn v-if="esPropia && form.id && ['borrador', 'observada'].includes(form.estado)" no-caps outline color="primary" icon="far fa-paper-plane" label="Enviar a UTP" :loading="accion === 'enviar'" @click="enviar" />
            <q-btn v-if="esPropia && form.id && form.estado !== 'publicada'" no-caps outline color="positive" icon="fas fa-book" label="Registrar en el libro" :loading="accion === 'publicar'" @click="publicar" />
            <q-btn v-if="!soloLectura" no-caps unelevated class="btnPrimary" icon="far fa-floppy-disk" label="Guardar" :loading="guardando" @click="guardar" />
          </div>
        </div>
        <div v-if="form.estado === 'observada' && form.observacion_utp" class="mgObs q-mb-md"><b>Observación UTP:</b> {{ form.observacion_utp }}</div>

        <!-- Planificar -->
        <template v-if="tab === 'planificar'">
          <div class="mgGrid2">
            <div class="card">
              <div class="cardHead"><h3>1 · Configurar aula combinada</h3><span class="badge ok">{{ form.cursos.length }} niveles</span></div>
              <q-select
                v-model="form.asignatura_id" :options="cat.asignaturas" option-value="id" option-label="nombre" emit-value map-options
                dense outlined label="Asignatura / área común" :readonly="soloLectura" class="q-mb-sm"
                @update:model-value="alCambiarAsignatura"
              />
              <div class="mgPicker">
                <label
                  v-for="c in cursosParaElegir" :key="c.id" class="mgGrade" :class="{ active: incluido(c.id), off: soloLectura || !puedeUsar(c) }"
                  :style="{ '--grade': c.color }"
                >
                  <input type="checkbox" :checked="incluido(c.id)" :disabled="soloLectura || !puedeUsar(c)" @change="alternarCurso(c, $event.target.checked)">
                  <b>{{ c.nombre }}</b>
                  <small>{{ incluido(c.id) ? 'Incluido' : puedeUsar(c) ? 'Agregar' : 'Sin la asignatura' }}</small>
                </label>
                <div v-if="!cursosParaElegir.length" class="subtle">No tienes cursos de 1° a 6° Básico este año.</div>
              </div>
              <div class="mgForm">
                <q-input v-model="form.fecha" type="date" label="Fecha" dense outlined stack-label :readonly="soloLectura" />
                <q-input v-model="form.hora_inicio" type="time" label="Hora" dense outlined stack-label :readonly="soloLectura" />
                <q-input v-model.number="form.duracion_minutos" type="number" label="Minutos" dense outlined :readonly="soloLectura" />
                <q-input v-model="form.tema" label="Tema articulador común" dense outlined class="span3" :readonly="soloLectura" />
                <q-select v-model="form.contexto" :options="cat.contextos" label="Contexto territorial" dense outlined clearable class="span3" :readonly="soloLectura" />
              </div>
            </div>

            <div class="card">
              <div class="cardHead"><h3>Experiencia común</h3><span class="badge blue">Una clase · varios OA</span></div>
              <div class="mgCommon">
                <q-input v-model="form.pregunta" type="textarea" autogrow label="Pregunta articuladora" dense outlined :readonly="soloLectura" />
                <div class="mgPhases">
                  <q-input v-model="form.inicio" type="textarea" autogrow label="Inicio común" dense outlined :readonly="soloLectura" hint="Exploración del entorno, activación y criterios de éxito" />
                  <q-input v-model="form.desarrollo" type="textarea" autogrow label="Desarrollo diferenciado" dense outlined :readonly="soloLectura" hint="Grupos de nivel, estaciones, atención focalizada" />
                  <q-input v-model="form.cierre" type="textarea" autogrow label="Cierre común" dense outlined :readonly="soloLectura" hint="Socialización intercurso y metacognición" />
                </div>
              </div>
            </div>
          </div>

          <div class="mgSection">OA y actividades diferenciadas por curso</div>
          <div class="mgColumns">
            <div v-for="c in form.cursos" :key="c.curso_id" class="mgLevel" :style="{ '--grade': colorNivel(c.nivel) }">
              <div class="mgLevelHead"><b>{{ c.nombre || c.nivel }}</b><span>{{ oaCodigo(c) || 'Sin OA' }}</span></div>
              <q-select
                v-model="c.objetivo_aprendizaje_id" :options="oasDe(c.nivel)" option-value="id" :option-label="o => o.codigo" emit-value map-options
                dense outlined clearable label="OA oficial" :readonly="soloLectura" :loading="cargandoOa[clave(c.nivel)]" class="q-mt-sm"
              >
                <template #option="{ opt, itemProps }">
                  <q-item v-bind="itemProps">
                    <q-item-section>
                      <q-item-label><b>{{ opt.codigo }}</b><span v-if="opt.priorizado" class="badge ok q-ml-xs">Priorizado</span> · {{ opt.unidad }}</q-item-label>
                      <q-item-label caption lines="3">{{ opt.texto }}</q-item-label>
                    </q-item-section>
                  </q-item>
                </template>
              </q-select>
              <p class="mgOa">{{ oaTexto(c) || 'Elige un OA del catálogo oficial (el texto no se edita).' }}</p>
              <q-input v-model="c.actividad" type="textarea" autogrow label="Actividad diferenciada" dense outlined :readonly="soloLectura" />
              <q-input v-model="c.evidencia" label="Evidencia" dense outlined class="q-mt-sm" :readonly="soloLectura" />
              <q-select v-model="c.apoyo" :options="cat.apoyos" emit-value map-options label="Apoyo / autonomía" dense outlined class="q-mt-sm" :readonly="soloLectura" />
            </div>
            <div v-if="!form.cursos.length" class="subtle">Marca al menos dos cursos en "Configurar aula combinada".</div>
          </div>
          <div class="scopeNotice q-mt-md">
            <b>Principio:</b> no son {{ form.cursos.length || 'varias' }} planificaciones independientes. Al registrar la clase en el libro, se escribe una sola vez y queda
            en el leccionario de cada curso con su propio OA.
          </div>
        </template>

        <!-- Gestión simultánea -->
        <div v-else-if="tab === 'tiempo'" class="card">
          <div class="cardHead">
            <div>
              <h3>Gestión simultánea del aula</h3>
              <p class="subtle">A quién atiende directamente el docente y qué hace el resto del aula en cada momento.</p>
            </div>
            <div v-if="!soloLectura" class="row q-gutter-sm">
              <q-btn flat no-caps icon="fas fa-wand-magic-sparkles" label="Bloque sugerido" :disable="form.cursos.length < 2" @click="bloqueSugerido" />
              <q-btn flat no-caps icon="fas fa-plus" label="Momento" @click="form.momentos.push({ inicio: '', fin: '', grupo: '', actividad: '', resto: '' })" />
            </div>
          </div>
          <div class="mgTimeline">
            <div v-for="(m, i) in form.momentos" :key="i" class="mgSlot">
              <div class="row no-wrap q-gutter-x-xs">
                <q-input v-model="m.inicio" type="time" dense outlined :readonly="soloLectura" class="col" />
                <q-input v-model="m.fin" type="time" dense outlined :readonly="soloLectura" class="col" />
              </div>
              <div>
                <q-input v-model="m.grupo" dense outlined label="Con el docente" :readonly="soloLectura" />
                <q-input v-model="m.actividad" dense outlined autogrow type="textarea" label="Actividad" class="q-mt-xs" :readonly="soloLectura" />
              </div>
              <q-input v-model="m.resto" dense outlined autogrow type="textarea" label="Resto del aula" :readonly="soloLectura" />
              <q-btn v-if="!soloLectura" flat round dense size="sm" icon="far fa-trash-can" color="negative" @click="form.momentos.splice(i, 1)" />
            </div>
            <div v-if="!form.momentos.length" class="subtle">Sin momentos. Usa "Bloque sugerido" para partir de la estructura base.</div>
          </div>
          <div class="mgStats">
            <div class="mini"><b>{{ form.duracion_minutos || 90 }} min</b><small>duración del bloque</small></div>
            <div class="mini"><b>{{ form.momentos.filter(m => !/todo el grupo|tutor/i.test(m.grupo)).length }}</b><small>momentos de atención focalizada</small></div>
            <div class="mini"><b>{{ form.momentos.filter(m => /tutor/i.test(m.grupo)).length }}</b><small>momentos de tutoría intercurso</small></div>
          </div>
        </div>

        <!-- Metodologías y recursos -->
        <div v-else-if="tab === 'metodos'" class="card">
          <h3 class="q-mt-none">Metodologías multigrado</h3>
          <p class="subtle">Estrategias para combinar experiencias comunes, trabajo autónomo y diferenciación.</p>
          <div class="mgMethods">
            <div v-for="m in cat.metodologias" :key="m.value" class="mgMethod" :class="{ sel: form.metodologias.includes(m.value) }">
              <div class="mgIcon"><q-icon :name="m.icono" size="18px" /></div>
              <h4>{{ m.titulo }}</h4>
              <p>{{ m.descripcion }}</p>
              <small>{{ m.nota }}</small>
              <q-btn
                v-if="!soloLectura" dense no-caps :outline="!form.metodologias.includes(m.value)" unelevated color="positive"
                :label="form.metodologias.includes(m.value) ? 'En la planificación' : 'Usar metodología'"
                :icon="form.metodologias.includes(m.value) ? 'fas fa-check' : undefined" @click="alternar(form.metodologias, m.value)"
              />
            </div>
          </div>
          <div class="mgSection">Recursos multigrado de la clase</div>
          <div class="mgMethods">
            <div v-for="r in cat.recursos" :key="r.value" class="mgMethod" :class="{ sel: form.recursos.includes(r.value) }">
              <div class="mgIcon"><q-icon :name="r.icono" size="18px" /></div>
              <span class="badge blue">{{ r.tipo }}</span>
              <h4>{{ r.titulo }}</h4>
              <p>{{ r.descripcion }}</p>
              <q-btn
                v-if="!soloLectura" dense no-caps :outline="!form.recursos.includes(r.value)" unelevated color="positive"
                :label="form.recursos.includes(r.value) ? 'Agregado a la clase' : 'Agregar a clase'"
                :icon="form.recursos.includes(r.value) ? 'fas fa-check' : undefined" @click="alternar(form.recursos, r.value)"
              />
            </div>
          </div>
          <div v-if="$auth.hasPermission(['recursos.ver', 'clases.dictar'])" class="q-mt-md">
            <q-btn flat no-caps icon="fas fa-toolbox" label="Buscar material en la Biblioteca" to="/recursos" />
          </div>
        </div>

        <!-- Evaluación -->
        <div v-else-if="tab === 'evaluar'" class="card">
          <h3 class="q-mt-none">Evaluación multigrado</h3>
          <p class="subtle">Un producto o situación común con criterios diferenciados según el OA de cada nivel.</p>
          <div class="mgAssess">
            <div class="col">
              <span class="badge blue">Producto común</span>
              <q-input v-model="form.producto" dense outlined class="q-mt-sm" label="Producto o situación evaluativa común" placeholder="Mural / mapa del ecosistema cercano" :readonly="soloLectura" />
            </div>
          </div>
          <div class="mgRubricWrap">
            <table class="mgRubric">
              <thead><tr><th>Curso</th><th>OA / foco</th><th>Criterio observable</th><th>Evidencia</th><th v-if="puedeEvaluar" /></tr></thead>
              <tbody>
                <tr v-for="c in form.cursos" :key="c.curso_id">
                  <td><b :style="{ color: colorNivel(c.nivel) }">{{ c.nombre || c.nivel }}</b></td>
                  <td>{{ oaCodigo(c) || '—' }}</td>
                  <td><q-input v-model="c.criterio" dense borderless autogrow type="textarea" placeholder="Criterio de logro del nivel" :readonly="soloLectura" /></td>
                  <td>{{ c.evidencia || '—' }}</td>
                  <td v-if="puedeEvaluar">
                    <q-btn
                      dense flat no-caps size="sm" icon="fas fa-flask" label="Crear instrumento" :disable="!c.objetivo_aprendizaje_id"
                      @click="crearInstrumento(c)"
                    />
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="scopeNotice q-mt-md">
            El corrector mantiene el nivel de cada estudiante: una misma producción colectiva genera evidencias por curso sin mezclar los estándares de logro.
            "Crear instrumento" abre Evaluaciones con el OA del curso ya elegido.
          </div>
        </div>
      </template>
    </template>

    <MgCobertura v-else-if="tab === 'cobertura'" :asignaturas="cat.asignaturas" />
    <MgMicrocentro v-else-if="tab === 'microcentro'" :metodologias="cat.metodologias" :puede-crear="puede.crear" @duplicada="alDuplicar" />

    <!-- Revisión UTP -->
    <q-dialog v-model="dlgRevisar">
      <q-card style="width: 520px; max-width: 95vw; border-radius: 18px">
        <q-card-section>
          <div class="text-h6">Revisión UTP</div>
          <div class="subtle">{{ form.tema }}</div>
        </q-card-section>
        <q-card-section>
          <q-input v-model="observacion" type="textarea" autogrow outlined label="Observación (obligatoria para observar)" />
        </q-card-section>
        <q-card-actions align="right">
          <q-btn flat no-caps label="Cancelar" v-close-popup />
          <q-btn no-caps outline color="warning" label="Observar" :loading="accion === 'revisar'" @click="revisar('observada')" />
          <q-btn no-caps unelevated color="positive" label="Aprobar" :loading="accion === 'revisar'" @click="revisar('aprobada')" />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { computed, getCurrentInstance, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { mensajeError } from '../../composables/useCrud'
import MgCobertura from '../../components/multigrado/MgCobertura.vue'
import MgMicrocentro from '../../components/multigrado/MgMicrocentro.vue'

definePage({ meta: { title: 'Aula Multigrado', permiso: ['multigrado.ver', 'multigrado.crear', 'clases.dictar'] } })
defineOptions({ name: 'AulaMultigradoPage' })

const { proxy } = getCurrentInstance()
const route = useRoute()
const router = useRouter()

const TABS = [
  { value: 'lista', label: 'Planificaciones', icon: 'fas fa-list' },
  { value: 'planificar', label: 'Planificar', icon: 'far fa-calendar-days' },
  { value: 'tiempo', label: 'Gestión simultánea', icon: 'far fa-clock' },
  { value: 'metodos', label: 'Metodologías y recursos', icon: 'fas fa-puzzle-piece' },
  { value: 'evaluar', label: 'Evaluación', icon: 'fas fa-bullseye' },
  { value: 'cobertura', label: 'Cobertura UTP', icon: 'fas fa-chart-column', ver: true },
  { value: 'microcentro', label: 'Microcentro', icon: 'fas fa-people-roof' },
]
const TABS_EDITOR = ['planificar', 'tiempo', 'metodos', 'evaluar']
const ESTADO_CLASE = { borrador: 'warn', enviada: 'blue', observada: 'red', aprobada: 'ok', publicada: 'violeta' }

const cat = ref({ niveles: [], estados: [], contextos: [], apoyos: [], metodologias: [], recursos: [], asignaturas: [] })
const puede = ref({ ver: false, crear: false, revisar: false, eliminar: false })
const cursos = ref([])
const planes = ref([])
const cargando = ref(true)
const filtroEstado = ref(null)
const tab = ref(TABS.some(t => t.value === route.query.tab) ? route.query.tab : 'lista')

const tabsVisibles = computed(() => TABS.filter(t => !t.ver || puede.value.ver))
const planesFiltrados = computed(() => planes.value.filter(p => !filtroEstado.value || p.estado === filtroEstado.value))
const puedeEvaluar = computed(() => proxy.$auth.hasPermission('clases.dictar') && esPropia.value)

watch(tab, t => router.replace({ query: { ...route.query, tab: t } }))

const estadoTxt = e => cat.value.estados.find(x => x.value === e)?.label || e
const colorNivel = n => cat.value.niveles.find(x => x.nivel === n)?.color || '#365f7e'
const fechaTxt = f => f ? new Date(f + 'T12:00:00').toLocaleDateString('es-CL', { weekday: 'short', day: 'numeric', month: 'short' }) : ''
const hoy = () => new Date().toISOString().slice(0, 10)

function alternar (lista, valor) {
  const i = lista.indexOf(valor)
  i >= 0 ? lista.splice(i, 1) : lista.push(valor)
}

// ── Formulario ──
const form = ref({ cursos: [], momentos: [], metodologias: [], recursos: [] })
const abierta = ref(false)
const guardando = ref(false)
const accion = ref(null)
const dlgRevisar = ref(false)
const observacion = ref('')

const esPropia = computed(() => !form.value.id || form.value.docente_id === proxy.$auth.user?.id)
const soloLectura = computed(() => !esPropia.value || form.value.estado === 'publicada')
const todosLosCursos = computed(() => proxy.$auth.hasPermission('multigrado.crear'))

const cursosParaElegir = computed(() => {
  // Al ver una planificación ajena se muestran sus cursos aunque no estén en la carga propia
  const propios = cursos.value
  const ajenos = form.value.cursos.filter(c => !propios.some(p => p.id === c.curso_id))
    .map(c => ({ id: c.curso_id, nivel: c.nivel, nombre: c.nombre || c.nivel, color: colorNivel(c.nivel), asignaturas: [] }))
  return [...propios, ...ajenos]
})

const puedeUsar = c => todosLosCursos.value || !form.value.asignatura_id || c.asignaturas.includes(form.value.asignatura_id)
const incluido = id => form.value.cursos.some(c => c.curso_id === id)
const numero = n => parseInt(n) || 0

function vacio () {
  return {
    asignatura_id: cat.value.asignaturas.find(a => /ciencias naturales/i.test(a.nombre))?.id || null,
    fecha: hoy(),
    hora_inicio: '08:30',
    duracion_minutos: 90,
    tema: '',
    pregunta: '',
    contexto: cat.value.contextos[0] || null,
    inicio: '',
    desarrollo: '',
    cierre: '',
    momentos: [],
    metodologias: [],
    recursos: [],
    producto: '',
    estado: 'borrador',
    cursos: [],
  }
}

function nueva () {
  form.value = vacio()
  abierta.value = true
  tab.value = 'planificar'
}

function aForm (p) {
  return {
    ...p,
    hora_inicio: p.hora_inicio ? p.hora_inicio.slice(0, 5) : null,
    momentos: (p.momentos || []).map(m => ({ ...m })),
    metodologias: [...(p.metodologias || [])],
    recursos: [...(p.recursos || [])],
    cursos: (p.niveles || []).map(n => ({
      curso_id: n.curso_id,
      nivel: n.nivel,
      nombre: n.curso ? `${n.curso.nivel} ${n.curso.letra}` : n.nivel,
      objetivo_aprendizaje_id: n.objetivo_aprendizaje_id,
      oa_codigo: n.oa_codigo,
      oa_texto: n.oa_texto,
      actividad: n.actividad,
      evidencia: n.evidencia,
      apoyo: n.apoyo,
      criterio: n.criterio,
    })),
  }
}

function abrir (p) {
  proxy.$axios.get(`multigrado/planificaciones/${p.id}`)
    .then(res => {
      form.value = aForm(res.data)
      abierta.value = true
      tab.value = 'planificar'
    })
    .catch(err => proxy.$alert.error(mensajeError(err)))
}

function cerrar () {
  abierta.value = false
  form.value = { cursos: [], momentos: [], metodologias: [], recursos: [] }
  tab.value = 'lista'
}

// ── OA oficiales por nivel (de la asignatura común) ──
const oas = reactive({})
const cargandoOa = reactive({})
const clave = nivel => `${nivel}|${form.value.asignatura_id}`
const oasDe = nivel => oas[clave(nivel)] || []

function cargarOa (nivel) {
  const k = clave(nivel)
  if (!form.value.asignatura_id || oas[k] || cargandoOa[k]) return
  cargandoOa[k] = true
  proxy.$axios.get('multigrado/oa', { params: { nivel, asignatura_id: form.value.asignatura_id } })
    .then(res => { oas[k] = res.data })
    .finally(() => { cargandoOa[k] = false })
}

watch(() => [form.value.asignatura_id, form.value.cursos.map(c => c.nivel).join()], () => {
  form.value.cursos.forEach(c => cargarOa(c.nivel))
})

const oaDe = c => oasDe(c.nivel).find(o => o.id === c.objetivo_aprendizaje_id)
// Mientras el OA guardado no cambie se muestra su snapshot (texto oficial al guardar)
const oaCodigo = c => oaDe(c)?.codigo || (c.objetivo_aprendizaje_id ? c.oa_codigo : null)
const oaTexto = c => {
  const o = oaDe(c)
  if (c.oa_texto && c.objetivo_aprendizaje_id && (!o || o.codigo === c.oa_codigo)) return c.oa_texto
  return o?.texto
}

function alCambiarAsignatura () {
  form.value.cursos.forEach(c => { c.objetivo_aprendizaje_id = null })
  if (!todosLosCursos.value) {
    form.value.cursos = form.value.cursos.filter(c => cursos.value.find(x => x.id === c.curso_id)?.asignaturas.includes(form.value.asignatura_id))
  }
}

function sugerencias () {
  return proxy.$axios.get('multigrado/sugerencias', {
    params: {
      niveles: form.value.cursos.map(c => c.nivel),
      asignatura_id: form.value.asignatura_id || undefined,
      hora_inicio: form.value.hora_inicio || undefined,
      duracion_minutos: form.value.duracion_minutos || undefined,
    },
  }).then(res => res.data)
}

function alternarCurso (c, marcado) {
  if (!marcado) {
    form.value.cursos = form.value.cursos.filter(x => x.curso_id !== c.id)
    return
  }
  if (form.value.cursos.some(x => x.nivel === c.nivel)) {
    proxy.$alert.error(`Ya hay un curso de ${c.nivel} en el aula`)
    return
  }
  const fila = { curso_id: c.id, nivel: c.nivel, nombre: c.nombre, objetivo_aprendizaje_id: null, actividad: '', evidencia: '', apoyo: null, criterio: '' }
  form.value.cursos = [...form.value.cursos, fila].sort((a, b) => numero(a.nivel) - numero(b.nivel))
  // Sugerencias del nivel (editables) y apoyo según posición en el aula
  sugerencias().then(s => {
    form.value.cursos.forEach(x => {
      const sug = s.niveles[x.nivel]
      if (!sug) return
      x.apoyo = sug.apoyo
      if (x.curso_id === c.id) Object.assign(x, { actividad: sug.actividad, evidencia: sug.evidencia, criterio: sug.criterio })
    })
    if (!form.value.momentos.length && form.value.cursos.length >= 2) form.value.momentos = s.momentos
  }).catch(() => {})
}

function bloqueSugerido () {
  const aplicar = () => sugerencias().then(s => { form.value.momentos = s.momentos }).catch(err => proxy.$alert.error(mensajeError(err)))
  form.value.momentos.length ? proxy.$alert.confirm('¿Reemplazar los momentos actuales por el bloque sugerido?').onOk(aplicar) : aplicar()
}

function payload () {
  const f = form.value
  return {
    asignatura_id: f.asignatura_id,
    fecha: f.fecha,
    hora_inicio: f.hora_inicio || null,
    duracion_minutos: f.duracion_minutos || null,
    tema: f.tema,
    pregunta: f.pregunta || null,
    contexto: f.contexto || null,
    inicio: f.inicio || null,
    desarrollo: f.desarrollo || null,
    cierre: f.cierre || null,
    momentos: f.momentos.map(m => ({ ...m, inicio: m.inicio || null, fin: m.fin || null })),
    metodologias: f.metodologias,
    recursos: f.recursos,
    producto: f.producto || null,
    cursos: f.cursos.map(c => ({
      curso_id: c.curso_id,
      objetivo_aprendizaje_id: c.objetivo_aprendizaje_id || null,
      actividad: c.actividad || null,
      evidencia: c.evidencia || null,
      apoyo: c.apoyo || null,
      criterio: c.criterio || null,
    })),
  }
}

function actualizar (data) {
  form.value = aForm(data)
  const i = planes.value.findIndex(p => p.id === data.id)
  i >= 0 ? planes.value.splice(i, 1, data) : planes.value.unshift(data)
}

function guardar () {
  guardando.value = true
  const req = form.value.id
    ? proxy.$axios.put(`multigrado/planificaciones/${form.value.id}`, payload())
    : proxy.$axios.post('multigrado/planificaciones', payload())
  return req
    .then(res => {
      proxy.$alert.success('Planificación multigrado guardada')
      actualizar(res.data)
    })
    .catch(err => { proxy.$alert.error(mensajeError(err)); throw err })
    .finally(() => { guardando.value = false })
}

function accionPlan (nombre, url, datos, aviso) {
  accion.value = nombre
  return proxy.$axios.post(`multigrado/planificaciones/${form.value.id}/${url}`, datos)
    .then(res => {
      actualizar(res.data)
      proxy.$alert.success(aviso)
      return true
    })
    .catch(err => { proxy.$alert.error(mensajeError(err)); return false })
    .finally(() => { accion.value = null })
}

// Guarda lo pendiente antes de enviar o registrar
const guardarYLuego = fn => (soloLectura.value ? Promise.resolve() : guardar()).then(fn).catch(() => {})

function enviar () {
  guardarYLuego(() => accionPlan('enviar', 'enviar', {}, 'Enviada a UTP para revisión'))
}

function publicar () {
  proxy.$alert.confirm(`Se registrará una clase en el leccionario de ${form.value.cursos.map(c => c.nombre || c.nivel).join(', ')}, cada una con su OA. Después no se podrá modificar. ¿Continuar?`)
    .onOk(() => guardarYLuego(() => accionPlan('publicar', 'publicar', {}, 'Clase registrada en el libro de cada curso')))
}

function revisar (estado) {
  accionPlan('revisar', 'revisar', { estado, observacion: observacion.value || null }, estado === 'aprobada' ? 'Planificación aprobada' : 'Observación enviada al docente')
    .then(ok => {
      if (!ok) return
      dlgRevisar.value = false
      observacion.value = ''
    })
}

function crearInstrumento (c) {
  router.push({ path: '/evaluaciones', query: { oa: c.objetivo_aprendizaje_id, nivel: c.nivel, asignatura_id: form.value.asignatura_id } })
}

function alDuplicar (data) {
  actualizar(data)
  abierta.value = true
  tab.value = 'planificar'
}

// ── Carga ──
function cargarPlanes () {
  cargando.value = true
  return proxy.$axios.get('multigrado/planificaciones')
    .then(res => { planes.value = res.data })
    .catch(err => proxy.$alert.error(mensajeError(err)))
    .finally(() => { cargando.value = false })
}

onMounted(() => {
  proxy.$axios.get('multigrado/catalogos')
    .then(res => {
      const { puede: p, ...resto } = res.data
      cat.value = resto
      puede.value = p
      if (tab.value === 'cobertura' && !p.ver) tab.value = 'lista'
    })
    .catch(err => proxy.$alert.error(mensajeError(err)))
  proxy.$axios.get('multigrado/cursos').then(res => { cursos.value = res.data }).catch(() => {})
  cargarPlanes()
  if (TABS_EDITOR.includes(tab.value)) tab.value = 'lista'
})
</script>

<style scoped>
.mgHero { background: linear-gradient(135deg, #174b3a, #20765a 58%, #2e5c72); color: #fff; border-radius: 22px; padding: 22px; display: grid; grid-template-columns: 1.35fr .65fr; gap: 18px; box-shadow: 0 16px 36px #174b3a30 }
.mgHero h1 { font-size: 28px; line-height: 1.1; margin: 6px 0 8px; color: #fff }
.mgHero p { color: #e3f4ec; max-width: 820px; font-size: 13px; line-height: 1.55; margin: 0 }
.mgEyebrow { color: #d7ffe8 }
.mgPills { display: flex; gap: 7px; flex-wrap: wrap; margin-top: 12px }
.mgPills span { font-size: 11px; background: #ffffff16; border: 1px solid #ffffff25; padding: 6px 9px; border-radius: 999px }
.mgScore { display: grid; grid-template-columns: auto 1fr; gap: 5px 10px; align-content: center; background: #ffffff12; border: 1px solid #ffffff20; border-radius: 16px; padding: 14px }
.mgScore b { font-size: 34px }
.mgScore small { align-self: center; color: #dff3e8 }

.mgTabs { display: flex; gap: 7px; flex-wrap: wrap; margin: 14px 0 }
.mgTab { border: 1px solid #cbded6; background: #fff; color: #245d49; border-radius: 999px; padding: 8px 13px; font: inherit; font-size: 12px; font-weight: 800; cursor: pointer }
.mgTab:hover { background: #f3faf6 }
.mgTab.active { background: #1f6d52; color: #fff; border-color: #1f6d52; box-shadow: 0 6px 16px #1f6d5233 }

.cardHead { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap; margin-bottom: 8px }
.cardHead h3 { margin: 0 0 4px }

.mgLista { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 10px; margin-top: 10px }
.mgPlan { border: 1px solid #dce6e2; border-left: 5px solid #2a765b; border-radius: 0 14px 14px 0; padding: 11px 12px; background: #fff; cursor: pointer; transition: box-shadow .15s, transform .15s }
.mgPlan:hover { box-shadow: 0 6px 16px rgba(22, 52, 80, .1); transform: translateY(-1px) }
.mgPlanTema { font-size: 14px; line-height: 1.3 }
.mgObs { background: #fdeef0; border: 1px solid #f3c9cf; color: #8d1822; border-radius: 10px; padding: 8px 10px; font-size: 12px }
.vacio { display: flex; flex-direction: column; align-items: center; gap: 6px; padding: 36px; text-align: center; color: #486477; grid-column: 1 / -1 }

.mgBarra { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 12px; padding: 10px 14px }
.mgGrid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px }
.mgPicker { display: grid; grid-template-columns: repeat(3, 1fr); gap: 7px; margin-bottom: 12px }
.mgGrade { border: 1px solid #d6e1e7; border-top: 4px solid var(--grade); border-radius: 12px; padding: 9px; background: #fff; display: flex; flex-direction: column; gap: 3px; cursor: pointer }
.mgGrade input { display: none }
.mgGrade.active { background: color-mix(in srgb, var(--grade) 8%, #fff); box-shadow: 0 5px 15px color-mix(in srgb, var(--grade) 18%, transparent) }
.mgGrade.off { cursor: default; opacity: .6 }
.mgGrade.active.off { opacity: 1 }
.mgGrade b { font-size: 12px; color: var(--grade) }
.mgGrade small { font-size: 10px; color: #718493 }
.mgForm { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px }
.span3 { grid-column: 1 / -1 }
.mgCommon { display: grid; gap: 10px; border: 1px solid #d9e5df; background: linear-gradient(180deg, #f8fcfa, #fff); border-radius: 14px; padding: 13px }
.mgPhases { display: grid; gap: 10px }

.mgSection { font-size: 11px; font-weight: 900; letter-spacing: .12em; text-transform: uppercase; color: #2b614f; margin: 18px 0 8px }
.mgColumns { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 10px }
.mgLevel { border: 1px solid #d7e1e7; border-top: 5px solid var(--grade); border-radius: 15px; padding: 12px; background: #fff; box-shadow: 0 8px 18px #0b244008 }
.mgLevelHead { display: flex; justify-content: space-between; align-items: center; gap: 8px }
.mgLevelHead b { font-size: 14px; color: var(--grade) }
.mgLevelHead span { font-size: 10px; background: #eef4f7; padding: 4px 7px; border-radius: 999px; color: #5b7181 }
.mgOa { font-size: 12px; color: #607789; line-height: 1.45; min-height: 52px; margin: 8px 0 }

.mgTimeline { display: grid; gap: 8px }
.mgSlot { display: grid; grid-template-columns: 210px 1.2fr .9fr auto; gap: 10px; align-items: start; border: 1px solid #dce6e2; border-left: 5px solid #2a765b; background: #fff; border-radius: 0 12px 12px 0; padding: 9px }
.mgStats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-top: 12px }
.mini { border: 1px solid #dce6e2; border-radius: 12px; padding: 10px 12px; background: #f6fbf8 }
.mini b { display: block; font-size: 20px; color: #1f6d52 }
.mini small { color: #5d776c }

.mgMethods { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px }
.mgMethod { border: 1px solid #dce6e2; border-radius: 14px; padding: 12px; background: #fff; display: flex; flex-direction: column; align-items: flex-start; gap: 4px }
.mgMethod.sel { border-color: #2f8768; background: #f3faf6 }
.mgMethod h4 { margin: 6px 0 2px; font-size: 14px }
.mgMethod p { font-size: 12px; line-height: 1.5; color: #5d7480; margin: 0; flex: 1 }
.mgMethod small { font-size: 11px; color: #2f7259; margin-bottom: 6px }
.mgIcon { width: 40px; height: 40px; border-radius: 12px; background: #eaf6f0; color: #1f6d52; display: grid; place-items: center }

.mgAssess { display: flex; align-items: center; gap: 16px; padding: 14px; border: 1px solid #d6e5dd; background: #f4faf7; border-radius: 14px; margin-bottom: 12px }
.mgRubricWrap { overflow-x: auto }
.mgRubric { width: 100%; border-collapse: collapse; font-size: 12px }
.mgRubric th, .mgRubric td { border: 1px solid #d9e4e0; padding: 6px 8px; text-align: left; vertical-align: top }
.mgRubric th { background: #eaf5f0; color: #285f4c }

@media (max-width: 1100px) {
  .mgHero, .mgGrid2 { grid-template-columns: 1fr }
  .mgMethods { grid-template-columns: repeat(2, minmax(0, 1fr)) }
  .mgSlot { grid-template-columns: 1fr 1fr; }
}
@media (max-width: 720px) {
  .mgPicker, .mgMethods, .mgStats, .mgSlot { grid-template-columns: 1fr }
  .mgForm { grid-template-columns: 1fr 1fr }
}
</style>
