<script setup lang="ts">
/**
 * Aliran kategori RAHMA per pekerja: pemeriksaan sebelumnya (kiri) →
 * pemeriksaan terakhir (kanan).
 *
 * Simpul diwarnai KATEGORI-nya; pita diwarnai ARAHNYA — memburuk,
 * membaik, atau tetap. Yang ingin diketahui pembaca dari grafik ini
 * bukan "berapa yang Medium" (itu tugas matriks), melainkan "berapa
 * yang bergeser ke arah yang salah", dan arah itulah yang diberi warna.
 *
 * Aliran yang DISAMARKAN (n = null) digambar setipis satu orang dan
 * diarsir, dengan keterangan "<ambang". Lebarnya bukan jumlahnya — itu
 * sebabnya total simpul yang menampung aliran tersamar tidak dicetak.
 */
import { computed, onBeforeUnmount, onMounted, ref, useId } from 'vue';
import { useTip } from './tip';
import { KATEGORI_RAHMA, WARNA_RAHMA } from '../../Pages/Mohis/bantu';
import { KEADAAN } from '../../Grafik/warna';
import { n as angka } from '../../energi';
import '../../Pages/Mohis/mohis.css';

type Alir = { dari: string; ke: string; n: number | null; arah: number };

const props = withDefaults(defineProps<{ alir: Alir[]; ambang?: number; tinggi?: number }>(), { ambang: 5, tinggi: 260 });

const WARNA_ARAH: Record<number, string> = { 1: KEADAAN.gawat, [-1]: KEADAAN.baik, 0: '#A8A29E' };
const LABEL_ARAH: Record<number, string> = { 1: 'memburuk', [-1]: 'membaik', 0: 'tetap' };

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
const P = { atas: 26, bawah: 8, label: 104, bilah: 12, celah: 10 };

/** Lebar gambar aliran tersamar: satu orang. Bukan jumlahnya. */
const NOMINAL = 1;
const nilai = (a: Alir) => (a.n === null ? NOMINAL : a.n);

const aktifAlir = computed(() => props.alir.filter(a => a.n === null || a.n > 0));
const total = computed(() => aktifAlir.value.reduce((s, a) => s + nilai(a), 0));

/** Tata letak simpul dan pita. */
const tata = computed(() => {
  const tinggiPakai = T.value - P.atas - P.bawah - P.celah * (KATEGORI_RAHMA.length - 1);
  const k = total.value > 0 ? tinggiPakai / total.value : 0;
  const xKiri = P.label;
  const xKanan = L.value - P.label - P.bilah;

  type Simpul = { kat: string; sisi: 'kiri' | 'kanan'; y: number; h: number; nilai: number; tersamar: boolean };
  const susun = (sisi: 'kiri' | 'kanan') => {
    let y = P.atas;
    const hasil: Record<string, Simpul> = {};
    for (const kat of KATEGORI_RAHMA) {
      const milik = aktifAlir.value.filter(a => (sisi === 'kiri' ? a.dari : a.ke) === kat);
      const v = milik.reduce((s, a) => s + nilai(a), 0);
      const h = Math.max(2, v * k);
      hasil[kat] = { kat, sisi, y, h, nilai: milik.reduce((s, a) => s + (a.n ?? 0), 0), tersamar: milik.some(a => a.n === null) };
      y += h + P.celah;
    }

    return hasil;
  };
  const kiri = susun('kiri');
  const kanan = susun('kanan');

  const urut = (k: string) => KATEGORI_RAHMA.indexOf(k as typeof KATEGORI_RAHMA[number]);
  const isiKiri: Record<string, number> = {};
  const isiKanan: Record<string, number> = {};
  const pita = [...aktifAlir.value]
    .sort((a, b) => urut(a.dari) - urut(b.dari) || urut(a.ke) - urut(b.ke))
    .map(a => ({ a, y0: 0, y1: 0, h: nilai(a) * k }));
  for (const p of pita) {
    p.y0 = kiri[p.a.dari].y + (isiKiri[p.a.dari] ?? 0);
    isiKiri[p.a.dari] = (isiKiri[p.a.dari] ?? 0) + p.h;
  }
  /* Di sisi kanan pita disusun menurut kategori ASAL — mengurangi persilangan. */
  for (const p of [...pita].sort((a, b) => urut(a.a.ke) - urut(b.a.ke) || urut(a.a.dari) - urut(b.a.dari))) {
    p.y1 = kanan[p.a.ke].y + (isiKanan[p.a.ke] ?? 0);
    isiKanan[p.a.ke] = (isiKanan[p.a.ke] ?? 0) + p.h;
  }

  const x0 = xKiri + P.bilah;
  const x1 = xKanan;
  const cx = (x0 + x1) / 2;

  return {
    kiri: Object.values(kiri), kanan: Object.values(kanan), xKiri, xKanan,
    pita: pita.map(p => ({
      ...p,
      d: `M${x0} ${p.y0} C${cx} ${p.y0} ${cx} ${p.y1} ${x1} ${p.y1} L${x1} ${p.y1 + p.h} C${cx} ${p.y1 + p.h} ${cx} ${p.y0 + p.h} ${x0} ${p.y0 + p.h} Z`,
    })),
  };
});

