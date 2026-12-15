<script setup lang="ts">
/**
 * TPS dan inspeksi limbah B3 (Update 82).
 *
 * Isi tiap TPS dihitung server dari sisa kelompok di logbook. Inspeksi
 * memeriksa dua belas butir; temuan menjadi tindak lanjut modul
 * lingkungan, berprioritas tinggi bila butirnya kritis.
 */
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import KartuGrafik from '../../Grafik/KartuGrafik.vue';
import Kolom from '../../Grafik/Kolom.vue';
import Batang from '../../Grafik/Batang.vue';
import LimbahNav from '../../Components/LimbahNav.vue';

type JenisIsi = { jenisId: number; label: string | null; satuan: string | null; sisa: number; kg: number; kelompok: number; terdekat: number | null };
type Inspeksi = { id: number; tps: string | null; tpsId: number; waktu: string | null; pemeriksa: string; skor: number | null; butirTemuan: string[]; kritis: boolean; temuan: string | null };
type Tps = {
  id: number; kode: string; nama: string; fasilitasLabel: string; lokasi: string | null; koordinat: string | null;
  nomorPersetujuan: string | null; tanggalPersetujuan: string | null; kapasitasKg: number | null; aktif: boolean;
  kg: number; persen: number | null; kelompok: number; jenis: JenisIsi[]; terakhir: Inspeksi | null; sejakHari: number | null; perluInspeksi: boolean;
};

const props = defineProps<{
  tps: Tps[];
  butir: Array<{ kunci: string; butir: string; uraian: string; kritis: boolean }>;
  riwayat: Inspeksi[];
  tren: { label: string[]; skor: Array<number | null>; jumlah: number[] };
  butirSering: Array<{ label: string; nilai: number }>;
  tindak: Array<{ id: number; judul: string; prioritas: string; status: string; target: string | null; terlambat: boolean }>;
  opsi: { hariInspeksi: number; tpsIngat: number; tpsGawat: number; kini: string };
  bolehKelola: boolean;
  tautan: Record<string, string>;
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const angka = (v: number | null | undefined, d = 1) => v === null || v === undefined ? '—' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);
const ton = (kg: number) => kg >= 1000 ? `${angka(kg / 1000, 2)} ton` : `${angka(kg)} kg`;
const warnaIsi = (p: number | null) => p === null ? 'bg-stone-300' : p >= props.opsi.tpsGawat ? 'bg-red-500' : p >= props.opsi.tpsIngat ? 'bg-amber-500' : 'bg-emerald-500';
const warnaSkor = (s: number | null) => s === null ? 'text-stone-400' : s >= 90 ? 'text-emerald-700' : s >= 75 ? 'text-amber-700' : 'text-red-700';

const tpsAktif = computed(() => props.tps.filter((t) => t.aktif));
const adaTren = computed(() => props.tren.jumlah.some((n) => n > 0));

const PILIHAN: Array<{ nilai: 'baik' | 'temuan' | 'na'; label: string }> = [
  { nilai: 'baik', label: 'Baik' },
  { nilai: 'temuan', label: 'Temuan' },
  { nilai: 'na', label: 'Tidak berlaku' },
];

const form = useForm({
  tps: (tpsAktif.value.find((t) => t.perluInspeksi)?.id ?? tpsAktif.value[0]?.id ?? '') as number | string,
  waktu: props.opsi.kini,
  pemeriksa: '',
  hasil: Object.fromEntries(props.butir.map((b) => [b.kunci, ''])) as Record<string, string>,
  temuan: '',
});
const adaTemuan = computed(() => Object.values(form.hasil).includes('temuan'));
const terisi = computed(() => Object.values(form.hasil).filter((v) => v !== '').length);
function sisanyaBaik() {
  for (const b of props.butir) if (form.hasil[b.kunci] === '') form.hasil[b.kunci] = 'baik';
}
function simpan() {
  form.transform((d) => ({ waktu: d.waktu, pemeriksa: d.pemeriksa, hasil: d.hasil, temuan: d.temuan }))
    .post(props.tautan.inspeksi.replace('__ID__', String(form.tps)), {
      preserveScroll: true,
      onSuccess: () => {
        form.reset('temuan');
        form.hasil = Object.fromEntries(props.butir.map((b) => [b.kunci, ''])) as Record<string, string>;
      },
    });
}
</script>

