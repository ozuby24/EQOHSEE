<script setup lang="ts">
/**
 * Peta risiko KDIGO: kategori eGFR (G1–G5, tegak) × albuminuria
 * (A1–A3, mendatar), dari pemeriksaan terakhir tiap pekerja.
 *
 * Warna sel mengikuti RISIKO KDIGO-nya — hijau, kuning, jingga, merah —
 * sama dengan peta di pedoman yang dibaca dokter, sehingga tidak ada
 * yang perlu dipelajari ulang. Angka di dalam sel adalah banyaknya
 * pekerja; sel yang disamarkan diarsir dengan tulisan "<ambang".
 */
import { computed, ref } from 'vue';
import { useTip } from './tip';
import { KEADAAN } from '../../Grafik/warna';
import { n as angka } from '../../energi';
import '../../Pages/Mohis/mohis.css';

type Sel = { g: number; a: number; label_g: string; label_a: string; risiko: number; n: number | null };

const props = withDefaults(defineProps<{ sel: Sel[]; ambang?: number; total?: number | null }>(), { ambang: 5, total: null });

const WARNA_RISIKO: Record<number, string> = { 1: KEADAAN.baik, 2: KEADAAN.ingat, 3: KEADAAN.serius, 4: KEADAAN.gawat };
const LABEL_RISIKO: Record<number, string> = { 1: 'Risiko rendah', 2: 'Risiko sedang', 3: 'Risiko tinggi', 4: 'Risiko sangat tinggi' };
const RENTANG_G = ['', '≥ 90', '60–89', '45–59', '30–44', '15–29', '< 15'];
const RENTANG_A = ['', '< 30 mg/g', '30–300 mg/g', '> 300 mg/g'];
const NAMA_A = ['', 'Normal–ringan', 'Sedang', 'Berat'];

const baris = computed(() => {
  const m = new Map<string, Sel>();
  for (const s of props.sel) m.set(`${s.g}-${s.a}`, s);

  return [1, 2, 3, 4, 5, 6].map(g => ({ g, label: props.sel.find(s => s.g === g)?.label_g ?? '', sel: [1, 2, 3].map(a => m.get(`${g}-${a}`) ?? null) }));
});

const wadah = ref<HTMLElement | null>(null);
const { tip, gaya, dariElemen, tutup } = useTip();
const aktif = ref<Sel | null>(null);

function tinta(hex: string, a: number): string {
  const r = parseInt(hex.slice(1, 3), 16);
  const g = parseInt(hex.slice(3, 5), 16);
  const b = parseInt(hex.slice(5, 7), 16);

  return `rgba(${r}, ${g}, ${b}, ${a})`;
}

function gayaSel(s: Sel) {
  const w = WARNA_RISIKO[s.risiko] ?? '#78716C';
  const ada = typeof s.n === 'number' && s.n > 0;

  return { background: tinta(w, ada ? 0.2 : 0.07), borderColor: tinta(w, ada ? 0.55 : 0.22) };
}

const teks = (s: Sel) => (s.n === null ? `<${props.ambang}` : angka(s.n, 0));

function arahkan(s: Sel, e: Event) {
  aktif.value = s;
  dariElemen(wadah.value, e.currentTarget as Element);
}

function lepas() {
  aktif.value = null;
  tutup();
}
</script>

