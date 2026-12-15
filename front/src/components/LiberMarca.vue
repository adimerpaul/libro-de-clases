<template>
  <svg :width="size" :height="size" viewBox="0 0 64 64" role="img" :aria-label="label" class="liberMark">
    <!-- Casilla con la abertura por donde sale el check -->
    <path d="M37 13H18A10 10 0 0 0 8 23V46A10 10 0 0 0 18 56H40A10 10 0 0 0 50 46V33" fill="none" :stroke="color" stroke-width="7" stroke-linecap="round" />
    <path d="M19 31L30 42L56 10" fill="none" stroke="#e4522b" stroke-width="8.5" stroke-linejoin="miter" />
  </svg>
</template>

<script setup>
// Isotipo de Liber: en el logo y como marca de "presente" en la asistencia
defineProps({
  size: { type: Number, default: 40 },
  color: { type: String, default: '#0b2440' },
  label: { type: String, default: 'Liber' },
})
</script>

<style scoped>
.liberMark { flex: none; display: block }
</style>
