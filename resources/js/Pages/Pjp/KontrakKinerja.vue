<script setup lang="ts">
/**
 * Laporan kinerja K3 bulanan sebuah kontrak (CSMS, Update 80).
 *
 * FR dan SR dihitung server dengan rumus OHSEC Statistik (per 1.000.000
 * jam kerja; kematian dibebani 6.000 hari). Batas laporannya tanggal yang
 * sama dengan laporan berkala PJP: tanggal 3 bulan berikutnya.
 */
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import KartuGrafik from '../../Grafik/KartuGrafik.vue';
import Kolom from '../../Grafik/Kolom.vue';
import Garis from '../../Grafik/Garis.vue';
import PjpNav from '../../Components/PjpNav.vue';
import PjpNavKontrak from '../../Components/PjpNavKontrak.vue';

type Isian = {
  jumlah_pekerja: number; jam_kerja: number; kecelakaan_ringan: number; kecelakaan_berat: number; kecelakaan_mati: number;
  hari_hilang: number; p3k: number; nyaris: number; kerusakan: number; inspeksi_rencana: number; inspeksi_realisasi: number;
  observasi: number; toolbox: number; pelatihan_jam: number; catatan: string | null;
};
type Bulan = {
  periode: string; nilai: string; label: string; batas: string; wajib: boolean; ada: boolean; tepat: boolean | null;
  dilaporkan: string | null; data: Isian | null; kasus: number | null; fr: number | null; sr: number | null;
  realisasi: number | null; inspeksiPemberi: number; skorPemberi: number | null;
};

const props = defineProps<{
  kontrak: {
    id: number; nomor: string; judul: string; pjp: string | null; status: string; statusLabel: string;
    tingkat: string; tingkatLabel: string; bolehIsi: boolean;
  };
  bulan: Bulan[];
  kumulatif: {
    bulan: number; jam: number; pekerja: number; ringan: number; berat: number; mati: number; kasus: number; hariHilang: number;
    nyaris: number; fr: number; sr: number; realisasi: number | null; observasi: number; toolbox: number; pelatihan: number;
    bulanWajib: number; bulanKurang: number; tepat: number;
  };
  tren: { label: string[]; jam: Array<number | null>; kasus: Array<number | null>; fr: Array<number | null> };
  opsi: { bulan: Array<{ nilai: string; label: string }>; batasTanggal: number };
  tautan: Record<string, string>;
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const angka = (v: number | null | undefined, d = 2) => v === null || v === undefined ? '—' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);

const warnaStatus: Record<string, string> = {
  rencana: 'bg-stone-100 text-stone-600', mobilisasi: 'bg-sky-100 text-sky-700', berjalan: 'bg-emerald-100 text-emerald-700',
  dihentikan: 'bg-red-100 text-red-700', selesai: 'bg-violet-100 text-violet-700',
};
const warnaTingkat: Record<string, string> = {
  rendah: 'bg-emerald-100 text-emerald-700', sedang: 'bg-amber-100 text-amber-800',
  tinggi: 'bg-orange-100 text-orange-700', kritis: 'bg-red-600 text-white',
};

const KOSONG = {
  jumlah_pekerja: '', jam_kerja: '', kecelakaan_ringan: 0, kecelakaan_berat: 0, kecelakaan_mati: 0, hari_hilang: 0,
  p3k: 0, nyaris: 0, kerusakan: 0, inspeksi_rencana: 0, inspeksi_realisasi: 0, observasi: 0, toolbox: 0, pelatihan_jam: 0, catatan: '',
};

/* Bawaan: bulan wajib tertua yang belum dilaporkan, atau bulan terbaru. */
const awal = [...props.bulan].reverse().find((b) => b.wajib && !b.ada)?.nilai ?? props.opsi.bulan[0]?.nilai ?? '';
const form = useForm<any>({ periode: awal, ...KOSONG });
const terpilih = computed(() => props.bulan.find((b) => b.nilai === form.periode) ?? null);

function muat(nilai: string) {
  const b = props.bulan.find((x) => x.nilai === nilai);
  Object.assign(form, { ...KOSONG, ...(b?.data ?? {}), periode: nilai, catatan: b?.data?.catatan ?? '' });
  form.clearErrors();
}
watch(() => form.periode, (v) => muat(v));
muat(awal);

