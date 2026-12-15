<script setup lang="ts">
/**
 * Dasbor limbah B3 (Update 82).
 *
 * Seluruh angka dihitung server dari App\Support\LimbahB3, sama dengan
 * logbook, halaman TPS, dan neraca: sisa tiap kelompok di TPS, batas
 * simpannya menurut Permen LHK 6/2021 Pasal 79, dan beratnya dalam
 * kilogram dari faktor satuan jenis limbahnya.
 */
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import KartuGrafik from '../../Grafik/KartuGrafik.vue';
import Kolom from '../../Grafik/Kolom.vue';
import Batang from '../../Grafik/Batang.vue';
import Donat from '../../Grafik/Donat.vue';
import LimbahNav from '../../Components/LimbahNav.vue';

type JenisIsi = { jenisId: number; label: string | null; kategori: number | null; satuan: string | null; sisa: number; kg: number; kelompok: number; terdekat: number | null };
type Kelompok = {
  id: number; nomor: string; tps: string | null; jenis: string | null; kategori: number | null; satuan: string | null;
  dihasilkan: string | null; masuk: string | null; sisa: number; jumlah: number; berlabel: boolean;
  masaSimpanHari: number; batasSimpan: string | null; sisaHari: number | null;
};

const props = defineProps<{
  ringkas: {
    tersimpanKg: number; kelompok: number; lewat: number; lewatKg: number; segera: number;
    masukBulanIni: number; keluarBulanIni: number; tanpaManifes: number; tanpaLabel: number;
    inspeksi30: number; skor30: number | null; semesterLalu: string; dilaporkan: string | null; jenisAktif: number;
  };
  tren: { label: string[]; masuk: number[]; keluar: number[] };
  stokJenis: Array<{ label: string | null; nilai: number; keadaan: 'baik' | 'ingat' | 'gawat' | 'netral' }>;
  perTujuan: Array<{ label: string; nilai: number }>;
  tps: Array<{ id: number; kode: string; nama: string; kapasitas: number | null; kg: number; persen: number | null; kelompok: number; jenis: JenisIsi[] }>;
  terdekat: Kelompok[];
  alerts: Array<{ kode: string; level: string; judul: string; ket: string; saran: string }>;
  opsi: { hariSegera: number; tpsIngat: number; tpsGawat: number };
  bolehKelola: boolean;
  tautan: Record<string, string>;
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const angka = (v: number | null | undefined, d = 1) => v === null || v === undefined ? '—' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);
const ton = (kg: number) => kg >= 1000 ? `${angka(kg / 1000, 2)} ton` : `${angka(kg)} kg`;

const adaTren = computed(() => props.tren.masuk.some((n, i) => n + props.tren.keluar[i] > 0));
const totalMasuk = computed(() => props.tren.masuk.reduce((a, b) => a + b, 0));
const barisJenis = computed(() => props.stokJenis.map((j) => ({ label: j.label ?? 'Tanpa nama', nilai: j.nilai, keadaan: j.keadaan })));

const warnaIsi = (p: number | null) => p === null ? 'bg-stone-300' : p >= props.opsi.tpsGawat ? 'bg-red-500' : p >= props.opsi.tpsIngat ? 'bg-amber-500' : 'bg-emerald-500';
const teksSisa = (s: number | null) => {
  if (s === null) return '—';
  if (s < 0) return `lewat ${Math.abs(s)} hari`;
  return s === 0 ? 'batasnya hari ini' : `${s} hari lagi`;
};
const warnaSisa = (s: number | null) => s === null ? 'text-stone-500' : s < 0 ? 'font-bold text-red-700' : s <= props.opsi.hariSegera ? 'font-bold text-amber-700' : 'text-stone-600';
</script>

