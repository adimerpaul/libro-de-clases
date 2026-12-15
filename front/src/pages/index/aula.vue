<template>
  <q-page class="page">
    <div class="pageHead">
      <div>
        <h1>Aula virtual</h1>
        <p v-if="curso?.estudia">Las clases de tu curso: horario, material y actividades. Envía tu respuesta y revisa los comentarios del docente.</p>
        <p v-else>
          Sesiones del curso, a distancia o en sala: instrucciones, material y una actividad con entrega.
          No registra asistencia ni leccionario: eso sigue en el libro de clases.
        </p>
      </div>
      <div class="row q-gutter-sm items-center">
        <q-select v-model="anio" :options="anios" dense outlined label="Año escolar" style="width: 130px" @update:model-value="cargarCursos()" />
        <q-select
          v-model="cursoId" :options="opcionesCurso" emit-value map-options dense outlined label="Curso" style="min-width: 190px"
          :disable="!cursos.length" @update:model-value="cambiarCurso()"
        />
        <q-btn v-if="curso?.crea" no-caps unelevated class="btnPrimary" icon="fas fa-plus" label="Nueva sesión" @click="nueva" />
      </div>
    </div>

    <div v-if="!cargandoCursos && !cursos.length" class="card vacio">
      <q-icon name="fas fa-laptop-file" size="30px" />
      <div>No tienes cursos con aula virtual en {{ anio }}.</div>
    </div>

    <div v-else class="aula">
      <!-- Sesiones -->
      <aside class="card" aria-label="Sesiones del curso">
        <div class="cardHead"><h3>Sesiones</h3></div>
        <q-inner-loading :showing="cargandoLista || cargandoCursos" />
        <div v-if="!lista.length && !cargandoLista" class="subtle">
          {{ curso?.crea ? 'Aún no hay sesiones. Crea la primera con «Nueva sesión».' : 'Todavía no hay sesiones publicadas.' }}
        </div>
        <button
          v-for="s in lista" :key="s.id" type="button" class="sesion" :class="{ activa: s.id === sesion?.id }"
          :aria-current="s.id === sesion?.id" @click="abrir(s.id)"
        >
          <q-icon :name="s.modalidad === 'virtual' ? 'fas fa-video' : 'fas fa-chalkboard-user'" class="ico" />
          <span class="txt">
            <b>{{ s.titulo }}</b>
            <small>{{ fechaCl(s.fecha) }}{{ s.hora_inicio ? ` · ${s.hora_inicio}` : '' }}{{ s.asignatura ? ` · ${s.asignatura}` : '' }}</small>
            <span class="chips">
              <span v-if="!s.publicada" class="badge warn">Borrador</span>
              <span v-if="s.entregas" class="badge blue">{{ s.entregas }} {{ s.entregas === 1 ? 'entrega' : 'entregas' }}</span>
              <span v-if="s.por_revisar" class="badge red">{{ s.por_revisar }} por revisar</span>
              <template v-if="curso?.estudia && s.con_actividad">
                <span v-if="s.mi_entrega === 'revisada'" class="badge ok">Revisada</span>
                <span v-else-if="s.mi_entrega" class="badge blue">Enviada</span>
                <span v-else class="badge warn">Por entregar</span>
              </template>
            </span>
          </span>
        </button>
        <div v-if="pagina > 1 || haySiguiente" class="paginas">
          <q-btn flat dense no-caps icon="fas fa-chevron-left" label="Anterior" :disable="pagina === 1" @click="cargarLista(pagina - 1)" />
          <q-btn flat dense no-caps icon-right="fas fa-chevron-right" label="Siguiente" :disable="!haySiguiente" @click="cargarLista(pagina + 1)" />
        </div>
      </aside>

      <!-- Detalle -->
      <section class="card" aria-label="Detalle de la sesión">
        <q-inner-loading :showing="cargandoDetalle" />
        <div v-if="!sesion" class="vacio subtle">
          <q-icon name="fas fa-hand-pointer" size="24px" />
          <div>Elige una sesión de la lista.</div>
        </div>
        <template v-else>
          <div class="detalleHead">
            <div>
              <h2>{{ sesion.titulo }}</h2>
              <div class="subtle">{{ fechaCl(sesion.fecha) }}{{ sesion.hora_inicio ? ` · ${sesion.hora_inicio} h` : '' }} · {{ sesion.curso }}{{ sesion.asignatura ? ` · ${sesion.asignatura}` : '' }}{{ sesion.docente ? ` · ${sesion.docente}` : '' }}</div>
              <div class="chips">
                <span class="badge blue">{{ sesion.modalidad === 'virtual' ? 'Virtual' : 'Presencial' }}</span>
                <span v-if="puede.gestionar" class="badge" :class="sesion.publicada ? 'ok' : 'warn'">{{ sesion.publicada ? 'Publicada' : 'Borrador' }}</span>
              </div>
            </div>
            <div class="row q-gutter-sm">
              <template v-if="puede.gestionar">
                <q-btn v-if="sesion.modalidad === 'presencial'" no-caps outline color="primary" icon="fas fa-display" label="Proyectar en aula" @click="proyectando = true" />
                <template v-if="!sesion.publicada">
                  <q-btn no-caps outline color="primary" icon="fas fa-pen" label="Editar" @click="editar" />
                  <q-btn no-caps unelevated class="btnPrimary" icon="fas fa-paper-plane" label="Publicar" :loading="guardando" @click="publicar" />
                </template>
              </template>
              <q-btn v-if="puede.eliminar" flat round color="negative" icon="far fa-trash-can" aria-label="Eliminar sesión" @click="eliminar" />
            </div>
          </div>

          <div v-if="esHttps(sesion.enlace_reunion) || esHttps(sesion.enlace_material)" class="enlaces">
            <q-btn v-if="esHttps(sesion.enlace_reunion)" v-bind="nuevaPestana(sesion.enlace_reunion)" no-caps unelevated class="btnPrimary" icon="fas fa-video" label="Entrar a la videoclase" />
            <q-btn v-if="esHttps(sesion.enlace_material)" v-bind="nuevaPestana(sesion.enlace_material)" no-caps outline color="primary" icon="fas fa-file-lines" label="Abrir material de apoyo" />
          </div>

          <h3>Instrucciones</h3>
          <p class="texto">{{ sesion.instrucciones }}</p>

          <template v-if="sesion.actividad">
            <h3>Actividad</h3>
            <p class="texto actividad">{{ sesion.actividad }}</p>

            <!-- Estudiante -->
            <q-form v-if="puede.entregar" class="q-mt-md" @submit.prevent="entregar">
              <q-input v-model="respuesta" type="textarea" autogrow outlined label="Tu respuesta" maxlength="6000" counter :rules="[v => !!(v || '').trim() || 'Escribe tu respuesta']" />
              <div class="row items-center justify-between q-mt-sm">
                <span class="subtle">Se envía una sola vez: revísala antes de entregar.</span>
                <q-btn type="submit" no-caps unelevated class="btnPrimary" icon="fas fa-paper-plane" label="Enviar actividad" :loading="guardando" />
              </div>
            </q-form>
            <template v-if="miEntrega">
              <h3>Tu entrega</h3>
              <div class="entrega">
                <div class="subtle">Enviada el {{ fechaHora(miEntrega.enviada_en) }}</div>
                <p class="texto">{{ miEntrega.respuesta }}</p>
                <div v-if="miEntrega.retroalimentacion" class="comentario">
                  <b>Retroalimentación{{ miEntrega.revisor ? ` de ${miEntrega.revisor}` : '' }}</b>
                  <p class="texto">{{ miEntrega.retroalimentacion }}</p>
                </div>
                <span v-else class="badge warn">Pendiente de revisión</span>
              </div>
            </template>

            <!-- Docente -->
            <template v-if="puede.gestionar && sesion.publicada">
              <h3>Entregas del curso</h3>
              <div v-if="!entregas.length" class="subtle">Aún no hay entregas.</div>
              <div v-for="e in entregas" :key="e.id" class="entrega">
                <div class="row items-center justify-between">
                  <b>{{ e.estudiante || 'Estudiante eliminado' }}</b>
                  <span class="badge" :class="e.revisada_en ? 'ok' : 'warn'">{{ e.revisada_en ? 'Revisada' : 'Por revisar' }}</span>
                </div>
                <div class="subtle">{{ fechaHora(e.enviada_en) }}</div>
                <p class="texto">{{ e.respuesta }}</p>
                <q-input v-model="e.borrador" type="textarea" autogrow outlined dense label="Retroalimentación" maxlength="4000" />
                <div class="text-right q-mt-sm">
                  <q-btn
                    no-caps outline dense color="primary" class="q-px-sm" label="Guardar retroalimentación" :loading="revisando === e.id"
                    :disable="!e.borrador.trim() || e.borrador.trim() === e.retroalimentacion" @click="retroalimentar(e)"
                  />
                </div>
              </div>
              <div v-if="paginaEntregas > 1 || hayMasEntregas" class="paginas">
                <q-btn flat dense no-caps icon="fas fa-chevron-left" label="Anterior" :disable="paginaEntregas === 1" @click="abrir(sesion.id, paginaEntregas - 1)" />
                <q-btn flat dense no-caps icon-right="fas fa-chevron-right" label="Siguiente" :disable="!hayMasEntregas" @click="abrir(sesion.id, paginaEntregas + 1)" />
              </div>
              <q-expansion-item v-if="sinEntrega.length" dense icon="fas fa-hourglass-half" :label="`Sin entrega (${sinEntrega.length})`" class="q-mt-md">
                <ul class="faltan"><li v-for="(n, i) in sinEntrega" :key="i">{{ n }}</li></ul>
              </q-expansion-item>
            </template>
          </template>
        </template>
      </section>
    </div>

    <!-- Proyección: solo el contenido, en gran formato -->
    <q-dialog v-model="proyectando" maximized>
      <q-card v-if="sesion" class="proyeccion">
        <q-btn flat no-caps icon="fas fa-xmark" label="Salir de proyección" class="salir" v-close-popup />
        <h1>{{ sesion.titulo }}</h1>
        <p class="texto">{{ sesion.instrucciones }}</p>
        <q-btn v-if="esHttps(sesion.enlace_material)" v-bind="nuevaPestana(sesion.enlace_material)" no-caps unelevated size="lg" class="btnPrimary" icon="fas fa-file-lines" label="Abrir material" />
        <template v-if="sesion.actividad">
          <h2>Actividad</h2>
          <p class="texto">{{ sesion.actividad }}</p>
        </template>
      </q-card>
    </q-dialog>

    <!-- Nueva / editar borrador -->
    <q-dialog v-model="dialogo" persistent>
      <q-card class="formCard" style="width: 680px">
        <q-form @submit.prevent="guardar">
          <q-card-section>
            <div class="formTitle">{{ form.id ? 'Editar borrador' : 'Nueva sesión' }} · {{ form.curso }}</div>
            <div class="subtle">Se guarda como borrador. Los estudiantes la ven al publicarla, y desde entonces no se modifica.</div>
          </q-card-section>
          <q-card-section class="q-pt-none formGrid formAula">
            <q-btn-toggle
              v-model="form.modalidad" class="full" no-caps unelevated toggle-color="primary" color="grey-2" text-color="grey-9"
              :options="[{ label: 'Presencial', value: 'presencial', icon: 'fas fa-chalkboard-user' }, { label: 'Virtual', value: 'virtual', icon: 'fas fa-video' }]"
            />
            <q-input v-model="form.titulo" label="Título" outlined dense maxlength="150" class="full" :rules="[obligatorio]" />
            <q-select
              v-model="form.asignatura_id" :options="form.asignaturas" option-value="id" option-label="nombre" emit-value map-options clearable
              label="Asignatura (opcional)" outlined dense class="full"
            />
            <q-input v-model="form.fecha" type="date" stack-label label="Fecha de la clase" outlined dense :min="`${anio}-01-01`" :max="`${anio}-12-31`" :rules="[obligatorio]" />
            <q-input v-model="form.hora_inicio" type="time" stack-label :label="form.modalidad === 'virtual' ? 'Hora' : 'Hora (opcional)'" outlined dense :rules="[v => form.modalidad !== 'virtual' || obligatorio(v)]" />
            <q-input
              v-if="form.modalidad === 'virtual'" v-model="form.enlace_reunion" label="Enlace de la videoclase (Meet, Teams…)" placeholder="https://" outlined dense
              maxlength="2048" class="full" :rules="[obligatorio, https]"
            />
            <q-input v-model="form.instrucciones" type="textarea" autogrow label="Instrucciones para la clase" outlined maxlength="6000" class="full" :rules="[obligatorio]" />
            <q-input v-model="form.enlace_material" label="Enlace al material de apoyo (opcional)" placeholder="https://" outlined dense maxlength="2048" class="full" :rules="[v => !v || https(v)]" />
            <q-input v-model="form.actividad" type="textarea" autogrow label="Actividad con entrega escrita (opcional)" outlined maxlength="4000" class="full" />
          </q-card-section>
          <q-card-actions align="right">
            <q-btn flat no-caps label="Cancelar" v-close-popup />
            <q-btn type="submit" no-caps unelevated class="btnPrimary" label="Guardar borrador" :loading="guardando" />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { computed, getCurrentInstance, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { mensajeError } from '../../composables/useCrud'
import { fechaCl, iso } from '../../composables/fechas'

definePage({ meta: { title: 'Aula virtual', permiso: ['aula.ver', 'aula.crear', 'aula.editar', 'aula.entregar', 'clases.dictar'] } })
defineOptions({ name: 'AulaVirtualPage' })

const { proxy } = getCurrentInstance()
const route = useRoute()
const router = useRouter()

const actual = new Date().getFullYear()
const anios = [actual - 1, actual, actual + 1]
const anio = ref(Number(route.query.anio) || actual)

const fallo = err => proxy.$alert.error(mensajeError(err))
const fechaHora = s => (s ? new Date(s).toLocaleString('es-CL', { dateStyle: 'medium', timeStyle: 'short' }) : '')

// Reglas del formulario (el servidor vuelve a validar)
const esHttps = u => { try { return new URL(u).protocol === 'https:' } catch { return false } }
const obligatorio = v => !!String(v ?? '').trim() || 'Campo obligatorio'
const https = v => esHttps(v) || 'Debe ser un enlace que comience con https://'
const nuevaPestana = href => ({ href, target: '_blank', rel: 'noopener noreferrer' })

// ── Cursos ──
const cursos = ref([])
const cursoId = ref(null)
const cargandoCursos = ref(true)
const curso = computed(() => cursos.value.find(c => c.id === cursoId.value))
const opcionesCurso = computed(() => {
  const varios = new Set(cursos.value.map(c => c.colegio)).size > 1
  return cursos.value.map(c => ({ value: c.id, label: varios ? `${c.nombre} · ${c.colegio}` : c.nombre }))
})

async function cargarCursos (preferido = null, sesionId = null) {
  cargandoCursos.value = true
  try {
    cursos.value = (await proxy.$axios.get('aula/cursos', { params: { anio: anio.value } })).data.cursos
    cursoId.value = (cursos.value.find(c => c.id === preferido) || cursos.value[0])?.id ?? null
    await cambiarCurso(sesionId)
  } catch (err) {
    fallo(err)
  } finally {
    cargandoCursos.value = false
  }
}

async function cambiarCurso (sesionId = null) {
  turnoDetalle++
  cargandoDetalle.value = false
  sesion.value = null
  lista.value = []
  recordar()
  if (!cursoId.value) return
  await cargarLista(1)
  const id = sesionId || lista.value[0]?.id
  if (id && !sesion.value) await abrir(id)
}

function recordar () {
  router.replace({ query: { curso: cursoId.value || undefined, anio: anio.value === actual ? undefined : anio.value, sesion: sesion.value?.id } })
}

// ── Lista ── (los turnos descartan respuestas que llegan tarde tras cambiar de curso o sesión)
const lista = ref([])
const pagina = ref(1)
const haySiguiente = ref(false)
const cargandoLista = ref(false)
let turnoLista = 0

async function cargarLista (n = pagina.value) {
  const turno = ++turnoLista
  cargandoLista.value = true
  try {
    const { data } = await proxy.$axios.get(`aula/cursos/${cursoId.value}/sesiones`, { params: { page: n } })
    if (turno !== turnoLista) return
    lista.value = data.data
    pagina.value = n
    haySiguiente.value = !!data.next_page_url
  } catch (err) {
    if (turno === turnoLista) fallo(err)
  } finally {
    if (turno === turnoLista) cargandoLista.value = false
  }
}

// ── Detalle ──
const sesion = ref(null)
const puede = ref({})
const miEntrega = ref(null)
const entregas = ref([])
const sinEntrega = ref([])
const paginaEntregas = ref(1)
const hayMasEntregas = ref(false)
const cargandoDetalle = ref(false)
const guardando = ref(false)
const revisando = ref(null)
const respuesta = ref('')
const proyectando = ref(false)
let turnoDetalle = 0

async function abrir (id, n = 1) {
  const turno = ++turnoDetalle
  cargandoDetalle.value = true
  try {
    const { data } = await proxy.$axios.get(`aula/sesiones/${id}`, { params: { page: n } })
    if (turno !== turnoDetalle) return
    if (sesion.value?.id !== id) respuesta.value = ''
    sesion.value = data.sesion
    puede.value = data.puede
    miEntrega.value = data.mi_entrega
    entregas.value = (data.entregas?.data || []).map(e => ({ ...e, borrador: e.retroalimentacion || '' }))
    sinEntrega.value = data.sin_entrega
    paginaEntregas.value = n
    hayMasEntregas.value = !!data.entregas?.next_page_url
    recordar()
  } catch (err) {
    if (turno === turnoDetalle) fallo(err)
  } finally {
    if (turno === turnoDetalle) cargandoDetalle.value = false
  }
}

/** Ejecuta una acción que guarda; devuelve true si salió bien. */
async function accion (peticion, aviso) {
  guardando.value = true
  try {
    await peticion()
    proxy.$alert.success(aviso)
    return true
  } catch (err) {
    fallo(err)
    return false
  } finally {
    guardando.value = false
  }
}

function publicar () {
  const { id, titulo } = sesion.value
  proxy.$alert.confirm(`¿Publicar «${titulo}» para el curso? Después no se podrá modificar.`).onOk(async () => {
    if (await accion(() => proxy.$axios.put(`aula/sesiones/${id}/publicar`), 'Sesión publicada')) {
      abrir(id)
      cargarLista()
    }
  })
}

function eliminar () {
  const { id, titulo, publicada } = sesion.value
  proxy.$alert.confirm(`¿Eliminar «${titulo}»?${publicada ? ' También se eliminan sus entregas.' : ''}`).onOk(async () => {
    if (await accion(() => proxy.$axios.delete(`aula/sesiones/${id}`), 'Sesión eliminada')) cambiarCurso()
  })
}

function entregar () {
  const { id } = sesion.value
  const texto = respuesta.value.trim()
  proxy.$alert.confirm('¿Enviar tu respuesta? No podrás cambiarla después.').onOk(async () => {
    if (await accion(() => proxy.$axios.post(`aula/sesiones/${id}/entrega`, { respuesta: texto }), 'Actividad enviada')) {
      abrir(id)
      cargarLista()
    }
  })
}

// Actualiza solo esa entrega: no pierde lo escrito en las demás
async function retroalimentar (e) {
  const texto = e.borrador.trim()
  revisando.value = e.id
  try {
    await proxy.$axios.put(`aula/entregas/${e.id}`, { retroalimentacion: texto })
    e.retroalimentacion = texto
    e.revisada_en = new Date().toISOString()
    proxy.$alert.success('Retroalimentación guardada')
    cargarLista()
  } catch (err) {
    fallo(err)
  } finally {
    revisando.value = null
  }
}

// ── Formulario ──
const dialogo = ref(false)
const form = ref({})
const CAMPOS = ['titulo', 'asignatura_id', 'modalidad', 'fecha', 'hora_inicio', 'instrucciones', 'enlace_reunion', 'enlace_material', 'actividad']

function nueva () {
  form.value = {
    ...Object.fromEntries(CAMPOS.map(c => [c, null])),
    modalidad: 'presencial', fecha: anio.value === actual ? iso(new Date()) : '',
    curso_id: curso.value.id, curso: curso.value.nombre, asignaturas: curso.value.asignaturas,
  }
  dialogo.value = true
}

function editar () {
  form.value = { ...sesion.value, asignaturas: curso.value?.asignaturas || [] }
  dialogo.value = true
}

async function guardar () {
  const f = form.value
  const datos = Object.fromEntries(CAMPOS.map(c => [c, f[c] || null]))
  let id = f.id
  const ok = await accion(async () => {
    if (id) await proxy.$axios.put(`aula/sesiones/${id}`, datos)
    else id = (await proxy.$axios.post(`aula/cursos/${f.curso_id}/sesiones`, datos)).data.id
  }, 'Borrador guardado')
  if (!ok) return
  dialogo.value = false
  abrir(id)
  cargarLista(f.id ? pagina.value : 1)
}

onMounted(() => cargarCursos(Number(route.query.curso) || null, Number(route.query.sesion) || null))
</script>

<style scoped>
.aula { display: grid; grid-template-columns: minmax(260px, 1fr) minmax(0, 2.4fr); gap: 14px; align-items: start }
.card { position: relative; min-width: 0 }
.vacio { display: grid; place-items: center; gap: 10px; padding: 40px 16px; text-align: center; color: #6d8090 }

.sesion { display: flex; gap: 10px; width: 100%; text-align: left; font: inherit; color: inherit; background: #fff; border: 1px solid #d9e3ec; border-radius: 14px; padding: 11px 12px; margin-bottom: 8px; cursor: pointer }
.sesion:hover { border-color: var(--role) }
.sesion.activa { border-color: var(--role); background: var(--roleSoft) }
.sesion:focus-visible { outline: 3px solid var(--role); outline-offset: 2px }
.sesion .ico { color: var(--role); margin-top: 3px }
.sesion .txt { min-width: 0; overflow-wrap: anywhere }
.sesion b { display: block; font-size: 13px; line-height: 1.35 }
.sesion small { color: #6d8090; font-size: 11px }
.chips { display: flex; flex-wrap: wrap; gap: 5px; margin-top: 5px }
.paginas { display: flex; justify-content: space-between; margin-top: 8px }

.detalleHead { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap }
.detalleHead > div { min-width: 0 }
section h2 { font-size: 21px; font-weight: 800; line-height: 1.25; margin: 0 0 3px; overflow-wrap: anywhere }
section h3 { font-size: 14px; font-weight: 800; line-height: 1.3; margin: 20px 0 6px }
.enlaces { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 16px }
.texto { white-space: pre-wrap; overflow-wrap: anywhere; line-height: 1.6; margin: 0 }
.actividad { background: var(--roleSoft); border-radius: 14px; padding: 12px 14px }
.entrega { border: 1px solid #d9e3ec; border-radius: 14px; padding: 12px 14px; margin-bottom: 10px }
.entrega .texto { margin: 8px 0 12px }
.comentario { background: #eaf8f1; border-radius: 12px; padding: 10px 12px }
.comentario .texto { margin: 4px 0 0 }
.faltan { columns: 2; font-size: 12px; margin: 6px 0; padding-left: 22px }
.formAula > * { min-width: 0 }

.proyeccion { padding: clamp(20px, 5vw, 70px); color: #0b2440 }
.proyeccion h1 { font-size: clamp(30px, 5vw, 60px); font-weight: 800; line-height: 1.15; margin: 10px 0 24px }
.proyeccion h2 { font-size: clamp(24px, 3.4vw, 40px); font-weight: 800; line-height: 1.2; margin: 36px 0 12px }
.proyeccion .texto { font-size: clamp(20px, 2.6vw, 34px); line-height: 1.5; margin-bottom: 20px }
.salir { position: absolute; top: 12px; right: 12px }

@media (max-width: 800px) {
  .aula { grid-template-columns: minmax(0, 1fr) }
  .faltan { columns: 1 }
}
</style>
