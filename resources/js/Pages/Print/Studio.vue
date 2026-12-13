<script setup lang="ts">
/**
 * Lembar cetak dokumen Studio (SOP, IK, IBPR, JSEA).
 *
 * Kop datang dari KopCetak; halaman ini hanya menggambar isi dan blok
 * pengesahan. Selama dokumen belum terbit, tanda DRAF dicetak miring di
 * belakang isi, sebab lembar draf yang keluar dari printer tampak sama
 * persis dengan lembar terkendali bila tidak diberi tanda.
 */
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import BlankLayout from '../../Layouts/BlankLayout.vue';
import PrintShell from '../../Components/PrintShell.vue';
import KopCetak from '../../Components/KopCetak.vue';

defineOptions({ layout: BlankLayout });

interface Kolom { kunci: string; label: string }
interface Bagian {
  kunci: string; huruf: string; judul: string; tipe: string;
  kolom: Kolom[]; teks: string; baris: Array<Record<string, unknown>>;
}
interface Tanda { peran: string; nama: string | null; jabatan: string | null; tanggal: string | null }

const props = defineProps<{
  dok?: Record<string, any> | null;
  draf: boolean;
  judulDokumen: string;
  label: string;
  bagian: Bagian[];
  pengesahan: Tanda[];
  kembali?: string;
}>();

/* IBPR punya sebelas kolom: tegak A4 membuatnya tak terbaca. */
const mendatar = computed(() => props.bagian.some((b) => b.tipe === 'tabel' && b.kolom.length > 6));

function kolomTampil(b: Bagian): Kolom[] {
  if (b.kunci !== 'risiko') return b.kolom;
  const keluar: Kolom[] = [];
  for (const k of b.kolom) {
    keluar.push(k);
    if (k.kunci === 'p_awal') keluar.push({ kunci: 'tingkat_awal', label: 'Tingkat Awal' });
    if (k.kunci === 'p_sisa') keluar.push({ kunci: 'tingkat_sisa', label: 'Tingkat Sisa' });
  }
  return keluar;
}

const sel = (v: unknown) => (v === null || v === undefined || v === '' ? '—' : String(v));
</script>

<template>
  <Head :title="props.judulDokumen" />
  <PrintShell :title="props.label + ' · ' + props.judulDokumen" :kembali="props.kembali" :mendatar="mendatar">
    <section class="relative bg-white p-5 print:p-0">
      <div v-if="props.draf" aria-hidden="true"
           class="pointer-events-none absolute inset-0 flex items-center justify-center overflow-hidden">
        <span class="rotate-[-30deg] text-[120px] font-black tracking-widest text-stone-200/70 select-none">DRAF</span>
      </div>

      <KopCetak :dok="props.dok" />

      <p v-if="props.draf" class="relative mb-3 rounded border border-amber-300 bg-amber-50 px-3 py-1.5 text-[11px] text-amber-800">
        Draf belum disahkan. Jangan dipakai sebagai dokumen terkendali.
      </p>

      <div class="relative space-y-4 text-[12px] leading-relaxed">
        <div v-for="b in props.bagian" :key="b.kunci" class="break-inside-avoid-page">
          <h2 class="mb-1.5 text-[13px] font-bold">{{ b.huruf }}. {{ b.judul }}</h2>

          <template v-if="b.tipe === 'tabel'">
            <table v-if="b.baris.length" class="eq-reg-tabel">
              <thead>
                <tr>
                  <th class="w-8">No</th>
                  <th v-for="k in kolomTampil(b)" :key="k.kunci">{{ k.label }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(r, i) in b.baris" :key="i">
                  <td>{{ i + 1 }}</td>
                  <td v-for="k in kolomTampil(b)" :key="k.kunci" class="whitespace-pre-line">{{ sel(r[k.kunci]) }}</td>
                </tr>
              </tbody>
            </table>
            <p v-else class="text-stone-400">Belum diisi.</p>
          </template>

          <p v-else class="whitespace-pre-line">{{ b.teks || 'Belum diisi.' }}</p>
        </div>

        <div class="break-inside-avoid-page pt-2">
          <h2 class="mb-1.5 text-[13px] font-bold">Pengesahan</h2>
          <table class="eq-reg-tabel">
            <thead>
              <tr><th v-for="t in props.pengesahan" :key="t.peran">{{ t.peran }}</th></tr>
            </thead>
            <tbody>
              <tr>
                <td v-for="t in props.pengesahan" :key="t.peran" class="h-20 align-bottom text-center">
                  <div class="font-bold">{{ t.nama || '..........................' }}</div>
                  <div class="text-[10.5px] text-stone-500">{{ t.jabatan || ' ' }}</div>
                  <div class="text-[10.5px] text-stone-500">{{ t.tanggal ? 'Tanggal ' + t.tanggal : 'Tanggal ............' }}</div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>
  </PrintShell>
</template>
