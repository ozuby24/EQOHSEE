<script setup lang="ts">
/*
  Denah kavling tanpa internet — poligon yang sama dengan peta satelit,
  digambar sebagai SVG. Dipakai saat citra satelit dimatikan, tidak
  termuat (jaringan proyek tertutup), atau peramban tidak punya WebGL.

  Proyeksinya ekuirektangular (bujur dikali cos lintang): pada skala satu
  kawasan perumahan bedanya dengan Mercator tidak terlihat, dan bentuk
  kavlingnya tetap persegi.
*/
import { computed } from 'vue';
import { n } from '../../energi';
import type { FiturKavling } from './PetaKavling.vue';

const props = withDefaults(defineProps<{
  fitur: FiturKavling[]; warnaStatus: Record<string, string>; warnaKategori: Record<string, string>;
  terpilih?: number | null; tinggi?: number;
}>(), { terpilih: null, tinggi: 620 });
const emit = defineEmits<{ (e: 'pilih', id: number): void }>();

const LEBAR = 1000;

const bingkai = computed(() => {
  let x0 = Infinity, y0 = Infinity, x1 = -Infinity, y1 = -Infinity;
  const semua: number[][] = [];
  for (const f of props.fitur) {
    const g = f.geometri;
    if (g.type === 'Point') semua.push(g.coordinates);
    else if (g.type === 'LineString') semua.push(...g.coordinates);
    else semua.push(...g.coordinates[0]);
  }
  for (const p of semua) { x0 = Math.min(x0, p[0]); x1 = Math.max(x1, p[0]); y0 = Math.min(y0, p[1]); y1 = Math.max(y1, p[1]); }
  if (!Number.isFinite(x0)) return null;
  const kx = Math.cos(((y0 + y1) / 2) * Math.PI / 180);
  const lebar = Math.max((x1 - x0) * kx, 1e-9);
  const tinggi = Math.max(y1 - y0, 1e-9);
  const tepi = 24;
  const skala = (LEBAR - tepi * 2) / lebar;
  const tinggiSvg = Math.round(tinggi * skala + tepi * 2);
  return { x0, y1, kx, skala, tepi, tinggiSvg };
});

function xy(p: number[]): [number, number] {
  const b = bingkai.value!;
  return [b.tepi + (p[0] - b.x0) * b.kx * b.skala, b.tepi + (b.y1 - p[1]) * b.skala];
}

const warna = (f: FiturKavling) => f.kategori === 'Kavling' ? ((f.status && props.warnaStatus[f.status]) || '#94A3B8') : (props.warnaKategori[f.kategori] ?? '#E879F9');

const bentuk = computed(() => {
  if (!bingkai.value) return [];
  const urut = ['Batas Kawasan', 'Jalan', 'Taman', 'Fasum', 'Lainnya', 'Kavling', 'Gerbang'];
  return [...props.fitur].sort((a, b) => urut.indexOf(a.kategori) - urut.indexOf(b.kategori)).map((f) => {
    const g = f.geometri;
    if (g.type === 'Point') { const [x, y] = xy(g.coordinates); return { f, titik: [x, y] as [number, number], d: '', pusat: [x, y] as [number, number], lebar: 0 }; }
    const cincin = g.type === 'Polygon' ? g.coordinates[0] : g.coordinates;
    const p = cincin.map(xy);
    const d = 'M' + p.map(([x, y]) => `${x.toFixed(1)},${y.toFixed(1)}`).join('L') + (g.type === 'Polygon' ? 'Z' : '');
    const xs = p.map(t => t[0]); const ys = p.map(t => t[1]);
    const pusat: [number, number] = [xs.reduce((a, v) => a + v, 0) / xs.length, ys.reduce((a, v) => a + v, 0) / ys.length];
    return { f, titik: null, d, pusat, lebar: Math.min(Math.max(...xs) - Math.min(...xs), Math.max(...ys) - Math.min(...ys)) };
  });
});
</script>

<template>
  <div class="dk" :style="{ maxHeight: `${tinggi}px` }">
    <svg v-if="bingkai" :viewBox="`0 0 ${LEBAR} ${bingkai.tinggiSvg}`" role="img" :aria-label="`Denah ${fitur.length} fitur kavling`">
      <rect x="0" y="0" :width="LEBAR" :height="bingkai.tinggiSvg" fill="#EEF2EA" />
      <template v-for="b in bentuk" :key="b.f.id">
        <circle v-if="b.titik" :cx="b.titik[0]" :cy="b.titik[1]" r="7" :fill="warna(b.f)" stroke="#0F172A" stroke-width="2" />
        <path v-else-if="b.f.kategori === 'Batas Kawasan'" :d="b.d" fill="none" stroke="#475569" stroke-width="2" stroke-dasharray="8 6" />
        <path v-else :d="b.d" :fill="warna(b.f)" :fill-opacity="b.f.kategori === 'Jalan' ? 0.9 : 0.72"
              :stroke="terpilih === b.f.id ? '#031D40' : '#FFFFFF'" :stroke-width="terpilih === b.f.id ? 3 : 1"
              class="dk-bidang" @click="emit('pilih', b.f.id)">
          <title>{{ b.f.kavling || b.f.nama }}{{ b.f.luas ? ` · ${n(b.f.luas, 0)} m²` : '' }}</title>
        </path>
        <text v-if="!b.titik && b.f.kategori === 'Kavling' && b.lebar >= 18" :x="b.pusat[0]" :y="b.pusat[1]" class="dk-marka" text-anchor="middle">
          <tspan :x="b.pusat[0]" dy="-1">{{ b.f.kavling || b.f.nama }}</tspan>
          <tspan v-if="b.f.luas && b.lebar >= 26" :x="b.pusat[0]" dy="11" class="dk-luas">{{ n(b.f.luas, 0) }} m²</tspan>
        </text>
        <text v-else-if="!b.titik && ['Taman', 'Fasum'].includes(b.f.kategori) && b.lebar >= 40" :x="b.pusat[0]" :y="b.pusat[1]" class="dk-umum" text-anchor="middle">{{ b.f.nama }}</text>
      </template>
    </svg>
    <p v-else class="py-16 text-center text-[13px] text-stone-400">Belum ada geometri untuk digambar.</p>
  </div>
</template>

<style scoped>
.dk { overflow: auto; border-radius: 16px; border: 1px solid #E2E8F0; background: #EEF2EA; }
.dk svg { display: block; width: 100%; height: auto; }
.dk-bidang { cursor: pointer; transition: fill-opacity .12s; }
.dk-bidang:hover { fill-opacity: .9; }
.dk-marka { font: 800 9.5px 'Inter Tajam', Inter, sans-serif; fill: #0F172A; pointer-events: none; }
.dk-luas { font-weight: 600; font-size: 8px; fill: #1E293B; }
.dk-umum { font: 700 11px 'Inter Tajam', Inter, sans-serif; fill: #0F3D2E; pointer-events: none; }
:root[data-tema="gelap"] .dk { border-color: #2E373C; }
</style>
