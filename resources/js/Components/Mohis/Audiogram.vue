<script setup lang="ts">
/**
 * Audiogram nada murni dua telinga, dengan audiogram baseline sebagai
 * pembanding pergeseran ambang (STS).
 *
 * Mengikuti konvensi audiologi yang sudah dikenal pembacanya: frekuensi
 * pada skala oktaf, ambang dB HL MENURUN ke bawah (makin bawah makin
 * buruk), telinga kanan "O" merah dan kiri "X" biru. Bentuk penandanya
 * yang membedakan telinga, bukan warnanya saja.
 *
 * Baseline digambar titik-titik dan pudar: ia acuan, bukan hasil.
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useTip } from './tip';
import { KATEGORI } from '../../Grafik/warna';
import { n as angka, tgl } from '../../energi';
import '../../Pages/Mohis/mohis.css';

type Ambang = Record<string, number> | number[];

const props = withDefaults(defineProps<{
  kini: { K: Ambang; L: Ambang; kalibrasi?: string | null };
  dasar?: { K: Ambang; L: Ambang; tanggal?: string } | null;
  tinggi?: number;
}>(), { dasar: null, tinggi: 250 });

const FREK = [500, 1000, 2000, 3000, 4000, 6000, 8000];
const KANAN = KATEGORI[7];
const KIRI = KATEGORI[0];

const wadah = ref<HTMLElement | null>(null);
const lebar = ref(520);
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
const P = { atas: 14, bawah: 24, kiri: 40, kanan: 14 };
const DB_MIN = -10;
const DB_MAKS = 120;

const x = (hz: number) => P.kiri + (Math.log2(hz / 500) / 4) * (L.value - P.kiri - P.kanan);
const y = (db: number) => P.atas + ((db - DB_MIN) / (DB_MAKS - DB_MIN)) * (T.value - P.atas - P.bawah);

/** Nilai ambang satu frekuensi; JSON PHP mengirim [] untuk ambang kosong. */
function nilai(a: Ambang | undefined | null, hz: number): number | null {
  if (!a) return null;
  const v = (a as Record<string, number>)[String(hz)];

  return typeof v === 'number' && isFinite(v) ? v : null;
}

function jalur(a: Ambang | undefined | null): string {
  let d = '';
  let terakhir = false;
  for (const hz of FREK) {
    const v = nilai(a, hz);
    if (v === null) {
      terakhir = false;
      continue;
    }
    d += `${terakhir ? 'L' : 'M'}${x(hz).toFixed(1)} ${y(v).toFixed(1)} `;
    terakhir = true;
  }

  return d.trim();
}

const ada = computed(() => FREK.some(hz => nilai(props.kini.K, hz) !== null || nilai(props.kini.L, hz) !== null));
const adaDasar = computed(() => !!props.dasar && FREK.some(hz => nilai(props.dasar!.K, hz) !== null || nilai(props.dasar!.L, hz) !== null));
const garisDb = computed(() => Array.from({ length: (DB_MAKS - DB_MIN) / 10 + 1 }, (_, i) => DB_MIN + i * 10));

/* ── bidikan per frekuensi ── */
const bidik = ref<number | null>(null);
const svgEl = ref<SVGSVGElement | null>(null);
const { tip, gaya, dariTitik, tutup } = useTip();

function arahkan(e: PointerEvent) {
  const el = svgEl.value;
  if (!el) return;
  const kotak = el.getBoundingClientRect();
  const px = ((e.clientX - kotak.left) / kotak.width) * L.value;
  let terdekat = FREK[0];
  for (const hz of FREK) if (Math.abs(x(hz) - px) < Math.abs(x(terdekat) - px)) terdekat = hz;
  bidik.value = terdekat;
  dariTitik(wadah.value, kotak.left + (x(terdekat) / L.value) * kotak.width, kotak.top + (P.atas / T.value) * kotak.height + 8);
}

function lepas() {
  bidik.value = null;
  tutup();
}

const labelHz = (hz: number) => (hz >= 1000 ? `${hz / 1000}k` : String(hz));

function geser(kini: number | null, dasar: number | null): string | null {
  if (kini === null || dasar === null) return null;
  const g = kini - dasar;

  return (g > 0 ? '+' : '') + angka(g, 0) + ' dB';
}
</script>

