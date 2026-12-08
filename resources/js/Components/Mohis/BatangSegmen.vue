<script setup lang="ts">
/**
 * Satu batang 100 % yang dibagi menjadi ruas — mis. status kelayakan
 * kerja: Fit, Fit dengan pembatasan, Unfit sementara, Unfit, dan yang
 * belum berkeputusan.
 *
 * Angkanya TIDAK ditulis di dalam ruas: warna keadaan seperti kuning
 * dan jingga tidak memberi kontras yang cukup untuk tulisan putih kecil.
 * Angkanya ada di daftar di bawah batang, satu baris per ruas, dan di
 * keterangan saat ruasnya dihover atau difokus.
 *
 * Ruas yang DISAMARKAN (n = null) diarsir dengan lebar tetap yang kecil
 * — lebarnya bukan jumlahnya, dan bila ada satu saja ruas tersamar,
 * persen tidak dicetak sama sekali: penyebutnya tidak diketahui.
 */
import { computed, ref } from 'vue';
import { useTip } from './tip';
import { n as angka } from '../../energi';
import '../../Pages/Mohis/mohis.css';

type Segmen = { kunci: string; label: string; n: number | null; warna: string; ket?: string | null };

const props = withDefaults(defineProps<{ segmen: Segmen[]; ambang?: number; tebal?: number; satuan?: string; daftar?: boolean }>(),
  { ambang: 5, tebal: 26, satuan: 'pekerja', daftar: true });
const emit = defineEmits<{ (e: 'pilih', kunci: string): void }>();

/** Lebar tetap ruas tersamar, dalam persen lebar batang. */
const NOMINAL = 6;

const adaSamar = computed(() => props.segmen.some(s => s.n === null));
const jumlah = computed(() => props.segmen.reduce((t, s) => t + (s.n ?? 0), 0));
const kosong = computed(() => !adaSamar.value && jumlah.value === 0);

const ruas = computed(() => {
  const samar = props.segmen.filter(s => s.n === null).length;
  const sisa = 100 - samar * NOMINAL;

  return props.segmen
    .filter(s => s.n === null || s.n > 0)
    .map(s => ({ ...s, lebar: s.n === null ? NOMINAL : (jumlah.value > 0 ? (s.n / jumlah.value) * sisa : 0) }));
});

const persen = (s: Segmen) => (adaSamar.value || s.n === null || jumlah.value === 0 ? null : (s.n / jumlah.value) * 100);
const teksN = (s: Segmen) => (s.n === null ? `<${props.ambang}` : angka(s.n, 0));

const wadah = ref<HTMLElement | null>(null);
const { tip, gaya, dariElemen, tutup } = useTip();
const aktif = ref<Segmen | null>(null);

function arahkan(s: Segmen, e: Event) {
  aktif.value = s;
  dariElemen(wadah.value, e.currentTarget as Element);
}
function lepas() {
  aktif.value = null;
  tutup();
}

const label = (s: Segmen) => `${s.label}: ${s.n === null ? `kurang dari ${props.ambang}` : s.n} ${props.satuan}`
  + (persen(s) === null ? '' : `, ${angka(persen(s), 1)} persen`);
</script>

<template>
  <div ref="wadah" class="relative">
    <p v-if="kosong" class="mh-kosong">Belum ada data.</p>
    <template v-else>
      <div class="bs-batang" :style="{ height: tebal + 'px' }" role="group" aria-label="Sebaran">
        <button v-for="s in ruas" :key="s.kunci" type="button" class="bs-ruas" :class="{ 'mh-arsir': s.n === null }"
                :style="{ width: s.lebar + '%', background: s.n === null ? undefined : s.warna }" :aria-label="label(s)"
                @pointerenter="arahkan(s, $event)" @pointerleave="lepas" @focus="arahkan(s, $event)" @blur="lepas" @click="emit('pilih', s.kunci)" />
      </div>

      <div v-if="tip.tampil && aktif" class="mh-tip" :style="gaya" role="status">
        <p><b>{{ aktif.label }}</b></p>
        <p><b class="num">{{ teksN(aktif) }}</b> {{ satuan }}<template v-if="persen(aktif) !== null"> · <b class="num">{{ angka(persen(aktif), 1) }}%</b></template></p>
        <p v-if="aktif.ket" class="redup">{{ aktif.ket }}</p>
        <p v-if="aktif.n === null" class="redup">Disamarkan demi privasi; lebar ruas bukan jumlahnya.</p>
      </div>

      <ul v-if="daftar" class="bs-daftar mt-3">
        <li v-for="s in segmen" :key="s.kunci">
          <i :class="{ 'mh-arsir': s.n === null }" :style="{ background: s.n === null ? undefined : s.warna }" />
          <span class="bs-nama">{{ s.label }}</span>
          <b class="num">{{ teksN(s) }}</b>
          <span class="bs-persen num">{{ persen(s) === null ? '' : angka(persen(s), 1) + '%' }}</span>
        </li>
      </ul>
      <p v-if="adaSamar" class="mh-petunjuk mt-2">Ruas berarsir disamarkan (&lt;{{ ambang }}); lebarnya tidak berskala, dan persen tidak dicetak.</p>
    </template>
  </div>
</template>

<style scoped>
.bs-batang { display: flex; width: 100%; border-radius: 9px; overflow: hidden; gap: 2px; background: #F5F5F4; }
.bs-ruas { height: 100%; min-width: 4px; transition: filter .15s, opacity .15s; outline: none; }
.bs-ruas:hover { filter: brightness(1.08) saturate(1.05); }
.bs-ruas:focus-visible { box-shadow: inset 0 0 0 2px #10262E; }
.bs-ruas.mh-arsir { background-color: #E7E5E4; }
.bs-daftar { display: grid; gap: 4px; font-size: 12px; }
.bs-daftar li { display: grid; grid-template-columns: 12px minmax(0, 1fr) auto 48px; align-items: center; gap: 8px; }
.bs-daftar i { width: 12px; height: 12px; border-radius: 3px; display: inline-block; }
.bs-daftar i.mh-arsir { border: 1px solid #A8A29E; }
.bs-nama { color: #44403C; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.bs-daftar b { font-weight: 800; color: #10262E; text-align: right; }
.bs-persen { color: #78716C; font-size: 11px; text-align: right; }
:root[data-tema="gelap"] .bs-batang { background: #1A2428; }
:root[data-tema="gelap"] .bs-ruas.mh-arsir { background-color: #26343A; }
:root[data-tema="gelap"] .bs-ruas:focus-visible { box-shadow: inset 0 0 0 2px #E8EFF2; }
:root[data-tema="gelap"] .bs-nama { color: #C8D3D7; }
:root[data-tema="gelap"] .bs-daftar b { color: #E8EDEF; }
:root[data-tema="gelap"] .bs-persen { color: #93A3AA; }
</style>
