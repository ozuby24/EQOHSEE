<script setup lang="ts">
/**
 * Dasbor APD pekerja (Update 81).
 *
 * Seluruh angka dihitung server dari App\Support\Apd, sama dengan
 * halaman matriks, daftar pekerja, dan kartu tiap pekerja: kelengkapan
 * menurut matriks jabatan, masa pakai dari tanggal serah dan masa pakai
 * barang di Gudang, kepatuhan dari observasi lapangan.
 */
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import KartuGrafik from '../../Grafik/KartuGrafik.vue';
import Kolom from '../../Grafik/Kolom.vue';
import Batang from '../../Grafik/Batang.vue';
import ApdNav from '../../Components/ApdNav.vue';

type JenisRingkas = { jenis: string; nama: string; status: string; sifat: string };
type BarisPekerja = {
  id: number; nama: string; induk: string | null; jabatan: string | null; departemen: string | null; mitra: string | null;
  keadaan: string; keadaanLabel: string; kurang: number; tempo: number; segera: number;
  berikut: { jenis: string; tanggal: string | null; sisa: number } | null; jenis: JenisRingkas[];
};
type Perkiraan = {
  jenis: string; nama: string; kurang: number; lewat: number; d30: number; d90: number;
  perlu30: number; perlu90: number; stok: number; selisih90: number;
};

const props = defineProps<{
  ringkas: {
    pekerja: number; dihitung: number; lengkap: number; persenLengkap: number | null; kurang: number; tanpaMatriks: number;
    tempo: number; segera: number; kepatuhan30: number | null; observasi30: number; diamati30: number;
    tunggu: number; tungguB3: number; serahBulanIni: number; jabatanMatriks: number;
  };
  perkiraan: Perkiraan[];
  tren: {
    label: string[]; baru: number[]; ganti: number[]; tambahan: number[];
    kepatuhan: Array<number | null>; observasi: number[];
  };
  perJenis: Array<{ jenis: string; nama: string; diamati: number; patuh: number; persen: number | null }>;
  perlu: BarisPekerja[];
  alerts: Array<{ kode: string; level: string; judul: string; ket: string; saran: string }>;
  opsi: { target: number; batasGawat: number; hariSegera: number; hariPerkiraan: number };
  tautan: Record<string, string>;
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const untuk = (pola: string, id: number) => pola.replace('__ID__', String(id));
const angka = (v: number | null | undefined, d = 1) => v === null || v === undefined ? '—' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);

const warnaKeadaan: Record<string, string> = {
  kurang: 'bg-red-100 text-red-700', tempo: 'bg-orange-100 text-orange-700', segera: 'bg-amber-100 text-amber-800',
  lengkap: 'bg-emerald-100 text-emerald-700', tanpa_matriks: 'bg-stone-100 text-stone-600', tanpa_jabatan: 'bg-stone-100 text-stone-600',
};
const warnaJenis: Record<string, string> = {
  kurang: 'border-red-300 text-red-700', tempo: 'border-orange-300 text-orange-700', segera: 'border-amber-300 text-amber-800', lengkap: 'border-emerald-300 text-emerald-700',
};
const warnaPersen = (p: number | null) => p === null ? 'text-stone-400' : p >= props.opsi.target ? 'text-emerald-700' : p >= props.opsi.batasGawat ? 'text-amber-700' : 'text-red-700';
const keadaanPersen = (p: number | null): 'baik' | 'ingat' | 'gawat' | 'netral' =>
  p === null ? 'netral' : p >= props.opsi.target ? 'baik' : p >= props.opsi.batasGawat ? 'ingat' : 'gawat';

const adaSerah = computed(() => props.tren.baru.some((n, i) => n + props.tren.ganti[i] + props.tren.tambahan[i] > 0));
const adaObservasi = computed(() => props.tren.observasi.some((n) => n > 0));
const totalSerah = computed(() => props.tren.baru.concat(props.tren.ganti, props.tren.tambahan).reduce((a, b) => a + b, 0));
const deretSerah = computed(() => [
  { nama: 'Pertama kali', nilai: props.tren.baru, warna: '#0EA5E9' },
  { nama: 'Penggantian', nilai: props.tren.ganti, warna: '#F59E0B' },
  { nama: 'Tambahan', nilai: props.tren.tambahan, warna: '#8B5CF6' },
]);
const barisJenis = computed(() => props.perJenis.map((j) => ({ label: j.nama, nilai: j.persen ?? 0, keadaan: keadaanPersen(j.persen) })));
const adaPerkiraan = computed(() => props.perkiraan.some((p) => p.perlu90 > 0 || p.stok > 0));

