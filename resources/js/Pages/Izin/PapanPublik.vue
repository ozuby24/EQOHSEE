<script setup lang="ts">
/**
 * Papan izin aktif untuk layar ruang kendali (Update 69), tanpa masuk.
 * Memuat ulang datanya tiap menit. Izin yang dihentikan, lewat waktu,
 * dan uji gasnya basi diletakkan paling atas.
 */
import { Head, router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted } from 'vue';
import BlankLayout from '../../Layouts/BlankLayout.vue';

defineOptions({ layout: BlankLayout });

interface Baris {
  nomor: string; jenis: string; lokasi: string; uraian: string; mulai: string; selesai: string; sisaMenit: number | null;
  pengawas: string | null; orang: number; gembok: number; kode: string; label: string;
}
defineProps<{
  papan: { nama: string; lokasi: string | null; perusahaan: string | null };
  baris: Baris[];
  ringkas: { berlaku: number; dihentikan: number; lewat: number; gasBasi: number; orang: number; gembok: number };
  diperbarui: string;
}>();

let jam: ReturnType<typeof setInterval> | null = null;
onMounted(() => { jam = setInterval(() => router.reload({ preserveScroll: true } as any), 60_000); });
onBeforeUnmount(() => { if (jam) clearInterval(jam); });

const label = (v: string) => String(v || '').replaceAll('-', ' ').replace(/\b\w/g, (c) => c.toUpperCase());
const warna: Record<string, string> = {
  berlaku: 'bg-emerald-500/15 text-emerald-300 border-emerald-400/30',
  dihentikan: 'bg-red-500/20 text-red-200 border-red-400/40',
  lewat: 'bg-red-500/20 text-red-200 border-red-400/40',
  'gas-basi': 'bg-amber-500/20 text-amber-200 border-amber-400/40',
  'belum-mulai': 'bg-sky-500/15 text-sky-200 border-sky-400/30',
};
function sisa(m: number | null) {
  if (m === null) return '';
  if (m < 0) return `lewat ${Math.abs(m)} mnt`;
  return m >= 60 ? `sisa ${Math.floor(m / 60)} j ${m % 60} m` : `sisa ${m} mnt`;
}
</script>

<template>
  <Head :title="`Papan izin · ${papan.nama}`" />

  <div class="min-h-screen bg-[#0f1a14] text-white px-6 py-5">
    <header class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <p class="text-[12px] font-bold uppercase tracking-[.2em] text-emerald-300/80">Izin kerja aktif<template v-if="papan.perusahaan"> · {{ papan.perusahaan }}</template></p>
        <h1 class="text-[28px] font-extrabold leading-tight">{{ papan.nama }}</h1>
        <p v-if="papan.lokasi" class="text-[13px] text-white/60">Lokasi: {{ papan.lokasi }}</p>
      </div>
      <p class="text-[13px] text-white/60">Diperbarui {{ diperbarui }}</p>
    </header>

    <div class="mt-5 grid gap-3 grid-cols-3 lg:grid-cols-6">
      <div v-for="k in [
        { l: 'Berlaku', v: ringkas.berlaku, c: 'text-emerald-300' },
        { l: 'Dihentikan', v: ringkas.dihentikan, c: ringkas.dihentikan ? 'text-red-300' : 'text-white/50' },
        { l: 'Lewat waktu', v: ringkas.lewat, c: ringkas.lewat ? 'text-red-300' : 'text-white/50' },
        { l: 'Uji gas basi', v: ringkas.gasBasi, c: ringkas.gasBasi ? 'text-amber-300' : 'text-white/50' },
        { l: 'Orang di area', v: ringkas.orang, c: 'text-white' },
        { l: 'Gembok LOTO', v: ringkas.gembok, c: 'text-white' },
      ]" :key="k.l" class="rounded-2xl bg-white/5 border border-white/10 px-4 py-3">
        <div class="text-[34px] font-extrabold leading-none" :class="k.c">{{ k.v }}</div>
        <div class="mt-1 text-[12px] text-white/60">{{ k.l }}</div>
      </div>
    </div>

    <div class="mt-5 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
      <article v-for="b in baris" :key="b.nomor" class="rounded-2xl border px-4 py-3" :class="warna[b.kode] || 'bg-white/5 border-white/10'">
        <div class="flex items-start justify-between gap-2">
          <div>
            <p class="text-[18px] font-extrabold text-white">{{ b.nomor }}</p>
            <p class="text-[13px] text-white/70">{{ label(b.jenis) }} · {{ b.lokasi }}</p>
          </div>
          <span class="rounded-full px-2.5 py-1 text-[11px] font-bold border border-current whitespace-nowrap">{{ b.label }}</span>
        </div>
        <p class="mt-1.5 text-[13px] text-white/85 line-clamp-2">{{ b.uraian }}</p>
        <p class="mt-2 text-[12.5px] text-white/70">{{ b.mulai }} – {{ b.selesai }} · <b class="text-white">{{ sisa(b.sisaMenit) }}</b></p>
        <p class="text-[12.5px] text-white/70">Pengawas {{ b.pengawas || '—' }} · {{ b.orang }} orang · {{ b.gembok }} gembok</p>
      </article>
      <p v-if="!baris.length" class="text-[15px] text-white/60">Tidak ada izin aktif saat ini.</p>
    </div>
  </div>
</template>
