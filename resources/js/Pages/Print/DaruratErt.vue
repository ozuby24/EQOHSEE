<script setup lang="ts">
/**
 * Lembar cetak susunan dan program Tim Tanggap Darurat (dokumen SMKP
 * No 14): struktur komando dan tugasnya, regu beserta anggota dan
 * sertifikatnya, kontraktor mitra, zona dan Pos FAR, program latihan
 * tahun berjalan, dan kontak darurat.
 */
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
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
  struktur?: Array<{ jabatan: string; singkatan: string | null; lapis: string; nama: string | null; telepon: string | null; mitra: string | null; atasan: string | null; tugas: string[] }>;
  mitra?: Array<{ nama: string; pic: string | null; telepon: string | null; personel: number | null; perjanjian: string | null; berlaku: string | null }>;
  zona?: Array<{ kode: string; nama: string; km: string; pos: string | null; ambulans: string | null; pic: string | null; telepon: string | null }>;
  kembali?: string;
}>();

const daftarStruktur = computed(() => props.struktur ?? []);
const daftarMitra = computed(() => props.mitra ?? []);
</script>

<template>
  <Head title="Susunan Tim Tanggap Darurat" />
  <PrintShell title="Susunan dan Program Tim Tanggap Darurat" :kembali="props.kembali">
    <section class="lembar bg-white p-5 print:p-0 text-[11.5px]">
      <KopCetak :dok="props.dok" />

      <p v-if="props.utama" class="mb-3">Saluran darurat utama: <b>{{ props.utama }}</b></p>

      <h2 class="font-bold text-[13px] mb-2">A. Struktur Komando</h2>
      <table v-if="props.struktur?.length" class="eq-reg-tabel mb-4">
        <thead><tr><th class="w-8">No</th><th>Jabatan</th><th>Nama</th><th>Telepon</th><th>Melapor ke</th><th>Tugas utama</th></tr></thead>
        <tbody>
          <tr v-for="(p, i) in daftarStruktur" :key="i" class="break-inside-avoid">
            <td>{{ i + 1 }}</td>
            <td>{{ p.jabatan }}<template v-if="p.singkatan"> ({{ p.singkatan }})</template><template v-if="p.mitra"> · {{ p.mitra }}</template></td>
            <td>{{ p.nama || 'Belum diisi' }}</td>
            <td>{{ p.telepon || '—' }}</td>
            <td>{{ p.atasan || '—' }}</td>
            <td><ol class="list-decimal pl-4"><li v-for="(t, j) in p.tugas" :key="j">{{ t }}</li></ol></td>
          </tr>
        </tbody>
      </table>
      <p v-else class="text-stone-500 mb-4">Struktur komando belum disusun.</p>

      <h2 class="font-bold text-[13px] mb-2">B. Susunan Regu</h2>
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

      <template v-if="props.mitra?.length">
        <h2 class="font-bold text-[13px] mb-2">C. Kontraktor Mitra Siaga</h2>
        <table class="eq-reg-tabel mb-4">
          <thead><tr><th class="w-8">No</th><th>Perusahaan</th><th>PIC</th><th>Telepon</th><th>Personel</th><th>Perjanjian bantuan</th></tr></thead>
          <tbody>
            <tr v-for="(m, i) in daftarMitra" :key="i">
              <td>{{ i + 1 }}</td><td>{{ m.nama }}</td><td>{{ m.pic || '—' }}</td><td>{{ m.telepon || '—' }}</td><td>{{ m.personel ?? '—' }}</td>
              <td>{{ m.perjanjian || '—' }}<template v-if="m.berlaku"> sampai {{ m.berlaku }}</template></td>
            </tr>
          </tbody>
        </table>
      </template>

      <template v-if="props.zona?.length">
        <h2 class="font-bold text-[13px] mb-2">D. Zona dan Pos FAR</h2>
        <table class="eq-reg-tabel mb-4">
          <thead><tr><th>Zona</th><th>Rentang</th><th>Pos FAR</th><th>Ambulans</th><th>PIC</th></tr></thead>
          <tbody>
            <tr v-for="z in props.zona" :key="z.kode">
              <td>{{ z.kode }} · {{ z.nama }}</td><td>{{ z.km }}</td><td>{{ z.pos || '—' }}</td><td>{{ z.ambulans || '—' }}</td>
              <td>{{ z.pic || '—' }}<template v-if="z.telepon"> · {{ z.telepon }}</template></td>
            </tr>
          </tbody>
        </table>
      </template>

      <h2 class="font-bold text-[13px] mb-2">E. Program Latihan {{ props.tahun }}</h2>
      <table class="eq-reg-tabel mb-4">
        <thead><tr><th class="w-8">No</th><th>Tanggal</th><th>Kode</th><th>Skenario</th><th>Jenis</th><th>Status</th></tr></thead>
        <tbody>
          <tr v-for="(p, i) in program" :key="p.kode">
            <td>{{ i + 1 }}</td><td>{{ p.rencana }}</td><td>{{ p.kode }}</td><td>{{ p.skenario }}</td><td>{{ p.jenis }}</td><td>{{ p.labelStatus }}</td>
          </tr>
          <tr v-if="!props.program.length"><td colspan="6">Belum ada latihan direncanakan.</td></tr>
        </tbody>
      </table>

      <h2 class="font-bold text-[13px] mb-2">F. Kontak Darurat</h2>
      <table class="eq-reg-tabel">
        <thead><tr><th class="w-8">No</th><th>Nama</th><th>Jenis</th><th>Telepon</th><th>Waktu tempuh</th></tr></thead>
        <tbody>
          <tr v-for="(k, i) in kontak" :key="i">
            <td>{{ i + 1 }}</td><td>{{ k.nama }}</td><td>{{ k.jenis }}</td><td>{{ k.telepon }}</td><td>{{ k.tempuh !== null ? k.tempuh + ' menit' : '—' }}</td>
          </tr>
          <tr v-if="!props.kontak.length"><td colspan="5">Belum ada kontak.</td></tr>
        </tbody>
      </table>
    </section>
  </PrintShell>
</template>
