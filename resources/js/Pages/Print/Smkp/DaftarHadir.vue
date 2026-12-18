<script setup lang="ts">
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import CetakLayout from '../../../Components/Smkp/CetakLayout.vue';
import Lembar from '../../../Components/Smkp/Lembar.vue';
import DataAuditi from '../../../Components/Smkp/DataAuditi.vue';
import type { KopDok, RingkasAudit } from '../../../smkp/types';
import BlankLayout from '../../../Layouts/BlankLayout.vue';

/* Lembar cetak di luar kerangka aplikasi (konvensi EQOHSEE: Pages/Print + BlankLayout). */
defineOptions({ layout: BlankLayout });


const props = defineProps<{
  audit: RingkasAudit;
  judul: string;
  hadir: Array<{ id: number; nama: string; jabatan: string | null; departemen: string | null; perusahaan: string | null }>;
  /** Dari Susunan Kegiatan Rencana Audit (App\Support\SmkpSusunan::infoRapat). */
  info: { tanggal: string; waktu: string; kegiatan: string; lokasi: string };
  dok: KopDok;
  kembali: string;
}>();

const PER = 16;
const lembar = computed(() => {
  const out: Array<typeof props.hadir> = [];
  for (let i = 0; i < props.hadir.length; i += PER) out.push(props.hadir.slice(i, i + PER));
  return out.length ? out : [[]];
});
</script>

<template>
  <Head :title="`Daftar Hadir ${judul}`" />
  <CetakLayout :judul="`Daftar Hadir ${judul}`" :kembali="kembali">
    <Lembar v-for="(bagian, h) in lembar" :key="h" :dok="dok" :halaman="h + 1" :dari="lembar.length">
      <template v-if="h === 0">
        <header class="text-center border-b border-slate-200 pb-4 mb-5">
          <h1 class="text-[15px] font-bold uppercase text-navy-900">Daftar Hadir {{ judul }}</h1>
          <p class="text-[12px] font-bold uppercase text-navy-900 mt-0.5">Audit Internal Sistem Manajemen Keselamatan Pertambangan</p>
        </header>
        <div class="mb-4"><DataAuditi :audit="audit" /></div>
        <table class="mb-5 w-full border border-slate-300 text-[12px]">
          <tbody>
            <tr class="border-b border-slate-300"><th class="w-32 bg-slate-50 px-3 py-1.5 text-left font-semibold text-slate-600">Tanggal</th><td class="px-3 py-1.5">{{ info.tanggal || '' }}<template v-if="info.waktu"> · {{ info.waktu }}</template></td></tr>
            <tr class="border-b border-slate-300"><th class="bg-slate-50 px-3 py-1.5 text-left font-semibold text-slate-600">Kegiatan</th><td class="px-3 py-1.5">{{ info.kegiatan }}</td></tr>
            <tr><th class="bg-slate-50 px-3 py-1.5 text-left font-semibold text-slate-600">Lokasi</th><td class="px-3 py-1.5">{{ info.lokasi }}</td></tr>
          </tbody>
        </table>
      </template>
      <table class="w-full">
        <thead><tr class="border-b-2 border-slate-300 text-left text-slate-500"><th class="py-2 w-10">No</th><th class="py-2">Nama</th><th class="py-2 w-32">Jabatan</th><th class="py-2 w-32">Departemen</th><th class="py-2 w-36">Perusahaan</th><th class="py-2 w-28">Tanda Tangan</th></tr></thead>
        <tbody>
          <tr v-for="(p, i) in bagian" :key="p.id" class="border-b border-slate-200">
            <td class="py-2.5 text-slate-400 tabular-nums">{{ h * PER + i + 1 }}</td><td class="py-2.5 font-semibold text-navy-900">{{ p.nama }}</td><td class="py-2.5">{{ p.jabatan || '—' }}</td><td class="py-2.5">{{ p.departemen || '—' }}</td><td class="py-2.5">{{ p.perusahaan || '—' }}</td>
            <td class="py-2.5"><div class="h-7 border-b border-dashed border-slate-300" /></td>
          </tr>
          <tr v-if="!bagian.length"><td colspan="6" class="py-10 text-center text-slate-400">Belum ada peserta tercatat.</td></tr>
        </tbody>
      </table>
    </Lembar>
  </CetakLayout>
</template>
