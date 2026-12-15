<script setup lang="ts">
/**
 * Data limbah B3 (Update 82): jenis limbah yang dihasilkan, TPS beserta
 * persetujuannya, dan pihak penerima berizin. Diubah oleh admin, KTT,
 * atau petugas OHSE; dibaca seluruh pengguna modul.
 *
 * Masa simpan yang tampil dihitung server dengan laju saat ini (Permen
 * LHK 6/2021 Pasal 79); kelompok yang sudah tercatat tidak ikut berubah.
 */
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import LimbahNav from '../../Components/LimbahNav.vue';

type Opsi = { value: string | number; label: string };
type Jenis = {
  id: number; kode: string; nama: string; label: string; kategori: number; sumber: string; sumberLabel: string;
  karakteristik: string[]; karakteristikLabel: string; wujud: string; satuan: string; kgPerSatuan: number;
  lajuKgHari: number | null; masaSimpanHari: number | null; aktif: boolean; keterangan: string | null;
  lajuKini: number; masaKini: number; masaDasar: string; terpakai: number;
};
type Tps = {
  id: number; kode: string; nama: string; fasilitas: string; fasilitasLabel: string; lokasi: string | null; koordinat: string | null;
  nomorPersetujuan: string | null; tanggalPersetujuan: string | null; tanggalPersetujuanIsi: string | null; kapasitasKg: number | null;
  aktif: boolean; keterangan: string | null;
};
type Pihak = {
  id: number; nama: string; peran: string; peranLabel: string; nomorIzin: string | null; berlaku: string | null; berlakuIsi: string | null;
  sisaHari: number | null; alamat: string | null; kontak: string | null; aktif: boolean;
};

const props = defineProps<{
  jenis: Jenis[];
  tps: Tps[];
  pihak: Pihak[];
  opsi: {
    kategori: Opsi[]; sumber: Opsi[]; karakteristik: Opsi[]; wujud: Opsi[]; satuan: Opsi[]; fasilitas: Opsi[]; peran: Opsi[];
    umum: Array<{ kode: string; nama: string; kategori: number; wujud: string; satuan: string; kg: number }>;
    hariIzin: number;
  };
  bolehKelola: boolean;
  tautan: Record<string, string>;
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const untuk = (pola: string, id: number) => pola.replace('__ID__', String(id));
const angka = (v: number | null | undefined, d = 2) => v === null || v === undefined ? '—' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);

const tab = ref<'jenis' | 'tps' | 'pihak'>('jenis');
const TAB: Array<{ kunci: 'jenis' | 'tps' | 'pihak'; label: string }> = [
  { kunci: 'jenis', label: 'Jenis limbah' },
  { kunci: 'tps', label: 'TPS' },
  { kunci: 'pihak', label: 'Pihak berizin' },
];

/* ═══════════ jenis limbah ═══════════ */
const jenisId = ref<number | null>(null);
const kosongJenis = () => ({
  kode: '', nama: '', kategori: 2 as number, sumber: 'tidak_spesifik', karakteristik: [] as string[], wujud: 'padat', satuan: 'kg',
  kg_per_satuan: 1 as number | string, laju_kg_hari: '' as number | string, masa_simpan_hari: '' as number | string, aktif: true, keterangan: '',
});
const formJenis = useForm(kosongJenis());
function isiUmum(u: { kode: string; nama: string; kategori: number; wujud: string; satuan: string; kg: number }) {
  jenisId.value = null;
  Object.assign(formJenis, kosongJenis(), { kode: u.kode, nama: u.nama, kategori: u.kategori, wujud: u.wujud, satuan: u.satuan, kg_per_satuan: u.kg });
}
function ubahJenis(j: Jenis) {
  jenisId.value = j.id;
  Object.assign(formJenis, {
    kode: j.kode, nama: j.nama, kategori: j.kategori, sumber: j.sumber, karakteristik: [...j.karakteristik], wujud: j.wujud, satuan: j.satuan,
    kg_per_satuan: j.kgPerSatuan, laju_kg_hari: j.lajuKgHari ?? '', masa_simpan_hari: j.masaSimpanHari ?? '', aktif: j.aktif, keterangan: j.keterangan ?? '',
  });
  formJenis.clearErrors();
}
function batalJenis() {
  jenisId.value = null;
  Object.assign(formJenis, kosongJenis());
  formJenis.clearErrors();
}
function simpanJenis() {
  const selesai = { preserveScroll: true, onSuccess: () => batalJenis() };
  if (jenisId.value) formJenis.put(untuk(props.tautan.ubahJenis, jenisId.value), selesai);
  else formJenis.post(props.tautan.simpanJenis, selesai);
}
/** Kode berawalan A berkategori 1, B berkategori 2 (Lampiran IX PP 22/2021). */
function tebakKategori() {
  const a = formJenis.kode.trim().charAt(0).toUpperCase();
  if (a === 'A') formJenis.kategori = 1;
  if (a === 'B') formJenis.kategori = 2;
}

