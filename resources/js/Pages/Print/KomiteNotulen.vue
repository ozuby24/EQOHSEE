<script setup lang="ts">
/** Notulen rapat Komite KP. Selama belum disahkan, tanda DRAF dicetak di belakang isi. */
import { Head } from '@inertiajs/vue3';
import BlankLayout from '../../Layouts/BlankLayout.vue';
import PrintShell from '../../Components/PrintShell.vue';
import KopCetak from '../../Components/KopCetak.vue';

defineOptions({ layout: BlankLayout });

interface Tanda { peran: string; nama: string | null; jabatan: string | null; tanggal: string | null }

const props = defineProps<{
  dok?: Record<string, any> | null;
  draf: boolean;
  r: { kode: string; jenis: string; tanggal: string; tempat: string | null; agenda: string[]; pembahasan: string | null; kuorum: boolean | null };
  hadir: Array<{ nama: string; hadir: boolean; keterangan: string | null }>;
  keputusan: Array<{ id: number; uraian: string; pic: string; target: string | null; status: string }>;
  pengesahan: Tanda[];
  kembali?: string;
}>();
</script>

<template>
  <Head :title="'Notulen ' + props.r.kode" />
  <PrintShell :title="'Notulen ' + props.r.kode" :kembali="props.kembali">
    <section class="lembar relative bg-white p-5 print:p-0 text-[11.5px]">
      <div v-if="props.draf" aria-hidden="true" class="pointer-events-none absolute inset-0 flex items-center justify-center overflow-hidden">
        <span class="rotate-[-30deg] text-[120px] font-black tracking-widest text-stone-200/70 select-none">DRAF</span>
      </div>

      <KopCetak :dok="props.dok" />

      <div class="relative space-y-4">
        <table class="eq-reg-tabel">
          <tbody>
            <tr><td class="w-1/3 font-bold">Nomor rapat</td><td>{{ props.r.kode }}</td></tr>
            <tr><td class="font-bold">Jenis</td><td>{{ props.r.jenis }}</td></tr>
            <tr><td class="font-bold">Tanggal</td><td>{{ props.r.tanggal }}</td></tr>
            <tr><td class="font-bold">Tempat</td><td>{{ props.r.tempat || '—' }}</td></tr>
            <tr v-if="props.r.kuorum === false"><td class="font-bold">Kuorum</td><td>Tidak kuorum: anggota yang hadir tidak lebih dari separuh.</td></tr>
          </tbody>
        </table>

        <div>
          <h2 class="font-bold text-[13px] mb-1.5">Daftar hadir</h2>
          <table class="eq-reg-tabel">
            <thead><tr><th>Nama</th><th>Kehadiran</th><th>Keterangan</th></tr></thead>
            <tbody>
              <tr v-for="h in hadir" :key="h.nama"><td>{{ h.nama }}</td><td>{{ h.hadir ? 'Hadir' : 'Tidak hadir' }}</td><td>{{ h.keterangan || '—' }}</td></tr>
              <tr v-if="!hadir.length"><td colspan="3">Daftar hadir belum diisi.</td></tr>
            </tbody>
          </table>
        </div>

        <div>
          <h2 class="font-bold text-[13px] mb-1.5">Agenda</h2>
          <ol class="list-decimal pl-5">
            <li v-for="a in props.r.agenda" :key="a">{{ a }}</li>
          </ol>
        </div>

        <div>
          <h2 class="font-bold text-[13px] mb-1.5">Pembahasan</h2>
          <p class="whitespace-pre-line">{{ props.r.pembahasan || 'Belum diisi.' }}</p>
        </div>

        <div>
          <h2 class="font-bold text-[13px] mb-1.5">Keputusan</h2>
          <table class="eq-reg-tabel">
            <thead><tr><th>Keputusan</th><th>PIC</th><th>Target</th><th>Status</th></tr></thead>
            <tbody>
              <tr v-for="k in keputusan" :key="k.id"><td class="whitespace-pre-line">{{ k.uraian }}</td><td>{{ k.pic }}</td><td>{{ k.target || '—' }}</td><td>{{ k.status }}</td></tr>
              <tr v-if="!keputusan.length"><td colspan="4">Tidak ada keputusan.</td></tr>
            </tbody>
          </table>
        </div>

        <div class="break-inside-avoid-page">
          <h2 class="font-bold text-[13px] mb-1.5">Pengesahan</h2>
          <table class="eq-reg-tabel">
            <thead><tr><th v-for="t in props.pengesahan" :key="t.peran">{{ t.peran }}</th></tr></thead>
            <tbody>
              <tr>
                <td v-for="t in props.pengesahan" :key="t.peran" class="h-20 align-bottom text-center">
                  <div class="font-bold">{{ t.nama || '..........................' }}</div>
                  <div class="text-[10.5px] text-stone-500">{{ t.jabatan || ' ' }}</div>
                  <div class="text-[10.5px] text-stone-500">{{ t.tanggal ? 'Tanggal ' + t.tanggal : 'Tanggal ............' }}</div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>
  </PrintShell>
</template>
