<template>
  <q-page class="page">
    <div class="pageHead">
      <div>
        <q-btn flat dense no-caps icon="fas fa-arrow-left" label="Todos los libros" class="volver" to="/libros" />
        <h1>Libro de Clases · {{ curso?.nombre || '…' }} <span v-if="curso" class="anio">{{ curso.anio }}</span></h1>
        <p v-if="curso?.colegio" class="colegio"><q-icon name="fas fa-school" /> {{ curso.colegio.nombre }} · RBD {{ curso.colegio.rbd }}<template v-if="curso.colegio.comuna"> · {{ curso.colegio.comuna }}</template></p>
        <p>Hojea el libro como uno físico: portada, identificación del curso y nómina con sus apoderados. Haz clic en un estudiante para ver su ficha.</p>
      </div>
      <div class="row q-gutter-sm">
        <q-btn
          v-if="actual?.pestana === 'ANOTAC.' && (proxy.$auth.hasPermission('anotaciones.crear') || proxy.$auth.hasPermission('clases.dictar'))"
          no-caps unelevated class="btnPrimary" icon="fas fa-plus" label="Nueva anotación" :to="`/anotaciones?curso=${route.params.id}&nueva=1`"
        />
        <q-btn
          v-if="proxy.$auth.hasPermission(['aula.ver', 'aula.crear', 'aula.editar', 'clases.dictar'])" no-caps outline color="primary"
          icon="fas fa-laptop-file" label="Aula virtual" :to="{ path: '/aula', query: { curso: route.params.id, anio: curso?.anio } }"
        />
        <q-btn no-caps outline color="primary" icon="fas fa-rotate" label="Actualizar libro" :loading="actualizando" :disable="!curso" @click="cargar(true)">
          <q-tooltip>Vuelve a compilar el libro con lo último registrado (asistencia, leccionario, notas…)</q-tooltip>
        </q-btn>
        <q-btn-dropdown no-caps outline color="negative" icon="fas fa-file-pdf" label="Exportar PDF" :loading="exportando" :disable="!curso">
          <q-list dense class="menuExportar">
            <q-item clickable v-close-popup @click="exportarPdf()">
              <q-item-section avatar><q-icon name="fas fa-book" color="negative" /></q-item-section>
              <q-item-section>
                <q-item-label>Libro de clases completo</q-item-label>
                <q-item-label caption>Todas las pestañas en un PDF, con firmas y folio de respaldo</q-item-label>
              </q-item-section>
            </q-item>
            <q-separator />
            <q-item-label header>Reportes por pestaña</q-item-label>
            <q-item v-for="r in reportes" :key="r.clave" clickable v-close-popup @click="exportarPdf(r)">
              <q-item-section avatar><q-icon :name="r.icono" color="primary" size="15px" /></q-item-section>
              <q-item-section>{{ r.titulo }}</q-item-section>
            </q-item>
            <q-separator />
            <q-item clickable v-close-popup @click="abrirCertificados">
              <q-item-section avatar><q-icon name="fas fa-stamp" color="primary" /></q-item-section>
              <q-item-section>
                <q-item-label>Certificados por estudiante…</q-item-label>
                <q-item-label caption>Alumno regular, asistencia o calificaciones</q-item-label>
              </q-item-section>
            </q-item>
          </q-list>
        </q-btn-dropdown>
        <q-btn no-caps flat icon="fas fa-chevron-left" label="Anterior" :disable="hoja === 0" @click="pasar(-1)" />
        <q-btn no-caps unelevated class="btnPrimary" icon-right="fas fa-chevron-right" label="Siguiente" :disable="hoja === hojas.length - 1" @click="pasar(1)" />
      </div>
    </div>

    <div class="bookDesk">
      <q-spinner v-if="loading" color="white" size="40px" />

      <div v-else-if="curso" class="bookShell">
        <div class="bookBack" />
        <div class="spine" />

        <!-- Portada -->
        <div v-if="actual.tipo === 'portada'" class="cover">
          <div class="insideCover">
            <div class="indice">
              <div class="bookTitle">Índice</div>
              <button v-for="e in indice" :key="e.hoja" class="indiceLinea" @click="hoja = e.hoja">
                <span>{{ e.titulo }}</span><b>{{ 2 * e.hoja - 1 }}</b>
              </button>
            </div>
          </div>
          <div class="frontCover">
            <div class="eyebrow">LIBER</div>
            <h2>LIBRO DE<br>CLASES</h2>
            <div class="v">{{ curso.nombre }} · {{ curso.anio }}</div>
            <div class="coverCard">
              <div v-if="curso.colegio" class="coverLine">Establecimiento · {{ curso.colegio.nombre }} · RBD {{ curso.colegio.rbd }}</div>
              <div class="coverLine">Curso · {{ curso.nombre }} · Año {{ curso.anio }}</div>
              <div class="coverLine">Profesor(a) jefe · {{ curso.profesor_jefe?.name || 'Sin asignar' }}</div>
              <div class="coverLine">Matrícula · {{ activas.length }} estudiantes</div>
            </div>
            <div class="coverBadge"><q-icon name="fas fa-book-open" size="22px" /><br>LIBRO VIVO<br>Y TRAZABLE</div>
          </div>
        </div>

        <!-- Identificación del curso + asignaturas -->
        <div v-else-if="actual.tipo === 'datos'" class="spread">
          <section class="paper left">
            <div class="watermark">LIBER</div>
            <div class="bookTitle">Identificación del curso</div>
            <div class="paperInfo">
              <template v-if="curso.colegio">
                <div class="line"><b>Establecimiento</b><span>{{ curso.colegio.nombre }}</span></div>
                <div class="line"><b>RBD</b><span>{{ curso.colegio.rbd }}</span></div>
                <div v-if="curso.colegio.comuna" class="line"><b>Comuna</b><span>{{ curso.colegio.comuna }}{{ curso.colegio.region ? ` · ${curso.colegio.region}` : '' }}</span></div>
              </template>
              <div class="line"><b>Curso</b><span>{{ curso.nombre }}</span></div>
              <div class="line"><b>Nivel</b><span>{{ curso.nivel }}</span></div>
              <div class="line"><b>Año escolar</b><span>{{ curso.anio }}</span></div>
              <div class="line"><b>Profesor(a) jefe</b><span>{{ curso.profesor_jefe?.name || 'Sin asignar' }}</span></div>
              <div class="line"><b>Correo jefatura</b><span>{{ curso.profesor_jefe?.email || '—' }}</span></div>
            </div>
            <div class="paperBar">Resumen de matrícula</div>
            <div class="paperInfo">
              <div class="line"><b>Matrícula vigente</b><span>{{ activas.length }} estudiantes</span></div>
              <div class="line"><b>Mujeres / hombres</b><span>{{ porSexo('F') }} / {{ porSexo('M') }}</span></div>
              <div class="line"><b>PIE</b><span>{{ activas.filter(m => m.estudiante.pie).length }} estudiantes</span></div>
              <div class="line"><b>Retirados / trasladados</b><span>{{ curso.matriculas.length - activas.length }}</span></div>
            </div>
            <div class="pageNo">1</div>
          </section>
          <section class="paper right">
            <div class="watermark">LIBER</div>
            <div class="bookTitle">Asignaturas y docentes</div>
            <table class="paperTable">
              <thead><tr><th>Asignatura</th><th>Docente</th><th>Hrs.</th></tr></thead>
              <tbody>
                <tr v-for="a in curso.asignaciones" :key="a.id">
                  <td><span class="punto" :style="{ background: a.asignatura.color || '#1f6fb2' }" />{{ a.asignatura.nombre }}</td>
                  <td>{{ a.docente?.name || '—' }}</td>
                  <td class="centro">{{ a.horas_semanales || '—' }}</td>
                </tr>
                <tr v-if="!curso.asignaciones.length"><td colspan="3" class="centro">Sin asignación docente registrada</td></tr>
              </tbody>
            </table>
            <div class="pageNo">2</div>
          </section>
        </div>

        <!-- Secciones del libro (asistencia, leccionario, notas, PIE, …): las arma el backend (App\Support\LibroCurso) -->
        <div v-else-if="actual.tipo === 'seccion'" class="spread">
          <section v-for="(p, lado) in [actual.izq, actual.der]" :key="lado" class="paper" :class="lado ? 'right' : 'left'">
            <div class="watermark">LIBER</div>
            <template v-if="p">
              <div class="bookTitle chico">{{ p.titulo }}</div>
              <div v-if="p.resumen?.length" class="resumenSeccion" :class="{ leyenda: p.leyenda }">
                <div v-for="r in p.resumen" :key="r[0]"><b>{{ r[0] }}</b><span>{{ r[1] }}</span></div>
              </div>
              <div v-if="p.nota" class="notaSeccion">{{ p.nota }}</div>
              <div class="paperBar">{{ p.subtitulo }}</div>
              <table class="paperTable seccion">
                <thead><tr><th v-for="c in p.columnas" :key="c[0]" :class="{ izq: c[1] === 'l' }">{{ c[0] }}</th></tr></thead>
                <tbody>
                  <tr v-for="(f, i) in p.filas" :key="i">
                    <td v-for="(celda, j) in f" :key="j" :class="[p.columnas[j]?.[1] === 'l' ? 'izq' : 'centro', celda?.c ? `cel-${celda.c}` : '']">{{ celda?.t ?? celda }}</td>
                  </tr>
                  <tr v-if="!p.filas.length"><td :colspan="p.columnas.length" class="centro sinRegistros">{{ p.vacio || 'Sin registros' }}</td></tr>
                </tbody>
              </table>
            </template>
            <div v-else class="hojaEnBlanco">Hoja en blanco</div>
            <div class="pageNo">{{ 2 * hoja - 1 + lado }}</div>
          </section>
        </div>

        <!-- Asistencia como el libro físico: nómina para registro diario + asistencia mensual (días 1–31) -->
        <div v-else-if="actual.tipo === 'asistencia'" class="spread">
          <section class="paper left">
            <div class="watermark">LIBER</div>
            <div class="bookTitle chico">Nómina para registro de asistencia diaria</div>
            <div class="asisSub">Curso <b>{{ curso.nombre }}</b> · {{ actual.mes.nombre }} {{ curso.anio }}</div>
            <table class="paperTable asis">
              <thead>
                <tr><th>N°</th><th>N° matr.</th><th>Ingr.</th><th>Retiro</th><th class="izq">Apellidos</th><th class="izq">Nombres</th><th>Sexo</th><th>R.U.N.</th><th>F. nac.</th></tr>
              </thead>
              <tbody>
                <tr v-for="e in actual.nomina" :key="e.n" :class="{ inactivo: !e.activa }">
                  <td class="centro">{{ e.n }}</td>
                  <td class="centro">{{ e.matricula }}</td>
                  <td class="centro">{{ e.ingreso }}</td>
                  <td class="centro">{{ e.retiro }}</td>
                  <td class="corto" :title="e.apellidos">{{ e.apellidos }}</td>
                  <td class="corto" :title="e.nombres">{{ e.nombres }}</td>
                  <td class="centro">{{ e.sexo }}</td>
                  <td class="centro nowrap">{{ e.run }}</td>
                  <td class="centro nowrap">{{ e.nacimiento }}</td>
                </tr>
                <tr v-if="!actual.nomina.length"><td colspan="9" class="centro sinRegistros">El curso no tiene estudiantes matriculados</td></tr>
              </tbody>
            </table>
            <div class="pageNo">{{ 2 * hoja - 1 }}</div>
          </section>
          <section class="paper right">
            <div class="watermark">LIBER</div>
            <div class="bookTitle chico">Asistencia mensual</div>
            <div class="asisSub">
              (Control de subvenciones) · Mes <b>{{ actual.mes.nombre }}</b> de <b>{{ curso.anio }}</b> ·
              <span class="m-p">•</span> presente <span class="m-a">•</span> atraso <span class="m-x">X</span> ausente
            </div>
            <table class="paperTable asis grilla">
              <thead>
                <tr>
                  <th rowspan="2">N°</th>
                  <th v-for="d in 31" :key="d" rowspan="2" class="dia" :class="tipoDia(actual.mes.dias[d - 1])">
                    {{ actual.mes.dias[d - 1]?.d }}<br>{{ actual.mes.dias[d - 1]?.letra }}
                  </th>
                  <th colspan="3">Total</th>
                </tr>
                <tr><th>As.</th><th>In.</th><th>Días</th></tr>
              </thead>
              <tbody>
                <tr v-for="f in actual.filas" :key="f.n">
                  <td class="centro">{{ f.n }}</td>
                  <td v-for="d in 31" :key="d" :class="f.marcas[d - 1] ? `m-${f.marcas[d - 1]}` : tipoDia(actual.mes.dias[d - 1])">{{ MARCA[f.marcas[d - 1]] }}</td>
                  <td class="tot">{{ f.dias ? f.asist : '' }}</td>
                  <td class="tot">{{ f.dias ? (f.inasist || '–') : '' }}</td>
                  <td class="tot">{{ f.dias || '' }}</td>
                </tr>
                <template v-if="actual.ultimo">
                  <tr v-for="(rotulo, k) in TOTALES_DIA" :key="k" class="totalDia">
                    <td class="rotulo">{{ rotulo }}</td>
                    <td v-for="d in 31" :key="d" :class="tipoDia(actual.mes.dias[d - 1])">{{ actual.mes.totales[k][d - 1] ?? '' }}</td>
                    <td colspan="3" class="tot">{{ actual.mes.totales[`suma_${k}`] }}</td>
                  </tr>
                </template>
              </tbody>
            </table>
            <div v-if="!actual.mes.lectivos" class="notaSeccion q-mt-sm">Sin días lectivos con registro en este mes.</div>
            <div class="pageNo">{{ 2 * hoja }}</div>
          </section>
        </div>

        <!-- Cierre: firmas y código de verificación del respaldo -->
        <div v-else-if="actual.tipo === 'firmas'" class="spread">
          <section class="paper left">
            <div class="watermark">LIBER</div>
            <div class="bookTitle">Cierre y firmas</div>
            <p class="cierreTexto">
              Este libro reúne la identificación del curso, la nómina, el registro de asistencia, el leccionario, las
              calificaciones, el PIE, la formación socioemocional y las entrevistas con apoderados del año {{ curso.anio }}.
              El PDF exportado es el respaldo oficial que se firma.
            </p>
            <div class="firmas">
              <div v-for="f in curso.firmas.firmantes" :key="f.cargo" class="firma">
                <div class="lineaFirma" />
                <b>{{ f.nombre || '______________________' }}</b>
                <small>{{ f.cargo }}</small>
              </div>
            </div>
            <div class="pageNo">{{ 2 * hoja - 1 }}</div>
          </section>
          <section class="paper right">
            <div class="watermark">LIBER</div>
            <div class="bookTitle">Verificación del respaldo</div>
            <div class="paperBar">Huella del contenido actual (SHA-256)</div>
            <div class="hash">{{ curso.firmas.hash }}</div>
            <p class="cierreTexto">
              Cada PDF exportado imprime esta huella y queda registrado con su folio. Si el libro cambia (nuevas notas,
              asistencia o registros), la huella cambia: un PDF firmado corresponde exactamente al contenido de ese momento.
            </p>
            <div class="paperBar">Respaldos generados</div>
            <table class="paperTable seccion">
              <thead><tr><th>Folio</th><th>Fecha</th><th class="izq">Generado por</th><th>Huella</th></tr></thead>
              <tbody>
                <tr v-for="r in curso.respaldos" :key="r.folio">
                  <td class="centro nowrap">{{ r.folio }}</td>
                  <td class="centro nowrap">{{ fechaCl(r.fecha.slice(0, 10)) }} {{ r.fecha.slice(11) }}</td>
                  <td class="izq">{{ r.usuario }}</td>
                  <td class="centro mono" :class="r.hash === curso.firmas.hash ? 'cel-verde' : 'cel-gris'">{{ r.hash.slice(0, 12) }}… {{ r.hash === curso.firmas.hash ? '(vigente)' : '(anterior)' }}</td>
                </tr>
                <tr v-if="!curso.respaldos.length"><td colspan="4" class="centro sinRegistros">Aún no se ha exportado ningún PDF</td></tr>
              </tbody>
            </table>
            <div class="pageNo">{{ 2 * hoja }}</div>
          </section>
        </div>

        <!-- Nómina: izquierda estudiantes, derecha apoderados (misma fila en ambas hojas) -->
        <div v-else class="spread">
          <section class="paper left">
            <div class="watermark">LIBER</div>
            <div class="bookTitle">Nómina del curso</div>
            <table class="paperTable filas">
              <thead><tr><th>N°</th><th>Estudiante</th><th>RUN</th><th>F. nac.</th></tr></thead>
              <tbody>
                <tr v-for="m in actual.filas" :key="m.id" :class="{ inactivo: m.estado !== 'activa' }" @click="ficha = m">
                  <td class="centro">{{ m.numero_lista }}</td>
                  <td>{{ m.estudiante.nombre_completo }} <span v-if="m.estudiante.pie" class="pie">PIE</span></td>
                  <td class="nowrap">{{ formatoRun(m.estudiante.run) }}</td>
                  <td class="nowrap">{{ fechaCl(m.estudiante.fecha_nacimiento) || '—' }}</td>
                </tr>
              </tbody>
            </table>
            <div class="pageNo">{{ 2 * hoja - 1 }}</div>
          </section>
          <section class="paper right">
            <div class="watermark">LIBER</div>
            <div class="bookTitle">Apoderados y contacto</div>
            <table class="paperTable filas">
              <thead><tr><th>N°</th><th>Apoderado(a)</th><th>Teléfono</th><th>Estado</th></tr></thead>
              <tbody>
                <tr v-for="m in actual.filas" :key="m.id" :class="{ inactivo: m.estado !== 'activa' }" @click="ficha = m">
                  <td class="centro">{{ m.numero_lista }}</td>
                  <td>{{ m.estudiante.apoderado_nombre || '—' }}</td>
                  <td class="nowrap">{{ m.estudiante.apoderado_telefono || '—' }}</td>
                  <td>{{ estadoTxt[m.estado] }}{{ m.fecha_retiro ? ` ${fechaCl(m.fecha_retiro)}` : '' }}</td>
                </tr>
              </tbody>
            </table>
            <div class="pageNo">{{ 2 * hoja }}</div>
          </section>
        </div>

        <div class="bookTabs">
          <button
            v-for="t in pestanas" :key="t.label" class="bookTab" :class="{ active: actual.pestana === t.label }"
            @click="hoja = t.hoja"
          >
            {{ t.label }}
          </button>
        </div>

        <div class="bookControls">
          <button class="turn" :disabled="hoja === 0" aria-label="Hoja anterior" @click="pasar(-1)"><q-icon name="fas fa-chevron-left" size="14px" /></button>
          <div class="bookIndicator">{{ actual.titulo }}</div>
          <button class="turn" :disabled="hoja === hojas.length - 1" aria-label="Hoja siguiente" @click="pasar(1)"><q-icon name="fas fa-chevron-right" size="14px" /></button>
        </div>
      </div>
    </div>

    <!-- Certificados por estudiante (un PDF con una hoja por estudiante) -->
    <q-dialog v-model="certificados.abierto">
      <q-card class="formCard">
        <q-card-section class="row items-center">
          <div class="formTitle col">Certificados · {{ curso?.nombre }} {{ curso?.anio }}</div>
          <q-btn flat round dense icon="fas fa-xmark" v-close-popup />
        </q-card-section>
        <q-card-section class="q-pt-none q-gutter-md">
          <q-option-group v-model="certificados.tipo" :options="TIPOS_CERTIFICADO" type="radio" />
          <q-select
            v-model="certificados.estudiantes" :options="opcionesEstudiantes" emit-value map-options multiple use-chips
            outlined dense label="Estudiantes" hint="Vacío = todos los estudiantes con matrícula activa"
          />
          <div class="text-caption text-grey-7">Se genera un solo PDF con un certificado por estudiante, con la firma de Dirección.</div>
        </q-card-section>
        <q-card-actions align="right">
          <q-btn flat no-caps label="Cancelar" v-close-popup />
          <q-btn unelevated no-caps class="btnPrimary" icon="fas fa-file-pdf" label="Generar PDF" :loading="exportando" @click="generarCertificados" />
        </q-card-actions>
      </q-card>
    </q-dialog>

    <!-- Ficha del estudiante -->
    <q-dialog :model-value="!!ficha" @update:model-value="v => { if (!v) ficha = null }">
      <q-card v-if="ficha" class="formCard">
        <q-card-section class="fichaHead">
          <div class="avatar">{{ iniciales(ficha.estudiante) }}</div>
          <div class="col">
            <div class="formTitle">{{ ficha.estudiante.nombres }} {{ ficha.estudiante.apellido_paterno }} {{ ficha.estudiante.apellido_materno }}</div>
            <div class="subtle">N° {{ ficha.numero_lista }} · {{ curso.nombre }} {{ curso.anio }} · RUN {{ formatoRun(ficha.estudiante.run) }}</div>
          </div>
          <q-btn flat round dense icon="fas fa-xmark" v-close-popup />
        </q-card-section>
        <q-card-section class="q-pt-none">
          <div class="chips">
            <span class="badge" :class="ficha.estado === 'activa' ? 'ok' : 'red'">Matrícula {{ estadoTxt[ficha.estado].toLowerCase() }}</span>
            <span v-if="ficha.estudiante.pie" class="badge violeta">PIE</span>
          </div>
          <div class="fichaBloque">Estudiante</div>
          <div class="datos">
            <div><b>Fecha de nacimiento</b><span>{{ fechaCl(ficha.estudiante.fecha_nacimiento) || '—' }}{{ edad(ficha.estudiante.fecha_nacimiento) }}</span></div>
            <div><b>Sexo</b><span>{{ sexoTxt[ficha.estudiante.sexo] || '—' }}</span></div>
            <div class="full"><b>Dirección</b><span>{{ ficha.estudiante.direccion || '—' }}</span></div>
            <div><b>Fecha de matrícula</b><span>{{ fechaCl(ficha.fecha_matricula) || '—' }}</span></div>
            <div v-if="ficha.estado !== 'activa'"><b>Retiro</b><span>{{ fechaCl(ficha.fecha_retiro) }}{{ ficha.motivo_retiro ? ` · ${ficha.motivo_retiro}` : '' }}</span></div>
          </div>
          <div class="fichaBloque">Apoderado(a)</div>
          <div class="datos">
            <div class="full"><b>Nombre</b><span>{{ ficha.estudiante.apoderado_nombre || '—' }}</span></div>
            <div><b>RUN</b><span>{{ formatoRun(ficha.estudiante.apoderado_run) }}</span></div>
            <div><b>Teléfono</b><span>{{ ficha.estudiante.apoderado_telefono || '—' }}</span></div>
            <div class="full"><b>Correo</b><span>{{ ficha.estudiante.apoderado_email || '—' }}</span></div>
          </div>
          <template v-if="ficha.estudiante.observaciones">
            <div class="fichaBloque">Observaciones</div>
            <p class="obs">{{ ficha.estudiante.observaciones }}</p>
          </template>
        </q-card-section>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount, getCurrentInstance } from 'vue'
