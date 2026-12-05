<script setup lang="ts">
/**
 * Hazard Report — analitik dan capaian KPI.
 *
 * Seluruh angka datang jadi dari server, termasuk persentase capaian
 * dan kalimat sorotannya: pembagian terhadap target bernilai nol hanya
 * perlu dijaga di satu tempat, dan tabel yang menghitung sendiri cepat
 * atau lambat ada yang lupa menjaganya.
 *
 * Susunannya menjawab tiga pertanyaan berurutan, dari atas ke bawah:
 * bagaimana keadaannya (enam kartu), apa yang perlu dikerjakan
 * (sorotan), dan siapa yang mengerjakannya (golongan lalu pelapor).
 * Grafik berada di antaranya sebagai penjelas, bukan sebagai pembuka —
 * halaman yang dibuka dengan grafik menuntut orang menafsirkannya
 * sendiri sebelum diberi satu angka pun.
 */
import { computed, reactive, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import type { HalamanAnalitikBahaya } from '../../types';
import DonatKategori from '../../Components/DonatKategori.vue';
import GrafikKolom from '../../Components/Hazard/GrafikKolom.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import { salinTeks } from '../../salin';

const props = defineProps<HalamanAnalitikBahaya>();

/* Tiga saringan v3.0: periode, perusahaan TERLAPOR (ditujukan kepada),
   dan perusahaan PELAPOR. Seluruh angka, unduhan CSV/xlsx, dan teks
   pengingat mengikuti ketiganya. */
const saring = reactive({
  bulan: props.saring?.bulan ?? props.bulan ?? null,
  terlapor: props.saring?.terlapor ?? null,
  pelapor: props.saring?.pelapor ?? null,
});

function terapkan() {
  const data: Record<string, string> = {};
  for (const [k, v] of Object.entries(saring)) if (v) data[k] = String(v);

  router.get('/hazard/analitik', data, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  });
}

const adaSaringPerusahaan = computed(() => !!(saring.terlapor || saring.pelapor));

/* ── pengingat KPI ── */
const tersalin = ref<'ya' | 'gagal' | null>(null);

async function salinPengingat() {
  if (!props.pengingat) return;
  tersalin.value = (await salinTeks(props.pengingat.teks)) ? 'ya' : 'gagal';
  window.setTimeout(() => { tersalin.value = null; }, 2500);
}

const lihatPengingat = ref(false);

/* Legenda tren jenis — hanya jenis yang benar-benar muncul dalam enam
   bulan itu; enam legenda untuk dua warna yang tampil hanya bising. */
const legendaJenis = computed(() => {
  const ada = new Set<string>();
  props.trenJenis.forEach((b) => b.tumpuk.forEach((p) => { if (p.nilai) ada.add(p.label); }));
  return (props.trenJenis[0]?.tumpuk ?? []).filter((p) => ada.has(p.label));
});

/**
 * Deret grafik tren 12 bulan. Server mengirim pita Tinggi → Sedang →
 * Rendah; grafik menumpuk deret pertama di DASAR, jadi urutannya
 * dibalik: Rendah di bawah, Tinggi di puncak — yang paling perlu
 * dilihat berada di atas batangnya, sama seperti sebelumnya.
 */
const deretTren = computed(() => {
  const pita = [...(props.tren[0]?.tumpuk ?? [])].reverse();
  return pita.map((p) => ({
    nama: p.label,
    warna: p.warna,
    nilai: props.tren.map((t) => t.tumpuk?.find((x) => x.label === p.label)?.nilai ?? 0),
  }));
});

const deretJenis = computed(() => legendaJenis.value.map((p) => ({
  nama: p.label,
  warna: p.warna,
  nilai: props.trenJenis.map((b) => b.tumpuk.find((x) => x.label === p.label)?.nilai ?? 0),
})));

/* Ikon per kartu ringkasan — penanda cepat, bukan pengganti labelnya. */
const IKON_KARTU: Record<string, string> = {
  total: 'file-text', capaian: 'target', orang: 'users',
  tinggi: 'triangle-alert', tutup: 'circle-check', lama: 'timer',
};

/** Pita capaian KPI: ≥100% tercapai, ≥60% mendekati, sisanya tertinggal. */
const pitaCapaian = (pct: number) => (pct >= 100 ? 'baik' : pct >= 60 ? 'perhatian' : 'bahaya');

