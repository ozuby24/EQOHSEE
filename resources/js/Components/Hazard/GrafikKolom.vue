<script setup lang="ts">
/**
 * Grafik kolom modul Hazard — bertumpuk atau berkelompok, dengan garis
 * pendamping opsional pada sumbu kanan.
 *
 * Menggantikan batang HTML datar di Analitik dan grafik arus buatan
 * tangan di Evaluasi. Yang ditambahkan bukan hiasan, melainkan alat baca:
 *
 *  - garis bantu dan sumbu berangka bulat — tinggi batang dapat dibaca
 *    sebagai angka, bukan hanya dibandingkan dengan tetangganya;
 *  - keterangan saat disentuh/difokus: seluruh isi satu bulan (tiap
 *    deret, jumlahnya, dan garisnya) dalam satu kartu;
 *  - periode BERJALAN diarsir: kolom bulan ini selalu tampak "turun"
 *    karena bulannya belum selesai, dan tanpa tanda itu terbaca sebagai
 *    perbaikan atau penurunan yang tidak pernah terjadi;
 *  - gradien, sudut atas membulat, dan animasi tumbuh sekali saat tampil.
 *
 * Lebar diukur dari wadahnya (ResizeObserver) sehingga hurufnya selalu
 * tajam pada ukuran aslinya — SVG yang diregangkan lewat viewBox
 * menggepengkan teks sumbu di ponsel.
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

interface Deret { nama: string; nilai: number[]; warna: string }

const props = withDefaults(defineProps<{
  label: string[];
  deret: Deret[];
  mode?: 'tumpuk' | 'kelompok';
  garis?: { nama: string; nilai: (number | null)[]; warna: string } | null;
  tinggi?: number;
  /** Indeks periode yang belum selesai (bulan berjalan) — diarsir. */
  berjalan?: number | null;
  /** Label lengkap untuk kartu keterangan, mis. "Desember 2026". */
  labelPanjang?: string[];
  satuan?: string;
  /** Angka jumlah di atas tiap kolom (bawaan: hanya mode tumpuk). */
  tampilJumlah?: boolean | null;
  legenda?: boolean;
  judul?: string;
  /**
   * Isi sisa tinggi wadah induknya (induk flex-col). `tinggi` menjadi
   * tinggi terkecil. Untuk kartu yang berdampingan dengan kartu lebih
   * tinggi: tanpa ini grafiknya berhenti di tengah dan menyisakan ruang
   * kosong di bawahnya.
   */
  isi?: boolean;
}>(), {
  mode: 'tumpuk', garis: null, tinggi: 240, berjalan: null, satuan: '',
  tampilJumlah: null, legenda: true, judul: '', isi: false,
});

const uid = `gk${Math.random().toString(36).slice(2, 8)}`;

/* ── ukuran wadah ── */
const wadah = ref<HTMLElement | null>(null);
const lebar = ref(720);
const tinggiWadah = ref(0);
let pengukur: ResizeObserver | null = null;
onMounted(() => {
  const ukur = () => {
    const kotak = wadah.value?.getBoundingClientRect();
    const w = Math.round(kotak?.width ?? 0);
    if (w > 0) lebar.value = w;
    /* Pada mode isi, SVG-nya berposisi absolut di dalam wadah, sehingga
       tinggi wadah tidak bergantung pada SVG itu sendiri — tidak ada
       putaran ukur yang hanya bisa membesar. */
    if (props.isi) tinggiWadah.value = Math.floor(kotak?.height ?? 0);
  };
  ukur();
  if (typeof ResizeObserver !== 'undefined' && wadah.value) {
    pengukur = new ResizeObserver(ukur);
    pengukur.observe(wadah.value);
  }
});
onBeforeUnmount(() => pengukur?.disconnect());

/* ── skala ── */
/** Batas & langkah sumbu bulat untuk bilangan cacah. */
function skala(maks: number, bagian: number, kelipatan: number[]) {
  if (maks <= 0) return { batas: bagian, langkah: 1, n: bagian };
  const kasar = maks / bagian;
  const pangkat = 10 ** Math.floor(Math.log10(Math.max(1, kasar)));
  const langkah = Math.max(1, kelipatan.map((k) => k * pangkat).find((s) => s >= kasar) ?? 10 * pangkat);
  const n = Math.max(1, Math.ceil(maks / langkah));
  return { batas: n * langkah, langkah, n };
}

