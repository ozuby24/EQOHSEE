<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

/**
 * Bilah pindah antar halaman pelaksanaan persetujuan lingkungan (Update 83).
 *
 * Tautannya dikirim server (RklRplController::tautanNav), bukan jalur yang
 * ditulis tangan, supaya ikut berubah bila rutenya berubah.
 */
defineProps<{
  tautan: Record<string, string | null>;
  aktif: 'rkl' | 'titik';
}>();

const BUTIR: Array<{ kunci: string; label: string }> = [
  { kunci: 'rkl',        label: 'Matriks RKL-RPL dan laporan' },
  { kunci: 'titik',      label: 'Titik dan jadwal pantau' },
  { kunci: 'pemantauan', label: 'Hasil uji (pemantauan mutu)' },
  { kunci: 'baku',       label: 'Baku mutu' },
];
</script>

<template>
  <nav class="flex flex-wrap gap-2">
    <Link
      v-for="butir in BUTIR.filter((b) => tautan[b.kunci])"
      :key="butir.kunci"
      :href="tautan[butir.kunci] ?? ''"
      class="rounded-full px-4 py-2 text-[11px] font-bold"
      :class="aktif === butir.kunci ? 'bg-cam-ink text-white' : 'bg-white text-stone-500 border border-stone-200'"
    >{{ butir.label }}</Link>
  </nav>
</template>
