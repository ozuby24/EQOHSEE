<script setup lang="ts">
/**
 * Status surat penawaran sebagai keping bertulisan.
 *
 * Warna di sini membawa ARTI (jawaban pembeli, masa berlaku), dan katanya
 * selalu ikut tertulis: yang tidak membedakan hijau dari merah tetap
 * membaca "Disetujui" atau "Ditolak". Setiap nada diukur terhadap latarnya
 * sendiri: teks pada latar tipisnya minimal 6:1 di mode terang. Gayanya
 * ada di resources/css/eq-visual.css (bagian PENAWARAN HARGA), lengkap
 * dengan pasangan mode gelapnya.
 */
defineProps<{ status: string; label: string }>();
</script>

<template>
  <span class="pnw-keping" :class="`pnw-keping-${status}`">{{ label }}</span>
</template>