import { useRoute } from 'vue-router'
import { mensajeError } from '../../../composables/useCrud'
import { formatoRun } from '../../../composables/formato'
import { fechaCl } from '../../../composables/fechas'

definePage({ meta: { title: 'Libro de clases', permiso: ['libros.ver', 'clases.dictar'] } })

const { proxy } = getCurrentInstance()
const route = useRoute()

const POR_HOJA = 15
const estadoTxt = { activa: 'Activa', retirada: 'Retirada', trasladada: 'Trasladada' }
const sexoTxt = { F: 'Femenino', M: 'Masculino', X: 'Otro / no informa' }

const curso = ref(null)
const loading = ref(false)
const hoja = ref(0)
const ficha = ref(null)

const activas = computed(() => (curso.value?.matriculas || []).filter(m => m.estado === 'activa'))

// Filas por hoja en las secciones: la primera hoja lleva además el resumen y la nota
const FILAS_HOJA = 17
const FILAS_PRIMERA = 11

// Hoja de asistencia mensual: estudiantes por doble página, marcas y totales diarios
const FILAS_ASISTENCIA = 18
const MARCA = { p: '•', a: '•', x: 'X' }
const TOTALES_DIA = { asist: 'Asist.', inasist: 'Inas.', matric: 'Matr.' }
const tipoDia = d => (!d ? 'finde' : d.tipo === 'lectivo' ? '' : d.tipo)