<template>
  <Head title="TPS & Inspeksi Limbah B3" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <LimbahNav :tautan="tautan" aktif="tps" />

    <!-- ═══════════ kartu TPS ═══════════ -->
    <section v-if="!tps.length" :class="kartu">
      <p class="text-[12px] text-stone-500">Belum ada TPS. Daftarkan di <Link :href="tautan.daftar" class="font-bold text-cam-orange-dark hover:underline">data limbah B3</Link>.</p>
    </section>
    <section v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
      <div v-for="t in tps" :key="t.id" :class="[kartu, t.aktif ? '' : 'opacity-60']">
        <div class="flex items-start justify-between gap-2">
          <div>
            <p class="text-[14px] font-bold text-cam-ink">{{ t.kode }} <span v-if="!t.aktif" class="text-[11px] font-normal text-stone-500">nonaktif</span></p>
            <p class="text-[11.5px] text-stone-500">{{ t.nama }} · {{ t.fasilitasLabel }}</p>
          </div>
          <span v-if="t.perluInspeksi" class="rounded-full bg-amber-50 px-2 py-0.5 text-[10.5px] font-bold text-amber-800">perlu inspeksi</span>
        </div>
        <p class="mt-2 text-[12px] text-stone-600">{{ ton(t.kg) }}<span v-if="t.kapasitasKg"> dari {{ ton(t.kapasitasKg) }}</span> · {{ t.kelompok }} kelompok</p>
        <div class="mt-1 h-2 overflow-hidden rounded-full bg-stone-100" role="img" :aria-label="`Isi ${t.kode} ${t.persen === null ? 'tanpa kapasitas' : angka(t.persen) + ' persen'}`">
          <div class="h-full rounded-full" :class="warnaIsi(t.persen)" :style="{ width: Math.min(100, t.persen ?? 0) + '%' }"></div>
        </div>
        <ul v-if="t.jenis.length" class="mt-2 space-y-0.5 text-[11px] text-stone-600">
          <li v-for="j in t.jenis" :key="j.jenisId">
            {{ j.label }}: {{ angka(j.sisa, 2) }} {{ j.satuan }}
            <span v-if="j.terdekat !== null" :class="j.terdekat < 0 ? 'font-bold text-red-700' : j.terdekat <= 14 ? 'font-bold text-amber-700' : 'text-stone-500'">
              ({{ j.terdekat < 0 ? `lewat ${Math.abs(j.terdekat)} hari` : `${j.terdekat} hari lagi` }})
            </span>
          </li>
        </ul>
        <p class="mt-2 text-[11px] text-stone-500">
          Persetujuan: {{ t.nomorPersetujuan || 'belum dicatat' }}<template v-if="t.tanggalPersetujuan">, {{ t.tanggalPersetujuan }}</template>
        </p>
        <p class="text-[11px] text-stone-500">
          Inspeksi terakhir:
          <template v-if="t.terakhir">{{ t.terakhir.waktu }}, skor <span class="font-bold" :class="warnaSkor(t.terakhir.skor)">{{ angka(t.terakhir.skor) }}%</span></template>
          <template v-else>belum pernah</template>
        </p>
      </div>
    </section>

    <!-- ═══════════ catat inspeksi ═══════════ -->
    <section v-if="tpsAktif.length" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Catat inspeksi TPS</h2>
      <p class="text-[11.5px] text-stone-500">TPS yang berisi limbah diinspeksi paling lambat tiap {{ opsi.hariInspeksi }} hari (kebijakan aplikasi). Butir bertanda kritis yang bertemuan menjadi tindak lanjut berprioritas tinggi.</p>
      <form class="mt-3 space-y-3" @submit.prevent="simpan">
        <div class="grid gap-3 md:grid-cols-3">
          <label class="text-[11px] font-bold text-stone-600">TPS
            <select v-model="form.tps" required :class="masukan">
              <option v-for="t in tpsAktif" :key="t.id" :value="t.id">{{ t.kode }} · {{ t.nama }}</option>
            </select>
          </label>
          <label class="text-[11px] font-bold text-stone-600">Waktu inspeksi
            <input v-model="form.waktu" type="datetime-local" required :max="opsi.kini" :class="masukan" />
            <span v-if="form.errors.waktu" class="mt-1 block font-normal text-red-700">{{ form.errors.waktu }}</span>
          </label>
          <label class="text-[11px] font-bold text-stone-600">Pemeriksa
            <input v-model="form.pemeriksa" type="text" required maxlength="120" :class="masukan" />
            <span v-if="form.errors.pemeriksa" class="mt-1 block font-normal text-red-700">{{ form.errors.pemeriksa }}</span>
          </label>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full min-w-[640px] text-[12px]">
            <thead>
              <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
                <th class="py-1.5 pr-3">Butir</th><th v-for="p in PILIHAN" :key="p.nilai" class="py-1.5 pr-3 text-center">{{ p.label }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="b in butir" :key="b.kunci" class="border-t border-stone-100 align-top">
                <td class="py-1.5 pr-3">
                  <span class="font-bold text-cam-ink">{{ b.butir }}</span>
                  <span v-if="b.kritis" class="ml-1 rounded bg-red-50 px-1.5 py-0.5 text-[10px] font-bold text-red-700">kritis</span>
                  <span class="block text-[10.5px] text-stone-500">{{ b.uraian }}</span>
                </td>
                <td v-for="p in PILIHAN" :key="p.nilai" class="py-1.5 pr-3 text-center">
                  <input v-model="form.hasil[b.kunci]" type="radio" :name="`butir-${b.kunci}`" :value="p.nilai" :aria-label="`${b.butir}: ${p.label}`" />
                </td>
              </tr>
            </tbody>
          </table>
          <p v-if="form.errors.hasil" class="mt-1 text-[11px] text-red-700">{{ form.errors.hasil }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-3 text-[11.5px]">
          <span class="text-stone-500">{{ terisi }} dari {{ butir.length }} butir terisi.</span>
          <button type="button" class="font-bold text-cam-orange-dark hover:underline" @click="sisanyaBaik">Sisanya baik</button>
        </div>
        <label class="block text-[11px] font-bold text-stone-600">Uraian temuan<span v-if="adaTemuan" class="text-red-700"> (wajib)</span>
          <textarea v-model="form.temuan" rows="2" maxlength="2000" :required="adaTemuan" placeholder="mis. dua drum oli bekas berkarat di blok B, bak ceceran setengah penuh" :class="masukan"></textarea>
          <span v-if="form.errors.temuan" class="mt-1 block font-normal text-red-700">{{ form.errors.temuan }}</span>
        </label>
        <button type="submit" class="rounded-lg bg-cam-ink px-4 py-2 text-[12px] font-bold text-white disabled:opacity-50" :disabled="form.processing || terisi < butir.length">Simpan inspeksi</button>
      </form>
    </section>

    <!-- ═══════════ grafik ═══════════ -->
    <section class="grid gap-4 lg:grid-cols-2">
      <KartuGrafik judul="Inspeksi TPS per bulan" catatan="Kolom jumlah inspeksi, garis rata-rata skor." :angka="`${riwayat.length} terakhir`">
        <Kolom v-if="adaTren" :label="tren.label" :deret="[{ nama: 'Inspeksi', nilai: tren.jumlah, warna: '#94A3B8' }]" :garis="{ nama: 'Skor rata-rata', nilai: tren.skor, warna: '#059669' }" satuan="inspeksi" />
        <p v-else class="py-6 text-center text-[12px] text-stone-400">Belum ada inspeksi dalam 12 bulan terakhir.</p>
        <template #tabel>
          <table>
            <thead><tr><th class="text-left">Bulan</th><th class="text-right">Inspeksi</th><th class="text-right">Skor</th></tr></thead>
            <tbody><tr v-for="(l, i) in tren.label" :key="l"><td>{{ l }}</td><td class="text-right">{{ tren.jumlah[i] }}</td><td class="text-right">{{ tren.skor[i] === null ? '—' : angka(tren.skor[i]) + '%' }}</td></tr></tbody>
          </table>
        </template>
      </KartuGrafik>
      <KartuGrafik judul="Butir yang paling sering bertemuan" catatan="12 bulan terakhir." :angka="`${butirSering.length} butir`">
        <Batang v-if="butirSering.length" :baris="butirSering" satuan="temuan" />
        <p v-else class="py-6 text-center text-[12px] text-stone-400">Belum ada temuan.</p>
        <template #tabel>
          <table>
            <thead><tr><th class="text-left">Butir</th><th class="text-right">Temuan</th></tr></thead>
            <tbody><tr v-for="b in butirSering" :key="b.label"><td>{{ b.label }}</td><td class="text-right">{{ b.nilai }}</td></tr></tbody>
          </table>
        </template>
      </KartuGrafik>
    </section>

    <!-- ═══════════ tindak lanjut dan riwayat ═══════════ -->
    <section class="grid gap-4 lg:grid-cols-2">
      <div :class="kartu">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
          <h2 class="text-[14px] font-bold text-cam-ink">Tindak lanjut terbuka</h2>
          <Link :href="tautan.tindak" class="text-[11.5px] font-bold text-cam-orange-dark hover:underline">Kelola di dasbor lingkungan</Link>
        </div>
        <p v-if="!tindak.length" class="mt-2 text-[12px] text-stone-400">Tidak ada tindak lanjut limbah B3 yang terbuka.</p>
        <ul v-else class="mt-2 divide-y divide-stone-100">
          <li v-for="t in tindak" :key="t.id" class="py-2">
            <p class="text-[12px] font-bold text-cam-ink">{{ t.judul }}</p>
            <p class="text-[11px]" :class="t.terlambat ? 'font-bold text-red-700' : 'text-stone-500'">{{ t.status }} · prioritas {{ t.prioritas }} · target {{ t.target || '—' }}</p>
          </li>
        </ul>
      </div>
      <div :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Riwayat inspeksi</h2>
        <p v-if="!riwayat.length" class="mt-2 text-[12px] text-stone-400">Belum ada inspeksi.</p>
        <ul v-else class="mt-2 divide-y divide-stone-100">
          <li v-for="r in riwayat" :key="r.id" class="flex items-start justify-between gap-2 py-2">
            <div class="min-w-0">
              <p class="text-[12px] font-bold text-cam-ink">{{ r.tps }} <span class="font-normal text-stone-500">· {{ r.waktu }} · {{ r.pemeriksa }}</span></p>
              <p v-if="r.butirTemuan.length" class="text-[11px]" :class="r.kritis ? 'text-red-700' : 'text-amber-700'">Temuan: {{ r.butirTemuan.join(', ') }}</p>
              <p v-if="r.temuan" class="text-[11px] text-stone-600">{{ r.temuan }}</p>
            </div>
            <p class="text-[15px] font-extrabold" :class="warnaSkor(r.skor)">{{ r.skor === null ? '—' : angka(r.skor) + '%' }}</p>
          </li>
        </ul>
      </div>
    </section>
  </div>
</template>
