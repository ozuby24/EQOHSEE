<script setup lang="ts">
/**
 * Logbook TPS limbah B3 (Update 82): limbah masuk TPS dan penyerahannya.
 *
 * Batas simpan dihitung server saat dicatat (Permen LHK 6/2021 Pasal 79)
 * dari tanggal limbah dihasilkan; perkiraan di borang hanya pratinjau.
 * Penyerahan mengeluarkan kelompok tertua lebih dulu, hanya kepada
 * pengangkut dan penerima yang izinnya berlaku pada tanggal itu.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import LimbahNav from '../../Components/LimbahNav.vue';

type Pilihan = { id: number; label: string };
type Kelompok = {
  id: number; nomor: string; tps: string | null; tpsId: number; jenisId: number; jenis: string | null; kategori: number | null; satuan: string | null;
  dihasilkan: string | null; masuk: string | null; sumberKegiatan: string | null; jumlah: number; sisa: number; kemasanLabel: string;
  jumlahKemasan: number | null; berlabel: boolean; masaSimpanHari: number; dasarMasa: string; batasSimpan: string | null; sisaHari: number | null;
  catatan: string | null; bolehBatal: boolean; bolehLabel?: boolean;
};
type Keluar = {
  id: number; nomor: string; tanggal: string | null; tps: string | null; jenis: string | null; satuan: string | null; jumlah: number;
  tujuanLabel: string; pengangkut: string | null; penerima: string | null; nomorManifes: string | null; kendaraan: string | null;
  catatan: string | null; bolehBatal: boolean;
};

const props = defineProps<{
  saring: { dari: string; sampai: string; tps: number | null };
  bersisa: Kelompok[];
  masuk: Kelompok[];
  keluar: Keluar[];
  sisa: Array<{ tpsId: number; jenisId: number; sisa: number; satuan: string | null }>;
  opsi: {
    tps: Pilihan[]; semuaTps: Pilihan[];
    jenis: Array<{ id: number; label: string; satuan: string; masaHari: number; masaDasar: string }>;
    pengangkut: Pilihan[];
    penerima: Record<string, Pilihan[]>;
    kemasan: Array<{ value: string; label: string }>;
    tujuan: Array<{ value: string; label: string }>;
    hari: string;
  };
  bolehKelola: boolean;
  tautan: Record<string, string>;
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const untuk = (pola: string, id: number) => pola.replace('__ID__', String(id));
const angka = (v: number | null | undefined, d = 2) => v === null || v === undefined ? '—' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);
const teksSisa = (s: number | null) => {
  if (s === null) return '—';
  if (s < 0) return `lewat ${Math.abs(s)} hari`;
  return s === 0 ? 'batasnya hari ini' : `${s} hari lagi`;
};
const warnaSisa = (s: number | null) => s === null ? 'text-stone-500' : s < 0 ? 'font-bold text-red-700' : s <= 14 ? 'font-bold text-amber-700' : 'text-stone-600';

/* ═══════════ saringan ═══════════ */
const saringan = ref({ tps: props.saring.tps ?? '', dari: props.saring.dari, sampai: props.saring.sampai });
function terapkan() {
  router.get(props.tautan.logbook, {
    tps: saringan.value.tps || undefined, dari: saringan.value.dari, sampai: saringan.value.sampai,
  }, { preserveScroll: true });
}
const tautanCetak = computed(() => {
  const q = new URLSearchParams();
  if (props.saring.tps) q.set('tps', String(props.saring.tps));
  q.set('dari', props.saring.dari);
  q.set('sampai', props.saring.sampai);
  return `${props.tautan.cetak}?${q.toString()}`;
});

/* ═══════════ limbah masuk ═══════════ */
const formMasuk = useForm({
  tps_id: (props.saring.tps ?? props.opsi.tps[0]?.id ?? '') as number | string,
  jenis_id: '' as number | string,
  tanggal_dihasilkan: props.opsi.hari,
  tanggal_masuk: props.opsi.hari,
  sumber_kegiatan: '',
  jumlah: '' as number | string,
  kemasan: 'drum',
  jumlah_kemasan: '' as number | string,
  berlabel: true,
  catatan: '',
});
const jenisMasuk = computed(() => props.opsi.jenis.find((j) => j.id === Number(formMasuk.jenis_id)) ?? null);
const perkiraanBatas = computed(() => {
  if (!jenisMasuk.value || !formMasuk.tanggal_dihasilkan) return null;
  const t = new Date(`${formMasuk.tanggal_dihasilkan}T00:00:00Z`);
  t.setUTCDate(t.getUTCDate() + jenisMasuk.value.masaHari);
  return t.toISOString().slice(0, 10).split('-').reverse().join('-');
});
watch(() => formMasuk.tanggal_dihasilkan, (v) => {
  if (v && formMasuk.tanggal_masuk < v) formMasuk.tanggal_masuk = v;
});
function simpanMasuk() {
  formMasuk.post(props.tautan.simpanMasuk, {
    preserveScroll: true,
    onSuccess: () => formMasuk.reset('jumlah', 'jumlah_kemasan', 'sumber_kegiatan', 'catatan'),
  });
}