/* ── sorot dan keterangan ── */
const sorot = ref<{ jenis: 'pita'; a: Alir } | { jenis: 'simpul'; kat: string; sisi: 'kiri' | 'kanan' } | null>(null);
const { tip, gaya, dariTitik, tutup } = useTip();

function redup(a: Alir): boolean {
  const s = sorot.value;
  if (!s) return false;
  if (s.jenis === 'pita') return s.a !== a;

  return (s.sisi === 'kiri' ? a.dari : a.ke) !== s.kat;
}

function arahPita(a: Alir, e: PointerEvent) {
  sorot.value = { jenis: 'pita', a };
  dariTitik(wadah.value, e.clientX, e.clientY);
}

function arahSimpul(kat: string, sisi: 'kiri' | 'kanan', e: PointerEvent) {
  sorot.value = { jenis: 'simpul', kat, sisi };
  dariTitik(wadah.value, e.clientX, e.clientY);
}

function lepas() {
  sorot.value = null;
  tutup();
}

const simpulSorot = computed(() => {
  const s = sorot.value;
  if (!s || s.jenis !== 'simpul') return null;
  const milik = aktifAlir.value.filter(a => (s.sisi === 'kiri' ? a.dari : a.ke) === s.kat);

  return { ...s, milik, tersamar: milik.some(a => a.n === null), jumlah: milik.reduce((t, a) => t + (a.n ?? 0), 0) };
});

const teks = (a: Alir) => (a.n === null ? `<${props.ambang}` : angka(a.n, 0));
const labelPita = (a: Alir) => `${a.dari} ke ${a.ke}: ${a.n === null ? `kurang dari ${props.ambang}` : a.n} pekerja, ${LABEL_ARAH[a.arah]}`;
const uid = useId();
</script>

