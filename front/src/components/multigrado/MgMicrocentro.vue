<template>
  <div class="card">
    <div class="cardHead">
      <div>
        <h3>Comunidad Microcentro</h3>
        <p class="subtle">Planificaciones multigrado que comparten docentes rurales de los distintos establecimientos. Duplica una para adaptarla a tus cursos.</p>
      </div>
      <q-input v-model="q" dense outlined clearable debounce="400" placeholder="Buscar por tema" style="min-width: 230px">
        <template #prepend><q-icon name="fas fa-magnifying-glass" size="13px" /></template>
      </q-input>
    </div>

    <q-linear-progress v-if="cargando" indeterminate color="positive" class="q-mb-sm" />

    <div class="mgFeed">
      <div v-for="p in items" :key="p.id" class="mgMicro">
        <div class="mgAvatar"><q-icon name="fas fa-school" size="18px" /></div>
        <div class="col">
          <b>{{ p.tema }}</b>
          <small>{{ p.colegio || 'Establecimiento' }} · {{ p.docente }} · {{ p.asignatura }}</small>
          <p v-if="p.pregunta" class="subtle q-my-xs">{{ p.pregunta }}</p>
          <div class="row q-gutter-xs q-mt-xs">
            <span v-for="n in p.niveles" :key="n.nivel" class="badge" :style="{ color: n.color, borderColor: n.color + '55' }">
              {{ n.nivel }}<template v-if="n.oa_codigo"> · {{ n.oa_codigo }}</template>
            </span>
            <span v-for="m in p.metodologias" :key="m" class="badge ok">{{ nombreMetodologia(m) }}</span>
          </div>
        </div>
        <div class="column items-end q-gutter-xs">
          <span v-if="p.propia" class="badge blue">Tuya</span>
          <small class="subtle"><q-icon name="far fa-copy" size="11px" /> {{ p.copias }} {{ p.copias === 1 ? 'adaptación' : 'adaptaciones' }}</small>
          <q-btn
            v-if="puedeCrear && !p.propia" dense no-caps unelevated class="btnPrimary" icon="far fa-copy" label="Duplicar y adaptar"
            :loading="duplicando === p.id" @click="duplicar(p)"
          />
        </div>
      </div>
      <div v-if="!cargando && !items.length" class="vacio">
        Aún no hay planificaciones compartidas. Comparte la tuya desde el listado con "Compartir en Microcentro".
      </div>
    </div>
  </div>
</template>

<script setup>
import { getCurrentInstance, onMounted, ref, watch } from 'vue'
import { mensajeError } from '../../composables/useCrud'

const props = defineProps({
  metodologias: { type: Array, default: () => [] },
  puedeCrear: Boolean,
})
const emit = defineEmits(['duplicada'])

const { proxy } = getCurrentInstance()
const items = ref([])
const q = ref('')
const cargando = ref(false)
const duplicando = ref(null)

const nombreMetodologia = v => props.metodologias.find(m => m.value === v)?.titulo || v

function cargar () {
  cargando.value = true
  proxy.$axios.get('multigrado/microcentro', { params: { q: q.value || undefined } })
    .then(res => { items.value = res.data })
    .catch(err => proxy.$alert.error(mensajeError(err)))
    .finally(() => { cargando.value = false })
}

function duplicar (p) {
  duplicando.value = p.id
  proxy.$axios.post(`multigrado/microcentro/${p.id}/duplicar`)
    .then(res => {
      proxy.$alert.success('Planificación duplicada como borrador', 'Revisa los OA y actividades de tus cursos')
      emit('duplicada', res.data)
    })
    .catch(err => proxy.$alert.error(mensajeError(err)))
    .finally(() => { duplicando.value = null })
}

watch(q, cargar)
onMounted(cargar)
</script>

<style scoped>
.cardHead { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap }
.cardHead h3 { margin: 0 0 4px }
.mgFeed { display: grid; gap: 8px; margin-top: 12px }
.mgMicro { display: flex; gap: 12px; border: 1px solid #dce6e2; background: #fff; border-radius: 13px; padding: 12px }
.mgMicro b { font-size: 13px }
.mgMicro small { display: block; color: #6f8279; font-size: 11px; margin-top: 2px }
.mgAvatar { width: 42px; height: 42px; flex: none; border-radius: 12px; background: #e9f5ef; color: #1f6d52; display: grid; place-items: center }
.vacio { color: #6d8090; text-align: center; padding: 24px }
</style>
