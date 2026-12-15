<template>
  <q-dialog v-model="abierto">
    <q-card class="formCard">
      <q-form @submit.prevent="crear">
        <q-card-section>
          <div class="formTitle">Cuenta del estudiante</div>
          <div class="subtle">{{ estudiante?.nombre_completo }} · acceso propio al aula virtual de su curso</div>
        </q-card-section>

        <q-card-section v-if="estudiante?.cuenta_aula" class="q-pt-none">
          <b>{{ estudiante.cuenta_aula.name }}</b>
          <div class="subtle">{{ estudiante.cuenta_aula.email }}</div>
          <p class="subtle q-mt-sm q-mb-none">La clave se cambia en Administrador → Usuarios. Al quitar la cuenta se conservan sus entregas.</p>
        </q-card-section>
        <q-card-section v-else-if="puedeCrear" class="q-pt-none formGrid">
          <q-input v-model="form.email" type="email" label="Correo (usuario)" outlined dense autocomplete="off" :rules="[v => !!v || 'Indica el correo']" />
          <q-input v-model="form.password" label="Clave inicial" outlined dense autocomplete="off" :rules="[v => (v || '').length >= 6 || 'Mínimo 6 caracteres']" />
        </q-card-section>
        <q-card-section v-else class="q-pt-none subtle">Aún no tiene cuenta. Crearla requiere el permiso de crear usuarios.</q-card-section>

        <q-card-actions align="right">
          <q-btn flat no-caps label="Cerrar" v-close-popup />
          <q-btn v-if="estudiante?.cuenta_aula && puedeQuitar" flat no-caps color="negative" label="Quitar cuenta" :loading="guardando" @click="quitar" />
          <q-btn v-else-if="!estudiante?.cuenta_aula && puedeCrear" type="submit" no-caps unelevated class="btnPrimary" label="Crear cuenta" :loading="guardando" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>

<script setup>
import { computed, getCurrentInstance, ref } from 'vue'
import { mensajeError } from '../composables/useCrud'

// Cuenta del propio estudiante (rol Estudiante). Se abre con abrir(estudiante).
const { proxy } = getCurrentInstance()
const emit = defineEmits(['cambio'])

const abierto = ref(false)
const guardando = ref(false)
const estudiante = ref(null)
const form = ref({ email: '', password: '' })

const puedeCrear = computed(() => proxy.$auth.hasPermission('usuarios.crear'))
const puedeQuitar = computed(() => proxy.$auth.hasPermission('usuarios.eliminar'))

function abrir (e) {
  estudiante.value = e
  form.value = { email: '', password: '' }
  abierto.value = true
}

function enviar (peticion, aviso) {
  guardando.value = true
  peticion
    .then(() => { proxy.$alert.success(aviso); abierto.value = false; emit('cambio') })
    .catch(err => proxy.$alert.error(mensajeError(err)))
    .finally(() => { guardando.value = false })
}

const url = () => `admin/estudiantes/${estudiante.value.id}/cuenta`
const crear = () => enviar(proxy.$axios.post(url(), form.value), 'Cuenta creada')

function quitar () {
  proxy.$alert.confirm(`¿Quitar la cuenta de ${estudiante.value.nombre_completo}? Ya no podrá entrar al aula virtual.`)
    .onOk(() => enviar(proxy.$axios.delete(url()), 'Cuenta eliminada'))
}

defineExpose({ abrir })
</script>