/** Corta las filas en hojas: la primera con menos filas (lleva resumen). La sección puede fijar [primera, resto] (filas altas). */
function cortar (filas, [primera, porHoja] = [FILAS_PRIMERA, FILAS_HOJA]) {
  const trozos = [filas.slice(0, primera)]
  for (let i = primera; i < filas.length; i += porHoja) trozos.push(filas.slice(i, i + porHoja))
  return trozos
}

/**
 * Dobles páginas de una sección del backend.
 * "pares": tabla 0 a la izquierda y tabla 1 a la derecha con las mismas filas (como la nómina).
 * "continuo": una sola tabla que sigue de hoja en hoja (izquierda, derecha, siguiente…).
 */
function hojasDeSeccion (s) {
  const pestana = s.pestana
  // Asistencia como el libro físico: una doble página por mes (y por cada FILAS_ASISTENCIA estudiantes)
  if (s.modo === 'asistencia') {
    const res = []
    for (const mes of s.meses) {
      const tramos = Math.max(1, Math.ceil(s.nomina.length / FILAS_ASISTENCIA))
      for (let t = 0; t < tramos; t++) {
        const desde = t * FILAS_ASISTENCIA
        res.push({ tipo: 'asistencia', pestana, mes, ultimo: t === tramos - 1,
          titulo: `Asistencia · ${mes.nombre}` + (tramos > 1 ? ` · ${t + 1}/${tramos}` : ''),
          nomina: s.nomina.slice(desde, desde + FILAS_ASISTENCIA), filas: mes.filas.slice(desde, desde + FILAS_ASISTENCIA) })
      }
    }
    if (res.length) res[0].indice = true
    return res
  }
  const base = (t, filas, i) => ({
    titulo: s.titulo,
    subtitulo: t.titulo,
    columnas: t.columnas,
    filas,
    resumen: i === 0 ? s.resumen : null,
    leyenda: s.clave.startsWith('notas-'),
    nota: i === 0 ? s.nota : null,
    vacio: s.nota && !t.filas.length ? 'Sin registros visibles para su perfil o aún sin datos' : null,
  })
  const res = []
  if (s.modo === 'pares') {
    const [a, b] = s.tablas
    cortar(a.filas).forEach((filas, i, todos) => {
      const derecha = b.filas.slice(i === 0 ? 0 : FILAS_PRIMERA + (i - 1) * FILAS_HOJA).slice(0, filas.length || FILAS_PRIMERA)
      res.push({ tipo: 'seccion', pestana, titulo: s.titulo + (todos.length > 1 ? ` · ${i + 1}/${todos.length}` : ''),
        izq: base(a, filas, i), der: { ...base(b, derecha, i), resumen: null, nota: null } })
    })
  } else {
    const t = s.tablas[0]
    const paginas = cortar(t.filas, s.filas_hoja).map((filas, i) => base(t, filas, i))
    for (let i = 0; i < paginas.length; i += 2) {
      res.push({ tipo: 'seccion', pestana, titulo: s.titulo + (paginas.length > 2 ? ` · ${i / 2 + 1}/${Math.ceil(paginas.length / 2)}` : ''),
        izq: paginas[i], der: paginas[i + 1] ? { ...paginas[i + 1], titulo: s.titulo } : null })
    }
  }
  if (res.length) res[0].indice = true
  return res
}

