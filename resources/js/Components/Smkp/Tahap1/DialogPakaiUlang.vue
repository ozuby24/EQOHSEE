<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import Ikon from '../Ikon.vue';
import BingkaiDialog from '../Rencana/BingkaiDialog.vue';
import { ambilJson, pesanGalat } from '../Rencana/api';

/*
 * Pakai audit lain sebagai acuan Tahap I (port DBEST #27). Bawaannya audit
 * tahun lalu perusahaan yang sama. Isian diterapkan ke formulir lalu
 * tersimpan lewat simpan otomatis seperti isian biasa.
 */
export type KodeBagian = 'a' | 'c' | 'd' | 'f';
export interface SumberTahap1 {
  id: number; judul: string; perusahaan: string; tahun: number; labelStatus: string; samaPerusahaan: boolean;
  isi: Record<KodeBagian, number>;
}
export type IsiTahap1 = Partial<Record<KodeBagian, Record<string, unknown>>>;
interface InfoBagian { kode: KodeBagian; huruf: string; judul: string; ket: string }

const props = defineProps<{ auditId: number; tahun: number }>();
const buka = defineModel<boolean>('buka', { required: true });
const emit = defineEmits<{ terapkan: [hasil: { sumber: SumberTahap1; isi: IsiTahap1; bagian: KodeBagian[]; timpa: boolean }] }>();

const daftar = ref<SumberTahap1[] | null>(null);
const infoBagian = ref<InfoBagian[]>([]);
const memuatDaftar = ref(false);
const galatDaftar = ref<string | null>(null);

const pilih = ref<number | null>(null);
const cache = new Map<number, IsiTahap1>();
const isi = ref<IsiTahap1 | null>(null);
const memuatIsi = ref(false);
const galatIsi = ref<string | null>(null);

const bagian = ref<KodeBagian[]>(['a', 'c', 'd', 'f']);
const timpa = ref(false);
const cari = ref('');

async function muatDaftar() {
  memuatDaftar.value = true;
  galatDaftar.value = null;
  try {
    const r = await ambilJson<{ sumber: SumberTahap1[]; saran: number | null; bagian: InfoBagian[] }>(`/smkp/${props.auditId}/tahap-1/sumber`);
    daftar.value = r.sumber;
    infoBagian.value = r.bagian;
    if (pilih.value === null) pilih.value = r.saran ?? r.sumber[0]?.id ?? null;
  } catch (e) {
    galatDaftar.value = pesanGalat(e);
  } finally {
    memuatDaftar.value = false;
  }
}

watch(buka, (b) => { if (b && !daftar.value && !memuatDaftar.value) muatDaftar(); }, { immediate: true });

watch(pilih, async (id) => {
  isi.value = null;
  galatIsi.value = null;
  memuatIsi.value = false;
  if (id === null) return;
  if (cache.has(id)) { isi.value = cache.get(id)!; return; }
  memuatIsi.value = true;
  try {
    const r = await ambilJson<{ isi: IsiTahap1 }>(`/smkp/${props.auditId}/tahap-1/sumber/${id}`);
    cache.set(id, r.isi);
    if (pilih.value === id) isi.value = r.isi;
  } catch (e) {
    if (pilih.value === id) galatIsi.value = pesanGalat(e);
  } finally {
    if (pilih.value === id) memuatIsi.value = false;
  }
});

const sumber = computed(() => daftar.value?.find((s) => s.id === pilih.value) ?? null);
const tersaring = computed(() => {
  const q = cari.value.trim().toLowerCase();
  return (daftar.value ?? []).filter((s) => !q || `${s.judul} ${s.perusahaan} ${s.tahun}`.toLowerCase().includes(q));
});

const jumlah = (k: KodeBagian) => sumber.value?.isi[k] ?? 0;
const berisi = (k: KodeBagian) => !!isi.value?.[k] && Object.keys(isi.value[k]!).length > 0;
const bagianBerisi = computed(() => bagian.value.filter(berisi));
const selisih = computed(() => (sumber.value ? props.tahun - sumber.value.tahun : 0));

function terapkan() {
  if (!sumber.value || !isi.value || !bagianBerisi.value.length) return;
  emit('terapkan', { sumber: sumber.value, isi: isi.value, bagian: bagianBerisi.value, timpa: timpa.value });
  buka.value = false;
}
</script>

