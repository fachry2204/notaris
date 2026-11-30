<script setup lang="ts">
/**
 * Ikon 3D berwarna untuk menu mobile. Gambarnya diambil dari sprite public/ui-icons/3d.svg,
 * sehingga setiap ikon punya gradasi, kilau, dan bayangan yang sama di seluruh aplikasi.
 */
defineProps<{ name: string }>();
</script>

<template>
  <svg class="icon3d" viewBox="0 0 64 64" width="100%" height="100%" aria-hidden="true" focusable="false">
    <use :href="`/ui-icons/3d.svg#d-${name}`" />
  </svg>
</template>

<style scoped>
.icon3d { display: block; overflow: visible; filter: drop-shadow(0 5px 6px rgba(40, 30, 10, .22)); }
</style>