// Portada, identificación, nómina, todas las secciones del libro y el cierre con firmas
const hojas = computed(() => {
  const nomina = curso.value?.matriculas || []
  const res = [{ tipo: 'portada', titulo: 'Portada' }, { tipo: 'datos', titulo: 'Identificación del curso', pestana: 'DATOS', indice: true }]
  for (let i = 0; i < Math.max(nomina.length, 1); i += POR_HOJA) {
    const filas = nomina.slice(i, i + POR_HOJA)
    const rango = filas.length ? `N° ${filas[0].numero_lista}–${filas[filas.length - 1].numero_lista}` : 'sin estudiantes'
    res.push({ tipo: 'nomina', titulo: `Nómina · ${rango}`, filas, pestana: 'NÓMINA', indice: i === 0 })
  }
  // Las secciones sin pestaña propia (notas por asignatura, bienestar) quedan bajo la anterior
  let ultima = null
  for (const s of curso.value?.secciones || []) {
    ultima = s.pestana || ultima
    res.push(...hojasDeSeccion({ ...s, pestana: ultima }))
  }
  if (curso.value?.firmas) res.push({ tipo: 'firmas', titulo: 'Cierre, firmas y verificación', pestana: 'FIRMAS', indice: true })
  return res
})
const actual = computed(() => hojas.value[hoja.value] || hojas.value[0])

