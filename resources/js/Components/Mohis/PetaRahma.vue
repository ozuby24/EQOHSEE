<script setup lang="ts">
/**
 * Matriks RAHMA 3×3 — tier JCS (mendatar) × tier sindrom metabolik
 * (tegak), sel kanan-atas paling berat.
 *
 * Warna sel adalah KATEGORI-nya (Low → Critical), bukan banyaknya
 * pekerja: matriks ini dibaca sebagai peta keadaan, dan sel yang
 * berganti warna menurut jumlahnya membuat "High" yang ramai tampak
 * lebih gawat daripada "Critical" yang sepi. Banyaknya dibaca dari
 * angka besar dan batang bagian di kaki sel.
 *
 * Sel yang DISAMARKAN (n = null, di bawah ambang supresi) diarsir dan
 * bertuliskan "<ambang" — tidak pernah nol, tidak pernah kosong.
 */
import { computed, ref } from 'vue';
import { useTip } from './tip';
import { PITA_RAHMA, SUMBU_X, SUMBU_X_KET, SUMBU_Y, SUMBU_Y_KET, WARNA_RAHMA } from '../../Pages/Mohis/bantu';
import { n as angka } from '../../energi';
import '../../Pages/Mohis/mohis.css';

type Sel = { x: number; y: number; produk: number; kategori: string; n?: number | null; saran?: string | null };

const props = withDefaults(defineProps<{
  sel: Sel[];
  ambang?: number;
  /** Jumlah yang dinilai — penyebut persen; null bila disamarkan. */
  total?: number | null;
  /** Sel yang ditonjolkan (hasil kalkulator, pemeriksaan terpilih). */
  sorot?: { x: number; y: number } | null;
  /** Tanpa hitungan: matriks acuan (kalkulator, profil). */
  acuan?: boolean;
}>(), { ambang: 5, total: null, sorot: null, acuan: false });

const emit = defineEmits<{ (e: 'pilih', s: Sel): void }>();

const wadah = ref<HTMLElement | null>(null);
const { tip, gaya, dariElemen, tutup } = useTip();
const aktif = ref<Sel | null>(null);

/** Baris dari atas: tier MetS 3 → 1; kolom tier JCS 1 → 3. */
const baris = computed(() => {
  const m = new Map<string, Sel>();
  for (const s of props.sel) m.set(`${s.y}-${s.x}`, s);

  return [3, 2, 1].map(y => ({ y, sel: [1, 2, 3].map(x => m.get(`${y}-${x}`) ?? null) }));
});

const maks = computed(() => Math.max(1, ...props.sel.map(s => (typeof s.n === 'number' ? s.n : 0))));

function warna(s: Sel): string {
  return WARNA_RAHMA[s.kategori] ?? '#78716C';
}

function tinta(hex: string, a: number): string {
  const r = parseInt(hex.slice(1, 3), 16);
  const g = parseInt(hex.slice(3, 5), 16);
  const b = parseInt(hex.slice(5, 7), 16);

  return `rgba(${r}, ${g}, ${b}, ${a})`;
}

const terpilih = (s: Sel) => !!props.sorot && props.sorot.x === s.x && props.sorot.y === s.y;

function gayaSel(s: Sel) {
  return {
    background: tinta(warna(s), props.acuan ? 0.16 : 0.12),
    borderColor: tinta(warna(s), terpilih(s) ? 1 : 0.38),
  };
}

function teksN(s: Sel): string {
  if (s.n === null) return `<${props.ambang}`;

  return angka(s.n ?? 0, 0);
}

function lebarJalur(s: Sel): string {
  if (typeof s.n !== 'number' || s.n <= 0) return '0%';

  return `${Math.max(4, (s.n / maks.value) * 100)}%`;
}

function persen(s: Sel): string | null {
  if (typeof s.n !== 'number' || !props.total) return null;

  return angka((s.n / props.total) * 100, 1) + '%';
}

