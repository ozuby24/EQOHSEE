<script setup lang="ts">
/**
 * Titik penaatan air limbah (Update 84).
 *
 * Tiap titik penaatan adalah titik pemantauan terdaftar di saluran keluar
 * kolam pengendap (Kepmen LH 113/2003 Pasal 8), dengan persetujuan teknis
 * atau izin pembuangannya, baku mutunya sendiri, kolam yang memberi pH dan
 * debit harian, dan jadwal uji laboratorium bulanan. Seluruh angka
 * dihitung server dari data yang sudah disetujui; hasil uji dicatat lewat
 * rute pemantauan mutu Lingkungan supaya tetap ditinjau.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AirNav from '../../Components/AirNav.vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

type Opsi = { value: string; label: string };
type Slot = { awal: string; akhir: string; label: string; pendek: string; status: string; uji: number };
type Cakupan = { slot?: Slot[]; jumlah: number; wajib: number; terpenuhi: number; menunggu: number; terlewat: number; berjalan: number; belum: number; persen: number | null; lengkap: boolean };
type Izin = { kode: string; label: string; boleh: boolean; ket: string; sisa: number | null; sejak: string | null };
type Baku = {
  id: number; parameterId: number; kode: string | null; nama: string | null; satuan: string | null;
  kadarMin: number | null; kadarMaks: number | null; bebanMaks: number | null; batas: string; bermassa: boolean; acuan: string | null;
};
type BebanBulan = { label: string; kadar: number | null; volume: number; beban: number | null };
type Lab = {
  parameterId: number; kode: string | null; nama: string | null; satuan: string | null; batas: string; bebanMaks: number | null;
  cakupan: Cakupan & { slot: Slot[] }; uji: number; menunggu: number; min: number | null; maks: number | null; rata: number | null;
  lampau: number; bermassa: boolean; bebanTertinggi: number | null; bebanLampau: number;
  bebanBulan: { bulan: BebanBulan[]; total: number; lengkap: boolean } | null;
  terakhir: { tanggal: string; nilai: number; lampau: boolean } | null;
};
type Harian = {
  hari: number; tercatat: number; menunggu: number; kosong: number | null; membuang: number; tanpaPh: number; phLampau: number;
  phMin: number | null; phMaks: number | null; debitLampau: number; volume: number; debitMaks: number | null; debitRata: number | null;
  hariTaat: number; ketaatan: number | null;
};
type Penaatan = {
  id: number; harian: Harian; lab: Lab[]; cakupan: Cakupan; ketaatanLab: number | null; ujiSah: number; ujiLampau: number;
  temuanJumlah: number; temuanDicatat: number; temuanDilapor: number;
};
type Titik = {
  id: number; titikId: number; kode: string; nama: string | null; label: string; lokasi: string | null; koordinat: string | null;
  kolamId: number | null; kolam: string | null; kegiatan: string; kegiatanLabel: string; badanAir: string | null;
  jenisIzin: string; jenisIzinLabel: string; izinNomor: string | null; izinTanggal: string | null; izinTanggalLabel: string | null;
  izinPenerbit: string | null; izinBerlakuSampai: string | null; izinBerlakuLabel: string | null; ujiCobaSampai: string | null;
  ujiCobaLabel: string | null; sloNomor: string | null; sloTanggal: string | null; sloTanggalLabel: string | null;
  debitMaks: number | null; debitMaksLdet: number | null; penerimaLaporan: string | null; aktif: boolean; catatan: string | null;
  izin: Izin; baku: Baku[]; penaatan: Penaatan | null;
};
type Peringatan = { kode: string; level: string; judul: string; ket: string; saran: string };

const props = defineProps<{
  periode: { tahun: number; triwulan: number; nama: string; awal: string; akhir: string; berakhir: boolean };
  triwulanOpsi: Array<{ tahun: number; triwulan: number; label: string }>;
  titik: Titik[];
  ringkas: {
    titik: number; izinBermasalah: number; membuang: number; tanpaPh: number; volume: number; ketaatanHarian: number | null;
    ujiSah: number; ujiLampau: number; ketaatanLab: number | null; cakupan: Cakupan; temuan: number; dicatat: number; dilaporkan: number;
  };
  alerts: Peringatan[];
  pilihanTitik: Array<{ id: number; label: string; jenis: string }>;
  kolam: Array<{ id: number; label: string; jenis: string; aktif: boolean }>;
  parameter: Array<{ id: number; kode: string; nama: string; satuan: string | null; bermassa: boolean }>;
  opsi: { kegiatan: Opsi[]; jenisIzin: Opsi[]; kepmen: Record<string, Record<string, [string, string, number | null, number | null]>>; kini: string };
  bolehKelola: boolean;
  tautan: Record<string, string | null>;
}>();

const { dialog, tanya, batal, lanjut } = useDialog();
const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const judulIsian = 'text-[11px] font-bold text-stone-500';
const url = (k: string) => props.tautan[k] ?? '';
const untuk = (k: string, id: number) => url(k).replace('__ID__', String(id));
const angka = (v: number | null | undefined, d = 2) => v === null || v === undefined ? '—' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);
const persen = (v: number | null | undefined) => v === null || v === undefined ? '—' : `${angka(v, 1)}%`;
const warnaPersen = (p: number | null | undefined) => p === null || p === undefined ? 'text-stone-500' : p >= 95 ? 'text-emerald-700' : p >= 80 ? 'text-amber-700' : 'text-red-700';

const warnaSlot: Record<string, string> = {
  terpenuhi: 'bg-emerald-50 text-emerald-700 border-emerald-200',
  menunggu: 'bg-amber-50 text-amber-800 border-amber-200',
  terlewat: 'bg-red-50 text-red-700 border-red-200',
  berjalan: 'bg-sky-50 text-sky-700 border-sky-200',
  belum: 'bg-stone-50 text-stone-500 border-stone-200',
  luar: 'bg-stone-50 text-stone-500 border-stone-200',
};
const tandaSlot: Record<string, string> = { terpenuhi: '✓', menunggu: '…', terlewat: '✕', berjalan: '○', belum: '·', luar: '·' };
const warnaIzin = (i: Izin) => i.boleh
  ? (i.kode === 'uji_coba' ? 'bg-sky-50 text-sky-700' : 'bg-emerald-50 text-emerald-700')
  : 'bg-red-50 text-red-700';

const pilihTriwulan = ref(`${props.periode.tahun}-${props.periode.triwulan}`);
function muat() {
  const [tahun, triwulan] = pilihTriwulan.value.split('-');
  router.get(url('limbah'), { tahun, triwulan }, { preserveScroll: true });
}

const aktif = computed(() => props.titik.filter((t) => t.aktif));
const nonaktif = computed(() => props.titik.filter((t) => !t.aktif));
const gulir = (id: string) => document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'center' });

/* ══════════ catat hasil uji laboratorium ══════════ */
const uji = useForm({
  penaatan: (aktif.value[0]?.id ?? '') as number | string, lingkungan_parameter_id: '' as number | string,
  tanggal: props.opsi.kini, nilai: '' as number | string, laboratorium: '', catatan: '',
});
const titikUji = computed(() => props.titik.find((t) => String(t.id) === String(uji.penaatan)));
function catatUji(t: Titik, l?: Lab) {
  uji.penaatan = t.id;
  uji.lingkungan_parameter_id = l?.parameterId ?? '';
  uji.clearErrors();
  gulir('form-uji');
}
function simpanUji() {
  const t = titikUji.value;
  if (!t) return;
  uji.transform((d) => ({
    titik_id: t.titikId, lingkungan_parameter_id: d.lingkungan_parameter_id, tanggal: d.tanggal, nilai: d.nilai,
    laboratorium: d.laboratorium, catatan: d.catatan,
  })).post(url('simpanPantau'), { preserveScroll: true, onSuccess: () => uji.reset('nilai', 'catatan') });
}