/* Perusahaan hanya ditampilkan bila memang ada lebih dari satu di
   dalam daftarnya. Satu nama yang sama muncul tujuh kali tanpa kolom
   pembeda terbaca sebagai penggabungan yang gagal — padahal mereka
   memang tujuh orang berbeda di tujuh perusahaan. Ditampilkan selalu,
   ia menjadi kolom berisi satu nilai yang sama pada pengguna
   perusahaan tunggal, yang hanya memakan tempat. */
const banyakPerusahaan = computed(() => {
  const nama = new Set(props.pelapor.map((p) => p.perusahaan ?? '—'));
  return nama.size > 1;
});

const NADA: Record<string, { latar: string; huruf: string; garis: string }> = {
  baik:      { latar: '#F0FDF4', huruf: '#15803D', garis: '#BBF7D0' },
  perhatian: { latar: '#FFFBEB', huruf: '#92400E', garis: '#FDE68A' },
  bahaya:    { latar: '#FEF2F2', huruf: '#B91C1C', garis: '#FECACA' },
  netral:    { latar: '#FAFAF9', huruf: '#57534E', garis: '#E7E5E4' },
};

const nada = (k: string) => NADA[k] ?? NADA.netral;

const kepalaGolongan = ['Golongan', 'Orang', 'Target', 'Aktual', 'Capaian', 'Tercapai'];
const kananGolongan  = ['Orang', 'Target', 'Aktual', 'Tercapai'];

const semuaPelapor = ref(false);

const tampil = computed(() => (semuaPelapor.value ? props.pelapor : props.teratas));
</script>

