<script setup lang="ts">
/**
 * Sebaran kategori RAHMA per kuartal — kolom tumpuk 100 %.
 *
 * Critical di DASAR kolom, lalu High, Medium, Low di puncak. Pada kolom
 * 100 % hanya dua ruas yang berpijak pada garis lurus: yang di dasar
 * (berpijak di 0 %) dan yang di puncak (bergantung di 100 %). Keduanya
 * diberikan kepada dua ujung risiko, sehingga "apakah Critical
 * bertambah" dan "apakah Low menyusut" sama-sama terbaca tanpa
 * menaksir. Angka di atas kolom adalah bagian High + Critical — yang
 * harus sampai ke meja dokter.
 *
 * Kuartal yang pemeriksaannya di bawah ambang diarsir penuh tanpa
 * sebaran; kuartal tanpa pemeriksaan digambar sebagai bingkai kosong.
 * Keduanya bukan "0 %".
 */
import { computed, onBeforeUnmount, onMounted, ref, useId } from 'vue';
import { useTip } from './tip';
import { WARNA_RAHMA } from '../../Pages/Mohis/bantu';
import { n as angka } from '../../energi';
import '../../Pages/Mohis/mohis.css';

type Kat = 'Low' | 'Medium' | 'High' | 'Critical';
type Kuartal = { label: string; n: number | null; disupresi: boolean } & Record<Kat, number | null>;

const props = withDefaults(defineProps<{ tren: Kuartal[]; ambang?: number; tinggi?: number }>(), { ambang: 5, tinggi: 230 });

/** Urutan tumpukan dari dasar ke puncak. */
const TUMPUK: Kat[] = ['Critical', 'High', 'Medium', 'Low'];

const wadah = ref<HTMLElement | null>(null);
const lebar = ref(560);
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

const L = computed(() => Math.max(300, lebar.value));
const T = computed(() => props.tinggi);
const P = { atas: 20, bawah: 34, kiri: 38, kanan: 6 };

const tinggiBidang = computed(() => T.value - P.atas - P.bawah);
const y = (persen: number) => P.atas + (1 - persen / 100) * tinggiBidang.value;

const slot = computed(() => (L.value - P.kiri - P.kanan) / Math.max(1, props.tren.length));
const lebarKolom = computed(() => Math.max(14, Math.min(48, slot.value * 0.6)));
const xTengah = (i: number) => P.kiri + slot.value * (i + 0.5);

type Ruas = { kat: Kat; persen: number; y: number; h: number };
type Kolom = { q: Kuartal; i: number; keadaan: 'isi' | 'samar' | 'kosong'; ruas: Ruas[]; hc: number | null };

const kolom = computed<Kolom[]>(() => props.tren.map((q, i) => {
  if (q.disupresi) return { q, i, keadaan: 'samar', ruas: [], hc: null };
  const jumlah = TUMPUK.reduce((s, k) => s + (q[k] ?? 0), 0);
  if (!q.n || jumlah <= 0) return { q, i, keadaan: 'kosong', ruas: [], hc: null };

  // Persen dibulatkan satu desimal di server; dinormalkan supaya tumpukannya tepat 100 %.
  let alas = 0;
  const ruas: Ruas[] = [];
  for (const k of TUMPUK) {
    const p = ((q[k] ?? 0) / jumlah) * 100;
    if (p > 0) ruas.push({ kat: k, persen: q[k] ?? 0, y: y(alas + p), h: y(alas) - y(alas + p) });
    alas += p;
  }

  return { q, i, keadaan: 'isi', ruas, hc: (q.High ?? 0) + (q.Critical ?? 0) };
}));

const tanda = [0, 25, 50, 75, 100];

const pecah = (label: string) => {
  const [tw, th] = label.split(' ');

  return { tw: tw ?? label, th: th ? `’${th.slice(-2)}` : '' };
};
const teksN = (q: Kuartal) => (q.disupresi ? `n <${props.ambang}` : `n ${angka(q.n ?? 0, 0)}`);

const uid = useId();
const { tip, gaya, dariTitik, tutup } = useTip();
const bidik = ref<Kolom | null>(null);

function arahkan(k: Kolom, e: Event) {
  bidik.value = k;
  const svg = (e.currentTarget as SVGElement).ownerSVGElement;
  if (!svg) return;
  const kotak = svg.getBoundingClientRect();
  const atas = k.keadaan === 'isi' ? y(100) : P.atas;
  dariTitik(wadah.value, kotak.left + (xTengah(k.i) / L.value) * kotak.width, kotak.top + (atas / T.value) * kotak.height);
}
function lepas() {
  bidik.value = null;
  tutup();
}

const labelKolom = (k: Kolom) => {
  if (k.keadaan === 'samar') return `${k.q.label}: kurang dari ${props.ambang} pemeriksaan, disamarkan`;
  if (k.keadaan === 'kosong') return `${k.q.label}: tidak ada pemeriksaan`;

  return `${k.q.label}, ${k.q.n} pemeriksaan: ` + [...TUMPUK].reverse().map(t => `${t} ${angka(k.q[t] ?? 0, 1)} persen`).join(', ');
};

const adaData = computed(() => kolom.value.some(k => k.keadaan !== 'kosong'));
</script>