const n = computed(() => props.label.length);
const jumlah = (i: number) => props.deret.reduce((a, d) => a + (d.nilai[i] ?? 0), 0);
const puncak = computed(() => Math.max(0, ...props.label.map((_, i) =>
  props.mode === 'tumpuk' ? jumlah(i) : Math.max(0, ...props.deret.map((d) => d.nilai[i] ?? 0)))));

const kiriSkala = computed(() => skala(puncak.value, 4, [1, 2, 5, 10]));

/* Sumbu kanan berbagi garis bantu dengan sumbu kiri: jumlah selangnya
   sama, langkahnya sendiri. */
const kananSkala = computed(() => {
  if (!props.garis) return null;
  const maks = Math.max(0, ...props.garis.nilai.map((v) => v ?? 0));
  const bagian = kiriSkala.value.n;
  const kasar = Math.max(1, maks) / bagian;
  const pangkat = 10 ** Math.floor(Math.log10(Math.max(1, kasar)));
  const langkah = Math.max(1, [1, 2, 3, 4, 5, 6, 8, 10].map((k) => k * pangkat).find((s) => s >= kasar) ?? 10 * pangkat);
  return { batas: langkah * bagian, langkah };
});

const tampilJumlahAktif = computed(() => props.tampilJumlah ?? props.mode === 'tumpuk');

const P = computed(() => {
  const teksKiri = String(kiriSkala.value.batas).length;
  const teksKanan = kananSkala.value ? String(kananSkala.value.batas).length : 0;
  return {
    atas: tampilJumlahAktif.value ? 24 : 12,
    bawah: 30,
    kiri: 14 + teksKiri * 7.2,
    kanan: kananSkala.value ? 16 + teksKanan * 7.2 : 10,
  };
});

const L = computed(() => Math.max(260, lebar.value));
const T = computed(() => (props.isi ? Math.max(props.tinggi, tinggiWadah.value) : props.tinggi));
const dasar = computed(() => T.value - P.value.bawah);
const tinggiPlot = computed(() => dasar.value - P.value.atas);
const lajur = computed(() => (L.value - P.value.kiri - P.value.kanan) / Math.max(1, n.value));
const cx = (i: number) => P.value.kiri + lajur.value * (i + 0.5);
const y = (v: number) => dasar.value - (v / kiriSkala.value.batas) * tinggiPlot.value;
const yKanan = (v: number) => dasar.value - (v / (kananSkala.value?.batas ?? 1)) * tinggiPlot.value;

const bantu = computed(() => Array.from({ length: kiriSkala.value.n + 1 }, (_, r) => {
  const nilai = r * kiriSkala.value.langkah;
  return { r, nilai, py: y(nilai), kanan: kananSkala.value ? r * kananSkala.value.langkah : null };
}));

/* ── warna ── */
function campurPutih(hex: string, f: number): string {
  const m = /^#?([0-9a-f]{6})$/i.exec(hex.trim());
  if (!m) return hex;
  const v = parseInt(m[1], 16);
  const ch = [(v >> 16) & 255, (v >> 8) & 255, v & 255].map((c) => Math.round(c + (255 - c) * f));
  return `#${ch.map((c) => c.toString(16).padStart(2, '0')).join('')}`;
}
const gradien = (i: number) => `url(#${uid}-d${i})`;

/* ── kolom ── */
const tebalTumpuk = computed(() => Math.max(8, Math.min(46, lajur.value * 0.56)));
const tebalKelompok = computed(() => {
  const k = props.deret.length || 1;
  const ruang = lajur.value * 0.74;
  return Math.max(4, Math.min(18, (ruang - (k - 1) * 3) / k));
});

/** Jalur persegi dengan dua sudut atas membulat. */
function batangAtasBulat(x: number, yAtas: number, w: number, h: number): string {
  const r = Math.min(w / 2, 6, h);
  const b = yAtas + h;
  return `M${x},${b} V${yAtas + r} Q${x},${yAtas} ${x + r},${yAtas} H${x + w - r} Q${x + w},${yAtas} ${x + w},${yAtas + r} V${b} Z`;
}

