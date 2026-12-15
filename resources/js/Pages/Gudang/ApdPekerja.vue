<script setup lang="ts">
/**
 * APD per pekerja (Update 81): kelengkapan APD wajib menurut matriks
 * jabatan dan masa pakai APD yang sedang dipegang, untuk seluruh pekerja
 * aktif. Keadaannya dihitung server (App\Support\Apd::keadaan).
 */
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import ApdNav from '../../Components/ApdNav.vue';

type BarisPekerja = {
  id: number; nama: string; induk: string | null; jabatan: string | null; departemen: string | null; mitra: string | null;
  keadaan: string; keadaanLabel: string; kurang: number; tempo: number; segera: number;
  berikut: { jenis: string; tanggal: string | null; sisa: number } | null;
  jenis: Array<{ jenis: string; nama: string; status: string; sifat: string }>;
};

const props = defineProps<{
  pekerja: BarisPekerja[];
  halaman: { kini: number; akhir: number; total: number };
  hitung: Record<string, number>;
  f: { q: string; jabatan: string | number; keadaan: string };
  opsi: { jabatan: Array<{ nilai: string; label: string }>; keadaan: Array<{ nilai: string; label: string }>; hariSegera: number };
  tautan: Record<string, string>;
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const untuk = (pola: string, id: number) => pola.replace('__ID__', String(id));

const warnaKeadaan: Record<string, string> = {
  kurang: 'bg-red-100 text-red-700', tempo: 'bg-orange-100 text-orange-700', segera: 'bg-amber-100 text-amber-800',
  lengkap: 'bg-emerald-100 text-emerald-700', tanpa_matriks: 'bg-stone-100 text-stone-600', tanpa_jabatan: 'bg-stone-100 text-stone-600',
};
const warnaJenis: Record<string, string> = {
  kurang: 'border-red-300 text-red-700', tempo: 'border-orange-300 text-orange-700', segera: 'border-amber-300 text-amber-800', lengkap: 'border-emerald-300 text-emerald-700',
};

const saring = reactive({ q: props.f.q, jabatan: String(props.f.jabatan ?? ''), keadaan: props.f.keadaan });

function cari(halaman = 1) {
  router.get(props.tautan.pekerja, {
    q: saring.q || undefined, jabatan: saring.jabatan || undefined, keadaan: saring.keadaan || undefined, page: halaman > 1 ? halaman : undefined,
  }, { preserveState: true, preserveScroll: true });
}
function pilihKeadaan(k: string) {
  saring.keadaan = saring.keadaan === k ? '' : k;
  cari();
}

const berikutTeks = (b: BarisPekerja['berikut']) => {
  if (!b) return '—';
  if (b.sisa < 0) return `${b.jenis} lewat ${Math.abs(b.sisa)} hari`;
  return b.sisa === 0 ? `${b.jenis} habis hari ini` : `${b.jenis} ${b.sisa} hari lagi (${b.tanggal})`;
};
</script>

<template>
  <Head title="APD per Pekerja" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <ApdNav :tautan="tautan" aktif="pekerja" />

    <section class="flex flex-wrap gap-2">
      <button v-for="k in opsi.keadaan" :key="k.nilai" type="button"
              class="rounded-full border px-3 py-1.5 text-[11px] font-bold"
              :class="saring.keadaan === k.nilai ? 'border-cam-ink bg-cam-ink text-white' : 'border-stone-200 bg-white text-stone-600'"
              @click="pilihKeadaan(k.nilai)">
        {{ k.label }} <span class="ml-1 opacity-70">{{ hitung[k.nilai] ?? 0 }}</span>
      </button>
    </section>

    <section :class="kartu">
      <form class="flex flex-wrap items-end gap-2" @submit.prevent="cari()">
        <input v-model="saring.q" type="search" placeholder="Cari nama, NIK, nomor induk, atau mitra" aria-label="Cari pekerja" class="min-w-[240px] flex-1 rounded-lg border-stone-200 text-[12px]" />
        <select v-model="saring.jabatan" aria-label="Jabatan" class="rounded-lg border-stone-200 text-[12px]">
          <option value="">Semua jabatan</option>
          <option v-for="j in opsi.jabatan" :key="j.nilai" :value="j.nilai">{{ j.label }}</option>
        </select>
        <button type="submit" class="rounded-lg bg-cam-ink px-4 py-2 text-[12px] font-bold text-white">Saring</button>
      </form>

      <p class="mt-3 text-[11px] text-stone-500">{{ halaman.total }} pekerja aktif. Yang paling mendesak di atas: kurang APD wajib, lewat masa pakai, lalu habis dalam {{ opsi.hariSegera }} hari.</p>
      <p v-if="!pekerja.length" class="mt-2 text-[12px] text-stone-400">Tidak ada pekerja pada saringan ini.</p>
      <div v-else class="mt-2 overflow-x-auto">
        <table class="w-full min-w-[860px] text-[12px]">
          <thead>
            <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
              <th class="py-2 pr-3">Pekerja</th><th class="py-2 pr-3">Keadaan</th><th class="py-2 pr-3">APD menurut matriks</th><th class="py-2 pr-3">Masa pakai terdekat</th><th class="py-2"></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="p in pekerja" :key="p.id" class="border-t border-stone-100 align-top">
              <td class="py-2 pr-3">
                <Link :href="untuk(tautan.kartu, p.id)" class="font-bold text-cam-ink hover:underline">{{ p.nama }}</Link>
                <span class="block text-[11px] text-stone-500">{{ [p.induk, p.jabatan, p.departemen].filter(Boolean).join(' · ') }}</span>
                <span v-if="p.mitra" class="block text-[11px] text-stone-500">{{ p.mitra }}</span>
              </td>
              <td class="py-2 pr-3">
                <span class="rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="warnaKeadaan[p.keadaan]">{{ p.keadaanLabel }}</span>
                <span v-if="p.kurang" class="mt-1 block text-[10.5px] font-bold text-red-700">kurang {{ p.kurang }} satuan</span>
              </td>
              <td class="py-2 pr-3">
                <span v-for="j in p.jenis" :key="j.jenis" class="mb-1 mr-1 inline-block rounded border px-1.5 py-0.5 text-[10.5px]" :class="warnaJenis[j.status] ?? 'border-stone-200 text-stone-500'">{{ j.nama }}</span>
                <span v-if="!p.jenis.length" class="text-stone-400">—</span>
              </td>
              <td class="py-2 pr-3" :class="p.berikut && p.berikut.sisa < 0 ? 'font-bold text-orange-700' : 'text-stone-600'">{{ berikutTeks(p.berikut) }}</td>
              <td class="py-2 text-right"><Link :href="untuk(tautan.kartu, p.id)" class="text-[11.5px] font-bold text-cam-orange-dark hover:underline">Kartu APD</Link></td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="halaman.akhir > 1" class="mt-3 flex items-center justify-between text-[11.5px]">
        <button type="button" class="rounded-lg border border-stone-200 px-3 py-1.5 font-bold text-stone-600 disabled:opacity-40" :disabled="halaman.kini <= 1" @click="cari(halaman.kini - 1)">Sebelumnya</button>
        <span class="text-stone-500">Halaman {{ halaman.kini }} dari {{ halaman.akhir }}</span>
        <button type="button" class="rounded-lg border border-stone-200 px-3 py-1.5 font-bold text-stone-600 disabled:opacity-40" :disabled="halaman.kini >= halaman.akhir" @click="cari(halaman.kini + 1)">Berikutnya</button>
      </div>
    </section>
  </div>
</template>
