<script setup lang="ts">
/**
 * Prevalensi lima indikator per departemen — tabel panas.
 *
 * SATU rona (teal merek), makin pekat makin tinggi. Skalanya SATU untuk
 * seluruh tabel, bukan per kolom: sel yang sama pekatnya berarti
 * persen yang sama, di kolom mana pun ia berada. Skala per kolom akan
 * membuat 12 % perokok terlihat segawat 60 % IMT ≥ 25 — dan pembaca
 * membaca kepekatan sebelum membaca angkanya.
 *
 * Angkanya selalu tertulis di sel. Departemen yang diperiksanya di bawah
 * ambang disamarkan SEBARIS — diarsir, tanpa satu angka pun — dan selalu
 * di dasar tabel, ke mana pun pengurutan diarahkan. Sel "—" berarti
 * indikatornya belum pernah terukur di departemen itu; itu bukan nol.
 *
 * Klik judul kolom untuk mengurutkan.
 */
import { computed, ref } from 'vue';
import { useTip } from './tip';
import { batasBulat } from '../../Grafik/warna';
import { n as angka } from '../../energi';
import '../../Pages/Mohis/mohis.css';

type Kunci = 'risiko' | 'mets' | 'obesitas' | 'hipertensi' | 'perokok';
type Baris = { departemen: string; n: number | null; disupresi: boolean } & Record<Kunci, number | null>;

const props = withDefaults(defineProps<{ baris: Baris[]; ambang?: number }>(), { ambang: 5 });

const INDIKATOR: { k: Kunci; l: string; ket: string }[] = [
  { k: 'risiko', l: 'RAHMA High+', ket: 'Kategori RAHMA High atau Critical pada pemeriksaan terakhir' },
  { k: 'mets', l: 'Sindrom metabolik', ket: 'Memenuhi ≥ 3 kriteria sindrom metabolik' },
  { k: 'obesitas', l: 'IMT ≥ 25', ket: 'Indeks massa tubuh ≥ 25 kg/m² (batas obesitas Asia-Pasifik)' },
  { k: 'hipertensi', l: 'Hipertensi', ket: 'TD ≥ 140/90 mmHg atau sedang dalam terapi antihipertensi' },
  { k: 'perokok', l: 'Perokok aktif', ket: 'Status merokok aktif saat pemeriksaan' },
];

type Urut = Kunci | 'departemen' | 'n';
const urut = ref<Urut>('risiko');
const turun = ref(true);

function aturUrut(k: Urut) {
  if (urut.value === k) turun.value = !turun.value;
  else {
    urut.value = k;
    turun.value = k !== 'departemen';
  }
}

const tampil = computed(() => {
  const k = urut.value;
  const arah = turun.value ? -1 : 1;
  const terbuka = props.baris.filter(b => !b.disupresi).slice().sort((a, b) => {
    if (k === 'departemen') return arah * a.departemen.localeCompare(b.departemen, 'id');
    const va = a[k];
    const vb = b[k];
    // Yang tidak berangka selalu di bawah yang berangka, ke mana pun arahnya.
    if (va === null && vb === null) return a.departemen.localeCompare(b.departemen, 'id');
    if (va === null) return 1;
    if (vb === null) return -1;

    return arah * (va - vb) || a.departemen.localeCompare(b.departemen, 'id');
  });

  return [...terbuka, ...props.baris.filter(b => b.disupresi)];
});

const batas = computed(() => {
  const v = props.baris.flatMap(b => INDIKATOR.map(i => b[i.k])).filter((x): x is number => typeof x === 'number');

  return Math.min(100, batasBulat(Math.max(10, ...v)));
});

/** Kepekatan 0,07–0,85 — sel paling pucat tetap terlihat sebagai sel berisi. */
const pekat = (v: number) => 0.07 + 0.78 * Math.min(1, v / batas.value);
const gayaSel = (v: number | null) => (v === null ? {} : { background: `rgba(19, 128, 107, ${pekat(v).toFixed(3)})` });

