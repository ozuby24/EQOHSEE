<script setup lang="ts">
/**
 * Satu blok berkas cetak (lib/blokCetak). Dipakai dua kali: di wadah ukur
 * tersembunyi dan di lembar cetak — keduanya harus sama persis supaya
 * pembagian lembar tepat. Tabel dapat dicetak sebagian (`dari`..`sampai`);
 * pada pembagian 'pecah' (Laporan Audit) paragraf, butir daftar, dan sel
 * tabel juga dapat dicetak sebagian per baris teks (`bagian`, lib/pecahLembar).
 */
import { computed, h, type FunctionalComponent } from 'vue';
import { belahAkhir, irisIsi, type BlokCetak, type Isi } from '../../smkp/lib/blokCetak';
import type { PotonganBlok } from '../../smkp/lib/halaman';

const props = defineProps<{ blok: BlokCetak; dari?: number; sampai?: number; bagian?: PotonganBlok }>();

const Teks: FunctionalComponent<{ isi: Isi }> = (p) => p.isi.map((r) => (typeof r === 'string' ? r
  : h('span', { class: [r.b && 'font-bold', r.i && 'italic', r.s && 'line-through'] }, r.t)));
Teks.props = ['isi'];
/**
 * Isi potongan yang baris terakhirnya diratakan kiri-kanan (`rata`): bila
 * ada pindah baris, bagian sesudah pindah baris terakhir dibungkus
 * .bc-rata-akhir — `text-align-last` pada seluruh wadah ikut meregangkan
 * setiap baris sebelum pindah baris. Tanpa pindah baris wadahnya diberi
 * .bc-rata (kelasRata).
 */
const TeksPotong: FunctionalComponent<{ isi: Isi; rata?: boolean }> = (p) => {
  const b = p.rata ? belahAkhir(p.isi) : null;
  return b ? [h(Teks, { isi: b[0] }), h('span', { class: 'bc-rata-akhir' }, [h(Teks, { isi: b[1] })])] : h(Teks, { isi: p.isi });
};
TeksPotong.props = ['isi', 'rata'];
const kelasRata = (isi: Isi, rata: boolean) => (rata && !belahAkhir(isi) ? 'bc-rata' : '');

const INDEN = ['', 'pl-[26px]', 'pl-[44px]'];
const inden = computed(() => {
  const b = props.blok;
  if (b.k === 'judul') return b.tingkat === 2 ? INDEN[1] : b.tingkat === 3 ? INDEN[2] : '';
  if (b.k === 'teks' || b.k === 'daftar') return INDEN[b.inden ?? 2];
  return b.k === 'ttd' ? '' : INDEN[2];
});

/* Rentang yang dicetak: baris tabel / butir daftar [awal, akhir), dan huruf awal-akhirnya bila terbelah. */
const p = computed(() => props.bagian);
const awal = computed(() => p.value?.dari ?? props.dari ?? 0);
const jumlah = computed(() => {
  const b = props.blok;
  return b.k === 'tabel' || b.k === 'rincian' ? b.baris.length : b.k === 'daftar' ? b.butir.length : 0;
});
const akhir = computed(() => p.value?.sampai ?? props.sampai ?? jumlah.value);
const indeks = computed(() => Array.from({ length: Math.max(0, akhir.value - awal.value) }, (_, i) => awal.value + i));
const angkaDi = (x: number | number[] | undefined, j: number) => (Array.isArray(x) ? x[j] : x);
/** Isi butir/baris ke-n (indeks asli), sel ke-j: dipotong dari huruf awal (yang pertama) sampai huruf akhir (yang terakhir). */
function iris(isi: Isi, n: number, j = 0): Isi {
  const mulai = n === awal.value ? angkaDi(p.value?.mulai, j) : undefined;
  const ujung = n === akhir.value - 1 ? angkaDi(p.value?.akhir, j) : undefined;
  return mulai === undefined && ujung === undefined ? isi : irisIsi(isi, mulai ?? 0, ujung);
}
// Baris terakhir potongan atas rata kiri-kanan seperti di tengah paragraf (kecuali terbelah di pindah baris).
const rataAkhir = (n: number, j = 0) => n === akhir.value - 1 && (Array.isArray(p.value?.rata) ? !!p.value?.rata[j] : !!p.value?.rata);

const isiTeks = computed<Isi>(() => {
  const b = props.blok;
  if (b.k !== 'teks') return [];
  const mulai = angkaDi(p.value?.mulai, 0);
  const ujung = angkaDi(p.value?.akhir, 0);
  return mulai === undefined && ujung === undefined ? b.isi : irisIsi(b.isi, mulai ?? 0, ujung);
});