<template>
  <div ref="wadah" class="relative">
    <p v-if="!aktifAlir.length" class="mh-kosong">Belum ada pekerja dengan dua pemeriksaan RAHMA yang dapat dibandingkan.</p>

    <svg v-else :viewBox="`0 0 ${L} ${T}`" class="w-full block" :style="{ height: T + 'px' }" role="img"
         aria-label="Aliran kategori RAHMA dari pemeriksaan sebelumnya ke pemeriksaan terakhir">
      <defs>
        <pattern :id="`arsir-${uid}`" width="6" height="6" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
          <rect width="6" height="6" fill="#A8A29E" fill-opacity=".25" />
          <line x1="0" y1="0" x2="0" y2="6" stroke="#78716C" stroke-width="2" stroke-opacity=".5" />
        </pattern>
      </defs>

      <text :x="tata.xKiri + P.bilah / 2" y="13" text-anchor="middle" font-size="10.5" font-weight="700" class="mh-g-teks">Sebelumnya</text>
      <text :x="tata.xKanan + P.bilah / 2" y="13" text-anchor="middle" font-size="10.5" font-weight="700" class="mh-g-teks">Terakhir</text>

      <path v-for="(p, i) in tata.pita" :key="i" :d="p.d"
            :fill="p.a.n === null ? `url(#arsir-${uid})` : WARNA_ARAH[p.a.arah]"
            :fill-opacity="redup(p.a) ? .08 : p.a.arah === 0 ? .34 : .42"
            class="ar-pita" tabindex="0" role="img" :aria-label="labelPita(p.a)"
            @pointermove="arahPita(p.a, $event)" @pointerleave="lepas" />

      <g v-for="s in tata.kiri" :key="'k' + s.kat" class="ar-simpul" @pointermove="arahSimpul(s.kat, 'kiri', $event)" @pointerleave="lepas">
        <rect :x="tata.xKiri" :y="s.y" :width="P.bilah" :height="s.h" rx="3" :fill="WARNA_RAHMA[s.kat]" />
        <text :x="tata.xKiri - 8" :y="s.y + s.h / 2 + 4" text-anchor="end" font-size="11" font-weight="800" class="mh-g-tinta">{{ s.kat }}</text>
        <text v-if="!s.tersamar && s.nilai > 0" :x="tata.xKiri - 8" :y="s.y + s.h / 2 + 16" text-anchor="end" font-size="10" class="mh-g-teks">{{ angka(s.nilai, 0) }}</text>
      </g>
      <g v-for="s in tata.kanan" :key="'n' + s.kat" class="ar-simpul" @pointermove="arahSimpul(s.kat, 'kanan', $event)" @pointerleave="lepas">
        <rect :x="tata.xKanan" :y="s.y" :width="P.bilah" :height="s.h" rx="3" :fill="WARNA_RAHMA[s.kat]" />
        <text :x="tata.xKanan + P.bilah + 8" :y="s.y + s.h / 2 + 4" font-size="11" font-weight="800" class="mh-g-tinta">{{ s.kat }}</text>
        <text v-if="!s.tersamar && s.nilai > 0" :x="tata.xKanan + P.bilah + 8" :y="s.y + s.h / 2 + 16" font-size="10" class="mh-g-teks">{{ angka(s.nilai, 0) }}</text>
      </g>
    </svg>

    <div v-if="tip.tampil && sorot" class="mh-tip" :style="gaya" role="status">
      <template v-if="sorot.jenis === 'pita'">
        <p><b>{{ sorot.a.dari }} → {{ sorot.a.ke }}</b></p>
        <p><b class="num">{{ teks(sorot.a) }}</b> pekerja · {{ LABEL_ARAH[sorot.a.arah] }}</p>
        <p v-if="sorot.a.n === null" class="redup">Disamarkan demi privasi; lebar pita bukan jumlahnya.</p>
      </template>
      <template v-else-if="simpulSorot">
        <p><b>{{ simpulSorot.kat }}</b> <span class="redup">· pemeriksaan {{ simpulSorot.sisi === 'kiri' ? 'sebelumnya' : 'terakhir' }}</span></p>
        <p v-if="!simpulSorot.tersamar"><b class="num">{{ angka(simpulSorot.jumlah, 0) }}</b> pekerja</p>
        <p v-else class="redup">Sebagian aliran disamarkan — total tidak ditampilkan.</p>
      </template>
    </div>

    <div v-if="aktifAlir.length" class="mh-legenda mt-2">
      <span><i :style="{ background: WARNA_ARAH[1], opacity: .6 }" />Memburuk</span>
      <span><i :style="{ background: WARNA_ARAH[-1], opacity: .6 }" />Membaik</span>
      <span><i :style="{ background: WARNA_ARAH[0], opacity: .6 }" />Tetap</span>
      <span><i class="mh-arsir" style="border: 1px solid #A8A29E" />Disamarkan (&lt;{{ ambang }})</span>
    </div>
  </div>
</template>

<style scoped>
.ar-pita { cursor: pointer; transition: fill-opacity .15s; outline: none; }
.ar-pita:focus-visible { stroke: #10262E; stroke-width: 1.5; }
.ar-simpul { cursor: default; }
:root[data-tema="gelap"] .ar-pita:focus-visible { stroke: #E8EFF2; }
</style>