// Índice de la portada: el comienzo de cada sección
const indice = computed(() => hojas.value
  .map((h, i) => ({ hoja: i, titulo: h.titulo.replace(/ · \d+\/\d+$/, '').replace(/^Nómina · .*/, 'Nómina del curso'), indice: h.indice }))
  .filter(h => h.indice))

// Pestañas laterales: primera hoja de cada pestaña
const pestanas = computed(() => {
  const vistas = []
  hojas.value.forEach((h, i) => { if (h.pestana && !vistas.some(v => v.label === h.pestana)) vistas.push({ label: h.pestana, hoja: i }) })
  return vistas
})

// Reportes por pestaña del menú "Exportar PDF": nómina + cada pestaña que trae el libro (con sus secciones sin pestaña)
const ICONOS_REPORTE = { asistencia: 'fas fa-calendar-check', leccionario: 'fas fa-chalkboard', planificaciones: 'fas fa-list-check',
  notas: 'fas fa-star-half-stroke', pie: 'fas fa-puzzle-piece', socioemocional: 'fas fa-heart', entrevistas: 'fas fa-comments', anotaciones: 'fas fa-pen-to-square', inspectoria: 'fas fa-shield-halved' }
const reportes = computed(() => [
  { clave: 'nomina', titulo: 'Identificación y nómina del curso', icono: 'fas fa-users' },
  ...(curso.value?.secciones || []).filter(s => s.pestana)
    .map(s => ({ clave: s.clave, titulo: s.titulo, icono: ICONOS_REPORTE[s.clave] || 'fas fa-file-lines' })),
])