<template>
  <div ref="wadah" class="relative">
    <div class="kd-grid" role="group" aria-label="Peta risiko KDIGO: kategori eGFR terhadap albuminuria">
      <div class="kd-pojok">eGFR<br><small>mL/mnt/1,73 m²</small></div>
      <div v-for="a in [1, 2, 3]" :key="'a' + a" class="kd-kepala">
        <b>A{{ a }}</b><small>{{ NAMA_A[a] }} · {{ RENTANG_A[a] }}</small>
      </div>

      <template v-for="r in baris" :key="'g' + r.g">
        <div class="kd-label"><b>{{ r.label }}</b><small>{{ RENTANG_G[r.g] }}</small></div>
        <template v-for="(s, i) in r.sel" :key="`${r.g}-${i}`">
          <button v-if="s" type="button" class="kd-sel" :class="{ 'mh-arsir': s.n === null }" :style="gayaSel(s)"
                  :aria-label="`${s.label_g} ${s.label_a}, ${LABEL_RISIKO[s.risiko]}, ${s.n === null ? 'kurang dari ' + ambang : s.n} pekerja`"
                  @pointerenter="arahkan(s, $event)" @pointerleave="lepas" @focus="arahkan(s, $event)" @blur="lepas">
            <b class="num" :class="{ 'kd-nol': s.n === 0 }">{{ teks(s) }}</b>
          </button>
          <div v-else class="kd-sel" />
        </template>
      </template>
    </div>

    <div v-if="tip.tampil && aktif" class="mh-tip" :style="gaya" role="status">
      <p><b>{{ aktif.label_g }} · {{ aktif.label_a }}</b></p>
      <p class="redup">eGFR {{ RENTANG_G[aktif.g] }} · uACR {{ RENTANG_A[aktif.a] }}</p>
      <p class="mt-1">{{ LABEL_RISIKO[aktif.risiko] }}</p>
      <p>
        <template v-if="aktif.n === null"><b>&lt;{{ ambang }}</b> pekerja — disamarkan</template>
        <template v-else><b class="num">{{ angka(aktif.n, 0) }}</b> pekerja<template v-if="total"> · {{ angka(aktif.n / total * 100, 1) }}%</template></template>
      </p>
    </div>

    <div class="mh-legenda mt-3">
      <span v-for="r in [1, 2, 3, 4]" :key="r"><i :style="{ background: WARNA_RISIKO[r] }" />{{ LABEL_RISIKO[r] }}</span>
    </div>
  </div>
</template>

<style scoped>
.kd-grid { display: grid; grid-template-columns: minmax(78px, .9fr) repeat(3, minmax(0, 1fr)); gap: 4px; }
.kd-pojok { font-size: 10.5px; font-weight: 800; color: #57534E; line-height: 1.2; align-self: end; padding-bottom: 2px; }
.kd-pojok small { font-weight: 600; color: #78716C; font-size: 9.5px; }
.kd-kepala { text-align: center; display: flex; flex-direction: column; justify-content: flex-end; padding-bottom: 2px; }
.kd-kepala b, .kd-label b { font-size: 11.5px; font-weight: 800; color: #292524; }
.kd-kepala small, .kd-label small { font-size: 9.5px; color: #78716C; line-height: 1.25; }
.kd-label { display: flex; flex-direction: column; justify-content: center; }
.kd-sel { min-height: 34px; border-radius: 8px; border: 1.5px solid #E7E5E4; display: grid; place-items: center; transition: transform .15s; }
button.kd-sel:hover { transform: scale(1.03); }
button.kd-sel:focus-visible { outline: none; box-shadow: 0 0 0 2px #fff, 0 0 0 4px #0C6670; }
.kd-sel b { font-size: 14px; font-weight: 900; color: #10262E; }
.kd-sel b.kd-nol { color: #A8A29E; font-weight: 700; }
:root[data-tema="gelap"] .kd-pojok { color: #B4BEC3; }
:root[data-tema="gelap"] .kd-kepala b, :root[data-tema="gelap"] .kd-label b { color: #D6DEE2; }
:root[data-tema="gelap"] .kd-pojok small, :root[data-tema="gelap"] .kd-kepala small, :root[data-tema="gelap"] .kd-label small { color: #93A3AA; }
:root[data-tema="gelap"] .kd-sel { border-color: #2E373C; }
:root[data-tema="gelap"] .kd-sel b { color: #F0F5F6; }
:root[data-tema="gelap"] .kd-sel b.kd-nol { color: #6B7A82; }
:root[data-tema="gelap"] button.kd-sel:focus-visible { box-shadow: 0 0 0 2px #141F23, 0 0 0 4px #5CC8B8; }
</style>