const berikutTeks = (b: BarisPekerja['berikut']) => {
  if (!b) return '—';
  if (b.sisa < 0) return `${b.jenis} lewat ${Math.abs(b.sisa)} hari`;
  return b.sisa === 0 ? `${b.jenis} habis hari ini` : `${b.jenis} ${b.sisa} hari lagi`;
};
</script>

<template>
  <Head title="APD Pekerja" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <ApdNav :tautan="tautan" aktif="dasbor" />

    <section v-if="alerts.length" class="grid gap-3 md:grid-cols-2">
      <div v-for="p in alerts" :key="p.kode" class="rounded-2xl border p-4" :class="p.level === 'tinggi' ? 'border-red-100 bg-red-50' : 'border-amber-100 bg-amber-50'">
        <p class="text-[12.5px] font-bold" :class="p.level === 'tinggi' ? 'text-red-700' : 'text-amber-800'">{{ p.judul }}</p>
        <p class="mt-1 text-[11.5px] text-stone-600">{{ p.ket }}</p>
        <p class="mt-1 text-[11.5px] text-stone-500"><span class="font-bold">Saran:</span> {{ p.saran }}</p>
      </div>
    </section>

    <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">APD lengkap</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="warnaPersen(ringkas.persenLengkap)">{{ ringkas.persenLengkap === null ? '—' : angka(ringkas.persenLengkap) + '%' }}</p>
        <p class="text-[11px] text-stone-500">{{ ringkas.lengkap }} dari {{ ringkas.dihitung }} pekerja yang jabatannya bermatriks</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Kurang APD wajib</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="ringkas.kurang ? 'text-red-700' : 'text-cam-ink'">{{ ringkas.kurang }}</p>
        <p class="text-[11px] text-stone-500">pekerja aktif · {{ ringkas.tanpaMatriks }} belum terpetakan ke matriks</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Masa pakai</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="ringkas.tempo ? 'text-orange-700' : 'text-cam-ink'">{{ ringkas.tempo }}</p>
        <p class="text-[11px] text-stone-500">APD lewat masa pakai · {{ ringkas.segera }} habis dalam {{ opsi.hariSegera }} hari</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Kepatuhan 30 hari</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="warnaPersen(ringkas.kepatuhan30)">{{ ringkas.kepatuhan30 === null ? '—' : angka(ringkas.kepatuhan30) + '%' }}</p>
        <p class="text-[11px] text-stone-500">{{ ringkas.observasi30 }} observasi · {{ ringkas.diamati30 }} pemakaian diamati · target {{ opsi.target }}%</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Diserahkan bulan ini</p>
        <p class="mt-1 text-[26px] font-extrabold text-cam-ink">{{ ringkas.serahBulanIni }}</p>
        <p class="text-[11px] text-stone-500">satuan APD dari stok gudang</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Menunggu pemusnahan</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="ringkas.tungguB3 ? 'text-red-700' : 'text-cam-ink'">{{ ringkas.tunggu }}</p>
        <p class="text-[11px]" :class="ringkas.tungguB3 ? 'font-bold text-red-700' : 'text-stone-500'">{{ ringkas.tungguB3 }} terkontaminasi B3</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Pekerja aktif</p>
        <p class="mt-1 text-[26px] font-extrabold text-cam-ink">{{ ringkas.pekerja }}</p>
        <p class="text-[11px] text-stone-500">{{ ringkas.jabatanMatriks }} jabatan sudah bermatriks APD</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Siklus Pasal 7</p>
        <ul class="mt-1 space-y-0.5 text-[11px] text-stone-600">
          <li><Link :href="tautan.matriks" class="hover:underline">Identifikasi kebutuhan</Link></li>
          <li><Link :href="tautan.pekerja" class="hover:underline">Penyerahan dan penggantian</Link></li>
          <li><Link :href="tautan.kepatuhan" class="hover:underline">Inspeksi pemakaian</Link></li>
          <li><Link :href="tautan.pemusnahan" class="hover:underline">Pemusnahan dan berita acara</Link></li>
        </ul>
      </div>
    </section>

    <!-- ═══════════ grafik ═══════════ -->
    <section class="grid gap-4 lg:grid-cols-2">
      <KartuGrafik judul="Penyerahan APD per bulan" catatan="Satuan APD yang keluar dari gudang kepada pekerja, 12 bulan terakhir." :angka="`${totalSerah} satuan`">
        <Kolom v-if="adaSerah" :label="tren.label" :deret="deretSerah" satuan="satuan" />
        <p v-else class="py-6 text-center text-[12px] text-stone-400">Belum ada APD yang diserahkan lewat modul ini.</p>
        <template #tabel>
          <table>
            <thead><tr><th class="text-left">Bulan</th><th class="text-right">Pertama</th><th class="text-right">Ganti</th><th class="text-right">Tambahan</th></tr></thead>
            <tbody><tr v-for="(l, i) in tren.label" :key="l + i"><td>{{ l }}</td><td class="text-right">{{ tren.baru[i] }}</td><td class="text-right">{{ tren.ganti[i] }}</td><td class="text-right">{{ tren.tambahan[i] }}</td></tr></tbody>
          </table>
        </template>
      </KartuGrafik>
      <KartuGrafik judul="Kepatuhan pemakaian per bulan" :catatan="`Kolom jumlah observasi, garis persen pemakaian yang benar (target ${opsi.target}%).`" :angka="ringkas.kepatuhan30 === null ? 'belum ada' : `${angka(ringkas.kepatuhan30)}% (30 hari)`">
        <Kolom v-if="adaObservasi" :label="tren.label" :deret="[{ nama: 'Observasi', nilai: tren.observasi, warna: '#94A3B8' }]" :garis="{ nama: 'Kepatuhan', nilai: tren.kepatuhan, warna: '#059669' }" satuan="observasi" />
        <p v-else class="py-6 text-center text-[12px] text-stone-400">Belum ada observasi. Catat di halaman Kepatuhan.</p>
        <template #tabel>
          <table>
            <thead><tr><th class="text-left">Bulan</th><th class="text-right">Observasi</th><th class="text-right">Kepatuhan</th></tr></thead>
            <tbody><tr v-for="(l, i) in tren.label" :key="l + i"><td>{{ l }}</td><td class="text-right">{{ tren.observasi[i] }}</td><td class="text-right">{{ tren.kepatuhan[i] === null ? '—' : angka(tren.kepatuhan[i]) + '%' }}</td></tr></tbody>
          </table>
        </template>
      </KartuGrafik>
      <KartuGrafik judul="Kepatuhan per jenis APD" catatan="Persen pemakaian yang benar per jenis, 90 hari terakhir. Hijau memenuhi target, merah di bawah batas gawat." :angka="`${perJenis.length} jenis diamati`">
        <Batang v-if="barisJenis.length" :baris="barisJenis" satuan="%" :satuan-tampak="true" :maks-tetap="100" />
        <p v-else class="py-6 text-center text-[12px] text-stone-400">Belum ada observasi dalam 90 hari terakhir.</p>
        <template #tabel>
          <table>
            <thead><tr><th class="text-left">Jenis</th><th class="text-right">Diamati</th><th class="text-right">Benar</th><th class="text-right">Persen</th></tr></thead>
            <tbody><tr v-for="j in perJenis" :key="j.jenis"><td>{{ j.nama }}</td><td class="text-right">{{ j.diamati }}</td><td class="text-right">{{ j.patuh }}</td><td class="text-right">{{ angka(j.persen) }}%</td></tr></tbody>
          </table>
        </template>
      </KartuGrafik>

      <!-- ═══════════ perkiraan pengadaan ═══════════ -->
      <div :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Perkiraan kebutuhan {{ opsi.hariPerkiraan }} hari</h2>
        <p class="text-[11.5px] text-stone-500">Kekurangan APD wajib, APD lewat masa pakai, dan yang habis masa pakainya dibandingkan dengan stok gudang.</p>
        <p v-if="!adaPerkiraan" class="mt-2 text-[12px] text-stone-400">Belum ada kebutuhan atau stok APD yang diberi jenis. Isi jenis APD pada barang di Gudang.</p>
        <div v-else class="mt-3 overflow-x-auto">
          <table class="w-full min-w-[520px] text-[12px]">
            <thead>
              <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
                <th class="py-1.5 pr-2">Jenis</th><th class="py-1.5 pr-2 text-right">Kurang</th><th class="py-1.5 pr-2 text-right">Lewat</th>
                <th class="py-1.5 pr-2 text-right">≤ 30 hari</th><th class="py-1.5 pr-2 text-right">31–{{ opsi.hariPerkiraan }}</th>
                <th class="py-1.5 pr-2 text-right">Stok</th><th class="py-1.5 text-right">Selisih</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="p in perkiraan.filter((x) => x.perlu90 > 0 || x.stok > 0)" :key="p.jenis" class="border-t border-stone-100">
                <td class="py-1.5 pr-2 font-bold text-cam-ink">{{ p.nama }}</td>
                <td class="py-1.5 pr-2 text-right" :class="p.kurang ? 'font-bold text-red-700' : ''">{{ p.kurang || '—' }}</td>
                <td class="py-1.5 pr-2 text-right" :class="p.lewat ? 'font-bold text-orange-700' : ''">{{ p.lewat || '—' }}</td>
                <td class="py-1.5 pr-2 text-right">{{ p.d30 || '—' }}</td>
                <td class="py-1.5 pr-2 text-right">{{ p.d90 || '—' }}</td>
                <td class="py-1.5 pr-2 text-right">{{ angka(p.stok, 2) }}</td>
                <td class="py-1.5 text-right font-bold" :class="p.selisih90 < 0 ? 'text-red-700' : 'text-emerald-700'">{{ p.selisih90 > 0 ? '+' : '' }}{{ angka(p.selisih90, 2) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- ═══════════ pekerja yang perlu ditindaklanjuti ═══════════ -->
    <section :class="kartu">
      <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="text-[14px] font-bold text-cam-ink">Pekerja yang perlu ditindaklanjuti</h2>
        <Link :href="tautan.pekerja" class="text-[11.5px] font-bold text-cam-orange-dark hover:underline">Semua pekerja</Link>
      </div>
      <p class="text-[11.5px] text-stone-500">Kurang APD wajib lebih dulu, lalu yang lewat masa pakai, lalu yang habis dalam {{ opsi.hariSegera }} hari.</p>
      <p v-if="!perlu.length" class="mt-2 text-[12px] text-stone-400">Tidak ada. Seluruh pekerja yang jabatannya bermatriks memegang APD wajibnya dalam masa pakai.</p>
      <div v-else class="mt-3 overflow-x-auto">
        <table class="w-full min-w-[760px] text-[12px]">
          <thead>
            <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
              <th class="py-2 pr-3">Pekerja</th><th class="py-2 pr-3">Keadaan</th><th class="py-2 pr-3">APD</th><th class="py-2">Masa pakai terdekat</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="p in perlu" :key="p.id" class="border-t border-stone-100 align-top">
              <td class="py-2 pr-3">
                <Link :href="untuk(tautan.kartu, p.id)" class="font-bold text-cam-ink hover:underline">{{ p.nama }}</Link>
                <span class="block text-[11px] text-stone-500">{{ [p.induk, p.jabatan, p.mitra].filter(Boolean).join(' · ') }}</span>
              </td>
              <td class="py-2 pr-3"><span class="rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="warnaKeadaan[p.keadaan]">{{ p.keadaanLabel }}</span></td>
              <td class="py-2 pr-3">
                <span v-for="j in p.jenis" :key="j.jenis" class="mb-1 mr-1 inline-block rounded border px-1.5 py-0.5 text-[10.5px]" :class="warnaJenis[j.status] ?? 'border-stone-200 text-stone-500'">{{ j.nama }}</span>
              </td>
              <td class="py-2" :class="p.berikut && p.berikut.sisa < 0 ? 'font-bold text-orange-700' : 'text-stone-600'">{{ berikutTeks(p.berikut) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