const kolom = computed(() => props.label.map((_, i) => {
  if (props.mode === 'tumpuk') {
    const w = tebalTumpuk.value;
    const x = cx(i) - w / 2;
    let akum = 0;
    const pita = props.deret.map((d, di) => {
      const v = d.nilai[i] ?? 0;
      const yAtas = y(akum + v);
      const h = Math.max(0, y(akum) - yAtas);
      akum += v;
      return { di, v, x, y: yAtas, w, h };
    }).filter((p) => p.h > 0);
    const total = akum;
    const yPuncak = total ? y(total) : dasar.value;
    /* Sudut atas cukup dibulatkan sekali, pada bentuk keseluruhan
       tumpukannya, lewat clipPath — bukan pada pita teratasnya, yang
       bisa saja setipis dua piksel. */
    return { i, total, pita, x, w, yPuncak, potong: total ? batangAtasBulat(x, yPuncak, w, dasar.value - yPuncak) : '' };
  }
  const w = tebalKelompok.value;
  const k = props.deret.length;
  const lebarKelompok = k * w + (k - 1) * 3;
  const mulai = cx(i) - lebarKelompok / 2;
  const batang = props.deret.map((d, di) => {
    const v = d.nilai[i] ?? 0;
    const x = mulai + di * (w + 3);
    const yAtas = y(v);
    const h = Math.max(0, dasar.value - yAtas);
    return { di, v, x, w, jalur: h > 0 ? batangAtasBulat(x, Math.min(yAtas, dasar.value - 2), w, Math.max(2, h)) : '' };
  });
  return { i, total: jumlah(i), batang, yPuncak: Math.min(...batang.map((b) => y(b.v))) };
}));

/* ── garis pendamping: kurva monoton, tidak melampaui titiknya ── */
const titikGaris = computed(() => (props.garis?.nilai ?? []).map((v, i) =>
  (v === null || v === undefined ? null : { x: cx(i), y: yKanan(v), v, i })));

function kurva(t: { x: number; y: number }[]): string {
  if (t.length < 2) return t.length ? `M${t[0].x},${t[0].y}` : '';
  const m: number[] = [];
  const d: number[] = [];
  for (let k = 0; k < t.length - 1; k++) d.push((t[k + 1].y - t[k].y) / (t[k + 1].x - t[k].x));
  m.push(d[0]);
  for (let k = 1; k < t.length - 1; k++) m.push(d[k - 1] * d[k] <= 0 ? 0 : (d[k - 1] + d[k]) / 2);
  m.push(d[d.length - 1]);
  let s = `M${t[0].x.toFixed(1)},${t[0].y.toFixed(1)}`;
  for (let k = 0; k < t.length - 1; k++) {
    const h = (t[k + 1].x - t[k].x) / 3;
    s += ` C${(t[k].x + h).toFixed(1)},${(t[k].y + m[k] * h).toFixed(1)} ${(t[k + 1].x - h).toFixed(1)},${(t[k + 1].y - m[k + 1] * h).toFixed(1)} ${t[k + 1].x.toFixed(1)},${t[k + 1].y.toFixed(1)}`;
  }
  return s;
}

const jalurGaris = computed(() => kurva(titikGaris.value.filter((t): t is NonNullable<typeof t> => t !== null)));
const jalurArea = computed(() => {
  const t = titikGaris.value.filter((x): x is NonNullable<typeof x> => x !== null);
  if (t.length < 2) return '';
  return `${kurva(t)} L${t[t.length - 1].x.toFixed(1)},${dasar.value} L${t[0].x.toFixed(1)},${dasar.value} Z`;
});
const titikAkhir = computed(() => [...titikGaris.value].reverse().find((t) => t !== null) ?? null);

/* ── label sumbu datar: dijarangkan bila tidak muat ── */
const langkahLabel = computed(() => {
  const muat = Math.max(2, Math.floor((L.value - P.value.kiri - P.value.kanan) / 34));
  return n.value <= muat ? 1 : Math.ceil(n.value / muat);
});

