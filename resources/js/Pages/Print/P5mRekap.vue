<script setup lang="ts">
/** Rekap pelaksanaan P5M satu bulan: kepatuhan per regu dan daftar pertemuan. */
import { Head } from '@inertiajs/vue3';
import BlankLayout from '../../Layouts/BlankLayout.vue';
import PrintShell from '../../Components/PrintShell.vue';
import KopCetak from '../../Components/KopCetak.vue';

defineOptions({ layout: BlankLayout });

const props = defineProps<{
  dok?: Record<string, any> | null;
  labelBulan: string;
  regu: Array<{ id: number; nama: string; hariKerja: number; hariP5m: number; persen: number | null }>;
  p5m: Array<{ kode: string; tanggal: string; regu: string; topik: string; hadir: number; masukan: number }>;
  kembali?: string;
}>();
</script>

<template>
  <Head :title="'Rekap P5M ' + props.labelBulan" />
  <PrintShell :title="'Rekap P5M ' + props.labelBulan" :kembali="props.kembali">
    <section class="lembar bg-white p-5 print:p-0 text-[11.5px]">
      <KopCetak :dok="props.dok" />
      <p class="mb-3">Periode {{ props.labelBulan }}.</p>

      <h2 class="font-bold text-[13px] mb-2">A. Kepatuhan per regu</h2>
      <table class="eq-reg-tabel mb-4">
        <thead><tr><th>Regu</th><th>Hari kerja</th><th>Hari ada P5M</th><th>Kepatuhan</th></tr></thead>
        <tbody>
          <tr v-for="r in regu" :key="r.id"><td>{{ r.nama }}</td><td>{{ r.hariKerja }}</td><td>{{ r.hariP5m }}</td><td>{{ r.persen === null ? '—' : r.persen + '%' }}</td></tr>
          <tr v-if="!regu.length"><td colspan="4">Belum ada regu aktif.</td></tr>
        </tbody>
      </table>

      <h2 class="font-bold text-[13px] mb-2">B. Daftar P5M</h2>
      <table class="eq-reg-tabel">
        <thead><tr><th>Tanggal</th><th>Kode</th><th>Regu</th><th>Topik</th><th>Hadir</th><th>Masukan</th></tr></thead>
        <tbody>
          <tr v-for="p in p5m" :key="p.kode"><td>{{ p.tanggal }}</td><td>{{ p.kode }}</td><td>{{ p.regu }}</td><td>{{ p.topik }}</td><td>{{ p.hadir }}</td><td>{{ p.masukan }}</td></tr>
          <tr v-if="!p5m.length"><td colspan="6">Belum ada P5M pada periode ini.</td></tr>
        </tbody>
      </table>
    </section>
  </PrintShell>
</template>