const wadah = ref<HTMLElement | null>(null);
const { tip, gaya, dariElemen, tutup } = useTip();
const aktif = ref<{ b: Baris; i: (typeof INDIKATOR)[number] } | null>(null);

function arahkan(b: Baris, i: (typeof INDIKATOR)[number], e: Event) {
  aktif.value = { b, i };
  dariElemen(wadah.value, e.currentTarget as Element);
}
function lepas() {
  aktif.value = null;
  tutup();
}

const labelSel = (b: Baris, i: (typeof INDIKATOR)[number]) => (b.disupresi
  ? `${b.departemen}, ${i.l}: disamarkan`
  : `${b.departemen}, ${i.l}: ${b[i.k] === null ? 'belum terukur' : angka(b[i.k], 1) + ' persen'}`);
</script>

<template>
  <div ref="wadah" class="relative">
    <p v-if="!baris.length" class="mh-kosong">Belum ada departemen dengan pekerja yang diperiksa.</p>
    <template v-else>
      <!-- data-tabel-tetap: peta panas. Ditumpuk menjadi kartu, warnanya dibuang
           dan angka putih di sel terpekat lenyap di atas kartu putih. -->
      <div class="overflow-x-auto">
        <table class="pd-tabel" data-tabel-tetap>
          <thead>
            <tr>
              <th class="pd-dept" :aria-sort="urut === 'departemen' ? (turun ? 'descending' : 'ascending') : 'none'">
                <button type="button" @click="aturUrut('departemen')">Departemen<span class="pd-panah" :class="{ aktif: urut === 'departemen' }">{{ urut === 'departemen' && !turun ? '▲' : '▼' }}</span></button>
              </th>
              <th class="text-right" :aria-sort="urut === 'n' ? (turun ? 'descending' : 'ascending') : 'none'">
                <button type="button" @click="aturUrut('n')">Diperiksa<span class="pd-panah" :class="{ aktif: urut === 'n' }">{{ urut === 'n' && !turun ? '▲' : '▼' }}</span></button>
              </th>
              <th v-for="i in INDIKATOR" :key="i.k" :title="i.ket" :aria-sort="urut === i.k ? (turun ? 'descending' : 'ascending') : 'none'">
                <button type="button" @click="aturUrut(i.k)">{{ i.l }}<span class="pd-panah" :class="{ aktif: urut === i.k }">{{ urut === i.k && !turun ? '▲' : '▼' }}</span></button>
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="b in tampil" :key="b.departemen" :class="{ 'pd-samar': b.disupresi }">
              <th scope="row" class="pd-dept">{{ b.departemen }}</th>
              <td class="text-right num pd-n">{{ b.disupresi ? `<${ambang}` : angka(b.n, 0) }}</td>
              <td v-for="i in INDIKATOR" :key="i.k" class="pd-sel" :class="{ 'mh-arsir': b.disupresi, 'pd-hampa': !b.disupresi && b[i.k] === null, 'pd-pekat': !b.disupresi && b[i.k] !== null && pekat(b[i.k]!) >= 0.5 }"
                  :style="b.disupresi ? {} : gayaSel(b[i.k])" tabindex="0" :aria-label="labelSel(b, i)"
                  @pointerenter="arahkan(b, i, $event)" @pointerleave="lepas" @focus="arahkan(b, i, $event)" @blur="lepas">
                <template v-if="b.disupresi">·</template>
                <template v-else-if="b[i.k] === null">—</template>
                <template v-else>{{ angka(b[i.k], 1) }}%</template>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="tip.tampil && aktif" class="mh-tip" :style="gaya" role="status">
        <p><b>{{ aktif.b.departemen }}</b></p>
        <template v-if="aktif.b.disupresi">
          <p>Kurang dari {{ ambang }} pekerja diperiksa.</p>
          <p class="redup">Seluruh baris disamarkan demi privasi.</p>
        </template>
        <template v-else>
          <p>{{ aktif.i.l }}: <b class="num">{{ aktif.b[aktif.i.k] === null ? '—' : angka(aktif.b[aktif.i.k], 1) + '%' }}</b></p>
          <p class="redup">{{ aktif.i.ket }}</p>
          <p class="redup">{{ angka(aktif.b.n, 0) }} pekerja diperiksa · persen dari yang indikatornya terukur</p>
        </template>
      </div>

      <div class="mh-legenda mt-3 items-center">
        <span>
          <span class="pd-skala" aria-hidden="true" />
          <span class="num">0% — {{ angka(batas, 0) }}%</span>
        </span>
        <span><i class="mh-arsir" style="border: 1px solid #A8A29E" />Disamarkan (&lt;{{ ambang }} diperiksa)</span>
        <span>— belum terukur</span>
      </div>
    </template>
  </div>
