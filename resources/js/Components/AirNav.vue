<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

/**
 * Bilah pindah antar halaman Air & Penirisan (Update 84).
 *
 * Tautannya dikirim server (AirLimbahController::tautanNav), bukan jalur
 * yang ditulis tangan, supaya ikut berubah bila rutenya berubah.
 */
defineProps<{
  tautan: Record<string, string | null>;
  aktif: 'limbah' | 'laporanLimbah' | 'papan';
}>();

const BUTIR: Array<{ kunci: string; label: string }> = [
  { kunci: 'dashboard',     label: 'Ringkasan' },
  { kunci: 'catatan',       label: 'Catatan Harian' },
  { kunci: 'kolam',         label: 'Kolam & Pompa' },
  { kunci: 'limbah',        label: 'Titik Penaatan' },
  { kunci: 'laporanLimbah', label: 'Pelampauan & Laporan' },
  { kunci: 'papan',         label: 'Papan Status' },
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