function label(s: Sel): string {
  const bagian = [`${SUMBU_X[s.x]} × ${SUMBU_Y[s.y]}`, `produk ${s.produk}`, s.kategori];
  if (!props.acuan) bagian.push(s.n === null ? `kurang dari ${props.ambang} pekerja, disamarkan` : `${s.n ?? 0} pekerja`);

  return bagian.join(', ');
}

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
    <div class="pr-grid" :class="{ 'pr-acuan': acuan }" role="group"
         aria-label="Matriks RAHMA 3×3: tier JCS terhadap tier sindrom metabolik">
      <div class="pr-sumbu-y" aria-hidden="true"><span>Tier sindrom metabolik ↑</span></div>

      <template v-for="r in baris" :key="'y' + r.y">
        <div class="pr-label-y">
          <b>{{ SUMBU_Y[r.y] }}</b>
          <small>{{ SUMBU_Y_KET[r.y] }}</small>
        </div>
        <template v-for="(s, i) in r.sel" :key="`${r.y}-${i}`">
          <button v-if="s" type="button" class="pr-sel"
                  :class="{ 'mh-arsir': !acuan && s.n === null, sorot: terpilih(s) }"
                  :style="gayaSel(s)" :aria-label="label(s)" :aria-pressed="terpilih(s)"
                  @pointerenter="arahkan(s, $event)" @pointerleave="lepas"
                  @focus="arahkan(s, $event)" @blur="lepas" @click="emit('pilih', s)">
            <span class="pr-atas">
              <span class="mh-pita" :class="PITA_RAHMA[s.kategori]">{{ s.kategori }}</span>
              <span class="pr-produk num">{{ s.x }}×{{ s.y }}</span>
            </span>
            <b v-if="!acuan" class="pr-n num">{{ teksN(s) }}</b>
            <b v-else class="pr-n pr-n-acuan num">{{ s.produk }}</b>
            <span v-if="!acuan" class="pr-jalur" aria-hidden="true">
              <span :style="{ width: lebarJalur(s), background: warna(s) }" />
            </span>
          </button>
          <div v-else class="pr-sel pr-hampa" />
        </template>
      </template>

      <div class="pr-pojok" />
      <div v-for="x in [1, 2, 3]" :key="'x' + x" class="pr-label-x">
        <b>{{ SUMBU_X[x] }}</b>
        <small>{{ SUMBU_X_KET[x] }}</small>
      </div>
      <div class="pr-sumbu-x" aria-hidden="true">Tier Jakarta Cardiovascular Score →</div>
    </div>

    <div v-if="tip.tampil && aktif" class="mh-tip" :style="gaya" role="status">
      <p><b>{{ aktif.kategori }}</b> <span class="redup">· {{ aktif.x }} × {{ aktif.y }} = {{ aktif.produk }}</span></p>
      <p class="redup">{{ SUMBU_X[aktif.x] }} · {{ SUMBU_Y[aktif.y] }}</p>
      <p v-if="!acuan" class="mt-1">
        <template v-if="aktif.n === null"><b>&lt;{{ ambang }}</b> pekerja — disamarkan demi privasi</template>
        <template v-else><b class="num">{{ angka(aktif.n ?? 0, 0) }}</b> pekerja<template v-if="persen(aktif)"> · {{ persen(aktif) }} dari yang dinilai</template></template>
      </p>
      <p v-if="aktif.saran" class="mt-1">{{ aktif.saran }}</p>
    </div>
  </div>
</template>

<style scoped>
.pr-grid { display: grid; grid-template-columns: 20px minmax(86px, 1.1fr) repeat(3, minmax(0, 1fr)); gap: 6px; align-items: stretch; }
.pr-sumbu-y { grid-column: 1; grid-row: 1 / span 3; display: flex; align-items: center; justify-content: center; }
.pr-sumbu-y span { writing-mode: vertical-rl; transform: rotate(180deg); font-size: 10.5px; font-weight: 700; color: #78716C; white-space: nowrap; }
.pr-pojok { grid-column: 1 / span 2; }
.pr-sumbu-x { grid-column: 3 / span 3; text-align: center; font-size: 10.5px; font-weight: 700; color: #78716C; }
.pr-label-y { display: flex; flex-direction: column; justify-content: center; padding-right: 4px; min-width: 0; }
.pr-label-y b, .pr-label-x b { font-size: 11.5px; font-weight: 800; color: #292524; line-height: 1.25; }
.pr-label-y small, .pr-label-x small { font-size: 10px; color: #78716C; line-height: 1.3; }
.pr-label-x { display: flex; flex-direction: column; align-items: center; text-align: center; padding-top: 2px; min-width: 0; }
.pr-sel { position: relative; min-height: 88px; border-radius: 12px; border: 1.5px solid; padding: 8px 9px 10px; display: flex; flex-direction: column;
  justify-content: space-between; text-align: left; transition: transform .15s, box-shadow .15s; min-width: 0; }
.pr-hampa { border-style: dashed; border-color: #E7E5E4; }
.pr-acuan .pr-sel { min-height: 64px; }
.pr-sel:hover { transform: translateY(-1px); box-shadow: 0 8px 18px -12px rgba(16, 38, 46, .5); }
.pr-sel:focus-visible { outline: none; box-shadow: 0 0 0 2px #fff, 0 0 0 4px #0C6670; }
.pr-sel.sorot { box-shadow: 0 0 0 2px #fff, 0 0 0 4px #10262E; }
.pr-atas { display: flex; align-items: center; justify-content: space-between; gap: 4px; flex-wrap: wrap; }
.pr-produk { font-size: 10px; font-weight: 800; color: #78716C; }
.pr-n { font-size: 24px; font-weight: 900; color: #10262E; letter-spacing: -.02em; line-height: 1.1; margin-top: 6px; }
.pr-n-acuan { font-size: 18px; }
.pr-jalur { display: block; height: 4px; border-radius: 4px; background: rgba(120, 113, 108, .16); margin-top: 6px; overflow: hidden; }
.pr-jalur span { display: block; height: 100%; border-radius: 4px; }
@media (max-width: 480px) {
  .pr-grid { grid-template-columns: 16px minmax(64px, .9fr) repeat(3, minmax(0, 1fr)); gap: 4px; }
  .pr-n { font-size: 19px; }
  .pr-sel { min-height: 72px; padding: 6px; }
}
:root[data-tema="gelap"] .pr-label-y b, :root[data-tema="gelap"] .pr-label-x b { color: #D6DEE2; }
:root[data-tema="gelap"] .pr-label-y small, :root[data-tema="gelap"] .pr-label-x small,
:root[data-tema="gelap"] .pr-sumbu-y span, :root[data-tema="gelap"] .pr-sumbu-x, :root[data-tema="gelap"] .pr-produk { color: #93A3AA; }
:root[data-tema="gelap"] .pr-n { color: #F0F5F6; }
:root[data-tema="gelap"] .pr-hampa { border-color: #2E373C; }
:root[data-tema="gelap"] .pr-sel.sorot { box-shadow: 0 0 0 2px #141F23, 0 0 0 4px #E8EFF2; }
:root[data-tema="gelap"] .pr-sel:focus-visible { box-shadow: 0 0 0 2px #141F23, 0 0 0 4px #5CC8B8; }
</style>