<template>
  <Head title="Limbah B3" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <LimbahNav :tautan="tautan" aktif="dasbor" />

    <section v-if="alerts.length" class="grid gap-3 md:grid-cols-2">
      <div v-for="p in alerts" :key="p.kode" class="rounded-2xl border p-4" :class="p.level === 'tinggi' ? 'border-red-100 bg-red-50' : 'border-amber-100 bg-amber-50'">
        <p class="text-[12.5px] font-bold" :class="p.level === 'tinggi' ? 'text-red-700' : 'text-amber-800'">{{ p.judul }}</p>
        <p class="mt-1 text-[11.5px] text-stone-600">{{ p.ket }}</p>
        <p class="mt-1 text-[11.5px] text-stone-500"><span class="font-bold">Saran:</span> {{ p.saran }}</p>
      </div>
    </section>

    <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Tersimpan di TPS</p>
        <p class="mt-1 text-[26px] font-extrabold text-cam-ink">{{ ton(ringkas.tersimpanKg) }}</p>
        <p class="text-[11px] text-stone-500">{{ ringkas.kelompok }} kelompok · {{ ringkas.jenisAktif }} jenis limbah aktif</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Lewat batas simpan</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="ringkas.lewat ? 'text-red-700' : 'text-emerald-700'">{{ ringkas.lewat }}</p>
        <p class="text-[11px] text-stone-500">kelompok · {{ ton(ringkas.lewatKg) }} · {{ ringkas.segera }} lagi dalam {{ opsi.hariSegera }} hari</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Bulan ini</p>
        <p class="mt-1 text-[26px] font-extrabold text-cam-ink">{{ ton(ringkas.masukBulanIni) }}</p>
        <p class="text-[11px] text-stone-500">masuk TPS · {{ ton(ringkas.keluarBulanIni) }} diserahkan</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Laporan semester lalu</p>
        <p class="mt-1 text-[15px] font-extrabold" :class="ringkas.dilaporkan ? 'text-emerald-700' : 'text-amber-700'">{{ ringkas.dilaporkan ? 'Dilaporkan ' + ringkas.dilaporkan : 'Belum dicatat' }}</p>
        <p class="text-[11px] text-stone-500">{{ ringkas.semesterLalu }}</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Tanpa nomor manifes</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="ringkas.tanpaManifes ? 'text-amber-700' : 'text-cam-ink'">{{ ringkas.tanpaManifes }}</p>
        <p class="text-[11px] text-stone-500">penyerahan · lengkapi di logbook keluar</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Belum berlabel</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="ringkas.tanpaLabel ? 'text-amber-700' : 'text-cam-ink'">{{ ringkas.tanpaLabel }}</p>
        <p class="text-[11px] text-stone-500">kelompok di TPS</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Inspeksi TPS 30 hari</p>
        <p class="mt-1 text-[26px] font-extrabold text-cam-ink">{{ ringkas.inspeksi30 }}</p>
        <p class="text-[11px] text-stone-500">rata-rata skor {{ ringkas.skor30 === null ? '—' : angka(ringkas.skor30) + '%' }}</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Alur pengelolaan</p>
        <ul class="mt-1 space-y-0.5 text-[11px] text-stone-600">
          <li><Link :href="tautan.logbook" class="hover:underline">Catat limbah masuk TPS</Link></li>
          <li><Link :href="tautan.tps" class="hover:underline">Inspeksi TPS</Link></li>
          <li><Link :href="tautan.logbook" class="hover:underline">Serahkan kepada pihak berizin</Link></li>
          <li><Link :href="tautan.neraca" class="hover:underline">Neraca dan laporan semester</Link></li>
        </ul>
      </div>
    </section>

    <!-- ═══════════ grafik ═══════════ -->
    <section class="grid gap-4 lg:grid-cols-2">
      <KartuGrafik judul="Limbah masuk TPS dan diserahkan per bulan" catatan="Dalam kilogram, 12 bulan terakhir." :angka="`${ton(totalMasuk)} masuk`">
        <Kolom v-if="adaTren" :label="tren.label" :deret="[{ nama: 'Masuk TPS', nilai: tren.masuk, warna: '#0EA5E9' }, { nama: 'Diserahkan', nilai: tren.keluar, warna: '#059669' }]" satuan="kg" />
        <p v-else class="py-6 text-center text-[12px] text-stone-400">Belum ada limbah yang dicatat dalam 12 bulan terakhir.</p>
        <template #tabel>
          <table>
            <thead><tr><th class="text-left">Bulan</th><th class="text-right">Masuk (kg)</th><th class="text-right">Diserahkan (kg)</th></tr></thead>
            <tbody><tr v-for="(l, i) in tren.label" :key="l"><td>{{ l }}</td><td class="text-right">{{ angka(tren.masuk[i]) }}</td><td class="text-right">{{ angka(tren.keluar[i]) }}</td></tr></tbody>
          </table>
        </template>
      </KartuGrafik>
      <KartuGrafik judul="Isi TPS per jenis limbah" :catatan="`Dalam kilogram. Merah ada yang lewat batas simpan, kuning ada yang habis dalam ${opsi.hariSegera} hari.`" :angka="ton(ringkas.tersimpanKg)">
        <Batang v-if="barisJenis.length" :baris="barisJenis" satuan="kg" />
        <p v-else class="py-6 text-center text-[12px] text-stone-400">TPS kosong.</p>
        <template #tabel>
          <table>
            <thead><tr><th class="text-left">Jenis</th><th class="text-right">kg</th></tr></thead>
            <tbody><tr v-for="j in stokJenis" :key="j.label ?? ''"><td>{{ j.label }}</td><td class="text-right">{{ angka(j.nilai) }}</td></tr></tbody>
          </table>
        </template>
      </KartuGrafik>
      <KartuGrafik judul="Penyerahan menurut tujuan" catatan="Dalam kilogram, 12 bulan terakhir." :angka="`${perTujuan.length} tujuan`">
        <Donat v-if="perTujuan.length" :bagian="perTujuan" />
        <p v-else class="py-6 text-center text-[12px] text-stone-400">Belum ada penyerahan dalam 12 bulan terakhir.</p>
        <template #tabel>
          <table>
            <thead><tr><th class="text-left">Tujuan</th><th class="text-right">kg</th></tr></thead>
            <tbody><tr v-for="t in perTujuan" :key="t.label"><td>{{ t.label }}</td><td class="text-right">{{ angka(t.nilai) }}</td></tr></tbody>
          </table>
        </template>
      </KartuGrafik>

      <!-- ═══════════ isi TPS ═══════════ -->
      <div :class="kartu">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
          <h2 class="text-[14px] font-bold text-cam-ink">Isi TPS</h2>
          <Link :href="tautan.tps" class="text-[11.5px] font-bold text-cam-orange-dark hover:underline">TPS dan inspeksi</Link>
        </div>
        <p class="text-[11.5px] text-stone-500">Terhadap kapasitas yang dicatat; kuning mulai {{ opsi.tpsIngat }}%, merah mulai {{ opsi.tpsGawat }}%.</p>
        <p v-if="!tps.length" class="mt-2 text-[12px] text-stone-400">Belum ada TPS aktif. Daftarkan di halaman data limbah B3.</p>
        <ul v-else class="mt-3 space-y-3">
          <li v-for="t in tps" :key="t.id">
            <div class="flex items-baseline justify-between gap-2 text-[12px]">
              <span class="font-bold text-cam-ink">{{ t.kode }} <span class="font-normal text-stone-500">{{ t.nama }}</span></span>
              <span class="text-stone-600">{{ ton(t.kg) }}<span v-if="t.kapasitas"> dari {{ ton(t.kapasitas) }}</span></span>
            </div>
            <div class="mt-1 h-2 overflow-hidden rounded-full bg-stone-100" role="img" :aria-label="`Isi ${t.kode} ${t.persen === null ? 'tanpa kapasitas' : angka(t.persen) + ' persen'}`">
              <div class="h-full rounded-full" :class="warnaIsi(t.persen)" :style="{ width: Math.min(100, t.persen ?? 0) + '%' }"></div>
            </div>
            <p class="mt-0.5 text-[10.5px] text-stone-500">{{ t.persen === null ? 'Kapasitas belum dicatat' : angka(t.persen) + '% terisi' }} · {{ t.kelompok }} kelompok</p>
          </li>
        </ul>
      </div>
    </section>

    <!-- ═══════════ kelompok terdekat batasnya ═══════════ -->
    <section :class="kartu">
      <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="text-[14px] font-bold text-cam-ink">Kelompok yang paling dekat batas simpannya</h2>
        <Link :href="tautan.logbook" class="text-[11.5px] font-bold text-cam-orange-dark hover:underline">Logbook TPS</Link>
      </div>
      <p class="text-[11.5px] text-stone-500">Batas simpan dihitung sejak limbah dihasilkan, bukan sejak masuk TPS. Penyerahan mengeluarkan yang tertua lebih dulu.</p>
      <p v-if="!terdekat.length" class="mt-2 text-[12px] text-stone-400">Tidak ada limbah tersimpan.</p>
      <div v-else class="mt-3 overflow-x-auto">
        <table class="w-full min-w-[760px] text-[12px]">
          <thead>
            <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
              <th class="py-2 pr-3">Nomor</th><th class="py-2 pr-3">Jenis</th><th class="py-2 pr-3">TPS</th><th class="py-2 pr-3 text-right">Sisa</th>
              <th class="py-2 pr-3">Dihasilkan</th><th class="py-2 pr-3">Batas simpan</th><th class="py-2">Sisa waktu</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="k in terdekat" :key="k.id" class="border-t border-stone-100">
              <td class="py-2 pr-3 font-bold text-cam-ink">{{ k.nomor }}<span v-if="!k.berlabel" class="ml-1 rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-bold text-amber-800">tanpa label</span></td>
              <td class="py-2 pr-3">{{ k.jenis }}<span class="block text-[10.5px] text-stone-500">Kategori {{ k.kategori }} · masa simpan {{ k.masaSimpanHari }} hari</span></td>
              <td class="py-2 pr-3">{{ k.tps }}</td>
              <td class="py-2 pr-3 text-right">{{ angka(k.sisa, 2) }} {{ k.satuan }}</td>
              <td class="py-2 pr-3">{{ k.dihasilkan }}</td>
              <td class="py-2 pr-3">{{ k.batasSimpan }}</td>
              <td class="py-2" :class="warnaSisa(k.sisaHari)">{{ teksSisa(k.sisaHari) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
