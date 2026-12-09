<script setup lang="ts">
/**
 * Tren pajanan bulanan per agen dalam persen NAB, dengan dua garis
 * acuan: action level 50 % dan NAB 100 %.
 *
 * Satu sumbu, satu satuan (% NAB) — itu sebabnya bising, debu, dan
 * getaran dapat duduk pada satu grafik: masing-masing sudah dibagi NAB
 * agennya sendiri. Warna mengikuti AGEN menurut urutan tetap katalog,
 * sehingga "Bising" berwarna sama di setiap penyaring.
 *
 * Nilai tiap bulan memakai hasil ukur TERAKHIR tiap SEG yang masih
 * berlaku (paling lama 12 bulan, lihat SurveilansController::tren).
 * Jadwal ukur bergilir, misalnya Crusher bulan ini dan Pit bulan depan,
 * karenanya tidak membuat garis naik-turun palsu. "SEG terburuk" =
 * SEG dengan persen NAB tertinggi; "Rata-rata SEG" = rerata seluruh SEG
 * yang punya hasil berlaku.
 *
 * Bila satu nilai melewati 300 % NAB (bising Crusher dapat mencapai
 * 900 %: dosis berlipat tiap 3 dB), sumbu linear menggencet agen lain
 * ke dasar grafik dan garis AL/NAB nyaris berimpit. Sumbu lalu beralih
 * ke skala log basis 2: tiap garis bantu dua kali lipat, AL 50 % dan
 * NAB 100 % tetap berjarak satu langkah. Lencana "Skala log" muncul
 * selama itu berlaku.
 *
 * Klik nama agen pada legenda untuk menonjolkannya; klik lagi untuk
 * melepas.
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useTip } from './tip';
import { KEADAAN, REDUP, skalaRapi, warnaDeret } from '../../Grafik/warna';
import { n as angka } from '../../energi';
import { bulanPendek, persenNab } from '../../Pages/Mohis/bantu';
import '../../Pages/Mohis/mohis.css';

type Titik = { bulan: string; maks: number; rata: number; n: number; baru: number };

const props = withDefaults(defineProps<{ tren: { agen: string; titik: Titik[] }[]; agen: string[]; tinggi?: number }>(), { tinggi: 230 });

const mode = ref<'maks' | 'rata'>('maks');
const fokus = ref<string | null>(null);

const bulan = computed(() => [...new Set(props.tren.flatMap(t => t.titik.map(p => p.bulan)))].sort());

const deret = computed(() => props.tren
  .map(t => {
    const peta = new Map(t.titik.map(p => [p.bulan, p]));

    return {
      agen: t.agen,
      warna: warnaDeret(Math.max(0, props.agen.indexOf(t.agen))),
      titik: bulan.value.map(b => peta.get(b) ?? null),
    };
  })
  .sort((a, b) => props.agen.indexOf(a.agen) - props.agen.indexOf(b.agen)));

const wadah = ref<HTMLElement | null>(null);
const lebar = ref(640);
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

const L = computed(() => Math.max(280, lebar.value));
const T = computed(() => props.tinggi);
const P = { atas: 12, bawah: 22, kiri: 42, kanan: 74 };

const nilai = (p: Titik | null) => (p === null ? null : (mode.value === 'maks' ? p.maks : p.rata) * 100);

/** Di atas ambang ini (persen NAB) sumbu memakai skala log basis 2. */
const AMBANG_LOG = 300;

type Skala = { log: false; batas: number; langkah: number } | { log: true; bawah: number; batas: number };

const skala = computed<Skala>(() => {
  const v = deret.value.flatMap(d => d.titik.map(nilai)).filter((x): x is number => x !== null);
  const maks = Math.max(0, ...v);
  if (maks <= AMBANG_LOG) return { log: false, ...skalaRapi(Math.max(120, maks)) };

  // Lantai 25 %, atau 12,5 % bila ada nilai di bawahnya (yang lebih kecil
  // lagi duduk di lantai; angka persisnya tetap di keterangan). Atap =
  // kelipatan dua dari 100 % pertama yang memuat nilai tertinggi.
  const terkecil = Math.min(...v.filter(x => x > 0), 100);

  return { log: true, bawah: terkecil >= 25 ? 25 : 12.5, batas: 100 * Math.pow(2, Math.ceil(Math.log2(maks / 100) - 1e-9)) };
});