<template>
  <div ref="wadah" class="relative">
    <p v-if="!adaData" class="mh-kosong">Belum ada pemeriksaan berskor RAHMA dalam delapan kuartal terakhir.</p>
    <template v-else>
      <svg :viewBox="`0 0 ${L} ${T}`" class="w-full block" :style="{ height: T + 'px' }" role="group"
           aria-label="Sebaran kategori RAHMA per kuartal, kolom 100 persen">
        <defs>
          <pattern :id="`tk-arsir-${uid}`" width="6" height="6" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
            <rect width="6" height="6" fill="#A8A29E" fill-opacity=".18" />
            <line x1="0" y1="0" x2="0" y2="6" stroke="#78716C" stroke-width="2" stroke-opacity=".45" />
          </pattern>
        </defs>

        <line v-for="t in tanda" :key="'g' + t" :x1="P.kiri" :x2="L - P.kanan" :y1="y(t)" :y2="y(t)" :class="t === 0 ? 'mh-g-sumbu' : 'mh-g-bantu'" stroke-width="1" />
        <text v-for="t in tanda" :key="'t' + t" :x="P.kiri - 6" :y="y(t) + 3.5" text-anchor="end" font-size="10" class="mh-g-teks">{{ t }}%</text>

        <g v-for="k in kolom" :key="k.q.label">
          <template v-if="k.keadaan === 'isi'">
            <rect v-for="r in k.ruas" :key="r.kat" :x="xTengah(k.i) - lebarKolom / 2" :y="r.y" :width="lebarKolom" :height="Math.max(0, r.h)"
                  :fill="WARNA_RAHMA[r.kat]" :fill-opacity="bidik && bidik !== k ? .45 : 1" class="tk-ruas" />
            <text :x="xTengah(k.i)" :y="y(100) - 6" text-anchor="middle" font-size="10.5" font-weight="800" class="mh-g-tinta">{{ angka(k.hc, 0) }}%</text>
          </template>
          <rect v-else-if="k.keadaan === 'samar'" :x="xTengah(k.i) - lebarKolom / 2" :y="y(100)" :width="lebarKolom" :height="tinggiBidang"
                :fill="`url(#tk-arsir-${uid})`" rx="3" />
          <rect v-else :x="xTengah(k.i) - lebarKolom / 2 + 0.5" :y="y(100) + 0.5" :width="lebarKolom - 1" :height="tinggiBidang - 1"
                fill="none" class="mh-g-sumbu" stroke-width="1" stroke-dasharray="3 3" rx="3" />

          <text :x="xTengah(k.i)" :y="T - 19" text-anchor="middle" font-size="10" font-weight="700" class="mh-g-tinta">
            {{ pecah(k.q.label).tw }}<tspan class="mh-g-teks" font-weight="500"> {{ pecah(k.q.label).th }}</tspan>
          </text>
          <text :x="xTengah(k.i)" :y="T - 6" text-anchor="middle" font-size="9.5" class="mh-g-teks">{{ k.keadaan === 'kosong' ? '—' : teksN(k.q) }}</text>

          <rect :x="xTengah(k.i) - slot / 2" :y="P.atas - 14" :width="slot" :height="tinggiBidang + 14" fill="transparent" class="tk-bidik"
                tabindex="0" role="img" :aria-label="labelKolom(k)"
                @pointerenter="arahkan(k, $event)" @pointermove="arahkan(k, $event)" @pointerleave="lepas" @focus="arahkan(k, $event)" @blur="lepas" />
        </g>
      </svg>

      <div v-if="tip.tampil && bidik" class="mh-tip" :style="gaya" role="status">
        <p><b>{{ bidik.q.label }}</b> <span class="redup">· {{ bidik.keadaan === 'kosong' ? 'tanpa pemeriksaan' : teksN(bidik.q) + ' pemeriksaan' }}</span></p>
        <template v-if="bidik.keadaan === 'isi'">
          <p v-for="t in [...TUMPUK].reverse()" :key="t" class="flex items-center gap-1.5">
            <span class="inline-block w-2.5 h-2.5 rounded-sm shrink-0" :style="{ background: WARNA_RAHMA[t] }" />
            <span class="grow">{{ t }}</span><b class="num">{{ angka(bidik.q[t] ?? 0, 1) }}%</b>
          </p>
          <p class="mt-1 pt-1 border-t border-stone-200">High + Critical <b class="num">{{ angka(bidik.hc, 1) }}%</b></p>
        </template>
        <p v-else-if="bidik.keadaan === 'samar'" class="redup">Kurang dari {{ ambang }} pemeriksaan — sebarannya disamarkan.</p>
      </div>

      <div class="mh-legenda mt-2">
        <span v-for="t in ['Low', 'Medium', 'High', 'Critical']" :key="t"><i :style="{ background: WARNA_RAHMA[t] }" />{{ t }}</span>
        <span><i class="mh-arsir" style="border: 1px solid #A8A29E" />Disamarkan (&lt;{{ ambang }})</span>
        <span>Angka di atas kolom = High + Critical</span>
      </div>
    </template>
  </div>
</template>

<style scoped>
.tk-ruas { stroke: #fff; stroke-width: 1; transition: fill-opacity .15s; }
.tk-bidik { cursor: default; outline: none; }
.tk-bidik:focus-visible { stroke: #0C6670; stroke-width: 1.5; stroke-dasharray: 3 2; }
:root[data-tema="gelap"] .tk-ruas { stroke: #141F23; }
:root[data-tema="gelap"] .tk-bidik:focus-visible { stroke: #5CC8B8; }
</style>
