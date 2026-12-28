import { PERMISOS_ADMIN } from './adminModulos'

// Menú lateral del Ecosistema 4.2 (ui3/app.js ROUTES). Los módulos con `pendiente: true` aún no
// tienen página propia: los muestra pages/index/[modulo].vue. Al construir uno, crear su página
// (p. ej. pages/index/pie.vue), cambiar `link` si hace falta, darle su `permiso` y quitar `pendiente`.
export const MENU = [
  {
    title: 'Trabajo',
    links: [
      { key: 'inicio', title: 'Inicio', icon: 'fas fa-house', link: '/' },
    ],
  },
  {
    title: 'Docencia',
    links: [
      { key: 'libro', title: 'Libro de clases', icon: 'fas fa-book', link: '/libros', permiso: ['libros.ver', 'clases.dictar'], desc: 'Asistencia, leccionario, evaluaciones y observaciones en formato físico-digital.' },
      { key: 'asistencia', title: 'Asistencia mensual', icon: 'fas fa-clipboard-user', link: '/asistencia', permiso: ['asistencia.ver', 'clases.dictar'], desc: 'Hoja mensual de asistencia por curso (control de subvenciones), exportable a Excel y PDF.' },
      { key: 'planificador', title: 'Planificador', icon: 'far fa-calendar-days', link: '/planificador', permiso: 'clases.dictar', desc: 'Curso/nivel → asignatura → OA. El OA elegido precarga contenidos, indicadores, inicio, desarrollo y cierre.' },
      { key: 'aula', title: 'Aula virtual', icon: 'fas fa-laptop-file', link: '/aula', permiso: ['aula.ver', 'aula.crear', 'aula.editar', 'aula.entregar', 'clases.dictar'], desc: 'Sesiones por curso, virtuales o presenciales: videoclase, material, actividad con entrega y retroalimentación.' },
      { key: 'multigrado', title: 'Aula Multigrado', icon: 'fas fa-seedling', link: '/multigrado', permiso: ['multigrado.ver', 'multigrado.crear', 'clases.dictar'], desc: 'Planificación articulada para varios cursos, OA diferenciados, gestión simultánea, recursos, evaluación y Microcentro.' },
      { key: 'curriculum', title: 'Currículum y OA', icon: 'fas fa-bullseye', link: '/curriculum', permiso: 'curriculum.ver', desc: 'Navegación por Parvularia, Básica, Media HC y TP. OA → contenidos → competencias → indicadores → instrumentos, desde un catálogo versionado del Mineduc.' },
      { key: 'notas', title: 'Notas', icon: 'fas fa-table-list', link: '/notas', permiso: ['notas.ver', 'clases.dictar'], desc: 'Planilla de notas por curso y asignatura como en el libro físico: evaluaciones, promedios semestrales y anual.' },
      { key: 'anotaciones', title: 'Anotaciones', icon: 'fas fa-thumbs-up', link: '/anotaciones', permiso: ['anotaciones.ver', 'anotaciones.crear', 'clases.dictar'], desc: 'Hoja de vida: anotaciones positivas y negativas (con gravedad según el RIE) que quedan en el libro de clases del curso.' },
      { key: 'evaluaciones', title: 'Evaluaciones + corrector', icon: 'fas fa-flask', link: '/evaluaciones', permiso: 'clases.dictar', desc: 'Crea instrumentos por asignatura y OA, y corrige con criterios vinculados al OA.' },
      { key: 'recursos', title: 'Biblioteca', icon: 'fas fa-toolbox', link: '/recursos', permiso: ['recursos.ver', 'clases.dictar'], desc: 'Actividades, presentaciones, guías, material didáctico, videos y apoyos DUA/PIE organizados por nivel, asignatura y OA.' },
    ],
  },
  {
    title: 'Apoyo',
    links: [
      { key: 'pie', title: 'PIE / Inclusión', icon: 'fas fa-puzzle-piece', link: '/pie', permiso: 'pie.ver', desc: 'Evaluación integral, barreras, co-docencia, DUA, PACI, flexibilización, aula de recursos y vinculación familiar.' },
      { key: 'pieLibro', title: 'Libro de clases PIE', icon: 'fas fa-book-open', link: '/pie/libro', permiso: 'pie.ver', desc: 'Libro de clases PIE por curso: matrícula, asistencia, actividades diarias, evaluaciones, plan anual, entrevistas y hoja de vida.' },
      { key: 'emocional', title: 'Educación emocional', icon: 'fas fa-heart-pulse', link: '/emocional', permiso: ['emocional.ver', 'emocional.reportar', 'clases.dictar'], desc: 'Plan socioemocional, sesiones por curso, seguimiento individual de bienestar, protocolo DEC y diagnóstico tipo DIA.' },
    ],
  },
  // {
  //   title: 'Gestión',
  //   links: [
  //     { key: 'utp', title: 'Gestión UTP', icon: 'fas fa-chart-line', pendiente: true, desc: 'Alineación curricular, supervisión de planificaciones, cobertura, observación de aula, validación de instrumentos y coordinación PIE.' },
  //     { key: 'inspectoriaGeneral', title: 'Inspectoría General', icon: 'fas fa-shield-halved', pendiente: true, desc: 'RIE, asistencia, puntualidad, horarios, reemplazos, retiros, PISE, infraestructura, recreos y atención a apoderados.' },
  //     { key: 'convivencia', title: 'Convivencia', icon: 'fas fa-handshake', pendiente: true, desc: 'Plan de gestión, talleres, participación, prevención de violencia y ciberacoso, mediación, protocolos y redes externas.' },
  //     { key: 'protocolos', title: 'Protocolos', icon: 'fas fa-triangle-exclamation', pendiente: true, desc: 'Rutas de actuación compartidas por Inspectoría y Convivencia: hechos, medidas de resguardo, responsables y seguimiento.' },
  //     { key: 'reportes', title: 'Control Tower', icon: 'fas fa-table-cells-large', pendiente: true, desc: 'Vista agregada: cobertura, asistencia, inclusión, convivencia y cumplimiento.' },
  //   ],
  // },
  {
    title: 'Operación',
    links: [
      { key: 'rfid', title: 'Asistencia',icon: 'fas fa-tower-broadcast', link: '/rfid', permiso: ['rfid.ver', 'clases.dictar'], desc: 'El evento físico no es la asistencia oficial: el motor propone y los casos inciertos los valida una persona autorizada.' },
      { key: 'inspectoria', title: 'Inspectoría digital', icon: 'fas fa-shield-halved', link: '/inspectoria', permiso: ['inspectoria.ver', 'inspectoria.crear', 'clases.dictar'], desc: 'Autoriza ingresos fuera de horario y salidas durante la jornada, registrados en el libro de clases, y emite certificados.' },
      { key: 'certificados', title: 'Certificados', icon: 'fas fa-stamp', link: '/certificados', permiso: ['libros.ver', 'clases.dictar', 'pie.ver', 'emocional.ver', 'anotaciones.ver', 'docentes.ver'], desc: 'Certificados, constancias e informes de estudiantes y docentes en PDF: matrícula, notas, asistencia, PIE, convivencia y carga horaria.' },
      { key: 'retiros', title: 'Retiro estudiantes', icon: 'fas fa-door-open', link: '/retiros', permiso: 'matriculas.ver', desc: 'Baja de estudiantes del año escolar (retiro o traslado) con fecha, motivo y trazabilidad.' },
    ],
  },
  {
    title: 'Comunidad',
    links: [
      { key: 'student360', title: 'Student 360', icon: 'fas fa-users', link: '/student360', permiso: ['student360.ver', 'clases.dictar'], desc: 'Vista longitudinal autorizada del estudiante; los dominios sensibles se muestran solo según finalidad y perfil.' },
      { key: 'comunidad', title: 'Comunidad', icon: 'far fa-comments', pendiente: true, desc: 'Comunicaciones segmentadas y autorizaciones según rol, curso, estudiante y finalidad.' },
      { key: 'libreta', title: 'Libreta estudiante', icon: 'fas fa-book-bookmark', link: '/libreta', permiso: ['familia.ver', 'libreta.ver', 'clases.dictar'], desc: 'Identificación, reglamento abreviado, citaciones, justificaciones, retiros, firmas, calendario, portafolio y rúbricas visibles.' },
      { key: 'familia', title: 'Mis hijos', icon: 'fas fa-house-chimney-user', link: '/familia', permiso: 'familia.ver', desc: 'Información exclusiva de los hijos del apoderado: asistencia, notas, anotaciones, citaciones y libreta.' },
    ],
  },
  {
    title: 'Administración',
    links: [
      // Cursos, asignaturas, docentes, asignación docente, usuarios y roles van como pestañas (pages/index/admin.vue)
      { key: 'admin', title: 'Administrador', icon: 'fas fa-gears', link: '/admin', permiso: PERMISOS_ADMIN },
      { key: 'estudiantes', title: 'Estudiantes', icon: 'fas fa-user-graduate', link: '/estudiantes', permiso: 'estudiantes.ver' },
      { key: 'matriculas', title: 'Matrículas', icon: 'fas fa-people-roof', link: '/matriculas', permiso: 'matriculas.ver' },
    ],
  },
]

