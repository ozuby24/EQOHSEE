<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

/**
 * Bilah pindah antar halaman limbah B3 (Update 82).
 *
 * Tautannya dikirim server (LimbahController::tautanNav), bukan jalur
 * yang ditulis tangan, supaya ikut berubah bila rutenya berubah.
 */
defineProps<{
  tautan: Record<string, string>;
  aktif: 'dasbor' | 'logbook' | 'tps' | 'neraca' | 'daftar';
}>();

const BUTIR: Array<{ kunci: string; label: string }> = [
  { kunci: 'dasbor',  label: 'Dasbor limbah B3' },
  { kunci: 'logbook', label: 'Logbook TPS' },
  { kunci: 'tps',     label: 'TPS dan inspeksi' },
  { kunci: 'neraca',  label: 'Neraca dan laporan' },
  { kunci: 'daftar',  label: 'Jenis, TPS, dan pihak berizin' },
];
</script>

<template>
  <nav class="flex flex-wrap gap-2">
    <Link
      v-for="butir in BUTIR.filter((b) => tautan[b.kunci])"
      :key="butir.kunci"
      :href="tautan[butir.kunci]"
      class="rounded-full px-4 py-2 text-[11px] font-bold"
      :class="aktif === butir.kunci ? 'bg-cam-ink text-white' : 'bg-white text-stone-500 border border-stone-200'"
    >{{ butir.label }}</Link>
  </nav>
</template>
