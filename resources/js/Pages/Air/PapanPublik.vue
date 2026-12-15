<script setup lang="ts">
/**
 * Papan status penirisan untuk layar ruang kendali dan pos pit (Update 84),
 * tanpa masuk. Memuat ulang tiap menit; kolam SIAGA dan WASPADA di atas,
 * lalu titik penaatan air limbah dengan pH dan debit terakhir serta hasil
 * uji laboratorium terakhir yang disetujui.
 */
import { Head, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted } from 'vue';
import BlankLayout from '../../Layouts/BlankLayout.vue';

defineOptions({ layout: BlankLayout });

type Kolam = {
  kode: string; nama: string; jenis: string; status: string; label: string; alasan: string[];
  terisi: number; volume: number; kapasitas: number; tampung: number | null;
  pompaSiap: number; pompaTerpasang: number; pompaRusak: number;
  catatan: { tanggal: string; hujan: number | null; level: number | null; keluar: number | null; ph: number | null } | null;
};
type Penaatan = {
  kode: string; nama: string | null; izin: { kode: string; label: string; boleh: boolean };
  ph: { nilai: number; tanggal: string; lampau: boolean } | null;
  debit: { nilai: number | null; maks: number | null; lampau: boolean } | null;
  uji: Array<{ kode: string | null; batas: string; nilai: number | null; tanggal: string | null; lampau: boolean }>;
};

const props = defineProps<{
  papan: { nama: string; perusahaan: string | null };
  baris: Kolam[];
  penaatan: Penaatan[];
  diperbarui: string;
}>();

let jam: ReturnType<typeof setInterval> | null = null;
onMounted(() => { jam = setInterval(() => router.reload({ preserveScroll: true } as any), 60_000); });
onBeforeUnmount(() => { if (jam) clearInterval(jam); });

const warna: Record<string, string> = {
  siaga: 'bg-red-600 border-red-400', waspada: 'bg-amber-500/80 border-amber-300', normal: 'bg-emerald-700/60 border-emerald-500',
};
const hitung = computed(() => ({
  siaga: props.baris.filter((b) => b.status === 'siaga').length,
  waspada: props.baris.filter((b) => b.status === 'waspada').length,
}));
const angka = (v: number | null | undefined, d = 1) => v === null || v === undefined ? '—' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);
const lebar = (v: number) => `${Math.min(100, Math.max(0, v))}%`;
</script>