const formEl = ref<HTMLElement | null>(null);
function ubah(b: Bulan) {
  form.periode = b.nilai;
  formEl.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

const parah = computed(() => Number(form.kecelakaan_berat || 0) + Number(form.kecelakaan_mati || 0) > 0);
const frPratinjau = computed(() => {
  const jam = Number(form.jam_kerja || 0);
  const kasus = Number(form.kecelakaan_ringan || 0) + Number(form.kecelakaan_berat || 0) + Number(form.kecelakaan_mati || 0);
  return jam > 0 ? Math.round((kasus / jam) * 1_000_000 * 100) / 100 : null;
});

function simpan() {
  form.post(props.tautan.simpan, { preserveScroll: true });
}

const statusLapor = (b: Bulan) => {
  if (!b.ada) return b.wajib ? { teks: 'Belum masuk', kelas: 'bg-red-100 text-red-700' } : { teks: 'Belum jatuh tempo', kelas: 'bg-stone-100 text-stone-500' };
  return b.tepat ? { teks: 'Tepat waktu', kelas: 'bg-emerald-100 text-emerald-700' } : { teks: 'Terlambat', kelas: 'bg-amber-100 text-amber-800' };
};

const CACAH: Array<[string, string, string]> = [
  ['kecelakaan_ringan', 'Kecelakaan ringan', 'Tidak mampu bekerja lebih dari 1 hari dan kurang dari 3 minggu'],
  ['kecelakaan_berat', 'Kecelakaan berat', 'Tidak mampu bekerja 3 minggu atau lebih, atau cacat tetap'],
  ['kecelakaan_mati', 'Kecelakaan mati', 'Meninggal dalam 24 jam sejak kecelakaan'],
  ['hari_hilang', 'Hari hilang', 'Hari hilang aktual ditambah pembebanan cacat; kematian dihitung otomatis'],
  ['p3k', 'Kasus P3K', 'Cidera yang cukup ditangani P3K'],
  ['nyaris', 'Nyaris celaka', 'Kejadian tanpa korban yang nyaris mencelakai'],
  ['kerusakan', 'Kerusakan alat', 'Kejadian yang merusak peralatan atau properti'],
];
const PENDAHULU: Array<[string, string]> = [
  ['inspeksi_rencana', 'Inspeksi direncanakan'],
  ['inspeksi_realisasi', 'Inspeksi terlaksana'],
  ['observasi', 'Observasi perilaku'],
  ['toolbox', 'Toolbox meeting'],
];
</script>

<template>
  <Head :title="`Kinerja K3 ${kontrak.nomor}`" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <PjpNav :tautan="tautan" aktif="kontrak" />

    <div class="flex flex-wrap items-center gap-2">
      <Link :href="tautan.kontrak" class="eq-btn-lain px-4 !flex-none">← Semua kontrak</Link>
      <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" :class="warnaStatus[kontrak.status]">{{ kontrak.statusLabel }}</span>
      <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" :class="warnaTingkat[kontrak.tingkat]">Risiko {{ kontrak.tingkatLabel }}</span>
      <span class="text-[12px] text-stone-500">Laporan bulan lalu paling lambat tanggal {{ opsi.batasTanggal }} bulan ini</span>
    </div>

    <PjpNavKontrak :tautan="tautan" aktif="kinerja" />

    <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Jam kerja</p>
        <p class="mt-1 text-[26px] font-extrabold text-cam-ink">{{ angka(kumulatif.jam, 0) }}</p>
        <p class="text-[11px] text-stone-500">{{ kumulatif.bulan }} bulan dilaporkan · puncak {{ kumulatif.pekerja }} pekerja</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">FR · SR</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="kumulatif.kasus ? 'text-red-700' : 'text-emerald-700'">{{ angka(kumulatif.fr) }} · {{ angka(kumulatif.sr) }}</p>
        <p class="text-[11px] text-stone-500">per 1.000.000 jam kerja selama kontrak</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Kecelakaan tambang</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="kumulatif.kasus ? 'text-red-700' : 'text-cam-ink'">{{ kumulatif.kasus }}</p>
        <p class="text-[11px] text-stone-500">{{ kumulatif.ringan }} ringan · {{ kumulatif.berat }} berat · {{ kumulatif.mati }} mati · {{ kumulatif.nyaris }} nyaris</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Ketepatan laporan</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="kumulatif.bulanKurang ? 'text-amber-700' : 'text-cam-ink'">{{ kumulatif.tepat }}/{{ kumulatif.bulanWajib }}</p>
        <p class="text-[11px]" :class="kumulatif.bulanKurang ? 'font-bold text-amber-700' : 'text-stone-500'">{{ kumulatif.bulanKurang ? `${kumulatif.bulanKurang} bulan belum dilaporkan` : 'tepat waktu dari bulan yang wajib' }}</p>
      </div>
    </section>

    <!-- ═══════════ formulir ═══════════ -->
    <section v-if="kontrak.bolehIsi" ref="formEl" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">{{ terpilih?.ada ? 'Ubah' : 'Isi' }} laporan {{ terpilih?.label ?? '' }}</h2>
      <p class="text-[11.5px] text-stone-500">Dari laporan bulanan kontraktor. Batas laporan bulan ini {{ terpilih?.batas ?? '—' }}<span v-if="terpilih?.dilaporkan">; pertama dilaporkan {{ terpilih.dilaporkan }}</span>.</p>
      <form class="mt-3 space-y-4" @submit.prevent="simpan">
        <div class="grid gap-3 sm:grid-cols-4">
          <label class="text-[11px] font-bold text-stone-500">Bulan
            <select v-model="form.periode" required :class="masukan">
              <option v-for="b in opsi.bulan" :key="b.nilai" :value="b.nilai">{{ b.label }}</option>
            </select>
          </label>
          <label class="text-[11px] font-bold text-stone-500">Jumlah pekerja<input v-model="form.jumlah_pekerja" type="number" min="0" max="5000" required :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500 sm:col-span-2">Jam kerja
            <input v-model="form.jam_kerja" type="number" min="0" step="0.5" required :class="masukan" placeholder="Jumlah hadir kali jam per gilir, ditambah lembur">
          </label>
        </div>

        <fieldset class="rounded-xl border border-stone-100 p-3">
          <legend class="px-1 text-[11px] font-bold text-stone-500">Kejadian</legend>
          <div class="grid gap-3 sm:grid-cols-4">
            <label v-for="[kunci, label, arti] in CACAH" :key="kunci" class="text-[11px] font-bold text-stone-500" :title="arti">{{ label }}
              <input v-model="form[kunci]" type="number" min="0" :class="masukan">
            </label>
          </div>
          <p class="mt-2 text-[10.5px] text-stone-400">Penggolongan mengikuti Kepmen ESDM 1827 K/30/MEM/2018: ringan kurang dari 3 minggu, berat 3 minggu atau lebih. FR bulan ini: {{ frPratinjau === null ? '—' : angka(frPratinjau) }}.</p>
        </fieldset>

        <fieldset class="rounded-xl border border-stone-100 p-3">
          <legend class="px-1 text-[11px] font-bold text-stone-500">Indikator pendahulu</legend>
          <div class="grid gap-3 sm:grid-cols-5">
            <label v-for="[kunci, label] in PENDAHULU" :key="kunci" class="text-[11px] font-bold text-stone-500">{{ label }}
              <input v-model="form[kunci]" type="number" min="0" :class="masukan">
            </label>
            <label class="text-[11px] font-bold text-stone-500">Jam pelatihan K3<input v-model="form.pelatihan_jam" type="number" min="0" step="0.5" :class="masukan"></label>
          </div>
        </fieldset>

        <label class="block text-[11px] font-bold text-stone-500">Catatan {{ parah ? '(wajib: tanggal, korban, dan nomor laporan kecelakaan)' : '' }}
          <textarea v-model="form.catatan" rows="3" maxlength="2000" :required="parah" :class="masukan"></textarea>
        </label>

        <div class="flex flex-wrap items-center gap-3">
          <button class="eq-btn-utama" :disabled="form.processing">Simpan laporan</button>
        </div>
        <p v-for="(e, k) in form.errors" :key="k" class="text-[11px] text-red-600">{{ e }}</p>
      </form>
    </section>
    <section v-else :class="kartu">
      <p class="text-[12px] text-stone-600">Laporan kinerja bulanan dimulai sesudah izin mulai kerja terbit.</p>
    </section>

    <!-- ═══════════ grafik ═══════════ -->
    <section v-if="kumulatif.bulan" class="grid gap-4 lg:grid-cols-2">
      <KartuGrafik judul="Jam kerja per bulan" catatan="Dua belas bulan terakhir masa kontrak." :angka="`${angka(kumulatif.jam, 0)} jam`">
        <Kolom :label="tren.label" :deret="[{ nama: 'Jam kerja', nilai: tren.jam }]" satuan="jam" />
        <template #tabel>
          <table>
            <thead><tr><th class="text-left">Bulan</th><th class="text-right">Jam</th><th class="text-right">Kasus</th></tr></thead>
            <tbody><tr v-for="(l, i) in tren.label" :key="l + i"><td>{{ l }}</td><td class="text-right">{{ angka(tren.jam[i], 0) }}</td><td class="text-right">{{ tren.kasus[i] ?? '—' }}</td></tr></tbody>
          </table>
        </template>
      </KartuGrafik>
      <KartuGrafik judul="Frequency rate per bulan" catatan="Kasus kecelakaan tambang per 1.000.000 jam kerja." :angka="`kumulatif ${angka(kumulatif.fr)}`">
        <Garis :label="tren.label" :deret="[{ nama: 'FR', nilai: tren.fr }]" />
        <template #tabel>
          <table>
            <thead><tr><th class="text-left">Bulan</th><th class="text-right">FR</th></tr></thead>
            <tbody><tr v-for="(l, i) in tren.label" :key="l + i"><td>{{ l }}</td><td class="text-right">{{ angka(tren.fr[i]) }}</td></tr></tbody>
          </table>
        </template>
      </KartuGrafik>
    </section>

    <!-- ═══════════ per bulan ═══════════ -->
    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Laporan per bulan</h2>
      <p v-if="!bulan.length" class="mt-2 text-[12px] text-stone-400">Belum ada bulan masa kerja.</p>
      <div v-else class="mt-3 overflow-x-auto">
        <table class="w-full min-w-[860px] text-[12px]">
          <thead>
            <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
              <th class="py-2 pr-3">Bulan</th><th class="py-2 pr-3">Laporan</th><th class="py-2 pr-3 text-right">Pekerja</th><th class="py-2 pr-3 text-right">Jam</th>
              <th class="py-2 pr-3 text-right">R/B/M</th><th class="py-2 pr-3 text-right">FR</th><th class="py-2 pr-3 text-right">SR</th>
              <th class="py-2 pr-3 text-right">Inspeksi kontraktor</th><th class="py-2 pr-3 text-right">Inspeksi kami</th><th class="py-2"></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="b in bulan" :key="b.nilai" class="border-t border-stone-100">
              <td class="py-2 pr-3 font-bold text-cam-ink">{{ b.label }}<span class="block text-[10.5px] font-normal text-stone-400">batas {{ b.batas }}</span></td>
              <td class="py-2 pr-3"><span class="rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="statusLapor(b).kelas">{{ statusLapor(b).teks }}</span></td>
              <td class="py-2 pr-3 text-right">{{ b.data ? b.data.jumlah_pekerja : '—' }}</td>
              <td class="py-2 pr-3 text-right">{{ b.data ? angka(b.data.jam_kerja, 0) : '—' }}</td>
              <td class="py-2 pr-3 text-right" :class="b.kasus ? 'font-bold text-red-700' : ''">{{ b.data ? `${b.data.kecelakaan_ringan}/${b.data.kecelakaan_berat}/${b.data.kecelakaan_mati}` : '—' }}</td>
              <td class="py-2 pr-3 text-right">{{ angka(b.fr) }}</td>
              <td class="py-2 pr-3 text-right">{{ angka(b.sr) }}</td>
              <td class="py-2 pr-3 text-right">{{ b.data ? `${b.data.inspeksi_realisasi}/${b.data.inspeksi_rencana}` : '—' }}<span v-if="b.realisasi !== null" class="block text-[10.5px] text-stone-400">{{ b.realisasi }}%</span></td>
              <td class="py-2 pr-3 text-right">{{ b.inspeksiPemberi }}<span v-if="b.skorPemberi !== null" class="block text-[10.5px] text-stone-400">skor {{ b.skorPemberi }}%</span></td>
              <td class="py-2 text-right"><button v-if="kontrak.bolehIsi" type="button" class="text-[11px] font-bold text-cam-orange-dark" @click="ubah(b)">{{ b.ada ? 'Ubah' : 'Isi' }}</button></td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
