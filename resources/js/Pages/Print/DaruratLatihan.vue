<script setup lang="ts">
/**
 * Laporan latihan tanggap darurat, rekaman simulasi untuk dokumen SMKP
 * No 21. Selama belum disahkan, tanda DRAF dicetak di belakang isi.
 */
import { Head } from '@inertiajs/vue3';
import BlankLayout from '../../Layouts/BlankLayout.vue';
import PrintShell from '../../Components/PrintShell.vue';
import KopCetak from '../../Components/KopCetak.vue';

defineOptions({ layout: BlankLayout });

interface Tanda { peran: string; nama: string | null; jabatan: string | null; tanggal: string | null }

const props = defineProps<{
  dok?: Record<string, any> | null;
  draf: boolean;
  l: {
    kode: string; skenario: string; jenis: string; tanggal: string; lokasi: string | null; peserta: number | null; hadir: number | null;
    alarm: string | null; kumpul: string | null; hitung: string | null; durasiKumpul: string; durasiHitung: string;
    target: number | null; pengamat: string | null; ringkasan: string | null; nilai: number | null;
  };
  temuan: Array<{ uraian: string; tingkat: string; status: string | null; target: string | null }>;
  pengesahan: Tanda[];
  kembali?: string;
}>();

const baris = [
  ['Nomor latihan', props.l.kode], ['Skenario', props.l.skenario], ['Jenis latihan', props.l.jenis],
  ['Tanggal', props.l.tanggal], ['Lokasi', props.l.lokasi || '—'],
  ['Peserta / hadir di titik kumpul', `${props.l.peserta ?? '—'} / ${props.l.hadir ?? '—'}`],
  ['Alarm / tiba di titik kumpul / hitung selesai', `${props.l.alarm ?? '—'} / ${props.l.kumpul ?? '—'} / ${props.l.hitung ?? '—'}`],
  ['Durasi evakuasi', `${props.l.durasiKumpul}${props.l.target ? ` (target ${props.l.target} menit)` : ''}`],
  ['Durasi sampai hitung orang selesai', props.l.durasiHitung],
  ['Pengamat', props.l.pengamat || '—'], ['Nilai', props.l.nilai !== null ? String(props.l.nilai) : '—'],
];
</script>

<template>
  <Head :title="'Laporan Latihan ' + props.l.kode" />
  <PrintShell :title="'Laporan Latihan ' + props.l.kode" :kembali="props.kembali">
    <section class="lembar relative bg-white p-5 print:p-0 text-[11.5px]">
      <div v-if="props.draf" aria-hidden="true" class="pointer-events-none absolute inset-0 flex items-center justify-center overflow-hidden">
        <span class="rotate-[-30deg] text-[120px] font-black tracking-widest text-stone-200/70 select-none">DRAF</span>
      </div>

      <KopCetak :dok="props.dok" />

      <p v-if="props.draf" class="relative mb-3 rounded border border-amber-300 bg-amber-50 px-3 py-1.5 text-[11px] text-amber-800">
        Laporan belum disahkan.
      </p>

      <div class="relative space-y-4">
        <table class="eq-reg-tabel">
          <tbody>
            <tr v-for="b in baris" :key="b[0]"><td class="w-1/3 font-bold">{{ b[0] }}</td><td>{{ b[1] }}</td></tr>
          </tbody>
        </table>

        <div>
          <h2 class="font-bold text-[13px] mb-1.5">Ringkasan evaluasi</h2>
          <p class="whitespace-pre-line">{{ props.l.ringkasan || 'Belum diisi.' }}</p>
        </div>

        <div>
          <h2 class="font-bold text-[13px] mb-1.5">Temuan dan tindak lanjut</h2>
          <table class="eq-reg-tabel">
            <thead><tr><th class="w-8">No</th><th>Temuan</th><th>Tingkat</th><th>Status tindak lanjut</th><th>Target</th></tr></thead>
            <tbody>
              <tr v-for="(t, i) in props.temuan" :key="i">
                <td>{{ i + 1 }}</td><td class="whitespace-pre-line">{{ t.uraian }}</td><td>{{ t.tingkat }}</td><td>{{ t.status || '—' }}</td><td>{{ t.target || '—' }}</td>
              </tr>
              <tr v-if="!props.temuan.length"><td colspan="5">Tidak ada temuan.</td></tr>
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
