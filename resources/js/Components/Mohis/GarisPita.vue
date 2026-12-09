<script setup lang="ts">
/**
 * Garis longitudinal satu besaran klinis dengan PITA ACUAN di latarnya
 * — mis. tekanan darah sistolik dengan pita < 120, 120–139, ≥ 140.
 *
 * Pita acuan menjawab pertanyaan yang selalu menyusul "naik atau
 * turun?": "sudah melewati batas mana?". Pitanya pudar dan berlabel;
 * garisnya satu warna (aksen) karena hanya ada satu deret — warna
 * keadaan dipakai pitanya, bukan garisnya.
 *
 * Titik yang tidak diukur pada suatu pemeriksaan membuat garisnya
 * PUTUS, tidak disambung melewatinya.
 *
 * Label pita tinggal di selokan kanan, DI LUAR bidang gambar: titik
 * terakhir (yang paling penting) dan garisnya tidak pernah menimpa
 * label. Karena itu label pita dibuat pendek (rentangnya saja);
 * artinya (`ket`, mis. "obesitas sentral") muncul di tooltip.
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useTip } from './tip';
import { AKSEN, KEADAAN } from '../../Grafik/warna';
import { n as angka, tgl } from '../../energi';
import '../../Pages/Mohis/mohis.css';

type Pita = { dari: number | null; sampai: number | null; keadaan: keyof typeof KEADAAN; label: string; ket?: string };

const props = withDefaults(defineProps<{
  label: string[];
  nilai: (number | null)[];
  satuan?: string;
  pita?: Pita[];
  desimal?: number;
  tinggi?: number;
  /** Rentang tegak paling sempit — supaya pita acuannya tetap terlihat. */
  min?: number | null;
  maks?: number | null;
  /** Keterangan tambahan per titik (mis. "TD 142/91"). */
  catatan?: (string | null)[];
}>(), { satuan: '', pita: () => [], desimal: 0, tinggi: 124, min: null, maks: null, catatan: () => [] });

const wadah = ref<HTMLElement | null>(null);
const lebar = ref(320);
let pengukur: ResizeObserver | null = null;
onMounted(() => {
  const ukur = () => {
    const w = Math.round(wadah.value?.getBoundingClientRect().width ?? 0);
    if (w > 0 && w !== lebar.value) lebar.value = w;
  };
  ukur();
  if (typeof ResizeObserver !== 'undefined' && wadah.value) {
    pengukur = new ResizeObserver(ukur);
    pengukur.observe(wadah.value);
  }
});
onBeforeUnmount(() => pengukur?.disconnect());

const L = computed(() => Math.max(200, lebar.value));
const T = computed(() => props.tinggi);

/** Lebar kira-kira teks SVG (Inter, angka tabular) — cukup untuk menyisakan ruang. */
const lebarTeks = (s: string, ukuran: number) => s.length * ukuran * 0.58;

/* Selokan kanan selebar label pita terpanjang (+ jarak), minimal 12 px. */
const P = computed(() => {
  const terpanjang = Math.max(0, ...props.pita.map(p => lebarTeks(p.label, 9)));

  return { atas: 10, bawah: 20, kiri: 38, kanan: terpanjang ? Math.ceil(terpanjang) + 14 : 12 };
});

const terukur = computed(() => props.nilai.filter((v): v is number => typeof v === 'number' && isFinite(v)));

const ranah = computed(() => {
  const v = terukur.value;
  let lo = Math.min(...v, props.min ?? Infinity);
  let hi = Math.max(...v, props.maks ?? -Infinity);
  if (!isFinite(lo) || !isFinite(hi)) return { lo: 0, hi: 1 };
  if (hi - lo < 1e-9) {
    lo -= Math.abs(lo) * 0.1 || 1;
    hi += Math.abs(hi) * 0.1 || 1;
  }
  const bantal = (hi - lo) * 0.12;

  return { lo: lo - bantal, hi: hi + bantal };
});

const x = (i: number) => {
  const n = props.label.length;
  if (n <= 1) return (P.value.kiri + L.value - P.value.kanan) / 2;

  return P.value.kiri + (i / (n - 1)) * (L.value - P.value.kiri - P.value.kanan);
};
const y = (v: number) => P.value.atas + (1 - (v - ranah.value.lo) / (ranah.value.hi - ranah.value.lo)) * (T.value - P.value.atas - P.value.bawah);
const yJepit = (v: number) => Math.min(T.value - P.value.bawah, Math.max(P.value.atas, y(v)));

const pitaGambar = computed(() => props.pita.map(p => {
  const atas = yJepit(p.sampai ?? ranah.value.hi);
  const bawah = yJepit(p.dari ?? ranah.value.lo);

  return { ...p, y: atas, h: Math.max(0, bawah - atas) };
}).filter(p => p.h > 0.5));

/** Tiga tanda sumbu: bawah, tengah, atas ranah — dibulatkan sesuai desimal. */
const tanda = computed(() => {
  const { lo, hi } = ranah.value;

  return [lo + (hi - lo) * 0.1, (lo + hi) / 2, hi - (hi - lo) * 0.1].map(v => ({ v, teks: angka(v, props.desimal) }));
});

const penggal = computed(() => {
  const hasil: string[] = [];
  let kini: string[] = [];
  props.nilai.forEach((v, i) => {
    if (typeof v !== 'number') {
      if (kini.length > 1) hasil.push(kini.join(' '));
      kini = [];

      return;
    }
    kini.push(`${kini.length ? 'L' : 'M'}${x(i).toFixed(1)} ${y(v).toFixed(1)}`);
  });
  if (kini.length > 1) hasil.push(kini.join(' '));

  return hasil;
});

