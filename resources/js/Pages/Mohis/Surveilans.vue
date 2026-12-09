<script setup lang="ts">
/*
  Surveilans pajanan — dari hasil ukur lingkungan kerja ke program
  pemeriksaan kesehatan.

  Matriks SEG × agen memakai hasil ukur terakhir tiap pasangan. SEG
  yang hasil ukurnya ≥ 50 % NAB (action level) masuk program
  surveilansnya; cakupan dihitung dari uji yang benar-benar tercatat
  dalam interval MCU. Jumlah temuan klinis per SEG disamarkan sesuai
  ambang privasi: SEG kecil disembunyikan untuk siapa pun, sel temuan
  kecil disamarkan bagi peran non-klinis.
*/
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import NavGrup from '../../Components/Aplikasi/NavGrup.vue';
import KartuGrafik from '../../Grafik/KartuGrafik.vue';
import MatriksPajanan from '../../Components/Mohis/MatriksPajanan.vue';
import TrenPajanan from '../../Components/Mohis/TrenPajanan.vue';
import { AKSEN } from '../../Grafik/warna';
import { n, tgl } from '../../energi';
import { alamat, angkaNab, angkaUkur, bulanPendek, kelasRasio, LABEL_KELAS, persenNab as persen, PITA_KELAS, samar, samarPersen, WARNA_KELAS } from './bantu';
import './mohis.css';

type Seri = { t: string | null; r: number | null };
type Ukur = { rasio: number | null; nilai: number | null; satuan: string | null; nab: number | null; tanggal: string | null;
  lokasi: string | null; n: number; maks: number | null; kelas: string | null; seri: Seri[] };
type BarisMatriks = { kunci: string; seg: string; departemen: string[]; pekerja: number; agen: Record<string, Ukur>; terburuk: number | null };
type SegProgram = { kunci: string; seg: string; pemicu: string; rasio: number | null; pekerja: number; diuji: number; tersupresi: boolean;
  temuan: number | null; temuan_persen: number | null; cakupan: number | null };
type Program = { kunci: string; label: string; uji: string; kriteria: string; agen: string[] | null; seg: SegProgram[]; terdaftar: number; diuji: number;
  cakupan: number | null; temuan: number | null; temuan_persen: number | null; belum: { id: number; kode: string; nama: string; seg: string; departemen: string | null }[]; belum_n: number };

const props = propHalaman();
const u = (jalur: string) => alamat(jalur, props.perusahaan);
const matriks = computed<BarisMatriks[]>(() => props.matriks ?? []);
const program = computed<Program[]>(() => props.program ?? []);
const tren = computed<{ agen: string; titik: { bulan: string; maks: number; rata: number; n: number; baru: number }[] }[]>(() => props.tren ?? []);
const ringkas = computed<Record<string, number>>(() => props.ringkas ?? {});
const agen = computed<string[]>(() => props.agen ?? []);
const ambang = computed<number>(() => props.ambang ?? 5);
const hak = computed(() => props.hak ?? {});
const saring = computed(() => props.saring ?? { bulan: 24, departemen: null });

/* ── penyaring (server) ── */
function kueri(ubah: Record<string, string | null>) {
  const q: Record<string, string> = Object.fromEntries(new URLSearchParams(window.location.search));
  for (const [k, v] of Object.entries(ubah)) {
    if (v === null || v === '') delete q[k];
    else q[k] = v;
  }
  router.get(window.location.pathname, q, { preserveScroll: true });
}

/* ── sel matriks terpilih ── */
const pilihan = ref<{ seg: string; agen: string } | null>(null);
const selPilih = computed(() => {
  const p = pilihan.value;
  if (!p) return null;
  const r = matriks.value.find(x => x.seg === p.seg);
  const m = r?.agen[p.agen];

  return r && m ? { r, a: p.agen, m } : null;
});
function pilihSel(seg: string, a: string) {
  pilihan.value = pilihan.value?.seg === seg && pilihan.value?.agen === a ? null : { seg, agen: a };
}

