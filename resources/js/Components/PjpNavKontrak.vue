<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

/**
 * Bilah halaman satu kontrak CSMS (Update 80): ringkasan dan syarat
 * pra-kerja, inspeksi lapangan, kinerja K3 bulanan, dan evaluasi akhir.
 * Tautannya dikirim server (PjpKontrakController::tautanKontrak), sama
 * seperti PjpNav.
 */
defineProps<{
  tautan: Record<string, string>;
  aktif: 'detail' | 'inspeksi' | 'kinerja' | 'evaluasi';
}>();

const BUTIR: Array<{ kunci: 'detail' | 'inspeksi' | 'kinerja' | 'evaluasi'; tautan: string; label: string }> = [
  { kunci: 'detail',   tautan: 'kontrakDetail',   label: 'Ringkasan & syarat' },
  { kunci: 'inspeksi', tautan: 'kontrakInspeksi', label: 'Inspeksi lapangan' },
  { kunci: 'kinerja',  tautan: 'kontrakKinerja',  label: 'Kinerja bulanan' },
  { kunci: 'evaluasi', tautan: 'kontrakEvaluasi', label: 'Evaluasi akhir' },
];
</script>

<template>
  <nav class="flex flex-wrap gap-1 rounded-2xl border border-stone-100 bg-white p-1" aria-label="Halaman kontrak">
    <Link
      v-for="b in BUTIR.filter((x) => tautan[x.tautan])"
      :key="b.kunci"
      :href="tautan[b.tautan]"
      class="rounded-xl px-3.5 py-2 text-[11.5px] font-bold"
      :class="aktif === b.kunci ? 'bg-cam-lime text-cam-ink' : 'text-stone-500 hover:text-cam-ink'"
      :aria-current="aktif === b.kunci ? 'page' : undefined"
    >{{ b.label }}</Link>
  </nav>
</template>
