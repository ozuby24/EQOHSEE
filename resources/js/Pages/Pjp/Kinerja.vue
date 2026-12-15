<script setup lang="ts">
/**
 * Dasbor kinerja K3 kontraktor (CSMS, Update 80).
 *
 * Seluruh angka dihitung server: FR dan SR dengan rumus OHSEC Statistik,
 * ketepatan laporan dari batas tanggal laporan PJP, dan keadaan tiap
 * kontrak dari App\Support\CsmsPantau::keadaan yang sama dengan halaman
 * kontraknya.
 */
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import KartuGrafik from '../../Grafik/KartuGrafik.vue';
import Kolom from '../../Grafik/Kolom.vue';
import Garis from '../../Grafik/Garis.vue';
import PjpNav from '../../Components/PjpNav.vue';

type Evaluasi = {
  id: number; tanggal: string | null; evaluator: string; total: number; peringkat: string; peringkatLabel: string;
  rekomendasi: string; rekomendasiLabel: string; perbaikan: string | null; nomor?: string | null;
};
type Pantau = {
  id: number; nomor: string; judul: string; pjp: string | null; status: string; statusLabel: string; tingkat: string; tingkatLabel: string;
  inspeksi: number; inspeksiTerakhir: string | null; skorTerakhir: number | null; inspeksiBerikut: string | null; sisaInspeksi: number | null;
  laporanKurang: number; bulanKurang: string[]; temuanTerbuka: number; temuanTerlambat: number; perluEvaluasi: boolean;
};
type PerPjp = {
  id: number | null; nama: string; status: string | null; statusLabel: string | null; kontrak: number; jalan: number;
  jam: number; kasus: number; mati: number; fr: number; sr: number; inspeksi: number; rataSkor: number | null;
  temuanTerbuka: number; temuanTerlambat: number; evaluasi: Evaluasi | null;
};

const props = defineProps<{
  tahun: number;
  ringkas: {
    jam: number; bulan: number; kasus: number; ringan: number; berat: number; mati: number; hariHilang: number; nyaris: number;
    fr: number; sr: number; inspeksi: number; rataSkor: number | null; henti: number; temuanTerbuka: number; temuanTerlambat: number;
    laporanWajib: number; laporanTepat: number; laporanKurang: number; persenTepat: number | null; kontrakJalan: number; evaluasi: number;
  };
  tren: {
    label: string[]; jam: Array<number | null>; ringan: Array<number | null>; berat: Array<number | null>; mati: Array<number | null>;
    frKumulatif: Array<number | null>; inspeksi: number[]; skor: Array<number | null>;
  };
  perPjp: PerPjp[];
  pantau: Pantau[];
  evaluasi: Array<Evaluasi & { kontrakId: number | null; judulKontrak: string | null; pjp: string | null }>;
  alerts: Array<{ kode: string; level: string; judul: string; ket: string; saran: string }>;
  opsi: { tahun: number[]; aspek: Array<{ kunci: string; label: string; bobot: number }>; batasLapor: number };
  tautan: Record<string, string>;
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const untuk = (pola: string, id: number | null) => pola.replace('__ID__', String(id ?? ''));
const angka = (v: number | null | undefined, d = 2) => v === null || v === undefined ? '—' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);

const warnaStatus: Record<string, string> = {
  rencana: 'bg-stone-100 text-stone-600', mobilisasi: 'bg-sky-100 text-sky-700', berjalan: 'bg-emerald-100 text-emerald-700',
  dihentikan: 'bg-red-100 text-red-700', selesai: 'bg-violet-100 text-violet-700',
};
const warnaPeringkat: Record<string, string> = {
  sangat_baik: 'bg-emerald-600 text-white', baik: 'bg-emerald-100 text-emerald-700', cukup: 'bg-amber-100 text-amber-800', kurang: 'bg-red-100 text-red-700',
};
const warnaSkor = (s: number | null) => s === null ? 'text-stone-400' : s >= 90 ? 'text-emerald-700' : s >= 75 ? 'text-amber-700' : 'text-red-700';

function gantiTahun(t: string) {
  router.get(props.tautan.kinerja, { tahun: t }, { preserveScroll: true });
}