// Potongan yang berlanjut ke lembar berikutnya tidak membawa jarak bawah.
const jarak = computed(() => {
  const b = props.blok;
  if (p.value?.putus) return '';
  if (b.k === 'tabel') return akhir.value < b.baris.length ? '' : 'pb-4';
  if (b.k === 'judul') return ['pb-6', 'pt-2 pb-2.5', 'pb-2', 'pb-1.5'][b.tingkat];
  if (b.k === 'gambar') return 'pb-3.5';
  return 'pb-2.5';
});
// Penanda kelas untuk tata Laporan KaIT 2025 (.smkp-lap di app.css): huruf, inden baris pertama, sub bab, lanjutan.
const kelas = computed(() => {
  const b = props.blok;
  const lanjut = p.value?.lanjut ? ' bc-lanjut' : '';
  if (b.k === 'judul') return `bc bc-j${b.tingkat}`;
  if (b.k === 'teks') return `bc bc-tk bc-i${b.inden ?? 2}${b.label ? ' bc-lb' : ''}${lanjut}`;
  return `bc bc-${b.k}${lanjut}`;
});
const tanda = (gaya: string, i: number, awalan = '') => (gaya === '•' ? '•' : gaya === '1)' ? `${i + 1})` : `${awalan}${i + 1}.`);
// Butir/baris pertama yang melanjutkan potongan lembar sebelumnya: nomor & label tidak diulang (lebarnya tetap;
// label rincian dikosongkan supaya lipatannya tidak menambah tinggi lanjutan).
const sembunyi = (n: number) => (n === awal.value && p.value?.lanjut ? 'invisible' : '');
// Gambar: selebar isi, tinggi paling besar 175 mm; pembagi lembar boleh mengecilkannya (lebarGambar px).
const gayaGambar = computed(() => {
  const b = props.blok;
  if (b.k !== 'gambar') return {};
  return { maxWidth: p.value?.lebarGambar ? `${p.value.lebarGambar}px` : `${Math.round((17500 * Math.max(1, b.lebar)) / Math.max(1, b.tinggi)) / 100}mm` };
});
</script>

<template>
  <div class="flow-root" :class="[kelas, inden, jarak]">
    <template v-if="blok.k === 'judul'">
      <div v-if="blok.tingkat === 0" class="text-center text-[12.5px] font-bold uppercase leading-snug text-slate-900">
        <p v-for="(r, i) in blok.isi" :key="i">{{ typeof r === 'string' ? r : r.t }}</p>
      </div>
      <p v-else class="flex font-bold text-slate-900" :class="blok.tingkat === 1 ? 'text-[12px] uppercase' : 'text-[11.5px]'">
        <span v-if="blok.nomor" class="bc-no shrink-0 pr-1.5" :class="blok.tingkat === 1 ? 'min-w-[26px]' : 'min-w-[18px]'">{{ blok.nomor }}</span>
        <span class="text-justify"><Teks :isi="blok.isi" /></span>
      </p>
    </template>

    <p v-else-if="blok.k === 'teks'" class="text-justify whitespace-pre-line text-slate-800" :class="kelasRata(isiTeks, !!p?.rata)"><TeksPotong :isi="isiTeks" :rata="!!p?.rata" /></p>

    <ol v-else-if="blok.k === 'daftar'" class="space-y-0.5 text-slate-800">
      <li v-for="n in indeks" :key="n">
        <div class="flex"><span class="shrink-0" :class="[blok.awalan ? 'w-9' : 'w-6', sembunyi(n)]">{{ tanda(blok.gaya, n, blok.awalan) }}</span><span class="bc-tx min-w-0 text-justify whitespace-pre-line" :class="kelasRata(iris(blok.butir[n].isi, n), rataAkhir(n))"><TeksPotong :isi="iris(blok.butir[n].isi, n)" :rata="rataAkhir(n)" /></span></div>
        <ol v-if="blok.butir[n].anak?.length" class="bc-anak mt-0.5 space-y-0.5 pl-6">
          <li v-for="(a, j) in blok.butir[n].anak" :key="j" class="flex"><span class="w-6 shrink-0">{{ String.fromCharCode(97 + j) }}.</span><span class="min-w-0 text-justify whitespace-pre-line"><Teks :isi="a" /></span></li>
        </ol>
      </li>
    </ol>

    <ul v-else-if="blok.k === 'rincian'" class="space-y-0.5 text-slate-800">
      <li v-for="n in indeks" :key="n" class="flex">
        <span v-if="!blok.tanpaTitik" class="w-5 shrink-0" :class="sembunyi(n)">•</span><span class="w-48 shrink-0">{{ sembunyi(n) ? '' : blok.baris[n][0] }}</span><span class="w-3 shrink-0" :class="sembunyi(n)">:</span>
        <span class="bc-tx min-w-0 whitespace-pre-line"><Teks :isi="iris(blok.baris[n][1], n)" /></span>
      </li>
    </ul>

    <table v-else-if="blok.k === 'tabel'" data-pecah class="tabel-form table-fixed text-slate-800">
      <colgroup><col v-for="(c, j) in blok.kolom" :key="j" :style="{ width: c.lebar }"></colgroup>
      <thead v-if="blok.kepala"><tr><th v-for="(c, j) in blok.kolom" :key="j"><Teks :isi="c.judul ?? []" /></th></tr></thead>
      <tbody>
        <tr v-for="n in indeks" :key="n">
          <!-- Baris bersel tunggal = judul kelompok selebar tabel. -->
          <td v-if="blok.baris[n].length === 1 && blok.kolom.length > 1" :colspan="blok.kolom.length" class="font-semibold bg-slate-50"><Teks :isi="blok.baris[n][0]" /></td>
          <td v-for="(sel, j) in blok.baris[n]" v-else :key="j" class="whitespace-pre-line"
              :class="[blok.kolom[j]?.tengah ? 'text-center' : blok.kolom[j]?.rata ? 'text-justify' : '', kelasRata(iris(sel, n, j), rataAkhir(n, j) && !!blok.kolom[j]?.rata)]"><TeksPotong :isi="iris(sel, n, j)" :rata="rataAkhir(n, j) && !!blok.kolom[j]?.rata" /></td>
        </tr>
      </tbody>
    </table>

    <img v-else-if="blok.k === 'gambar'" data-gambar class="bc-img" :src="blok.src" :width="blok.lebar" :height="blok.tinggi" :alt="blok.alt" :style="gayaGambar">

    <slot v-else />
  </div>
</template>