</template>

<style scoped>
.pd-tabel { width: 100%; min-width: 620px; border-collapse: separate; border-spacing: 4px; font-size: 12px; }
.pd-tabel thead th { font-size: 10.5px; font-weight: 800; color: #57534E; padding: 0 4px 2px; white-space: nowrap; text-align: center; }
.pd-tabel thead th.text-right { text-align: right; }
.pd-tabel thead th button { font: inherit; color: inherit; display: inline-flex; align-items: center; gap: 3px; border-radius: 6px; padding: 3px 4px; min-height: 26px; }
.pd-tabel thead th button:hover { background: #F5F5F4; }
.pd-tabel thead th button:focus-visible { outline: 2px solid #0C6670; outline-offset: 1px; }
.pd-panah { font-size: 8px; opacity: .3; }
.pd-panah.aktif { opacity: 1; color: #0C6670; }
.pd-dept { text-align: left !important; font-weight: 800; color: #292524; padding: 0 10px 0 2px; white-space: nowrap; max-width: 200px; overflow: hidden; text-overflow: ellipsis; }
tbody .pd-dept { font-size: 12px; }
.pd-n { color: #57534E; padding: 0 12px 0 4px; font-weight: 700; }
.pd-sel { text-align: center; font-weight: 800; color: #10262E; padding: 9px 6px; min-width: 86px; border-radius: 8px;
  font-variant-numeric: tabular-nums; cursor: default; outline: none; transition: box-shadow .15s; }
.pd-sel:hover, .pd-sel:focus-visible { box-shadow: inset 0 0 0 2px #0C6670; }
.pd-sel.pd-pekat { color: #fff; }
.pd-sel.pd-hampa { color: #A8A29E; background: transparent; box-shadow: inset 0 0 0 1px #E7E5E4; }
.pd-samar .pd-dept, .pd-samar .pd-n { color: #8A847F; }
.pd-samar .pd-sel { color: #A8A29E; }
.pd-skala { display: inline-block; width: 96px; height: 10px; border-radius: 3px; vertical-align: middle;
  background: linear-gradient(90deg, rgba(19, 128, 107, .07), rgba(19, 128, 107, .85)); }

:root[data-tema="gelap"] .pd-tabel thead th { color: #B4BEC3; }
:root[data-tema="gelap"] .pd-tabel thead th button:hover { background: #1A2428; }
:root[data-tema="gelap"] .pd-panah.aktif { color: #8DE0D2; }
:root[data-tema="gelap"] .pd-dept { color: #D6DEE2; }
:root[data-tema="gelap"] .pd-n { color: #93A3AA; }
:root[data-tema="gelap"] .pd-sel { color: #E8EDEF; }
:root[data-tema="gelap"] .pd-sel:hover, :root[data-tema="gelap"] .pd-sel:focus-visible { box-shadow: inset 0 0 0 2px #5CC8B8; }
:root[data-tema="gelap"] .pd-sel.pd-hampa { color: #6B7A82; box-shadow: inset 0 0 0 1px #2E373C; }
:root[data-tema="gelap"] .pd-samar .pd-dept, :root[data-tema="gelap"] .pd-samar .pd-n, :root[data-tema="gelap"] .pd-samar .pd-sel { color: #6B7A82; }
</style>
