<script setup lang="ts">
/**
 * Cek satu sarana darurat dengan checklist bawaan jenisnya.
 *
 * Setiap butir dijawab sesuai atau tidak. Butir yang tidak sesuai
 * otomatis menjadi tindak lanjut di server, jadi petugas cukup menulis
 * catatan singkat di butir itu.
 */
import { Head, Link, useForm } from '@inertiajs/vue3';

interface Riwayat { id: number; tanggal: string; pemeriksa: string | null; status: string; labelStatus: string; gagal: string[]; catatan: string | null }

const props = defineProps<{
  judul: string;
  subjudul: string;
  s: { kode: string; nama: string; labelJenis: string; status: string; labelStatus: string; alasan: string | null; kedaluwarsa: string | null };
  butir: string[];
  riwayat: Riwayat[];
  tautan: { simpan: string; daftar: string };
}>();

const form = useForm({
  hasil: props.butir.map(() => ({ sesuai: true, catatan: '' })),
  catatan: '',
});

function simpan() {
  form.post(props.tautan.simpan, { preserveScroll: true });
}

const warnaStatus: Record<string, string> = { siap: '#16A34A', perlu_perbaikan: '#D97706', tidak_siap: '#DC2626' };
const label = 'block text-[11px] font-bold text-stone-500 mb-1';
const chip = 'text-[9.5px] font-bold uppercase tracking-wide px-2 py-0.5 rounded';
</script>

<template>
  <Head :title="judul" />

  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <Link :href="tautan.daftar" class="text-[12px] font-bold text-stone-500 hover:underline">Kembali ke sarana</Link>
      <div class="flex items-center gap-2">
        <span :class="chip" class="text-white" :style="{ background: warnaStatus[s.status] ?? '#9AA3AE' }">{{ s.labelStatus }}</span>
        <span class="text-[11.5px] text-stone-400">{{ s.labelJenis }}<template v-if="s.kedaluwarsa"> · kedaluwarsa {{ s.kedaluwarsa }}</template></span>
      </div>
    </div>

    <form class="bg-white rounded-2xl shadow-card border border-stone-100 p-5 space-y-3" @submit.prevent="simpan">
      <div v-for="(b, i) in butir" :key="i" class="rounded-xl border border-stone-100 p-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div class="text-[12.5px] font-semibold text-cam-ink min-w-0 flex-1">{{ i + 1 }}. {{ b }}</div>
          <div class="flex gap-1.5 shrink-0" role="group" :aria-label="'Hasil butir ' + (i + 1)">
            <button type="button" class="rounded-lg px-3 py-1.5 text-[11.5px] font-bold border transition"
                    :class="form.hasil[i].sesuai ? 'bg-emerald-600 border-emerald-600 text-white' : 'border-stone-200 text-stone-500'"
                    @click="form.hasil[i].sesuai = true">Sesuai</button>
            <button type="button" class="rounded-lg px-3 py-1.5 text-[11.5px] font-bold border transition"
                    :class="!form.hasil[i].sesuai ? 'bg-red-600 border-red-600 text-white' : 'border-stone-200 text-stone-500'"
                    @click="form.hasil[i].sesuai = false">Tidak</button>
          </div>
        </div>
        <label v-if="!form.hasil[i].sesuai" class="block mt-2"><span :class="label">Catatan ketidaksesuaian</span>
          <input v-model="form.hasil[i].catatan" maxlength="500" class="ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2 text-[12.5px]">
        </label>
      </div>

      <label class="block"><span :class="label">Catatan umum</span>
        <textarea v-model="form.catatan" rows="2" maxlength="2000" class="ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[12.5px]" />
      </label>

      <p v-if="Object.keys(form.errors).length" class="text-[11.5px] text-red-600">Periksa kembali isian cek.</p>

      <button type="submit" :disabled="form.processing" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold disabled:opacity-60">
        Simpan hasil cek
      </button>
    </form>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h2 class="text-[13.5px] font-bold text-cam-ink mb-3">Riwayat cek</h2>
      <ul v-if="riwayat.length" class="divide-y divide-stone-100">
        <li v-for="r in riwayat" :key="r.id" class="py-2.5">
          <div class="flex flex-wrap items-center gap-2">
            <span class="text-[12.5px] font-bold text-cam-ink">{{ r.tanggal }}</span>
            <span :class="chip" class="text-white" :style="{ background: warnaStatus[r.status] ?? '#9AA3AE' }">{{ r.labelStatus }}</span>
            <span class="text-[11px] text-stone-400">{{ r.pemeriksa ?? 'Pemeriksa tidak tercatat' }}</span>
          </div>
          <div v-if="r.gagal.length" class="text-[11.5px] text-red-600 mt-0.5">Tidak sesuai: {{ r.gagal.join('; ') }}</div>
          <div v-if="r.catatan" class="text-[11.5px] text-stone-500 mt-0.5">{{ r.catatan }}</div>
        </li>
      </ul>
      <p v-else class="text-[12px] text-stone-400">Sarana ini belum pernah dicek.</p>
    </section>
  </div>
</template>