// Los pendientes se enlazan a /<key> (pages/index/[modulo].vue)
MENU.forEach(g => g.links.forEach(l => { if (l.pendiente) l.link = `/${l.key}` }))

export const MODULOS = Object.fromEntries(MENU.flatMap(g => g.links).map(l => [l.key, l]))

/**
 * Grupos con los enlaces que el usuario puede ver; los pendientes los ve todo usuario,
 * salvo los perfiles con `modulos` (el apoderado solo ve inicio, sus hijos y la libreta; el estudiante, inicio y su aula).
 */
export function menuVisible (auth) {
  const { modulos } = perfilDe(auth.user)
  return MENU
    .map(g => ({
      ...g,
      links: g.links.filter(l => (!modulos || modulos.includes(l.key)) && (!l.permiso || auth.hasPermission(l.permiso))),
    }))
    .filter(g => g.links.length)
}

// Perfiles de ui3 (PROFILE_CONFIG): color de acento (clases .role-* de css/app.css) y tareas de inicio.
// Se elige por el rol elegido en el login (rol_activo) o, si no, por el primer rol de Spatie
// del usuario que tenga perfil; sin rol conocido, "docente".
const PERFILES = {
  docente: {
    tag: 'Enseñanza, evaluación y libro',
    titulo: 'Trabajo docente',
    desc: 'La plataforma concentra libro, planificación, OA, evaluación, corrección y recursos en un flujo único.',
    tareas: [
      ['libro', 'Libro de clases', 'Asistencia, leccionario, evaluaciones y observaciones en formato físico-digital.'],
      ['planificador', 'Planificar desde OA', 'Contenidos, competencias, indicadores, inicio, desarrollo, cierre, recursos, tiempo y espacio.'],
      ['evaluaciones', 'Crear y corregir', 'Diseña instrumentos por asignatura y corrige con criterios vinculados al OA.'],
      ['recursos', 'Biblioteca pedagógica', 'Actividades, presentaciones, guías, videos y material didáctico.'],
    ],
  },
  diferencial: {
    tag: 'PIE, DUA, PACI y co-docencia',
    titulo: 'Educación diferencial',
    desc: 'Evaluación integral, plan de apoyo, expediente PIE, co-docencia, aula de recursos y vinculación con la familia.',
    tareas: [
      ['pie', 'Casos PIE', 'Ingreso, diagnóstico, equipo de apoyo y estado de cada estudiante del programa.'],
      ['pie', 'Expediente', 'FUDEI, informes, autorizaciones y evidencias del estudiante en un solo lugar.'],
      ['pie', 'Bitácora de apoyos', 'Sesiones en aula de recursos, co-docencia, entrevistas y reuniones de equipo.'],
      ['recursos', 'Recursos DUA', 'Material didáctico y apoyos DUA/PIE de la biblioteca pedagógica.'],
    ],
  },
  utp: {
    tag: 'Gestión curricular y acompañamiento',
    titulo: 'Unidad Técnico Pedagógica',
    desc: 'Alineación curricular, revisión de planificaciones, cobertura, acompañamiento docente, evaluación y coordinación PIE.',
    tareas: [
      ['curriculum', 'Cobertura curricular', 'Revisa OA, competencias y avance por nivel/asignatura.'],
      ['utp', 'Supervisar planificaciones', 'Revisa coherencia, retroalimenta y aprueba planificaciones.'],
      ['multigrado', 'Aulas multigrado', 'Revisa planificaciones articuladas y la cobertura OA por nivel de 1° a 6° Básico.'],
      ['evaluaciones', 'Validar instrumentos', 'Revisa criterios, rúbricas y pruebas antes de aplicar.'],
    ],
  },
  inspectoria: {
    tag: 'Asistencia, protocolos, seguridad y logística',
    titulo: 'Inspectoría General',
    desc: 'RIE, asistencia y puntualidad, horarios, reemplazos, retiros, PISE, planta física, recreos y atención a apoderados.',
    tareas: [
      ['rfid', 'Asistencia y puntualidad', 'Revisa asistencia diaria, atrasos e inasistencias reiteradas.'],
      ['inspectoria', 'Ingresos y salidas', 'Autorización, identidad de quien retira, motivo, hora y trazabilidad.'],
      ['protocolos', 'Protocolos y RIE', 'Activa rutas de actuación y registra medidas de resguardo.'],
      ['certificados', 'Certificados', 'Alumno regular, asistencia, calificaciones e ingresos y salidas en PDF.'],
    ],
  },
  convivencia: {
    tag: 'Prevención, mediación y participación',
    titulo: 'Convivencia educativa',
    desc: 'Plan de gestión, participación, prevención, mediación, protocolos, redes externas y apoyo a docentes.',
    tareas: [
      ['emocional', 'Plan socioemocional', 'Competencias por nivel, sesiones y talleres por curso, con su cobertura.'],
      ['emocional', 'Seguimiento de bienestar', 'Alertas individuales, intervenciones y derivación a la red de salud.'],
      ['emocional', 'Protocolo DEC', 'Desregulación emocional y conductual: contención, intervención y cierre.'],
      ['emocional', 'Diagnóstico socioemocional', 'Resultados tipo DIA por curso y estudiante (personal, comunitario, ciudadano).'],
    ],
  },
  apoderado: {
    tag: 'Información de sus hijos y libreta digital',
    titulo: 'Portal de familia',
    desc: 'Todo lo relativo exclusivamente a sus hijos, con la Libreta del Estudiante como canal principal.',
    // Lo único que ve en el menú (ui3 PROFILE_CONFIG.apoderado.routes)
    modulos: ['inicio', 'familia', 'libreta'],
    tareas: [
      ['familia', 'Notas y evaluaciones', 'Notas por asignatura y promedio de cada uno de sus hijos.'],
      ['familia', 'Asistencia y atrasos', 'Entradas, atrasos y última marcación de sus hijos.'],
      ['libreta', 'Libreta del estudiante', 'Citaciones, justificaciones, autorizaciones y comunicaciones con el establecimiento.'],
    ],
  },
  estudiante: {
    tag: 'Clases, material y actividades de su curso',
    titulo: 'Mi aula',
    desc: 'Las clases publicadas por tus docentes, con su material, las actividades por entregar y los comentarios que recibes.',
    modulos: ['inicio', 'aula'],
    tareas: [
      ['aula', 'Mis clases', 'Horario, enlace de la videoclase y material de apoyo de cada sesión.'],
      ['aula', 'Mis actividades', 'Envía tu respuesta y revisa la retroalimentación del docente.'],
    ],
  },
  sostenedor: {
    tag: 'Visión total del establecimiento',
    titulo: 'Control global',
    desc: 'Mayor nivel de visibilidad: módulos, cumplimiento, inclusión, convivencia y comunidad, manteniendo trazabilidad de accesos.',
    tareas: [
      ['reportes', 'Control Tower', 'Excepciones y cumplimiento de todo el establecimiento.'],
      ['libro', 'Libro de clases', 'Supervisa evidencia y estado de los libros de clases.'],
      ['utp', 'UTP y cobertura', 'Cobertura OA, planificaciones y resultados.'],
      ['pie', 'PIE e inclusión', 'Seguimiento agregado de apoyos, PACI y co-docencia.'],
    ],
  },
}

const PERFIL_DE_ROL = {
  Administrador: 'sostenedor',
  'Dirección': 'sostenedor',
  Sostenedor: 'sostenedor',
  UTP: 'utp',
  'Educadora diferencial': 'diferencial',
  'Inspectoría': 'inspectoria',
  Convivencia: 'convivencia',
  Docente: 'docente',
  Apoderado: 'apoderado',
  Estudiante: 'estudiante',
}

/** Perfil de ui3 de un rol de Spatie (para el selector del login). */
export function perfilDeRol (rol) {
  const clave = PERFIL_DE_ROL[rol] || 'docente'
  return { clave, rol, ...PERFILES[clave] }
}

export function perfilDe (user) {
  const rol = user?.rol_activo || (user?.roles || []).find(r => PERFIL_DE_ROL[r])
  const clave = PERFIL_DE_ROL[rol] || 'docente'
  return { clave, rol: rol || user?.roles?.[0] || 'Usuario', ...PERFILES[clave] }
}