/* ═══════════ penyerahan ═══════════ */
const formKeluar = useForm({
  tps_id: (props.saring.tps ?? '') as number | string,
  jenis_id: '' as number | string,
  tanggal: props.opsi.hari,
  jumlah: '' as number | string,
  tujuan: 'pengolahan',
  pengangkut_id: '' as number | string,
  penerima_id: '' as number | string,
  nomor_manifes: '',
  kendaraan: '',
  catatan: '',
});
const tpsBerisi = computed(() => props.opsi.semuaTps.filter((t) => props.sisa.some((s) => s.tpsId === t.id)));
const jenisKeluar = computed(() => props.sisa
  .filter((s) => s.tpsId === Number(formKeluar.tps_id))
  .map((s) => ({ ...s, label: props.opsi.jenis.find((j) => j.id === s.jenisId)?.label ?? `Jenis ${s.jenisId}` })));
const sisaPilihan = computed(() => jenisKeluar.value.find((s) => s.jenisId === Number(formKeluar.jenis_id)) ?? null);
const penerimaPilihan = computed(() => props.opsi.penerima[formKeluar.tujuan] ?? []);
watch(() => formKeluar.tps_id, () => { formKeluar.jenis_id = ''; });
watch(() => formKeluar.tujuan, () => { formKeluar.penerima_id = ''; });
function semuaSisa() {
  if (sisaPilihan.value) formKeluar.jumlah = sisaPilihan.value.sisa;
}
function simpanKeluar() {
  formKeluar.post(props.tautan.simpanKeluar, {
    preserveScroll: true,
    onSuccess: () => formKeluar.reset('jenis_id', 'jumlah', 'nomor_manifes', 'kendaraan', 'catatan'),
  });
}

/* ═══════════ tindakan per baris ═══════════ */
const batalMasukId = ref<number | null>(null);
const batalKeluarId = ref<number | null>(null);
const manifes = ref<Record<number, string>>({});
const sibuk = ref(false);
function kirim(url: string, data: Record<string, string> = {}) {
  sibuk.value = true;
  router.post(url, data, { preserveScroll: true, onFinish: () => { sibuk.value = false; batalMasukId.value = null; batalKeluarId.value = null; } });
}
function simpanManifes(k: Keluar) {
  const n = (manifes.value[k.id] ?? '').trim();
  if (n) kirim(untuk(props.tautan.manifes, k.id), { nomor_manifes: n });
}
</script>

