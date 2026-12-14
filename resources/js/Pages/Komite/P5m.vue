<script setup lang="ts">
/**
 * Riwayat P5M satu bulan beserta kepatuhan per regu.
 */
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

interface Regu { id: number; nama: string; hariKerja: number; hariP5m: number; persen: number | null }
interface Baris {
  id: number; kode: string; tanggal: string; shift: string | null; regu: string | null; topik: string;
  hadir: number; dariRegu: number | null; pemimpin: string | null; masukan: number; url: string;
}

const props = defineProps<{
  judul: string;
  subjudul: string;
  bulan: string;
  labelBulan: string;
  regu: Regu[];
  p5m: Baris[];
  tautan: { daftar: string; baru: string; cetak: string; dasbor: string };
}>();

const pilihan = ref(props.bulan);
function pindah() {
  router.get(props.tautan.daftar, { bulan: pilihan.value }, { preserveState: true, replace: true });
}

const warna = (p: number | null) => (p === null ? '#9AA3AE' : p >= 90 ? '#16A34A' : p >= 70 ? '#D97706' : '#DC2626');
</script>

<template>
  <Head :title="judul" />

  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <Link :href="tautan.dasbor" class="text-[12px] font-bold text-stone-500 hover:underline">Kembali ke dasbor</Link>
      <div class="flex flex-wrap items-center gap-2">
        <input v-model="pilihan" type="month" aria-label="Bulan" class="ring-focus rounded-xl border border-stone-200 px-3.5 py-2.5 text-[12.5px] font-semibold text-stone-600" @change="pindah">
        <a :href="tautan.cetak" target="_blank" rel="noopener" class="rounded-xl border border-stone-200 px-4 py-2.5 text-[12.5px] font-bold text-stone-600 hover:bg-stone-50">Cetak rekap</a>
        <Link :href="tautan.baru" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold hover:brightness-105 transition">+ Catat P5M</Link>
      </div>
    </div>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h2 class="text-[13.5px] font-bold text-cam-ink mb-3">Kepatuhan per regu, {{ labelBulan }}</h2>
      <table v-if="regu.length" class="w-full text-[12px]">
        <thead>
          <tr class="text-left text-stone-400 text-[11px]"><th class="py-1.5">Regu</th><th>Hari kerja</th><th>Hari ada P5M</th><th>Kepatuhan</th></tr>
        </thead>
        <tbody>
          <tr v-for="r in regu" :key="r.id" class="border-t border-stone-100">
            <td class="py-2 font-bold text-cam-ink">{{ r.nama }}</td>
            <td>{{ r.hariKerja }}</td>
            <td>{{ r.hariP5m }}</td>
            <td class="font-bold" :style="{ color: warna(r.persen) }">{{ r.persen === null ? '—' : r.persen + '%' }}</td>
          </tr>
        </tbody>
      </table>
      <p v-else class="text-[12px] text-stone-400">Belum ada regu aktif di HRIS.</p>
    </section>

    <div class="space-y-2.5">
      <Link v-for="p in p5m" :key="p.id" :href="p.url"
            class="block bg-white rounded-2xl shadow-card border border-stone-100 p-4 hover:border-cam-lime/40 transition">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div class="min-w-0">
            <div class="text-[11.5px] font-bold text-stone-500 num">{{ p.kode }} · {{ p.tanggal }}<template v-if="p.shift"> · {{ p.shift }}</template></div>
            <div class="text-[13px] font-bold text-cam-ink mt-0.5">{{ p.topik }}</div>
            <div class="text-[11px] text-stone-400">{{ p.regu ?? 'Regu tidak dicatat' }} · dipimpin {{ p.pemimpin ?? '—' }}</div>
          </div>
          <div class="shrink-0 text-right text-[11.5px] text-stone-500">
            <div>{{ p.hadir }}<template v-if="p.dariRegu"> dari {{ p.dariRegu }}</template> hadir</div>
            <div v-if="p.masukan">{{ p.masukan }} masukan</div>
          </div>
        </div>
      </Link>
      <div v-if="!p5m.length" class="bg-white rounded-2xl border border-dashed border-stone-200 p-10 text-center text-[13px] text-stone-400">
        Belum ada P5M di {{ labelBulan }}.
      </div>
    </div>
  </div>
</template>
