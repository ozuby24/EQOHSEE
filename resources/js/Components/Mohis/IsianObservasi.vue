<script setup lang="ts">
/**
 * Formulir observasi MOHIS per kelompok — dipakai Input Pemeriksaan dan
 * Kalkulator Skor, supaya keduanya menerima isian dengan cara yang sama
 * persis.
 *
 * Setiap angka diketik bersama satuannya; satuan selain satuan baku
 * dikonversi server dan angka aslinya tetap tersimpan. Peringatan
 * rentang di sini hanya pratinjau — server tetap penentunya, dan hanya
 * memeriksa satuan baku (batas dalam satuan lain dihitung server).
 *
 * Audiometri digambar sebagai kisi telinga × frekuensi: empat belas
 * kotak berjajar seperti di lembar audiogram, bukan empat belas baris.
 */
import { computed } from 'vue';
import Ikon from '../Energi/Ikon.vue';
import { n } from '../../energi';
import { angkaIsian, type KamusObservasi } from '../../Pages/Mohis/bantu';
import '../../Pages/Mohis/mohis.css';

const props = withDefaults(defineProps<{
  kamus: KamusObservasi[];
  /** Objek reaktif milik halaman: { KODE: { nilai, satuan } }. Diisi langsung. */
  obs: Record<string, { nilai: string; satuan: string }>;
  /** Galat server per kode observasi. */
  galat?: Record<string, string>;
  /** Berapa kelompok pertama yang terbuka sejak awal. */
  bukaAwal?: number;
}>(), { galat: () => ({}), bukaAwal: 4 });

const FREK = [500, 1000, 2000, 3000, 4000, 6000, 8000];
const kisi = (k: string) => /^AUD_[KL]_\d+$/.test(k);

const grup = computed(() => {
  const peta = new Map<string, KamusObservasi[]>();
  for (const k of props.kamus) {
    if (kisi(k.kode)) continue;
    if (!peta.has(k.g)) peta.set(k.g, []);
    peta.get(k.g)!.push(k);
  }

  return [...peta.entries()].map(([g, isi]) => ({ g, isi }));
});
const terisi = (g: string) => props.kamus.filter(k => k.g === g && (props.obs[k.kode]?.nilai ?? '').trim() !== '').length;
const IKON_GRUP: Record<string, string> = { 'Tanda vital': 'heart-pulse', Antropometri: 'ruler', Riwayat: 'clipboard-list', Laboratorium: 'flask-conical',
  Kelelahan: 'hourglass', Spirometri: 'wind', Audiometri: 'ear' };

function peringatan(k: KamusObservasi): string | null {
  const o = props.obs[k.kode];
  if (!o || k.opsi || o.nilai.trim() === '') return null;
  const v = angkaIsian(o.nilai);
  if (v === null) return 'Bukan angka';
  if (o.satuan && o.satuan !== k.satuan[0]) return null;
  if (k.bulat && !Number.isInteger(v)) return 'Harus bilangan bulat';
  if (k.min !== null && k.maks !== null && (v < k.min || v > k.maks)) return `Di luar ${k.min}–${k.maks} ${k.satuan[0]}`;

  return null;
}

const tinggiCm = computed(() => {
  const o = props.obs.TINGGI;
  const v = o ? angkaIsian(o.nilai) : null;
  if (v === null) return null;

  return o.satuan === 'm' ? v * 100 : v;
});
const imt = computed(() => {
  const b = props.obs.BERAT ? angkaIsian(props.obs.BERAT.nilai) : null;
  const t = tinggiCm.value;

  return b && t ? b / (t / 100) ** 2 : null;
});
const whtr = computed(() => {
  const lp = props.obs.LP ? angkaIsian(props.obs.LP.nilai) : null;
  const t = tinggiCm.value;

  return lp && t ? lp / t : null;
});
const galatKisi = computed(() => Object.entries(props.galat).filter(([k]) => kisi(k)));
</script>