<template>
  <div ref="wadah" class="relative">
    <p v-if="kini.kalibrasi && kini.kalibrasi !== 'YA'" class="mh-catatan peringatan mb-2">
      Kalibrasi audiometer tidak tercatat valid — audiogram ini tidak dipakai untuk deteksi STS dan tidak menjadi baseline.
    </p>

    <p v-if="!ada" class="mh-kosong">Pemeriksaan ini tidak memuat ambang audiometri per frekuensi.</p>

    <template v-else>
      <svg ref="svgEl" :viewBox="`0 0 ${L} ${T}`" class="w-full block" :style="{ height: T + 'px' }" role="img"
           aria-label="Audiogram telinga kanan dan kiri" @pointermove="arahkan" @pointerleave="lepas">
        <rect :x="P.kiri" :y="y(DB_MIN)" :width="L - P.kiri - P.kanan" :height="y(25) - y(DB_MIN)" class="ag-normal" />
        <text :x="L - P.kanan - 4" :y="y(25) - 4" text-anchor="end" font-size="9.5" class="mh-g-teks">Normal ≤ 25 dB</text>

        <line v-for="db in garisDb" :key="'g' + db" :x1="P.kiri" :x2="L - P.kanan" :y1="y(db)" :y2="y(db)"
              :class="db === 25 ? 'mh-g-acuan' : 'mh-g-bantu'" stroke-width="1" />
        <text v-for="db in garisDb.filter(d => d % 20 === 0)" :key="'t' + db" :x="P.kiri - 6" :y="y(db) + 3.5" text-anchor="end"
              font-size="10" class="mh-g-teks">{{ db }}</text>
        <line v-for="hz in FREK" :key="'v' + hz" :x1="x(hz)" :x2="x(hz)" :y1="P.atas" :y2="T - P.bawah"
              :class="hz === 4000 ? 'mh-g-sorot' : 'mh-g-bantu'" :stroke-width="hz === 4000 ? 6 : 1" />
        <text v-for="hz in FREK" :key="'x' + hz" :x="x(hz)" :y="T - 7" text-anchor="middle" font-size="10"
              :font-weight="hz === 4000 ? 800 : 400" class="mh-g-teks">{{ labelHz(hz) }}</text>
        <text :x="6" :y="P.atas + 6" font-size="9.5" class="mh-g-teks">dB HL</text>

        <!-- baseline -->
        <template v-if="adaDasar">
          <path :d="jalur(dasar!.K)" fill="none" :stroke="KANAN" stroke-width="1.5" stroke-dasharray="2 4" stroke-opacity=".55" />
          <path :d="jalur(dasar!.L)" fill="none" :stroke="KIRI" stroke-width="1.5" stroke-dasharray="2 4" stroke-opacity=".55" />
        </template>

        <!-- hasil sekarang -->
        <path :d="jalur(kini.K)" fill="none" :stroke="KANAN" stroke-width="2" stroke-linejoin="round" />
        <path :d="jalur(kini.L)" fill="none" :stroke="KIRI" stroke-width="2" stroke-linejoin="round" />
        <template v-for="hz in FREK" :key="'m' + hz">
          <circle v-if="nilai(kini.K, hz) !== null" :cx="x(hz)" :cy="y(nilai(kini.K, hz)!)" r="5.5" class="mh-g-latar" :stroke="KANAN" stroke-width="2" />
          <g v-if="nilai(kini.L, hz) !== null" :stroke="KIRI" stroke-width="2.2" stroke-linecap="round">
            <line :x1="x(hz) - 5" :y1="y(nilai(kini.L, hz)!) - 5" :x2="x(hz) + 5" :y2="y(nilai(kini.L, hz)!) + 5" />
            <line :x1="x(hz) - 5" :y1="y(nilai(kini.L, hz)!) + 5" :x2="x(hz) + 5" :y2="y(nilai(kini.L, hz)!) - 5" />
          </g>
        </template>

        <line v-if="bidik !== null" :x1="x(bidik)" :x2="x(bidik)" :y1="P.atas" :y2="T - P.bawah" class="mh-g-sumbu" stroke-width="1" />
      </svg>

      <div v-if="tip.tampil && bidik !== null" class="mh-tip" :style="gaya" role="status">
        <p><b>{{ bidik >= 1000 ? bidik / 1000 + ' kHz' : bidik + ' Hz' }}</b></p>
        <p><span :style="{ color: KANAN }" aria-hidden="true">○</span> Kanan <b class="num">{{ nilai(kini.K, bidik) === null ? '—' : angka(nilai(kini.K, bidik), 0) + ' dB' }}</b>
          <span v-if="dasar && geser(nilai(kini.K, bidik), nilai(dasar.K, bidik))" class="redup"> ({{ geser(nilai(kini.K, bidik), nilai(dasar.K, bidik)) }})</span></p>
        <p><span :style="{ color: KIRI }" aria-hidden="true">×</span> Kiri <b class="num">{{ nilai(kini.L, bidik) === null ? '—' : angka(nilai(kini.L, bidik), 0) + ' dB' }}</b>
          <span v-if="dasar && geser(nilai(kini.L, bidik), nilai(dasar.L, bidik))" class="redup"> ({{ geser(nilai(kini.L, bidik), nilai(dasar.L, bidik)) }})</span></p>
        <p v-if="adaDasar" class="redup mt-1">Dalam kurung: geser dari baseline {{ tgl(dasar!.tanggal) }}</p>
      </div>

      <div class="mh-legenda mt-2">
        <span><svg width="14" height="14" aria-hidden="true"><circle cx="7" cy="7" r="4.5" fill="none" :stroke="KANAN" stroke-width="2" /></svg>Telinga kanan</span>
        <span><svg width="14" height="14" aria-hidden="true"><g :stroke="KIRI" stroke-width="2"><line x1="3" y1="3" x2="11" y2="11" /><line x1="3" y1="11" x2="11" y2="3" /></g></svg>Telinga kiri</span>
        <span v-if="adaDasar"><i class="garis" style="background: repeating-linear-gradient(90deg, #A8A29E 0 2px, transparent 2px 5px)" />Baseline {{ tgl(dasar!.tanggal) }}</span>
        <span><i class="ag-pita-normal" />Rentang normal</span>
      </div>
    </template>
  </div>
</template>

<style scoped>
.ag-normal { fill: rgba(19, 128, 107, .07); }
.ag-pita-normal { background: rgba(19, 128, 107, .18); }
:root[data-tema="gelap"] .ag-normal { fill: rgba(92, 200, 184, .08); }
</style>