// Certificados por estudiante
const TIPOS_CERTIFICADO = [
  { value: 'alumno_regular', label: 'Certificado de alumno regular' },
  { value: 'asistencia', label: 'Certificado de asistencia' },
  { value: 'notas', label: 'Certificado de calificaciones (parciales del año)' },
  { value: 'inspectoria', label: 'Certificado de ingresos y salidas' },
]
const certificados = ref({ abierto: false, tipo: 'alumno_regular', estudiantes: [] })
const opcionesEstudiantes = computed(() => (curso.value?.matriculas || []).map(m => ({
  value: m.estudiante_id,
  label: `${m.numero_lista}. ${m.estudiante.apellido_paterno} ${m.estudiante.apellido_materno || ''}, ${m.estudiante.nombres}${m.estado !== 'activa' ? ` (${estadoTxt[m.estado].toLowerCase()})` : ''}`,
})))
function abrirCertificados () {
  certificados.value = { abierto: true, tipo: certificados.value.tipo, estudiantes: [] }
}
function generarCertificados () {
  const { tipo, estudiantes } = certificados.value
  descargar(`libros/${route.params.id}/certificados`, { tipo, estudiantes }, `certificados-${tipo}`)
    .then(ok => { if (ok) certificados.value.abierto = false })
}

// El PDF lo arma Laravel (DomPDF); se pide como blob porque la ruta exige el token
const exportando = ref(false)
function exportarPdf (reporte = null) {
  return reporte
    ? descargar(`libros/${route.params.id}/pdf`, { seccion: reporte.clave }, reporte.titulo)
    : descargar(`libros/${route.params.id}/pdf`, {}, 'libro')
}

function descargar (ruta, params, nombre) {
  exportando.value = true
  return proxy.$axios.get(ruta, { params, responseType: 'blob' })
    .then(res => {
      const url = URL.createObjectURL(res.data)
      const a = document.createElement('a')
      a.href = url
      a.download = `${nombre}-${curso.value.nombre}-${curso.value.anio}.pdf`.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9.]+/g, '-')
      a.click()
      setTimeout(() => URL.revokeObjectURL(url), 1000)
      return true
    })
    .catch(async err => {
      // Con responseType blob el error también llega como blob: se lee para mostrar el mensaje real
      const data = err.response?.data
      if (data instanceof Blob) {
        try { err.response.data = JSON.parse(await data.text()) } catch { err.response.data = null }
      }
      const status = err.response?.status
      proxy.$alert.error(err.response?.data?.message
        ? mensajeError(err)
        : status === 504 || status === 502
          ? 'El servidor tardó demasiado en generar el PDF. Intenta nuevamente o avisa al administrador.'
          : status
            ? `No se pudo generar el PDF (error ${status} del servidor)`
            : mensajeError(err))
      return false
    })
    .finally(() => { exportando.value = false })
}

function pasar (d) {
  hoja.value = Math.min(hojas.value.length - 1, Math.max(0, hoja.value + d))
}

function porSexo (s) {
  return activas.value.filter(m => m.estudiante.sexo === s).length
}

function iniciales (e) {
  return `${e.nombres?.[0] || ''}${e.apellido_paterno?.[0] || ''}`.toUpperCase()
}

function edad (fecha) {
  if (!fecha) return ''
  const [a, m, d] = fecha.split('-').map(Number)
  const hoy = new Date()
  const anios = hoy.getFullYear() - a - ((hoy.getMonth() + 1 < m || (hoy.getMonth() + 1 === m && hoy.getDate() < d)) ? 1 : 0)
  return ` (${anios} años)`
}

// Flechas del teclado para hojear (salvo con la ficha abierta)
function teclas (e) {
  if (ficha.value || ['INPUT', 'TEXTAREA'].includes(e.target.tagName)) return
  if (e.key === 'ArrowRight') pasar(1)
  if (e.key === 'ArrowLeft') pasar(-1)
}

// Actualizar: recompila el libro sin cerrar la hoja abierta (si sigue existiendo)
const actualizando = ref(false)
function cargar (refrescar = false) {
  const estado = refrescar ? actualizando : loading
  estado.value = true
  return proxy.$axios.get(`libros/${route.params.id}`)
    .then(res => {
      curso.value = res.data
      if (hoja.value > hojas.value.length - 1) hoja.value = hojas.value.length - 1
      if (refrescar) proxy.$alert.success('Libro actualizado')
    })
    .catch(err => {
      proxy.$alert.error(err.response?.status === 404 ? 'No tienes acceso a este libro o el curso no existe' : mensajeError(err))
      if (!refrescar) proxy.$router.replace('/libros')
    })
    .finally(() => { estado.value = false })
}

onMounted(() => {
  window.addEventListener('keydown', teclas)
  cargar()
})
onBeforeUnmount(() => window.removeEventListener('keydown', teclas))
</script>