<template>
  <div class="space-y-3">
    <details v-for="(gr, i) in grup" :key="gr.g" class="io-grup" :open="i < bukaAwal || terisi(gr.g) > 0">
      <summary>
        <span class="io-ikon"><Ikon :nama="IKON_GRUP[gr.g] ?? 'clipboard-list'" :ukuran="16" /></span>
        <b>{{ gr.g }}</b>
        <span class="mh-pita polos" :class="terisi(gr.g) ? 'mh-toska' : 'mh-abu'">{{ terisi(gr.g) }} terisi</span>
        <Ikon nama="chevron-down" :ukuran="16" class="ml-auto io-panah" />
      </summary>

      <div class="io-kisi">
        <div v-for="k in gr.isi" :key="k.kode" class="mh-label">
          <label :for="`o-${k.kode}`" class="flex items-baseline justify-between gap-2">
            <span>{{ k.l }}</span><span class="mh-kode font-semibold opacity-70">{{ k.kode }}</span>
          </label>
          <select v-if="k.opsi" :id="`o-${k.kode}`" v-model="obs[k.kode].nilai" class="mh-isian kecil" :class="{ salah: galat[k.kode] }">
            <option value="">—</option>
            <option v-for="(l, v) in k.opsi" :key="v" :value="v">{{ l }}</option>
          </select>
          <div v-else class="flex gap-1.5">
            <input :id="`o-${k.kode}`" v-model="obs[k.kode].nilai" type="text" inputmode="decimal" autocomplete="off" class="mh-isian kecil num"
                   :class="{ salah: galat[k.kode] || peringatan(k) }" :placeholder="k.min !== null ? `${k.min}–${k.maks}` : ''">
            <select v-if="k.satuan.length > 1" v-model="obs[k.kode].satuan" class="mh-isian kecil io-satuan-pilih" :aria-label="`Satuan ${k.l}`">
              <option v-for="s in k.satuan" :key="s" :value="s">{{ s }}</option>
            </select>
            <span v-else class="io-satuan">{{ k.satuan[0] }}</span>
          </div>
          <span v-if="galat[k.kode]" class="mh-galat">{{ galat[k.kode] }}</span>
          <span v-else-if="peringatan(k)" class="mh-petunjuk text-amber-700">{{ peringatan(k) }}</span>
        </div>
      </div>

      <p v-if="gr.g === 'Antropometri' && (imt !== null || whtr !== null)" class="mh-catatan mx-4 mb-4">
        Pratinjau: <template v-if="imt !== null">IMT <b class="num">{{ n(imt, 1) }}</b> kg/m²</template>
        <template v-if="imt !== null && whtr !== null"> · </template>
        <template v-if="whtr !== null">lingkar perut ÷ tinggi <b class="num">{{ n(whtr, 2) }}</b></template>
        <span class="text-stone-500"> — angka resminya dihitung server.</span>
      </p>

      <div v-if="gr.g === 'Audiometri'" class="px-4 pb-4 overflow-x-auto">
        <p class="text-[11.5px] font-extrabold text-stone-600 mb-2">Ambang dengar (dB HL)</p>
        <table class="io-audio">
          <thead><tr><th>Telinga</th><th v-for="hz in FREK" :key="hz">{{ hz >= 1000 ? hz / 1000 + ' kHz' : hz + ' Hz' }}</th></tr></thead>
          <tbody>
            <tr v-for="s in (['K', 'L'] as const)" :key="s">
              <th scope="row"><span :class="s === 'K' ? 'io-kanan' : 'io-kiri'">{{ s === 'K' ? 'Kanan' : 'Kiri' }}</span></th>
              <td v-for="hz in FREK" :key="hz">
                <input v-if="obs[`AUD_${s}_${hz}`]" v-model="obs[`AUD_${s}_${hz}`].nilai" type="text" inputmode="numeric" class="mh-isian kecil num text-center"
                       :class="{ salah: galat[`AUD_${s}_${hz}`] }" :aria-label="`Ambang ${hz} Hz telinga ${s === 'K' ? 'kanan' : 'kiri'}`" autocomplete="off">
              </td>
            </tr>
          </tbody>
        </table>
        <p v-for="[k, v] in galatKisi" :key="k" class="mh-galat mt-1">{{ v }}</p>
      </div>
    </details>
  </div>
</template>

<style scoped>
.io-grup { border-radius: 16px; background: #fff; border: 1px solid #ECEBE9; box-shadow: 0 1px 2px rgba(0, 0, 0, .03); }
.io-grup > summary { list-style: none; display: flex; align-items: center; gap: 10px; padding: 10px 16px; cursor: pointer; min-height: 52px; }
.io-grup > summary::-webkit-details-marker { display: none; }
.io-grup > summary b { font-size: 13.5px; font-weight: 800; color: #10262E; }
.io-grup[open] > summary { border-bottom: 1px solid #F1F0EE; }
.io-grup[open] .io-panah { transform: rotate(180deg); }
.io-panah { transition: transform .15s; color: #78716C; }
.io-ikon { width: 32px; height: 32px; border-radius: 10px; display: grid; place-items: center; background: #E3F3F1; color: #0C5F66; flex: none; }
.io-kisi { display: grid; gap: 12px 16px; padding: 14px 16px 16px; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); }
.io-satuan-pilih { width: auto; flex: none; }
.io-satuan { display: inline-flex; align-items: center; padding: 0 8px; font-size: 11px; font-weight: 700; color: #78716C; background: #F5F5F4; border-radius: 8px; white-space: nowrap; flex: none; }
.io-audio { border-collapse: separate; border-spacing: 4px; }
.io-audio th { font-size: 10.5px; font-weight: 800; color: #78716C; text-align: center; white-space: nowrap; }
.io-audio tbody th { text-align: left; padding-right: 6px; }
.io-audio td { min-width: 60px; }
.io-kanan { color: #B91C1C; font-weight: 900; }
.io-kiri { color: #1D4ED8; font-weight: 900; }

:root[data-tema="gelap"] .io-grup { background: #141F23; border-color: #26363C; }
:root[data-tema="gelap"] .io-grup > summary b { color: #E8EDEF; }
:root[data-tema="gelap"] .io-grup[open] > summary { border-bottom-color: #243035; }
:root[data-tema="gelap"] .io-ikon { background: #10282B; color: #8DE0D2; }
:root[data-tema="gelap"] .io-satuan { background: #1A2428; color: #93A3AA; }
:root[data-tema="gelap"] .io-audio th { color: #93A3AA; }
:root[data-tema="gelap"] .io-kanan { color: #FCA5A5; }
:root[data-tema="gelap"] .io-kiri { color: #93C5FD; }
</style>
