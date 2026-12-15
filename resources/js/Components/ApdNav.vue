<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

/**
 * Bilah pindah antar halaman APD pekerja (Update 81).
 *
 * Tautannya dikirim server (ApdController::tautanNav), bukan jalur yang
 * ditulis tangan, supaya ikut berubah bila rutenya berubah.
 */
defineProps<{
  tautan: Record<string, string>;
  aktif: 'dasbor' | 'matriks' | 'pekerja' | 'kepatuhan' | 'pemusnahan';
}>();

const BUTIR: Array<{ kunci: string; label: string }> = [
  { kunci: 'dasbor',     label: 'Dasbor APD' },
  { kunci: 'matriks',    label: 'Matriks per jabatan' },
  { kunci: 'pekerja',    label: 'APD per pekerja' },
  { kunci: 'kepatuhan',  label: 'Kepatuhan' },
  { kunci: 'pemusnahan', label: 'Pemusnahan' },
  { kunci: 'barang',     label: 'Stok APD di gudang' },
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