/* ── tren: tabel pendamping ── */
const bulanTren = computed(() => [...new Set(tren.value.flatMap(t => t.titik.map(p => p.bulan)))].sort());
const nilaiTren = (a: string, b: string) => tren.value.find(t => t.agen === a)?.titik.find(p => p.bulan === b) ?? null;

/* ── program ── */
const IKON_PROGRAM: Record<string, string> = { pendengaran: 'ear', pernapasan: 'wind', kelelahan: 'hourglass' };
const WARNA_PROGRAM: Record<string, 'biru' | 'toska' | 'ungu'> = { pendengaran: 'biru', pernapasan: 'toska', kelelahan: 'ungu' };
const bukaBelum = ref<string | null>(null);
/** Busur cincin cakupan: keliling lingkaran r=26. */
const KELILING = 2 * Math.PI * 26;
const busur = (c: number | null) => (c === null ? KELILING : KELILING * (1 - Math.min(100, Math.max(0, c)) / 100));
</script>

<template>
  <Head title="MOHIS — Surveilans Pajanan" />
  <div class="mh-hal space-y-4">
    <NavGrup :aplikasi="props.aplikasi?.kunci ?? 'mohis'" :nav="props.nav" grup="Surveilans" aktif="_surveilans" :tambahan="props.halaman?.Surveilans ?? []" />

    <section class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <p class="mh-kepala-panel">MOHIS · Surveilans</p>
        <h1 class="text-[20px] font-black text-cam-ink leading-tight">Surveilans Pajanan</h1>
        <p class="text-[12px] text-stone-500">Hasil ukur lingkungan kerja per SEG, dan program pemeriksaan yang dipicunya.</p>
      </div>
      <div class="flex flex-wrap items-end gap-2">
        <label class="mh-label">Periode ukur
          <select class="mh-isian kecil" :value="saring.bulan" @change="kueri({ bulan: ($event.target as HTMLSelectElement).value })">
            <option v-for="b in [12, 24, 36]" :key="b" :value="b">{{ b }} bulan terakhir</option>
          </select>
        </label>
        <label class="mh-label">Departemen
          <select class="mh-isian kecil" :value="saring.departemen ?? ''" @change="kueri({ departemen: ($event.target as HTMLSelectElement).value || null })">
            <option value="">Semua departemen</option>
            <option v-for="d in props.departemenOpsi ?? []" :key="d" :value="d">{{ d }}</option>
          </select>
        </label>
        <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" kosong="Semua perusahaan" />
      </div>
    </section>

    <section class="mh-angka" aria-label="Ringkasan surveilans">
      <div><span>Titik ukur</span><b class="num">{{ n(ringkas.ukur ?? 0, 0) }}</b><small>{{ saring.bulan }} bulan terakhir</small></div>
      <div><span>SEG terukur</span><b class="num">{{ n(ringkas.seg ?? 0, 0) }}</b><small>Kelompok pajanan serupa</small></div>
      <div class="mh-u-merah"><span class="inline-flex items-center gap-1.5"><i class="sv-titik" :style="{ background: WARNA_KELAS.lampau }" />Melampaui NAB</span>
        <b class="num" :class="{ 'text-red-700': (ringkas.lampau ?? 0) > 0 }">{{ n(ringkas.lampau ?? 0, 0) }}</b><small>Pasangan SEG × agen</small></div>
      <div class="mh-u-amber"><span class="inline-flex items-center gap-1.5"><i class="sv-titik" :style="{ background: WARNA_KELAS.waspada }" />Action level</span>
        <b class="num">{{ n(ringkas.waspada ?? 0, 0) }}</b><small>50–100 % NAB</small></div>
      <div class="mh-u-ungu"><span>Terdaftar surveilans</span><b class="num">{{ n(ringkas.terdaftar ?? 0, 0) }}</b><small>dari {{ n(ringkas.pekerja ?? 0, 0) }} pekerja aktif</small></div>
    </section>

    <p v-if="ringkas.tanpa_seg" class="mh-catatan peringatan flex flex-wrap items-center justify-between gap-2">
      <span><b class="num">{{ n(ringkas.tanpa_seg, 0) }}</b> pekerja aktif belum punya SEG, jadi belum dapat dipetakan ke program berbasis pajanan.</span>
      <Link v-if="hak.tambah" :href="u('/mohis/pekerja')" class="eq-btn-mini">Lengkapi data pekerja</Link>
    </p>

    <template v-if="!matriks.length">
      <Kartu judul="Belum ada hasil ukur" ket="Tidak ada hasil ukur lingkungan kerja dalam periode dan penyaring ini." ikon="waves" warna="biru">
        <p class="text-[12.5px] text-stone-600">Catat hasil ukur bising, debu, getaran, dan agen lain per SEG — program surveilans terbentuk otomatis dari sana.</p>
        <Link v-if="hak.pajanan" :href="u('/mohis/pajanan')" class="eq-btn-utama inline-flex mt-3">Buka register pengukuran pajanan</Link>
      </Kartu>
    </template>

    <template v-else>
      <section class="grid gap-4 2xl:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)] items-start">
        <KartuGrafik judul="Matriks SEG × agen" :angka="`${n(matriks.length, 0)} SEG`"
                     catatan="Hasil ukur terakhir tiap pasangan dalam persen NAB; garis di kaki sel = riwayatnya. Klik sel untuk rinciannya.">
          <MatriksPajanan :matriks="matriks" :agen="agen" :label-kelas="props.labelKelas ?? {}" @pilih="pilihSel" />
          <div v-if="selPilih" class="sv-rinci mt-4" role="region" :aria-label="`Rincian ${selPilih.r.seg} — ${selPilih.a}`">
            <div class="flex flex-wrap items-start justify-between gap-2">
              <div>
                <p class="mh-kepala-panel">{{ selPilih.r.seg }}</p>
                <p class="text-[15px] font-black text-cam-ink">{{ selPilih.a }}</p>
                <p class="text-[11px] text-stone-500">{{ selPilih.r.departemen.join(', ') || '—' }} · {{ n(selPilih.r.pekerja, 0) }} pekerja aktif</p>
              </div>
              <button type="button" class="mh-x" aria-label="Tutup rincian" @click="pilihan = null">×</button>
            </div>
            <div class="grid gap-2 sm:grid-cols-4 mt-3">
              <div class="sv-sel"><span>Terakhir</span><b class="num">{{ persen(selPilih.m.rasio) }}</b><small>{{ tgl(selPilih.m.tanggal) }}</small></div>
              <div class="sv-sel"><span>Hasil ukur</span><b class="num">{{ angkaUkur(selPilih.m.nilai) }}</b><small>{{ selPilih.m.satuan ?? '' }} · NAB {{ angkaNab(selPilih.m.nab) }}</small></div>
              <div class="sv-sel"><span>Tertinggi periode</span><b class="num">{{ persen(selPilih.m.maks) }}</b><small>{{ n(selPilih.m.n, 0) }} titik ukur</small></div>
              <div class="sv-sel"><span>Kelas</span>
                <b><span v-if="selPilih.m.kelas" class="mh-pita polos" :class="PITA_KELAS[selPilih.m.kelas]">{{ LABEL_KELAS[selPilih.m.kelas] }}</span><template v-else>—</template></b>
                <small>{{ selPilih.m.lokasi ?? 'Lokasi —' }}</small></div>
            </div>
            <ol class="sv-seri mt-3" aria-label="Riwayat hasil ukur, % NAB">
              <li v-for="(s, i) in selPilih.m.seri" :key="i">
                <span class="num text-stone-500">{{ tgl(s.t) }}</span>
                <span class="sv-rel"><i :style="{ width: s.r === null ? '0' : Math.min(s.r, 2) / 2 * 100 + '%', background: kelasRasio(s.r) ? WARNA_KELAS[kelasRasio(s.r)!] : '#A8A29E' }" /><em class="sv-50" /><em class="sv-100" /></span>
                <b class="num">{{ persen(s.r) }}</b>
              </li>
            </ol>
            <p class="mh-petunjuk mt-1">Skala 0–200 % NAB; garis tipis = action level 50 % dan NAB 100 %.</p>
          </div>
          <template #tabel>
            <table class="mh-tabel">
              <thead><tr><th>SEG</th><th v-for="a in agen.filter(x => matriks.some(r => r.agen[x]))" :key="a" class="text-right">{{ a }}</th></tr></thead>
              <tbody>
                <tr v-for="r in matriks" :key="r.kunci">
                  <td class="font-bold">{{ r.seg }}</td>
                  <td v-for="a in agen.filter(x => matriks.some(rr => rr.agen[x]))" :key="a" class="text-right num">{{ r.agen[a] ? persen(r.agen[a].rasio) : '—' }}</td>
                </tr>
              </tbody>
            </table>
          </template>
        </KartuGrafik>

        <KartuGrafik judul="Tren bulanan per agen" catatan="Persen NAB pada satu sumbu. Tiap bulan memakai hasil ukur terakhir tiap SEG yang masih berlaku (12 bulan), jadi jadwal ukur bergilir tidak membuat garis naik-turun. Klik nama agen di legenda untuk menonjolkannya.">
          <TrenPajanan :tren="tren" :agen="agen" />
          <template #tabel>
            <div class="overflow-x-auto">
              <table class="mh-tabel">
                <thead><tr><th>Bulan</th><th v-for="t in tren" :key="t.agen" class="text-right">{{ t.agen }} (SEG terburuk)</th></tr></thead>
                <tbody>
                  <tr v-for="b in bulanTren" :key="b">
                    <td class="font-bold whitespace-nowrap">{{ bulanPendek(b) }}</td>
                    <td v-for="t in tren" :key="t.agen" class="text-right num">{{ nilaiTren(t.agen, b) ? persen(nilaiTren(t.agen, b)!.maks) : '—' }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </template>
        </KartuGrafik>
      </section>
    </template>

    <section class="grid gap-4 xl:grid-cols-3 items-start">
      <Kartu v-for="p in program" :key="p.kunci" :judul="p.label" :ket="`${p.uji} · ${p.kriteria}`" :ikon="IKON_PROGRAM[p.kunci] ?? 'shield-check'" :warna="WARNA_PROGRAM[p.kunci] ?? 'toska'">
        <div class="flex items-center gap-4">
          <svg viewBox="0 0 64 64" class="sv-cincin" role="img" :aria-label="`Cakupan uji ${samarPersen(p.cakupan)}`">
            <circle cx="32" cy="32" r="26" class="sv-cincin-latar" />
            <circle cx="32" cy="32" r="26" fill="none" :stroke="AKSEN" stroke-width="7" stroke-linecap="round"
                    :stroke-dasharray="KELILING" :stroke-dashoffset="busur(p.cakupan)" transform="rotate(-90 32 32)" />
            <text x="32" y="35.5" text-anchor="middle" class="sv-cincin-teks">{{ p.cakupan === null ? '—' : n(p.cakupan, 0) + '%' }}</text>
          </svg>
          <dl class="sv-dl">
            <div><dt>Terdaftar</dt><dd class="num">{{ n(p.terdaftar, 0) }}</dd></div>
            <div><dt>Diuji dalam interval</dt><dd class="num">{{ n(p.diuji, 0) }}</dd></div>
            <div><dt>Temuan</dt><dd class="num">{{ samar(p.temuan, ambang) }}<small v-if="p.temuan_persen !== null"> · {{ samarPersen(p.temuan_persen) }}</small></dd></div>
          </dl>
        </div>
        <p class="mh-petunjuk mt-2">
          Pemicu: <template v-if="p.agen">{{ p.agen.join(' / ') }} ≥ 50 % NAB</template><template v-else>jabatan safety-critical</template>
          · interval {{ props.interval }} bulan (sejak {{ tgl(props.batasUji) }}).
        </p>

        <p v-if="!p.seg.length" class="mh-kosong mt-3">Belum ada SEG yang memicu program ini.</p>
        <div v-else class="overflow-x-auto mt-3">
          <table class="mh-tabel sv-tabel">
            <thead>
              <tr><th scope="col">SEG</th><th scope="col" class="text-right">Pekerja</th><th scope="col">Cakupan</th><th scope="col" class="text-right">Temuan</th></tr>
            </thead>
            <tbody>
              <tr v-for="s in p.seg" :key="s.kunci">
                <td class="min-w-[120px]">
                  <b class="text-cam-ink">{{ s.seg }}</b>
                  <span class="block text-[10.5px] text-stone-500">{{ s.pemicu }}<template v-if="s.rasio !== null"> · {{ persen(s.rasio) }} NAB</template></span>
                </td>
                <td class="text-right num">{{ n(s.pekerja, 0) }}</td>
                <td class="min-w-[110px]">
                  <span class="sv-rel tipis" role="img" :aria-label="`Cakupan ${samarPersen(s.cakupan)}`"><i :style="{ width: (s.cakupan ?? 0) + '%', background: AKSEN }" /></span>
                  <span class="text-[10.5px] text-stone-500 num">{{ n(s.diuji, 0) }}/{{ n(s.pekerja, 0) }} · {{ samarPersen(s.cakupan, 0) }}</span>
                </td>
                <td class="text-right num whitespace-nowrap">
                  <span v-if="s.tersupresi" class="mh-arsir sv-sembunyi" :title="`SEG kurang dari ${ambang} pekerja — temuan disembunyikan`">disembunyikan</span>
                  <template v-else>{{ samar(s.temuan, ambang) }}</template>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div v-if="p.belum_n" class="mt-3">
          <button type="button" class="eq-btn-mini w-full justify-between" :aria-expanded="bukaBelum === p.kunci" @click="bukaBelum = bukaBelum === p.kunci ? null : p.kunci">
            <span>{{ n(p.belum_n, 0) }} pekerja belum diuji dalam interval</span>
            <Ikon nama="chevron-down" :ukuran="14" :class="{ 'rotate-180': bukaBelum === p.kunci }" />
          </button>
          <ul v-if="bukaBelum === p.kunci" class="sv-belum mt-2">
            <li v-for="w in p.belum" :key="w.id">
              <span class="min-w-0">
                <Link v-if="hak.klinis" :href="u(`/mohis/pekerja/${w.id}?tujuan=review_klinis`)" class="mh-sasaran font-bold text-cam-ink hover:underline">{{ w.nama }}</Link>
                <b v-else class="text-cam-ink">{{ w.nama }}</b>
                <small><span class="mh-kode">{{ w.kode }}</span> · {{ w.seg }}</small>
              </span>
              <Link v-if="hak.periksa" :href="u(`/mohis/pemeriksaan/baru?pekerja=${w.id}`)" class="eq-btn-mini shrink-0">Input uji</Link>
            </li>
            <li v-if="p.belum_n > p.belum.length" class="mh-petunjuk">… dan {{ n(p.belum_n - p.belum.length, 0) }} lainnya.</li>
          </ul>
        </div>
      </Kartu>
    </section>
    <p class="mh-petunjuk">Temuan per SEG disamarkan bila kurang dari {{ ambang }}; SEG dengan kurang dari {{ ambang }} pekerja tidak menampilkan temuannya kepada siapa pun.</p>
  </div>
</template>

<style scoped>
.sv-titik { width: 9px; height: 9px; border-radius: 99px; display: inline-block; flex: none; }
.sv-rinci { border: 1px solid #ECEBE9; border-radius: 14px; padding: 12px 14px; background: #FCFCFB; }
.sv-sel { border: 1px solid #ECEBE9; border-radius: 11px; padding: 8px 10px; background: #fff; }
.sv-sel span { display: block; font-size: 10.5px; font-weight: 800; color: #78716C; text-transform: uppercase; letter-spacing: .03em; }
.sv-sel b { display: block; font-size: 16px; font-weight: 900; color: #10262E; margin-top: 2px; }
.sv-sel small { display: block; font-size: 10.5px; color: #8A847F; }
.sv-seri { display: grid; gap: 4px; max-height: 220px; overflow-y: auto; padding-right: 4px; }
.sv-seri li { display: grid; grid-template-columns: 92px minmax(0, 1fr) 52px; align-items: center; gap: 10px; font-size: 11.5px; }
.sv-seri b { text-align: right; font-weight: 800; color: #10262E; }
.sv-rel { position: relative; display: block; height: 10px; border-radius: 99px; background: #F1F0EE; overflow: hidden; }
.sv-rel.tipis { height: 7px; margin-bottom: 2px; }
.sv-rel i { position: absolute; left: 0; top: 0; bottom: 0; border-radius: 99px; }
.sv-rel em { position: absolute; top: 0; bottom: 0; width: 1.5px; background: #44403C; opacity: .55; }
.sv-50 { left: 25%; }
.sv-100 { left: 50%; }
.sv-cincin { width: 84px; height: 84px; flex: none; }
.sv-cincin-latar { fill: none; stroke: #F1F0EE; stroke-width: 7; }
.sv-cincin-teks { font-size: 13px; font-weight: 900; fill: #10262E; font-variant-numeric: tabular-nums; }
.sv-dl { display: grid; gap: 4px; font-size: 12px; flex: 1; min-width: 0; }
.sv-dl div { display: flex; justify-content: space-between; gap: 8px; border-bottom: 1px dashed #ECEBE9; padding-bottom: 3px; }
.sv-dl dt { color: #78716C; font-weight: 700; }
.sv-dl dd { font-weight: 900; color: #10262E; }
.sv-dl small { font-weight: 700; color: #78716C; }
.sv-tabel td { vertical-align: top; }
.sv-sembunyi { display: inline-block; padding: 1px 6px; border-radius: 6px; font-size: 10.5px; font-weight: 700; color: #57534E; }
.sv-belum { display: grid; gap: 4px; max-height: 260px; overflow-y: auto; }
.sv-belum li { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 6px 8px; border: 1px solid #F1F0EE; border-radius: 10px; font-size: 12px; }
.sv-belum small { display: block; font-size: 10.5px; color: #78716C; }

:root[data-tema="gelap"] .sv-rinci { background: #121C20; border-color: #26363C; }
:root[data-tema="gelap"] .sv-sel { background: #141F23; border-color: #26363C; }
:root[data-tema="gelap"] .sv-sel span, :root[data-tema="gelap"] .sv-sel small { color: #93A3AA; }
:root[data-tema="gelap"] .sv-sel b, :root[data-tema="gelap"] .sv-seri b { color: #E8EDEF; }
:root[data-tema="gelap"] .sv-rel { background: #1F2B30; }
:root[data-tema="gelap"] .sv-rel em { background: #C8D3D7; }
:root[data-tema="gelap"] .sv-cincin-latar { stroke: #1F2B30; }
:root[data-tema="gelap"] .sv-cincin-teks { fill: #E8EDEF; }
:root[data-tema="gelap"] .sv-dl div { border-bottom-color: #26363C; }
:root[data-tema="gelap"] .sv-dl dt, :root[data-tema="gelap"] .sv-dl small { color: #93A3AA; }
:root[data-tema="gelap"] .sv-dl dd { color: #E8EDEF; }
:root[data-tema="gelap"] .sv-sembunyi { color: #C8D3D7; }
:root[data-tema="gelap"] .sv-belum li { border-color: #26363C; }
:root[data-tema="gelap"] .sv-belum small { color: #93A3AA; }
</style>
