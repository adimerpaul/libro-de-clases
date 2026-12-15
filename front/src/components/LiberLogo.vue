<template>
  <div class="liberLogo" :style="{ '--liber-texto': texto, gap: `${Math.round(size * 0.28)}px` }">
    <LiberMarca :size="size" :color="texto" />
    <div v-if="palabra" class="liberText">
      <b :style="{ fontSize: `${Math.round(size * 0.82)}px` }">liber</b>
      <small v-if="lema" :style="{ fontSize: `${Math.max(9, Math.round(size * 0.2))}px` }">{{ lema }}</small>
    </div>
  </div>
</template>

<script setup>
import LiberMarca from './LiberMarca.vue'

defineProps({
  size: { type: Number, default: 40 },
  palabra: { type: Boolean, default: true },
  lema: { type: String, default: 'gestión escolar 4.0' },
  // Color de la casilla y del texto (crema sobre fondo oscuro)
  texto: { type: String, default: '#f3efe6' },
})
</script>

<style scoped>
.liberLogo { display: inline-flex; align-items: center; color: var(--liber-texto) }
.liberText { display: flex; flex-direction: column; line-height: 1 }
.liberText b { font-weight: 800; letter-spacing: -.04em; line-height: .9 }
.liberText small { opacity: .75; margin-top: 3px; letter-spacing: .01em; font-weight: 500 }
</style>
