<script setup lang="ts">
/*
  Peta kavling PROPERTIA bergaya Google Earth.

  Batas kavling dari KMZ/KML/GeoJSON surveyor digambar di atas citra
  satelit dan medan 3D, berwarna status terkini (Tersedia hijau, Booking
  kuning, dst.). Setiap kavling diberi marka "A-01 · 90 m²" — luas yang
  dihitung dari poligonnya, bukan dari data penjualan — begitu peta cukup
  dekat untuk membacanya.

  Pola pemuatannya sama dengan peta MERANTI (Components/Meranti/
  PetaSatelit.vue): MapLibre dan pekerjanya dimuat saat peta tampak,
  ubin hanya dari host config/meranti.php, gaya disusun di sini tanpa
  server huruf. Karena tidak ada huruf peta, marka luasnya elemen HTML
  yang ditambatkan ke titik tengah tiap kavling — isinya lewat
  textContent, sebab nama placemark datang dari berkas unggahan.
*/
import { onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import type { LngLatLike, Map as PetaMaplibre, MapGeoJSONFeature, Marker, Popup } from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';
import { n, rp } from '../../energi';
import { zoomTersedia } from '../../iklan/kanvas';

export type Geometri =
  | { type: 'Polygon'; coordinates: number[][][] }
  | { type: 'LineString'; coordinates: number[][] }
  | { type: 'Point'; coordinates: number[] };

export type FiturKavling = {
  id: number; nama: string; kategori: string; kavling: string | null; status: string | null; luas: number | null;
  tipe?: string | null; harga?: number | null; luas_tanah?: number | null; selisih?: number | null; tersambung?: boolean;
  progres?: number | null; geometri: Geometri;
};
export type UbinPeta = { satelit: string; label: string | null; medan: string | null; atribusi: string; atribusiMedan: string | null; zoomMaks: number };

const props = withDefaults(defineProps<{
  fitur: FiturKavling[]; ubin: UbinPeta; warnaStatus: Record<string, string>; warnaKategori: Record<string, string>;
  tinggi?: number; terpilih?: number | null; ambangSelisih?: number;
}>(), { tinggi: 620, terpilih: null, ambangSelisih: 3 });
const emit = defineEmits<{ (e: 'pilih', id: number): void; (e: 'gagal', alasan: string): void }>();

const INDONESIA: [number, number] = [117.5, -2.2];
const MIRING = 55;
const LEBIH_TINGGI = 1.4;

const wadah = ref<HTMLDivElement | null>(null);
const peta = shallowRef<PetaMaplibre | null>(null);
let ml: typeof import('maplibre-gl') | null = null;
const siap = ref(false);
const tigaD = ref(false);
const label = ref(false);
const marka = ref(true);
const markaTampak = ref(false);
const citraGagal = ref(false);
let ubinMasuk = 0;
let galatUbin = 0;
let popup: Popup | null = null;
let sorotId: number | null = null;
let pengawas: ReturnType<typeof setTimeout> | null = null;
let pengamat: IntersectionObserver | null = null;
let penanda: { m: Marker; el: HTMLDivElement; cincin: number[][]; umum: boolean }[] = [];
/** Zoom citra terdalam di lokasi ini; di atasnya ubin zoom ini diperbesar, bukan diganti ubin abu "data belum tersedia". */
let zoomCitra = props.ubin.zoomMaks;
const geraknya = () => !window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

function warna(f: FiturKavling): string {
  if (f.kategori === 'Kavling') return (f.status && props.warnaStatus[f.status]) || '#94A3B8';
  return props.warnaKategori[f.kategori] ?? props.warnaKategori.Lainnya ?? '#E879F9';
}

function koleksi() {
  return {
    type: 'FeatureCollection' as const,
    features: props.fitur.map(f => ({
      type: 'Feature' as const, id: f.id, geometry: f.geometri,
      properties: { id: f.id, kategori: f.kategori, warna: warna(f) },
    })),
  };
}

type Batas = [[number, number], [number, number]];
function batas(daftar: FiturKavling[]): Batas | null {
  let x0 = Infinity, y0 = Infinity, x1 = -Infinity, y1 = -Infinity;
  const titik = (p: number[]) => { x0 = Math.min(x0, p[0]); x1 = Math.max(x1, p[0]); y0 = Math.min(y0, p[1]); y1 = Math.max(y1, p[1]); };
  for (const f of daftar) {
    const g = f.geometri;
    if (g.type === 'Point') titik(g.coordinates);
    else if (g.type === 'LineString') g.coordinates.forEach(titik);
    else g.coordinates.forEach(r => r.forEach(titik));
  }
  return Number.isFinite(x0) ? [[x0, y0], [x1, y1]] : null;
}

/** Titik tengah cincin luar — tempat marka. */
function pusat(g: Geometri): [number, number] | null {
  if (g.type === 'Point') return [g.coordinates[0], g.coordinates[1]];
  const titik = g.type === 'Polygon' ? g.coordinates[0].slice(0, -1) : g.coordinates;
  if (!titik.length) return null;
  return [titik.reduce((a, t) => a + t[0], 0) / titik.length, titik.reduce((a, t) => a + t[1], 0) / titik.length];
}

/* Gaya disusun di sini: tidak ada server gaya, huruf, atau sprite luar yang perlu diizinkan CSP. */
// eslint-disable-next-line @typescript-eslint/no-explicit-any
function gaya(): any {
  const u = props.ubin;
  const sorot = ['boolean', ['feature-state', 'sorot'], false];
  const bidang = ['all', ['==', ['geometry-type'], 'Polygon'], ['!=', ['get', 'kategori'], 'Batas Kawasan']];
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  const sumber: Record<string, any> = {
    satelit: { type: 'raster', tiles: [u.satelit], tileSize: 256, maxzoom: zoomCitra, attribution: u.atribusi },
    fitur: { type: 'geojson', data: koleksi(), promoteId: 'id' },
  };
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  const lapisan: any[] = [{ id: 'satelit', type: 'raster', source: 'satelit', paint: { 'raster-fade-duration': 250 } }];
  if (u.medan) sumber.medan = { type: 'raster-dem', tiles: [u.medan], tileSize: 256, maxzoom: 15, encoding: 'terrarium', attribution: u.atribusiMedan ?? undefined };
  lapisan.push(
    { id: 'kawasan', type: 'line', source: 'fitur', filter: ['==', ['get', 'kategori'], 'Batas Kawasan'], layout: { 'line-join': 'round' },
      paint: { 'line-color': '#FFFFFF', 'line-width': 2.6, 'line-dasharray': [3, 2] } },
    { id: 'fitur-isi', type: 'fill', source: 'fitur', filter: bidang,
      paint: { 'fill-color': ['get', 'warna'], 'fill-opacity': ['case', sorot, 0.82, ['==', ['get', 'kategori'], 'Jalan'], 0.5, 0.58] } },
    { id: 'fitur-garis', type: 'line', source: 'fitur', filter: ['all', ['!=', ['geometry-type'], 'Point'], ['!=', ['get', 'kategori'], 'Batas Kawasan']],
      layout: { 'line-join': 'round' }, paint: { 'line-color': ['case', sorot, '#FFFFFF', 'rgba(255,255,255,0.85)'], 'line-width': ['case', sorot, 3.2, 1.1] } },
    { id: 'fitur-titik', type: 'circle', source: 'fitur', filter: ['==', ['geometry-type'], 'Point'],
      paint: { 'circle-radius': 8, 'circle-color': ['get', 'warna'], 'circle-stroke-color': '#0F172A', 'circle-stroke-width': 2 } },
  );
  if (u.label) {
    sumber.label = { type: 'raster', tiles: [u.label], tileSize: 256, maxzoom: Math.min(u.zoomMaks, zoomCitra + 1) };
    lapisan.push({ id: 'label', type: 'raster', source: 'label', layout: { visibility: label.value ? 'visible' : 'none' } });
  }

  return {
    version: 8,
    projection: { type: 'globe' },
    sky: { 'sky-color': '#0B2545', 'horizon-color': '#A7C7E7', 'fog-color': '#FFFFFF', 'sky-horizon-blend': 0.55, 'horizon-fog-blend': 0.6,
      'fog-ground-blend': 0.35, 'atmosphere-blend': ['interpolate', ['linear'], ['zoom'], 0, 1, 6, 1, 10, 0] },
    sources: sumber,
    layers: lapisan,
  };
}

function terbang(awal = false) {
  const m = peta.value;
  if (!m) return;
  const kav = props.fitur.filter(f => f.kategori !== 'Batas Kawasan');
  const b = batas(kav.length ? kav : props.fitur);
  const lama = geraknya() ? (awal ? 5200 : 1600) : 0;
  if (!b) { m.flyTo({ center: INDONESIA, zoom: 4, duration: lama, essential: true }); return; }
  m.fitBounds(b, { padding: 56, pitch: tigaD.value ? MIRING : 0, bearing: 0, maxZoom: 18.6, duration: lama, essential: true });
}

function aturSorot(id: number | null) {
  const m = peta.value;
  if (!m || !siap.value) return;
  if (sorotId !== null) m.setFeatureState({ source: 'fitur', id: sorotId }, { sorot: false });
  sorotId = id;
  if (id !== null) m.setFeatureState({ source: 'fitur', id }, { sorot: true });
}

function baris(induk: HTMLElement, kiri: string, kanan: string, kelas = '') {
  const p = document.createElement('p');
  if (kelas) p.className = kelas;
  const b = document.createElement('b');
  b.textContent = kiri;
  p.append(b, document.createTextNode(' ' + kanan));
  induk.append(p);
}

function bukaPopup(f: FiturKavling, lokasi: LngLatLike) {
  const m = peta.value;
  if (!m || !ml) return;
  const isi = document.createElement('div');
  isi.className = 'pk-popup';
  const judul = document.createElement('p');
  judul.className = 'pk-popup-judul';
  const titik = document.createElement('i');
  titik.style.background = warna(f);
  judul.append(titik, document.createTextNode(f.kavling || f.nama));
  isi.append(judul);
  const sub = document.createElement('p');
  sub.className = 'pk-popup-sub';
  sub.textContent = f.kategori === 'Kavling' ? [f.status ?? 'Belum tersambung ke data kavling', f.tipe].filter(Boolean).join(' · ') : f.kategori;
  isi.append(sub);
  if (f.luas) baris(isi, 'Luas terukur', `${n(f.luas, 0)} m²`);
  if (f.luas_tanah) baris(isi, 'Luas di data', `${n(f.luas_tanah, 0)} m²`);
  if (f.selisih !== null && f.selisih !== undefined && Math.abs(f.selisih) > props.ambangSelisih) {
    baris(isi, 'Selisih', `${f.selisih > 0 ? '+' : ''}${n(f.selisih, 1)}% — cek ukuran surveyor`, 'pk-popup-awas');
  }
  if (f.harga) baris(isi, 'Harga', rp(f.harga));
  if (f.kategori === 'Kavling' && !f.tersambung) baris(isi, 'Placemark', `"${f.nama}" belum cocok dengan kode kavling mana pun`, 'pk-popup-awas');
  popup?.remove();
  popup = new ml.Popup({ closeButton: true, maxWidth: '280px', offset: 10 }).setLngLat(lokasi).setDOMContent(isi).addTo(m);
}

function pasangMarka(m: PetaMaplibre) {
  if (!ml) return;
  penanda.forEach(p => p.m.remove());
  penanda = [];
  for (const f of props.fitur) {
    if (!['Kavling', 'Taman', 'Fasum'].includes(f.kategori) || f.geometri.type !== 'Polygon') continue;
    const t = pusat(f.geometri);
    if (!t) continue;
    const el = document.createElement('div');
    el.className = `pk-marka${f.kategori === 'Kavling' ? '' : ' pk-marka-umum'}`;
    const kode = document.createElement('b');
    kode.textContent = f.kategori === 'Kavling' ? (f.kavling || f.nama) : f.nama;
    el.append(kode);
    if (f.luas) {
      const luas = document.createElement('span');
      luas.textContent = `${n(f.luas, 0)} m²`;
      el.append(luas);
    }
    penanda.push({ m: new ml.Marker({ element: el, anchor: 'center' }).setLngLat(t).addTo(m), el, cincin: f.geometri.coordinates[0], umum: f.kategori !== 'Kavling' });
  }
  segarkanMarka();
}

/*
  Marka menyesuaikan ukuran kavlingnya di layar, bukan angka zoom:
  kavling 6 m dan kavling 15 m tidak pernah sama besar pada zoom yang
  sama. Sisi terpendek poligon (piksel) menentukan apakah marka tampil
  utuh (kode + luas), kode saja, atau disembunyikan supaya tidak menimpa
  kavling di sebelahnya.
*/
let bingkaiMarka = 0;
function segarkanMarka() {
  if (bingkaiMarka) return;
  bingkaiMarka = requestAnimationFrame(() => {
    bingkaiMarka = 0;
    const m = peta.value;
    const ukur = penanda.map((p) => {
      if (!m) return 0;
      const titik = p.cincin.map(c => m.project(c as [number, number]));
      let pendek = Infinity;
      for (let i = 0; i < titik.length - 1; i++) pendek = Math.min(pendek, Math.hypot(titik[i + 1].x - titik[i].x, titik[i + 1].y - titik[i].y));
      return pendek;
    });
    /* Kode kavling tampil serempak menurut ukuran kavling yang umum (median):
       satu kavling hook yang lebih lebar tidak tampil sendirian berlabel. */
    const kav = ukur.filter((_, i) => !penanda[i].umum).sort((a, b) => a - b);
    const median = kav.length ? kav[Math.floor(kav.length / 2)] : 0;
    const modeKav = median >= 58 ? 'utuh' : median >= 30 ? 'kode' : '';
    let ada = false;
    penanda.forEach((p, i) => {
      const mode = !m || !marka.value ? '' : p.umum ? (ukur[i] >= 96 ? 'utuh' : ukur[i] >= 64 ? 'kode' : '') : (ukur[i] >= 22 ? modeKav : '');
      if (mode) { p.el.dataset.ukuran = mode; p.el.style.display = 'flex'; if (!p.umum) ada = true; } else p.el.style.display = 'none';
    });
    markaTampak.value = ada;
  });
}

function pasangInteraksi(m: PetaMaplibre) {
  for (const lapis of ['fitur-isi', 'fitur-titik']) {
    m.on('click', lapis, (e) => {
      const g = e.features?.[0] as MapGeoJSONFeature | undefined;
      const f = props.fitur.find(x => x.id === Number(g?.properties.id));
      if (!f) return;
      aturSorot(f.id);
      bukaPopup(f, e.lngLat);
      emit('pilih', f.id);
    });
    m.on('mouseenter', lapis, () => { m.getCanvas().style.cursor = 'pointer'; });
    m.on('mouseleave', lapis, () => { m.getCanvas().style.cursor = ''; });
  }
  for (const e of ['zoom', 'rotate', 'pitch'] as const) m.on(e, segarkanMarka);
}

function fokus(id: number) {
  const m = peta.value;
  const f = props.fitur.find(x => x.id === id);
  if (!m || !f) return;
  const b = batas([f]);
  if (!b) return;
  aturSorot(id);
  const lama = geraknya() ? 1600 : 0;
  m.fitBounds(b, { padding: 140, pitch: tigaD.value ? MIRING : 0, bearing: m.getBearing(), maxZoom: 19.4, duration: lama, essential: true });
  const t = pusat(f.geometri);
  if (t) bukaPopup(f, t);
}

function aturTigaD(nyala: boolean) {
  tigaD.value = nyala;
  const m = peta.value;
  if (!m || !props.ubin.medan) return;
  m.setTerrain(nyala ? { source: 'medan', exaggeration: LEBIH_TINGGI } : null);
  m.easeTo({ pitch: nyala ? MIRING : 0, bearing: nyala ? (m.getBearing() || -20) : 0, duration: geraknya() ? 900 : 0 });
}

function aturLabel(nyala: boolean) {
  label.value = nyala;
  if (peta.value?.getLayer('label')) peta.value.setLayoutProperty('label', 'visibility', nyala ? 'visible' : 'none');
}

function aturMarka(nyala: boolean) {
  marka.value = nyala;
  segarkanMarka();
}

onMounted(() => {
  if (!wadah.value) return;
  if (typeof IntersectionObserver === 'undefined') { void pasang(); return; }
  pengamat = new IntersectionObserver((entri) => {
    if (entri.some(x => x.isIntersecting)) { pengamat?.disconnect(); pengamat = null; void pasang(); }
  }, { rootMargin: '240px' });
  pengamat.observe(wadah.value);
});

async function pasang() {
  try {
    const [modul, pekerja] = await Promise.all([import('maplibre-gl'), import('maplibre-gl/dist/maplibre-gl-worker.mjs?url')]);
    ml = modul;
    ml.setWorkerUrl(new URL(pekerja.default, window.location.href).href);
    if (!wadah.value) return;

    const b = batas(props.fitur);
    const tengah: [number, number] = b ? [(b[0][0] + b[1][0]) / 2, (b[0][1] + b[1][1]) / 2] : INDONESIA;
    if (b) zoomCitra = await Promise.race([zoomTersedia(props.ubin.satelit, tengah[0], tengah[1], props.ubin.zoomMaks),
      new Promise<number>(r => setTimeout(() => r(props.ubin.zoomMaks), 4000))]);
    if (!wadah.value) return;
    const m = new ml.Map({
      container: wadah.value, style: gaya(), center: tengah, zoom: geraknya() ? 1.4 : 16, pitch: 0, maxPitch: 78,
      maxZoom: Math.max(props.ubin.zoomMaks + 2.5, 20), attributionControl: { compact: true },
    });
    peta.value = m;

    m.addControl(new ml.NavigationControl({ visualizePitch: true }), 'top-right');
    m.addControl(new ml.GlobeControl(), 'top-right');
    m.addControl(new ml.FullscreenControl(), 'top-right');
    m.addControl(new ml.ScaleControl({ unit: 'metric', maxWidth: 120 }), 'bottom-left');

    m.on('data', (e) => {
      if (e.dataType === 'source' && 'sourceId' in e && e.sourceId === 'satelit' && 'tile' in e && e.tile) { ubinMasuk++; citraGagal.value = false; }
    });
    m.on('error', (e) => {
      if ('sourceId' in e && e.sourceId === 'satelit' && ++galatUbin >= 4 && ubinMasuk === 0) citraGagal.value = true;
    });
    m.on('load', () => {
      siap.value = true;
      pasangInteraksi(m);
      pasangMarka(m);
      if (props.terpilih !== null) aturSorot(props.terpilih);
      terbang(true);
      segarkanMarka();
    });
    pengawas = setTimeout(() => { if (ubinMasuk === 0) citraGagal.value = true; }, 15000);
  } catch {
    emit('gagal', 'Peramban ini tidak dapat menggambar peta 3D (WebGL tidak tersedia) — memakai denah.');
  }
}

onBeforeUnmount(() => {
  pengamat?.disconnect();
  if (pengawas) clearTimeout(pengawas);
  popup?.remove();
  penanda.forEach(p => p.m.remove());
  if (bingkaiMarka) cancelAnimationFrame(bingkaiMarka);
  peta.value?.remove();
  peta.value = null;
});

watch(() => props.fitur, () => {
  const m = peta.value;
  const s = m?.getSource('fitur') as { setData?: (d: unknown) => void } | undefined;
  s?.setData?.(koleksi());
  if (m && siap.value) pasangMarka(m);
});
watch(() => props.terpilih, (id) => { if (id !== null && id !== sorotId) fokus(id); });

defineExpose({ fokus, terbang });
</script>

<template>
  <div class="pk" :style="{ height: `${tinggi}px` }">
    <div ref="wadah" class="pk-peta" role="region" :aria-label="`Peta satelit ${fitur.length} fitur kavling`" />

    <div class="pk-kendali">
      <button v-if="ubin.medan" type="button" :class="{ aktif: tigaD }" :aria-pressed="tigaD" @click="aturTigaD(!tigaD)">3D</button>
      <button type="button" :class="{ aktif: marka }" :aria-pressed="marka" title="Kode dan luas tiap kavling" @click="aturMarka(!marka)">Marka luas</button>
      <button v-if="ubin.label" type="button" :class="{ aktif: label }" :aria-pressed="label" @click="aturLabel(!label)">Nama tempat</button>
      <button type="button" title="Terbang ke seluruh kavling" @click="terbang()">Kawasan</button>
    </div>
    <p v-if="siap && marka && !markaTampak" class="pk-petunjuk">Perbesar peta untuk melihat kode dan luas tiap kavling</p>

    <div v-if="!siap" class="pk-muat"><span class="pk-putar" />Memuat peta satelit…</div>

    <div v-if="citraGagal" class="pk-catatan" role="status">
      <span>Citra satelit tidak termuat — jaringan mungkin tertutup.</span>
      <button type="button" @click="emit('gagal', 'Citra satelit tidak termuat — memakai denah.')">Pakai denah</button>
    </div>
  </div>
</template>

<style scoped>
.pk { position: relative; border-radius: 16px; overflow: hidden; background: #0B2545; }
.pk-peta { position: absolute; inset: 0; }
.pk-kendali { position: absolute; top: 10px; left: 10px; z-index: 2; display: flex; flex-wrap: wrap; gap: 4px; padding: 3px; border-radius: 11px; background: rgba(6, 22, 42, .66); backdrop-filter: blur(6px); max-width: calc(100% - 70px); }
.pk-kendali button { padding: 5px 11px; border-radius: 8px; font-size: 11.5px; font-weight: 800; color: #E2ECF7; }
.pk-kendali button.aktif { background: #fff; color: #031D40; }
.pk-petunjuk { position: absolute; left: 50%; bottom: 64px; transform: translateX(-50%); z-index: 2; padding: 6px 12px; border-radius: 999px; background: rgba(6, 22, 42, .72);
  color: #E2ECF7; font-size: 11.5px; font-weight: 700; white-space: nowrap; pointer-events: none; }
.pk-muat { position: absolute; inset: 0; z-index: 3; display: flex; align-items: center; justify-content: center; gap: 10px; color: #DDE7F0; font-size: 12.5px; font-weight: 700;
  background: radial-gradient(circle at 50% 45%, #163a63 0%, #0B2545 60%, #06162a 100%); }
.pk-putar { width: 18px; height: 18px; border-radius: 999px; border: 2px solid rgba(255, 255, 255, .25); border-top-color: #8FE3BE; animation: pk-putar 1s linear infinite; }
@keyframes pk-putar { to { transform: rotate(360deg); } }
.pk-catatan { position: absolute; left: 10px; right: 10px; bottom: 34px; z-index: 2; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px;
  padding: 8px 12px; border-radius: 12px; background: rgba(255, 255, 255, .95); color: #7A5D0B; font-size: 12px; font-weight: 700; }
.pk-catatan button { padding: 4px 10px; border-radius: 8px; background: #031D40; color: #fff; font-size: 11.5px; font-weight: 800; }

/* Marka kode & luas — elemen HTML di atas peta; tampil utuh, kode saja, atau tersembunyi menurut ukuran kavlingnya di layar. */
:deep(.pk-marka) { display: none; flex-direction: column; align-items: center; pointer-events: none; line-height: 1.05; text-align: center;
  color: #fff; text-shadow: 0 1px 2px rgba(0, 0, 0, .85), 0 0 6px rgba(0, 0, 0, .55); font-family: 'Inter Tajam', Inter, sans-serif; }
:deep(.pk-marka[data-ukuran="kode"] span) { display: none; }
:deep(.pk-marka[data-ukuran="kode"] b) { font-size: 9.5px; }
:deep(.pk-marka b) { font-size: 11px; font-weight: 900; letter-spacing: .01em; }
:deep(.pk-marka span) { font-size: 9.5px; font-weight: 700; opacity: .92; }
:deep(.pk-marka-umum b) { font-size: 10.5px; font-weight: 800; }
:deep(.pk-popup) { font-size: 12px; color: #334155; min-width: 180px; }
:deep(.pk-popup-judul) { display: flex; align-items: center; gap: 7px; font-size: 14px; font-weight: 900; color: #031D40; }
:deep(.pk-popup-judul i) { width: 11px; height: 11px; border-radius: 3px; flex: none; }
:deep(.pk-popup-sub) { color: #64748B; font-size: 11.5px; margin: 1px 0 6px; }
:deep(.pk-popup p b) { color: #0F172A; }
:deep(.pk-popup-awas) { color: #B45309; }
:deep(.maplibregl-ctrl-attrib) { font-size: 10px; }
@media (prefers-reduced-motion: reduce) { .pk-putar { animation: none; } }
</style>
