<script setup lang="ts">
/**
 * Rekap audit lapangan izin 90 hari: skor rata-rata, kelulusan,
 * pekerjaan yang dihentikan auditor, butir yang paling sering tidak
 * sesuai, dan tren skor per bulan.
 */
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

interface Audit {
  id: number; waktu: string; auditor: string; skor: number; lulus: boolean; hentikan: boolean; temuan: string | null;
  tidak: string[]; nomor: string | null; lokasi: string | null; jenis: string | null; url: string;
}

const props = defineProps<{
  audit: Audit[];
  ringkas: { jumlah: number; rata: number | null; lulus: number; hentikan: number; ambang: number };
  seringTidak: Array<{ butir: string; jumlah: number }>;
  perBulan: Array<{ bulan: string; jumlah: number; rata: number }>;
  tautan: { daftar: string };
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const label = (v: string | null) => String(v || '').replaceAll('-', ' ').replace(/\b\w/g, (c) => c.toUpperCase());
const maksTidak = computed(() => Math.max(1, ...props.seringTidak.map((s) => s.jumlah)));
const persenLulus = computed(() => (props.ringkas.jumlah ? Math.round((props.ringkas.lulus / props.ringkas.jumlah) * 100) : 0));
</script>

<template>
  <Head title="Audit Lapangan Izin" />

  <div class="space-y-5">
    <section>
      <p class="text-[10px] font-bold uppercase tracking-[.16em] text-cam-orange">Izin Kerja · Audit Lapangan</p>
      <h1 class="text-[20px] font-extrabold text-cam-ink">Audit lapangan izin, 90 hari</h1>
      <p class="text-[12px] text-stone-500">Izin di atas kertas dibandingkan dengan yang terjadi di lokasi. Audit dilakukan dari berkas tiap izin.</p>
    </section>

    <div class="grid gap-3 grid-cols-2 lg:grid-cols-4">
      <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-4">
        <div class="text-[26px] font-extrabold leading-none text-cam-ink">{{ ringkas.jumlah }}</div>
        <div class="text-[11px] text-stone-400 mt-1.5">Audit dilakukan</div>
      </div>
      <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-4">
        <div class="text-[26px] font-extrabold leading-none" :class="(ringkas.rata ?? 100) >= ringkas.ambang ? 'text-emerald-600' : 'text-red-600'">{{ ringkas.rata ?? '—' }}</div>
        <div class="text-[11px] text-stone-400 mt-1.5">Skor rata-rata (ambang {{ ringkas.ambang }})</div>
      </div>
      <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-4">
        <div class="text-[26px] font-extrabold leading-none text-cam-ink">{{ persenLulus }}%</div>
        <div class="text-[11px] text-stone-400 mt-1.5">Audit memenuhi ambang</div>
      </div>
      <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-4">
        <div class="text-[26px] font-extrabold leading-none" :class="ringkas.hentikan ? 'text-red-600' : 'text-emerald-600'">{{ ringkas.hentikan }}</div>
        <div class="text-[11px] text-stone-400 mt-1.5">Pekerjaan dihentikan auditor</div>
      </div>
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
      <section :class="kartu">
        <h2 class="text-[13.5px] font-bold text-cam-ink">Butir paling sering tidak sesuai</h2>
        <ul class="mt-3 space-y-2.5">
          <li v-for="s in seringTidak" :key="s.butir" class="text-[12px]">
            <div class="flex justify-between gap-3"><span class="text-stone-600">{{ s.butir }}</span><b>{{ s.jumlah }}</b></div>
            <div class="mt-1 h-2 rounded-full bg-stone-100 overflow-hidden"><div class="h-full rounded-full bg-red-500" :style="{ width: (s.jumlah / maksTidak * 100) + '%' }" /></div>
          </li>
          <li v-if="!seringTidak.length" class="text-[12px] text-stone-400">Belum ada butir yang tidak sesuai.</li>
        </ul>
      </section>

      <section :class="kartu">
        <h2 class="text-[13.5px] font-bold text-cam-ink">Skor rata-rata per bulan</h2>
        <div v-if="perBulan.length" class="mt-4 flex h-40 items-end gap-3" role="img"
             :aria-label="perBulan.map((b) => `${b.bulan}: rata-rata ${b.rata} dari ${b.jumlah} audit`).join(', ')">
          <div v-for="b in perBulan" :key="b.bulan" class="flex flex-1 flex-col items-center justify-end h-full">
            <span class="text-[11px] font-bold">{{ b.rata }}</span>
            <div class="w-full max-w-[3rem] rounded-t-lg" :class="b.rata >= ringkas.ambang ? 'bg-emerald-500' : 'bg-amber-500'" :style="{ height: b.rata + '%' }" />
            <span class="mt-1 text-[10.5px] text-stone-400">{{ b.bulan }}</span>
            <span class="text-[10px] text-stone-400">{{ b.jumlah }} audit</span>
          </div>
        </div>
        <p v-else class="mt-2 text-[12px] text-stone-400">Belum ada audit.</p>
      </section>
    </div>

    <section :class="kartu" class="!p-0 overflow-x-auto">
      <table class="w-full text-[11.5px]">
        <thead class="bg-stone-50 text-left text-stone-400 uppercase text-[10px] tracking-wide">
          <tr><th class="px-5 py-2.5">Waktu</th><th class="px-5 py-2.5">Izin</th><th class="px-5 py-2.5">Auditor</th>
            <th class="px-5 py-2.5 text-right">Skor</th><th class="px-5 py-2.5">Tidak sesuai / temuan</th></tr>
        </thead>
        <tbody>
          <tr v-for="a in audit" :key="a.id" class="border-b border-stone-50 align-top">
            <td class="px-5 py-3 whitespace-nowrap">{{ a.waktu }}</td>
            <td class="px-5 py-3"><Link :href="a.url" class="font-bold hover:underline">{{ a.nomor }}</Link>
              <span class="block text-stone-500">{{ label(a.jenis) }} · {{ a.lokasi }}</span></td>
            <td class="px-5 py-3">{{ a.auditor }}</td>
            <td class="px-5 py-3 text-right font-bold" :class="a.lulus ? 'text-emerald-700' : 'text-red-600'">{{ a.skor }}
              <span v-if="a.hentikan" class="block text-[10.5px]">dihentikan</span></td>
            <td class="px-5 py-3 text-stone-600">{{ a.tidak.join('; ') }}<span v-if="a.temuan" class="block">{{ a.temuan }}</span></td>
          </tr>
          <tr v-if="!audit.length"><td colspan="5" class="px-5 py-8 text-center text-stone-400">Belum ada audit lapangan.</td></tr>
        </tbody>
      </table>
    </section>

    <Link :href="tautan.daftar" class="inline-block text-[12px] font-bold text-cam-orange-dark hover:underline">← Daftar izin</Link>
  </div>
</template>