/* ── bidikan ── */
const bidik = ref<number | null>(null);
const kartuKiri = computed(() => {
  if (bidik.value === null) return 0;
  const x = cx(bidik.value);
  return Math.min(Math.max(8, x - 96), L.value - 200);
});

const totalDeret = computed(() => props.deret.map((d) => d.nilai.reduce((a, v) => a + (v ?? 0), 0)));
const kosong = computed(() => !n.value || puncak.value === 0);
const fmt = (v: number) => v.toLocaleString('id-ID');

function ringkasKolom(i: number): string {
  const bagian = props.deret.map((d) => `${d.nama} ${fmt(d.nilai[i] ?? 0)}`).join(', ');
  const g = props.garis && props.garis.nilai[i] !== null && props.garis.nilai[i] !== undefined
    ? `; ${props.garis.nama} ${fmt(props.garis.nilai[i] as number)}` : '';
  return `${props.labelPanjang?.[i] ?? props.label[i]}${i === props.berjalan ? ' (berjalan)' : ''}: ${bagian}${g}`;
}
</script>

<template>
  <div class="hz-gk" :class="{ 'hz-gk-isi': isi }">
    <div v-if="legenda && !kosong" class="hz-gk-legenda">
      <span v-for="(d, di) in deret" :key="d.nama" class="hz-gk-leg">
        <i :style="{ background: `linear-gradient(180deg, ${campurPutih(d.warna, .25)}, ${d.warna})` }"></i>
        {{ d.nama }}<b class="num">{{ fmt(totalDeret[di]) }}</b>
      </span>
      <span v-if="garis" class="hz-gk-leg">
        <i class="hz-gk-leg-garis" :style="{ background: garis.warna }"></i>{{ garis.nama }}
      </span>
      <span v-if="berjalan !== null && berjalan !== undefined" class="hz-gk-leg hz-gk-leg-redup">
        <i class="hz-gk-leg-arsir"></i>Periode berjalan
      </span>
    </div>

    <!-- Wadah selalu ada (juga saat kosong) supaya pengukur lebarnya tetap
         terpasang bila datanya datang belakangan. -->
    <div ref="wadah" class="hz-gk-wadah" :style="isi ? { minHeight: tinggi + 'px' } : undefined"
         @pointerleave="bidik = null">
      <div v-if="kosong" class="hz-gk-kosong">Belum ada data pada rentang ini.</div>

      <svg v-else :viewBox="`0 0 ${L} ${T}`" :width="L" :height="T" class="hz-gk-svg" role="img"
           :aria-label="judul || `Grafik kolom: ${deret.map((d) => d.nama).join(', ')}`">
        <defs>
          <linearGradient v-for="(d, di) in deret" :id="`${uid}-d${di}`" :key="'g' + di" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" :stop-color="campurPutih(d.warna, .28)" />
            <stop offset="100%" :stop-color="d.warna" />
          </linearGradient>
          <linearGradient v-if="garis" :id="`${uid}-area`" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" :stop-color="garis.warna" stop-opacity=".22" />
            <stop offset="100%" :stop-color="garis.warna" stop-opacity="0" />
          </linearGradient>
          <pattern :id="`${uid}-arsir`" width="6" height="6" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
            <rect width="2.4" height="6" fill="#fff" fill-opacity=".5" />
          </pattern>
          <clipPath v-for="k in kolom" :id="`${uid}-k${k.i}`" :key="'c' + k.i">
            <path v-if="k.potong" :d="k.potong" />
          </clipPath>
        </defs>

        <!-- garis bantu + sumbu -->
        <g>
          <line v-for="g in bantu" :key="'b' + g.r" :x1="P.kiri" :x2="L - P.kanan" :y1="g.py" :y2="g.py"
                :class="g.r === 0 ? 'hz-gk-dasar' : 'hz-gk-bantu'" />
          <text v-for="g in bantu" :key="'t' + g.r" :x="P.kiri - 8" :y="g.py + 4" text-anchor="end"
                class="hz-gk-teks num">{{ fmt(g.nilai) }}</text>
          <template v-if="kananSkala">
            <text v-for="g in bantu" :key="'k' + g.r" :x="L - P.kanan + 8" :y="g.py + 4"
                  class="hz-gk-teks num" :style="{ fill: garis?.warna }">{{ fmt(g.kanan ?? 0) }}</text>
          </template>
        </g>

        <!-- sorotan kolom yang dibidik -->
        <rect v-if="bidik !== null" :x="P.kiri + lajur * bidik + 2" :y="P.atas - 6" :width="Math.max(0, lajur - 4)"
              :height="dasar - P.atas + 6" rx="10" class="hz-gk-sorot" />

        <!-- kolom -->
        <g v-for="k in kolom" :key="'kol' + k.i" class="hz-gk-kolom" :style="{ '--i': k.i }"
           :opacity="bidik !== null && bidik !== k.i ? .55 : 1">
          <template v-if="mode === 'tumpuk' && k.pita">
            <g :clip-path="`url(#${uid}-k${k.i})`">
              <rect v-for="p in k.pita" :key="p.di" :x="p.x" :y="p.y" :width="p.w" :height="p.h" :fill="gradien(p.di)" />
              <line v-for="p in k.pita.slice(1)" :key="'s' + p.di" :x1="p.x" :x2="p.x + p.w"
                    :y1="p.y + p.h" :y2="p.y + p.h" class="hz-gk-sela" />
              <rect v-if="k.i === berjalan && k.total" :x="k.x" :y="k.yPuncak" :width="k.w" :height="dasar - k.yPuncak"
                    :fill="`url(#${uid}-arsir)`" />
            </g>
          </template>
          <template v-else-if="k.batang">
            <template v-for="b in k.batang" :key="b.di">
              <path v-if="b.jalur" :d="b.jalur" :fill="gradien(b.di)" />
              <path v-if="b.jalur && k.i === berjalan" :d="b.jalur" :fill="`url(#${uid}-arsir)`" />
            </template>
          </template>
        </g>

        <!-- jumlah di atas kolom -->
        <template v-if="tampilJumlahAktif">
          <text v-for="k in kolom" v-show="k.total > 0" :key="'j' + k.i" :x="cx(k.i)" :y="k.yPuncak - 7"
                text-anchor="middle" class="hz-gk-nilai num">{{ fmt(k.total) }}</text>
        </template>

        <!-- garis pendamping -->
        <template v-if="garis && jalurGaris">
          <path :d="jalurArea" :fill="`url(#${uid}-area)`" class="hz-gk-area" />
          <path :d="jalurGaris" fill="none" :stroke="garis.warna" stroke-width="2.6" stroke-linecap="round"
                stroke-linejoin="round" pathLength="1" class="hz-gk-garis" />
          <template v-for="(t, ti) in titikGaris" :key="'tg' + ti">
            <circle v-if="t" :cx="t.x" :cy="t.y" :r="bidik === t.i ? 5.5 : 3.8" :fill="garis.warna" class="hz-gk-titik" />
          </template>
          <!-- Nilai terakhir garisnya, ditempel pada titiknya: angka yang
               paling sering ditanyakan tidak perlu dicari di sumbu kanan. -->
          <g v-if="titikAkhir && bidik === null">
            <rect :x="titikAkhir.x - 17" :y="Math.max(1, titikAkhir.y - 28)" width="34" height="19" rx="9.5" :fill="garis.warna" />
            <text :x="titikAkhir.x" :y="Math.max(1, titikAkhir.y - 28) + 13" text-anchor="middle" class="hz-gk-badge num">{{ fmt(titikAkhir.v) }}</text>
          </g>
        </template>

        <!-- label sumbu datar -->
        <text v-for="(l, i) in label" v-show="i % langkahLabel === 0" :key="'x' + i" :x="cx(i)" :y="T - 9"
              text-anchor="middle" class="hz-gk-teks" :class="{ 'hz-gk-teks-aktif': bidik === i }">
          {{ l }}{{ i === berjalan ? '*' : '' }}
        </text>

        <!-- sasaran bidik: seluruh tinggi lajur, dapat difokus papan ketik -->
        <rect v-for="(_, i) in label" :key="'h' + i" :x="P.kiri + lajur * i" :y="0" :width="lajur" :height="T"
              fill="transparent" class="hz-gk-sasaran" tabindex="0" :aria-label="ringkasKolom(i)"
              @pointerenter="bidik = i" @focus="bidik = i" @blur="bidik = null" />
      </svg>

      <div v-if="bidik !== null && !kosong" class="hz-gk-kartu" :style="{ left: kartuKiri + 'px' }" role="status">
        <p class="hz-gk-kartu-judul">
          {{ labelPanjang?.[bidik] ?? label[bidik] }}
          <span v-if="bidik === berjalan" class="hz-gk-kartu-berjalan">berjalan</span>
        </p>
        <p v-for="(d, di) in deret" :key="d.nama" class="hz-gk-kartu-baris">
          <i :style="{ background: d.warna }"></i>
          <span>{{ d.nama }}</span>
          <b class="num">{{ fmt(d.nilai[bidik] ?? 0) }}</b>
        </p>
        <p v-if="mode === 'tumpuk' && deret.length > 1" class="hz-gk-kartu-baris hz-gk-kartu-total">
          <span>Jumlah</span><b class="num">{{ fmt(kolom[bidik]?.total ?? 0) }}{{ satuan ? ' ' + satuan : '' }}</b>
        </p>
        <p v-if="garis && garis.nilai[bidik] !== null && garis.nilai[bidik] !== undefined" class="hz-gk-kartu-baris">
          <i class="hz-gk-kartu-garis" :style="{ background: garis.warna }"></i>
          <span>{{ garis.nama }}</span>
          <b class="num">{{ fmt(garis.nilai[bidik] as number) }}</b>
        </p>
      </div>
    </div>
  </div>
