<script setup lang="ts">
/**
 * Panduan medis golden time: kategori triase P1 sampai P4, matriks
 * kondisi darurat dengan tindakan awalnya, alur respon lima tahap,
 * format laporan ETHANE, dan kriteria rujukan.
 *
 * Isinya panduan umum pertolongan pertama untuk dibaca cepat di
 * lapangan. Tindakan dilakukan sesuai kompetensi penolong dan protokol
 * medis perusahaan; halaman ini tidak menggantikan arahan tenaga medis.
 */
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

interface Kondisi { no: number; nama: string; golden: string; tindakan: string; prioritas: string[]; catatan: string }
interface Triase { label: string; warna: string; respon: string; contoh: string }

const props = defineProps<{
  judul: string;
  subjudul: string;
  triase: Record<string, Triase>;
  kondisi: Kondisi[];
  ethane: Array<{ kunci: string; medan: string; judul: string; uraian: string }>;
  alur: Array<{ judul: string; sub: string; uraian: string }>;
  prinsip: string[];
  kriteria: { berat: string[]; ringan: string[] };
  kesadaran: Record<string, string>;
  tautan: { dasbor: string; aktivasi: string; zona: string };
}>();

const saring = ref('');
const cari = ref('');
const urutTriase = ['P1', 'P2', 'P3', 'P4'];
const kartuTriase = computed(() => urutTriase.map((k) => ({ kode: k, ...props.triase[k] })));
const daftarKesadaran = computed(() => Object.values(props.kesadaran));

const tampil = computed(() => {
  const q = cari.value.trim().toLowerCase();
  return props.kondisi.filter((k) =>
    (!saring.value || k.prioritas.includes(saring.value) || (saring.value === 'lain' && !k.prioritas.length))
    && (!q || (k.nama + ' ' + k.tindakan).toLowerCase().includes(q)));
});

const nada: Record<string, { pita: string; lembut: string; teks: string }> = {
  red:     { pita: 'bg-red-600',     lembut: 'bg-red-50 border-red-100',         teks: 'text-red-700' },
  orange:  { pita: 'bg-orange-500',  lembut: 'bg-orange-50 border-orange-200',   teks: 'text-orange-700' },
  amber:   { pita: 'bg-amber-400',   lembut: 'bg-amber-50 border-amber-100',     teks: 'text-amber-700' },
  emerald: { pita: 'bg-emerald-500', lembut: 'bg-emerald-50 border-emerald-100', teks: 'text-emerald-700' },
};
const nadaChip: Record<string, string> = {
  P1: 'bg-red-600 text-white', P2: 'bg-orange-500 text-white', P3: 'bg-amber-400 text-amber-950', P4: 'bg-emerald-500 text-white',
};

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100';
const label = 'block text-[11px] font-bold text-stone-500 mb-1';
const isian = 'ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[12.5px] transition';
const chip = 'text-[9.5px] font-bold uppercase tracking-wide px-2 py-0.5 rounded';
</script>