/* ══════════ baku mutu ══════════ */
const bk = useForm({
  penaatan: (aktif.value[0]?.id ?? '') as number | string, parameter_id: '' as number | string,
  kadar_min: '' as number | string, kadar_maks: '' as number | string, beban_maks_kg_hari: '' as number | string, acuan: '',
});
const parameterBaku = computed(() => props.parameter.find((p) => String(p.id) === String(bk.parameter_id)));
function ubahBaku(t: Titik, b?: Baku) {
  bk.clearErrors();
  Object.assign(bk, {
    penaatan: t.id, parameter_id: b?.parameterId ?? '', kadar_min: b?.kadarMin ?? '', kadar_maks: b?.kadarMaks ?? '',
    beban_maks_kg_hari: b?.bebanMaks ?? '', acuan: b?.acuan ?? '',
  });
  gulir('form-baku');
}
function simpanBaku() {
  bk.transform((d) => ({
    parameter_id: d.parameter_id, kadar_min: d.kadar_min === '' ? null : d.kadar_min, kadar_maks: d.kadar_maks === '' ? null : d.kadar_maks,
    beban_maks_kg_hari: d.beban_maks_kg_hari === '' ? null : d.beban_maks_kg_hari, acuan: d.acuan,
  })).post(untuk('simpanBaku', Number(bk.penaatan)), { preserveScroll: true, onSuccess: () => bk.reset('parameter_id', 'kadar_min', 'kadar_maks', 'beban_maks_kg_hari', 'acuan') });
}
const bakuDari = (t: Titik, l: Lab) => t.baku.find((b) => b.parameterId === l.parameterId);
async function hapusBaku(t: Titik, b: Baku | undefined) {
  if (!b) return;
  if (!await tanya({ judul: `Hapus baku mutu ${b.kode} di ${t.kode}?`, pesan: 'Parameter ini tidak lagi dinilai dan tidak lagi wajib diuji bulanan di titik ini.', labelAksi: 'Hapus', nada: 'bahaya' })) return;
  router.delete(untuk('hapusBaku', b.id), { preserveScroll: true });
}
async function isiKepmen(t: Titik) {
  if (!await tanya({ judul: `Isi baku mutu ${t.kode} dari Lampiran Kepmen?`, pesan: `${t.kegiatanLabel}. Parameter yang sudah ada di titik ini tidak diubah.`, labelAksi: 'Isi' })) return;
  router.post(untuk('bakuKepmen', t.id), {}, { preserveScroll: true });
}