</template>

<style scoped>
.hz-gk { min-width: 0; }
.hz-gk-wadah { position: relative; width: 100%; }
.hz-gk-svg { display: block; width: 100%; height: auto; overflow: visible; }
/* Mode isi: wadah memuai mengisi sisa tinggi induknya; SVG absolut di
   dalamnya supaya tingginya tidak ikut menentukan tinggi wadah. */
.hz-gk-isi { display: flex; flex-direction: column; flex: 1 1 auto; min-height: 0; }
.hz-gk-isi .hz-gk-wadah { flex: 1 1 auto; }
.hz-gk-isi .hz-gk-svg { position: absolute; left: 0; top: 0; }

.hz-gk-legenda { display: flex; flex-wrap: wrap; gap: 6px 8px; margin-bottom: 10px; }
.hz-gk-leg {
  display: inline-flex; align-items: center; gap: 7px; height: 28px; padding: 0 11px 0 9px;
  border-radius: 999px; background: #F6F6F3; border: 1px solid #ECECE7;
  font-size: 11.5px; font-weight: 600; color: #4A555C; white-space: nowrap;
}
.hz-gk-leg i { width: 10px; height: 10px; border-radius: 3px; flex: none; }
.hz-gk-leg b { font-weight: 800; color: #1F2A30; margin-left: 1px; }
.hz-gk-leg .hz-gk-leg-garis { width: 14px; height: 3px; border-radius: 2px; }
.hz-gk-leg-redup { color: #7B868C; }
.hz-gk-leg-arsir {
  background: repeating-linear-gradient(45deg, #A8B3B8 0 2px, #E6EAEB 2px 4.5px);
}

.hz-gk-bantu { stroke: #ECECE7; stroke-dasharray: 3 5; }
.hz-gk-dasar { stroke: #D3D6D2; stroke-width: 1.2; }
.hz-gk-teks { fill: #858F94; font-size: 11px; font-weight: 500; }
.hz-gk-teks-aktif { fill: #1F2A30; font-weight: 800; }
.hz-gk-nilai { fill: #3C474D; font-size: 11px; font-weight: 800; }
.hz-gk-badge { fill: #fff; font-size: 10.5px; font-weight: 800; }
.hz-gk-sorot { fill: rgba(19, 128, 107, .07); }
.hz-gk-sela { stroke: #fff; stroke-width: 1.5; }
.hz-gk-titik { stroke: #fff; stroke-width: 2; transition: r .15s; }
.hz-gk-sasaran { outline: none; cursor: pointer; }
.hz-gk-kolom { transition: opacity .2s; }

/* Tumbuh sekali saat tampil — dari dasar, berurutan kiri ke kanan. */
.hz-gk-kolom {
  transform-box: fill-box; transform-origin: 50% 100%;
  animation: hz-gk-tumbuh .75s cubic-bezier(.2, .85, .25, 1) both;
  animation-delay: calc(var(--i) * 45ms);
}
.hz-gk-garis { stroke-dasharray: 1; stroke-dashoffset: 1; animation: hz-gk-gambar 1.1s ease-out .35s forwards; }
.hz-gk-area { animation: hz-gk-muncul .8s ease-out .5s both; }
@keyframes hz-gk-tumbuh { from { transform: scaleY(0); } to { transform: scaleY(1); } }
@keyframes hz-gk-gambar { to { stroke-dashoffset: 0; } }
@keyframes hz-gk-muncul { from { opacity: 0; } to { opacity: 1; } }
@media (prefers-reduced-motion: reduce) {
  .hz-gk-kolom, .hz-gk-area { animation: none; }
  .hz-gk-garis { animation: none; stroke-dasharray: none; stroke-dashoffset: 0; }
}

.hz-gk-kartu {
  position: absolute; top: 0; z-index: 5; width: 192px; pointer-events: none;
  padding: 10px 12px; border-radius: 14px; background: rgba(255, 255, 255, .97);
  border: 1px solid #E6E8E4; box-shadow: 0 18px 40px -18px rgba(16, 24, 40, .45), 0 2px 6px rgba(16, 24, 40, .06);
  backdrop-filter: blur(6px);
}
.hz-gk-kartu-judul {
  display: flex; align-items: center; gap: 6px; margin-bottom: 6px;
  font-size: 11.5px; font-weight: 800; color: #1F2A30;
}
.hz-gk-kartu-berjalan {
  font-size: 9.5px; font-weight: 800; text-transform: uppercase; letter-spacing: .05em;
  padding: 2px 6px; border-radius: 999px; background: #F1F2EE; color: #6B767C;
}
.hz-gk-kartu-baris { display: flex; align-items: center; gap: 7px; font-size: 11.5px; line-height: 1.75; color: #57636A; }
.hz-gk-kartu-baris i { width: 9px; height: 9px; border-radius: 3px; flex: none; }
.hz-gk-kartu-baris .hz-gk-kartu-garis { width: 12px; height: 3px; border-radius: 2px; }
.hz-gk-kartu-baris span { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.hz-gk-kartu-baris b { font-weight: 800; color: #1F2A30; }
.hz-gk-kartu-total { margin-top: 4px; padding-top: 5px; border-top: 1px dashed #E3E5E1; }

.hz-gk-kosong { min-height: 140px; display: grid; place-items: center; font-size: 12px; color: #A8A29E; }

[data-tema='gelap'] .hz-gk-leg { background: #18262C; border-color: #26363C; color: #B7C6CC; }
[data-tema='gelap'] .hz-gk-leg b { color: #E8F0F2; }
[data-tema='gelap'] .hz-gk-bantu { stroke: #22333A; }
[data-tema='gelap'] .hz-gk-dasar { stroke: #33464E; }
[data-tema='gelap'] .hz-gk-teks { fill: #8FA3AA; }
[data-tema='gelap'] .hz-gk-teks-aktif { fill: #E8F0F2; }
[data-tema='gelap'] .hz-gk-nilai { fill: #D3DEE2; }
[data-tema='gelap'] .hz-gk-sorot { fill: rgba(255, 255, 255, .05); }
[data-tema='gelap'] .hz-gk-sela,
[data-tema='gelap'] .hz-gk-titik { stroke: #141F23; }
[data-tema='gelap'] .hz-gk-kartu { background: rgba(21, 33, 38, .97); border-color: #2A3B42; }
[data-tema='gelap'] .hz-gk-kartu-judul,
[data-tema='gelap'] .hz-gk-kartu-baris b { color: #E8F0F2; }
[data-tema='gelap'] .hz-gk-kartu-baris { color: #A9BAC0; }
[data-tema='gelap'] .hz-gk-kartu-berjalan { background: #22333A; color: #A9BAC0; }
[data-tema='gelap'] .hz-gk-kartu-total { border-color: #2A3B42; }
</style>