<template>
  <Head :title="`Status penirisan · ${papan.nama}`" />

  <div class="min-h-screen bg-[#12161a] px-6 py-5 text-white">
    <header class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <p class="text-[12px] font-bold uppercase tracking-[.2em] text-sky-300/80">Status penirisan tambang<template v-if="papan.perusahaan"> · {{ papan.perusahaan }}</template></p>
        <h1 class="text-[28px] font-extrabold leading-tight">{{ papan.nama }}</h1>
      </div>
      <div class="text-right">
        <p class="text-[15px] font-bold">
          <span :class="hitung.siaga ? 'text-red-300' : 'text-white/70'">{{ hitung.siaga }} siaga</span>
          <span class="text-white/40"> · </span>
          <span :class="hitung.waspada ? 'text-amber-200' : 'text-white/70'">{{ hitung.waspada }} waspada</span>
        </p>
        <p class="text-[13px] text-white/60">Diperbarui {{ diperbarui }}</p>
      </div>
    </header>

    <div class="mt-5 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
      <article v-for="b in baris" :key="b.kode" class="rounded-2xl border-2 px-5 py-4" :class="warna[b.status] || 'bg-white/10 border-white/20'">
        <div class="flex items-start justify-between gap-2">
          <div>
            <p class="text-[20px] font-extrabold">{{ b.kode }}</p>
            <p class="text-[13px] text-white/80">{{ b.nama }} · {{ b.jenis }}</p>
          </div>
          <span class="text-[22px] font-black tracking-wide">{{ b.label }}</span>
        </div>
        <p v-if="b.alasan.length" class="mt-2 rounded-lg bg-black/30 px-3 py-2 text-[14px] font-bold">{{ b.alasan.join(' · ') }}</p>
        <div v-if="b.kapasitas > 0" class="mt-3">
          <div class="flex justify-between text-[13px] text-white/85">
            <span>Terisi <b>{{ b.terisi }}%</b></span>
            <span>{{ angka(b.volume, 0) }} / {{ angka(b.kapasitas, 0) }} m³</span>
          </div>
          <div class="mt-1 h-2.5 overflow-hidden rounded-full bg-black/30">
            <div class="h-full rounded-full bg-white/80" :style="{ width: lebar(b.terisi) }"></div>
          </div>
        </div>
        <p class="mt-2 text-[13px] text-white/85">
          <template v-if="b.tampung !== null">Sanggup menahan <b>{{ angka(b.tampung, 0) }} mm</b> hujan · </template>
          Pompa siap {{ angka(b.pompaSiap, 0) }} dari {{ angka(b.pompaTerpasang, 0) }} m³/jam<template v-if="b.pompaRusak"> · <b>{{ b.pompaRusak }} rusak</b></template>
        </p>
        <p class="mt-1 text-[12px] text-white/60">
          <template v-if="b.catatan">
            Catatan {{ b.catatan.tanggal }}: hujan {{ angka(b.catatan.hujan) }} mm · level {{ angka(b.catatan.level, 2) }} m · keluar {{ angka(b.catatan.keluar, 0) }} m³<template v-if="b.catatan.ph !== null"> · pH {{ angka(b.catatan.ph, 2) }}</template>
          </template>
          <template v-else>Belum ada catatan harian.</template>
        </p>
      </article>
      <p v-if="!baris.length" class="text-[15px] text-white/60">Tidak ada kolam aktif.</p>
    </div>

    <template v-if="penaatan.length">
      <h2 class="mt-7 text-[13px] font-bold uppercase tracking-[.2em] text-sky-300/80">Titik penaatan air limbah</h2>
      <div class="mt-3 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
        <article v-for="t in penaatan" :key="t.kode" class="rounded-2xl border-2 px-5 py-4" :class="t.izin.boleh ? 'border-white/20 bg-white/10' : 'border-red-400 bg-red-600'">
          <div class="flex items-start justify-between gap-2">
            <div>
              <p class="text-[20px] font-extrabold">{{ t.kode }}</p>
              <p v-if="t.nama" class="text-[13px] text-white/80">{{ t.nama }}</p>
            </div>
            <span class="text-[15px] font-black tracking-wide">{{ t.izin.boleh ? 'BOLEH BUANG' : 'TAHAN BUANG' }}</span>
          </div>
          <p class="mt-1 text-[12px] text-white/70">{{ t.izin.label }}</p>
          <p class="mt-2 text-[13px] text-white/85">
            <template v-if="t.ph">pH {{ t.ph.tanggal }}: <b :class="t.ph.lampau ? 'text-red-200' : ''">{{ angka(t.ph.nilai, 2) }}</b></template>
            <template v-else>pH harian belum tercatat</template>
            <template v-if="t.debit"> · debit keluar <b :class="t.debit.lampau ? 'text-red-200' : ''">{{ angka(t.debit.nilai, 0) }} m³</b><template v-if="t.debit.maks !== null"> (maks {{ angka(t.debit.maks, 0) }})</template></template>
          </p>
          <ul v-if="t.uji.length" class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-[12px]">
            <li v-for="u in t.uji" :key="`${t.kode}-${u.kode}`" :class="u.lampau ? 'font-bold text-red-200' : 'text-white/80'">
              {{ u.kode }}: {{ u.nilai === null ? 'belum diuji' : angka(u.nilai, 2) }}<span class="text-white/50"> ({{ u.batas }}{{ u.tanggal ? `, ${u.tanggal}` : '' }})</span>
            </li>
          </ul>
        </article>
      </div>
    </template>
  </div>
</template>
