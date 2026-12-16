<script setup lang="ts">
/**
 * Perisai Akun (Update 88): akun yang patut ditinjau, pencarian akun,
 * dan daftar karantina. Khusus superadmin.
 */
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

interface Ringkas {
  id: number;
  nama: string;
  email: string;
  admin: boolean;
  aktif: boolean;
  karantina: boolean;
  analisa: string;
}

interface Curiga {
  id: number;
  nama: string;
  email: string;
  admin: boolean;
  dibuat: string | null;
  tanda: string[];
  skor: number;
  tingkat: [string, string];
}

interface Karantina extends Ringkas {
  alasan: string | null;
  oleh: string | null;
  sejak: string | null;
}

const props = defineProps<{
  judul: string;
  subjudul: string;
  cari: string;
  hasilCari: Ringkas[];
  curiga: Curiga[];
  karantina: Karantina[];
  tautan: { index: string };
}>();

const kata = ref(props.cari);

function telusuri() {
  router.get(props.tautan.index, kata.value ? { cari: kata.value } : {}, { preserveState: true, preserveScroll: true });
}

const nada: Record<string, string> = {
  tinggi: 'bg-red-50 text-red-700',
  sedang: 'bg-cam-lime-soft text-cam-lime-deep',
  rendah: 'bg-stone-100 text-stone-700',
};

function tanggal(iso: string | null): string {
  return iso ? new Date(iso).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : '–';
}
</script>

<template>
  <Head :title="judul" />

  <div class="space-y-5">
    <div class="rounded-2xl border border-stone-200 bg-stone-100 px-5 py-4 text-[12px] text-stone-800 leading-relaxed">
      Daftar di bawah dipilah dari ciri akun yang dipakai peretas: administrator tanpa jejak pembuatan, nama berbentuk
      iklan, surel sekali pakai, surel belum terverifikasi, atau sering gagal masuk. Skornya hanya membantu memilah;
      akun lama yang sah juga bisa muncul. Buka <strong>Analisa</strong> sebelum mengarantina.
    </div>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[14px] font-bold text-cam-ink mb-3">Cari akun untuk dianalisa</h3>
      <form @submit.prevent="telusuri" class="flex flex-wrap items-end gap-2.5">
        <label class="block">
          <span class="block text-[11.5px] font-semibold text-cam-ink">Nama atau surel</span>
          <input v-model="kata" type="search" autocomplete="off" placeholder="misalnya gmail.com"
                 class="mt-1 w-72 rounded-xl border-stone-200 text-[12.5px]">
        </label>
        <button type="submit" class="btn-garis">Cari</button>
      </form>

      <ul v-if="cari" class="mt-3 divide-y divide-stone-100">
        <li v-for="a in hasilCari" :key="a.id" class="flex items-center justify-between gap-3 py-2.5 flex-wrap">
          <div class="min-w-0">
            <div class="text-[12.5px] font-semibold text-cam-ink truncate">{{ a.nama }}</div>
            <div class="text-[11px] text-stone-600">
              {{ a.email }} · {{ a.karantina ? 'Dikarantina' : (a.aktif ? 'Aktif' : 'Nonaktif') }}{{ a.admin ? ' · Admin' : '' }}
            </div>
          </div>
          <Link :href="a.analisa" class="btn-garis">Analisa</Link>
        </li>
        <li v-if="!hasilCari.length" class="py-3 text-[12px] text-stone-600">
          Tidak ada akun yang cocok. Akun superadmin tidak ditampilkan.
        </li>
      </ul>
    </section>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[14px] font-bold text-cam-ink mb-3">Akun yang patut ditinjau · {{ curiga.length }}</h3>
      <div class="overflow-x-auto">
        <table class="w-full text-[12px]">
          <thead>
            <tr class="text-left text-[10.5px] uppercase tracking-wider text-stone-600 border-b border-stone-200">
              <th class="py-2 pr-3 font-bold">Akun</th>
              <th class="py-2 pr-3 font-bold">Tanda</th>
              <th class="py-2 pr-3 font-bold">Risiko</th>
              <th class="py-2 pr-3 font-bold">Dibuat</th>
              <th class="py-2 font-bold"></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="r in curiga" :key="r.id" class="border-b border-stone-100 last:border-0">
              <td class="py-2 pr-3">
                <div class="font-semibold text-cam-ink">{{ r.nama }}<span v-if="r.admin" class="ml-1.5 text-[10px] font-bold text-cam-lime-deep">Admin</span></div>
                <div class="text-[11px] text-stone-600">{{ r.email }}</div>
              </td>
              <td class="py-2 pr-3 text-stone-700">{{ r.tanda.join(', ') }}</td>
              <td class="py-2 pr-3">
                <span class="rounded-md px-1.5 py-0.5 text-[10.5px] font-bold" :class="nada[r.tingkat[1]]">{{ r.tingkat[0] }} · {{ r.skor }}</span>
              </td>
              <td class="py-2 pr-3 text-stone-600">{{ tanggal(r.dibuat) }}</td>
              <td class="py-2 text-right"><Link :href="`${tautan.index}/${r.id}`" class="btn-garis">Analisa</Link></td>
            </tr>
            <tr v-if="!curiga.length">
              <td colspan="5" class="py-3 text-stone-600">Tidak ada akun dengan tanda bahaya.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[14px] font-bold text-cam-ink mb-3">Dalam karantina · {{ karantina.length }}</h3>
      <ul class="divide-y divide-stone-100">
        <li v-for="a in karantina" :key="a.id" class="flex items-start justify-between gap-3 py-2.5 flex-wrap">
          <div class="min-w-0">
            <div class="text-[12.5px] font-semibold text-cam-ink truncate">{{ a.nama }} · {{ a.email }}</div>
            <div class="text-[11px] text-stone-600">Sejak {{ tanggal(a.sejak) }} oleh {{ a.oleh }} · {{ a.alasan }}</div>
          </div>
          <Link :href="a.analisa" class="btn-garis">Buka</Link>
        </li>
        <li v-if="!karantina.length" class="py-3 text-[12px] text-stone-600">Belum ada akun yang dikarantina.</li>
      </ul>
    </section>
  </div>
</template>
