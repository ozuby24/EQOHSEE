<script setup lang="ts">
/**
 * Papan status jalan tambang untuk layar pos dan dispatch (Update 78),
 * tanpa masuk. Memuat ulang tiap menit; ruas yang ditutup dan dibatasi
 * di atas.
 */
import { Head, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted } from 'vue';
import BlankLayout from '../../Layouts/BlankLayout.vue';

defineOptions({ layout: BlankLayout });

const props = defineProps<{
  papan: { nama: string; perusahaan: string | null };
  baris: Array<{
    kode: string; nama: string; status: string; alasan: string | null; sejak: string | null;
    batas: number | null; inspeksi: string | null; v85: number | null;
  }>;
  diperbarui: string;
}>();

let jam: ReturnType<typeof setInterval> | null = null;
onMounted(() => { jam = setInterval(() => router.reload({ preserveScroll: true } as any), 60_000); });
onBeforeUnmount(() => { if (jam) clearInterval(jam); });

const warna: Record<string, string> = {
  tutup: 'bg-red-600 border-red-400', terbatas: 'bg-amber-500/80 border-amber-300', buka: 'bg-emerald-700/60 border-emerald-500',
};
const label: Record<string, string> = { tutup: 'TUTUP', terbatas: 'TERBATAS', buka: 'BUKA' };
const hitung = computed(() => ({
  tutup: props.baris.filter((b) => b.status === 'tutup').length,
  terbatas: props.baris.filter((b) => b.status === 'terbatas').length,
}));
const angka = (v: number) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 }).format(v);
</script>

<template>
  <Head :title="`Status jalan · ${papan.nama}`" />

  <div class="min-h-screen bg-[#12161a] text-white px-6 py-5">
    <header class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <p class="text-[12px] font-bold uppercase tracking-[.2em] text-amber-300/80">Status jalan tambang<template v-if="papan.perusahaan"> · {{ papan.perusahaan }}</template></p>
        <h1 class="text-[28px] font-extrabold leading-tight">{{ papan.nama }}</h1>
      </div>
      <div class="text-right">
        <p class="text-[15px] font-bold">
          <span :class="hitung.tutup ? 'text-red-300' : 'text-white/70'">{{ hitung.tutup }} tutup</span>
          <span class="text-white/40"> · </span>
          <span :class="hitung.terbatas ? 'text-amber-200' : 'text-white/70'">{{ hitung.terbatas }} terbatas</span>
        </p>
        <p class="text-[13px] text-white/60">Diperbarui {{ diperbarui }}</p>
      </div>
    </header>

    <div class="mt-5 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
      <article v-for="b in baris" :key="b.kode" class="rounded-2xl border-2 px-5 py-4" :class="warna[b.status] || 'bg-white/10 border-white/20'">
        <div class="flex items-start justify-between gap-2">
          <div>
            <p class="text-[20px] font-extrabold">{{ b.kode }}</p>
            <p class="text-[13px] text-white/80">{{ b.nama }}</p>
          </div>
          <span class="text-[22px] font-black tracking-wide">{{ label[b.status] || b.status }}</span>
        </div>
        <p v-if="b.alasan" class="mt-2 rounded-lg bg-black/30 px-3 py-2 text-[14px] font-bold">{{ b.alasan }}</p>
        <p v-if="b.sejak && b.status !== 'buka'" class="mt-1 text-[12px] text-white/70">Sejak {{ b.sejak }}</p>
        <p class="mt-2 text-[13px] text-white/85">
          Batas kecepatan {{ b.batas ? `${b.batas} km/jam` : 'belum ditetapkan' }}
          <template v-if="b.v85 !== null && b.batas"> · V85 terukur <b :class="b.v85 > b.batas ? 'text-red-200' : ''">{{ angka(b.v85) }} km/jam</b></template>
        </p>
        <p class="mt-1 text-[12px] text-white/60">Inspeksi terakhir: {{ b.inspeksi || 'belum ada' }}</p>
      </article>
      <p v-if="!baris.length" class="text-[15px] text-white/60">Tidak ada ruas aktif.</p>
    </div>
  </div>
</template>