const adaKinerja = computed(() => props.ringkas.bulan > 0 || props.ringkas.inspeksi > 0);
const deretCelaka = computed(() => [
  { nama: 'Ringan', nilai: props.tren.ringan, warna: '#F59E0B' },
  { nama: 'Berat', nilai: props.tren.berat, warna: '#EA580C' },
  { nama: 'Mati', nilai: props.tren.mati, warna: '#B91C1C' },
]);

const jadwal = (p: Pantau) => {
  if (p.perluEvaluasi) return { teks: 'Menunggu evaluasi akhir', kelas: 'text-amber-700 font-bold' };
  if (p.sisaInspeksi === null) return { teks: p.status === 'berjalan' ? '—' : 'Tanpa jadwal saat ' + p.statusLabel.toLowerCase(), kelas: 'text-stone-400' };
  if (p.sisaInspeksi < 0) return { teks: `Terlambat ${Math.abs(p.sisaInspeksi)} hari`, kelas: 'text-red-700 font-bold' };
  return { teks: p.sisaInspeksi === 0 ? 'Hari ini' : `${p.sisaInspeksi} hari lagi`, kelas: 'text-stone-600' };
};
</script>

<template>
  <Head title="Kinerja K3 Kontraktor" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <PjpNav :tautan="tautan" aktif="kinerja" />

    <div class="flex flex-wrap items-center gap-3">
      <select :value="String(tahun)" aria-label="Tahun" class="rounded-lg border-stone-200 text-[12px]" @change="gantiTahun(($event.target as HTMLSelectElement).value)">
        <option v-for="t in opsi.tahun" :key="t" :value="String(t)">{{ t }}</option>
      </select>
      <p class="text-[11.5px] text-stone-500">FR dan SR per 1.000.000 jam kerja, rumus yang sama dengan OHSEC Statistik. Laporan bulanan paling lambat tanggal {{ opsi.batasLapor }} bulan berikutnya.</p>
    </div>

    <section v-if="alerts.length" class="grid gap-3 md:grid-cols-2">
      <div v-for="p in alerts" :key="p.kode" class="rounded-2xl border p-4" :class="p.level === 'tinggi' ? 'border-red-100 bg-red-50' : 'border-amber-100 bg-amber-50'">
        <p class="text-[12.5px] font-bold" :class="p.level === 'tinggi' ? 'text-red-700' : 'text-amber-800'">{{ p.judul }}</p>
        <p class="mt-1 text-[11.5px] text-stone-600">{{ p.ket }}</p>
        <p class="mt-1 text-[11.5px] text-stone-500"><span class="font-bold">Saran:</span> {{ p.saran }}</p>
      </div>
    </section>

    <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Jam kerja kontraktor</p>
        <p class="mt-1 text-[26px] font-extrabold text-cam-ink">{{ angka(ringkas.jam, 0) }}</p>
        <p class="text-[11px] text-stone-500">{{ ringkas.bulan }} laporan bulanan · {{ ringkas.kontrakJalan }} kontrak berjalan</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">FR · SR</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="ringkas.kasus ? 'text-red-700' : 'text-emerald-700'">{{ angka(ringkas.fr) }} · {{ angka(ringkas.sr) }}</p>
        <p class="text-[11px] text-stone-500">{{ angka(ringkas.hariHilang, 0) }} hari hilang</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Kecelakaan tambang</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="ringkas.kasus ? 'text-red-700' : 'text-cam-ink'">{{ ringkas.kasus }}</p>
        <p class="text-[11px] text-stone-500">{{ ringkas.ringan }} ringan · {{ ringkas.berat }} berat · {{ ringkas.mati }} mati · {{ ringkas.nyaris }} nyaris</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Laporan tepat waktu</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="ringkas.laporanKurang ? 'text-amber-700' : 'text-cam-ink'">{{ ringkas.persenTepat === null ? '—' : ringkas.persenTepat + '%' }}</p>
        <p class="text-[11px]" :class="ringkas.laporanKurang ? 'font-bold text-amber-700' : 'text-stone-500'">{{ ringkas.laporanTepat }} dari {{ ringkas.laporanWajib }} bulan wajib{{ ringkas.laporanKurang ? ` · ${ringkas.laporanKurang} belum masuk` : '' }}</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Inspeksi lapangan</p>
        <p class="mt-1 text-[26px] font-extrabold text-cam-ink">{{ ringkas.inspeksi }}</p>
        <p class="text-[11px] text-stone-500">rata-rata skor <span class="font-bold" :class="warnaSkor(ringkas.rataSkor)">{{ ringkas.rataSkor === null ? '—' : ringkas.rataSkor + '%' }}</span> · {{ ringkas.henti }} penghentian</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Temuan terbuka</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="ringkas.temuanTerlambat ? 'text-red-700' : 'text-cam-ink'">{{ ringkas.temuanTerbuka }}</p>
        <p class="text-[11px]" :class="ringkas.temuanTerlambat ? 'font-bold text-red-700' : 'text-stone-500'">{{ ringkas.temuanTerlambat }} lewat tenggat, seluruh kontrak</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Evaluasi akhir</p>
        <p class="mt-1 text-[26px] font-extrabold text-cam-ink">{{ ringkas.evaluasi }}</p>
        <p class="text-[11px] text-stone-500">kontrak dievaluasi pada {{ tahun }}</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Bobot evaluasi</p>
        <ul class="mt-1 space-y-0.5 text-[11px] text-stone-600">
          <li v-for="a in opsi.aspek" :key="a.kunci" class="flex justify-between"><span>{{ a.label }}</span><span class="font-bold">{{ a.bobot }}%</span></li>
        </ul>
      </div>
    </section>

    <!-- ═══════════ grafik ═══════════ -->
    <section v-if="adaKinerja" class="grid gap-4 lg:grid-cols-2">
      <KartuGrafik judul="Jam kerja per bulan" :catatan="`Seluruh kontraktor, ${tahun}.`" :angka="`${angka(ringkas.jam, 0)} jam`">
        <Kolom :label="tren.label" :deret="[{ nama: 'Jam kerja', nilai: tren.jam }]" satuan="jam" />
        <template #tabel>
          <table>
            <thead><tr><th class="text-left">Bulan</th><th class="text-right">Jam kerja</th></tr></thead>
            <tbody><tr v-for="(l, i) in tren.label" :key="l + i"><td>{{ l }}</td><td class="text-right">{{ angka(tren.jam[i], 0) }}</td></tr></tbody>
          </table>
        </template>
      </KartuGrafik>
      <KartuGrafik judul="Kecelakaan per bulan" catatan="Kecelakaan tambang menurut keparahan, dari laporan bulanan kontraktor." :angka="`${ringkas.kasus} kasus`">
        <Kolom :label="tren.label" :deret="deretCelaka" satuan="kasus" />
        <template #tabel>
          <table>
            <thead><tr><th class="text-left">Bulan</th><th class="text-right">Ringan</th><th class="text-right">Berat</th><th class="text-right">Mati</th></tr></thead>
            <tbody><tr v-for="(l, i) in tren.label" :key="l + i"><td>{{ l }}</td><td class="text-right">{{ tren.ringan[i] ?? '—' }}</td><td class="text-right">{{ tren.berat[i] ?? '—' }}</td><td class="text-right">{{ tren.mati[i] ?? '—' }}</td></tr></tbody>
          </table>
        </template>
      </KartuGrafik>
      <KartuGrafik judul="FR kumulatif" catatan="Frequency rate sejak awal tahun sampai bulan itu." :angka="`akhir ${angka(ringkas.fr)}`">
        <Garis :label="tren.label" :deret="[{ nama: 'FR kumulatif', nilai: tren.frKumulatif }]" />
        <template #tabel>
          <table>
            <thead><tr><th class="text-left">Bulan</th><th class="text-right">FR kumulatif</th></tr></thead>
            <tbody><tr v-for="(l, i) in tren.label" :key="l + i"><td>{{ l }}</td><td class="text-right">{{ angka(tren.frKumulatif[i]) }}</td></tr></tbody>
          </table>
        </template>
      </KartuGrafik>
      <KartuGrafik judul="Inspeksi lapangan per bulan" catatan="Kolom jumlah inspeksi, garis rata-rata skor (persen)." :angka="`${ringkas.inspeksi} inspeksi`">
        <Kolom :label="tren.label" :deret="[{ nama: 'Inspeksi', nilai: tren.inspeksi }]" :garis="{ nama: 'Rata-rata skor', nilai: tren.skor, warna: '#0F172A' }" satuan="inspeksi" />
        <template #tabel>
          <table>
            <thead><tr><th class="text-left">Bulan</th><th class="text-right">Inspeksi</th><th class="text-right">Skor</th></tr></thead>
            <tbody><tr v-for="(l, i) in tren.label" :key="l + i"><td>{{ l }}</td><td class="text-right">{{ tren.inspeksi[i] }}</td><td class="text-right">{{ tren.skor[i] ?? '—' }}</td></tr></tbody>
          </table>
        </template>
      </KartuGrafik>
    </section>
    <section v-else :class="kartu">
      <p class="text-[12px] text-stone-500">Belum ada laporan bulanan atau inspeksi lapangan pada {{ tahun }}. Isi dari halaman tiap kontrak: Inspeksi lapangan dan Kinerja bulanan.</p>
    </section>

    <!-- ═══════════ pemantauan kontrak ═══════════ -->
    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Pemantauan kontrak</h2>
      <p class="text-[11.5px] text-stone-500">Kontrak sejak mobilisasi sampai ditutup, dan kontrak selesai yang belum dievaluasi. Yang paling menuntut perhatian di atas.</p>
      <p v-if="!pantau.length" class="mt-2 text-[12px] text-stone-400">Tidak ada kontrak yang sedang dipantau.</p>
      <div v-else class="mt-3 overflow-x-auto">
        <table class="w-full min-w-[860px] text-[12px]">
          <thead>
            <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
              <th class="py-2 pr-3">Kontrak</th><th class="py-2 pr-3">Status</th><th class="py-2 pr-3">Inspeksi terakhir</th>
              <th class="py-2 pr-3">Inspeksi berikut</th><th class="py-2 pr-3 text-right">Laporan kurang</th><th class="py-2 pr-3 text-right">Temuan</th><th class="py-2">Buka</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="p in pantau" :key="p.id" class="border-t border-stone-100 align-top">
              <td class="py-2 pr-3">
                <Link :href="untuk(tautan.kontrakDetail, p.id)" class="font-bold text-cam-ink hover:underline">{{ p.nomor }}</Link>
                <span class="block text-[11px] text-stone-500">{{ p.judul }} · {{ p.pjp }}</span>
              </td>
              <td class="py-2 pr-3"><span class="rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="warnaStatus[p.status]">{{ p.statusLabel }}</span></td>
              <td class="py-2 pr-3">{{ p.inspeksiTerakhir ?? 'Belum pernah' }}<span v-if="p.skorTerakhir !== null" class="ml-1 font-bold" :class="warnaSkor(p.skorTerakhir)">{{ p.skorTerakhir }}%</span></td>
              <td class="py-2 pr-3" :class="jadwal(p).kelas">{{ jadwal(p).teks }}</td>
              <td class="py-2 pr-3 text-right" :class="p.laporanKurang ? 'font-bold text-amber-700' : ''" :title="p.bulanKurang.join(', ')">{{ p.laporanKurang || '—' }}</td>
              <td class="py-2 pr-3 text-right">
                <span :class="p.temuanTerlambat ? 'font-bold text-red-700' : ''">{{ p.temuanTerbuka }}</span>
                <span v-if="p.temuanTerlambat" class="block text-[10.5px] font-bold text-red-700">{{ p.temuanTerlambat }} lewat tenggat</span>
              </td>
              <td class="py-2 whitespace-nowrap text-[11.5px] font-bold">
                <Link :href="untuk(tautan.kontrakInspeksi, p.id)" class="text-cam-orange-dark hover:underline">Inspeksi</Link>
                <span class="text-stone-300"> · </span>
                <Link :href="untuk(tautan.kontrakKinerja, p.id)" class="text-cam-orange-dark hover:underline">Bulanan</Link>
                <template v-if="p.status === 'selesai'">
                  <span class="text-stone-300"> · </span>
                  <Link :href="untuk(tautan.kontrakEvaluasi, p.id)" class="text-cam-orange-dark hover:underline">Evaluasi</Link>
                </template>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- ═══════════ per PJP ═══════════ -->
    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Kinerja per PJP, {{ tahun }}</h2>
      <p v-if="!perPjp.length" class="mt-2 text-[12px] text-stone-400">Belum ada kontrak PJP. Daftarkan di halaman Kontrak & Mobilisasi.</p>
      <div v-else class="mt-3 overflow-x-auto">
        <table class="w-full min-w-[900px] text-[12px]">
          <thead>
            <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
              <th class="py-2 pr-3">PJP</th><th class="py-2 pr-3 text-right">Kontrak</th><th class="py-2 pr-3 text-right">Jam kerja</th>
              <th class="py-2 pr-3 text-right">Kasus</th><th class="py-2 pr-3 text-right">FR</th><th class="py-2 pr-3 text-right">SR</th>
              <th class="py-2 pr-3 text-right">Inspeksi</th><th class="py-2 pr-3 text-right">Temuan</th><th class="py-2">Evaluasi terakhir</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="p in perPjp" :key="String(p.id)" class="border-t border-stone-100 align-top">
              <td class="py-2 pr-3">
                <Link v-if="p.id" :href="untuk(tautan.pjpDetail, p.id)" class="font-bold text-cam-ink hover:underline">{{ p.nama }}</Link>
                <span v-else class="font-bold text-cam-ink">{{ p.nama }}</span>
                <span class="block text-[11px] text-stone-500">{{ p.statusLabel }}</span>
              </td>
              <td class="py-2 pr-3 text-right">{{ p.kontrak }}<span class="block text-[10.5px] text-stone-400">{{ p.jalan }} berjalan</span></td>
              <td class="py-2 pr-3 text-right">{{ angka(p.jam, 0) }}</td>
              <td class="py-2 pr-3 text-right" :class="p.kasus ? 'font-bold text-red-700' : ''">{{ p.kasus }}<span v-if="p.mati" class="block text-[10.5px]">{{ p.mati }} mati</span></td>
              <td class="py-2 pr-3 text-right">{{ angka(p.fr) }}</td>
              <td class="py-2 pr-3 text-right">{{ angka(p.sr) }}</td>
              <td class="py-2 pr-3 text-right">{{ p.inspeksi }}<span v-if="p.rataSkor !== null" class="block text-[10.5px] font-bold" :class="warnaSkor(p.rataSkor)">{{ p.rataSkor }}%</span></td>
              <td class="py-2 pr-3 text-right" :class="p.temuanTerlambat ? 'font-bold text-red-700' : ''">{{ p.temuanTerbuka }}<span v-if="p.temuanTerlambat" class="block text-[10.5px]">{{ p.temuanTerlambat }} terlambat</span></td>
              <td class="py-2">
                <template v-if="p.evaluasi">
                  <span class="rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="warnaPeringkat[p.evaluasi.peringkat]">{{ angka(p.evaluasi.total, 1) }} {{ p.evaluasi.peringkatLabel }}</span>
                  <span class="block text-[11px] text-stone-500">{{ p.evaluasi.rekomendasiLabel }} · {{ p.evaluasi.nomor }}</span>
                </template>
                <span v-else class="text-stone-400">Belum ada</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- ═══════════ evaluasi akhir ═══════════ -->
    <section v-if="evaluasi.length" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Evaluasi akhir {{ tahun }}</h2>
      <ul class="mt-3 divide-y divide-stone-100">
        <li v-for="e in evaluasi" :key="e.id" class="flex flex-wrap items-start justify-between gap-2 py-2">
          <div class="min-w-0">
            <Link v-if="e.kontrakId" :href="untuk(tautan.kontrakEvaluasi, e.kontrakId)" class="text-[12.5px] font-bold text-cam-ink hover:underline">{{ e.nomor }} · {{ e.judulKontrak }}</Link>
            <p class="text-[11px] text-stone-500">{{ e.pjp }} · {{ e.evaluator }} · {{ e.tanggal }}</p>
            <p v-if="e.perbaikan" class="mt-1 text-[11.5px] text-stone-600"><span class="font-bold">Perbaikan:</span> {{ e.perbaikan }}</p>
          </div>
          <div class="text-right">
            <span class="rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="warnaPeringkat[e.peringkat]">{{ angka(e.total, 1) }} {{ e.peringkatLabel }}</span>
            <p class="mt-1 text-[11px] font-bold" :class="e.rekomendasi === 'tidak' ? 'text-red-700' : e.rekomendasi === 'bersyarat' ? 'text-amber-700' : 'text-emerald-700'">{{ e.rekomendasiLabel }}</p>
          </div>
        </li>
      </ul>
    </section>
  </div>
</template>