/* ══════════ titik penaatan ══════════ */
const ubahId = ref<number | null>(null);
const tt = useForm({
  titik_id: '' as number | string, kode: '', nama: '', lokasi: '', lintang: '' as number | string, bujur: '' as number | string,
  water_sump_id: '' as number | string, kegiatan: 'penambangan', badan_air: '', jenis_izin: 'pertek',
  izin_nomor: '', izin_tanggal: '', izin_penerbit: '', izin_berlaku_sampai: '', uji_coba_sampai: '', slo_nomor: '', slo_tanggal: '',
  debit_maks_m3_hari: '' as number | string, penerima_laporan: '', aktif: true, catatan: '', isi_kepmen: true,
});
const titikBaru = computed(() => !ubahId.value && tt.titik_id === '');
const bakuContoh = computed(() => Object.entries(props.opsi.kepmen[tt.kegiatan] ?? {})
  .map(([kode, [, satuan, min, maks]]) => `${kode} ${min !== null && maks !== null ? `${min} sampai ${maks}` : `maks ${maks}`}${satuan !== '-' ? ' ' + satuan : ''}`).join(', '));
function ubahTitik(t: Titik) {
  ubahId.value = t.id;
  tt.clearErrors();
  Object.assign(tt, {
    titik_id: t.titikId, kode: t.kode, nama: t.nama ?? '', lokasi: t.lokasi ?? '', lintang: '', bujur: '',
    water_sump_id: t.kolamId ?? '', kegiatan: t.kegiatan, badan_air: t.badanAir ?? '', jenis_izin: t.jenisIzin,
    izin_nomor: t.izinNomor ?? '', izin_tanggal: t.izinTanggal ?? '', izin_penerbit: t.izinPenerbit ?? '',
    izin_berlaku_sampai: t.izinBerlakuSampai ?? '', uji_coba_sampai: t.ujiCobaSampai ?? '', slo_nomor: t.sloNomor ?? '',
    slo_tanggal: t.sloTanggal ?? '', debit_maks_m3_hari: t.debitMaks ?? '', penerima_laporan: t.penerimaLaporan ?? '',
    aktif: t.aktif, catatan: t.catatan ?? '', isi_kepmen: false,
  });
  gulir('form-titik');
}
function batalTitik() {
  ubahId.value = null;
  tt.reset();
  tt.clearErrors();
}
function simpanTitik() {
  const kosong = (v: unknown) => (v === '' ? null : v);
  const data = (d: Record<string, any>) => ({
    water_sump_id: kosong(d.water_sump_id), kegiatan: d.kegiatan, badan_air: d.badan_air, jenis_izin: d.jenis_izin,
    izin_nomor: d.izin_nomor, izin_tanggal: kosong(d.izin_tanggal), izin_penerbit: d.izin_penerbit,
    izin_berlaku_sampai: kosong(d.izin_berlaku_sampai), uji_coba_sampai: kosong(d.uji_coba_sampai), slo_nomor: d.slo_nomor,
    slo_tanggal: kosong(d.slo_tanggal), debit_maks_m3_hari: kosong(d.debit_maks_m3_hari), penerima_laporan: d.penerima_laporan,
    aktif: d.aktif, catatan: d.catatan,
  });
  if (ubahId.value) {
    tt.transform((d) => data(d)).put(untuk('ubahTitik', ubahId.value), { preserveScroll: true, onSuccess: batalTitik });
  } else {
    tt.transform((d) => ({
      ...data(d), titik_id: kosong(d.titik_id), kode: d.kode, nama: d.nama, lokasi: d.lokasi,
      lintang: kosong(d.lintang), bujur: kosong(d.bujur), isi_kepmen: d.isi_kepmen,
    })).post(url('simpanTitik'), { preserveScroll: true, onSuccess: batalTitik });
  }
}
const literDetik = computed(() => tt.debit_maks_m3_hari === '' ? null : Number(tt.debit_maks_m3_hari) * 1000 / 86400);
</script>