const x = (i: number) => {
  const n = bulan.value.length;
  if (n <= 1) return (P.kiri + L.value - P.kanan) / 2;

  return P.kiri + (i / (n - 1)) * (L.value - P.kiri - P.kanan);
};
const y = (v: number) => {
  const s = skala.value;
  const r = s.log
    ? (Math.log2(Math.max(v, s.bawah)) - Math.log2(s.bawah)) / (Math.log2(s.batas) - Math.log2(s.bawah))
    : v / s.batas;

  return P.atas + (1 - r) * (T.value - P.atas - P.bawah);
};

const tanda = computed(() => {
  const s = skala.value;
  if (s.log) {
    const t: number[] = [];
    for (let v = s.bawah; v <= s.batas * 1.0001; v *= 2) t.push(v);

    return t;
  }

  return Array.from({ length: Math.round(s.batas / s.langkah) + 1 }, (_, i) => i * s.langkah);
});

/**
 * Garis dipecah pada bulan tanpa hasil ukur yang berlaku. Bulan yang berdiri sendiri —
 * diukur, tetapi tetangganya tidak — digambar sebagai TITIK: penggal
 * satu titik tidak punya panjang dan tidak akan terlihat.
 */
function penggal(titik: (Titik | null)[]): { garis: string[]; tunggal: { x: number; y: number }[] } {
  const garis: string[] = [];
  const tunggal: { x: number; y: number }[] = [];
  let kini: { x: number; y: number }[] = [];
  const tutupPenggal = () => {
    if (kini.length === 1) tunggal.push(kini[0]);
    else if (kini.length > 1) garis.push(kini.map((t, j) => `${j ? 'L' : 'M'}${t.x.toFixed(1)} ${t.y.toFixed(1)}`).join(' '));
    kini = [];
  };
  titik.forEach((p, i) => {
    const v = nilai(p);
    if (v === null) {
      tutupPenggal();

      return;
    }
    kini.push({ x: x(i), y: y(v) });
  });
  tutupPenggal();

  return { garis, tunggal };
}

const langkahLabel = computed(() => {
  const muat = Math.max(2, Math.floor((L.value - P.kiri - P.kanan) / 52));

  return bulan.value.length <= muat ? 1 : Math.ceil(bulan.value.length / muat);
});

/* ── bidikan ── */
const bidik = ref<number | null>(null);
const svgEl = ref<SVGSVGElement | null>(null);
const { tip, gaya, dariTitik, tutup } = useTip(160); // .tp-tip: max-width 320px

function arahkan(e: PointerEvent) {
  const el = svgEl.value;
  if (!el || !bulan.value.length) return;
  const kotak = el.getBoundingClientRect();
  const px = ((e.clientX - kotak.left) / kotak.width) * L.value;
  const n = Math.max(1, bulan.value.length - 1);
  const i = Math.min(bulan.value.length - 1, Math.max(0, Math.round(((px - P.kiri) / (L.value - P.kiri - P.kanan)) * n)));
  bidik.value = i;
  dariTitik(wadah.value, kotak.left + (x(i) / L.value) * kotak.width, kotak.top + (P.atas / T.value) * kotak.height + 6);
}

function lepas() {
  bidik.value = null;
  tutup();
}

const isiBidik = computed(() => {
  const i = bidik.value;
  if (i === null) return [];

  return deret.value
    .map(d => ({ agen: d.agen, warna: d.warna, p: d.titik[i], v: nilai(d.titik[i]) }))
    .filter(r => r.v !== null)
    .sort((a, b) => (b.v as number) - (a.v as number));
});

const warnaGaris = (d: { agen: string; warna: string }) => (fokus.value && fokus.value !== d.agen ? REDUP : d.warna);
const tebal = (d: { agen: string }) => (fokus.value === d.agen ? 2.6 : 2);
</script>