<template>
  <Head title="Analitik & KPI" />

  <div class="space-y-5">

    <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-3 sm:p-4">
     <div class="flex flex-wrap items-center gap-2">
      <span class="block text-[12.5px] font-semibold text-stone-500 px-1">Saring</span>
      <select v-model="saring.bulan" @change="terapkan"
              class="ring-focus rounded-xl border border-stone-200 pl-3.5 pr-9 py-2.5 text-[12.5px]
                     font-semibold text-stone-600" aria-label="Bulan">
        <option :value="null">Semua bulan (akumulasi)</option>
        <option v-for="b in opsiBulan" :key="b.nilai" :value="b.nilai">{{ b.label }}</option>
      </select>

      <select v-model="saring.terlapor" @change="terapkan"
              class="ring-focus rounded-xl border border-stone-200 pl-3.5 pr-9 py-2.5 text-[12.5px]
                     font-semibold text-stone-600" aria-label="Perusahaan terlapor">
        <option :value="null">Semua perusahaan terlapor</option>
        <option v-for="c in (opsiTerlapor ?? [])" :key="c.id" :value="String(c.id)">{{ c.nama }}</option>
      </select>

      <select v-model="saring.pelapor" @change="terapkan"
              class="ring-focus rounded-xl border border-stone-200 pl-3.5 pr-9 py-2.5 text-[12.5px]
                     font-semibold text-stone-600" aria-label="Perusahaan pelapor">
        <option :value="null">Semua perusahaan pelapor</option>
        <option v-for="p in (opsiPelapor ?? [])" :key="p" :value="p">{{ p }}</option>
      </select>

      <span class="text-[11.5px] text-stone-400 sm:ml-auto">
        <span class="num font-bold text-stone-600">{{ total }}</span> laporan ·
        target dihitung atas <span class="num font-bold text-stone-600">{{ bulanAktif }}</span> bulan
      </span>
     </div>

     <!-- Unduhan di baris sendiri: dua tombol yang setara tingginya, tidak
          lagi satu tersisa sendirian di baris kedua saat layar menyempit. -->
     <div class="eq-tombol-deret mt-3 pt-3 border-t border-stone-100">
      <span class="text-[11px] font-bold uppercase tracking-wide text-stone-400 px-1">Unduh</span>
      <a :href="ekspor" class="eq-tombol eq-tombol-kecil eq-tombol-garis"
         title="Angka ringkas, capaian per golongan, dan capaian tiap pelapor">
        <Ikon nama="file-down" />CSV ringkas
      </a>
      <a v-if="statistik" :href="statistik" class="eq-tombol eq-tombol-kecil eq-tombol-lembut"
         title="Ringkasan, distribusi, per kategori/departemen/lokasi/perusahaan/hirarki, tren, pelapor, temuan berulang, KPI, dan daftar laporan">
        <Ikon nama="file-spreadsheet" />Statistik lengkap (.xlsx)
      </a>
      <span class="text-[11px] text-stone-400">14 lembar — distribusi, tren, pelapor, temuan berulang, dan KPI.</span>
     </div>
    </div>

    <!-- ══════ enam kartu ══════ -->
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
      <div v-for="k in kartu" :key="k.kunci" class="anl-kartu"
           :style="{ background: nada(k.nada).latar, borderColor: nada(k.nada).garis }">
        <span class="anl-ikon" :style="{ color: nada(k.nada).huruf, borderColor: nada(k.nada).garis }">
          <Ikon :nama="IKON_KARTU[k.kunci] ?? 'activity'" :ukuran="16" />
        </span>
        <span class="anl-label">{{ k.label }}</span>
        <p class="anl-angka num" :style="{ color: nada(k.nada).huruf }">
          {{ k.nilai }}<span v-if="k.satuan" class="anl-satuan">{{ k.satuan }}</span>
        </p>
        <p class="anl-ket">{{ k.ket }}</p>
      </div>
    </div>

    <!-- ══════ sorotan ══════ -->
    <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[13px] font-bold text-cam-ink mb-3">Yang Perlu Diperhatikan</h3>
      <ul class="space-y-2">
        <li v-for="(s, i) in sorotan" :key="i" class="anl-sorot"
            :style="{ background: nada(s.nada).latar, borderColor: nada(s.nada).garis }">
          <span class="anl-titik" :style="{ background: nada(s.nada).huruf }"></span>
          <span class="text-[12.5px] leading-relaxed" :style="{ color: nada(s.nada).huruf }">
            {{ s.teks }}
          </span>
        </li>
      </ul>
    </div>

    <!-- ══════ donat sebaran ══════ -->
    <div class="grid gap-4 lg:grid-cols-2">
      <div v-for="d in donat" :key="d.judul"
           class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
        <h3 class="text-[13px] font-bold text-cam-ink mb-3">{{ d.judul }}</h3>
        <DonatKategori :potong="d.potong" satuan="laporan" />
      </div>
    </div>

    <!-- ══════ tren bertumpuk ══════ -->
    <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[14px] font-bold text-cam-ink">Tren Laporan 12 Bulan</h3>
      <p class="text-[11.5px] text-stone-400 mb-3">
        Bertumpuk menurut tingkat risiko. Selalu dua belas bulan ke belakang — tidak mengikuti saringan periode<template v-if="adaSaringPerusahaan">,
        tetapi mengikuti saringan perusahaan</template>. Sentuh kolom untuk rinciannya.
      </p>

      <GrafikKolom :label="tren.map((t) => t.label)" :label-panjang="tren.map((t) => t.panjang ?? t.label)"
                   :deret="deretTren" :berjalan="tren.length - 1" satuan="laporan" :tinggi="250"
                   judul="Tren laporan dua belas bulan menurut tingkat risiko" />
    </div>

    <!-- ══════ tren jenis temuan + temuan berulang ══════ -->
    <div class="grid gap-4 lg:grid-cols-2">
      <!-- flex-col + GrafikKolom isi: grafiknya mengisi setinggi kartu
           Temuan Berulang di sebelahnya, bukan berhenti di tengah. -->
      <div v-if="trenJenis?.length" class="bg-white rounded-2xl shadow-card border border-stone-100 p-5 flex flex-col">
        <h3 class="text-[14px] font-bold text-cam-ink">Tren Jenis Temuan 6 Bulan</h3>
        <p class="text-[11.5px] text-stone-400 mb-3">
          Yang bertambah tindakan tidak aman (pembinaan) atau kondisi tidak aman (perbaikan fisik)?
        </p>
        <p v-if="!legendaJenis.length" class="text-[11.5px] text-stone-300">Belum ada laporan enam bulan terakhir.</p>
        <GrafikKolom v-else :label="trenJenis.map((b) => b.label)" :deret="deretJenis"
                     :berjalan="trenJenis.length - 1" satuan="laporan" :tinggi="270" isi
                     judul="Tren jenis temuan enam bulan" />
      </div>

      <div v-if="berulang" class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
        <div class="flex flex-wrap items-start justify-between gap-2">
          <div>
            <h3 class="text-[14px] font-bold text-cam-ink">Temuan Berulang</h3>
            <p class="text-[11.5px] text-stone-400">Lokasi dan kategori yang sama muncul ≥ 2 kali · 12 bulan</p>
          </div>
          <a :href="berulang.tautan" class="eq-tombol eq-tombol-kecil eq-tombol-lembut">
            Analisa lengkap<Ikon nama="arrow-right" />
          </a>
        </div>

        <div class="grid grid-cols-3 gap-2 mt-3">
          <div class="rounded-xl bg-stone-50 px-3 py-2">
            <p class="text-[9.5px] font-extrabold uppercase tracking-wide text-stone-400">Rate berulang</p>
            <p class="num text-[19px] font-extrabold" :class="berulang.rate >= 30 ? 'text-red-600' : 'text-cam-ink'">
              {{ berulang.rate }}%
            </p>
            <p class="text-[10.5px] text-stone-400">{{ berulang.terlibat }}/{{ berulang.total }} laporan</p>
          </div>
          <div class="rounded-xl bg-stone-50 px-3 py-2">
            <p class="text-[9.5px] font-extrabold uppercase tracking-wide text-stone-400">Pola</p>
            <p class="num text-[19px] font-extrabold text-cam-ink">{{ berulang.pola }}</p>
            <p class="text-[10.5px] text-stone-400">{{ berulang.kambuh }}× kambuh sesudah ditutup</p>
          </div>
          <div class="rounded-xl bg-stone-50 px-3 py-2">
            <p class="text-[9.5px] font-extrabold uppercase tracking-wide text-stone-400">Bulan ini</p>
            <p class="num text-[19px] font-extrabold"
               :class="berulang.arah > 0 ? 'text-red-600' : berulang.arah < 0 ? 'text-emerald-600' : 'text-cam-ink'">
              {{ berulang.kini }}
              <span class="text-[12px]">{{ berulang.arah > 0 ? '▲' : berulang.arah < 0 ? '▼' : '＝' }}</span>
            </p>
            <p class="text-[10.5px] text-stone-400">bulan lalu {{ berulang.lalu }}</p>
          </div>
        </div>

        <ul v-if="berulang.teratas.length" class="mt-3 divide-y divide-stone-100">
          <li v-for="(g, i) in berulang.teratas" :key="i" class="flex items-center gap-2 py-1.5 text-[12px]">
            <span class="num w-5 text-stone-300 font-bold">{{ i + 1 }}</span>
            <span class="min-w-0 flex-1">
              <b class="text-cam-ink">{{ g.lokasi }}</b>
              <span class="text-stone-400"> · {{ g.perihal }}</span>
              <span v-if="g.perusahaan" class="block text-[10.5px] text-stone-400 truncate">{{ g.perusahaan }}</span>
            </span>
            <span class="num font-bold text-cam-ink">{{ g.jumlah }}×</span>
            <span class="num text-[10.5px] text-stone-400 w-14 text-right">{{ g.bulan }} bln</span>
            <span v-if="g.kambuh" class="text-[10px] font-bold rounded-full bg-red-50 text-red-700 px-1.5">
              kambuh {{ g.kambuh }}
            </span>
          </li>
        </ul>

        <p class="mt-3 rounded-xl border px-3 py-2 text-[12px] leading-relaxed"
           :style="{ background: nada(berulang.pola ? 'perhatian' : 'baik').latar,
                     borderColor: nada(berulang.pola ? 'perhatian' : 'baik').garis,
                     color: nada(berulang.pola ? 'perhatian' : 'baik').huruf }">
          <b>Rekomendasi:</b> {{ berulang.rekomendasi }}
          <template v-if="berulang.dominan"> · Dominan: {{ berulang.dominan.jenis }} ({{ berulang.dominan.pct }}%).</template>
        </p>
      </div>
    </div>

    <!-- ══════ capaian per golongan ══════ -->
    <div class="bg-white rounded-2xl shadow-card border border-stone-100 overflow-hidden">
      <div class="px-5 py-4 border-b border-stone-100">
        <h3 class="text-[14px] font-bold text-cam-ink">Capaian KPI per Golongan Jabatan</h3>
        <p class="text-[11.5px] text-stone-400 mt-0.5">
          Target: General Manager &amp; Manager 1 · Superintendent 3 · lainnya 4 laporan per bulan.
          Yang paling tertinggal berada di baris teratas.
        </p>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-[12.5px]">
          <thead>
            <tr class="bg-stone-50 border-b border-stone-100">
              <th v-for="h in kepalaGolongan" :key="h"
                  class="font-bold text-stone-500 uppercase tracking-wide text-[10px] px-4 py-2.5"
                  :class="kananGolongan.includes(h) ? 'text-right' : 'text-left'">{{ h }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="g in golongan" :key="g.nama" class="border-b border-stone-50 last:border-0">
              <td class="px-4 py-3 font-bold text-cam-ink">{{ g.nama }}</td>
              <td class="px-4 py-3 num text-right text-stone-500">{{ g.orang }}</td>
              <td class="px-4 py-3 num text-right text-stone-500">{{ g.target }}</td>
              <td class="px-4 py-3 num text-right font-semibold text-cam-ink">{{ g.aktual }}</td>
              <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                  <div class="anl-jalur flex-1 min-w-[80px]">
                    <div class="anl-isi" :class="`anl-isi-${pitaCapaian(g.pct)}`"
                         :style="{ width: Math.max(2, Math.min(100, g.pct)) + '%' }"></div>
                  </div>
                  <span class="anl-pct num" :class="`anl-pct-${pitaCapaian(g.pct)}`">{{ g.pct }}%</span>
                </div>
              </td>
              <td class="px-4 py-3 num text-right text-stone-500">{{ g.tercapai }}/{{ g.orang }}</td>
            </tr>
            <tr v-if="!golongan.length">
              <td colspan="6" class="px-4 py-10 text-center text-stone-400">Belum ada data.</td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Pengingat KPI untuk grup WhatsApp — teksnya disusun server dari
           angka yang sama dengan tabel di atas. -->
      <div v-if="pengingat" class="px-5 py-3.5 border-t border-stone-100 bg-stone-50/60">
        <div class="eq-tombol-deret">
          <span class="inline-flex items-center gap-1.5 text-[12px] font-bold text-cam-ink mr-1">
            <Ikon nama="bell-ring" :ukuran="15" class="text-amber-500" />Reminder KPI
          </span>
          <button type="button" class="eq-tombol eq-tombol-kecil eq-tombol-garis" @click="salinPengingat">
            <Ikon :nama="tersalin === 'ya' ? 'check' : 'copy'" />
            {{ tersalin === 'ya' ? 'Tersalin' : tersalin === 'gagal' ? 'Gagal menyalin' : 'Salin teks' }}
          </button>
          <a :href="pengingat.tautan" target="_blank" rel="noopener" class="eq-tombol eq-tombol-kecil eq-tombol-wa">
            <Ikon nama="message-circle" />Kirim ke grup WA
          </a>
          <button type="button" class="eq-tombol eq-tombol-kecil eq-tombol-hantu sm:ml-auto"
                  :aria-expanded="lihatPengingat" @click="lihatPengingat = !lihatPengingat">
            <Ikon :nama="lihatPengingat ? 'eye-off' : 'eye'" />{{ lihatPengingat ? 'Sembunyikan teks' : 'Lihat teks' }}
          </button>
        </div>
        <pre v-if="lihatPengingat"
             class="mt-2.5 max-h-80 overflow-auto whitespace-pre-wrap rounded-xl bg-white border border-stone-100
                    p-3 text-[11.5px] leading-relaxed text-stone-700 font-sans">{{ pengingat.teks }}</pre>
      </div>
    </div>

    <!-- ══════ sebaran ══════ -->
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
      <div v-for="s in sebaran" :key="s.judul"
           class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
        <h3 class="text-[13px] font-bold text-cam-ink mb-3">{{ s.judul }}</h3>
        <ol class="space-y-2.5">
          <li v-for="(b, i) in s.baris" :key="i" class="anl-sebar">
            <span class="anl-urut num" :class="{ 'anl-urut-atas': i < 3 }">{{ i + 1 }}</span>
            <div class="min-w-0 flex-1">
              <div class="flex items-center justify-between gap-2 text-[12px] mb-1.5">
                <span class="text-stone-600 truncate">{{ b.label }}</span>
                <span class="num font-bold text-cam-ink shrink-0">{{ b.nilai }}</span>
              </div>
              <div class="anl-jalur">
                <div class="anl-isi anl-isi-aksen" :style="{ width: Math.max(2, (b.nilai / s.maks) * 100) + '%' }"></div>
              </div>
            </div>
          </li>
          <li v-if="!s.baris.length" class="text-[12px] text-stone-300">Belum ada data.</li>
        </ol>
      </div>
    </div>

    <!-- ══════ pelapor ══════ -->
    <div class="bg-white rounded-2xl shadow-card border border-stone-100 overflow-hidden">
      <div class="px-5 py-4 border-b border-stone-100 flex flex-wrap items-center justify-between gap-2">
        <div>
          <h3 class="text-[14px] font-bold text-cam-ink">
            {{ semuaPelapor ? 'Capaian per Pelapor' : 'Sepuluh Pelapor Teratas' }}
          </h3>
          <p class="text-[11.5px] text-stone-400 mt-0.5">
            Diurutkan menurut jumlah laporan, bukan capaiannya — target tiap golongan berbeda.
          </p>
        </div>

        <button v-if="pelapor.length > teratas.length" type="button"
                class="eq-tombol eq-tombol-kecil eq-tombol-garis" :aria-expanded="semuaPelapor"
                @click="semuaPelapor = !semuaPelapor">
          <Ikon :nama="semuaPelapor ? 'chevron-up' : 'chevron-down'" />
          {{ semuaPelapor ? 'Ringkas ke sepuluh teratas' : `Tampilkan seluruh ${pelapor.length} pelapor` }}
        </button>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-[12.5px]">
          <thead>
            <tr class="bg-stone-50 border-b border-stone-100">
              <th class="anl-th text-left">Nama</th>
              <th v-if="banyakPerusahaan" class="anl-th text-left">Perusahaan</th>
              <th class="anl-th text-left">Jabatan</th>
              <th class="anl-th text-left">Golongan</th>
              <th class="anl-th text-right">Target</th>
              <th class="anl-th text-right">Aktual</th>
              <th class="anl-th text-right">Capaian</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(o, i) in tampil" :key="i" class="border-b border-stone-50 last:border-0">
              <td class="px-4 py-2.5 font-semibold text-cam-ink">{{ o.nama }}</td>
              <td v-if="banyakPerusahaan" class="px-4 py-2.5 text-stone-500">
                {{ o.perusahaan ?? '—' }}
              </td>
              <td class="px-4 py-2.5 text-stone-500">{{ o.jabatan ?? '—' }}</td>
              <td class="px-4 py-2.5">
                <span class="text-[10px] font-bold bg-stone-100 text-stone-500 px-2 py-0.5 rounded-full">
                  {{ o.gol }}
                </span>
              </td>
              <td class="px-4 py-2.5 num text-right text-stone-500">{{ o.target }}</td>
              <td class="px-4 py-2.5 num text-right font-bold text-cam-ink">{{ o.aktual }}</td>
              <td class="px-4 py-2.5 num text-right font-bold"
                  :class="o.pct >= 100 ? 'text-cam-lime-deep' : 'text-amber-600'">{{ o.pct }}%</td>
            </tr>
            <tr v-if="!tampil.length">
              <td :colspan="banyakPerusahaan ? 7 : 6"
                  class="px-4 py-10 text-center text-stone-400">Belum ada data.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>

<style scoped>
/* Berawalan anl- supaya tidak menabrak kelas global .eq-*. Kelas
   scoped yang senama dengan kelas global diam-diam mewarisi setiap
   sifat yang tidak ditulis ulang di sini — dan kegagalannya tidak
   memulangkan galat apa pun, hanya tata letak yang bergeser. */
.anl-kartu {
  position: relative; border: 1px solid; border-radius: 16px; padding: .95rem 1rem .9rem;
  background-image: linear-gradient(160deg, rgba(255, 255, 255, .75), rgba(255, 255, 255, 0) 60%);
  transition: transform .2s cubic-bezier(.2, .7, .3, 1), box-shadow .2s;
}
.anl-kartu:hover { transform: translateY(-2px); box-shadow: 0 14px 28px -20px rgba(16, 24, 40, .45); }
.anl-ikon {
  position: absolute; top: .8rem; right: .8rem; width: 32px; height: 32px; border-radius: 10px;
  display: grid; place-items: center; background: rgba(255, 255, 255, .8); border: 1px solid;
}
.anl-label {
  display: block; font-size: 9.5px; font-weight: 800; letter-spacing: .04em;
  text-transform: uppercase; color: #78716C;
  /* Tidak menabrak ikon di pojok kanan atas: label panjang turun baris. */
  padding-right: 38px; min-height: 26px; line-height: 1.35;
}
.anl-angka {
  font-size: 25px; font-weight: 800; line-height: 1.15; margin-top: .3rem;
}
.anl-satuan {
  font-size: 11.5px; font-weight: 700; margin-left: .28rem; opacity: .72;
}
.anl-ket {
  font-size: 11px; color: #78716C; margin-top: .2rem; line-height: 1.45;
}

.anl-sorot {
  display: flex; align-items: flex-start; gap: .6rem;
  border: 1px solid; border-radius: 12px; padding: .6rem .8rem;
}
.anl-titik {
  width: 7px; height: 7px; border-radius: 999px; margin-top: .42rem; flex: none;
}

.anl-th {
  font-weight: 700; color: #78716C; text-transform: uppercase;
  letter-spacing: .04em; font-size: 10px; padding: .625rem 1rem;
}

/* ── bilah: jalur 8 px, isi bergradien dengan kilau tipis ── */
.anl-jalur { height: 8px; border-radius: 999px; background: #F1F1EE; overflow: hidden; }
.anl-isi {
  height: 100%; border-radius: inherit; position: relative;
  transition: width .8s cubic-bezier(.2, .8, .25, 1);
}
.anl-isi::after {
  content: ''; position: absolute; inset: 0 0 50% 0; border-radius: inherit;
  background: linear-gradient(180deg, rgba(255, 255, 255, .35), rgba(255, 255, 255, 0));
}
.anl-isi-aksen     { background: linear-gradient(90deg, var(--eq-aksen-gelap, #0F6656), var(--eq-aksen-terang, #3A9A86)); }
.anl-isi-baik      { background: linear-gradient(90deg, #16A34A, #4ADE80); }
.anl-isi-perhatian { background: linear-gradient(90deg, #D97706, #FBBF24); }
.anl-isi-bahaya    { background: linear-gradient(90deg, #DC2626, #F87171); }
.anl-pct { min-width: 3rem; text-align: right; font-weight: 800; }
.anl-pct-baik { color: #15803D; }
.anl-pct-perhatian { color: #B45309; }
.anl-pct-bahaya { color: #B91C1C; }

.anl-sebar { display: flex; align-items: flex-start; gap: .6rem; }
.anl-urut {
  flex: none; width: 22px; height: 22px; margin-top: 1px; border-radius: 7px;
  display: grid; place-items: center; font-size: 10.5px; font-weight: 800;
  background: #F3F3F0; color: #8A949A;
}
.anl-urut-atas { background: color-mix(in srgb, var(--eq-aksen, #13806B) 12%, #fff); color: var(--eq-aksen-gelap, #0F6656); }

[data-tema='gelap'] .anl-ikon { background: rgba(255, 255, 255, .06); }
[data-tema='gelap'] .anl-kartu { background-image: none; }
[data-tema='gelap'] .anl-jalur { background: #1E2C32; }
[data-tema='gelap'] .anl-urut { background: #1E2C32; color: #8FA3AA; }
[data-tema='gelap'] .anl-urut-atas { background: color-mix(in srgb, var(--eq-aksen, #13806B) 25%, #141F23); color: #BFE9DC; }
[data-tema='gelap'] .anl-pct-baik { color: #4ADE80; }
[data-tema='gelap'] .anl-pct-perhatian { color: #FBBF24; }
[data-tema='gelap'] .anl-pct-bahaya { color: #F87171; }
</style>