<style scoped>
.volver { color: #0f4f85; margin: 0 0 4px -6px; font-weight: 700 }
.anio { color: #6d8090; font-weight: 600 }
.colegio { color: #0b2440; font-weight: 700; margin: 2px 0 4px }
.colegio .q-icon { color: #0f4f85; margin-right: 4px }

/* ── Libro físico-digital (ui2/index.html: .bookDesk, .paper, .cover…) ── */
.bookDesk {
  --paper: #fffdf6; --paper2: #f4ede0;
  background: linear-gradient(130deg, #70442b, #a86d45 50%, #71462e); border-radius: 20px; padding: 24px 24px 72px;
  box-shadow: inset 0 0 0 1px #ffffff18; min-height: 680px; display: grid; place-items: center; position: relative; overflow: hidden;
}
.bookDesk:after { content: ""; position: absolute; inset: 0; background: repeating-linear-gradient(92deg, #ffffff05 0 2px, #0000 2px 10px); opacity: .35; pointer-events: none }
.bookShell { width: min(1120px, 94%); height: 570px; position: relative; z-index: 2; filter: drop-shadow(0 24px 22px #0007) }
.bookBack { position: absolute; inset: 12px 5px 2px; background: #17283a; border-radius: 13px }
.spread { position: absolute; inset: 0; display: grid; grid-template-columns: 1fr 1fr }
.paper { position: relative; background: linear-gradient(90deg, var(--paper), #fff 92%, var(--paper2)); border: 1px solid #cfd8df; padding: 26px 30px 36px; overflow: hidden }
.paper.left { border-radius: 11px 2px 3px 11px; box-shadow: inset -17px 0 25px #7f5c2a14 }
.paper.right { border-radius: 2px 11px 11px 3px; box-shadow: inset 17px 0 25px #7f5c2a14 }
.paper:after { content: ""; position: absolute; inset: 0; pointer-events: none; opacity: .16; background-image: radial-gradient(#74552a15 1px, transparent 1px); background-size: 4px 4px }
.spine { position: absolute; left: 50%; top: 14px; bottom: 10px; width: 25px; transform: translateX(-50%); background: linear-gradient(90deg, #0002, transparent 35%, #fff8 48%, transparent 62%, #0002); z-index: 8; pointer-events: none }
.watermark { position: absolute; left: 50%; top: 57%; transform: translate(-50%, -50%); font-size: 70px; font-weight: 900; color: #1f6fb20b; line-height: .78; text-align: center; pointer-events: none }
.pageNo { position: absolute; bottom: 12px; left: 50%; transform: translateX(-50%); font-size: 10px; font-weight: 900; color: #2a608b }
.bookTitle { font-family: Georgia, "Times New Roman", serif; text-align: center; font-size: 20px; color: #155d96; text-transform: uppercase; margin-bottom: 11px }
/* Secciones generadas */
.bookTitle.chico { font-size: 15px; margin-bottom: 7px }
.resumenSeccion { display: grid; grid-template-columns: 1fr 1fr; gap: 3px 12px; margin-bottom: 6px; position: relative; z-index: 1 }
.resumenSeccion div { display: flex; justify-content: space-between; gap: 6px; border-bottom: 1px dotted #aac2d5; font-size: 10px; padding: 2px 0 }
.resumenSeccion b { color: #3d6e96; font-weight: 700 }
.resumenSeccion span { font-family: Georgia, serif; color: #173f60; text-align: right }
.resumenSeccion.leyenda { grid-template-columns: 1fr }
.resumenSeccion.leyenda div { justify-content: flex-start }
.resumenSeccion.leyenda span { text-align: left }
.notaSeccion { font-size: 9px; color: #6d8090; line-height: 1.35; margin-bottom: 6px; position: relative; z-index: 1 }
.paperTable.seccion th, .paperTable.seccion td { padding: 2px 4px; height: 22px; font-size: 10px }
.paperTable.seccion th { font-size: 8px }
.paperTable .izq { text-align: left }
.paperTable td.cel-rojo { color: #bd1f2d; font-weight: 800 }
.paperTable td.cel-verde { color: #17703f; font-weight: 700 }
.paperTable td.cel-ambar { color: #8a520c; font-weight: 700 }
.paperTable td.cel-gris { color: #8597a6 }
.sinRegistros { color: #8597a6; font-style: italic }
.hojaEnBlanco { position: absolute; inset: 0; display: grid; place-items: center; font-family: Georgia, serif; color: #c9bfae; font-size: 14px }
.cierreTexto { font-size: 11px; line-height: 1.5; color: #33536d; margin: 6px 0 12px; position: relative; z-index: 1 }
.firmas { display: grid; gap: 30px; margin-top: 34px; position: relative; z-index: 1 }
.firma { text-align: center; display: grid; gap: 2px }
.lineaFirma { border-bottom: 1px solid #173f60; width: 70%; margin: 0 auto 4px; height: 24px }
.firma b { font-size: 11px }
.firma small { font-size: 9px; color: #6d8090; text-transform: uppercase; letter-spacing: .08em }
.hash { font-family: monospace; font-size: 11px; word-break: break-all; background: #f4f8fb; border: 1px solid #aac2d5; padding: 8px; margin: 6px 0 4px; position: relative; z-index: 1 }
.mono { font-family: monospace; font-size: 9px !important }
.paperBar { background: #1f6fb2; color: #fff; padding: 6px 8px; font-size: 10px; font-weight: 900; text-transform: uppercase }
.paperTable { width: 100%; border-collapse: collapse; font-size: 11px; color: #224e73; background: #fff9; position: relative; z-index: 1 }
.paperTable th, .paperTable td { border: 1px solid #aac2d5; padding: 4px 6px; height: 24px }
.paperTable th { background: #e7f1f9; color: #275f90; font-size: 9px; text-transform: uppercase }
.paperTable.filas tbody tr { cursor: pointer }
.paperTable.filas tbody tr:hover td { background: #fff3c4 }
.paperTable .inactivo td { color: #9aabb8; text-decoration: line-through }
.centro { text-align: center }
.nowrap { white-space: nowrap }
.punto { display: inline-block; width: 8px; height: 8px; border-radius: 50%; margin-right: 6px }
.pie { font-size: 8px; font-weight: 900; color: #5a3fb0; border: 1px solid #ddd3fb; background: #f1edff; border-radius: 4px; padding: 0 3px; text-decoration: none }
.paperInfo { border: 1px solid #aac2d5; background: #fff9; margin-bottom: 8px; position: relative; z-index: 1 }
.paperInfo .line { display: grid; grid-template-columns: 150px 1fr; border-bottom: 1px solid #d4e0e8; min-height: 28px }
.paperInfo .line:last-child { border-bottom: 0 }
.paperInfo b { font-size: 9px; color: #3d6e96; text-transform: uppercase; padding: 7px 6px }
.paperInfo span { font-family: Georgia, serif; font-size: 13px; padding: 5px; color: #173f60 }

.cover { position: absolute; inset: 0; display: grid; grid-template-columns: 1fr 1fr }
.insideCover { background: #e8dfd0; border-radius: 10px 2px 2px 10px; padding: 26px 40px; overflow: hidden }
.indice { background: #fffdf6cc; border: 1px solid #cdbfa6; border-radius: 6px; padding: 18px 20px }
.indiceLinea { display: flex; justify-content: space-between; width: 100%; border: 0; border-bottom: 1px dotted #9c8a6b; background: none; padding: 5px 2px; font-family: Georgia, serif; font-size: 13px; color: #173f60; cursor: pointer; text-align: left }
.indiceLinea:hover { color: #bd1f2d }
.frontCover { background: linear-gradient(145deg, #c82130 0 56%, #e0e3e5 56% 70%, #991822 70%); border-radius: 2px 10px 10px 2px; color: #fff; padding: 55px; position: relative }
.frontCover .eyebrow { font-size: 11px; font-weight: 800; letter-spacing: .14em; color: #ffd9dd }
.frontCover h2 { font-size: 53px; font-weight: 900; line-height: .88; margin: 8px 0 0 }
.frontCover .v { font-size: 22px; font-weight: 900; margin-top: 10px }
.coverCard { margin-top: 35px; background: #ffffffe9; color: #17324a; padding: 16px; border-radius: 5px }
.coverLine { border-bottom: 1px solid #6b8294; padding: 7px 3px; font-size: 10px; text-transform: uppercase }
.coverBadge { position: absolute; right: 35px; bottom: 35px; width: 112px; height: 112px; border-radius: 50%; display: grid; place-content: center; text-align: center; background: #1c2936; border: 5px solid #f3f4f6; font-size: 10px; font-weight: 900; line-height: 1.3 }

.bookTabs { position: absolute; right: -12px; top: 14px; display: flex; flex-direction: column; gap: 3px; z-index: 9 }
.bookTab { width: 25px; min-height: 52px; writing-mode: vertical-rl; border: 1px solid #aabfd0; border-left: 0; background: #e0ebf4; color: #356389; border-radius: 0 6px 6px 0; padding: 7px 3px; font-size: 9px; font-weight: 900; cursor: pointer }
.bookTab.active { background: #1f6fb2; color: #fff }
.bookControls { position: absolute; left: 50%; bottom: -54px; transform: translateX(-50%); display: flex; gap: 9px; align-items: center }
.turn { width: 39px; height: 39px; border-radius: 50%; border: 0; background: #fff; color: #183c5c; box-shadow: 0 6px 18px #0005; cursor: pointer }
.turn:disabled { opacity: .45; cursor: default }
.bookIndicator { background: #0a1c2bd9; color: #fff; border-radius: 999px; padding: 7px 14px; font-size: 11px; min-width: 200px; text-align: center }

/* Hoja de asistencia mensual (formato del libro físico) */
.asisSub { text-align: center; font-size: 10px; color: #3d6e96; margin: -3px 0 6px; position: relative; z-index: 1 }
.asisSub b { color: #0b2440 }
.paperTable.asis th, .paperTable.asis td { padding: 0 3px; height: 17px; font-size: 9px; line-height: 1.1 }
.paperTable.asis th { font-size: 7px; padding: 2px 2px }
.paperTable.asis td.corto { max-width: 92px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap }
.paperTable.grilla { table-layout: fixed }
.paperTable.grilla th, .paperTable.grilla td { padding: 0; text-align: center }
.paperTable.grilla th:first-child { width: 20px }
.paperTable.grilla th.dia { font-size: 6.5px; line-height: 1.05 }
.paperTable.grilla .finde { background: #dfe5ea }
.paperTable.grilla .habil { background: #f3efe3 }
.paperTable.grilla td.tot { background: #eef4f9; font-weight: 800; color: #0b2440 }
.paperTable.grilla tr.totalDia td { background: #f4f8fb; font-weight: 800; color: #0b2440; font-size: 8px }
.paperTable.grilla tr.totalDia td.rotulo { font-size: 6.5px; color: #275f90; text-transform: uppercase }
.m-p { color: #17324a; font-weight: 900 }
.m-a { color: #d08a12; font-weight: 900 }
.m-x { color: #bd1f2d; font-weight: 900 }
.menuExportar { min-width: 320px }

/* Ficha */
.fichaHead { display: flex; align-items: center; gap: 12px }
.avatar { width: 44px; height: 44px; border-radius: 50%; display: grid; place-items: center; background: #e9eff5; color: #204664; font-weight: 900 }
.chips { display: flex; gap: 6px; margin-bottom: 4px }
.badge.violeta { background: #f1edff; border-color: #ddd3fb; color: #5a3fb0 }
.fichaBloque { font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: .1em; color: #6d8090; margin: 14px 0 6px }
.datos { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 14px }
.datos .full { grid-column: 1 / -1 }
.datos b { display: block; font-size: 11px; color: #6d8090; font-weight: 600 }
.datos span { font-size: 13px }
.obs { font-size: 13px; line-height: 1.5; margin: 0; white-space: pre-line }

/* Pantallas angostas: las hojas se apilan y el libro crece en alto */
@media (max-width: 900px) {
  .bookDesk { padding: 12px 12px 72px; min-height: 0 }
  .bookShell { width: 100%; height: auto }
  .bookBack, .spine, .bookTabs { display: none }
  .spread, .cover { position: static; grid-template-columns: 1fr; gap: 10px }
  .paper { border-radius: 10px !important; padding: 20px 14px 36px; overflow-x: auto }
  .insideCover { display: none }
  .frontCover { border-radius: 10px; padding: 30px 24px 150px }
  .frontCover h2 { font-size: 40px }
  .bookControls { bottom: -56px }
}
</style>
