<script setup lang="ts">
/**
 * Evaluasi Temuan — penilaian menyeluruh pengendalian bahaya.
 *
 * Halaman Analitik menjawab "siapa melapor berapa terhadap targetnya";
 * Monitor menjawab "apa yang masih terbuka hari ini". Yang di sini
 * menjawab pertanyaan manajemen: apakah bahaya yang ditemukan pada satu
 * periode BENAR-BENAR DIKENDALIKAN — ditutup, tepat tenggat, dengan
 * pengendalian yang kuat, berbukti, dan dari data yang dapat dipercaya —
 * dibanding periode sebelumnya, beserta kesimpulan dan rekomendasinya.
 *
 * Seluruh angka, skala, dan urutan datang jadi dari server
 * (Support\EvaluasiBahaya). Halaman ini hanya menggambarnya; lembar
 * cetaknya memakai data yang sama persis, sehingga yang dibahas di
 * rapat tidak pernah berbeda dari yang tampil di layar.
 */
import { computed, onMounted, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import type { HalamanEvaluasiBahaya, NadaEvaluasi } from '../../types';
import CincinPersen from '../../Components/CincinPersen.vue';
import DonatKategori from '../../Components/DonatKategori.vue';
import GrafikKolom from '../../Components/Hazard/GrafikKolom.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import { angka, persen, lebar, nadaPersen, LABEL_NADA } from '../../evaluasiBahaya';

const props = defineProps<HalamanEvaluasiBahaya>();

function ubahSaring(ubah: Record<string, string | number | null>) {
  const data: Record<string, string> = {};
  for (const [k, v] of Object.entries({ ...props.saring, ...ubah })) {
    if (v !== null && v !== '') data[k] = String(v);
  }
  router.get('/hazard/evaluasi', data, { preserveScroll: true, replace: true });
}

const nilaiPilihan = (e: Event) => (e.target as HTMLSelectElement).value;

const BAGIAN = [
  { id: 'ev-ringkas', label: 'Ringkasan' },
  { id: 'ev-tindak', label: 'Tindak lanjut' },
  { id: 'ev-pola', label: 'Pola temuan' },
  { id: 'ev-rapor', label: 'Rapor perusahaan' },
  { id: 'ev-orang', label: 'Partisipasi & waktu' },
  { id: 'ev-mutu', label: 'Mutu pengendalian & data' },
  { id: 'ev-inspeksi', label: 'Inspeksi & berulang' },
];

/* ─────────── indeks ─────────── */

const CINCIN = { ukuran: 164, tebal: 15 };

/* Busur dan batang tumbuh sekali saat tampil: digambar sepanjang nol,
   lalu dipanjangkan pada bingkai berikutnya supaya transisinya berjalan. */
const siap = ref(false);
onMounted(() => requestAnimationFrame(() => { siap.value = true; }));

/** Ujung terang → ujung pekat gradien busur indeks, per nada. */
const GRADIEN_NADA: Record<NadaEvaluasi, [string, string]> = {
  baik: ['#4ADE80', '#15803D'],
  perhatian: ['#FCD34D', '#D97706'],
  bahaya: ['#F87171', '#B91C1C'],
  netral: ['#D6D3D1', '#78716C'],
};

const cincin = computed(() => {
  const r = (CINCIN.ukuran - CINCIN.tebal) / 2;
  const keliling = 2 * Math.PI * r;
  const skor = props.indeks.skor;
  const pusat = CINCIN.ukuran / 2;

  /* Sela tipis pada batas predikat D|C|B|A (50, 70, 90): letak skor
     terhadap batas berikutnya terbaca langsung dari cincinnya. */
  const batas = [50, 70, 90].map((b) => {
    const sudut = (b / 100) * 2 * Math.PI - Math.PI / 2;
    const dalam = r - CINCIN.tebal / 2 - 1;
    const luar = r + CINCIN.tebal / 2 + 1;
    return {
      b,
      x1: pusat + dalam * Math.cos(sudut), y1: pusat + dalam * Math.sin(sudut),
      x2: pusat + luar * Math.cos(sudut), y2: pusat + luar * Math.sin(sudut),
    };
  });

  return {
    r, keliling, pusat, batas,
    isi: skor === null ? 0 : (Math.min(100, Math.max(0, skor)) / 100) * keliling,
    gradien: GRADIEN_NADA[props.indeks.nada] ?? GRADIEN_NADA.netral,
  };
});

const deltaIndeks = computed(() => {
  const { skor, lalu } = props.indeks;
  if (skor === null || lalu === null) return null;

  const d = Math.round((skor - lalu) * 10) / 10;
  const nada: NadaEvaluasi = d > 0 ? 'baik' : d < 0 ? 'bahaya' : 'netral';

  return { teks: d === 0 ? 'sama dengan' : `${d > 0 ? '▲ +' : '▼ −'}${angka(Math.abs(d))} poin dari`, nada };
});

/* ─────────── kesimpulan ─────────── */

const URUT_NADA: NadaEvaluasi[] = ['bahaya', 'perhatian', 'netral', 'baik'];
const BATAS_KESIMPULAN = 6;
const semuaKesimpulan = ref(false);
const kesimpulanTampil = computed(() =>
  semuaKesimpulan.value ? props.kesimpulan : props.kesimpulan.slice(0, BATAS_KESIMPULAN));

const hitungNada = computed(() => {
  const n: Record<NadaEvaluasi, number> = { bahaya: 0, perhatian: 0, netral: 0, baik: 0 };
  props.kesimpulan.forEach((s) => { n[s.nada]++; });
  return n;
});

const panah = (arah: string) => (arah === 'naik' ? '▲' : arah === 'turun' ? '▼' : '＝');

/* ─────────── arus 12 bulan ─────────── */

/* Warnanya sama dengan lembar cetak dan Monitor: kuning masuk, hijau
   ditutup, abu temuan inspeksi, merah sisa terbuka. Skala sumbu (bulat,
   bilangan cacah) dihitung GrafikKolom sendiri. */
const arusDeret = computed(() => [
  { nama: 'Masuk', warna: '#F59E0B', nilai: props.tren.map((t) => t.hazard) },
  { nama: 'Ditutup', warna: '#16A34A', nilai: props.tren.map((t) => t.ditutup) },
  { nama: 'Temuan inspeksi', warna: '#A8A29E', nilai: props.tren.map((t) => t.inspeksi) },
]);
const arusGaris = computed(() => ({ nama: 'Sisa terbuka', warna: '#DC2626', nilai: props.tren.map((t) => t.sisa) }));
const arusBerjalan = computed(() => {
  const i = props.tren.findIndex((t) => t.berjalan);
  return i < 0 ? null : i;
});

const maksGolongan = computed(() => Math.max(1, ...props.partisipasi.golongan.map((g) => g.laporan)));

/* ─────────── umur temuan terbuka ─────────── */

/** Pita tumpukan umur: lebar relatif terhadap baris terpanjang, beserta
 *  angkanya bila pitanya cukup lebar untuk ditulisi. */
function pitaUmur(tumpuk: Array<{ label: string; nilai: number; warna: string }>) {
  return tumpuk.filter((t) => t.nilai > 0).map((t) => {
    const w = lebar(t.nilai, props.umur.maks);
    return { ...t, w, tulis: w >= 7 };
  });
}

/* ─────────── pola ─────────── */

/** Latar sel peta panas: warna dasarnya dicampur makin pekat mengikuti nilainya. */
function campur(warna: string, n: number, maks: number): string | undefined {
  if (!n) return undefined;
  const p = Math.round(14 + 74 * Math.min(1, n / Math.max(1, maks)));
  return `color-mix(in srgb, ${warna} ${p}%, transparent)`;
}

const pekat = (n: number, maks: number) => n / Math.max(1, maks) > 0.55;

const sisaSla = computed(() => props.sla.find((s) => s.level === null));

const banyakPerusahaan = computed(() => props.rapor.length > 1);

const pilih = 'ring-focus rounded-xl border border-stone-200 bg-white pl-3 pr-9 py-2 text-[12px] font-semibold text-stone-600';
</script>

<template>
  <Head title="Evaluasi Temuan" />

  <div class="space-y-5">

    <!-- ══════ saringan & navigasi ══════ -->
    <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-4">
      <div class="flex flex-wrap items-end gap-3">
        <label class="grid gap-1">
          <span class="ev-label block">Periode</span>
          <select :class="pilih" :value="saring.periode"
                  @change="ubahSaring({ periode: nilaiPilihan($event) })">
            <optgroup label="Rentang bergulir">
              <option v-for="p in opsi.periode" :key="p.nilai" :value="p.nilai">{{ p.label }}</option>
            </optgroup>
            <optgroup v-if="opsi.bulan.length" label="Satu bulan">
              <option v-for="b in opsi.bulan" :key="b.nilai" :value="b.nilai">{{ b.label }}</option>
            </optgroup>
          </select>
        </label>

        <label class="grid gap-1">
          <span class="ev-label block">Perusahaan terlapor</span>
          <select :class="pilih" :value="saring.perusahaan ?? ''"
                  @change="ubahSaring({ perusahaan: nilaiPilihan($event) })">
            <option value="">Semua perusahaan</option>
            <option v-for="c in opsi.perusahaan" :key="c.id" :value="c.id">{{ c.nama }}</option>
          </select>
        </label>

        <p class="text-[11.5px] text-stone-500 leading-relaxed min-w-[12rem]">
          <b class="text-cam-ink">{{ periode.label }}</b> · <span class="num">{{ periode.rentang }}</span><br>
          <span v-if="periode.lalu">Dibandingkan dengan <span class="num">{{ periode.lalu }}</span></span>
          <span v-else>Tanpa periode pembanding</span>
        </p>

        <div class="eq-tombol-deret sm:ml-auto">
          <a :href="tautan.cetak" class="eq-tombol eq-tombol-kecil eq-tombol-utama">
            <Ikon nama="printer" />Cetak laporan evaluasi
          </a>
          <Link :href="tautan.monitor" class="eq-tombol eq-tombol-kecil eq-tombol-garis">
            <Ikon nama="list-checks" />Monitor
          </Link>
          <Link :href="tautan.analitik" class="eq-tombol eq-tombol-kecil eq-tombol-garis">
            <Ikon nama="chart-column" />Analitik
          </Link>
        </div>
      </div>

      <nav class="ev-navigasi" aria-label="Bagian evaluasi">
        <a v-for="(b, i) in BAGIAN" :key="b.id" :href="`#${b.id}`" class="ev-lompat">
          <span class="ev-lompat-no num">{{ i + 1 }}</span>{{ b.label }}
        </a>
      </nav>
    </div>

    <!-- ══════ 1 · ringkasan kinerja ══════ -->
    <section id="ev-ringkas" class="ev-bagian grid grid-cols-1 gap-4">
      <h2 class="ev-judul-bagian"><span class="ev-nomor">1</span>Ringkasan Kinerja</h2>

      <div class="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">

        <!-- indeks -->
        <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
          <span class="ev-label">Indeks Kinerja Pengendalian Bahaya</span>

          <div class="mt-3 flex flex-col items-center gap-5 sm:flex-row">
            <div class="ev-cincin" :style="{ width: CINCIN.ukuran + 'px', height: CINCIN.ukuran + 'px' }"
                 role="img" :aria-label="`Indeks ${angka(indeks.skor)} dari 100, ${indeks.predikat}`">
              <svg :viewBox="`0 0 ${CINCIN.ukuran} ${CINCIN.ukuran}`" aria-hidden="true">
                <defs>
                  <linearGradient id="ev-busur-gradien" x1="0" y1="0" x2="1" y2="1">
                    <stop offset="0%" :stop-color="cincin.gradien[0]" />
                    <stop offset="100%" :stop-color="cincin.gradien[1]" />
                  </linearGradient>
                </defs>
                <circle :cx="cincin.pusat" :cy="cincin.pusat" :r="cincin.r"
                        class="ev-cincin-jalur" fill="none" :stroke-width="CINCIN.tebal" />
                <circle :cx="cincin.pusat" :cy="cincin.pusat" :r="cincin.r - CINCIN.tebal / 2 - 6"
                        class="ev-cincin-dalam" />
                <circle :cx="cincin.pusat" :cy="cincin.pusat" :r="cincin.r"
                        class="ev-busur" stroke="url(#ev-busur-gradien)" fill="none" :stroke-width="CINCIN.tebal"
                        stroke-linecap="round"
                        :stroke-dasharray="`${siap ? cincin.isi : 0} ${cincin.keliling}`"
                        :transform="`rotate(-90 ${cincin.pusat} ${cincin.pusat})`" />
                <line v-for="t in cincin.batas" :key="t.b" :x1="t.x1" :y1="t.y1" :x2="t.x2" :y2="t.y2"
                      class="ev-cincin-batas" />
              </svg>
              <div class="ev-cincin-isi">
                <span class="ev-cincin-angka num" :class="`ev-huruf-${indeks.nada}`">{{ angka(indeks.skor) }}</span>
                <span class="ev-cincin-ket">dari 100</span>
              </div>
            </div>

            <div class="min-w-0 flex-1 text-center sm:text-left">
              <span class="ev-grade" :class="`ev-nada-${indeks.nada}`">
                <b v-if="indeks.grade" class="ev-grade-huruf" :class="`ev-latar-${indeks.nada}`">{{ indeks.grade }}</b>{{ indeks.predikat }}
              </span>
              <p v-if="deltaIndeks" class="mt-2 text-[12px] font-semibold" :class="`ev-huruf-${deltaIndeks.nada}`">
                {{ deltaIndeks.teks }} periode sebelumnya (<span class="num">{{ angka(indeks.lalu) }}</span>)
              </p>
              <p class="mt-2 text-[11.5px] text-stone-500 leading-relaxed">
                Rata-rata berbobot enam komponen di bawah. Komponen yang belum dapat dinilai dikeluarkan
                dan bobotnya dibagi ulang — dinilai atas <b class="num">{{ indeks.bobotTerpakai }}</b> dari
                100 bobot.
              </p>
              <p class="mt-1.5 text-[10.5px] text-stone-400">A ≥ 90 · B ≥ 70 · C ≥ 50 · D &lt; 50</p>
            </div>
          </div>

          <ul class="mt-5 space-y-3">
            <li v-for="k in indeks.komponen" :key="k.kunci">
              <div class="flex items-baseline justify-between gap-3 text-[12px]">
                <span class="font-semibold text-stone-600">{{ k.label }}</span>
                <span class="num font-bold shrink-0" :class="k.nilai === null ? 'text-stone-400' : 'text-cam-ink'">
                  {{ k.nilai === null ? 'belum dapat dinilai' : persen(k.nilai) }}
                </span>
              </div>
              <div class="ev-trek mt-1">
                <div class="ev-isi" :class="`ev-isi-${nadaPersen(k.nilai)}`" :style="{ width: (siap ? k.nilai ?? 0 : 0) + '%' }"></div>
              </div>
              <p class="mt-0.5 text-[10.5px] text-stone-400">{{ k.ket }} · bobot <span class="num">{{ k.bobot }}</span></p>
            </li>
          </ul>
        </div>

        <!-- kesimpulan -->
        <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-[14px] font-bold text-cam-ink">Kesimpulan &amp; Rekomendasi</h3>
            <div class="flex flex-wrap gap-1.5">
              <template v-for="nd in URUT_NADA" :key="nd">
                <span v-if="hitungNada[nd]" class="ev-hitung" :class="`ev-nada-${nd}`">
                  <span class="num">{{ hitungNada[nd] }}</span> {{ LABEL_NADA[nd].toLowerCase() }}
                </span>
              </template>
            </div>
          </div>
          <p class="mt-1 text-[11.5px] text-stone-400">
            Disusun otomatis dari angka periode ini, berurut dari yang paling mendesak.
          </p>

          <ol class="mt-3 space-y-2">
            <li v-for="(s, i) in kesimpulanTampil" :key="i" class="ev-temuan" :class="`ev-nada-${s.nada}`">
              <span class="ev-temuan-tanda">{{ LABEL_NADA[s.nada] }}</span>
              <p class="ev-temuan-judul">{{ s.judul }}</p>
              <p v-if="s.teks" class="ev-temuan-teks">{{ s.teks }}</p>
              <p v-if="s.aksi" class="ev-temuan-aksi"><b>Rekomendasi:</b> {{ s.aksi }}</p>
            </li>
          </ol>

          <button v-if="kesimpulan.length > BATAS_KESIMPULAN" type="button"
                  class="eq-tombol eq-tombol-kecil eq-tombol-garis mt-3" :aria-expanded="semuaKesimpulan"
                  @click="semuaKesimpulan = !semuaKesimpulan">
            <Ikon :nama="semuaKesimpulan ? 'chevron-up' : 'chevron-down'" />
            {{ semuaKesimpulan ? 'Ringkas kembali' : `Tampilkan semua (${kesimpulan.length})` }}
          </button>
        </div>
      </div>

      <!-- delapan kartu -->
      <div class="grid gap-3 grid-cols-2 xl:grid-cols-4">
        <div v-for="k in kartu" :key="k.kunci" class="bg-white rounded-2xl shadow-card border border-stone-100 p-4">
          <span class="ev-label">{{ k.label }}</span>
          <p class="ev-angka num text-cam-ink">
            {{ k.nilai }}<span v-if="k.satuan && k.nilai !== '—'" class="ev-satuan"
                               :class="{ 'ev-satuan-rapat': k.satuan === '%' }">{{ k.satuan }}</span>
          </p>
          <p class="text-[11px] text-stone-400 leading-snug">{{ k.ket }}</p>
          <p v-if="k.delta" class="ev-delta" :class="`ev-nada-${k.delta.nada}`">
            {{ panah(k.delta.arah) }} {{ k.delta.teks }}
            <span class="ev-delta-lalu">· sebelumnya <span class="num">{{ k.delta.lalu }}</span></span>
          </p>
        </div>
      </div>
    </section>

    <!-- ══════ 2 · tindak lanjut & tenggat ══════ -->
    <section id="ev-tindak" class="ev-bagian grid grid-cols-1 gap-4">
      <h2 class="ev-judul-bagian"><span class="ev-nomor">2</span>Tindak Lanjut &amp; Tenggat</h2>

      <!-- arus 12 bulan -->
      <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
        <div class="max-w-3xl">
          <h3 class="text-[14px] font-bold text-cam-ink">Arus Temuan 12 Bulan</h3>
          <p class="text-[11.5px] text-stone-400 mt-0.5 leading-relaxed">
            Laporan masuk, ditutup, dan temuan inspeksi per bulan — serta <b>sisa terbuka</b> di akhir
            tiap bulan (garis, skala kanan). Sisa yang terus naik berarti penanganan kalah cepat dari
            penemuan, sekalipun jumlah per bulannya tampak wajar. Sentuh satu bulan untuk rinciannya.
          </p>
        </div>

        <div class="mt-4">
          <GrafikKolom mode="kelompok" :label="tren.map((t) => t.label)" :label-panjang="tren.map((t) => t.bulan)"
                       :deret="arusDeret" :garis="arusGaris" :berjalan="arusBerjalan" :tinggi="280"
                       satuan="temuan"
                       :judul="`Arus temuan dua belas bulan; sisa terbuka akhir bulan terakhir ${tren[tren.length - 1]?.sisa ?? 0}`" />
        </div>

        <!-- sr-only pada PEMBUNGKUS, bukan pada tabelnya: tabel tidak dapat
             dipaksa selebar 1 px (lebarnya paling sedikit selebar isinya),
             sehingga tabel ber-sr-only tetap menjorok ke kanan dan halaman
             ponsel meluap. Div 1 px berluapan tersembunyi memotongnya, dan
             table-fixed w-px membuat tabelnya sendiri pun selebar 1 px —
             pemeriksa tata letak tidak lagi melihat sel yang menjorok.
             data-tabel-tetap: tanpa itu tabelPas.ts menumpuk tabel ini
             menjadi kartu, karena ia selalu lebih lebar dari wadahnya. -->
        <div class="sr-only">
          <table class="table-fixed w-px" data-tabel-tetap>
            <caption>Arus temuan dua belas bulan</caption>
            <thead><tr><th>Bulan</th><th>Masuk</th><th>Ditutup</th><th>Temuan inspeksi</th><th>Sisa terbuka</th></tr></thead>
            <tbody>
              <tr v-for="t in tren" :key="t.kunci">
                <td>{{ t.bulan }}</td><td>{{ t.hazard }}</td><td>{{ t.ditutup }}</td><td>{{ t.inspeksi }}</td><td>{{ t.sisa }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- kinerja per risiko — selebar halaman. Tujuh kolomnya tidak muat di
           kolom 7/12 pada desktop, dan tabel yang tidak muat ditumpuk
           tabelPas.ts menjadi kartu; selebar halaman ia tetap tabel. -->
      <div class="bg-white rounded-2xl shadow-card border border-stone-100 overflow-hidden">
        <div class="px-5 pt-4 pb-3">
          <h3 class="text-[14px] font-bold text-cam-ink">Kinerja Tindak Lanjut per Tingkat Risiko</h3>
          <p class="text-[11.5px] text-stone-400 mt-0.5 leading-relaxed">
            Tenggat AAA 1 × 24 jam, AA 3 × 24 jam, A 7 × 24 jam. "Dapat dinilai" = sudah ditutup, atau
            masih terbuka padahal tenggatnya lewat; yang masih dalam tenggat belum dihitung tepat maupun
            terlambat.
          </p>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-[12.5px]">
            <thead>
              <tr class="bg-stone-50 border-y border-stone-100">
                <th class="ev-th text-left">Tingkat</th>
                <th class="ev-th text-right">Laporan</th>
                <th class="ev-th text-right">Ditutup</th>
                <th class="ev-th text-left">Tepat tenggat</th>
                <th class="ev-th text-right">Rerata · median</th>
                <th class="ev-th text-right">Terbuka</th>
                <th class="ev-th text-right">Lewat</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="s in sla" :key="s.risiko" class="border-b border-stone-100 last:border-0"
                  :class="{ 'ev-baris-total': s.level === null }">
                <td class="px-4 py-3">
                  <span class="flex items-center gap-2 whitespace-nowrap">
                    <i class="ev-titik" :style="{ background: s.warna ?? '#A8A29E' }"></i>
                    <b class="text-cam-ink">{{ s.risiko }}</b>
                    <span v-if="s.level" class="ev-pil num">{{ s.level }} · {{ s.hari }}×24 jam</span>
                  </span>
                </td>
                <td class="px-4 py-3 num text-cam-ink font-semibold">{{ s.total }}</td>
                <td class="px-4 py-3 num text-stone-600">
                  {{ s.ditutup }} <span class="text-stone-400">· {{ persen(s.penutupan) }}</span>
                </td>
                <td class="px-4 py-3 min-w-[11rem]">
                  <div class="flex items-center gap-2">
                    <div class="ev-trek flex-1">
                      <div class="ev-isi" :class="`ev-isi-${nadaPersen(s.tepatPct)}`" :style="{ width: (s.tepatPct ?? 0) + '%' }"></div>
                    </div>
                    <span class="num font-bold text-cam-ink w-12 text-right">{{ persen(s.tepatPct) }}</span>
                  </div>
                  <p class="text-[10.5px] text-stone-400 mt-0.5 whitespace-nowrap">
                    {{ s.tepat }} tepat · {{ s.terlambat }} terlambat · {{ s.dinilai }} dinilai
                  </p>
                </td>
                <td class="px-4 py-3 num text-stone-600">{{ angka(s.rerataHari) }} · {{ angka(s.medianHari) }} hari</td>
                <td class="px-4 py-3 num text-stone-600">{{ s.terbuka }}</td>
                <td class="px-4 py-3 num" :class="s.lewat ? 'text-red-600 font-bold' : 'text-stone-400'">{{ s.lewat }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- items-start: kartu umur sependek isinya, tidak ditarik setinggi
           daftar prioritas di sebelahnya. -->
      <div class="grid grid-cols-1 items-start gap-4 xl:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
        <!-- umur temuan terbuka -->
        <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
          <h3 class="text-[14px] font-bold text-cam-ink">Umur Temuan yang Masih Terbuka</h3>
          <p class="text-[11.5px] text-stone-400 mt-0.5">
            <b class="num text-stone-600">{{ umur.terbuka }}</b> temuan terbuka, menurut lamanya sejak ditemukan.
          </p>

          <ul class="mt-4 space-y-3">
            <li v-for="b in umur.baris" :key="b.label">
              <div class="flex items-baseline justify-between gap-2 text-[11.5px]">
                <span class="font-semibold text-stone-600">{{ b.label }}</span>
                <span>
                  <b class="num text-cam-ink">{{ b.total }}</b>
                  <span v-if="b.lewat" class="text-red-600 font-semibold"> · {{ b.lewat }} lewat tenggat</span>
                </span>
              </div>
              <!-- Pita bertumpuk bersela putih; angkanya ditulis di dalam pita
                   yang cukup lebar, sehingga komposisi risikonya terbaca tanpa
                   menyentuh. -->
              <div class="ev-umur mt-1.5">
                <div v-for="t in pitaUmur(b.tumpuk)" :key="t.label" class="ev-umur-pita"
                     :style="{ width: (siap ? t.w : 0) + '%', background: `linear-gradient(180deg, color-mix(in srgb, ${t.warna} 72%, #fff), ${t.warna})` }"
                     :title="`${t.label}: ${t.nilai}`">
                  <span v-if="t.tulis" class="num">{{ t.nilai }}</span>
                </div>
              </div>
            </li>
          </ul>

          <ul class="ev-legenda mt-4">
            <li v-for="t in umur.baris[0]?.tumpuk ?? []" :key="t.label">
              <i class="ev-kotak" :style="{ background: t.warna }"></i>{{ t.label }}
            </li>
          </ul>
        </div>

        <!-- prioritas -->
        <div class="bg-white rounded-2xl shadow-card border border-stone-100 overflow-hidden">
          <div class="px-5 py-4 border-b border-stone-100 flex flex-wrap items-start justify-between gap-3">
            <div class="max-w-2xl">
              <h3 class="text-[14px] font-bold text-cam-ink">Prioritas Tindak Lanjut</h3>
              <p class="text-[11.5px] text-stone-400 mt-0.5 leading-relaxed">
                Temuan terbuka yang paling perlu dikejar: yang paling lama melewati tenggat, lalu yang
                risikonya tertinggi, lalu yang paling tua.
              </p>
            </div>
            <Link :href="tautan.monitor" class="eq-tombol eq-tombol-kecil eq-tombol-lembut">
              Buka Monitor<Ikon nama="arrow-right" />
            </Link>
          </div>

          <ul>
            <li v-for="p in prioritas" :key="p.kode" class="ev-prioritas" :style="{ borderLeftColor: p.warna }">
              <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                <Link :href="p.url" class="ev-tautan num">{{ p.kode }}</Link>
                <span v-if="p.level" class="ev-pil num">{{ p.level }}</span>
                <span class="ev-pil">{{ p.status }}</span>
                <span class="text-[11.5px] text-stone-500">{{ p.lokasi }} · {{ p.perusahaan }}</span>
                <span class="ev-hitung sm:ml-auto" :class="p.lewatHari ? 'ev-nada-bahaya' : 'ev-nada-perhatian'">
                  <template v-if="p.lewatHari">Lewat {{ p.lewatHari }} hari</template>
                  <template v-else-if="p.batasAkhir">Tenggat {{ p.batasAkhir }}</template>
                  <template v-else>Tanpa batas akhir</template>
                </span>
              </div>
              <p class="mt-1 text-[12px] text-stone-600 line-clamp-2">{{ p.deskripsi }}</p>
              <p class="mt-0.5 text-[10.5px] text-stone-400">
                Terbuka {{ p.umur ?? '—' }} hari<template v-if="p.batasAkhir"> · batas akhir {{ p.batasAkhir }}</template>
              </p>
            </li>
            <li v-if="!prioritas.length" class="px-5 py-10 text-center text-[12.5px] text-stone-400">
              Tidak ada temuan terbuka pada periode ini.
            </li>
          </ul>
        </div>
      </div>
    </section>

    <!-- ══════ 3 · pola temuan ══════ -->
    <section id="ev-pola" class="ev-bagian grid grid-cols-1 gap-4">
      <h2 class="ev-judul-bagian"><span class="ev-nomor">3</span>Pola Temuan</h2>

      <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
        <!-- matriks -->
        <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
          <h3 class="text-[14px] font-bold text-cam-ink">Kategori × Tingkat Risiko</h3>
          <p class="text-[11.5px] text-stone-400 mt-0.5 leading-relaxed">
            Jenis temuan mana yang melahirkan risiko tinggi — bukan sekadar yang paling banyak.
          </p>

          <div class="mt-3 overflow-x-auto">
            <!-- data-tabel-tetap: peta panas dibaca sebagai kisi; di layar sempit ia
                 bergulir di wadahnya, bukan dipecah menjadi kartu. -->
            <table class="w-full text-[12px]" data-tabel-tetap>
              <thead>
                <tr>
                  <th class="ev-th text-left !pl-0">Kategori</th>
                  <th v-for="k in matriks.kolom" :key="k.label" class="ev-th text-center">
                    <span class="inline-flex items-center gap-1.5">
                      <i class="ev-titik" :style="{ background: k.warna }"></i>{{ k.label }}
                    </span>
                  </th>
                  <th class="ev-th text-right !pr-0">Total</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="b in matriks.baris" :key="b.kategori">
                  <td class="py-1.5 pr-3 font-semibold text-stone-600">{{ b.kategori }}</td>
                  <td v-for="(n, j) in b.sel" :key="j" class="px-1 py-1">
                    <div class="ev-sel num" :class="{ 'ev-sel-pekat': pekat(n, matriks.maks) }"
                         :style="{ background: campur(matriks.kolom[j]?.warna ?? '#A8A29E', n, matriks.maks) }">{{ n || '·' }}</div>
                  </td>
                  <td class="py-1.5 pl-3 num text-right font-bold text-cam-ink">{{ b.total }}</td>
                </tr>
                <tr v-if="!matriks.baris.length">
                  <td :colspan="matriks.kolom.length + 2" class="py-8 text-center text-stone-400">Belum ada data.</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- pareto -->
        <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
          <h3 class="text-[14px] font-bold text-cam-ink">Pareto Penyebab</h3>
          <p class="text-[11.5px] text-stone-400 mt-0.5 leading-relaxed">
            <span class="num">{{ pareto.total }}</span> penyebab tercatat —
            <span class="num">{{ pareto.ta }}</span> tindakan tidak aman (TA),
            <span class="num">{{ pareto.kta }}</span> kondisi tidak aman (KTA), <span class="num">{{ pareto.ragam }}</span> ragam.
            <template v-if="pareto.penentu">
              <b class="text-stone-600">{{ pareto.penentu }} penyebab teratas</b> menyumbang ±80% — kerjakan itu lebih dulu.
            </template>
          </p>

          <ol class="mt-3 space-y-2">
            <template v-for="(b, i) in pareto.baris" :key="b.jenis + b.label">
              <li :class="{ 'opacity-60': !b.penentu }">
                <div class="flex items-center gap-2 text-[11.5px]">
                  <span class="ev-pil" :class="b.jenis === 'TA' ? 'ev-pil-ta' : 'ev-pil-kta'">{{ b.jenis }}</span>
                  <span class="min-w-0 truncate font-semibold text-stone-600" :title="b.label">{{ b.label }}</span>
                  <span class="ml-auto shrink-0 num font-bold text-cam-ink">{{ b.nilai }}</span>
                  <span class="shrink-0 num w-[4.2rem] text-right text-stone-400" title="Kumulatif">Σ {{ persen(b.kumulatif) }}</span>
                </div>
                <div class="ev-trek mt-1">
                  <div class="ev-isi" :class="b.penentu ? 'ev-isi-penentu' : 'ev-isi-redup'"
                       :style="{ width: lebar(b.nilai, pareto.maks) + '%' }"></div>
                </div>
              </li>
              <li v-if="i === pareto.penentu - 1 && i < pareto.baris.length - 1" class="ev-batas-80" aria-hidden="true">
                <span>batas 80%</span>
              </li>
            </template>
            <li v-if="!pareto.baris.length" class="py-6 text-center text-[12px] text-stone-400">
              Belum ada penyebab TA/KTA yang diuraikan.
            </li>
          </ol>
        </div>
      </div>

      <!-- lokasi -->
      <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
          <h3 class="text-[14px] font-bold text-cam-ink">Lokasi Paling Berbobot Risiko</h3>
          <span class="text-[11px] text-stone-400">
            dari <span class="num">{{ lokasi.jumlahLokasi }}</span> lokasi · bobot tinggi 5, sedang 3, rendah 1
          </span>
        </div>
        <p class="text-[11.5px] text-stone-400 mt-0.5">
          Hazard report dan temuan inspeksi digabung. Satu temuan berisiko tinggi lebih berat daripada
          beberapa temuan rendah.
        </p>

        <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
          <div v-for="(l, i) in lokasi.baris" :key="l.lokasi" class="ev-lokasi">
            <div class="flex items-start gap-2">
              <span class="ev-peringkat num">{{ i + 1 }}</span>
              <b class="flex-1 min-w-0 text-[13px] leading-snug text-cam-ink break-words">{{ l.lokasi }}</b>
              <span class="num text-[11px] text-stone-400 shrink-0">bobot {{ l.bobot }}</span>
            </div>
            <div class="ev-trek mt-2">
              <div class="ev-isi ev-isi-bahaya" :style="{ width: lebar(l.bobot, lokasi.maks) + '%' }"></div>
            </div>
            <dl class="mt-2 grid grid-cols-3 gap-1 text-center">
              <div><dt class="ev-dt">Hazard</dt><dd class="num font-bold text-cam-ink">{{ l.hazard }}</dd></div>
              <div><dt class="ev-dt">Inspeksi</dt><dd class="num font-bold text-cam-ink">{{ l.inspeksi }}</dd></div>
              <div><dt class="ev-dt">Tinggi</dt>
                <dd class="num font-bold" :class="l.tinggi ? 'text-red-600' : 'text-stone-400'">{{ l.tinggi }}</dd></div>
            </dl>
            <p class="mt-1.5 text-[10.5px] text-stone-400 leading-snug">
              {{ l.terbuka }} terbuka<span v-if="l.lewat" class="text-red-600 font-semibold"> · {{ l.lewat }} lewat tenggat</span>
              · penutupan {{ persen(l.penutupan) }}
            </p>
          </div>
          <p v-if="!lokasi.baris.length" class="text-[12px] text-stone-400">Belum ada data.</p>
        </div>
      </div>
    </section>

    <!-- ══════ 4 · rapor perusahaan ══════ -->
    <section id="ev-rapor" class="ev-bagian grid grid-cols-1 gap-4">
      <h2 class="ev-judul-bagian"><span class="ev-nomor">4</span>Rapor Perusahaan Terlapor</h2>

      <div class="bg-white rounded-2xl shadow-card border border-stone-100 overflow-hidden">
        <div class="px-5 pt-4 pb-3">
          <p class="text-[11.5px] text-stone-400 leading-relaxed max-w-3xl">
            Indeks yang sama dihitung per perusahaan dan diurut dari yang terbaik. Kepatuhan inspeksi ikut
            bila perusahaan itu diinspeksi pada periode yang sama.
            <template v-if="!banyakPerusahaan && rapor.length"> Saat ini hanya satu perusahaan dalam saringan.</template>
          </p>
        </div>
        <div class="overflow-x-auto">
          <!-- Padat: sebelas kolom harus muat selebar halaman desktop (±980 px pada
               layar 1280); judul berkata dua boleh turun baris. -->
          <table class="w-full text-[12.5px] ev-tabel-padat">
            <thead>
              <tr class="bg-stone-50 border-y border-stone-100">
                <th class="ev-th text-right">#</th>
                <th class="ev-th text-left">Perusahaan</th>
                <th class="ev-th text-left">Indeks</th>
                <th class="ev-th text-right">Laporan</th>
                <th class="ev-th text-right">Tinggi</th>
                <th class="ev-th text-right">Terbuka</th>
                <th class="ev-th text-right">Lewat</th>
                <th class="ev-th text-right">Penutupan</th>
                <th class="ev-th ev-th-bungkus text-right">Tepat tenggat</th>
                <th class="ev-th ev-th-bungkus text-right">Rerata hari</th>
                <th class="ev-th ev-th-bungkus text-right">Kepatuhan inspeksi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="r in rapor" :key="r.nama" class="border-b border-stone-100 last:border-0">
                <td class="px-3 py-3 num text-stone-400">{{ r.peringkat }}</td>
                <td class="px-3 py-3 font-semibold text-cam-ink min-w-[10rem]">{{ r.nama }}</td>
                <td class="px-3 py-3">
                  <span class="ev-hitung whitespace-nowrap" :class="`ev-nada-${r.nada}`">
                    <b>{{ r.grade ?? '–' }}</b> <span class="num">{{ angka(r.skor) }}</span>
                  </span>
                </td>
                <td class="px-3 py-3 num text-stone-600">{{ r.total }}</td>
                <td class="px-3 py-3 num" :class="r.tinggi ? 'text-red-600 font-semibold' : 'text-stone-400'">{{ r.tinggi }}</td>
                <td class="px-3 py-3 num text-stone-600">{{ r.terbuka }}</td>
                <td class="px-3 py-3 num" :class="r.lewat ? 'text-red-600 font-bold' : 'text-stone-400'">{{ r.lewat }}</td>
                <td class="px-3 py-3 num text-stone-600">{{ persen(r.penutupan) }}</td>
                <td class="px-3 py-3 num text-stone-600">{{ persen(r.tepat) }}</td>
                <td class="px-3 py-3 num text-stone-600">{{ angka(r.rerataHari) }}</td>
                <td class="px-3 py-3 num text-stone-600">{{ persen(r.kepatuhan) }}</td>
              </tr>
              <tr v-if="!rapor.length">
                <td colspan="11" class="px-3 py-10 text-center text-stone-400">Belum ada data.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- ══════ 5 · partisipasi & waktu ══════ -->
    <section id="ev-orang" class="ev-bagian grid grid-cols-1 gap-4">
      <h2 class="ev-judul-bagian"><span class="ev-nomor">5</span>Partisipasi &amp; Waktu Temuan</h2>

      <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
          <h3 class="text-[14px] font-bold text-cam-ink">Saluran Pelaporan</h3>
          <p class="text-[11.5px] text-stone-400 mt-0.5 mb-4">
            <b class="num text-stone-600">{{ partisipasi.pelapor }}</b> pelapor aktif ·
            <span class="num">{{ angka(partisipasi.rerata) }}</span> laporan per orang
          </p>
          <DonatKategori :potong="partisipasi.saluran" satuan="laporan" tegak />
        </div>

        <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
          <h3 class="text-[14px] font-bold text-cam-ink">Per Departemen Pelapor</h3>
          <p class="text-[11.5px] text-stone-400 mt-0.5 mb-3">Laporan · pelapor · risiko tinggi</p>
          <ul class="space-y-2.5">
            <li v-for="d in partisipasi.departemen" :key="d.label">
              <div class="flex items-center gap-2 text-[11.5px]">
                <span class="min-w-0 truncate font-semibold text-stone-600" :title="d.label">{{ d.label }}</span>
                <span class="ml-auto shrink-0 num font-bold text-cam-ink">{{ d.laporan }}</span>
                <span class="shrink-0 num text-stone-400">· {{ d.pelapor }} org</span>
                <span v-if="d.tinggi" class="shrink-0 num text-red-600">· {{ d.tinggi }}</span>
              </div>
              <div class="ev-trek mt-1">
                <div class="ev-isi ev-isi-aksen" :style="{ width: lebar(d.laporan, partisipasi.maksDept) + '%' }"></div>
              </div>
            </li>
            <li v-if="!partisipasi.departemen.length" class="text-[12px] text-stone-400">Belum ada data.</li>
          </ul>
        </div>

        <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
          <h3 class="text-[14px] font-bold text-cam-ink">Per Golongan Jabatan</h3>
          <p class="text-[11.5px] text-stone-400 mt-0.5 mb-3">
            Laporan · pelapor · risiko tinggi. Golongan menentukan target KPI pelaporan.
          </p>
          <!-- Daftar berbatang, bukan tabel: sepertiga lebar desktop terlalu
               sempit untuk empat kolom, dan bentuknya kini sama dengan kartu
               departemen di sebelahnya. -->
          <ul class="space-y-2.5">
            <li v-for="g in partisipasi.golongan" :key="g.label">
              <div class="flex items-center gap-2 text-[11.5px]">
                <span class="min-w-0 truncate font-semibold text-stone-600" :title="g.label">{{ g.label }}</span>
                <span class="ml-auto shrink-0 num font-bold text-cam-ink">{{ g.laporan }}</span>
                <span class="shrink-0 num text-stone-400">· {{ g.pelapor }} org</span>
                <span v-if="g.tinggi" class="shrink-0 num text-red-600">· {{ g.tinggi }}</span>
              </div>
              <div class="ev-trek mt-1">
                <div class="ev-isi ev-isi-aksen" :style="{ width: lebar(g.laporan, maksGolongan) + '%' }"></div>
              </div>
            </li>
            <li v-if="!partisipasi.golongan.length" class="text-[12px] text-stone-400">Belum ada data.</li>
          </ul>
        </div>
      </div>

      <!-- peta waktu -->
      <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
          <h3 class="text-[14px] font-bold text-cam-ink">Peta Waktu Temuan</h3>
          <span v-if="waktu.puncak" class="ev-hitung ev-nada-netral">
            Puncak: {{ waktu.puncak.hari }}<template v-if="waktu.puncak.blok">, {{ waktu.puncak.blok.toLowerCase() }}</template>
          </span>
        </div>
        <p class="text-[11.5px] text-stone-400 mt-0.5 leading-relaxed">
          Hari × blok jam temuan (WITA). Jadwalkan inspeksi dan pengawasan pada sel yang paling pekat.
          <template v-if="waktu.tanpaJam">
            <span class="num">{{ waktu.tanpaJam }}</span> laporan tanpa jam temuan hanya terhitung pada jumlah per hari.
          </template>
        </p>

        <div class="mt-3 overflow-x-auto">
          <table class="ev-peta w-full min-w-[30rem] text-[12px]" data-tabel-tetap>
            <thead>
              <tr>
                <th class="ev-th text-left !pl-0">Hari</th>
                <th v-for="b in waktu.blok" :key="b.label" class="ev-th text-center">
                  {{ b.label }}<br><span class="ev-rentang num">{{ b.rentang }}</span>
                </th>
                <th class="ev-th text-right !pr-0">Jumlah</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(r, i) in waktu.matriks" :key="r.hari">
                <td class="py-1 pr-3 font-semibold text-stone-600">{{ r.hari }}</td>
                <td v-for="(n, j) in r.sel" :key="j" class="px-1 py-1">
                  <div class="ev-sel num" :class="{ 'ev-sel-pekat': pekat(n, waktu.maksSel) }"
                       :style="{ background: campur('var(--eq-aksen, #D97706)', n, waktu.maksSel) }">{{ n || '·' }}</div>
                </td>
                <td class="py-1 pl-3 num text-right font-bold text-cam-ink">{{ waktu.hari[i]?.nilai ?? 0 }}</td>
              </tr>
              <tr class="border-t border-stone-100">
                <td class="py-2 pr-3 ev-dt text-left">Jumlah</td>
                <td v-for="b in waktu.blok" :key="b.label" class="py-2 num text-center font-bold text-stone-600">{{ b.nilai }}</td>
                <td></td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- ══════ 6 · mutu pengendalian & data ══════ -->
    <section id="ev-mutu" class="ev-bagian grid grid-cols-1 gap-4">
      <h2 class="ev-judul-bagian"><span class="ev-nomor">6</span>Mutu Pengendalian &amp; Data</h2>

      <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
        <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
          <h3 class="text-[14px] font-bold text-cam-ink">Hirarki Pengendalian</h3>
          <p class="text-[11.5px] text-stone-400 mt-0.5 mb-4 leading-relaxed">
            Eliminasi, substitusi, dan rekayasa mengubah bahayanya sendiri; administratif dan APD
            bergantung pada kepatuhan orang.
            <template v-if="pengendalian.kosong"><span class="num">{{ pengendalian.kosong }}</span> laporan belum mencatat hirarkinya.</template>
          </p>
          <DonatKategori :potong="pengendalian.potong" satuan="laporan" />

          <div class="mt-4 grid grid-cols-2 gap-3">
            <div class="ev-ubin" :class="`ev-nada-${nadaPersen(pengendalian.kuatPct)}`">
              <span class="ev-ubin-label">Pengendalian kuat</span>
              <b class="ev-ubin-angka num">{{ persen(pengendalian.kuatPct) }}</b>
              <span class="ev-ubin-ket">seluruh laporan</span>
            </div>
            <div class="ev-ubin" :class="`ev-nada-${nadaPersen(pengendalian.kuatTinggiPct)}`">
              <span class="ev-ubin-label">Kuat pada risiko tinggi</span>
              <b class="ev-ubin-angka num">{{ persen(pengendalian.kuatTinggiPct) }}</b>
              <span class="ev-ubin-ket">
                <template v-if="pengendalian.lemahTinggi">{{ pengendalian.lemahTinggi }} hanya administratif/APD</template>
                <template v-else>dari {{ pengendalian.tinggi }} temuan tinggi</template>
              </span>
            </div>
          </div>
        </div>

        <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
          <div class="flex flex-col items-center gap-4 sm:flex-row sm:items-start">
            <CincinPersen :persen="kualitas.skor" :ukuran="118" :tebal="11" ket="kelengkapan" />
            <div class="min-w-0 flex-1">
              <h3 class="text-[14px] font-bold text-cam-ink">Kelengkapan Data</h3>
              <p class="text-[11.5px] text-stone-400 mt-0.5 leading-relaxed">
                Angka evaluasi hanya sebaik datanya. <b class="num text-stone-600">{{ kualitas.lengkap }}</b>
                dari <span class="num">{{ kualitas.laporan }}</span> laporan berisi lengkap pada isian
                pokoknya. Isian yang hanya berlaku untuk sebagian laporan dinilai terhadap sebagian itu saja.
              </p>
            </div>
          </div>

          <ul class="mt-4 space-y-2">
            <li v-for="b in kualitas.baris" :key="b.kunci">
              <div class="flex items-center gap-2 text-[11.5px]">
                <span class="min-w-0 truncate text-stone-600">{{ b.label }}</span>
                <span class="ml-auto shrink-0 num text-stone-400">{{ b.terisi }}/{{ b.dasar }}</span>
                <span class="shrink-0 num w-12 text-right font-bold"
                      :class="b.pct === null ? 'text-stone-400' : 'text-cam-ink'">{{ persen(b.pct) }}</span>
              </div>
              <div class="ev-trek mt-1">
                <div class="ev-isi" :class="`ev-isi-${nadaPersen(b.pct)}`" :style="{ width: (b.pct ?? 0) + '%' }"></div>
              </div>
            </li>
          </ul>
        </div>
      </div>
    </section>

    <!-- ══════ 7 · inspeksi & temuan berulang ══════ -->
    <section id="ev-inspeksi" class="ev-bagian grid grid-cols-1 gap-4">
      <h2 class="ev-judul-bagian"><span class="ev-nomor">7</span>Inspeksi &amp; Temuan Berulang</h2>

      <div class="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
        <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
          <div class="flex flex-col items-center gap-5 sm:flex-row sm:items-start">
            <CincinPersen :persen="inspeksi.kepatuhan" :ukuran="118" :tebal="11" ket="kepatuhan" />
            <div class="min-w-0 flex-1 w-full">
              <h3 class="text-[14px] font-bold text-cam-ink">Hasil Inspeksi</h3>
              <p class="text-[11.5px] text-stone-400 mt-0.5">Kepatuhan = sesuai ÷ (sesuai + tidak sesuai); N/A tidak dihitung.</p>
              <dl class="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-6 xl:grid-cols-3 2xl:grid-cols-6">
                <div class="ev-angka-kecil"><dt class="ev-dt">Inspeksi</dt><dd class="num">{{ inspeksi.dijalankan }}</dd></div>
                <div class="ev-angka-kecil"><dt class="ev-dt">Diperiksa</dt><dd class="num">{{ inspeksi.diperiksa }}</dd></div>
                <div class="ev-angka-kecil"><dt class="ev-dt">Sesuai</dt><dd class="num text-emerald-600">{{ inspeksi.sesuai }}</dd></div>
                <div class="ev-angka-kecil"><dt class="ev-dt">Tidak sesuai</dt><dd class="num text-red-600">{{ inspeksi.tidakSesuai }}</dd></div>
                <div class="ev-angka-kecil"><dt class="ev-dt">N/A</dt><dd class="num">{{ inspeksi.na }}</dd></div>
                <div class="ev-angka-kecil"><dt class="ev-dt">Dinaikkan</dt><dd class="num">{{ persen(inspeksi.dinaikkanPct) }}</dd></div>
              </dl>
              <p v-if="inspeksi.tinggiBelumNaik" class="ev-hitung ev-nada-perhatian mt-3">
                {{ inspeksi.tinggiBelumNaik }} temuan inspeksi berisiko tinggi belum dinaikkan menjadi hazard report
              </p>
            </div>
          </div>

          <div class="mt-5 grid grid-cols-1 gap-5 lg:grid-cols-2">
            <div>
              <h4 class="ev-label mb-2">Per jenis inspeksi</h4>
              <table class="w-full text-[12px]">
                <tbody>
                  <tr v-for="j in inspeksi.perJenis" :key="j.jenis" class="border-b border-stone-100 last:border-0">
                    <td class="py-2 font-semibold text-stone-600">{{ j.jenis }}</td>
                    <td class="py-2 num text-stone-400">{{ j.inspeksi }}×</td>
                    <td class="py-2 num text-stone-400">{{ j.tidakSesuai }} TS</td>
                    <td class="py-2 num font-bold text-cam-ink">{{ persen(j.kepatuhan) }}</td>
                  </tr>
                  <tr v-if="!inspeksi.perJenis.length">
                    <td class="py-4 text-stone-400">Belum ada inspeksi pada periode ini.</td>
                  </tr>
                </tbody>
              </table>
            </div>
            <div>
              <h4 class="ev-label mb-2">Parameter paling sering tidak sesuai</h4>
              <ul class="space-y-2">
                <li v-for="p in inspeksi.parameter" :key="p.label">
                  <div class="flex items-center gap-2 text-[11.5px]">
                    <span class="min-w-0 truncate text-stone-600" :title="p.label">{{ p.label }}</span>
                    <span class="ml-auto shrink-0 num font-bold text-cam-ink">{{ p.nilai }}</span>
                  </div>
                  <div class="ev-trek mt-1">
                    <div class="ev-isi ev-isi-bahaya" :style="{ width: lebar(p.nilai, inspeksi.maksParameter) + '%' }"></div>
                  </div>
                </li>
                <li v-if="!inspeksi.parameter.length" class="text-[12px] text-stone-400">Tidak ada butir tidak sesuai.</li>
              </ul>
            </div>
          </div>
        </div>

        <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
          <h3 class="text-[14px] font-bold text-cam-ink">Temuan Berulang</h3>
          <p class="text-[11.5px] text-stone-400 mt-0.5 leading-relaxed">
            Lokasi dan perihal yang sama muncul lagi dalam <span class="num">{{ berulang.bulan }}</span> bulan
            terakhir — jendela ini tidak mengikuti saringan periode.
          </p>

          <div class="mt-4 grid grid-cols-2 gap-3">
            <div class="ev-ubin" :class="berulang.kelompok ? 'ev-nada-perhatian' : 'ev-nada-baik'">
              <span class="ev-ubin-label">Kelompok berulang</span>
              <b class="ev-ubin-angka num">{{ berulang.kelompok }}</b>
              <span class="ev-ubin-ket">{{ berulang.terlibat }} temuan terlibat</span>
            </div>
            <div class="ev-ubin" :class="berulang.kambuh ? 'ev-nada-bahaya' : 'ev-nada-baik'">
              <span class="ev-ubin-label">Kambuh sesudah ditangani</span>
              <b class="ev-ubin-angka num">{{ berulang.kambuh }}</b>
              <span class="ev-ubin-ket">{{ berulang.menahun }} kelompok ≥ 3 bulan</span>
            </div>
          </div>

          <ul v-if="berulang.teratas.length" class="mt-4 space-y-2">
            <li v-for="g in berulang.teratas" :key="g.sumber + g.lokasi + g.perihal" class="ev-lokasi">
              <p class="text-[12px] font-bold text-cam-ink">{{ g.perihal }}</p>
              <p class="text-[11px] text-stone-500">{{ g.lokasi }}<template v-if="g.perusahaan"> · {{ g.perusahaan }}</template></p>
              <p class="mt-1 text-[10.5px] text-stone-400">
                <span class="num">{{ g.jumlah }}</span>× dalam <span class="num">{{ g.bulan }}</span> bulan
                <span v-if="g.kambuh" class="text-red-600 font-semibold"> · kambuh {{ g.kambuh }}</span>
                <span v-if="g.tinggi"> · {{ g.tinggi }} tinggi</span>
              </p>
            </li>
          </ul>

          <Link :href="berulang.tautan" class="eq-tombol eq-tombol-kecil eq-tombol-lembut mt-4">
            Buka analisa Temuan Berulang<Ikon nama="arrow-right" />
          </Link>
        </div>
      </div>
    </section>
  </div>
</template>

<style scoped>
/* Berawalan ev- supaya tidak menabrak kelas global .eq-*. Setiap warna
   yang ditulis di sini punya pasangan mode gelap di bagian bawah. */

.ev-bagian { scroll-margin-top: 5.5rem; }

.ev-label {
  display: block; font-size: 10px; font-weight: 800; letter-spacing: .05em;
  text-transform: uppercase; color: #78716C;
}

.ev-judul-bagian {
  display: flex; align-items: center; gap: .6rem;
  font-size: 15px; font-weight: 800; letter-spacing: -.01em; color: var(--eq-judul, #0F1720);
}
.ev-nomor {
  display: inline-grid; place-items: center; width: 1.65rem; height: 1.65rem; border-radius: .55rem;
  font-size: 12px; font-weight: 800; color: #fff;
  background: linear-gradient(135deg, var(--eq-aksen, #D97706), var(--eq-aksen-gelap, #B45309));
}

/* Navigasi bagian: pil bernomor sama tinggi (30 px), nomornya sama
   dengan nomor judul bagian di bawahnya. */
.ev-navigasi {
  display: flex; flex-wrap: wrap; gap: 6px; margin-top: 12px; padding-top: 12px;
  border-top: 1px solid #F0EFED;
}
.ev-lompat {
  display: inline-flex; align-items: center; gap: 7px; height: 30px; padding: 0 12px 0 4px;
  border-radius: 999px; border: 1px solid #ECEAE8; background: #FAFAF9; white-space: nowrap;
  font-size: 11.5px; font-weight: 600; color: #57534E;
  transition: border-color .15s, color .15s, background-color .15s, transform .15s;
}
.ev-lompat-no {
  display: inline-grid; place-items: center; width: 22px; height: 22px; border-radius: 999px;
  font-size: 10.5px; font-weight: 800; color: var(--eq-aksen-gelap, #B45309);
  background: color-mix(in srgb, var(--eq-aksen, #D97706) 13%, #fff);
  transition: background-color .15s, color .15s;
}
.ev-lompat:hover {
  border-color: color-mix(in srgb, var(--eq-aksen, #D97706) 45%, #fff);
  color: var(--eq-aksen-gelap, #B45309); background: #fff; transform: translateY(-1px);
}
.ev-lompat:hover .ev-lompat-no {
  color: #fff; background: linear-gradient(135deg, var(--eq-aksen-terang, #F59E0B), var(--eq-aksen-gelap, #B45309));
}
.ev-lompat:focus-visible { outline: 2px solid color-mix(in srgb, var(--eq-aksen, #D97706) 40%, transparent); outline-offset: 2px; }

/* ── nada ── */
.ev-nada-baik      { background: #F0FDF4; border-color: #BBF7D0; color: #15803D; }
.ev-nada-perhatian { background: #FFFBEB; border-color: #FDE68A; color: #92400E; }
.ev-nada-bahaya    { background: #FEF2F2; border-color: #FECACA; color: #B91C1C; }
.ev-nada-netral    { background: #FAFAF9; border-color: #E7E5E4; color: #57534E; }

.ev-huruf-baik      { color: #15803D; }
.ev-huruf-perhatian { color: #B45309; }
.ev-huruf-bahaya    { color: #B91C1C; }
.ev-huruf-netral    { color: #78716C; }

/* ── indeks ── */
.ev-cincin { position: relative; flex: none; }
.ev-cincin svg { width: 100%; height: 100%; display: block; }
.ev-cincin-jalur { stroke: #EFEEEA; }
.ev-cincin-dalam { fill: #FAFAF8; }
.ev-busur {
  filter: drop-shadow(0 3px 6px rgba(16, 24, 40, .12));
  transition: stroke-dasharray 1.1s cubic-bezier(.2, .8, .25, 1);
}
.ev-cincin-batas { stroke: #fff; stroke-width: 2.5; }
@media (prefers-reduced-motion: reduce) { .ev-busur { transition: none; } }
.ev-cincin-isi {
  position: absolute; inset: 0; display: flex; flex-direction: column;
  align-items: center; justify-content: center; gap: 2px;
}
.ev-cincin-angka { font-size: 2.35rem; font-weight: 800; letter-spacing: -.04em; line-height: 1; }
.ev-cincin-ket { font-size: 10.5px; color: #A8A29E; }

.ev-grade {
  display: inline-flex; align-items: center; gap: .5rem; border: 1px solid;
  border-radius: 999px; padding: .3rem .85rem .3rem .35rem; font-size: 13px; font-weight: 800;
}
.ev-grade-huruf {
  display: inline-grid; place-items: center; width: 1.7rem; height: 1.7rem; border-radius: 999px;
  font-size: 14px; color: #fff;
}
.ev-latar-baik      { background: #16A34A; }
.ev-latar-perhatian { background: #D97706; }
.ev-latar-bahaya    { background: #DC2626; }
.ev-latar-netral    { background: #A8A29E; }

/* ── batang ── */
/* 8 px bergradien: cukup tebal untuk dibandingkan sekilas, ujungnya
   lebih terang supaya panjangnya terbaca sebagai "isi", bukan garis. */
.ev-trek { height: 8px; border-radius: 999px; background: #F1F0EC; overflow: hidden; }
.ev-isi {
  height: 100%; border-radius: 999px; min-width: 0;
  transition: width .9s cubic-bezier(.2, .8, .25, 1);
}
.ev-isi-baik      { background: linear-gradient(90deg, #15803D, #4ADE80); }
.ev-isi-perhatian { background: linear-gradient(90deg, #D97706, #FCD34D); }
.ev-isi-bahaya    { background: linear-gradient(90deg, #B91C1C, #F87171); }
.ev-isi-netral    { background: #D6D3D1; }
.ev-isi-aksen     { background: linear-gradient(90deg, var(--eq-aksen-gelap, #B45309), var(--eq-aksen-terang, #F59E0B)); }
.ev-isi-penentu   { background: linear-gradient(90deg, #C2410C, #FB923C); }
.ev-isi-redup     { background: #D6D3D1; }
@media (prefers-reduced-motion: reduce) { .ev-isi, .ev-umur-pita { transition: none; } }

/* Umur temuan: pita bertumpuk 18 px, sela putih 2 px antarpita. */
.ev-umur {
  display: flex; gap: 2px; height: 18px; border-radius: 7px; overflow: hidden; background: #F1F0EC;
}
.ev-umur-pita {
  display: grid; place-items: center; height: 100%; min-width: 0; overflow: hidden;
  transition: width .9s cubic-bezier(.2, .8, .25, 1);
}
.ev-umur-pita span { font-size: 10px; font-weight: 800; color: #fff; line-height: 1; text-shadow: 0 1px 1px rgba(0, 0, 0, .18); }

/* ── kesimpulan ── */
.ev-hitung {
  display: inline-flex; align-items: center; gap: .3rem; border: 1px solid; border-radius: 999px;
  padding: .15rem .6rem; font-size: 11px; font-weight: 700;
}
.ev-temuan { border: 1px solid; border-left-width: 4px; border-radius: 12px; padding: .65rem .85rem; }
.ev-temuan-tanda { font-size: 9.5px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; opacity: .85; }
.ev-temuan-judul { font-size: 13px; font-weight: 800; line-height: 1.35; margin-top: .1rem; }
.ev-temuan-teks { font-size: 12px; line-height: 1.5; margin-top: .2rem; opacity: .92; }
.ev-temuan-aksi { font-size: 12px; line-height: 1.5; margin-top: .35rem; }

/* ── kartu ── */
.ev-angka { font-size: 26px; font-weight: 800; letter-spacing: -.03em; line-height: 1.1; margin-top: .35rem; }
.ev-satuan { font-size: 12px; font-weight: 700; margin-left: .3rem; opacity: .6; letter-spacing: 0; }
.ev-satuan-rapat { margin-left: .05rem; }
.ev-delta {
  display: inline-flex; flex-wrap: wrap; align-items: center; gap: .25rem; margin-top: .5rem;
  border: 1px solid; border-radius: 8px; padding: .12rem .45rem; font-size: 10.5px; font-weight: 700;
}
.ev-delta-lalu { font-weight: 500; opacity: .8; }

/* ── legenda ── */
.ev-legenda { display: flex; flex-wrap: wrap; gap: .35rem 1rem; font-size: 11.5px; color: #57534E; }
.ev-legenda li { display: inline-flex; align-items: center; gap: .4rem; }
.ev-kotak { display: inline-block; width: .7rem; height: .7rem; border-radius: 3px; }

/* ── tabel ── */
.ev-th {
  font-weight: 700; color: #78716C; text-transform: uppercase;
  letter-spacing: .04em; font-size: 10px; padding: .6rem 1rem; white-space: nowrap;
}
.ev-tabel-padat .ev-th { padding-left: .75rem; padding-right: .75rem; }
.ev-th-bungkus { white-space: normal; line-height: 1.25; }
.ev-baris-total td { background: #FAFAF9; }
.ev-titik { display: inline-block; width: .6rem; height: .6rem; border-radius: 999px; flex: none; }
.ev-pil {
  display: inline-flex; align-items: center; padding: .1rem .5rem; border-radius: 999px;
  font-size: 10px; font-weight: 800; background: #F5F5F4; color: #57534E; white-space: nowrap;
}
.ev-pil-ta  { background: #E0F2FE; color: #075985; }
.ev-pil-kta { background: #FEF3C7; color: #92400E; }

/* ── prioritas ── */
.ev-prioritas { border-left: 4px solid; padding: .8rem 1.25rem; border-bottom: 1px solid #F0EFED; }
.ev-prioritas:last-child { border-bottom: 0; }
.ev-tautan {
  display: inline-flex; align-items: center; min-height: 1.75rem;
  font-size: 13px; font-weight: 800; color: var(--eq-judul, #0F1720);
}
.ev-tautan:hover { text-decoration: underline; }

/* ── pola ── */
.ev-sel {
  display: grid; place-items: center; min-height: 2rem; border-radius: 8px;
  background: #F5F5F4; color: #57534E; font-weight: 700;
}
.ev-sel-pekat { color: #fff; }
.ev-batas-80 { display: flex; align-items: center; gap: .5rem; padding: .15rem 0; }
.ev-batas-80 span {
  display: inline-flex; align-items: center; height: 20px; padding: 0 9px; border-radius: 999px;
  font-size: 10px; font-weight: 800; letter-spacing: .03em; text-transform: uppercase;
  color: #C2410C; background: #FFF4EC; border: 1px solid #FED7AA;
}
.ev-batas-80::before, .ev-batas-80::after { content: ''; flex: 1; border-top: 1.5px dashed #FDBA74; }
.ev-rentang { font-weight: 500; letter-spacing: 0; text-transform: none; color: #A8A29E; }

.ev-lokasi { border: 1px solid #F0EFED; border-radius: 14px; padding: .8rem .9rem; background: #FCFCFB; }
.ev-peringkat {
  display: inline-grid; place-items: center; width: 1.4rem; height: 1.4rem; border-radius: .45rem;
  background: #FEE2E2; color: #B91C1C; font-size: 11px; font-weight: 800; flex: none;
}
.ev-dt { font-size: 9.5px; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; color: #A8A29E; }

/* ── ubin ── */
.ev-ubin { display: flex; flex-direction: column; gap: .15rem; border: 1px solid; border-radius: 14px; padding: .75rem .85rem; }
.ev-ubin-label { font-size: 9.5px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; opacity: .8; }
.ev-ubin-angka { font-size: 22px; font-weight: 800; letter-spacing: -.02em; line-height: 1.15; }
.ev-ubin-ket { font-size: 10.5px; opacity: .85; line-height: 1.35; }

.ev-angka-kecil { border: 1px solid #F0EFED; border-radius: 10px; padding: .45rem .5rem; text-align: center; }
.ev-angka-kecil dd { font-size: 16px; font-weight: 800; color: var(--eq-judul, #0F1720); }

/* ══════ mode gelap ══════ */
[data-tema='gelap'] .ev-label,
[data-tema='gelap'] .ev-th { color: #96A8AF; }
[data-tema='gelap'] .ev-navigasi { border-top-color: #223238; }
[data-tema='gelap'] .ev-lompat { background: #101A1E; border-color: #223238; color: #B8C4C9; }
[data-tema='gelap'] .ev-lompat-no { background: color-mix(in srgb, var(--eq-aksen, #D97706) 22%, #101A1E); color: var(--eq-aksen-terang, #F59E0B); }
[data-tema='gelap'] .ev-lompat:hover { background: #141F23; color: var(--eq-aksen-terang, #F59E0B); }
[data-tema='gelap'] .ev-lompat:hover .ev-lompat-no { color: #fff; }

[data-tema='gelap'] .ev-nada-baik      { background: #0F2419; border-color: #1E4A30; color: #86EFAC; }
[data-tema='gelap'] .ev-nada-perhatian { background: #2A2010; border-color: #5B4614; color: #FCD34D; }
[data-tema='gelap'] .ev-nada-bahaya    { background: #2C1315; border-color: #5F2326; color: #FCA5A5; }
[data-tema='gelap'] .ev-nada-netral    { background: #101A1E; border-color: #223238; color: #B8C4C9; }

[data-tema='gelap'] .ev-huruf-baik      { color: #86EFAC; }
[data-tema='gelap'] .ev-huruf-perhatian { color: #FCD34D; }
[data-tema='gelap'] .ev-huruf-bahaya    { color: #FCA5A5; }
[data-tema='gelap'] .ev-huruf-netral    { color: #96A8AF; }

[data-tema='gelap'] .ev-cincin-jalur { stroke: #1E2C32; }
[data-tema='gelap'] .ev-cincin-dalam { fill: #17242A; }
[data-tema='gelap'] .ev-cincin-batas { stroke: #141F23; }
[data-tema='gelap'] .ev-cincin-ket { color: #8397A0; }

[data-tema='gelap'] .ev-trek,
[data-tema='gelap'] .ev-umur { background: #1F2B30; }
[data-tema='gelap'] .ev-isi-netral,
[data-tema='gelap'] .ev-isi-redup { background: #4A5A60; }

[data-tema='gelap'] .ev-legenda { color: #B8C4C9; }
[data-tema='gelap'] .ev-batas-80 span { background: #2E1A0E; border-color: #5C3415; color: #FDBA74; }
[data-tema='gelap'] .ev-batas-80::before,
[data-tema='gelap'] .ev-batas-80::after { border-top-color: #7C4A1E; }

[data-tema='gelap'] .ev-baris-total td { background: #101A1E; }
[data-tema='gelap'] .ev-pil { background: #1F2B30; color: #B8C4C9; }
[data-tema='gelap'] .ev-pil-ta { background: #0C2A3D; color: #7DD3FC; }
[data-tema='gelap'] .ev-pil-kta { background: #33270C; color: #FCD34D; }

[data-tema='gelap'] .ev-prioritas { border-bottom-color: #223238; }
[data-tema='gelap'] .ev-tautan { color: #E8EFF2; }

[data-tema='gelap'] .ev-sel { background: #1A272C; color: #B8C4C9; }
[data-tema='gelap'] .ev-sel-pekat { color: #fff; }
[data-tema='gelap'] .ev-rentang { color: #8397A0; }

[data-tema='gelap'] .ev-lokasi { background: #101A1E; border-color: #223238; }
[data-tema='gelap'] .ev-peringkat { background: #3B1517; color: #FCA5A5; }
[data-tema='gelap'] .ev-dt { color: #8397A0; }
[data-tema='gelap'] .ev-angka-kecil { border-color: #223238; }
[data-tema='gelap'] .ev-angka-kecil dd { color: #E8EFF2; }
</style>
