<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * Bilah pindah antar halaman modul Angkutan.
 *
 * Digambar dari tautan yang dikirim server. Halaman keluarga jalan dan
 * lalu lintas (jalan, inspeksi, kecepatan, pelanggaran, papan) berbagi
 * satu pil di baris utama dan mendapat baris kedua, supaya baris utama
 * tidak memanjang setiap kali modul bertambah halaman.
 */
const props = defineProps<{
  tautan: Record<string, string>;
  aktif: string;
}>();

const UTAMA: Array<{ kunci: string; label: string }> = [
  { kunci: 'dashboard', label: 'Ringkasan' },
  { kunci: 'regu', label: 'Regu Angkut' },
  { kunci: 'muatan', label: 'Penimbangan' },
  { kunci: 'armada', label: 'Armada' },
  { kunci: 'kesiapan', label: 'Kesiapan & Kelelahan' },
  { kunci: 'jalan', label: 'Jalan & Lalu Lintas' },
];

const JALAN: Array<{ kunci: string; label: string }> = [
  { kunci: 'jalan', label: 'Jalan Tambang' },
  { kunci: 'inspeksi', label: 'Inspeksi Jalan' },
  { kunci: 'kecepatan', label: 'Survei Kecepatan' },
  { kunci: 'pelanggaran', label: 'Pelanggaran' },
  { kunci: 'papan', label: 'Papan Status (QR)' },
];

const keluargaJalan = computed(() => JALAN.some((b) => b.kunci === props.aktif));
const utamaAktif = computed(() => (keluargaJalan.value ? 'jalan' : props.aktif));
</script>

<template>
  <div class="space-y-2">
    <nav class="flex flex-wrap items-center gap-2" aria-label="Halaman Angkutan">
      <template v-for="b in UTAMA" :key="b.kunci">
        <Link v-if="tautan[b.kunci]" :href="tautan[b.kunci]" class="rounded-full px-4 py-2 text-[11px] font-bold"
              :class="utamaAktif === b.kunci ? 'bg-cam-ink text-white' : 'bg-white text-stone-500 border border-stone-200'">{{ b.label }}</Link>
      </template>
      <slot />
    </nav>
    <nav v-if="keluargaJalan" class="flex flex-wrap gap-1.5" aria-label="Jalan dan lalu lintas">
      <template v-for="b in JALAN" :key="b.kunci">
        <Link v-if="tautan[b.kunci]" :href="tautan[b.kunci]" class="rounded-full px-3 py-1.5 text-[10.5px] font-bold"
              :class="aktif === b.kunci ? 'bg-cam-orange text-white' : 'bg-white text-stone-600 border border-stone-200'">{{ b.label }}</Link>
      </template>
    </nav>
  </div>
</template>