<template>
  <Head :title="judul" />

  <div class="space-y-5">
    <div class="flex flex-wrap gap-3">
      <Link :href="tautan.dasbor" class="text-[12px] font-bold text-stone-500 hover:underline">Kembali ke dasbor</Link>
      <Link :href="tautan.aktivasi" class="text-[12px] font-bold text-stone-500 hover:underline">Aktivasi dan ECC</Link>
      <Link :href="tautan.zona" class="text-[12px] font-bold text-stone-500 hover:underline">Zona dan faskes rujukan</Link>
    </div>

    <section class="rounded-2xl border border-amber-100 bg-amber-50 px-4 py-3 text-[12.5px] text-amber-700">
      <b>Sebelum menolong, 3A:</b> {{ prinsip.join(', ') }}. Panduan ini ringkasan pertolongan pertama; lakukan sesuai kompetensi dan protokol medis perusahaan.
    </section>

    <section>
      <h3 class="text-[13.5px] font-bold text-cam-ink mb-2">Kategori triase</h3>
      <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <button v-for="t in kartuTriase" :key="t.kode" type="button"
          :class="['text-left rounded-2xl border p-4 transition', nada[t.warna]?.lembut, saring === t.kode ? 'ring-2 ring-stone-400' : '']"
          @click="saring = saring === t.kode ? '' : t.kode">
          <div class="flex items-center gap-2">
            <span :class="['rounded-lg px-2.5 py-1 text-[14px] font-extrabold', nadaChip[t.kode]]">{{ t.kode }}</span>
            <span :class="['text-[12.5px] font-bold', nada[t.warna]?.teks]">{{ t.label }}</span>
          </div>
          <p class="mt-2 text-[12px] text-stone-600">{{ t.respon }}</p>
          <p class="mt-1 text-[11.5px] text-stone-500">Contoh: {{ t.contoh }}</p>
        </button>
      </div>
    </section>

    <section :class="kartu" class="p-5 space-y-3">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <h3 class="text-[13.5px] font-bold text-cam-ink">Kondisi darurat dan tindakan awal</h3>
        <div class="flex flex-wrap gap-3">
          <label class="min-w-[150px]"><span :class="label">Prioritas</span>
            <select v-model="saring" :class="isian">
              <option value="">Semua kondisi</option>
              <option v-for="k in urutTriase" :key="k" :value="k">{{ k }}</option>
              <option value="lain">Sesuai kondisi korban</option>
            </select>
          </label>
          <label class="min-w-[200px]"><span :class="label">Cari</span>
            <input v-model="cari" :class="isian" placeholder="Contoh: perdarahan">
          </label>
        </div>
      </div>
      <div class="grid gap-3 md:grid-cols-2">
        <article v-for="k in tampil" :key="k.no" class="rounded-xl border border-stone-100 p-3.5">
          <div class="flex flex-wrap items-center gap-1.5">
            <span class="text-[11px] font-bold text-stone-400">{{ k.no }}</span>
            <span class="text-[13px] font-bold text-cam-ink">{{ k.nama }}</span>
            <span v-for="p in k.prioritas" :key="p" :class="[chip, nadaChip[p]]">{{ p }}</span>
            <span v-if="!k.prioritas.length" :class="chip" class="bg-stone-100 text-stone-600">Sesuai kondisi</span>
          </div>
          <p class="mt-1.5 text-[12px] text-red-700"><b>Golden time:</b> {{ k.golden }}</p>
          <p class="mt-1 text-[12px] text-stone-600"><b>Tindakan:</b> {{ k.tindakan }}</p>
          <p class="mt-1 text-[11.5px] text-stone-500">{{ k.catatan }}</p>
        </article>
      </div>
      <p v-if="!tampil.length" class="text-[12px] text-stone-400">Tidak ada kondisi yang cocok.</p>
    </section>

    <div class="grid gap-5 lg:grid-cols-2">
      <section :class="kartu" class="p-5">
        <h3 class="text-[13.5px] font-bold text-cam-ink mb-3">Alur respon</h3>
        <ol class="space-y-3">
          <li v-for="(a, i) in alur" :key="i" class="flex gap-3">
            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-red-600 text-[12px] font-bold text-white">{{ i + 1 }}</span>
            <div>
              <div class="text-[12.5px] font-bold text-cam-ink">{{ a.judul }} <span class="font-normal text-stone-400">· {{ a.sub }}</span></div>
              <p class="text-[12px] text-stone-600">{{ a.uraian }}</p>
            </div>
          </li>
        </ol>
      </section>

      <section :class="kartu" class="p-5">
        <h3 class="text-[13.5px] font-bold text-cam-ink mb-3">Laporan cepat ETHANE</h3>
        <ul class="space-y-2">
          <li v-for="(e, i) in ethane" :key="i" class="flex gap-3">
            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-stone-100 text-[13px] font-extrabold text-red-700">{{ e.kunci }}</span>
            <div>
              <div class="text-[12.5px] font-bold text-cam-ink">{{ e.judul }}</div>
              <p class="text-[12px] text-stone-600">{{ e.uraian }}</p>
            </div>
          </li>
        </ul>
      </section>

      <section :class="kartu" class="p-5">
        <h3 class="text-[13.5px] font-bold text-cam-ink mb-3">Kriteria rujukan</h3>
        <div class="text-[12px] font-bold text-red-700">Cedera berat, ke rumah sakit rujukan</div>
        <ul class="mt-1 mb-3 list-disc pl-4 space-y-0.5 text-[12px] text-stone-600">
          <li v-for="(k, i) in kriteria.berat" :key="i">{{ k }}</li>
        </ul>
        <div class="text-[12px] font-bold text-emerald-700">Cedera ringan, ke klinik atau Pos FAR</div>
        <ul class="mt-1 list-disc pl-4 space-y-0.5 text-[12px] text-stone-600">
          <li v-for="(k, i) in kriteria.ringan" :key="i">{{ k }}</li>
        </ul>
      </section>

      <section :class="kartu" class="p-5">
        <h3 class="text-[13.5px] font-bold text-cam-ink mb-3">Tingkat kesadaran AVPU</h3>
        <ul class="space-y-1 text-[12.5px] text-stone-600">
          <li v-for="(k, i) in daftarKesadaran" :key="i">{{ k }}</li>
        </ul>
      </section>
    </div>
  </div>
</template>
