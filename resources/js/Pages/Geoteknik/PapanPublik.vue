<script setup lang="ts">
/**
 * Papan status lereng untuk layar pit (Update 73), tanpa masuk. Memuat
 * ulang tiap menit; lereng dengan tingkat tertinggi di atas.
 */
import { Head, router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted } from 'vue';
import BlankLayout from '../../Layouts/BlankLayout.vue';

defineOptions({ layout: BlankLayout });

defineProps<{
  papan: { nama: string; perusahaan: string | null };
  baris: Array<{ kode: string; nama: string; lokasi: string | null; tingkat: string; laju: number | null; tarp: string | null; zona: string | null; inspeksi: string | null }>;
  diperbarui: string;
}>();

let jam: ReturnType<typeof setInterval> | null = null;
onMounted(() => { jam = setInterval(() => router.reload({ preserveScroll: true } as any), 60_000); });
onBeforeUnmount(() => { if (jam) clearInterval(jam); });

const warna: Record<string, string> = {
  awas: 'bg-red-600 border-red-400', siaga: 'bg-orange-600/80 border-orange-400', waspada: 'bg-amber-500/80 border-amber-300',
  normal: 'bg-emerald-700/60 border-emerald-500', 'tanpa-data': 'bg-white/10 border-white/20',
};
const label: Record<string, string> = { awas: 'AWAS', siaga: 'SIAGA', waspada: 'WASPADA', normal: 'NORMAL', 'tanpa-data': 'TANPA DATA' };
</script>

<template>
  <Head :title="`Status lereng · ${papan.nama}`" />

  <div class="min-h-screen bg-[#12161a] text-white px-6 py-5">
    <header class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <p class="text-[12px] font-bold uppercase tracking-[.2em] text-amber-300/80">Status lereng<template v-if="papan.perusahaan"> · {{ papan.perusahaan }}</template></p>
        <h1 class="text-[28px] font-extrabold leading-tight">{{ papan.nama }}</h1>
      </div>
      <p class="text-[13px] text-white/60">Diperbarui {{ diperbarui }}</p>
    </header>

    <div class="mt-5 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
      <article v-for="b in baris" :key="b.kode" class="rounded-2xl border-2 px-5 py-4" :class="warna[b.tingkat] || warna['tanpa-data']">
        <div class="flex items-start justify-between gap-2">
          <div>
            <p class="text-[20px] font-extrabold">{{ b.kode }}</p>
            <p class="text-[13px] text-white/80">{{ b.nama }}<template v-if="b.lokasi"> · {{ b.lokasi }}</template></p>
          </div>
          <span class="text-[22px] font-black tracking-wide">{{ label[b.tingkat] || b.tingkat }}</span>
        </div>
        <p class="mt-2 text-[13px] text-white/85">Laju {{ b.laju === null ? '—' : `${b.laju} mm/hari` }}<template v-if="b.tarp"> · TARP {{ b.tarp }} terbuka</template></p>
        <p v-if="b.zona" class="mt-1 rounded-lg bg-black/30 px-3 py-2 text-[13px] font-bold">ZONA DITUTUP: {{ b.zona }}</p>
        <p class="mt-1 text-[12px] text-white/60">Inspeksi visual terakhir: {{ b.inspeksi || 'lebih dari 14 hari / belum ada' }}</p>
      </article>
      <p v-if="!baris.length" class="text-[15px] text-white/60">Tidak ada lereng aktif.</p>
    </div>
  </div>
</template>