<template>
  <BingkaiDialog v-model:buka="buka" judul="Pakai audit lain" ikon="salin" lebar="max-w-4xl"
                 sub="Salin isian Tahap I yang biasanya tetap dari tahun ke tahun, lalu sesuaikan dengan audit ini.">
    <div class="grid md:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)] gap-5 md:gap-6">
      <section class="min-w-0">
        <div class="flex items-center justify-between gap-2 mb-2">
          <p class="eyebrow">1 · Audit sumber</p>
          <span v-if="daftar?.length" class="text-[11.5px] text-slate-400 tabular-nums">{{ daftar.length }} audit</span>
        </div>
        <div v-if="(daftar?.length ?? 0) > 5" class="relative mb-2">
          <Ikon nama="cari" class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-slate-400" />
          <input v-model="cari" type="search" class="input-kecil pl-8" placeholder="Cari perusahaan atau tahun" aria-label="Cari audit sumber">
        </div>

        <div v-if="memuatDaftar" class="space-y-2" aria-busy="true">
          <div v-for="n in 3" :key="n" class="rounded-xl border border-slate-200 p-3 animate-pulse space-y-2">
            <div class="h-3.5 w-1/2 rounded bg-slate-200" /><div class="h-3 w-3/4 rounded bg-slate-100" />
          </div>
        </div>
        <div v-else-if="galatDaftar" class="rounded-xl border border-rose-200 bg-rose-50 p-3.5 text-[12.5px] text-rose-700">
          <p class="flex gap-2"><Ikon nama="peringatan" class="w-4 h-4 shrink-0 mt-px" /> {{ galatDaftar }}</p>
          <button type="button" class="btn-garis btn-kecil mt-2.5" @click="muatDaftar"><Ikon nama="riwayat" class="w-3.5 h-3.5" /> Coba lagi</button>
        </div>
        <div v-else-if="daftar && !daftar.length" class="rounded-xl border border-dashed border-slate-300 p-5 text-center">
          <Ikon nama="folder" class="w-6 h-6 mx-auto text-slate-400" />
          <p class="mt-2 text-[13px] font-semibold text-navy-900">Belum ada Tahap I lain</p>
          <p class="mt-1 text-[12px] text-slate-500 leading-relaxed">Tidak ada audit lain dalam jangkauan akun Anda yang Tahap I-nya sudah diisi.</p>
        </div>
        <ul v-else class="space-y-2 max-h-[48vh] overflow-y-auto pr-1 scrollbar-tipis" role="radiogroup" aria-label="Audit sumber">
          <li v-for="s in tersaring" :key="s.id">
            <label class="flex items-start gap-3 rounded-xl border p-3 cursor-pointer transition"
                   :class="pilih === s.id ? 'border-brand-500 bg-brand-50/50 ring-2 ring-brand-500/15' : 'border-slate-200 hover:border-slate-300 hover:bg-slate-50'">
              <input v-model="pilih" type="radio" name="sumber-tahap1" :value="s.id" class="mt-0.5 border-slate-300 text-brand-600 focus:ring-brand-500">
              <span class="min-w-0 flex-1">
                <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                  <span class="text-[13px] font-semibold text-navy-900">{{ s.judul }}</span>
                  <span class="lencana bg-white border border-slate-200 text-slate-600 tabular-nums">{{ s.tahun }}</span>
                </span>
                <span class="block mt-0.5 text-[12px] text-slate-500 truncate">{{ s.perusahaan }}</span>
                <span class="mt-2 flex flex-wrap gap-1.5">
                  <span v-if="s.samaPerusahaan" class="lencana bg-teal-50 text-teal-800"><Ikon nama="gedung" class="w-3 h-3" /> Perusahaan sama</span>
                  <span v-for="k in (['a', 'c', 'd', 'f'] as const)" v-show="s.isi[k]" :key="k" class="lencana bg-slate-100 text-slate-600 tabular-nums">{{ k.toUpperCase() }} · {{ s.isi[k] }}</span>
                  <span class="lencana bg-slate-100 text-slate-600">{{ s.labelStatus }}</span>
                </span>
              </span>
            </label>
          </li>
          <li v-if="!tersaring.length" class="px-3 py-6 text-center text-[12.5px] text-slate-500">Tidak ada audit yang cocok.</li>
        </ul>
      </section>

      <section class="min-w-0">
        <p class="eyebrow mb-2">2 · Bagian yang disalin</p>
        <div v-if="!pilih" class="rounded-xl border border-dashed border-slate-300 p-4 text-[12.5px] text-slate-500">Pilih audit sumber terlebih dahulu.</div>
        <div v-else-if="galatIsi" class="rounded-xl border border-rose-200 bg-rose-50 p-3.5 text-[12.5px] text-rose-700 flex gap-2">
          <Ikon nama="peringatan" class="w-4 h-4 shrink-0 mt-px" /> {{ galatIsi }}
        </div>
        <div v-else class="rounded-xl border border-slate-200 divide-y divide-slate-100" :aria-busy="memuatIsi">
          <label v-for="b in infoBagian" :key="b.kode" class="flex items-start gap-3 px-3.5 py-2.5 cursor-pointer transition-colors hover:bg-slate-50"
                 :class="!memuatIsi && !berisi(b.kode) ? 'opacity-55 cursor-not-allowed' : ''">
            <input v-model="bagian" type="checkbox" :value="b.kode" :disabled="memuatIsi || !berisi(b.kode)"
                   class="mt-0.5 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
            <span class="min-w-0 flex-1">
              <span class="block text-[12.5px] font-semibold text-navy-900 leading-snug">{{ b.huruf }}. {{ b.judul }}</span>
              <span class="block text-[11.5px] text-slate-500 leading-snug">{{ b.ket }}</span>
            </span>
            <span v-if="memuatIsi" class="h-4 w-14 rounded bg-slate-100 animate-pulse" />
            <span v-else class="lencana tabular-nums" :class="berisi(b.kode) ? 'bg-slate-100 text-slate-700' : 'bg-white text-slate-400'">{{ berisi(b.kode) ? `${jumlah(b.kode)} isian` : 'kosong' }}</span>
          </label>
        </div>

        <p class="eyebrow mt-5 mb-2">3 · Cara menerapkan</p>
        <div class="grid sm:grid-cols-2 gap-2" role="radiogroup" aria-label="Cara menerapkan">
          <label v-for="m in [{ v: false, judul: 'Isi yang masih kosong saja', ket: 'Isian audit ini dipertahankan.' }, { v: true, judul: 'Timpa semua', ket: 'Isian sumber menggantikan isian sekarang.' }]"
                 :key="String(m.v)" class="flex items-start gap-2.5 rounded-xl border p-3 cursor-pointer transition"
                 :class="timpa === m.v ? 'border-brand-500 bg-brand-50/50 ring-2 ring-brand-500/15' : 'border-slate-200 hover:bg-slate-50'">
            <input v-model="timpa" type="radio" name="mode-salin-tahap1" :value="m.v" class="mt-0.5 border-slate-300 text-brand-600 focus:ring-brand-500">
            <span><span class="block text-[12.5px] font-semibold text-navy-900">{{ m.judul }}</span><span class="block text-[11.5px] text-slate-500">{{ m.ket }}</span></span>
          </label>
        </div>

        <p class="bantu mt-3 flex gap-1.5">
          <Ikon nama="info" class="w-3.5 h-3.5 shrink-0 mt-px" />
          <span>
            Tanggal, nomor surat, SK auditor, data kinerja, kecukupan dokumen, dan hasil penentuan kelayakan tidak ikut disalin.
            <template v-if="selisih">Tahun pada periode audit digeser {{ selisih > 0 ? '+' : '' }}{{ selisih }}.</template>
            Hasilnya tersimpan otomatis setelah diterapkan.
          </span>
        </p>
      </section>
    </div>

    <template #kaki>
      <button type="button" class="btn-garis" @click="buka = false">Batal</button>
      <button type="button" class="btn-utama" :disabled="!isi || memuatIsi || !bagianBerisi.length" @click="terapkan">
        <Ikon nama="centang" class="w-4 h-4" /> Terapkan ke formulir
      </button>
    </template>
  </BingkaiDialog>
</template>