<template>
  <Head title="Logbook TPS Limbah B3" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <LimbahNav :tautan="tautan" aktif="logbook" />

    <!-- ═══════════ saringan ═══════════ -->
    <section :class="kartu">
      <form class="grid items-end gap-3 md:grid-cols-5" @submit.prevent="terapkan">
        <label class="text-[11px] font-bold text-stone-600">TPS
          <select v-model="saringan.tps" :class="masukan">
            <option value="">Seluruh TPS</option>
            <option v-for="t in opsi.semuaTps" :key="t.id" :value="t.id">{{ t.label }}</option>
          </select>
        </label>
        <label class="text-[11px] font-bold text-stone-600">Dari tanggal
          <input v-model="saringan.dari" type="date" required :class="masukan" />
        </label>
        <label class="text-[11px] font-bold text-stone-600">Sampai tanggal
          <input v-model="saringan.sampai" type="date" required :class="masukan" />
        </label>
        <button type="submit" class="rounded-lg bg-cam-ink px-4 py-2 text-[12px] font-bold text-white">Terapkan</button>
        <a :href="tautanCetak" target="_blank" class="rounded-lg border border-stone-200 px-4 py-2 text-center text-[12px] font-bold text-stone-600">Cetak logbook</a>
      </form>
    </section>

    <!-- ═══════════ borang ═══════════ -->
    <section class="grid gap-4 lg:grid-cols-2">
      <div :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Catat limbah masuk TPS</h2>
        <p class="text-[11.5px] text-stone-500">Satu baris untuk limbah sejenis yang dihasilkan pada tanggal yang sama. Batas simpan dihitung sejak tanggal dihasilkan.</p>
        <p v-if="!opsi.tps.length || !opsi.jenis.length" class="mt-2 text-[12px] text-amber-700">
          Daftarkan TPS dan jenis limbahnya lebih dulu di <Link :href="tautan.daftar" class="font-bold hover:underline">data limbah B3</Link>.
        </p>
        <form v-else class="mt-3 space-y-3" @submit.prevent="simpanMasuk">
          <div class="grid gap-3 sm:grid-cols-2">
            <label class="text-[11px] font-bold text-stone-600">TPS
              <select v-model="formMasuk.tps_id" required :class="masukan">
                <option v-for="t in opsi.tps" :key="t.id" :value="t.id">{{ t.label }}</option>
              </select>
              <span v-if="formMasuk.errors.tps_id" class="mt-1 block font-normal text-red-700">{{ formMasuk.errors.tps_id }}</span>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Jenis limbah
              <select v-model="formMasuk.jenis_id" required :class="masukan">
                <option value="" disabled>Pilih jenis</option>
                <option v-for="j in opsi.jenis" :key="j.id" :value="j.id">{{ j.label }}</option>
              </select>
              <span v-if="formMasuk.errors.jenis_id" class="mt-1 block font-normal text-red-700">{{ formMasuk.errors.jenis_id }}</span>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Tanggal dihasilkan
              <input v-model="formMasuk.tanggal_dihasilkan" type="date" required :max="opsi.hari" :class="masukan" />
              <span v-if="formMasuk.errors.tanggal_dihasilkan" class="mt-1 block font-normal text-red-700">{{ formMasuk.errors.tanggal_dihasilkan }}</span>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Tanggal masuk TPS
              <input v-model="formMasuk.tanggal_masuk" type="date" required :min="formMasuk.tanggal_dihasilkan" :max="opsi.hari" :class="masukan" />
              <span v-if="formMasuk.errors.tanggal_masuk" class="mt-1 block font-normal text-red-700">{{ formMasuk.errors.tanggal_masuk }}</span>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Jumlah<span v-if="jenisMasuk"> ({{ jenisMasuk.satuan }})</span>
              <input v-model="formMasuk.jumlah" type="number" min="0.01" step="0.01" required :class="masukan" />
              <span v-if="formMasuk.errors.jumlah" class="mt-1 block font-normal text-red-700">{{ formMasuk.errors.jumlah }}</span>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Sumber kegiatan
              <input v-model="formMasuk.sumber_kegiatan" type="text" maxlength="150" placeholder="mis. bengkel alat berat" :class="masukan" />
            </label>
            <label class="text-[11px] font-bold text-stone-600">Kemasan
              <select v-model="formMasuk.kemasan" required :class="masukan">
                <option v-for="k in opsi.kemasan" :key="k.value" :value="k.value">{{ k.label }}</option>
              </select>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Jumlah kemasan
              <input v-model="formMasuk.jumlah_kemasan" type="number" min="0" max="60000" :class="masukan" />
            </label>
          </div>
          <label class="flex items-start gap-2 text-[11.5px] text-stone-600">
            <input v-model="formMasuk.berlabel" type="checkbox" class="mt-0.5 rounded border-stone-300" />
            <span>Kemasan sudah berlabel dan bersimbol (nama limbah, identitas penghasil, tanggal dihasilkan, tanggal pengemasan).</span>
          </label>
          <label class="block text-[11px] font-bold text-stone-600">Catatan
            <input v-model="formMasuk.catatan" type="text" maxlength="300" :class="masukan" />
          </label>
          <p v-if="jenisMasuk" class="rounded-lg bg-sky-50 px-3 py-2 text-[11.5px] text-sky-800">
            Perkiraan batas simpan <span class="font-bold">{{ perkiraanBatas }}</span> ({{ jenisMasuk.masaHari }} hari). {{ jenisMasuk.masaDasar }}.
            Angka akhirnya dihitung saat disimpan, termasuk jumlah yang dicatat ini.
          </p>
          <button type="submit" class="rounded-lg bg-cam-ink px-4 py-2 text-[12px] font-bold text-white disabled:opacity-50" :disabled="formMasuk.processing">Catat masuk TPS</button>
        </form>
      </div>

      <div :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Serahkan kepada pihak berizin</h2>
        <p class="text-[11.5px] text-stone-500">Kelompok tertua keluar lebih dulu. Hanya pengangkut dan penerima yang izinnya berlaku pada tanggal penyerahan yang dapat dipilih.</p>
        <p v-if="!bolehKelola" class="mt-2 text-[12px] text-stone-500">Penyerahan dicatat admin, KTT, atau petugas OHSE.</p>
        <p v-else-if="!tpsBerisi.length" class="mt-2 text-[12px] text-stone-400">TPS kosong; tidak ada yang dapat diserahkan.</p>
        <form v-else class="mt-3 space-y-3" @submit.prevent="simpanKeluar">
          <div class="grid gap-3 sm:grid-cols-2">
            <label class="text-[11px] font-bold text-stone-600">TPS
              <select v-model="formKeluar.tps_id" required :class="masukan">
                <option value="" disabled>Pilih TPS</option>
                <option v-for="t in tpsBerisi" :key="t.id" :value="t.id">{{ t.label }}</option>
              </select>
              <span v-if="formKeluar.errors.tps_id" class="mt-1 block font-normal text-red-700">{{ formKeluar.errors.tps_id }}</span>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Jenis limbah
              <select v-model="formKeluar.jenis_id" required :class="masukan">
                <option value="" disabled>Pilih jenis</option>
                <option v-for="j in jenisKeluar" :key="j.jenisId" :value="j.jenisId">{{ j.label }} (sisa {{ angka(j.sisa) }} {{ j.satuan }})</option>
              </select>
              <span v-if="formKeluar.errors.jenis_id" class="mt-1 block font-normal text-red-700">{{ formKeluar.errors.jenis_id }}</span>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Tanggal penyerahan
              <input v-model="formKeluar.tanggal" type="date" required :max="opsi.hari" :class="masukan" />
              <span v-if="formKeluar.errors.tanggal" class="mt-1 block font-normal text-red-700">{{ formKeluar.errors.tanggal }}</span>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Jumlah<span v-if="sisaPilihan"> ({{ sisaPilihan.satuan }})</span>
              <span class="mt-1 flex gap-2">
                <input v-model="formKeluar.jumlah" type="number" min="0.01" step="0.01" :max="sisaPilihan?.sisa" required aria-label="Jumlah yang diserahkan" class="w-full rounded-lg border-stone-200 text-[12px]" />
                <button type="button" class="shrink-0 rounded-lg border border-stone-200 px-2 text-[11px] font-bold text-stone-600" :disabled="!sisaPilihan" @click="semuaSisa">Semua</button>
              </span>
              <span v-if="formKeluar.errors.jumlah" class="mt-1 block font-normal text-red-700">{{ formKeluar.errors.jumlah }}</span>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Tujuan
              <select v-model="formKeluar.tujuan" required :class="masukan">
                <option v-for="t in opsi.tujuan" :key="t.value" :value="t.value">{{ t.label }}</option>
              </select>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Pengangkut
              <select v-model="formKeluar.pengangkut_id" required :class="masukan">
                <option value="" disabled>{{ opsi.pengangkut.length ? 'Pilih pengangkut' : 'Belum ada pengangkut berizin' }}</option>
                <option v-for="p in opsi.pengangkut" :key="p.id" :value="p.id">{{ p.label }}</option>
              </select>
              <span v-if="formKeluar.errors.pengangkut_id" class="mt-1 block font-normal text-red-700">{{ formKeluar.errors.pengangkut_id }}</span>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Penerima
              <select v-model="formKeluar.penerima_id" required :class="masukan">
                <option value="" disabled>{{ penerimaPilihan.length ? 'Pilih penerima' : 'Belum ada penerima berizin untuk tujuan ini' }}</option>
                <option v-for="p in penerimaPilihan" :key="p.id" :value="p.id">{{ p.label }}</option>
              </select>
              <span v-if="formKeluar.errors.penerima_id" class="mt-1 block font-normal text-red-700">{{ formKeluar.errors.penerima_id }}</span>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Nomor manifes
              <input v-model="formKeluar.nomor_manifes" type="text" maxlength="60" placeholder="boleh dilengkapi kemudian" :class="masukan" />
            </label>
            <label class="text-[11px] font-bold text-stone-600">Kendaraan
              <input v-model="formKeluar.kendaraan" type="text" maxlength="40" placeholder="nomor polisi" :class="masukan" />
            </label>
            <label class="text-[11px] font-bold text-stone-600">Catatan
              <input v-model="formKeluar.catatan" type="text" maxlength="300" :class="masukan" />
            </label>
          </div>
          <button type="submit" class="rounded-lg bg-cam-ink px-4 py-2 text-[12px] font-bold text-white disabled:opacity-50" :disabled="formKeluar.processing">Catat penyerahan</button>
        </form>
      </div>
    </section>

    <!-- ═══════════ isi TPS ═══════════ -->
    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Tersimpan di TPS sekarang</h2>
      <p class="text-[11.5px] text-stone-500">Kelompok yang masih bersisa, tertua lebih dulu.</p>
      <p v-if="!bersisa.length" class="mt-2 text-[12px] text-stone-400">Tidak ada limbah tersimpan{{ saring.tps ? ' di TPS ini' : '' }}.</p>
      <div v-else class="mt-3 overflow-x-auto">
        <table class="w-full min-w-[900px] text-[12px]">
          <thead>
            <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
              <th class="py-2 pr-3">Nomor</th><th class="py-2 pr-3">Jenis</th><th class="py-2 pr-3">TPS</th><th class="py-2 pr-3">Dihasilkan</th>
              <th class="py-2 pr-3 text-right">Sisa</th><th class="py-2 pr-3">Kemasan</th><th class="py-2 pr-3">Batas simpan</th><th class="py-2"></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="k in bersisa" :key="k.id" class="border-t border-stone-100 align-top">
              <td class="py-2 pr-3 font-bold text-cam-ink">{{ k.nomor }}</td>
              <td class="py-2 pr-3">{{ k.jenis }}<span v-if="k.sumberKegiatan" class="block text-[10.5px] text-stone-500">{{ k.sumberKegiatan }}</span></td>
              <td class="py-2 pr-3">{{ k.tps }}</td>
              <td class="py-2 pr-3">{{ k.dihasilkan }}<span class="block text-[10.5px] text-stone-500">masuk {{ k.masuk }}</span></td>
              <td class="py-2 pr-3 text-right">{{ angka(k.sisa) }} {{ k.satuan }}<span v-if="k.sisa < k.jumlah" class="block text-[10.5px] text-stone-500">dari {{ angka(k.jumlah) }}</span></td>
              <td class="py-2 pr-3">
                {{ k.jumlahKemasan ? `${k.jumlahKemasan} ` : '' }}{{ k.kemasanLabel }}
                <span v-if="!k.berlabel" class="block text-[10.5px] font-bold text-amber-700">belum berlabel</span>
              </td>
              <td class="py-2 pr-3">
                {{ k.batasSimpan }} <span class="block text-[10.5px]" :class="warnaSisa(k.sisaHari)">{{ teksSisa(k.sisaHari) }}</span>
                <span class="block text-[10px] text-stone-400">{{ k.masaSimpanHari }} hari · {{ k.dasarMasa }}</span>
              </td>
              <td class="py-2 text-right text-[11px] font-bold">
                <button v-if="k.bolehLabel" type="button" class="block text-cam-orange-dark hover:underline" :disabled="sibuk" @click="kirim(untuk(tautan.labelMasuk, k.id))">Tandai berlabel</button>
                <template v-if="k.bolehBatal">
                  <button v-if="batalMasukId !== k.id" type="button" class="text-red-700 hover:underline" @click="batalMasukId = k.id">Batalkan</button>
                  <span v-else class="flex justify-end gap-2">
                    <button type="button" class="text-red-700 hover:underline" :disabled="sibuk" @click="kirim(untuk(tautan.batalMasuk, k.id))">Ya, batalkan</button>
                    <button type="button" class="text-stone-500 hover:underline" @click="batalMasukId = null">Tidak</button>
                  </span>
                </template>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- ═══════════ logbook periode ═══════════ -->
    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Logbook masuk, {{ saring.dari.split('-').reverse().join('-') }} sampai {{ saring.sampai.split('-').reverse().join('-') }}</h2>
      <p v-if="!masuk.length" class="mt-2 text-[12px] text-stone-400">Tidak ada limbah masuk pada rentang ini.</p>
      <div v-else class="mt-3 overflow-x-auto">
        <table class="w-full min-w-[820px] text-[12px]">
          <thead>
            <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
              <th class="py-2 pr-3">Nomor</th><th class="py-2 pr-3">Masuk</th><th class="py-2 pr-3">Jenis</th><th class="py-2 pr-3">TPS</th>
              <th class="py-2 pr-3 text-right">Jumlah</th><th class="py-2 pr-3 text-right">Sisa</th><th class="py-2">Batas simpan</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="k in masuk" :key="k.id" class="border-t border-stone-100">
              <td class="py-2 pr-3 font-bold text-cam-ink">{{ k.nomor }}</td>
              <td class="py-2 pr-3">{{ k.masuk }}<span class="block text-[10.5px] text-stone-500">dihasilkan {{ k.dihasilkan }}</span></td>
              <td class="py-2 pr-3">{{ k.jenis }}</td>
              <td class="py-2 pr-3">{{ k.tps }}</td>
              <td class="py-2 pr-3 text-right">{{ angka(k.jumlah) }} {{ k.satuan }}</td>
              <td class="py-2 pr-3 text-right" :class="k.sisa > 0 ? 'text-cam-ink' : 'text-stone-400'">{{ k.sisa > 0 ? angka(k.sisa) : 'habis' }}</td>
              <td class="py-2">{{ k.batasSimpan }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Logbook keluar, {{ saring.dari.split('-').reverse().join('-') }} sampai {{ saring.sampai.split('-').reverse().join('-') }}</h2>
      <p v-if="!keluar.length" class="mt-2 text-[12px] text-stone-400">Tidak ada penyerahan pada rentang ini.</p>
      <div v-else class="mt-3 overflow-x-auto">
        <table class="w-full min-w-[960px] text-[12px]">
          <thead>
            <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
              <th class="py-2 pr-3">Nomor</th><th class="py-2 pr-3">Tanggal</th><th class="py-2 pr-3">Jenis</th><th class="py-2 pr-3 text-right">Jumlah</th>
              <th class="py-2 pr-3">Tujuan</th><th class="py-2 pr-3">Pengangkut dan penerima</th><th class="py-2 pr-3">Manifes</th><th class="py-2"></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="k in keluar" :key="k.id" class="border-t border-stone-100 align-top">
              <td class="py-2 pr-3 font-bold text-cam-ink">{{ k.nomor }}</td>
              <td class="py-2 pr-3">{{ k.tanggal }}<span class="block text-[10.5px] text-stone-500">{{ k.tps }}</span></td>
              <td class="py-2 pr-3">{{ k.jenis }}</td>
              <td class="py-2 pr-3 text-right">{{ angka(k.jumlah) }} {{ k.satuan }}</td>
              <td class="py-2 pr-3">{{ k.tujuanLabel }}</td>
              <td class="py-2 pr-3">{{ k.pengangkut || '—' }}<span class="block text-[10.5px] text-stone-500">{{ k.penerima || '—' }}<template v-if="k.kendaraan"> · {{ k.kendaraan }}</template></span></td>
              <td class="py-2 pr-3">
                <span v-if="k.nomorManifes">{{ k.nomorManifes }}</span>
                <span v-else-if="bolehKelola" class="flex gap-1">
                  <input v-model="manifes[k.id]" type="text" maxlength="60" :aria-label="`Nomor manifes ${k.nomor}`" placeholder="nomor manifes" class="w-36 rounded-lg border-stone-200 text-[11.5px]" />
                  <button type="button" class="rounded-lg border border-stone-200 px-2 text-[11px] font-bold text-stone-600" :disabled="sibuk || !(manifes[k.id] ?? '').trim()" @click="simpanManifes(k)">Simpan</button>
                </span>
                <span v-else class="font-bold text-amber-700">belum ada</span>
              </td>
              <td class="py-2 text-right text-[11px] font-bold">
                <template v-if="k.bolehBatal">
                  <button v-if="batalKeluarId !== k.id" type="button" class="text-red-700 hover:underline" @click="batalKeluarId = k.id">Batalkan</button>
                  <span v-else class="flex justify-end gap-2">
                    <button type="button" class="text-red-700 hover:underline" :disabled="sibuk" @click="kirim(untuk(tautan.batalKeluar, k.id))">Ya, batalkan</button>
                    <button type="button" class="text-stone-500 hover:underline" @click="batalKeluarId = null">Tidak</button>
                  </span>
                </template>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
