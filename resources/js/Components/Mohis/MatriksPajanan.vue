<script setup lang="ts">
/**
 * Matriks pajanan: SEG (baris) × agen (kolom), hasil ukur terakhir tiap
 * pasangan dalam persen NAB.
 *
 * Warna sel adalah KELASNYA — di bawah action level, action level
 * (50–100 % NAB), melampaui NAB — dan selalu bersama angkanya. Garis
 * kecil di kaki sel adalah riwayat rasionya: hasil terakhir yang aman
 * sesudah tiga hasil yang melampaui adalah cerita yang berbeda dari
 * hasil aman yang memang selalu aman.
 *
 * Kolom agen mengikuti URUTAN TETAP katalog, dan hanya agen yang pernah
 * diukur yang ditampilkan: kolom yang seluruhnya kosong hanya menambah
 * jarak antara pembaca dan angka yang dicarinya.
 */
import { computed, ref } from 'vue';
import { useTip } from './tip';
import { angkaNab, angkaUkur, persenNab as persen, PITA_KELAS, WARNA_KELAS } from '../../Pages/Mohis/bantu';
import { n as angka, tgl } from '../../energi';
import '../../Pages/Mohis/mohis.css';

type Ukur = { rasio: number | null; nilai: number | null; satuan: string | null; nab: number | null; tanggal: string | null;
  lokasi: string | null; n: number; maks: number | null; kelas: string | null; seri: { t: string | null; r: number | null }[] };
type Baris = { kunci: string; seg: string; departemen: string[]; pekerja: number; agen: Record<string, Ukur>; terburuk: number | null };

const props = withDefaults(defineProps<{ matriks: Baris[]; agen: string[]; labelKelas?: Record<string, string> }>(), { labelKelas: () => ({}) });
const emit = defineEmits<{ (e: 'pilih', seg: string, agen: string): void }>();

const kolom = computed(() => props.agen.filter(a => props.matriks.some(r => r.agen[a])));

const wadah = ref<HTMLElement | null>(null);
const { tip, gaya, dariElemen, tutup } = useTip();
const aktif = ref<{ r: Baris; a: string; u: Ukur } | null>(null);

function tinta(hex: string, a: number): string {
  const r = parseInt(hex.slice(1, 3), 16);
  const g = parseInt(hex.slice(3, 5), 16);
  const b = parseInt(hex.slice(5, 7), 16);

  return `rgba(${r}, ${g}, ${b}, ${a})`;
}

function gayaSel(u: Ukur) {
  const w = WARNA_KELAS[u.kelas ?? ''] ?? '#78716C';

  return { background: tinta(w, u.kelas === 'aman' ? 0.1 : 0.16), borderColor: tinta(w, 0.45) };
}


/** Garis kecil riwayat rasio dalam kotak 56×16; garis putus = NAB. */
function riwayat(u: Ukur): { d: string; nab: number } | null {
  const t = u.seri.filter(s => typeof s.r === 'number') as { t: string; r: number }[];
  if (t.length < 2) return null;
  const hi = Math.max(1.2, ...t.map(s => s.r));
  const yy = (r: number) => 15 - (r / hi) * 13;

  return {
    d: t.map((s, i) => `${i ? 'L' : 'M'}${((i / (t.length - 1)) * 54 + 1).toFixed(1)} ${yy(s.r).toFixed(1)}`).join(' '),
    nab: yy(1),
  };
}

function arahkan(r: Baris, a: string, e: Event) {
  const u = r.agen[a];
  if (!u) return;
  aktif.value = { r, a, u };
  dariElemen(wadah.value, e.currentTarget as Element);
}

function lepas() {
  aktif.value = null;
  tutup();
}
</script>

