<script setup lang="ts">
/**
 * Cek izin dari QR di lembar izin (Update 69), tanpa masuk. Satu
 * pertanyaan, dijawab sebesar mungkin: boleh bekerja sekarang atau tidak.
 * Nama pekerja tidak pernah ditampilkan.
 */
import { Head } from '@inertiajs/vue3';
import PublicLayout from '../../Layouts/PublicLayout.vue';

defineOptions({ layout: PublicLayout });

defineProps<{
  cek: { berlaku: boolean; kode: string; label: string; alasan: string };
  izin: {
    nomor: string; jenis: string; lokasi: string; uraian: string; mulai: string; selesai: string; pengawas: string | null;
    pelaksana: string | null; orang: number; jumlahPekerja: number | null; gembok: number; perluIsolasi: boolean;
    perluUjiGas: boolean; gasTerakhir: string | null; perusahaan: string | null;
  };
  diperiksa: string;
}>();

const label = (v: string) => String(v || '').replaceAll('-', ' ').replace(/\b\w/g, (c) => c.toUpperCase());
</script>

<template>
  <Head :title="`Cek izin ${izin.nomor}`" />

  <div class="mx-auto max-w-lg px-4 py-6">
    <div class="rounded-3xl overflow-hidden shadow-card border" :class="cek.berlaku ? 'border-emerald-200' : 'border-red-200'">
      <div class="px-6 py-7 text-center text-white" :class="cek.berlaku ? 'bg-emerald-600' : cek.kode === 'belum-mulai' ? 'bg-sky-700' : 'bg-red-600'">
        <p class="text-[26px] font-extrabold leading-tight tracking-wide">{{ cek.label }}</p>
        <p class="mt-2 text-[13.5px] text-white/90">{{ cek.alasan }}</p>
      </div>
      <div class="bg-white px-6 py-5">
        <dl class="grid grid-cols-[7.5rem_1fr] gap-y-2 text-[13px]">
          <dt class="text-stone-400">Nomor izin</dt><dd class="font-bold">{{ izin.nomor }}</dd>
          <dt class="text-stone-400">Jenis</dt><dd>{{ label(izin.jenis) }}</dd>
          <dt class="text-stone-400">Lokasi</dt><dd>{{ izin.lokasi }}</dd>
          <dt class="text-stone-400">Pekerjaan</dt><dd>{{ izin.uraian }}</dd>
          <dt class="text-stone-400">Berlaku</dt><dd>{{ izin.mulai }} sampai {{ izin.selesai }}</dd>
          <dt class="text-stone-400">Pengawas</dt><dd>{{ izin.pengawas || '—' }}</dd>
          <dt class="text-stone-400">Pelaksana</dt><dd>{{ izin.pelaksana || '—' }}</dd>
          <dt class="text-stone-400">Orang di dalam</dt><dd>{{ izin.orang }}<template v-if="izin.jumlahPekerja"> dari {{ izin.jumlahPekerja }} yang diizinkan</template></dd>
          <template v-if="izin.perluIsolasi"><dt class="text-stone-400">Gembok LOTO</dt><dd>{{ izin.gembok }} terpasang</dd></template>
          <template v-if="izin.perluUjiGas"><dt class="text-stone-400">Uji gas terakhir</dt><dd>{{ izin.gasTerakhir || 'belum ada' }}</dd></template>
        </dl>
        <p class="mt-5 text-[11.5px] text-stone-400">Diperiksa {{ diperiksa }}<template v-if="izin.perusahaan"> · {{ izin.perusahaan }}</template> · EQOHSEE Izin Kerja Aman</p>
      </div>
    </div>
  </div>
</template>