/* ═══════════ TPS ═══════════ */
const tpsId = ref<number | null>(null);
const kosongTps = () => ({
  kode: '', nama: '', fasilitas: 'bangunan', lokasi: '', koordinat: '', nomor_persetujuan: '', tanggal_persetujuan: '',
  kapasitas_kg: '' as number | string, aktif: true, keterangan: '',
});
const formTps = useForm(kosongTps());
function ubahTps(t: Tps) {
  tpsId.value = t.id;
  Object.assign(formTps, {
    kode: t.kode, nama: t.nama, fasilitas: t.fasilitas, lokasi: t.lokasi ?? '', koordinat: t.koordinat ?? '',
    nomor_persetujuan: t.nomorPersetujuan ?? '', tanggal_persetujuan: t.tanggalPersetujuanIsi ?? '', kapasitas_kg: t.kapasitasKg ?? '',
    aktif: t.aktif, keterangan: t.keterangan ?? '',
  });
  formTps.clearErrors();
}
function batalTps() {
  tpsId.value = null;
  Object.assign(formTps, kosongTps());
  formTps.clearErrors();
}
function simpanTps() {
  const selesai = { preserveScroll: true, onSuccess: () => batalTps() };
  if (tpsId.value) formTps.put(untuk(props.tautan.ubahTps, tpsId.value), selesai);
  else formTps.post(props.tautan.simpanTps, selesai);
}

/* ═══════════ pihak berizin ═══════════ */
const pihakId = ref<number | null>(null);
const kosongPihak = () => ({ nama: '', peran: 'pengangkut', nomor_izin: '', izin_berlaku_sampai: '', alamat: '', kontak: '', aktif: true });
const formPihak = useForm(kosongPihak());
function ubahPihak(p: Pihak) {
  pihakId.value = p.id;
  Object.assign(formPihak, {
    nama: p.nama, peran: p.peran, nomor_izin: p.nomorIzin ?? '', izin_berlaku_sampai: p.berlakuIsi ?? '',
    alamat: p.alamat ?? '', kontak: p.kontak ?? '', aktif: p.aktif,
  });
  formPihak.clearErrors();
}
function batalPihak() {
  pihakId.value = null;
  Object.assign(formPihak, kosongPihak());
  formPihak.clearErrors();
}
function simpanPihak() {
  const selesai = { preserveScroll: true, onSuccess: () => batalPihak() };
  if (pihakId.value) formPihak.put(untuk(props.tautan.ubahPihak, pihakId.value), selesai);
  else formPihak.post(props.tautan.simpanPihak, selesai);
}
const warnaIzin = (s: number | null) => s === null ? 'text-stone-500' : s < 0 ? 'font-bold text-red-700' : s <= props.opsi.hariIzin ? 'font-bold text-amber-700' : 'text-stone-600';
</script>

