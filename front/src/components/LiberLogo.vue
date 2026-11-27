<template>
  <div class="liberLogo" :style="{ '--liber-texto': texto, gap: `${Math.round(size * 0.28)}px` }">
    <svg :width="size" :height="size" viewBox="0 0 64 64" role="img" aria-label="Liber" class="liberMark">
      <!-- Casilla con la abertura por donde sale el check -->
      <path d="M37 13H18A10 10 0 0 0 8 23V46A10 10 0 0 0 18 56H40A10 10 0 0 0 50 46V33" fill="none" :stroke="texto" stroke-width="7" stroke-linecap="round" />
      <path d="M19 31L30 42L56 10" fill="none" stroke="#e4522b" stroke-width="8.5" stroke-linejoin="miter" />
    </svg>
    <div v-if="palabra" class="liberText">
      <b :style="{ fontSize: `${Math.round(size * 0.82)}px` }">liber</b>
      <small v-if="lema" :style="{ fontSize: `${Math.max(9, Math.round(size * 0.2))}px` }">{{ lema }}</small>
    </div>
  </div>
</template>

<script setup>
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
.liberMark { flex: none; display: block }
.liberText { display: flex; flex-direction: column; line-height: 1 }
.liberText b { font-weight: 800; letter-spacing: -.04em; line-height: .9 }
.liberText small { opacity: .75; margin-top: 3px; letter-spacing: .01em; font-weight: 500 }
</style>
