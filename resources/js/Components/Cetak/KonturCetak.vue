<script setup lang="ts">
/**
 * Motif kontur EQOHSEE untuk dokumen cetak.
 *
 * Garisnya sama dengan yang dipakai halaman masuk (kontur.ts): medan
 * ketinggian tambang terbuka, dengan garis indeks tiap kelipatan kelima
 * yang lebih tebal. Di sini ia menjadi latar kop dan seni kaki halaman.
 *
 * ── MENGAPA SVG ──
 *
 * Latar CSS dibuang peramban saat mencetak kecuali pengguna menyalakan
 * "Grafik latar". Bidang warna dan garis yang digambar di dalam SVG selalu
 * ikut tercetak, jadi kop gelap berhuruf putih tidak berubah menjadi huruf
 * putih di atas kertas putih.
 *
 * ── MENGAPA GARISNYA MEMUDAR ──
 *
 * Garis yang menutupi seluruh kop bersaing dengan judul di atasnya. Garisnya
 * pekat di satu sisi dan lenyap ke sisi lain (`memudar`), sehingga tulisan
 * duduk di sisi yang tenang. Warna garis dipasang lewat atribut SVG, bukan
 * kelas CSS, supaya ikut tercetak tanpa bergantung pada lembar gaya.
 */
import { computed, useId } from 'vue';
import { KONTUR, teras as bangunTeras } from '../../kontur';

const props = withDefaults(defineProps<{
  /** Bagian dari kanvas 1000 x 1000 yang tampil. Samakan rasionya dengan elemen. */
  viewBox?: string;
  /** Warna garis. */
  warna?: string;
  /** Warna bidang latar; kosong berarti hanya garis. */
  latar?: string | null;
  /** Kepekatan garis di sisi pekatnya, 0 sampai 1. */
  kekuatan?: number;
  /** Sisi yang pekat: garis melenyap menjauhi sisi ini. `null` berarti merata. */
  memudar?: 'kanan' | 'kiri' | 'atas' | 'bawah' | null;
  /** Tebal garis biasa dalam piksel; garis indeks 1,6 kali lipatnya. */
  tebal?: number;
  /**
   * Kepekatan bidang jenjang di antara garis (0 sampai 1); 0 berarti hanya garis.
   * Isiannya rata, tanpa gradasi: bidang yang ikut memudar menjadi kabut, bukan jenjang.
   */
  teras?: number;
}>(), {
  viewBox: '0 0 1000 1000',
  warna: '#A9CF5E',
  latar: null,
  kekuatan: 0.5,
  memudar: 'kanan',
  tebal: 1,
  teras: 0,
});

const id = useId();
const idGradasi = computed(() => `kontur-${id}`);

/** Dihitung hanya bila dipakai: kaki halaman tidak membayar penguraian jalur yang tidak digambarnya. */
const bidangTeras = computed(() => (props.teras > 0 ? bangunTeras() : []));

const kotak = computed(() => {
  const [x, y, w, h] = props.viewBox.split(/\s+/).map(Number);

  return { x, y, w, h };
});

/** Arah gradasi dalam koordinat kanvas. Sisi "dari" pekat, sisi "ke" nyaris lenyap. */
const arah = computed(() => {
  const { x, y, w, h } = kotak.value;

  switch (props.memudar) {
    case 'kanan': return { x1: x, y1: y, x2: x + w, y2: y };
    case 'kiri': return { x1: x + w, y1: y, x2: x, y2: y };
    case 'bawah': return { x1: x, y1: y, x2: x, y2: y + h };
    case 'atas': return { x1: x, y1: y + h, x2: x, y2: y };
    default: return null;
  }
});

const pekat = computed(() => props.kekuatan);
const tengah = computed(() => props.kekuatan * 0.55);
const lenyap = computed(() => props.kekuatan * 0.06);
</script>

<template>
  <svg :viewBox="viewBox" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false"
       xmlns="http://www.w3.org/2000/svg">
    <defs v-if="arah">
      <linearGradient :id="idGradasi" gradientUnits="userSpaceOnUse"
                      :x1="arah.x1" :y1="arah.y1" :x2="arah.x2" :y2="arah.y2">
        <stop offset="0" :stop-color="warna" :stop-opacity="pekat" />
        <stop offset="0.5" :stop-color="warna" :stop-opacity="tengah" />
        <stop offset="1" :stop-color="warna" :stop-opacity="lenyap" />
      </linearGradient>
    </defs>

    <rect v-if="latar" :x="kotak.x" :y="kotak.y" :width="kotak.w" :height="kotak.h" :fill="latar" />

    <g v-if="bidangTeras.length" :fill="warna" :fill-opacity="teras">
      <path v-for="(d, i) in bidangTeras" :key="`teras-${i}`" :d="d" />
    </g>

    <path v-for="(k, i) in KONTUR" :key="i" :d="k.d" fill="none"
          :stroke="arah ? `url(#${idGradasi})` : warna"
          :stroke-opacity="arah ? undefined : pekat"
          :stroke-width="k.indeks ? tebal * 1.6 : tebal"
          stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
  </svg>
</template>
