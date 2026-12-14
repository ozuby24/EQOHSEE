<script setup lang="ts">
/**
 * Register isolasi (LOTO) lintas izin: setiap gembok yang sedang
 * menggantung di site, dan yang dilepas dalam 30 hari terakhir.
 * Gembok tertinggal (izinnya sudah ditutup atau lewat waktu) diangkat
 * ke atas, sebab itulah yang biasanya berakhir dipotong tanpa catatan.
 */
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

interface Baris {
  id: number; peralatan: string; titik: string; jenisEnergi: string; labelEnergi: string; labelMetode: string;
  gembok: string | null; tag: string | null; keadaan: string; labelKeadaan: string;
  dipasangOleh: string | null; dipasangPada: string | null; diverifikasiOleh: string | null; dilepasOleh: string | null; dilepasPada: string | null;
  izinId: number | null; nomor: string | null; jenisIzin: string | null; lokasi: string | null; izinBerlaku: boolean;
  orangDiDalam: number; tertinggal: boolean; url: string | null;
}

const props = defineProps<{
  baris: Baris[];
  ringkas: { terpasang: number; belumVerifikasi: number; tertinggal: number; dilepas30: number; perEnergi: Record<string, number> };
  opsi: { energi: Array<{ nilai: string; label: string }> };
  tautan: { daftar: string; dasbor: string };
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const saring = ref<'aktif' | 'tertinggal' | 'dilepas' | 'semua'>('aktif');
const cari = ref('');

const tampil = computed(() => {
  const q = cari.value.trim().toLowerCase();
  return props.baris
    .filter((b) => {
      if (saring.value === 'aktif') return b.keadaan === 'terpasang' || b.keadaan === 'terverifikasi';
      if (saring.value === 'tertinggal') return b.tertinggal;
      if (saring.value === 'dilepas') return b.keadaan === 'dilepas';
      return true;
    })
    .filter((b) => !q || [b.peralatan, b.titik, b.gembok, b.nomor, b.lokasi].some((v) => String(v || '').toLowerCase().includes(q)))
    .sort((a, b) => Number(b.tertinggal) - Number(a.tertinggal));
});

const energi = computed(() => {
  const total = Object.values(props.ringkas.perEnergi || {}).reduce((s, n) => s + n, 0) || 1;
  return props.opsi.energi
    .map((o) => ({ ...o, n: props.ringkas.perEnergi?.[o.nilai] || 0 }))
    .filter((o) => o.n > 0)
    .map((o) => ({ ...o, persen: Math.round((o.n / total) * 100) }));
});

const warna: Record<string, string> = {
  rencana: 'bg-stone-100 text-stone-600', terpasang: 'bg-amber-100 text-amber-700',
  terverifikasi: 'bg-emerald-100 text-emerald-700', dilepas: 'bg-sky-100 text-sky-700',
};
</script>

<template>
  <Head title="Register Isolasi (LOTO)" />

  <div class="space-y-5">
    <section>
      <p class="text-[10px] font-bold uppercase tracking-[.16em] text-cam-orange">Izin Kerja · Lockout Tagout</p>
      <h1 class="text-[20px] font-extrabold text-cam-ink">Register isolasi energi</h1>
      <p class="text-[12px] text-stone-500">Semua gembok yang sedang terpasang di site, dari seluruh izin, dan yang dilepas 30 hari terakhir.</p>
    </section>

    <div class="grid gap-3 grid-cols-2 lg:grid-cols-4">
      <div v-for="k in [
        { l: 'Gembok terpasang', v: ringkas.terpasang, c: 'text-cam-ink' },
        { l: 'Belum diuji nol energi', v: ringkas.belumVerifikasi, c: ringkas.belumVerifikasi ? 'text-amber-600' : 'text-emerald-600' },
        { l: 'Gembok tertinggal', v: ringkas.tertinggal, c: ringkas.tertinggal ? 'text-red-600' : 'text-emerald-600' },
        { l: 'Dilepas 30 hari', v: ringkas.dilepas30, c: 'text-sky-700' },
      ]" :key="k.l" class="bg-white rounded-2xl shadow-card border border-stone-100 p-4">
        <div class="text-[26px] font-extrabold leading-none" :class="k.c">{{ k.v }}</div>
        <div class="text-[11px] text-stone-400 mt-1.5">{{ k.l }}</div>
      </div>
    </div>

    <section v-if="energi.length" :class="kartu">
      <h2 class="text-[13.5px] font-bold text-cam-ink">Gembok terpasang per bentuk energi</h2>
      <ul class="mt-3 space-y-2">
        <li v-for="e in energi" :key="e.nilai" class="grid grid-cols-[10rem_1fr_2.5rem] items-center gap-3 text-[12px]">
          <span class="text-stone-600 truncate">{{ e.label }}</span>
          <span class="h-2.5 rounded-full bg-stone-100 overflow-hidden"><span class="block h-full rounded-full bg-cam-orange" :style="{ width: e.persen + '%' }" /></span>
          <span class="text-right font-bold">{{ e.n }}</span>
        </li>
      </ul>
    </section>

    <section :class="kartu">
      <div class="flex flex-wrap items-center gap-2">
        <button v-for="s in [['aktif','Terpasang'],['tertinggal','Tertinggal'],['dilepas','Dilepas'],['semua','Semua']]" :key="s[0]" type="button"
                class="rounded-full px-4 py-2 text-[11px] font-bold"
                :class="saring === s[0] ? 'bg-cam-ink text-white' : 'bg-white text-stone-500 border border-stone-200'"
                @click="saring = s[0] as any">{{ s[1] }}</button>
        <input v-model="cari" type="search" placeholder="Cari peralatan, gembok, izin, lokasi" aria-label="Cari"
               class="ml-auto w-full sm:w-72 rounded-lg border-stone-200 text-[12px]">
      </div>

      <div class="mt-3 overflow-x-auto">
        <table class="w-full text-[11.5px]">
          <thead class="bg-stone-50 text-left text-stone-400 uppercase text-[10px] tracking-wide">
            <tr><th class="px-3 py-2">Peralatan · titik</th><th class="px-3 py-2">Energi</th><th class="px-3 py-2">Gembok</th>
              <th class="px-3 py-2">Izin</th><th class="px-3 py-2">Keadaan</th><th class="px-3 py-2">Pemasang / penguji</th></tr>
          </thead>
          <tbody>
            <tr v-for="b in tampil" :key="b.id" class="border-b border-stone-50 align-top" :class="b.tertinggal ? 'bg-red-50/70' : ''">
              <td class="px-3 py-2.5"><b>{{ b.peralatan }}</b><span class="block text-stone-500">{{ b.titik }}</span></td>
              <td class="px-3 py-2.5">{{ b.labelEnergi }}<span class="block text-stone-500">{{ b.labelMetode }}</span></td>
              <td class="px-3 py-2.5">{{ b.gembok || '—' }}<span class="block text-stone-500">{{ b.tag || '' }}</span></td>
              <td class="px-3 py-2.5">
                <Link v-if="b.url" :href="b.url" class="font-bold text-cam-ink hover:underline">{{ b.nomor }}</Link>
                <span class="block text-stone-500">{{ b.lokasi }}</span>
                <span v-if="b.orangDiDalam" class="block text-emerald-700 font-bold">{{ b.orangDiDalam }} orang di dalam</span>
              </td>
              <td class="px-3 py-2.5">
                <span class="rounded-full px-2 py-0.5 text-[10px] font-bold" :class="warna[b.keadaan]">{{ b.labelKeadaan }}</span>
                <span v-if="b.tertinggal" class="block mt-1 text-[10.5px] font-bold text-red-600">Tertinggal: izin sudah tidak berlaku</span>
              </td>
              <td class="px-3 py-2.5 text-stone-500">
                {{ b.dipasangOleh || '—' }}<span v-if="b.diverifikasiOleh"> / {{ b.diverifikasiOleh }}</span>
                <span v-if="b.dilepasPada" class="block">Lepas {{ b.dilepasPada }} · {{ b.dilepasOleh }}</span>
              </td>
            </tr>
            <tr v-if="!tampil.length"><td colspan="6" class="px-3 py-8 text-center text-stone-400">Tidak ada titik isolasi pada saringan ini.</td></tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
