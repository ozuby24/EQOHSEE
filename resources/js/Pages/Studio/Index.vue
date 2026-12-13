<script setup lang="ts">
/**
 * Studio Dokumen — daftar draf dan terbitan.
 *
 * Tiga angka di atas menjawab tiga pertanyaan berbeda: berapa yang masih
 * saya kerjakan (draf), berapa yang menunggu orang lain (pemeriksa atau
 * pengesah), dan berapa yang sudah berlaku. Kredit AI ditaruh di samping
 * karena itulah yang menentukan apakah saran AI masih dapat dipakai.
 */
import { Head, Link, useForm } from '@inertiajs/vue3';

interface Kredit { kuota: number; terpakai: number; sisa: number; takTerbatas: boolean }
interface Opsi { nilai: string; label: string }
interface Baris {
  id: number; kode: string; judul: string; jenis: string; status: string; labelStatus: string;
  revisi: string; departemen: string | null; penyusun: string | null; skor: number | null; diubah: string | null; url: string;
}

const props = defineProps<{
  judul: string;
  f: { q: string; status: string; jenis: string };
  stat: { draf: number; menunggu: number; terbit: number };
  kredit: Kredit;
  opsi: { jenis: Array<Opsi & { singkat: string }>; status: Opsi[] };
  dokumen: Baris[];
  halaman: { akhir: number; tautan: Array<{ url: string | null; label: string; aktif: boolean }> };
  tautan: { daftar: string; buat: string; unggah: string };
}>();

const saring = useForm({ ...props.f });

function terapkan() {
  saring
    .transform((d) => Object.fromEntries(Object.entries(d).filter(([, v]) => v !== '' && v !== null)))
    .get(props.tautan.daftar, { preserveState: true, preserveScroll: true, replace: true });
}

const warnaStatus: Record<string, string> = {
  draf: '#9AA3AE', diajukan: '#D97706', diperiksa: '#2563EB', terbit: '#16A34A', ditarik: '#6B7280',
};

const kpi = [
  { label: 'Draf saya dan tim', nilai: props.stat.draf, warna: 'currentColor' },
  { label: 'Menunggu pemeriksa atau pengesah', nilai: props.stat.menunggu, warna: '#D97706' },
  { label: 'Sudah terbit', nilai: props.stat.terbit, warna: '#16A34A' },
];

const isian = 'ring-focus rounded-xl border border-stone-200 px-3.5 py-2.5 text-[12.5px] font-semibold text-stone-600 transition';
const chip = 'text-[9.5px] font-bold uppercase tracking-wide px-2 py-0.5 rounded';
</script>

<template>
  <Head :title="judul" />

  <div class="space-y-5">
    <div class="grid gap-3 grid-cols-2 lg:grid-cols-4">
      <div v-for="k in kpi" :key="k.label" class="bg-white rounded-2xl shadow-card border border-stone-100 p-4">
        <div class="stat stat-sm leading-none" :style="{ color: k.warna }">{{ k.nilai }}</div>
        <div class="text-[11px] text-stone-400 mt-1.5 leading-snug">{{ k.label }}</div>
      </div>
      <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-4">
        <div class="stat stat-sm leading-none text-cam-lime-deep">
          {{ kredit.takTerbatas ? 'Tak terbatas' : kredit.sisa }}
        </div>
        <div class="text-[11px] text-stone-400 mt-1.5 leading-snug">
          Kredit AI tersisa bulan ini<template v-if="!kredit.takTerbatas"> dari {{ kredit.kuota }}</template>
        </div>
      </div>
    </div>

    <form class="bg-white rounded-2xl shadow-card border border-stone-100 p-3" @submit.prevent="terapkan">
      <div class="flex flex-wrap items-center gap-2">
        <input v-model="saring.q" placeholder="Cari nomor atau judul dokumen…" aria-label="Cari"
               class="ring-focus flex-1 min-w-0 basis-[180px] rounded-xl border border-stone-200 px-4 py-2.5 text-[13px] transition">

        <select v-model="saring.jenis" :class="[isian, 'flex-1 basis-[8.5rem]']" aria-label="Jenis" @change="terapkan">
          <option value="">Semua jenis</option>
          <option v-for="j in opsi.jenis" :key="j.nilai" :value="j.nilai">{{ j.label }}</option>
        </select>

        <select v-model="saring.status" :class="[isian, 'flex-1 basis-[8.5rem]']" aria-label="Status" @change="terapkan">
          <option value="">Semua status</option>
          <option v-for="s in opsi.status" :key="s.nilai" :value="s.nilai">{{ s.label }}</option>
        </select>

        <button type="submit" class="rounded-xl bg-cam-ink text-white px-4 py-2.5 text-[12.5px] font-bold hover:bg-cam-panel transition">Cari</button>
        <Link :href="tautan.unggah" class="rounded-xl border border-stone-200 px-4 py-2.5 text-[12.5px] font-bold text-stone-600 hover:bg-stone-50 transition">
          Unggah &amp; perbaiki
        </Link>
        <Link :href="tautan.buat" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold hover:brightness-105 transition">
          + Buat dokumen
        </Link>
      </div>
    </form>

    <div class="space-y-2.5">
      <Link v-for="d in dokumen" :key="d.id" :href="d.url"
            class="block bg-white rounded-2xl shadow-card border border-stone-100 p-5 hover:border-cam-lime/40 transition">
        <div class="flex flex-wrap items-start justify-between gap-4">
          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
              <span class="num text-[11.5px] font-bold text-stone-500">{{ d.kode }}</span>
              <span :class="chip" class="text-white" :style="{ background: warnaStatus[d.status] ?? '#9AA3AE' }">{{ d.labelStatus }}</span>
              <span :class="chip" class="bg-stone-100 text-stone-500">{{ d.jenis }}</span>
            </div>
            <div class="text-[13.5px] font-bold text-cam-ink mt-1.5 clamp-1">{{ d.judul }}</div>
            <div class="text-[11px] text-stone-400 mt-0.5">
              {{ d.revisi }}
              <template v-if="d.departemen"> · {{ d.departemen }}</template>
              <template v-if="d.penyusun"> · disusun {{ d.penyusun }}</template>
              <template v-if="d.diubah"> · diubah {{ d.diubah }}</template>
            </div>
          </div>
          <span v-if="d.skor !== null" class="shrink-0 text-[11px] font-bold text-cam-lime-deep">Kelengkapan {{ d.skor }}%</span>
        </div>
      </Link>

      <div v-if="!dokumen.length" class="bg-white rounded-2xl border border-dashed border-stone-200 p-10 text-center">
        <p class="text-[13px] text-stone-400">
          Belum ada dokumen di Studio.
          <Link :href="tautan.buat" class="text-cam-lime-deep font-bold hover:underline">Buat yang pertama</Link>
          atau
          <Link :href="tautan.unggah" class="text-cam-lime-deep font-bold hover:underline">unggah SOP lama</Link>
          untuk diperbaiki.
        </p>
      </div>
    </div>

    <nav v-if="halaman.akhir > 1" class="flex flex-wrap gap-1.5">
      <component v-for="(t, i) in halaman.tautan" :key="i"
                 :is="t.url ? Link : 'span'" :href="t.url ?? undefined"
                 class="px-3 py-1.5 rounded-lg text-[12px] font-semibold border transition"
                 :class="t.aktif ? 'border-transparent bg-cam-ink text-white'
                       : t.url ? 'border-stone-200 text-stone-600 hover:bg-stone-50'
                               : 'border-stone-100 text-stone-300'"
                 v-html="t.label" />
    </nav>
  </div>
</template>