<template>
  <div ref="wadah" class="relative">
    <p v-if="!matriks.length" class="mh-kosong">Belum ada hasil ukur pajanan dengan SEG pada rentang ini.</p>
    <!-- data-tabel-tetap: matriks dibaca menurut baris DAN kolom; tabelPas.ts
         tidak boleh menumpuknya menjadi kartu. Di layar sempit ia digeser
         di dalam wadahnya sendiri. -->
    <div v-else class="overflow-x-auto">
      <table class="mp-tabel" data-tabel-tetap>
        <thead>
          <tr>
            <th class="mp-seg">SEG</th>
            <th v-for="a in kolom" :key="a">{{ a }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="r in matriks" :key="r.kunci">
            <th class="mp-seg" scope="row">
              <b>{{ r.seg }}</b>
              <small>{{ r.departemen.join(', ') || '—' }} · {{ angka(r.pekerja, 0) }} pekerja</small>
            </th>
            <td v-for="a in kolom" :key="a">
              <button v-if="r.agen[a]" type="button" class="mp-sel" :style="gayaSel(r.agen[a])"
                      :aria-label="`${r.seg}, ${a}: ${persen(r.agen[a].rasio)} NAB, ${labelKelas[r.agen[a].kelas ?? ''] ?? ''}`"
                      @pointerenter="arahkan(r, a, $event)" @pointerleave="lepas" @focus="arahkan(r, a, $event)" @blur="lepas"
                      @click="emit('pilih', r.seg, a)">
                <span class="mp-atas">
                  <b class="num">{{ persen(r.agen[a].rasio) }}</b>
                  <span class="mh-pita polos" :class="PITA_KELAS[r.agen[a].kelas ?? '']">{{ r.agen[a].kelas === 'lampau' ? '> NAB' : r.agen[a].kelas === 'waspada' ? 'AL' : 'aman' }}</span>
                </span>
                <svg v-if="riwayat(r.agen[a])" width="56" height="16" viewBox="0 0 56 16" class="mp-riwayat" aria-hidden="true">
                  <line x1="0" x2="56" :y1="riwayat(r.agen[a])!.nab" :y2="riwayat(r.agen[a])!.nab" class="mh-g-garis" stroke-width="1" stroke-dasharray="2 2" stroke-opacity=".6" />
                  <path :d="riwayat(r.agen[a])!.d" fill="none" class="mh-g-garis" stroke-width="1.5" stroke-linejoin="round" />
                </svg>
                <small v-else class="mp-satu">1 hasil ukur</small>
              </button>
              <span v-else class="mp-hampa" aria-label="Belum diukur">—</span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="tip.tampil && aktif" class="mh-tip" :style="gaya" role="status">
      <p><b>{{ aktif.r.seg }}</b> <span class="redup">· {{ aktif.a }}</span></p>
      <p class="mt-1"><b class="num">{{ angkaUkur(aktif.u.nilai) }}</b> {{ aktif.u.satuan }}
        <span class="redup">· NAB {{ angkaNab(aktif.u.nab) }} {{ aktif.u.satuan }}</span></p>
      <p>Rasio <b class="num">{{ persen(aktif.u.rasio) }}</b> NAB · {{ labelKelas[aktif.u.kelas ?? ''] ?? '—' }}</p>
      <p class="redup">{{ tgl(aktif.u.tanggal) }}<template v-if="aktif.u.lokasi"> · {{ aktif.u.lokasi }}</template></p>
      <p class="redup">{{ aktif.u.n }} hasil ukur · tertinggi {{ persen(aktif.u.maks) }}</p>
    </div>

    <div v-if="matriks.length" class="mh-legenda mt-3">
      <span v-for="k in ['aman', 'waspada', 'lampau']" :key="k"><i :style="{ background: WARNA_KELAS[k] }" />{{ labelKelas[k] ?? k }}</span>
      <span><i class="garis" style="background: repeating-linear-gradient(90deg, #78716C 0 2px, transparent 2px 4px)" />Garis putus = NAB pada riwayat</span>
    </div>
  </div>
</template>

<style scoped>
/* table-layout: fixed — delapan kolom agen sama lebar; peta panas dengan
   kolom selebar judulnya terbaca timpang. */
.mp-tabel { border-collapse: separate; border-spacing: 5px; width: 100%; min-width: 800px; table-layout: fixed; }
/* app.css memberi semua th `white-space: nowrap`. Pada kolom selebar tetap,
   judul dua kata ("Getaran seluruh tubuh") lalu menabrak judul tetangganya;
   di sini judul boleh turun baris. */
.mp-tabel th { white-space: normal; overflow-wrap: break-word; }
.mp-tabel thead th { font-size: 10.5px; font-weight: 800; color: #57534E; text-align: center; padding: 0 2px 2px; line-height: 1.2; vertical-align: bottom; }
.mp-seg { text-align: left !important; width: 136px; padding-right: 6px; vertical-align: middle; }
th.mp-seg b { display: block; font-size: 12px; font-weight: 800; color: #292524; }
th.mp-seg small { display: block; font-size: 10px; font-weight: 500; color: #78716C; line-height: 1.3; }
.mp-tabel td { padding: 0; }
.mp-sel { width: 100%; min-height: 56px; border-radius: 10px; border: 1.5px solid; padding: 6px 7px; display: flex; flex-direction: column; gap: 4px;
  text-align: left; transition: transform .15s, box-shadow .15s; }
.mp-sel:hover { transform: translateY(-1px); box-shadow: 0 8px 18px -12px rgba(16, 38, 46, .5); }
.mp-sel:focus-visible { outline: none; box-shadow: 0 0 0 2px #fff, 0 0 0 4px #0C6670; }
.mp-atas { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 2px 4px; }
.mp-atas b { font-size: 14px; font-weight: 900; color: #10262E; }
.mp-atas .mh-pita { font-size: 9.5px; padding: 1px 6px; }
.mp-satu { font-size: 9.5px; color: #78716C; }
.mp-hampa { display: grid; place-items: center; min-height: 56px; border-radius: 10px; border: 1.5px dashed #E7E5E4; color: #A8A29E; font-size: 12px; }
:root[data-tema="gelap"] .mp-tabel thead th { color: #B4BEC3; }
:root[data-tema="gelap"] th.mp-seg b { color: #D6DEE2; }
:root[data-tema="gelap"] th.mp-seg small, :root[data-tema="gelap"] .mp-satu { color: #93A3AA; }
:root[data-tema="gelap"] .mp-atas b { color: #F0F5F6; }
:root[data-tema="gelap"] .mp-hampa { border-color: #2E373C; color: #6B7A82; }
:root[data-tema="gelap"] .mp-sel:focus-visible { box-shadow: 0 0 0 2px #141F23, 0 0 0 4px #5CC8B8; }
</style>
