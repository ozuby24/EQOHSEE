<script setup lang="ts">
/**
 * Lembar cetak susunan dan program Tim Tanggap Darurat (dokumen SMKP
 * No 14): regu beserta anggota dan sertifikatnya, program latihan tahun
 * berjalan, dan kontak darurat.
 */
import { Head } from '@inertiajs/vue3';
import BlankLayout from '../../Layouts/BlankLayout.vue';
import PrintShell from '../../Components/PrintShell.vue';
import KopCetak from '../../Components/KopCetak.vue';

defineOptions({ layout: BlankLayout });

interface Anggota { nama: string; jabatan: string | null; telepon: string | null; pimpinan: boolean; sertifikat: string | null; berlaku: string | null; siap: boolean }
interface Regu { nama: string; peran: string; shift: string | null; tugas: string | null; anggota: Anggota[] }

const props = defineProps<{
  dok?: Record<string, any> | null;
  tahun: number;
  tim: Regu[];
  program: Array<{ kode: string; jenis: string; skenario: string; rencana: string | null; labelStatus: string }>;
  kontak: Array<{ nama: string; jenis: string; telepon: string; tempuh: number | null }>;
  utama: string | null;
  kembali?: string;
}>();
</script>

<template>
  <Head title="Susunan Tim Tanggap Darurat" />
  <PrintShell title="Susunan dan Program Tim Tanggap Darurat" :kembali="props.kembali">
    <section class="lembar bg-white p-5 print:p-0 text-[11.5px]">
      <KopCetak :dok="props.dok" />

      <p v-if="props.utama" class="mb-3">Saluran darurat utama: <b>{{ props.utama }}</b></p>

      <h2 class="font-bold text-[13px] mb-2">A. Susunan Tim</h2>
      <div v-for="t in props.tim" :key="t.nama" class="mb-4 break-inside-avoid-page">
        <div class="font-bold">{{ t.nama }} · {{ t.peran }}<template v-if="t.shift"> · Shift {{ t.shift }}</template></div>
        <p v-if="t.tugas" class="whitespace-pre-line text-stone-600 mb-1">{{ t.tugas }}</p>
        <table class="eq-reg-tabel">
          <thead>
            <tr><th class="w-8">No</th><th>Nama</th><th>Jabatan</th><th>Telepon</th><th>Sertifikat</th><th>Berlaku sampai</th></tr>
          </thead>
          <tbody>
            <tr v-for="(a, i) in t.anggota" :key="i">
              <td>{{ i + 1 }}</td>
              <td>{{ a.nama }}<template v-if="a.pimpinan"> (pimpinan)</template></td>
              <td>{{ a.jabatan || '—' }}</td>
              <td>{{ a.telepon || '—' }}</td>
              <td>{{ a.sertifikat || 'Belum dicatat' }}</td>
              <td>{{ a.berlaku || '—' }}<template v-if="!a.siap"> (tidak berlaku)</template></td>
            </tr>
            <tr v-if="!t.anggota.length"><td colspan="6">Belum ada anggota.</td></tr>
          </tbody>
        </table>
      </div>
      <p v-if="!props.tim.length" class="text-stone-500 mb-4">Belum ada regu.</p>

      <h2 class="font-bold text-[13px] mb-2">B. Program Latihan {{ props.tahun }}</h2>
      <table class="eq-reg-tabel mb-4">
        <thead><tr><th class="w-8">No</th><th>Tanggal</th><th>Kode</th><th>Skenario</th><th>Jenis</th><th>Status</th></tr></thead>
        <tbody>
          <tr v-for="(p, i) in props.program" :key="p.kode">
            <td>{{ i + 1 }}</td><td>{{ p.rencana }}</td><td>{{ p.kode }}</td><td>{{ p.skenario }}</td><td>{{ p.jenis }}</td><td>{{ p.labelStatus }}</td>
          </tr>
          <tr v-if="!props.program.length"><td colspan="6">Belum ada latihan direncanakan.</td></tr>
        </tbody>
      </table>

      <h2 class="font-bold text-[13px] mb-2">C. Kontak Darurat</h2>
      <table class="eq-reg-tabel">
        <thead><tr><th class="w-8">No</th><th>Nama</th><th>Jenis</th><th>Telepon</th><th>Waktu tempuh</th></tr></thead>
        <tbody>
          <tr v-for="(k, i) in props.kontak" :key="i">
            <td>{{ i + 1 }}</td><td>{{ k.nama }}</td><td>{{ k.jenis }}</td><td>{{ k.telepon }}</td><td>{{ k.tempuh !== null ? k.tempuh + ' menit' : '—' }}</td>
          </tr>
          <tr v-if="!props.kontak.length"><td colspan="5">Belum ada kontak.</td></tr>
        </tbody>
      </table>
    </section>
  </PrintShell>
</template>