<template>
  <div ref="wadah" class="relative">
    <p v-if="!bulan.length" class="mh-kosong">Belum ada hasil ukur pada rentang ini.</p>
    <template v-else>
      <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
        <div class="mh-tab" role="tablist" aria-label="Ukuran tren">
          <button type="button" role="tab" :aria-selected="mode === 'maks'" :class="{ aktif: mode === 'maks' }" @click="mode = 'maks'">SEG terburuk</button>
          <button type="button" role="tab" :aria-selected="mode === 'rata'" :class="{ aktif: mode === 'rata' }" @click="mode = 'rata'">Rata-rata SEG</button>
        </div>
        <span v-if="skala.log" class="tp-log" title="Ada nilai di atas 300% NAB. Tiap garis bantu bernilai dua kali garis di bawahnya.">Skala log · tiap garis ×2</span>
      </div>

      <svg ref="svgEl" :viewBox="`0 0 ${L} ${T}`" class="w-full block" :style="{ height: T + 'px' }" role="img"
           :aria-label="`Tren pajanan bulanan per agen dalam persen NAB${skala.log ? ', skala logaritmik' : ''}`" @pointermove="arahkan" @pointerleave="lepas">
        <line v-for="(t, i) in tanda" :key="'g' + t" :x1="P.kiri" :x2="L - P.kanan" :y1="y(t)" :y2="y(t)"
              :class="i === 0 ? 'mh-g-sumbu' : 'mh-g-bantu'" stroke-width="1" />
        <text v-for="t in tanda" :key="'t' + t" :x="P.kiri - 6" :y="y(t) + 3.5" text-anchor="end" font-size="10" class="mh-g-teks">{{ angka(t, t % 1 ? 1 : 0) }}%</text>

        <line :x1="P.kiri" :x2="L - P.kanan" :y1="y(50)" :y2="y(50)" :stroke="KEADAAN.ingat" stroke-width="1.5" stroke-dasharray="5 4" />
        <text :x="L - P.kanan + 6" :y="y(50) + 3.5" font-size="10" font-weight="700" class="mh-g-tinta">AL 50%</text>
        <line :x1="P.kiri" :x2="L - P.kanan" :y1="y(100)" :y2="y(100)" :stroke="KEADAAN.gawat" stroke-width="1.5" stroke-dasharray="5 4" />
        <text :x="L - P.kanan + 6" :y="y(100) + 3.5" font-size="10" font-weight="700" class="mh-g-tinta">NAB 100%</text>

        <text v-for="(b, i) in bulan" v-show="i % langkahLabel === 0" :key="'x' + b" :x="x(i)" :y="T - 6" text-anchor="middle" font-size="10" class="mh-g-teks">{{ bulanPendek(b) }}</text>

        <template v-for="d in deret" :key="d.agen">
          <path v-for="(p, i) in penggal(d.titik).garis" :key="i" :d="p" fill="none" :stroke="warnaGaris(d)" :stroke-width="tebal(d)"
                stroke-linejoin="round" stroke-linecap="round" />
          <circle v-for="(t, i) in penggal(d.titik).tunggal" :key="'s' + i" :cx="t.x" :cy="t.y" r="3.5" :fill="warnaGaris(d)" />
        </template>

        <g v-if="bidik !== null">
          <line :x1="x(bidik)" :x2="x(bidik)" :y1="P.atas" :y2="T - P.bawah" class="mh-g-sumbu" stroke-width="1" />
          <template v-for="d in deret" :key="'b' + d.agen">
            <circle v-if="nilai(d.titik[bidik]) !== null" :cx="x(bidik)" :cy="y(nilai(d.titik[bidik])!)" r="4.5" :fill="warnaGaris(d)"
                    class="tp-titik" stroke-width="2" />
          </template>
        </g>
      </svg>

      <div v-if="tip.tampil && bidik !== null" class="mh-tip tp-tip" :style="gaya" role="status">
        <p class="redup mb-0.5">{{ bulanPendek(bulan[bidik]) }} · {{ mode === 'maks' ? 'SEG terburuk' : 'rata-rata SEG' }}</p>
        <p v-for="r in isiBidik" :key="r.agen" class="flex items-baseline gap-1.5">
          <span class="inline-block w-2.5 h-0.5 rounded-full shrink-0" :style="{ background: r.warna }" />
          <b class="num">{{ persenNab((r.v as number) / 100) }}</b>
          <span class="redup truncate">{{ r.agen }} · {{ r.p!.n }} SEG{{ r.p!.baru ? ` · ${r.p!.baru} ukur baru` : '' }}</span>
        </p>
        <p v-if="!isiBidik.length" class="redup">Tidak ada hasil ukur yang berlaku bulan ini.</p>
      </div>

      <div class="mh-legenda mt-2" role="group" aria-label="Tonjolkan agen">
        <button v-for="d in deret" :key="'l' + d.agen" type="button" :class="{ redup: fokus && fokus !== d.agen }" :aria-pressed="fokus === d.agen"
                @click="fokus = fokus === d.agen ? null : d.agen">
          <i class="garis" :style="{ background: d.warna }" />{{ d.agen }}
        </button>
      </div>
    </template>
  </div>
</template>

<style scoped>
.tp-titik { stroke: #fff; }
:root[data-tema="gelap"] .tp-titik { stroke: #141F23; }
.tp-tip { max-width: 320px; }
.tp-log { font-size: 10.5px; font-weight: 700; color: #57534E; background: #F5F5F4; border: 1px solid #E7E5E4; border-radius: 999px; padding: 3px 10px; }
:root[data-tema="gelap"] .tp-log { color: #B4BEC3; background: #18252A; border-color: #2E3F45; }
</style>
