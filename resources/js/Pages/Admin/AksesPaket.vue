<script setup lang="ts">
/**
 * Administrasi › Monetisasi › Akses Modul per Paket (PASANG Update 56).
 *
 * Gratis: semua modul terkunci, dibuka sementara dengan menonton iklan
 * (hanya baca). Silver: modul yang dicentang di sini. Gold ke atas: semua.
 */
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';

const props = propHalaman<{
  modul: Array<{ kunci: string; nama: string; grup: string }>;
  silver: string[];
  silverDiatur: boolean;
  iklan: { aktif: boolean; menit: number; detik: number };
  batas: { menitMin: number; menitMaks: number; detikMin: number; detikMaks: number };
  cloud: boolean;
  tautan: { iklan: string };
}>();

const form = useForm({
  silver: [...props.silver] as string[],
  iklan: props.iklan.aktif,
  menit: props.iklan.menit,
  detik: props.iklan.detik,
});

const grup = computed(() => {
  const g: Record<string, Array<{ kunci: string; nama: string }>> = {};
  for (const m of props.modul) (g[m.grup] ??= []).push(m);
  return Object.entries(g);
});

function centangGrup(isi: Array<{ kunci: string }>, nyala: boolean) {
  const kunci = isi.map((m) => m.kunci);
  form.silver = nyala
    ? Array.from(new Set([...form.silver, ...kunci]))
    : form.silver.filter((k) => !kunci.includes(k));
}

function semuaTercentang(isi: Array<{ kunci: string }>) {
  return isi.every((m) => form.silver.includes(m.kunci));
}

function simpan() {
  form.post('/admin/akses-paket', { preserveScroll: true });
}

const lamaTeks = computed(() => {
  const m = Number(form.menit || 0);
  if (m >= 60 && m % 60 === 0) return `${m / 60} jam`;
  return `${m} menit`;
});

const kelas = 'mt-1 w-full rounded-xl border-stone-200 text-[12.5px]';
</script>

<template>
  <Head title="Akses Modul per Paket" />

  <form class="space-y-5" @submit.prevent="simpan">
    <p v-if="!props.cloud" class="rounded-xl border border-amber-200 bg-amber-50/60 p-3.5 text-[12.5px] text-amber-800">
      Server ini berjalan dalam mode dedicated: paket tidak membatasi modul apa pun. Pengaturan di halaman ini baru berlaku
      bila ANGGOTA_MODE=cloud.
    </p>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[14px] font-bold text-cam-ink">Ringkasan aturan</h3>
      <div class="mt-3 grid gap-3 sm:grid-cols-3 text-[12.5px]">
        <div class="rounded-xl border border-stone-200 p-3.5">
          <p class="font-bold text-cam-ink">Gratis (Bronze)</p>
          <p class="text-stone-600 mt-1 leading-relaxed">
            Semua modul terkunci. Modul dibuka dengan menonton iklan selama {{ lamaTeks }}, hanya untuk dibaca.
            Learning Center dan dasbor tetap terbuka.
          </p>
        </div>
        <div class="rounded-xl border border-stone-200 p-3.5">
          <p class="font-bold text-cam-ink">Silver</p>
          <p class="text-stone-600 mt-1 leading-relaxed">
            {{ form.silver.length }} modul yang dicentang di bawah, ditambah modul audit pilihan dan add-on yang dibeli workspace.
          </p>
        </div>
        <div class="rounded-xl border border-stone-200 p-3.5">
          <p class="font-bold text-cam-ink">Gold, Diamond, VVIP</p>
          <p class="text-stone-600 mt-1 leading-relaxed">Semua modul, termasuk Paket Safety, ESG, dan ERP.</p>
        </div>
      </div>
    </section>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[14px] font-bold text-cam-ink">Paket gratis: buka modul dengan iklan</h3>
      <label class="mt-3 inline-flex items-start gap-2 text-[12.5px] text-cam-ink">
        <input v-model="form.iklan" type="checkbox" class="mt-0.5 rounded border-stone-300 text-cam-lime-deep">
        <span>
          <b>Izinkan akun gratis membuka modul dengan menonton iklan</b>
          <span class="block text-[11.5px] text-stone-500 mt-0.5">
            Bila dimatikan, modul tetap terkunci bagi akun gratis sampai mereka berlangganan.
          </span>
        </span>
      </label>
      <div class="mt-3 grid gap-4 sm:grid-cols-2">
        <label class="block">
          <span class="block text-[12px] font-semibold text-cam-ink">Lama iklan (detik)</span>
          <input v-model.number="form.detik" type="number" :min="props.batas.detikMin" :max="props.batas.detikMaks" :class="kelas">
          <span v-if="form.errors.detik" class="block text-[11px] text-red-600 mt-1">{{ form.errors.detik }}</span>
        </label>
        <label class="block">
          <span class="block text-[12px] font-semibold text-cam-ink">Modul terbuka selama (menit)</span>
          <input v-model.number="form.menit" type="number" :min="props.batas.menitMin" :max="props.batas.menitMaks" :class="kelas">
          <span v-if="form.errors.menit" class="block text-[11px] text-red-600 mt-1">{{ form.errors.menit }}</span>
        </label>
      </div>
      <p class="text-[11.5px] text-stone-500 mt-2 leading-relaxed">
        Iklan yang tampil diambil dari
        <a :href="props.tautan.iklan" class="font-semibold text-cam-lime-deep hover:underline">Iklan &amp; Sponsor</a>:
        sponsor eksklusif, lalu sponsor lain, lalu promosi EQOHSEE sendiri. Tautan sponsor ditawarkan, tidak diwajibkan,
        karena jaringan iklan membatalkan pendapatan dari klik yang dipaksa. AdSense tidak dipakai di sini.
      </p>
    </section>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h3 class="text-[14px] font-bold text-cam-ink">Modul untuk paket Silver</h3>
          <p class="text-[11.5px] text-stone-500 mt-1 max-w-3xl leading-relaxed">
            Centang modul yang terbuka bagi setiap workspace Silver.
            <template v-if="!props.silverDiatur">Belum pernah diatur: yang tercentang adalah bawaan lama (Hazard &amp; Inspeksi).</template>
          </p>
        </div>
        <span class="text-[12px] font-semibold text-cam-ink">{{ form.silver.length }} dari {{ props.modul.length }} modul</span>
      </div>

      <div class="mt-4 grid gap-4 md:grid-cols-2">
        <fieldset v-for="[nama, isi] in grup" :key="nama" class="rounded-xl border border-stone-200 p-3.5">
          <legend class="px-1 text-[12.5px] font-bold text-cam-ink">{{ nama }}</legend>
          <label class="flex items-center gap-2 text-[11.5px] text-stone-500 mb-2">
            <input type="checkbox" class="rounded border-stone-300 text-cam-lime-deep"
                   :checked="semuaTercentang(isi)" @change="centangGrup(isi, ($event.target as HTMLInputElement).checked)">
            Pilih semua di kelompok ini
          </label>
          <div class="grid gap-1.5">
            <label v-for="m in isi" :key="m.kunci" class="flex items-center gap-2 text-[12.5px] text-cam-ink">
              <input v-model="form.silver" type="checkbox" :value="m.kunci" class="rounded border-stone-300 text-cam-lime-deep">
              {{ m.nama }}
            </label>
          </div>
        </fieldset>
      </div>
      <p v-if="form.errors.silver" class="text-[11.5px] text-red-600 mt-2">{{ form.errors.silver }}</p>
    </section>

    <div>
      <button type="submit" :disabled="form.processing" class="eq-btn-utama">Simpan</button>
    </div>
  </form>
</template>