<template>
  <Head title="Titik Penaatan Air Limbah" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <AirNav :tautan="props.tautan" aktif="limbah" />

    <section :class="kartu" class="flex flex-wrap items-end justify-between gap-3">
      <label :class="judulIsian" class="min-w-[260px]">Triwulan
        <select v-model="pilihTriwulan" :class="masukan" @change="muat">
          <option v-for="s in triwulanOpsi" :key="`${s.tahun}-${s.triwulan}`" :value="`${s.tahun}-${s.triwulan}`">{{ s.label }}</option>
        </select>
      </label>
      <p class="max-w-[620px] text-[11.5px] text-stone-500">
        pH dan debit harian diambil dari catatan harian kolam sumber yang sudah disetujui. Seluruh parameter baku mutu wajib diuji
        laboratorium terakreditasi paling sedikit sebulan sekali, dan baku mutu setiap saat tidak boleh dilampaui (Kepmen LH 113/2003 Pasal 3 dan 10).
      </p>
      <a :href="url('cetak')" class="eq-btn-lain">Cetak laporan triwulan</a>
    </section>

    <section v-if="alerts.length" class="grid gap-3 md:grid-cols-2">
      <div v-for="a in alerts" :key="a.kode" class="rounded-2xl border p-4" :class="a.level === 'tinggi' ? 'border-red-100 bg-red-50' : 'border-amber-100 bg-amber-50'">
        <b class="text-[12px]" :class="a.level === 'tinggi' ? 'text-red-700' : 'text-amber-700'">{{ a.judul }}</b>
        <p class="mt-1 text-[11px] text-stone-600">{{ a.ket }}</p>
        <p class="mt-2 border-t border-black/5 pt-2 text-[11px] text-stone-700"><span class="font-bold">Tindakan: </span>{{ a.saran }}</p>
      </div>
    </section>

    <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Titik penaatan aktif</p>
        <p class="mt-1 text-[26px] font-extrabold text-cam-ink">{{ ringkas.titik }}</p>
        <p class="text-[11px]" :class="ringkas.izinBermasalah ? 'text-red-700' : 'text-stone-500'">
          {{ ringkas.izinBermasalah ? `${ringkas.izinBermasalah} tanpa izin membuang yang berlaku` : 'Semua berizin membuang' }}
        </p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Ketaatan harian (pH dan debit)</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="warnaPersen(ringkas.ketaatanHarian)">{{ persen(ringkas.ketaatanHarian) }}</p>
        <p class="text-[11px] text-stone-500">{{ ringkas.membuang }} hari membuang · {{ angka(ringkas.volume, 0) }} m³<span v-if="ringkas.tanpaPh" class="text-amber-700"> · {{ ringkas.tanpaPh }} tanpa pH</span></p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Ketaatan uji laboratorium</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="warnaPersen(ringkas.ketaatanLab)">{{ persen(ringkas.ketaatanLab) }}</p>
        <p class="text-[11px] text-stone-500">
          {{ ringkas.ujiSah }} hasil disetujui<span v-if="ringkas.ujiLampau" class="text-red-700"> · {{ ringkas.ujiLampau }} melampaui</span>
          · cakupan bulanan {{ persen(ringkas.cakupan.persen) }}
        </p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Pelampauan {{ periode.nama }}</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="ringkas.temuan ? 'text-red-700' : 'text-emerald-700'">{{ ringkas.temuan }}</p>
        <p class="text-[11px] text-stone-500">
          {{ ringkas.dicatat }} dicatat · {{ ringkas.dilaporkan }} dilaporkan ·
          <Link :href="url('laporanLimbah')" class="font-bold hover:underline">buka pelampauan</Link>
        </p>
      </div>
    </section>

    <!-- ═══════════ titik penaatan ═══════════ -->
    <p v-if="!titik.length" :class="kartu" class="text-[12px] text-stone-500">
      Belum ada titik penaatan. Daftarkan titik di saluran keluar setiap kolam pengendap yang airnya dibuang ke sungai atau badan air lain.
    </p>
    <section v-for="t in aktif" :key="t.id" :class="kartu" class="space-y-4">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 class="text-[14px] font-bold text-cam-ink">{{ t.kode }} <span class="font-normal text-stone-500">{{ t.nama }}</span></h2>
          <p class="text-[11px] text-stone-500">
            {{ t.kegiatanLabel }}<span v-if="t.kolam"> · kolam {{ t.kolam }}</span><span v-else class="text-amber-700"> · kolam sumber belum ditautkan</span>
            <span v-if="t.badanAir"> · ke {{ t.badanAir }}</span><span v-if="t.koordinat"> · {{ t.koordinat }}</span>
          </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" :class="warnaIzin(t.izin)">{{ t.izin.label }}</span>
          <button v-if="bolehKelola" type="button" class="text-[11px] font-bold text-stone-500" @click="ubahTitik(t)">Ubah titik</button>
        </div>
      </div>

      <div class="grid gap-3 text-[11.5px] md:grid-cols-3">
        <div class="rounded-xl border border-stone-100 p-3">
          <p class="font-bold text-stone-600">{{ t.jenisIzinLabel }}</p>
          <p v-if="t.izinNomor" class="text-stone-600">{{ t.izinNomor }} · {{ t.izinTanggalLabel }}<span v-if="t.izinPenerbit"> · {{ t.izinPenerbit }}</span></p>
          <p v-if="t.jenisIzin === 'pertek'" class="text-stone-500">
            Uji coba sampai {{ t.ujiCobaLabel || '—' }} · SLO {{ t.sloNomor ? `${t.sloNomor} (${t.sloTanggalLabel})` : 'belum terbit' }}
          </p>
          <p v-else class="text-stone-500">Berlaku sampai {{ t.izinBerlakuLabel || 'tidak dicatat' }}</p>
          <p class="mt-1" :class="t.izin.boleh ? 'text-stone-500' : 'font-bold text-red-700'">{{ t.izin.ket }}</p>
        </div>
        <div class="rounded-xl border border-stone-100 p-3">
          <p class="font-bold text-stone-600">Debit dan pH harian</p>
          <template v-if="t.penaatan">
            <p class="text-stone-600">
              {{ t.penaatan.harian.membuang }} hari membuang dari {{ t.penaatan.harian.hari }} hari · {{ angka(t.penaatan.harian.volume, 0) }} m³
            </p>
            <p class="text-stone-500">
              Debit rata-rata {{ angka(t.penaatan.harian.debitRata, 0) }}, tertinggi {{ angka(t.penaatan.harian.debitMaks, 0) }} m³/hari ·
              batas {{ t.debitMaks === null ? 'tidak ditetapkan' : `${angka(t.debitMaks, 0)} m³/hari (${angka(t.debitMaksLdet, 1)} L/detik)` }}
            </p>
            <p class="text-stone-500">pH {{ angka(t.penaatan.harian.phMin, 2) }} sampai {{ angka(t.penaatan.harian.phMaks, 2) }}</p>
            <p class="mt-1">
              <span :class="warnaPersen(t.penaatan.harian.ketaatan)" class="font-bold">Ketaatan {{ persen(t.penaatan.harian.ketaatan) }}</span>
              <span v-if="t.penaatan.harian.tanpaPh" class="text-amber-700"> · {{ t.penaatan.harian.tanpaPh }} hari tanpa pH</span>
              <span v-if="t.penaatan.harian.phLampau" class="text-red-700"> · {{ t.penaatan.harian.phLampau }} hari pH di luar baku</span>
              <span v-if="t.penaatan.harian.debitLampau" class="text-red-700"> · {{ t.penaatan.harian.debitLampau }} hari debit melampaui</span>
              <span v-if="t.penaatan.harian.kosong" class="text-amber-700"> · {{ t.penaatan.harian.kosong }} hari tanpa catatan</span>
              <span v-if="t.penaatan.harian.menunggu" class="text-stone-500"> · {{ t.penaatan.harian.menunggu }} menunggu tinjauan</span>
            </p>
          </template>
        </div>
        <div class="rounded-xl border border-stone-100 p-3">
          <p class="font-bold text-stone-600">Uji laboratorium bulanan</p>
          <template v-if="t.penaatan">
            <p class="text-stone-600">Cakupan {{ persen(t.penaatan.cakupan.persen) }}: {{ t.penaatan.cakupan.terpenuhi }} dari {{ t.penaatan.cakupan.wajib }} slot</p>
            <p class="text-stone-500">{{ t.penaatan.ujiSah }} hasil disetujui<span v-if="t.penaatan.ujiLampau" class="text-red-700"> · {{ t.penaatan.ujiLampau }} melampaui</span></p>
            <p class="mt-1">
              <span :class="warnaPersen(t.penaatan.ketaatanLab)" class="font-bold">Ketaatan {{ persen(t.penaatan.ketaatanLab) }}</span>
              <span v-if="t.penaatan.temuanJumlah" class="text-stone-500"> · pelampauan {{ t.penaatan.temuanDicatat }}/{{ t.penaatan.temuanJumlah }} dicatat</span>
            </p>
          </template>
        </div>
      </div>

      <p v-if="!t.baku.length" class="text-[12px] text-amber-700">Titik ini belum punya baku mutu, jadi pelampauan dan kewajiban uji bulanannya belum terhitung.</p>
      <div v-else-if="t.penaatan" class="overflow-x-auto">
        <table class="w-full min-w-[980px] text-[12px]">
          <thead>
            <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
              <th class="py-2 pr-3">Parameter</th><th class="py-2 pr-3">Baku mutu</th><th class="py-2 pr-3">Uji bulanan</th>
              <th class="py-2 pr-3">Hasil disetujui</th><th class="py-2 pr-3">Beban pencemaran</th><th class="py-2"></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="l in t.penaatan.lab" :key="l.parameterId" class="border-t border-stone-100 align-top">
              <td class="py-2 pr-3"><b class="text-cam-ink">{{ l.kode }}</b><br><span class="text-[11px] text-stone-500">{{ l.nama }}</span></td>
              <td class="py-2 pr-3">
                {{ l.batas }}
                <span v-if="l.bebanMaks !== null" class="block text-[11px] text-stone-500">beban maks {{ angka(l.bebanMaks) }} kg/hari</span>
              </td>
              <td class="py-2 pr-3">
                <div class="flex flex-wrap gap-1">
                  <span v-for="s in l.cakupan.slot" :key="s.awal" class="rounded border px-1.5 py-0.5 text-[10.5px] font-bold" :class="warnaSlot[s.status]" :title="s.label">
                    {{ tandaSlot[s.status] }} {{ s.pendek }}
                  </span>
                  <span v-if="!l.cakupan.slot.length" class="text-[11px] text-stone-400">belum jatuh tempo</span>
                </div>
                <span v-if="l.menunggu" class="mt-1 block text-[11px] text-amber-700">{{ l.menunggu }} menunggu tinjauan</span>
              </td>
              <td class="py-2 pr-3">
                <template v-if="l.uji">
                  {{ l.uji }} uji · {{ angka(l.min, 3) }} sampai {{ angka(l.maks, 3) }}<span v-if="l.satuan && l.satuan !== '-'"> {{ l.satuan }}</span>
                  <span v-if="l.terakhir" class="block text-[11px]" :class="l.terakhir.lampau ? 'font-bold text-red-700' : 'text-stone-500'">
                    terakhir {{ angka(l.terakhir.nilai, 3) }} ({{ l.terakhir.tanggal }})
                  </span>
                  <span v-if="l.lampau" class="block text-[11px] font-bold text-red-700">{{ l.lampau }} melampaui</span>
                </template>
                <span v-else class="text-stone-400">belum ada</span>
              </td>
              <td class="py-2 pr-3">
                <template v-if="l.bermassa && l.bebanBulan">
                  tertinggi {{ angka(l.bebanTertinggi) }} kg/hari
                  <span class="block text-[11px] text-stone-500">
                    triwulan {{ angka(l.bebanBulan.total, 1) }} kg<span v-if="!l.bebanBulan.lengkap"> (ada bulan tanpa uji)</span>
                  </span>
                  <span v-if="l.bebanLampau" class="block text-[11px] font-bold text-red-700">{{ l.bebanLampau }} melampaui beban maks</span>
                </template>
                <span v-else class="text-stone-400">—</span>
              </td>
              <td class="whitespace-nowrap py-2 text-right text-[11px]">
                <button type="button" class="py-1 font-bold text-cam-orange-dark" @click="catatUji(t, l)">Catat hasil</button>
                <template v-if="bolehKelola">
                  <br><button type="button" class="py-1 text-stone-500" @click="ubahBaku(t, bakuDari(t, l))">Ubah baku</button>
                  <br><button type="button" class="py-1 text-stone-400" @click="hapusBaku(t, bakuDari(t, l))">Hapus</button>
                </template>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-if="bolehKelola" class="flex flex-wrap gap-4 text-[11.5px]">
        <button type="button" class="font-bold text-cam-orange-dark" @click="ubahBaku(t)">+ Baku mutu</button>
        <button type="button" class="font-bold text-stone-500" @click="isiKepmen(t)">Isi dari Lampiran Kepmen</button>
      </div>
    </section>

    <section v-if="nonaktif.length" :class="kartu">
      <h2 class="text-[13px] font-bold text-cam-ink">Titik penaatan nonaktif</h2>
      <ul class="mt-2 space-y-1 text-[12px] text-stone-600">
        <li v-for="t in nonaktif" :key="t.id" class="flex justify-between gap-3">
          <span>{{ t.label }} · {{ t.izin.label }}</span>
          <button v-if="bolehKelola" type="button" class="text-[11px] font-bold text-stone-500" @click="ubahTitik(t)">Ubah</button>
        </li>
      </ul>
    </section>

    <!-- ═══════════ catat hasil uji ═══════════ -->
    <section v-if="aktif.length" id="form-uji" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Catat hasil uji laboratorium</h2>
      <p class="text-[11.5px] text-stone-500">Tersimpan sebagai draf di Pemantauan Mutu modul Lingkungan, lalu diajukan dan disetujui seperti biasa. Hanya hasil yang disetujui yang terhitung.</p>
      <form class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3" @submit.prevent="simpanUji">
        <label :class="judulIsian">Titik penaatan
          <select v-model="uji.penaatan" :class="masukan" required>
            <option v-for="t in aktif" :key="t.id" :value="t.id">{{ t.label }}</option>
          </select>
        </label>
        <label :class="judulIsian">Parameter
          <select v-model="uji.lingkungan_parameter_id" :class="masukan" required>
            <option value="" disabled>Pilih parameter</option>
            <option v-for="b in titikUji?.baku ?? []" :key="b.parameterId" :value="b.parameterId">{{ b.kode }} · {{ b.nama }} ({{ b.batas }})</option>
          </select>
        </label>
        <label :class="judulIsian">Tanggal contoh
          <input v-model="uji.tanggal" type="date" :max="opsi.kini" :class="masukan" required>
        </label>
        <label :class="judulIsian">Hasil
          <input v-model="uji.nilai" type="number" step="any" :class="masukan" required>
        </label>
        <label :class="judulIsian">Laboratorium
          <input v-model="uji.laboratorium" type="text" maxlength="150" :class="masukan" placeholder="Laboratorium terakreditasi">
        </label>
        <label :class="judulIsian">Catatan
          <input v-model="uji.catatan" type="text" maxlength="2000" :class="masukan">
        </label>
        <div class="sm:col-span-2 lg:col-span-3 flex items-center gap-3">
          <button class="eq-btn-utama" :disabled="uji.processing">Simpan sebagai draf</button>
          <Link :href="url('pemantauan')" class="text-[11.5px] font-bold text-stone-500 hover:underline">Ajukan dan setujui di Pemantauan Mutu</Link>
        </div>
      </form>
      <p v-for="(e, k) in uji.errors" :key="k" class="mt-1 text-[11px] text-red-600">{{ e }}</p>
    </section>

    <!-- ═══════════ baku mutu ═══════════ -->
    <section v-if="bolehKelola && titik.length" id="form-baku" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Baku mutu titik</h2>
      <p class="text-[11.5px] text-stone-500">Pakai angka persetujuan teknis titiknya. Beban pencemaran maksimum hanya berlaku untuk parameter bersatuan mg/L.</p>
      <form class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3" @submit.prevent="simpanBaku">
        <label :class="judulIsian">Titik penaatan
          <select v-model="bk.penaatan" :class="masukan" required>
            <option v-for="t in titik" :key="t.id" :value="t.id">{{ t.label }}</option>
          </select>
        </label>
        <label :class="judulIsian">Parameter
          <select v-model="bk.parameter_id" :class="masukan" required>
            <option value="" disabled>Pilih parameter air</option>
            <option v-for="p in parameter" :key="p.id" :value="p.id">{{ p.kode }} · {{ p.nama }}{{ p.satuan ? ` (${p.satuan})` : '' }}</option>
          </select>
        </label>
        <label :class="judulIsian">Acuan
          <input v-model="bk.acuan" type="text" maxlength="200" :class="masukan" placeholder="mis. Persetujuan teknis nomor ...">
        </label>
        <label :class="judulIsian">Kadar minimum
          <input v-model="bk.kadar_min" type="number" step="any" min="0" :class="masukan" placeholder="mis. 6 untuk pH">
        </label>
        <label :class="judulIsian">Kadar maksimum
          <input v-model="bk.kadar_maks" type="number" step="any" min="0" :class="masukan">
        </label>
        <label :class="judulIsian">Beban maksimum (kg/hari)
          <input v-model="bk.beban_maks_kg_hari" type="number" step="any" min="0" :class="masukan" :disabled="parameterBaku ? !parameterBaku.bermassa : false">
        </label>
        <div class="sm:col-span-2 lg:col-span-3">
          <button class="eq-btn-utama" :disabled="bk.processing">Simpan baku mutu</button>
        </div>
      </form>
      <p v-for="(e, k) in bk.errors" :key="k" class="mt-1 text-[11px] text-red-600">{{ e }}</p>
    </section>

    <!-- ═══════════ daftar atau ubah titik ═══════════ -->
    <section v-if="bolehKelola" id="form-titik" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">{{ ubahId ? 'Ubah titik penaatan' : 'Daftarkan titik penaatan' }}</h2>
      <p class="text-[11.5px] text-stone-500">
        Titik penaatan berada di saluran keluar kolam pengendap sebelum air masuk badan air (Kepmen LH 113/2003 Pasal 8). Sesudah masa uji coba
        persetujuan teknis berakhir, pembuangan dihentikan sampai SLO terbit (Permen LHK 5/2021 Pasal 18 ayat (2)).
      </p>
      <form class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3" @submit.prevent="simpanTitik">
        <label v-if="!ubahId" :class="judulIsian">Titik pemantauan
          <select v-model="tt.titik_id" :class="masukan">
            <option value="">Daftarkan titik baru</option>
            <option v-for="p in pilihanTitik" :key="p.id" :value="p.id">{{ p.label }}</option>
          </select>
        </label>
        <template v-if="titikBaru">
          <label :class="judulIsian">Kode titik
            <input v-model="tt.kode" type="text" maxlength="40" :class="masukan" placeholder="mis. OUT-SP01" required>
          </label>
          <label :class="judulIsian">Nama titik
            <input v-model="tt.nama" type="text" maxlength="150" :class="masukan" placeholder="mis. Outlet settling pond utara" required>
          </label>
          <label :class="judulIsian">Lokasi
            <input v-model="tt.lokasi" type="text" maxlength="200" :class="masukan">
          </label>
          <label :class="judulIsian">Lintang
            <input v-model="tt.lintang" type="number" step="any" min="-90" max="90" :class="masukan" placeholder="-0.123456">
          </label>
          <label :class="judulIsian">Bujur
            <input v-model="tt.bujur" type="number" step="any" min="-180" max="180" :class="masukan" placeholder="117.123456">
          </label>
        </template>
        <label :class="judulIsian">Kolam sumber
          <select v-model="tt.water_sump_id" :class="masukan">
            <option value="">Belum ditautkan</option>
            <option v-for="k in kolam" :key="k.id" :value="k.id">{{ k.label }}{{ k.aktif ? '' : ' (arsip)' }}</option>
          </select>
        </label>
        <label :class="judulIsian">Kegiatan
          <select v-model="tt.kegiatan" :class="masukan" required>
            <option v-for="o in opsi.kegiatan" :key="o.value" :value="o.value">{{ o.label }}</option>
          </select>
        </label>
        <label :class="judulIsian">Badan air penerima
          <input v-model="tt.badan_air" type="text" maxlength="150" :class="masukan" placeholder="mis. Sungai ...">
        </label>
        <label :class="judulIsian">Dasar persetujuan
          <select v-model="tt.jenis_izin" :class="masukan" required>
            <option v-for="o in opsi.jenisIzin" :key="o.value" :value="o.value">{{ o.label }}</option>
          </select>
        </label>
        <label :class="judulIsian">Nomor persetujuan
          <input v-model="tt.izin_nomor" type="text" maxlength="120" :class="masukan">
        </label>
        <label :class="judulIsian">Tanggal persetujuan
          <input v-model="tt.izin_tanggal" type="date" :max="opsi.kini" :class="masukan" :required="tt.izin_nomor !== ''">
        </label>
        <label :class="judulIsian">Penerbit
          <input v-model="tt.izin_penerbit" type="text" maxlength="150" :class="masukan">
        </label>
        <template v-if="tt.jenis_izin === 'pertek'">
          <label :class="judulIsian">Akhir masa uji coba
            <input v-model="tt.uji_coba_sampai" type="date" :class="masukan">
          </label>
          <label :class="judulIsian">Nomor SLO
            <input v-model="tt.slo_nomor" type="text" maxlength="120" :class="masukan">
          </label>
          <label :class="judulIsian">Tanggal SLO
            <input v-model="tt.slo_tanggal" type="date" :max="opsi.kini" :class="masukan" :required="tt.slo_nomor !== ''">
          </label>
        </template>
        <label v-else :class="judulIsian">Izin berlaku sampai
          <input v-model="tt.izin_berlaku_sampai" type="date" :class="masukan">
        </label>
        <label :class="judulIsian">Debit maksimum (m³/hari)
          <input v-model="tt.debit_maks_m3_hari" type="number" step="any" min="0" :class="masukan">
          <span v-if="literDetik !== null" class="mt-0.5 block font-normal text-stone-400">setara {{ angka(literDetik, 1) }} L/detik</span>
        </label>
        <label :class="judulIsian">Penerima laporan
          <input v-model="tt.penerima_laporan" type="text" maxlength="300" :class="masukan" placeholder="Bupati/Wali Kota, tembusan Gubernur dan Menteri">
        </label>
        <label :class="judulIsian" class="sm:col-span-2">Catatan
          <input v-model="tt.catatan" type="text" maxlength="2000" :class="masukan">
        </label>
        <label v-if="ubahId" class="flex items-center gap-2 text-[12px] text-stone-600">
          <input v-model="tt.aktif" type="checkbox" class="rounded border-stone-300"> Aktif
        </label>
        <label v-else class="flex items-start gap-2 text-[12px] text-stone-600 sm:col-span-2 lg:col-span-3">
          <input v-model="tt.isi_kepmen" type="checkbox" class="mt-0.5 rounded border-stone-300">
          <span>Isi baku mutu dari Lampiran Kepmen LH 113/2003 ({{ bakuContoh }}); ubah sesudahnya bila persetujuan teknisnya lebih ketat.</span>
        </label>
        <div class="sm:col-span-2 lg:col-span-3 flex gap-3">
          <button class="eq-btn-utama" :disabled="tt.processing">{{ ubahId ? 'Simpan perubahan' : 'Daftarkan' }}</button>
          <button v-if="ubahId" type="button" class="eq-btn-lain" @click="batalTitik">Batal</button>
        </div>
      </form>
      <p v-for="(e, k) in tt.errors" :key="k" class="mt-1 text-[11px] text-red-600">{{ e }}</p>
    </section>
  </div>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
