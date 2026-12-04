<script setup lang="ts">
/*
  Dashboard eksekutif OHSEC Statistik.

  Yang dibaca KTT lebih dulu: berapa hari sejak kecelakaan tambang
  terakhir, FR dan SR kumulatif terhadap target, dan jam kerja yang
  menjadi pembaginya. Lalu tren bulanan, piramida kejadian, enam
  indikator kesehatan Kepdirjen 185/2019, Pareto penyebab dari
  investigasi, CAPA, tenggat SLA, dan rapor IUJP terendah.

  Semua angka dihitung di server (App\Support\Statistik\Mesin) — halaman
  ini hanya menggambarnya, supaya rumus FR/SR hidup di satu tempat.
*/
import { computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Panggung from '../../Components/Energi/Panggung.vue';
import Kartu from '../../Components/Energi/Kartu.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import KartuGrafik from '../../Grafik/KartuGrafik.vue';
import Kolom from '../../Grafik/Kolom.vue';
import Garis from '../../Grafik/Garis.vue';
import Batang from '../../Grafik/Batang.vue';
import Meter from '../../Grafik/Meter.vue';
import { n, tgl } from '../../energi';
import './statistik.css';

const props = propHalaman();
const d = computed(() => props.dasbor ?? {});
const kini = computed(() => d.value.kini ?? {});
const ytd = computed(() => d.value.ytd ?? {});
const aman = computed(() => d.value.aman ?? {});
const target = computed(() => d.value.target ?? null);
const seri = computed(() => d.value.seri ?? { label: [] });
const kes = computed(() => kini.value.kesehatan ?? {});
const kesYtd = computed(() => ytd.value.kesehatan ?? {});
const capa = computed(() => d.value.capa ?? {});
const sla = computed(() => d.value.sla ?? { butir: [] });

const namaBulan = (ym: string) => new Date(`${ym}-01T00:00:00`).toLocaleDateString('id-ID', { month: 'long', year: 'numeric' });
function gantiBulan(e: Event) {
  const v = (e.target as HTMLInputElement).value;
  if (!/^\d{4}-\d{2}$/.test(v)) return;
  const q = Object.fromEntries(new URLSearchParams(window.location.search));
  router.get(window.location.pathname, { ...q, bulan: v }, { preserveScroll: true });
}

function arah(nilai: number | null | undefined, batas: number | null | undefined) {
  if (batas === null || batas === undefined || nilai === null || nilai === undefined) return null;
  return nilai <= batas ? { teks: `≤ target ${n(batas, 2)}`, baik: true } : { teks: `> target ${n(batas, 2)}`, baik: false };
}

const stat = computed(() => [
  {
    label: 'Hari tanpa kecelakaan tambang', ikon: 'shield-check',
    nilai: aman.value.hari === null || aman.value.hari === undefined ? 'Nihil' : n(aman.value.hari, 0),
    satuan: aman.value.hari === null || aman.value.hari === undefined ? 'tahun ini' : 'hari',
    catatan: `${n(aman.value.jam, 0)} jam kerja aman sejak ${tgl(aman.value.sejak)}`,
  },
  { label: 'FR kumulatif', ikon: 'activity', nilai: n(ytd.value.fr, 2), satuan: 'per 1 jt jam',
    catatan: `Bulan ini ${n(kini.value.fr, 2)} · ${n(ytd.value.jumlah_kasus, 0)} kasus tahun ini`, arah: arah(ytd.value.fr, target.value?.fr) },
  { label: 'SR kumulatif', ikon: 'trending-down', nilai: n(ytd.value.sr, 2), satuan: 'per 1 jt jam',
    catatan: `${n(ytd.value.hari_aktual, 0)} hari hilang + ${n(ytd.value.beban, 0)} pembebanan`, arah: arah(ytd.value.sr, target.value?.sr) },
  { label: 'Jam kerja tahun berjalan', ikon: 'clock', nilai: n(ytd.value.jam, 0), satuan: 'jam',
    catatan: `${n(kini.value.pekerja, 0)} tenaga kerja rata-rata · ${n(kini.value.hari_lapor, 0)} hari terlapor bulan ini` },
]);
const lencana = computed(() => [
  `${namaBulan(props.bulan)}`,
  ...(d.value.gabungan ? ['Konsolidasi IUP + mitra'] : []),
  `Ringan ${ytd.value.kasus?.ringan ?? 0} · Berat ${ytd.value.kasus?.berat ?? 0} · Mati ${ytd.value.kasus?.mati ?? 0}`,
  ...(d.value.menunggu ? [`${d.value.menunggu} laporan jam kerja menunggu persetujuan`] : []),
  ...(sla.value.merah ? [`${sla.value.merah} tenggat SLA merah`] : []),
]);

const KEADAAN_PIRAMIDA: Record<string, 'gawat' | 'serius' | 'ingat' | 'netral'> = { mati: 'gawat', berat: 'serius', ringan: 'ingat' };
const piramida = computed(() => (d.value.piramida ?? []).map((p: any) => ({ label: p.label, nilai: p.nilai, keadaan: KEADAAN_PIRAMIDA[p.kunci] ?? 'netral' })));
const pareto = computed(() => (d.value.pareto ?? []).map((p: any) => ({ label: `${p.kode ? p.kode + ' · ' : ''}${p.label}`, nilai: p.insiden, url: '/statistik/akar-masalah' })));
const area = computed(() => (d.value.area ?? []).map((a: any) => ({ label: a.label, nilai: a.nilai })));

const indikator = computed(() => [
  { kunci: 'rasio_kelayakan', label: 'Rasio kelayakan kerja', satuan: '%', ket: 'Pekerja layak (MCU) ÷ tenaga kerja × 100' },
  { kunci: 'cmr', label: 'CMR', satuan: '%', ket: 'Pekerja sakit ÷ tenaga kerja × 100' },
  { kunci: 'mfr', label: 'MFR', satuan: '', ket: 'Pekerja sakit ÷ jam kerja × 1 jt' },
  { kunci: 'ssr', label: 'SSR', satuan: '', ket: 'Hari sakit ÷ spell × 1 jt' },
  { kunci: 'asr', label: 'ASR', satuan: '', ket: 'Hari sakit ÷ jam kerja × 1 jt' },
  { kunci: 'fr_pak', label: 'FR PAK', satuan: '', ket: 'Kasus PAK ÷ tenaga kerja × 1 jt' },
]);

const NADA: Record<string, string> = { merah: 'st-merah', emas: 'st-emas', biru: 'st-biru', hijau: 'st-hijau' };
const WARNA_RAPOR: Record<string, string> = { hijau: 'st-hijau', kuning: 'st-emas', merah: 'st-merah' };
const sisa = (j: number | null) => (j === null ? '' : j < 0 ? `lewat ${n(-j, 0)} jam` : j < 48 ? `${n(j, 0)} jam lagi` : `${n(j / 24, 0)} hari lagi`);

const akses = [
  { slug: 'manpower', label: 'Jam Kerja Harian', ket: 'Input, verifikasi, persetujuan', ikon: 'clock' },
  { slug: 'kecelakaan', label: 'Kecelakaan & Hari Hilang', ket: 'Buku besar carry-over', ikon: 'siren' },
  { slug: 'akar-masalah', label: 'Akar Masalah & CAPA', ket: 'Pareto SCAT/ICAM', ikon: 'git-compare-arrows' },
  { slug: 'kesehatan', label: 'Kesehatan Kerja', ket: 'Sakit, spell, PAK, KAPTK', ikon: 'activity' },
  { slug: 'kepatuhan', label: 'Command Center SLA', ket: 'Tenggat regulasi berjalan', ikon: 'bell-ring' },
  { slug: 'periode', label: 'Periode & MINERS', ket: 'Kunci, pengesahan, bundel formulir', ikon: 'lock' },
];
</script>

<template>
  <Head title="OHSEC Statistik — Dashboard" />
  <div class="space-y-5">
    <section class="flex flex-wrap items-end justify-end gap-3">
      <label class="st-label">Bulan
        <input type="month" class="st-isian kecil" :value="props.bulan" @change="gantiBulan">
      </label>
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" />
    </section>

    <Panggung tema="statistik" judul="Keselamatan & Kesehatan Pertambangan" :sub="`OHSEC Statistik · ${props.namaPerusahaan}`" :stat="stat" :lencana="lencana" />

    <section class="grid gap-4 xl:grid-cols-2">
      <KartuGrafik judul="Frequency Rate" :catatan="`Kasus kecelakaan tambang per satu juta jam kerja — batang per bulan, garis kumulatif ${props.bulan.slice(0, 4)}`" :angka="`FR ${n(ytd.fr, 2)}`">
        <Kolom :label="seri.label" :deret="[{ nama: 'FR bulan', nilai: seri.fr ?? [], warna: '#0F8A9D' }]" :garis="{ nama: 'FR kumulatif', nilai: seri.fr_kum ?? [], warna: '#D92D20' }" :tinggi="210" />
      </KartuGrafik>
      <KartuGrafik judul="Severity Rate" catatan="Hari hilang aktual (termasuk carry-over) ditambah pembebanan cacat/mati per satu juta jam kerja" :angka="`SR ${n(ytd.sr, 2)}`">
        <Kolom :label="seri.label" :deret="[{ nama: 'SR bulan', nilai: seri.sr ?? [], warna: '#138A5A' }]" :garis="{ nama: 'SR kumulatif', nilai: seri.sr_kum ?? [], warna: '#D92D20' }" :tinggi="210" />
      </KartuGrafik>
    </section>

    <section class="grid gap-4 xl:grid-cols-3">
      <KartuGrafik judul="Piramida kejadian" :catatan="`${n(ytd.insiden, 0)} insiden tahun ini — dari kematian sampai nyaris celaka`">
        <Batang v-if="piramida.some((p: any) => p.nilai > 0)" :baris="piramida" satuan="kejadian" apa-adanya />
        <p v-else class="st-kosong">Belum ada insiden tercatat tahun ini.</p>
      </KartuGrafik>
      <KartuGrafik judul="Terhadap target tahunan" :catatan="target ? 'Target KP perusahaan tahun berjalan (Data Master → Target)' : 'Belum ada target tahun ini'">
        <template v-if="target">
          <div class="space-y-4 pt-1">
            <div><p class="text-[11.5px] font-bold text-stone-500 mb-1">FR kumulatif</p><Meter :nilai="ytd.fr ?? 0" :target="target.fr" :maks="Math.max((target.fr ?? 0) * 2, (ytd.fr ?? 0) * 1.2, 1)" satuan="" kecil-lebih-baik sebutan="batas" /></div>
            <div><p class="text-[11.5px] font-bold text-stone-500 mb-1">SR kumulatif</p><Meter :nilai="ytd.sr ?? 0" :target="target.sr" :maks="Math.max((target.sr ?? 0) * 2, (ytd.sr ?? 0) * 1.2, 1)" satuan="" kecil-lebih-baik sebutan="batas" /></div>
            <div v-if="target.jam"><p class="text-[11.5px] font-bold text-stone-500 mb-1">Jam kerja</p><Meter :nilai="ytd.jam ?? 0" :target="target.jam" :maks="Math.max(target.jam, ytd.jam ?? 0)" satuan=" jam" /></div>
          </div>
        </template>
        <p v-else class="st-kosong"><Link href="/statistik/target" class="st-tautan">Isi target FR, SR, dan jam kerja</Link></p>
      </KartuGrafik>
      <KartuGrafik judul="Area kejadian" catatan="Insiden tahun berjalan per area tambang">
        <Batang v-if="area.length" :baris="area" satuan="insiden" apa-adanya />
        <p v-else class="st-kosong">Belum ada insiden.</p>
      </KartuGrafik>
    </section>

    <Kartu judul="Kesehatan kerja" :ket="`Enam indikator Kepdirjen 185/2019 — ${namaBulan(props.bulan)} dan kumulatif tahun berjalan`" ikon="activity" warna="toska">
      <div class="st-angka">
        <div v-for="i in indikator" :key="i.kunci" :title="i.ket">
          <span>{{ i.label }}</span>
          <b class="num">{{ n(kes[i.kunci], 2) }}{{ i.satuan }}</b>
          <small>Kumulatif {{ n(kesYtd[i.kunci], 2) }}{{ i.satuan }} · {{ i.ket }}</small>
        </div>
      </div>
      <div class="mt-4">
        <Garis :label="seri.label" :deret="[{ nama: 'ASR', nilai: seri.asr ?? [], warna: '#0F8A9D' }, { nama: 'MFR', nilai: seri.mfr ?? [], warna: '#D97706' }]" :tinggi="170" />
      </div>
      <p class="text-[11px] text-stone-500 mt-2">
        {{ n(kes.tenaga, 0) }} tenaga kerja · {{ n(kes.sakit, 0) }} pekerja sakit · {{ n(kes.spell, 0) }} spell · {{ n(kes.pak, 0) }} PAK · {{ n(kes.kaptk, 0) }} KAPTK bulan ini.
        <Link href="/statistik/kesehatan" class="st-tautan">Buka kesehatan kerja</Link>
      </p>
    </Kartu>

    <section class="grid gap-4 xl:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
      <KartuGrafik judul="Pareto penyebab" catatan="Penyebab SCAT dan faktor ICAM dari investigasi tahun berjalan — jumlah insiden per penyebab">
        <Batang v-if="pareto.length" :baris="pareto" satuan="insiden" apa-adanya />
        <p v-else class="st-kosong">Belum ada analisis SCAT/ICAM pada investigasi tahun ini.</p>
      </KartuGrafik>
      <Kartu judul="CAPA dari investigasi" :ket="`${n(capa.total, 0)} tindakan · ${n(capa.terbuka, 0)} terbuka`" ikon="list-checks" warna="ungu">
        <div class="st-angka">
          <div><span>Terlambat</span><b class="num">{{ n(capa.terlambat, 0) }}</b><small>Terbuka melewati tenggat</small></div>
          <div><span>Kritis &gt; 7 hari</span><b class="num" :class="{ 'text-red-600': capa.kritis > 0 }">{{ n(capa.kritis, 0) }}</b><small>Membuat rapor IUJP merah</small></div>
        </div>
        <div class="mt-4">
          <p class="text-[11.5px] font-bold text-stone-500 mb-1">Selesai tepat waktu</p>
          <Meter :nilai="capa.tepat" :target="90" sebutan="sasaran" />
        </div>
        <p class="mt-3 text-[11.5px]"><Link href="/statistik/akar-masalah" class="st-tautan">Lihat seluruh CAPA</Link></p>
      </Kartu>
    </section>

    <section class="grid gap-4 xl:grid-cols-2 items-start">
      <Kartu judul="Tenggat SLA" :ket="`${sla.merah} merah · ${sla.emas} kuning · ${sla.biru} berjalan`" ikon="bell-ring" warna="amber" rapat>
        <ul class="text-[12.5px]">
          <li v-for="(b, i) in sla.butir" :key="i" class="px-5 py-2.5 flex items-start gap-3 border-t border-stone-100">
            <span class="st-titik" :class="NADA[b.nada]" />
            <div class="min-w-0 grow">
              <Link v-if="b.tautan" :href="b.tautan" class="font-bold text-cam-ink hover:underline">{{ b.judul }}</Link>
              <p v-else class="font-bold text-cam-ink">{{ b.judul }}</p>
              <p class="text-[11.5px] text-stone-500">{{ b.pesan }}<template v-if="b.perusahaan"> · {{ b.perusahaan }}</template></p>
            </div>
            <span class="text-[11px] text-stone-500 whitespace-nowrap num">{{ sisa(b.sisa_jam) }}</span>
          </li>
          <li v-if="!sla.butir.length" class="st-kosong border-t border-stone-100">Tidak ada tenggat yang berjalan.</li>
        </ul>
        <p class="px-5 py-3 text-[11.5px] border-t border-stone-100"><Link href="/statistik/kepatuhan" class="st-tautan">Buka Command Center</Link></p>
      </Kartu>

      <Kartu judul="Rapor IUJP terendah" :ket="`Skor bulan ${namaBulan(props.bulan)} — hijau ≥ 90, kuning 75–89,9, merah < 75`" ikon="badge-check" warna="hijau" rapat>
        <table class="st-tabel">
          <thead><tr><th>Mitra</th><th class="text-right">Skor</th><th class="text-right">FR</th><th class="text-right">Jam</th></tr></thead>
          <tbody>
            <tr v-for="r in d.rapor ?? []" :key="r.nama">
              <td><p class="font-bold text-cam-ink">{{ r.nama }}</p><p class="text-[11px] text-stone-500">{{ r.jenis }}<template v-if="r.capa_kritis"> · {{ r.capa_kritis }} CAPA kritis terlambat</template></p></td>
              <td class="text-right"><span class="st-pita num" :class="WARNA_RAPOR[r.warna]">{{ n(r.skor, 1) }}</span></td>
              <td class="text-right num">{{ n(r.fr, 2) }}</td>
              <td class="text-right num">{{ n(r.jam, 0) }}</td>
            </tr>
            <tr v-if="!(d.rapor ?? []).length"><td colspan="4" class="st-kosong">Belum ada mitra di Data Master → Perusahaan &amp; IUJP.</td></tr>
          </tbody>
        </table>
        <p class="px-5 py-3 text-[11.5px]"><Link href="/statistik/rapor-iujp" class="st-tautan">Rapor lengkap</Link></p>
      </Kartu>
    </section>

    <Kartu judul="Per perusahaan, tahun berjalan" ket="IUP dan IUJP dengan jam kerja disetujui — FR dan SR masing-masing" ikon="building-2" warna="biru" rapat>
      <div class="overflow-x-auto">
        <table class="st-tabel">
          <thead><tr><th>Perusahaan</th><th class="text-right">Jam kerja</th><th class="text-right">Kasus</th><th class="text-right">Hari hilang</th><th class="text-right">FR</th><th class="text-right">SR</th></tr></thead>
          <tbody>
            <tr v-for="p in d.perusahaan ?? []" :key="p.nama">
              <td class="font-bold text-cam-ink">{{ p.nama }}</td>
              <td class="text-right num">{{ n(p.jam, 0) }}</td>
              <td class="text-right num">{{ n(p.kasus, 0) }}</td>
              <td class="text-right num">{{ n(p.hari, 0) }}</td>
              <td class="text-right num">{{ n(p.fr, 2) }}</td>
              <td class="text-right num">{{ n(p.sr, 2) }}</td>
            </tr>
            <tr v-if="!(d.perusahaan ?? []).length"><td colspan="6" class="st-kosong">Belum ada jam kerja yang disetujui tahun ini. <Link href="/statistik/manpower" class="st-tautan">Input jam kerja</Link></td></tr>
          </tbody>
        </table>
      </div>
    </Kartu>

    <section>
      <h2 class="text-[15px] font-black text-cam-ink mb-2">Akses cepat</h2>
      <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <Link v-for="a in akses" :key="a.slug" :href="`/statistik/${a.slug}`" class="st-akses">
          <span class="st-akses-ikon"><Ikon :nama="a.ikon" :ukuran="18" /></span>
          <span><b class="block text-[13px] text-cam-ink">{{ a.label }}</b><span class="text-[11.5px] text-stone-500">{{ a.ket }}</span></span>
        </Link>
      </div>
    </section>
  </div>
</template>

<style scoped>
.st-akses { display: flex; align-items: center; gap: 12px; padding: 14px 16px; border-radius: 16px; background: #fff; border: 1px solid #E7E5E4; transition: border-color .15s, transform .15s; }
.st-akses:hover { border-color: #0F8A9D; transform: translateY(-1px); }
.st-akses-ikon { width: 38px; height: 38px; border-radius: 12px; display: grid; place-items: center; background: #E6F4F2; color: #0F5E6E; flex: none; }
:root[data-tema="gelap"] .st-akses { background: #1B2124; border-color: #2E373C; }
:root[data-tema="gelap"] .st-akses-ikon { background: #10282B; color: #8DE0D2; }
</style>