<template>
  <Head title="Data Limbah B3" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <LimbahNav :tautan="tautan" aktif="daftar" />

    <div class="flex flex-wrap gap-2">
      <button
        v-for="t in TAB" :key="t.kunci" type="button"
        class="rounded-lg px-3 py-1.5 text-[12px] font-bold"
        :class="tab === t.kunci ? 'bg-cam-orange-dark text-white' : 'bg-stone-100 text-stone-600'"
        @click="tab = t.kunci"
      >{{ t.label }}</button>
    </div>

    <!-- ═══════════ jenis limbah ═══════════ -->
    <template v-if="tab === 'jenis'">
      <section :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Jenis limbah B3</h2>
        <p class="text-[11.5px] text-stone-500">Masa simpan saat ini dihitung dari kategori, sumber, dan laju harian (yang dinyatakan atau rata-rata 90 hari logbook, mana yang lebih besar).</p>
        <p v-if="!jenis.length" class="mt-2 text-[12px] text-stone-400">Belum ada jenis limbah.</p>
        <div v-else class="mt-3 overflow-x-auto">
          <table class="w-full min-w-[900px] text-[12px]">
            <thead>
              <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
                <th class="py-2 pr-3">Kode</th><th class="py-2 pr-3">Nama</th><th class="py-2 pr-3">Kategori dan sumber</th><th class="py-2 pr-3">Satuan</th>
                <th class="py-2 pr-3 text-right">Laju kg/hari</th><th class="py-2 pr-3">Masa simpan saat ini</th><th class="py-2"></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="j in jenis" :key="j.id" class="border-t border-stone-100 align-top" :class="j.aktif ? '' : 'opacity-60'">
                <td class="py-2 pr-3 font-bold text-cam-ink">{{ j.kode }}</td>
                <td class="py-2 pr-3">{{ j.nama }}<span v-if="j.karakteristikLabel" class="block text-[10.5px] text-stone-500">{{ j.karakteristikLabel }}</span><span v-if="!j.aktif" class="block text-[10.5px] text-stone-500">nonaktif</span></td>
                <td class="py-2 pr-3">Kategori {{ j.kategori }}<span class="block text-[10.5px] text-stone-500">{{ j.sumberLabel }}</span></td>
                <td class="py-2 pr-3">{{ j.satuan }}<span v-if="j.satuan !== 'kg'" class="block text-[10.5px] text-stone-500">{{ angka(j.kgPerSatuan, 3) }} kg per {{ j.satuan }}</span></td>
                <td class="py-2 pr-3 text-right">{{ angka(j.lajuKini) }}<span v-if="j.lajuKgHari !== null" class="block text-[10.5px] text-stone-500">dinyatakan {{ angka(j.lajuKgHari) }}</span></td>
                <td class="py-2 pr-3"><span class="font-bold">{{ j.masaKini }} hari</span><span class="block text-[10.5px] text-stone-500">{{ j.masaDasar }}</span></td>
                <td class="py-2 text-right"><button v-if="bolehKelola" type="button" class="text-[11px] font-bold text-cam-orange-dark hover:underline" @click="ubahJenis(j)">Ubah</button></td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <section v-if="bolehKelola" :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">{{ jenisId ? 'Ubah jenis limbah' : 'Tambah jenis limbah' }}</h2>
        <div v-if="!jenisId" class="mt-2 flex flex-wrap items-center gap-2 text-[11px]">
          <span class="text-stone-500">Isian cepat:</span>
          <button v-for="u in opsi.umum" :key="u.kode" type="button" class="rounded-full border border-stone-200 px-2.5 py-1 font-bold text-stone-600 hover:border-cam-orange-dark" @click="isiUmum(u)">{{ u.kode }} {{ u.nama }}</button>
        </div>
        <form class="mt-3 space-y-3" @submit.prevent="simpanJenis">
          <div class="grid gap-3 md:grid-cols-4">
            <label class="text-[11px] font-bold text-stone-600">Kode limbah
              <input v-model="formJenis.kode" type="text" required maxlength="20" placeholder="mis. B105d" :class="masukan" @change="tebakKategori" />
              <span v-if="formJenis.errors.kode" class="mt-1 block font-normal text-red-700">{{ formJenis.errors.kode }}</span>
            </label>
            <label class="text-[11px] font-bold text-stone-600 md:col-span-3">Nama
              <input v-model="formJenis.nama" type="text" required maxlength="150" :class="masukan" />
              <span v-if="formJenis.errors.nama" class="mt-1 block font-normal text-red-700">{{ formJenis.errors.nama }}</span>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Kategori
              <select v-model="formJenis.kategori" required :class="masukan">
                <option v-for="o in opsi.kategori" :key="o.value" :value="o.value">{{ o.label }}</option>
              </select>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Sumber
              <select v-model="formJenis.sumber" required :class="masukan">
                <option v-for="o in opsi.sumber" :key="o.value" :value="o.value">{{ o.label }}</option>
              </select>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Wujud
              <select v-model="formJenis.wujud" required :class="masukan">
                <option v-for="o in opsi.wujud" :key="o.value" :value="o.value">{{ o.label }}</option>
              </select>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Satuan catat
              <select v-model="formJenis.satuan" required :class="masukan">
                <option v-for="o in opsi.satuan" :key="o.value" :value="o.value">{{ o.label }}</option>
              </select>
              <span v-if="formJenis.errors.satuan" class="mt-1 block font-normal text-red-700">{{ formJenis.errors.satuan }}</span>
            </label>
            <label v-if="formJenis.satuan !== 'kg'" class="text-[11px] font-bold text-stone-600">Berat per {{ formJenis.satuan }} (kg)
              <input v-model="formJenis.kg_per_satuan" type="number" min="0.001" step="0.001" required :class="masukan" />
              <span v-if="formJenis.errors.kg_per_satuan" class="mt-1 block font-normal text-red-700">{{ formJenis.errors.kg_per_satuan }}</span>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Laju dinyatakan (kg/hari)
              <input v-model="formJenis.laju_kg_hari" type="number" min="0" step="0.01" placeholder="dari rincian teknis" :class="masukan" />
            </label>
            <label class="text-[11px] font-bold text-stone-600">Masa simpan perusahaan (hari)
              <input v-model="formJenis.masa_simpan_hari" type="number" min="1" max="365" placeholder="hanya bila lebih ketat" :class="masukan" />
              <span v-if="formJenis.errors.masa_simpan_hari" class="mt-1 block font-normal text-red-700">{{ formJenis.errors.masa_simpan_hari }}</span>
            </label>
          </div>
          <fieldset class="text-[11px] font-bold text-stone-600">
            <legend>Karakteristik</legend>
            <div class="mt-1 flex flex-wrap gap-3 font-normal">
              <label v-for="o in opsi.karakteristik" :key="o.value" class="flex items-center gap-1.5">
                <input v-model="formJenis.karakteristik" type="checkbox" :value="o.value" class="rounded border-stone-300" /> {{ o.label }}
              </label>
            </div>
          </fieldset>
          <div class="grid gap-3 md:grid-cols-4">
            <label class="text-[11px] font-bold text-stone-600 md:col-span-3">Keterangan
              <input v-model="formJenis.keterangan" type="text" maxlength="1000" :class="masukan" />
            </label>
            <label class="flex items-center gap-2 self-end pb-2 text-[11.5px] text-stone-600">
              <input v-model="formJenis.aktif" type="checkbox" class="rounded border-stone-300" /> Aktif
            </label>
          </div>
          <div class="flex gap-2">
            <button type="submit" class="rounded-lg bg-cam-ink px-4 py-2 text-[12px] font-bold text-white disabled:opacity-50" :disabled="formJenis.processing">{{ jenisId ? 'Simpan perubahan' : 'Tambah jenis' }}</button>
            <button v-if="jenisId" type="button" class="rounded-lg border border-stone-200 px-4 py-2 text-[12px] font-bold text-stone-600" @click="batalJenis">Batal</button>
          </div>
        </form>
      </section>
    </template>

    <!-- ═══════════ TPS ═══════════ -->
    <template v-if="tab === 'tps'">
      <section :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Tempat penyimpanan sementara (TPS)</h2>
        <p v-if="!tps.length" class="mt-2 text-[12px] text-stone-400">Belum ada TPS.</p>
        <div v-else class="mt-3 overflow-x-auto">
          <table class="w-full min-w-[820px] text-[12px]">
            <thead>
              <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
                <th class="py-2 pr-3">Kode</th><th class="py-2 pr-3">Nama dan lokasi</th><th class="py-2 pr-3">Fasilitas</th><th class="py-2 pr-3">Persetujuan</th>
                <th class="py-2 pr-3 text-right">Kapasitas</th><th class="py-2"></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="t in tps" :key="t.id" class="border-t border-stone-100 align-top" :class="t.aktif ? '' : 'opacity-60'">
                <td class="py-2 pr-3 font-bold text-cam-ink">{{ t.kode }}</td>
                <td class="py-2 pr-3">{{ t.nama }}<span class="block text-[10.5px] text-stone-500">{{ [t.lokasi, t.koordinat].filter(Boolean).join(' · ') || '—' }}</span></td>
                <td class="py-2 pr-3">{{ t.fasilitasLabel }}</td>
                <td class="py-2 pr-3" :class="t.nomorPersetujuan ? '' : 'font-bold text-amber-700'">{{ t.nomorPersetujuan || 'belum dicatat' }}<span v-if="t.tanggalPersetujuan" class="block text-[10.5px] text-stone-500">{{ t.tanggalPersetujuan }}</span></td>
                <td class="py-2 pr-3 text-right">{{ t.kapasitasKg ? angka(t.kapasitasKg) + ' kg' : '—' }}</td>
                <td class="py-2 text-right"><button v-if="bolehKelola" type="button" class="text-[11px] font-bold text-cam-orange-dark hover:underline" @click="ubahTps(t)">Ubah</button></td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <section v-if="bolehKelola" :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">{{ tpsId ? 'Ubah TPS' : 'Tambah TPS' }}</h2>
        <form class="mt-3 space-y-3" @submit.prevent="simpanTps">
          <div class="grid gap-3 md:grid-cols-4">
            <label class="text-[11px] font-bold text-stone-600">Kode
              <input v-model="formTps.kode" type="text" required maxlength="30" placeholder="mis. TPS-01" :class="masukan" />
              <span v-if="formTps.errors.kode" class="mt-1 block font-normal text-red-700">{{ formTps.errors.kode }}</span>
            </label>
            <label class="text-[11px] font-bold text-stone-600 md:col-span-2">Nama
              <input v-model="formTps.nama" type="text" required maxlength="150" :class="masukan" />
            </label>
            <label class="text-[11px] font-bold text-stone-600">Fasilitas
              <select v-model="formTps.fasilitas" required :class="masukan">
                <option v-for="o in opsi.fasilitas" :key="o.value" :value="o.value">{{ o.label }}</option>
              </select>
            </label>
            <label class="text-[11px] font-bold text-stone-600 md:col-span-2">Lokasi
              <input v-model="formTps.lokasi" type="text" maxlength="150" :class="masukan" />
            </label>
            <label class="text-[11px] font-bold text-stone-600">Koordinat
              <input v-model="formTps.koordinat" type="text" maxlength="60" placeholder="lintang, bujur" :class="masukan" />
            </label>
            <label class="text-[11px] font-bold text-stone-600">Kapasitas (kg)
              <input v-model="formTps.kapasitas_kg" type="number" min="0" step="1" :class="masukan" />
            </label>
            <label class="text-[11px] font-bold text-stone-600 md:col-span-2">Nomor persetujuan atau rincian teknis
              <input v-model="formTps.nomor_persetujuan" type="text" maxlength="120" :class="masukan" />
            </label>
            <label class="text-[11px] font-bold text-stone-600">Tanggal persetujuan
              <input v-model="formTps.tanggal_persetujuan" type="date" :class="masukan" />
              <span v-if="formTps.errors.tanggal_persetujuan" class="mt-1 block font-normal text-red-700">{{ formTps.errors.tanggal_persetujuan }}</span>
            </label>
            <label class="flex items-center gap-2 self-end pb-2 text-[11.5px] text-stone-600">
              <input v-model="formTps.aktif" type="checkbox" class="rounded border-stone-300" /> Aktif
            </label>
          </div>
          <span v-if="formTps.errors.aktif" class="block text-[11px] text-red-700">{{ formTps.errors.aktif }}</span>
          <label class="block text-[11px] font-bold text-stone-600">Keterangan
            <input v-model="formTps.keterangan" type="text" maxlength="1000" :class="masukan" />
          </label>
          <div class="flex gap-2">
            <button type="submit" class="rounded-lg bg-cam-ink px-4 py-2 text-[12px] font-bold text-white disabled:opacity-50" :disabled="formTps.processing">{{ tpsId ? 'Simpan perubahan' : 'Tambah TPS' }}</button>
            <button v-if="tpsId" type="button" class="rounded-lg border border-stone-200 px-4 py-2 text-[12px] font-bold text-stone-600" @click="batalTps">Batal</button>
          </div>
        </form>
      </section>
    </template>

    <!-- ═══════════ pihak berizin ═══════════ -->
    <template v-if="tab === 'pihak'">
      <section :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Pihak penerima berizin</h2>
        <p class="text-[11.5px] text-stone-500">Pihak yang memegang lebih dari satu izin (mis. pengangkut sekaligus pengolah) didaftarkan sekali untuk tiap perannya. Penyerahan ditolak bila izinnya tidak berlaku pada tanggal itu.</p>
        <p v-if="!pihak.length" class="mt-2 text-[12px] text-stone-400">Belum ada pihak berizin.</p>
        <div v-else class="mt-3 overflow-x-auto">
          <table class="w-full min-w-[760px] text-[12px]">
            <thead>
              <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
                <th class="py-2 pr-3">Nama</th><th class="py-2 pr-3">Peran</th><th class="py-2 pr-3">Nomor izin</th><th class="py-2 pr-3">Berlaku sampai</th><th class="py-2"></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="p in pihak" :key="p.id" class="border-t border-stone-100 align-top" :class="p.aktif ? '' : 'opacity-60'">
                <td class="py-2 pr-3 font-bold text-cam-ink">{{ p.nama }}<span v-if="p.alamat" class="block text-[10.5px] font-normal text-stone-500">{{ p.alamat }}</span></td>
                <td class="py-2 pr-3">{{ p.peranLabel }}</td>
                <td class="py-2 pr-3">{{ p.nomorIzin || '—' }}</td>
                <td class="py-2 pr-3" :class="warnaIzin(p.sisaHari)">
                  {{ p.berlaku || 'tidak dibatasi' }}
                  <span v-if="p.sisaHari !== null" class="block text-[10.5px]">{{ p.sisaHari < 0 ? `habis ${Math.abs(p.sisaHari)} hari lalu` : `${p.sisaHari} hari lagi` }}</span>
                </td>
                <td class="py-2 text-right"><button v-if="bolehKelola" type="button" class="text-[11px] font-bold text-cam-orange-dark hover:underline" @click="ubahPihak(p)">Ubah</button></td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <section v-if="bolehKelola" :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">{{ pihakId ? 'Ubah pihak berizin' : 'Tambah pihak berizin' }}</h2>
        <form class="mt-3 space-y-3" @submit.prevent="simpanPihak">
          <div class="grid gap-3 md:grid-cols-3">
            <label class="text-[11px] font-bold text-stone-600">Nama perusahaan
              <input v-model="formPihak.nama" type="text" required maxlength="150" :class="masukan" />
              <span v-if="formPihak.errors.nama" class="mt-1 block font-normal text-red-700">{{ formPihak.errors.nama }}</span>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Peran
              <select v-model="formPihak.peran" required :class="masukan">
                <option v-for="o in opsi.peran" :key="o.value" :value="o.value">{{ o.label }}</option>
              </select>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Nomor izin
              <input v-model="formPihak.nomor_izin" type="text" required maxlength="120" :class="masukan" />
              <span v-if="formPihak.errors.nomor_izin" class="mt-1 block font-normal text-red-700">{{ formPihak.errors.nomor_izin }}</span>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Izin berlaku sampai
              <input v-model="formPihak.izin_berlaku_sampai" type="date" :class="masukan" />
            </label>
            <label class="text-[11px] font-bold text-stone-600">Alamat
              <input v-model="formPihak.alamat" type="text" maxlength="200" :class="masukan" />
            </label>
            <label class="text-[11px] font-bold text-stone-600">Kontak
              <input v-model="formPihak.kontak" type="text" maxlength="100" :class="masukan" />
            </label>
          </div>
          <label class="flex items-center gap-2 text-[11.5px] text-stone-600">
            <input v-model="formPihak.aktif" type="checkbox" class="rounded border-stone-300" /> Aktif
          </label>
          <div class="flex gap-2">
            <button type="submit" class="rounded-lg bg-cam-ink px-4 py-2 text-[12px] font-bold text-white disabled:opacity-50" :disabled="formPihak.processing">{{ pihakId ? 'Simpan perubahan' : 'Tambah pihak' }}</button>
            <button v-if="pihakId" type="button" class="rounded-lg border border-stone-200 px-4 py-2 text-[12px] font-bold text-stone-600" @click="batalPihak">Batal</button>
          </div>
        </form>
      </section>
    </template>
  </div>
</template>
