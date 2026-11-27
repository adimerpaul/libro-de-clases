import { ref, computed, getCurrentInstance } from 'vue'
import { mensajeError } from './useCrud'

// Colegios elegibles por un usuario global (se piden una vez y se comparten)
const colegios = ref([])
const cargando = ref(false)
let pedido = null
let pedidoDe = null // usuario dueño de la lista (otra sesión la vuelve a pedir)
const cambiando = ref(false)

/**
 * Colegio con el que trabaja la sesión. Un usuario global (sin colegio fijo) lo
 * cambia aquí o en la barra superior: es el mismo (PUT /colegio) y filtra todos
 * los datos; lo que se crea queda en ese colegio. null = todos los colegios.
 */
export function useColegioSesion () {
  const { proxy } = getCurrentInstance()

  const esGlobal = computed(() => !!proxy.$auth.user.colegio_global)
  // Global o con más de un colegio (docente en dos colegios): puede cambiar el colegio de la sesión
  const puedeCambiar = computed(() => esGlobal.value || (proxy.$auth.user.colegios_count || 0) > 1)
  const actual = computed(() => proxy.$auth.user.colegio?.id ?? null)

  const opciones = computed(() => [
    // "Todos" solo para un usuario global
    ...(esGlobal.value ? [{ id: null, label: 'Todos los colegios', caption: 'Vista global: lo nuevo se crea en el colegio principal' }] : []),
    ...colegios.value.map(c => ({ id: c.id, label: c.nombre, caption: `RBD ${c.rbd} · ${c.comuna || ''} · ${c.region || ''}` })),
  ])

  function cargarColegios () {
    if (!puedeCambiar.value) return Promise.resolve()
    if (pedidoDe !== proxy.$auth.user.id) { pedido = null; colegios.value = [] }
    if (!pedido) {
      pedidoDe = proxy.$auth.user.id
      cargando.value = true
      pedido = proxy.$axios.get('colegios/opciones')
        .then(res => { colegios.value = res.data })
        .catch(err => { pedido = null; proxy.$alert.error(mensajeError(err)) })
        .finally(() => { cargando.value = false })
    }
    return pedido
  }

  /** Devuelve una promesa que se resuelve con true si cambió. */
  function cambiarColegio (id) {
    if (actual.value === id) return Promise.resolve(false)
    cambiando.value = true
    return proxy.$axios.put('colegio', { colegio_id: id })
      .then(res => {
        proxy.$auth.setSesion(res.data)
        proxy.$alert.success(res.data.user.colegio ? `Colegio: ${res.data.user.colegio.nombre}` : 'Vista de todos los colegios')
        return true
      })
      .catch(err => { proxy.$alert.error(mensajeError(err)); return false })
      .finally(() => { cambiando.value = false })
  }

  return { esGlobal, puedeCambiar, actual, opciones, cargando, cambiando, cargarColegios, cambiarColegio }
}