function pitaUntuk(v: number | null): Pita | null {
  if (v === null) return null;

  return props.pita.find(p => (p.dari === null || v >= p.dari) && (p.sampai === null || v < p.sampai)) ?? null;
}

const bidik = ref<number | null>(null);
const svgEl = ref<SVGSVGElement | null>(null);
const { tip, gaya, dariTitik, tutup } = useTip();

function arahkan(e: PointerEvent) {
  const el = svgEl.value;
  if (!el || !props.label.length) return;
  const kotak = el.getBoundingClientRect();
  const px = ((e.clientX - kotak.left) / kotak.width) * L.value;
  let i = 0;
  for (let j = 0; j < props.label.length; j++) if (Math.abs(x(j) - px) < Math.abs(x(i) - px)) i = j;
  bidik.value = i;
  const v = props.nilai[i];
  const py = typeof v === 'number' ? y(v) : P.value.atas;
  dariTitik(wadah.value, kotak.left + (x(i) / L.value) * kotak.width, kotak.top + (py / T.value) * kotak.height);
}

function lepas() {
  bidik.value = null;
  tutup();
}

const akhir = computed(() => {
  for (let i = props.nilai.length - 1; i >= 0; i--) if (typeof props.nilai[i] === 'number') return i;

  return -1;
});

const labelX = (i: number) => {
  const s = props.label[i] ?? '';

  return /^\d{4}-\d{2}-\d{2}$/.test(s) ? new Date(s + 'T00:00:00').toLocaleDateString('id-ID', { month: 'short', year: '2-digit' }) : s;
};

const tampilLabel = (i: number) => {
  const n = props.label.length;
  if (n <= 4) return true;
  const langkah = Math.ceil(n / Math.max(2, Math.floor((L.value - P.value.kiri) / 56)));

  return i === n - 1 || (i % langkah === 0 && n - 1 - i >= langkah / 2);
};

/* Label sumbu X di tengah titiknya, tetapi tidak pernah terpotong tepi SVG. */
const xLabel = (i: number) => {
  const separuh = lebarTeks(labelX(i), 9.5) / 2 + 1;

  return Math.min(L.value - separuh, Math.max(separuh, x(i)));
};

const teksPita = (p: Pita | null) => (p ? (p.ket ? `${p.label} · ${p.ket}` : p.label) : '');
</script>

<template>
  <div ref="wadah" class="relative">
    <p v-if="!terukur.length" class="text-[11.5px] text-stone-400 py-6 text-center">Belum pernah diukur.</p>
    <template v-else>
      <svg ref="svgEl" :viewBox="`0 0 ${L} ${T}`" class="w-full block" :style="{ height: T + 'px' }" role="img"
           :aria-label="`Tren ${terukur.length} pengukuran`" @pointermove="arahkan" @pointerleave="lepas">
        <rect v-for="(p, i) in pitaGambar" :key="'p' + i" :x="P.kiri" :y="p.y" :width="L - P.kiri - P.kanan" :height="p.h"
              :fill="KEADAAN[p.keadaan]" fill-opacity=".09" />
        <text v-for="(p, i) in pitaGambar" :key="'pl' + i" v-show="p.h >= 11" :x="L - P.kanan + 7" :y="p.y + p.h / 2 + 3"
              font-size="9" class="mh-g-teks">{{ p.label }}</text>

        <text v-for="t in tanda" :key="t.v" :x="P.kiri - 6" :y="y(t.v) + 3" text-anchor="end" font-size="9.5" class="mh-g-teks">{{ t.teks }}</text>
        <line :x1="P.kiri" :x2="L - P.kanan" :y1="T - P.bawah" :y2="T - P.bawah" class="mh-g-sumbu" stroke-width="1" />
        <text v-for="(l, i) in label" v-show="tampilLabel(i)" :key="'x' + i" :x="xLabel(i)" :y="T - 6" text-anchor="middle" font-size="9.5" class="mh-g-teks">{{ labelX(i) }}</text>

        <path v-for="(d, i) in penggal" :key="'g' + i" :d="d" fill="none" :stroke="AKSEN" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
        <template v-for="(v, i) in nilai" :key="'t' + i">
          <circle v-if="typeof v === 'number'" :cx="x(i)" :cy="y(v)" :r="i === akhir ? 4.5 : 3.5" :fill="AKSEN"
                  class="gp-titik" stroke-width="2" />
        </template>
        <line v-if="bidik !== null" :x1="x(bidik)" :x2="x(bidik)" :y1="P.atas" :y2="T - P.bawah" class="mh-g-sumbu" stroke-width="1" />
      </svg>

      <div v-if="tip.tampil && bidik !== null" class="mh-tip" :style="gaya" role="status">
        <p class="redup">{{ tgl(label[bidik]) }}</p>
        <p v-if="typeof nilai[bidik] === 'number'"><b class="num">{{ angka(nilai[bidik], desimal) }}</b> {{ satuan }}</p>
        <p v-else class="redup">Tidak diukur pada pemeriksaan ini</p>
        <p v-if="pitaUntuk(nilai[bidik] ?? null)">{{ teksPita(pitaUntuk(nilai[bidik] ?? null)) }}</p>
        <p v-if="catatan[bidik]" class="redup">{{ catatan[bidik] }}</p>
      </div>
    </template>
  </div>
</template>

<style scoped>
.gp-titik { stroke: #fff; }
:root[data-tema="gelap"] .gp-titik { stroke: #141F23; }
</style>
