<script setup lang="ts">
/** Struktur dan program Komite Keselamatan Pertambangan (dokumen SMKP No 13). */
import { Head } from '@inertiajs/vue3';
import BlankLayout from '../../Layouts/BlankLayout.vue';
import PrintShell from '../../Components/PrintShell.vue';
import KopCetak from '../../Components/KopCetak.vue';

defineOptions({ layout: BlankLayout });

const props = defineProps<{
  dok?: Record<string, any> | null;
  tahun: number;
  anggota: Array<{ nama: string; peran: string; unsur: string; jabatan: string | null; sk: string | null; masa: string }>;
  program: Array<{ kode: string; jenis: string; rencana: string; tempat: string | null; labelStatus: string }>;
  kembali?: string;
}>();
</script>

<template>
  <Head title="Struktur dan Program Komite KP" />
  <PrintShell title="Struktur dan Program Komite Keselamatan Pertambangan" :kembali="props.kembali">
    <section class="lembar bg-white p-5 print:p-0 text-[11.5px]">
      <KopCetak :dok="props.dok" />

      <h2 class="font-bold text-[13px] mb-2">A. Susunan Komite</h2>
      <table class="eq-reg-tabel mb-4">
        <thead><tr><th>Peran</th><th>Nama</th><th>Unsur</th><th>Jabatan</th><th>Masa jabatan</th><th>SK</th></tr></thead>
        <tbody>
          <tr v-for="a in anggota" :key="a.nama + a.peran">
            <td>{{ a.peran }}</td><td>{{ a.nama }}</td><td>{{ a.unsur }}</td><td>{{ a.jabatan || '—' }}</td><td>{{ a.masa }}</td><td>{{ a.sk || '—' }}</td>
          </tr>
          <tr v-if="!anggota.length"><td colspan="6">Belum ada anggota komite aktif.</td></tr>
        </tbody>
      </table>

      <h2 class="font-bold text-[13px] mb-2">B. Program Rapat {{ props.tahun }}</h2>
      <table class="eq-reg-tabel">
        <thead><tr><th>Tanggal</th><th>Kode</th><th>Jenis</th><th>Tempat</th><th>Status</th></tr></thead>
        <tbody>
          <tr v-for="r in program" :key="r.kode">
            <td>{{ r.rencana }}</td><td>{{ r.kode }}</td><td>{{ r.jenis }}</td><td>{{ r.tempat || '—' }}</td><td>{{ r.labelStatus }}</td>
          </tr>
          <tr v-if="!program.length"><td colspan="5">Belum ada rapat terjadwal.</td></tr>
        </tbody>
      </table>
    </section>
  </PrintShell>
</template>
