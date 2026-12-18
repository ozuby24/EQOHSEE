<script setup lang="ts">
import { computed, nextTick, reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import Ikon from '../Ikon.vue';
import Dialog from '../../Dialog.vue';
import Pratinjau from './Pratinjau.vue';
import { useDialog } from '../../../dialog';
import { ukuranBerkas } from '../../../smkp/lib/format';
import type { BatasBerkas, BerkasBukti, SlotDokumen, StatusBukti } from '../../../smkp/types';

/* Penegasan memakai dialog EQOHSEE (useDialog), pengganti konfirmasi() Aurorasys. */
const { dialog, tanya, batal, lanjut } = useDialog();

/*
 * Bukti berkas satu butir kriteria: daftar berkas beserta status
 * verifikasinya, unggah (pilih atau seret-lepas), dan verifikasi oleh
 * auditor/administrator.
 *
 * Komponen ini dirender di dalam <form> penilaian (Smkp/Nilai): tidak boleh
 * ada <form> bersarang, seluruh tombol bertipe "button", dan Enter di
 * isiannya tidak boleh mengirim formulir nilai. Semua kunjungan memakai
 * preserveState agar nilai yang belum disimpan tetap ada di layar, dan
 * berjalan asinkron agar tidak memutus "Simpan" penilaian yang sedang
 * dikirim (kunjungan sinkron saling membatalkan).
 *
 * Audit IUP (port DBEST): `dokumen` = dokumen & rekaman yang diminta Rencana
 * Audit untuk butir ini. Bukti diunggah per dokumen (berkas atau tautan
 * Google Drive), satu kiriman aktif per dokumen bagi auditi; dokumen bernama
 * sama di butir lain ikut terpenuhi, dan "Pakai juga untuk" memenuhi dokumen
 * lain yang sesuai. Berkas yang belum terkait dokumen tampil sebagai "Berkas
 * lain" dan dapat dikaitkan auditor. PDF, gambar, dan tautan Drive dapat
 * dipratinjau tanpa diunduh.
 *
 * Dipakai juga di Penilaian PTPKKP: `alamat` (dasar URL berkas, untuk hapus),
 * `alamatUnggah` dan `tambahan` (isian unggah lain, mis. metode) mengganti
 * alamat SMKP; `tanpaStatus` menyembunyikan status verifikasi.
 */
const props = defineProps<{
  auditId?: number;
  kode: string;
  berkas: BerkasBukti[];
  bisaUnggah: boolean;
  bisaVerifikasi: boolean;
  batas: BatasBerkas;
  alamat?: string;
  alamatUnggah?: string;
  tambahan?: Record<string, string>;
  tanpaStatus?: boolean;
  dokumen?: SlotDokumen[];
}>();
const dasar = computed(() => props.alamat ?? `/smkp/${props.auditId}/bukti`);
/* Tautan Google Drive hanya untuk bukti SMKP (alamat bawaan). */
const bisaTautan = computed(() => !props.alamatUnggah);

// Batas unggah server (post_max_size) 12 MB per pengiriman.
const MAKS_TOTAL = 12 * 1024 * 1024;

const STATUS: Record<StatusBukti, { label: string; ikon: string; kelas: string }> = {
  menunggu: { label: 'Menunggu verifikasi', ikon: 'jam', kelas: 'bg-amber-50 text-amber-700 ring-1 ring-amber-200' },
  diterima: { label: 'Diterima', ikon: 'centang-bulat', kelas: 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200' },
  ditolak: { label: 'Perlu perbaikan', ikon: 'peringatan', kelas: 'bg-rose-50 text-rose-700 ring-1 ring-rose-200' },
};

const STATUS_SLOT: Record<SlotDokumen['status'], { label: string; ikon: string; kelas: string }> = {
  kosong: { label: 'Belum diunggah', ikon: 'unggah', kelas: 'bg-slate-100 text-slate-500 ring-1 ring-slate-200' },
  ...STATUS,
};

const hitung = computed(() => {
  const h: Record<StatusBukti, number> = { menunggu: 0, diterima: 0, ditolak: 0 };
  for (const b of props.berkas) h[b.status]++;
  return h;
});

/* ---------- Dokumen & rekaman Rencana Audit (slot) ---------- */
const slot = computed(() => props.dokumen ?? []);
const modeSlot = computed(() => slot.value.length > 0);
/* Berkas butir ini yang belum terkait dokumen Rencana Audit (unggahan lama, atau Rencana Audit berubah). */
const lain = computed(() => {
  if (!modeSlot.value) return props.berkas;
  const kunci = new Set(slot.value.map((x) => x.kunci));
  return props.berkas.filter((b) => !b.dokumen || !kunci.has(b.dokumen));
});
const ringkasSlot = computed(() => ({
  diunggah: slot.value.filter((x) => x.status !== 'kosong').length,
  diterima: slot.value.filter((x) => x.status === 'diterima').length,
}));
/* Dikelompokkan per jenis (Dokumen / Rekaman / Dokumen & Rekaman), urutan kemunculan. */
const slotUrut = computed(() => {
  const urut: string[] = [];
  for (const x of slot.value) if (!urut.includes(x.jenis)) urut.push(x.jenis);
  return [...slot.value].sort((a, b) => urut.indexOf(a.jenis) - urut.indexOf(b.jenis));
});
function labelUnggahSlot(x: SlotDokumen) {
  if (x.status === 'kosong') return 'Unggah';
  if (x.status === 'ditolak') return 'Unggah perbaikan';
  return 'Tambah';
}
const namaSlot = (kode: string, kunci: string) =>
  (kode === props.kode ? slot.value.find((x) => x.kunci === kunci)?.nama : undefined) ?? kunci.replace(/^(?:Dokumen|Rekaman)(?: & Rekaman)?:\s*/u, '');

type Baris =
  | { t: 'grup'; key: string; n: number; label: string }
  | { t: 'slot'; key: string; n: number; s: SlotDokumen }
  | { t: 'berkas'; key: string; n: number; b: BerkasBukti; s: SlotDokumen | null }
  | { t: 'lain'; key: string; n: number }
  | { t: 'unggah'; key: string; n: number };

type TanpaNomor<T> = T extends unknown ? Omit<T, 'n'> : never;

/* Satu daftar datar: judul kelompok, dokumen, berkasnya, panel unggah, lalu berkas lain. */
const baris = computed<Baris[]>(() => {
  const out: Baris[] = [];
  const tambahBaris = (r: TanpaNomor<Baris>) => out.push({ ...r, n: out.length } as Baris);
  if (!modeSlot.value) {
    for (const b of props.berkas) tambahBaris({ t: 'berkas', key: `b-${b.id}`, b, s: null });
    if (props.bisaUnggah && buka.value) tambahBaris({ t: 'unggah', key: 'unggah' });
    return out;
  }
  let grup = '';
  for (const x of slotUrut.value) {
    if (x.jenis !== grup) {
      grup = x.jenis;
      tambahBaris({ t: 'grup', key: `g-${grup}`, label: grup });
    }
    tambahBaris({ t: 'slot', key: `s-${x.kunci}`, s: x });
    for (const b of x.isi) tambahBaris({ t: 'berkas', key: `s-${x.kunci}-b-${b.id}`, b, s: x });
    if (buka.value && slotAktif.value === x.kunci) tambahBaris({ t: 'unggah', key: `u-${x.kunci}` });
  }
  if (lain.value.length) {
    tambahBaris({ t: 'lain', key: 'lain' });
    for (const b of lain.value) tambahBaris({ t: 'berkas', key: `l-${b.id}`, b, s: null });
  }
  return out;
});
const adaIsi = computed(() => baris.value.some((r) => r.t !== 'unggah'));

const ekstensi = (nama: string) => (nama.includes('.') ? nama.split('.').pop()!.toLowerCase() : '');

/** Tegel jenis berkas untuk dokumen yang bukan gambar. */
function jenis(b: BerkasBukti | string) {
  if (typeof b !== 'string' && b.drive) return { label: 'DRIVE', kelas: 'bg-teal-50 text-teal-700 ring-teal-100' };
  const e = ekstensi(typeof b === 'string' ? b : b.nama);
  if (e === 'pdf') return { label: 'PDF', kelas: 'bg-rose-50 text-rose-600 ring-rose-100' };
  if (e === 'doc' || e === 'docx') return { label: e.toUpperCase(), kelas: 'bg-brand-50 text-brand-700 ring-brand-100' };
  if (e === 'xls' || e === 'xlsx') return { label: e.toUpperCase(), kelas: 'bg-emerald-50 text-emerald-700 ring-emerald-100' };
  if (e === 'ppt' || e === 'pptx') return { label: e.toUpperCase(), kelas: 'bg-amber-50 text-amber-700 ring-amber-100' };
  return { label: (e || 'berkas').slice(0, 4).toUpperCase(), kelas: 'bg-slate-100 text-slate-600 ring-slate-200' };
}

/* ---------- Unggah ---------- */
const buka = ref(false);
/* Dokumen Rencana Audit yang sedang diunggah buktinya (mode slot). */
const slotAktif = ref<string | null>(null);
const slotTerbuka = computed(() => slot.value.find((x) => x.kunci === slotAktif.value) ?? null);
const jenisUnggah = ref<'berkas' | 'tautan'>('berkas');
const tautan = ref('');
const namaTautan = ref('');
/* "Pakai juga untuk": "kode|kunci" slot lain yang ikut dipenuhi. */
const pakaiPilih = ref<string[]>([]);
const pilihan = ref<File[]>([]);
const keterangan = ref('');
const mengunggah = ref(false);
const progres = ref<number | null>(null);
const galatUnggah = ref<string[]>([]);
const masukan = ref<HTMLInputElement | null>(null);

const terima = computed(() => props.batas.ekstensi.map((e) => `.${e}`).join(','));
const batasUkuran = computed(() => ukuranBerkas(props.batas.kb * 1024));

/** Ringkasan jenis yang diterima, mis. "PDF, foto (JPG/PNG/WEBP), Word, Excel, PowerPoint". */
const labelJenis = computed(() => {
  const ext = props.batas.ekstensi.map((e) => e.toLowerCase());
  const foto = ext.filter((e) => ['jpg', 'jpeg', 'png', 'webp'].includes(e) && e !== 'jpeg').map((e) => e.toUpperCase());
  const label: string[] = [];
  if (ext.includes('pdf')) label.push('PDF');
  if (foto.length) label.push(`foto (${foto.join('/')})`);
  if (ext.some((e) => e === 'doc' || e === 'docx')) label.push('Word');
  if (ext.some((e) => e === 'xls' || e === 'xlsx')) label.push('Excel');
  if (ext.some((e) => e === 'ppt' || e === 'pptx')) label.push('PowerPoint');
  const lain = ext.filter((e) => !['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx'].includes(e));
  return [...label, ...lain.map((e) => e.toUpperCase())].join(', ');
});

function masalahBerkas(f: File): string | null {
  if (!props.batas.ekstensi.includes(ekstensi(f.name))) return 'jenis berkas tidak didukung';
  if (f.size === 0) return 'berkas kosong';
  if (f.size > props.batas.kb * 1024) return `lebih dari ${batasUkuran.value}`;
  return null;
}

const totalPilihan = computed(() => pilihan.value.reduce((n, f) => n + f.size, 0));
const masalah = computed(() => {
  const m: string[] = [];
  const n = pilihan.value.length;
  if (n > props.batas.jumlah) m.push(`Paling banyak ${props.batas.jumlah} berkas sekali unggah — buang ${n - props.batas.jumlah} berkas atau unggah bertahap.`);
  for (const f of pilihan.value) {
    const x = masalahBerkas(f);
    if (x) m.push(`${f.name}: ${x}.`);
  }
  if (totalPilihan.value > MAKS_TOTAL) m.push('Total berkas lebih dari 12 MB — unggah bertahap dalam beberapa kali kirim.');
  return m;
});

function tambah(daftar: File[]) {
  if (!props.bisaUnggah || !daftar.length) return;
  // Mode slot: berkas selalu dituju ke dokumen yang panelnya terbuka.
  if (modeSlot.value && !slotAktif.value) return;
  jenisUnggah.value = 'berkas';
  const ada = new Set(pilihan.value.map((f) => `${f.name}|${f.size}|${f.lastModified}`));
  pilihan.value = [...pilihan.value, ...daftar.filter((f) => !ada.has(`${f.name}|${f.size}|${f.lastModified}`))];
  galatUnggah.value = [];
  buka.value = true;
}

function pilihBerkas(e: Event) {
  const input = e.target as HTMLInputElement;
  tambah(Array.from(input.files ?? []));
  input.value = '';
}

const buang = (i: number) => pilihan.value.splice(i, 1);

function kosongkan() {
  pilihan.value = [];
  keterangan.value = '';
  tautan.value = '';
  namaTautan.value = '';
  pakaiPilih.value = [];
  galatUnggah.value = [];
}

function batalUnggah() {
  kosongkan();
  buka.value = false;
  slotAktif.value = null;
}

function bukaUnggah(kunci: string | null = null) {
  if (buka.value && slotAktif.value === kunci) {
    batalUnggah();
    return;
  }
  if (slotAktif.value !== kunci) kosongkan();
  slotAktif.value = kunci;
  buka.value = true;
  if (jenisUnggah.value === 'berkas' && !pilihan.value.length) nextTick(() => masukan.value?.click());
}

const TAUTAN_DRIVE = /^https:\/\/(?:drive|docs)\.google\.com\/\S+$/i;
const masalahTautan = computed(() => {
  const t = tautan.value.trim();
  if (!t) return null;
  return TAUTAN_DRIVE.test(t) ? null : 'Tempel tautan Google Drive (https://drive.google.com/… atau https://docs.google.com/…).';
});
const siapKirim = computed(() => jenisUnggah.value === 'tautan'
  ? tautan.value.trim() !== '' && !masalahTautan.value
  : pilihan.value.length > 0 && !masalah.value.length);

/* Seret-lepas di seluruh bagian bukti butir. Lepasan selalu ditahan di
   sini agar peramban tidak membuka berkasnya dan membuang isian nilai. */
const seret = ref(false);
let lapisSeret = 0;
const membawaBerkas = (e: DragEvent) => Array.from(e.dataTransfer?.types ?? []).includes('Files');

function masukSeret(e: DragEvent) {
  if (!props.bisaUnggah || !membawaBerkas(e) || (modeSlot.value && !slotAktif.value)) return;
  lapisSeret++;
  seret.value = true;
}
function keluarSeret() {
  if (lapisSeret > 0 && --lapisSeret === 0) seret.value = false;
}
function lepas(e: DragEvent) {
  lapisSeret = 0;
  seret.value = false;
  tambah(Array.from(e.dataTransfer?.files ?? []));
}

const KUNCI_GALAT = /^(berkas(\.\d+)?|kode|keterangan|metode|dokumen|tautan|nama_tautan|pakai(\.\d+)?)$/;
const OPSI = { preserveScroll: true, preserveState: true, async: true, showProgress: true } as const;

function unggah() {
  if (!siapKirim.value || mengunggah.value) return;
  galatUnggah.value = [];
  const tautanSaja = jenisUnggah.value === 'tautan';
  const data: Record<string, unknown> = { ...props.tambahan, kode: props.kode, keterangan: keterangan.value.trim() };
  if (slotAktif.value) data.dokumen = slotAktif.value;
  if (slotAktif.value && pakaiPilih.value.length) data.pakai = pakaiPilih.value;
  if (tautanSaja) {
    data.tautan = tautan.value.trim();
    data.nama_tautan = namaTautan.value.trim();
  } else {
    data.berkas = pilihan.value;
  }
  router.post(props.alamatUnggah ?? dasar.value, data as any, {
    ...OPSI,
    forceFormData: !tautanSaja,
    onStart: () => { mengunggah.value = true; progres.value = tautanSaja ? null : 0; },
    onProgress: (p) => { progres.value = p?.percentage ?? null; },
    onSuccess: () => { kosongkan(); buka.value = false; slotAktif.value = null; },
    onError: (e) => {
      const milik = Object.entries(e).filter(([k]) => KUNCI_GALAT.test(k));
      galatUnggah.value = (milik.length ? milik : Object.entries(e)).map(([, v]) => String(v));
    },
    onFinish: () => { mengunggah.value = false; progres.value = null; },
  });
}

/* ---------- Verifikasi & hapus ---------- */
const sibuk = ref<number | null>(null);
/* Kunci baris yang membuka isian "perlu perbaikan" (satu berkas dapat tampil di beberapa dokumen). */
const tolak = ref<string | null>(null);
const catatanTolak = ref('');
const galatBerkas = reactive<Record<number, string>>({});
const idAman = computed(() => props.kode.replace(/[^\w-]/g, '_'));

function bukaTolak(r: { key: string; n: number; b: BerkasBukti }) {
  tolak.value = r.key;
  catatanTolak.value = r.b.status === 'ditolak' ? (r.b.catatan ?? '') : '';
  delete galatBerkas[r.b.id];
  nextTick(() => document.getElementById(`tolak-${idAman.value}-${r.n}`)?.focus());
}
function tutupTolak() {
  tolak.value = null;
  catatanTolak.value = '';
}

function verifikasi(b: BerkasBukti, status: StatusBukti, catatan = '') {
  if (sibuk.value) return;
  if (status === 'ditolak' && !catatan.trim()) {
    galatBerkas[b.id] = 'Tuliskan apa yang perlu diperbaiki auditi.';
    return;
  }
  delete galatBerkas[b.id];
  sibuk.value = b.id;
  router.post(`${dasar.value}/${b.id}/verifikasi`, { status, catatan: catatan.trim() }, {
    ...OPSI,
    onSuccess: () => { if (status === 'ditolak') tutupTolak(); },
    onError: (e) => { galatBerkas[b.id] = String(e.catatan ?? e.status ?? Object.values(e)[0] ?? 'Verifikasi gagal.'); },
    onFinish: () => { sibuk.value = null; },
  });
}

async function hapus(b: BerkasBukti) {
  if (sibuk.value) return;
  const ya = await tanya({
    judul: b.drive ? 'Hapus tautan bukti?' : 'Hapus berkas bukti?',
    pesan: b.drive
      ? `Tautan "${b.nama}" dihapus dari butir ${b.kode}.`
      : `"${b.nama}" (${ukuranBerkas(b.ukuran)}) dihapus permanen dari butir ${b.kode}.`,
    labelAksi: 'Hapus',
    nada: 'bahaya',
  });
  if (!ya) return;
  sibuk.value = b.id;
  router.delete(`${dasar.value}/${b.id}`, {
    ...OPSI,
    onError: (e) => { galatBerkas[b.id] = String(Object.values(e)[0] ?? 'Berkas gagal dihapus.'); },
    onFinish: () => { sibuk.value = null; },
  });
}

/* ---------- Kaitkan berkas ke dokumen (auditor) & "Pakai juga untuk" ---------- */
function kaitkan(b: BerkasBukti, dokumen: string) {
  if (sibuk.value || dokumen === (b.dokumen ?? '')) return;
  delete galatBerkas[b.id];
  sibuk.value = b.id;
  router.post(`${dasar.value}/${b.id}/kaitkan`, { dokumen }, {
    ...OPSI,
    onError: (e) => { galatBerkas[b.id] = String(e.dokumen ?? Object.values(e)[0] ?? 'Berkas gagal dikaitkan.'); },
    onFinish: () => { sibuk.value = null; },
  });
}

/* Berkas yang sedang diatur "Pakai juga untuk"-nya, beserta pilihannya. */
const aturPakai = ref<string | null>(null);
const pakaiUbah = ref<string[]>([]);
/** Pilihan "Pakai juga untuk" satu berkas: saran dokumennya ditambah pilihan yang sudah tersimpan. */
function opsiPakai(b: BerkasBukti, x: SlotDokumen | null) {
  const out = (x?.saran ?? []).map((o) => ({ nilai: `${o.kode}|${o.kunci}`, kode: o.kode, nama: o.nama }));
  for (const p of b.pakai ?? []) {
    const nilai = `${p.kode}|${p.dokumen}`;
    if (!out.some((o) => o.nilai === nilai)) out.push({ nilai, kode: p.kode, nama: namaSlot(p.kode, p.dokumen) });
  }
  return out;
}
function bukaPakai(r: { key: string; b: BerkasBukti }) {
  if (aturPakai.value === r.key) {
    aturPakai.value = null;
    return;
  }
  aturPakai.value = r.key;
  pakaiUbah.value = (r.b.pakai ?? []).map((p) => `${p.kode}|${p.dokumen}`);
  delete galatBerkas[r.b.id];
}
function simpanPakai(b: BerkasBukti) {
  if (sibuk.value) return;
  sibuk.value = b.id;
  router.post(`${dasar.value}/${b.id}/pakai`, { pakai: pakaiUbah.value }, {
    ...OPSI,
    onSuccess: () => { aturPakai.value = null; },
    onError: (e) => { galatBerkas[b.id] = String(Object.values(e)[0] ?? 'Pilihan gagal disimpan.'); },
    onFinish: () => { sibuk.value = null; },
  });
}

/* ---------- Pratinjau tanpa unduh ---------- */
const lihat = ref<BerkasBukti | null>(null);
</script>

<template>
  <section class="relative rounded-xl border bg-white transition-colors"
           :class="seret ? 'border-brand-400 ring-4 ring-brand-500/10' : 'border-slate-200'"
           :aria-label="`Bukti berkas butir ${kode}`"
           @dragenter.prevent="masukSeret" @dragover.prevent @dragleave="keluarSeret" @drop.prevent="lepas">
    <!-- Kepala -->
    <div class="flex flex-wrap items-center gap-x-3 gap-y-2 px-3.5 py-2.5" :class="adaIsi || buka ? 'border-b border-slate-100' : ''">
      <p class="flex items-center gap-2 text-[11.5px] font-semibold uppercase tracking-[0.08em] text-slate-500">
        <Ikon nama="folder" class="w-4 h-4 text-slate-400" /> Bukti berkas
        <span v-if="berkas.length" class="tabular-nums normal-case tracking-normal text-slate-400 font-medium">· {{ berkas.length }}</span>
      </p>
      <span v-if="modeSlot" class="lencana bg-teal-50 text-teal-700 ring-1 ring-teal-100"
            :title="`${ringkasSlot.diunggah} dari ${slot.length} dokumen/rekaman Rencana Audit sudah berbukti · ${ringkasSlot.diterima} diterima`">
        <span class="tabular-nums">{{ ringkasSlot.diunggah }}/{{ slot.length }}</span> dokumen
      </span>
      <div v-if="berkas.length && !tanpaStatus" class="flex flex-wrap items-center gap-1.5">
        <span v-if="hitung.menunggu" class="lencana" :class="STATUS.menunggu.kelas"><span class="tabular-nums">{{ hitung.menunggu }}</span> menunggu</span>
        <span v-if="hitung.ditolak" class="lencana" :class="STATUS.ditolak.kelas"><span class="tabular-nums">{{ hitung.ditolak }}</span> perlu perbaikan</span>
        <span v-if="hitung.diterima" class="lencana" :class="STATUS.diterima.kelas"><span class="tabular-nums">{{ hitung.diterima }}</span> diterima</span>
      </div>
      <p v-if="!adaIsi && !buka" class="text-[12px] text-slate-400">Belum ada berkas.</p>
      <div class="ml-auto flex flex-wrap items-center gap-1.5">
        <slot name="aksi" />
        <button v-if="bisaUnggah && !modeSlot" type="button" class="btn-garis btn-kecil" :aria-expanded="buka" @click="bukaUnggah(null)">
          <Ikon :nama="buka ? 'tutup' : 'unggah'" class="w-3.5 h-3.5" /> {{ buka ? 'Tutup' : 'Unggah bukti' }}
        </button>
      </div>
    </div>

    <ul v-if="baris.length" class="divide-y divide-slate-100">
      <template v-for="r in baris" :key="r.key">
        <!-- Kelompok dokumen / rekaman -->
        <li v-if="r.t === 'grup'" class="bg-slate-50/80 px-3.5 py-1.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500">{{ r.label }}</li>

        <!-- Dokumen/rekaman yang diminta Rencana Audit -->
        <li v-else-if="r.t === 'slot'" class="flex flex-wrap items-start gap-x-3 gap-y-2 px-3.5 py-2.5">
          <span class="mt-px grid place-items-center w-7 h-7 shrink-0 rounded-lg" :class="STATUS_SLOT[r.s.status].kelas">
            <Ikon :nama="STATUS_SLOT[r.s.status].ikon" class="w-3.5 h-3.5" />
          </span>
          <div class="flex-1 min-w-0">
            <p class="text-[13px] font-semibold leading-snug text-navy-900">{{ r.s.nama }}</p>
            <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-[11.5px] text-slate-500">
              <span class="lencana" :class="STATUS_SLOT[r.s.status].kelas">{{ STATUS_SLOT[r.s.status].label }}</span>
              <span v-if="r.s.pic.length">PIC: {{ r.s.pic.join(', ') }}</span>
              <span v-if="r.s.juga.length" title="Satu unggahan memenuhi dokumen bernama sama di butir lain">Juga diminta di <span class="tabular-nums">{{ r.s.juga.join(', ') }}</span></span>
            </p>
          </div>
          <button v-if="r.s.boleh" type="button" class="btn-garis btn-kecil shrink-0" :aria-expanded="buka && slotAktif === r.s.kunci" @click="bukaUnggah(r.s.kunci)">
            <Ikon :nama="buka && slotAktif === r.s.kunci ? 'tutup' : 'unggah'" class="w-3.5 h-3.5" /> {{ buka && slotAktif === r.s.kunci ? 'Tutup' : labelUnggahSlot(r.s) }}
          </button>
        </li>

        <!-- Berkas yang belum terkait dokumen Rencana Audit -->
        <li v-else-if="r.t === 'lain'" class="bg-amber-50/70 px-3.5 py-2 text-[12px] leading-snug text-amber-800">
          <b class="font-semibold">Berkas lain</b> — belum dikaitkan dengan dokumen/rekaman Rencana Audit.<template v-if="bisaVerifikasi"> Kaitkan ke dokumen yang sesuai agar status dokumennya terhitung.</template>
        </li>

        <!-- Berkas -->
        <li v-else-if="r.t === 'berkas'" class="relative flex items-start gap-3 px-3.5 py-3" :class="[sibuk === r.b.id ? 'opacity-60' : '', r.s ? 'sm:pl-[3.25rem]' : '']">
          <button v-if="r.b.gambar && r.b.pratinjau" type="button" class="shrink-0" :title="`Pratinjau ${r.b.nama}`" @click="lihat = r.b">
            <img :src="r.b.pratinjau.url" alt="" loading="lazy" class="w-11 h-11 rounded-lg object-cover bg-slate-100 ring-1 ring-slate-200">
          </button>
          <a v-else-if="r.b.gambar" :href="`${r.b.url}?lihat=1`" target="_blank" rel="noopener" class="shrink-0" :title="`Lihat ${r.b.nama}`">
            <img :src="`${r.b.url}?lihat=1`" alt="" loading="lazy" class="w-11 h-11 rounded-lg object-cover bg-slate-100 ring-1 ring-slate-200">
          </a>
          <span v-else class="shrink-0 grid place-items-center w-11 h-11 rounded-lg ring-1 text-[10px] font-bold tracking-wide" :class="jenis(r.b).kelas">{{ jenis(r.b).label }}</span>

          <div class="flex-1 min-w-0">
            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1" :class="r.b.bisaHapus ? 'pr-24' : 'pr-16'">
              <button v-if="r.b.pratinjau" type="button" class="min-w-0 max-w-full truncate text-left text-[13px] font-semibold text-navy-900 hover:text-brand-700 hover:underline underline-offset-2" :title="`Pratinjau ${r.b.nama}`" @click="lihat = r.b">{{ r.b.nama }}</button>
              <a v-else :href="r.b.url" :target="r.b.drive ? '_blank' : undefined" :rel="r.b.drive ? 'noopener noreferrer' : undefined"
                 class="min-w-0 max-w-full truncate text-[13px] font-semibold text-navy-900 hover:text-brand-700 hover:underline underline-offset-2" :title="r.b.drive ? `Buka ${r.b.nama}` : `Unduh ${r.b.nama}`">{{ r.b.nama }}</a>
              <span v-if="!tanpaStatus" class="lencana" :class="STATUS[r.b.status].kelas"><Ikon :nama="STATUS[r.b.status].ikon" class="w-3 h-3" /> {{ STATUS[r.b.status].label }}</span>
              <span v-if="r.b.asal === 'sama'" class="lencana bg-teal-50 text-teal-700 ring-1 ring-teal-100" :title="`Diunggah di butir ${r.b.kode} untuk dokumen bernama sama`">dari butir {{ r.b.kode }}</span>
              <span v-else-if="r.b.asal === 'pakai'" class="lencana bg-violet-50 text-violet-800 ring-1 ring-violet-100" :title="`Diunggah di butir ${r.b.kode} dan dipakai juga untuk dokumen ini`">dipakai dari butir {{ r.b.kode }}</span>
              <span v-if="r.b.salinan?.length" class="lencana bg-slate-100 text-slate-600 ring-1 ring-slate-200" :title="`Berkas yang sama persis juga diunggah di butir ${r.b.salinan.join(', ')}`">juga di {{ r.b.salinan.join(', ') }}</span>
            </div>
            <p class="mt-0.5 text-[11.5px] text-slate-400" :class="r.b.bisaHapus ? 'pr-24' : 'pr-16'">
              <span v-if="r.b.drive">Tautan Google Drive</span><span v-else class="tabular-nums">{{ ukuranBerkas(r.b.ukuran) }}</span>
              <template v-if="r.b.oleh"> · {{ r.b.oleh }}</template>
              <template v-if="r.b.waktu"> · <span class="tabular-nums whitespace-nowrap">{{ r.b.waktu }}</span></template>
            </p>
            <p v-if="r.b.keterangan" class="mt-1.5 text-[12.5px] leading-relaxed text-slate-600 whitespace-pre-line">{{ r.b.keterangan }}</p>
            <p v-if="r.b.pakai?.length && (!r.b.asal || r.b.asal === 'asal')" class="mt-1 text-[11.5px] text-slate-500">
              Dipakai juga untuk: <template v-for="(p, i) in r.b.pakai" :key="`${p.kode}|${p.dokumen}`"><template v-if="i">; </template><span class="tabular-nums">{{ p.kode }}</span> {{ namaSlot(p.kode, p.dokumen) }}</template>
            </p>

            <div v-if="!tanpaStatus && (r.b.status !== 'menunggu' || r.b.catatan)" class="mt-2 rounded-lg border px-3 py-2 text-[12px] leading-relaxed"
                 :class="r.b.status === 'ditolak' ? 'border-rose-200 bg-rose-50/70 text-rose-800' : r.b.status === 'diterima' ? 'border-emerald-200 bg-emerald-50/60 text-emerald-800' : 'border-slate-200 bg-slate-50 text-slate-600'">
              <p v-if="r.b.status !== 'menunggu'" class="font-semibold">
                {{ r.b.status === 'ditolak' ? 'Perlu perbaikan' : 'Diterima' }}<template v-if="r.b.verifikator"> oleh {{ r.b.verifikator }}</template><template v-if="r.b.diverifikasi"> · <span class="tabular-nums font-normal">{{ r.b.diverifikasi }}</span></template>
              </p>
              <p v-if="r.b.catatan" class="whitespace-pre-line" :class="r.b.status !== 'menunggu' ? 'mt-0.5' : ''">{{ r.b.catatan }}</p>
            </div>

            <!-- Verifikasi auditor / administrator -->
            <div v-if="bisaVerifikasi && tolak !== r.key" class="mt-2.5 flex flex-wrap items-center gap-1.5">
              <button v-if="r.b.status !== 'diterima'" type="button" class="btn btn-kecil text-white bg-emerald-600 hover:bg-emerald-700" :disabled="!!sibuk" @click="verifikasi(r.b, 'diterima')">
                <Ikon nama="centang" class="w-3.5 h-3.5" :tebal="2.5" /> Terima
              </button>
              <button type="button" class="btn-garis-bahaya btn-kecil" :disabled="!!sibuk" @click="bukaTolak(r)">
                <Ikon :nama="r.b.status === 'ditolak' ? 'pensil' : 'peringatan'" class="w-3.5 h-3.5" /> {{ r.b.status === 'ditolak' ? 'Ubah catatan' : 'Perlu perbaikan' }}
              </button>
              <button v-if="r.b.status !== 'menunggu'" type="button" class="btn-hantu btn-kecil" :disabled="!!sibuk" title="Kembalikan status berkas ke menunggu verifikasi" @click="verifikasi(r.b, 'menunggu')">
                <Ikon nama="riwayat" class="w-3.5 h-3.5" /> Kembalikan ke menunggu
              </button>
            </div>
            <div v-if="bisaVerifikasi && tolak === r.key" class="mt-2.5 rounded-lg border border-rose-200 bg-rose-50/50 p-2.5">
              <label :for="`tolak-${idAman}-${r.n}`" class="block text-[11.5px] font-semibold text-rose-800">Apa yang perlu diperbaiki auditi?</label>
              <div class="mt-1.5 flex flex-col sm:flex-row gap-2">
                <input :id="`tolak-${idAman}-${r.n}`" v-model="catatanTolak" class="input-kecil flex-1" maxlength="1000"
                       placeholder="mis. Halaman pengesahan belum ditandatangani KTT"
                       @keydown.enter.prevent="verifikasi(r.b, 'ditolak', catatanTolak)" @keydown.esc.prevent="tutupTolak">
                <div class="flex gap-1.5 shrink-0">
                  <button type="button" class="btn-bahaya btn-kecil" :disabled="!!sibuk || !catatanTolak.trim()" @click="verifikasi(r.b, 'ditolak', catatanTolak)">
                    {{ sibuk === r.b.id ? 'Mengirim…' : 'Kirim' }}
                  </button>
                  <button type="button" class="btn-hantu btn-kecil" @click="tutupTolak">Batal</button>
                </div>
              </div>
            </div>

            <!-- Auditor: kaitkan berkas butir ini ke dokumen Rencana Audit (atau lepaskan) -->
            <div v-if="modeSlot && bisaVerifikasi && r.b.kode === kode && (!r.b.asal || r.b.asal === 'asal')" class="mt-2 flex flex-wrap items-center gap-2">
              <label :for="`kait-${idAman}-${r.n}`" class="text-[11.5px] font-semibold text-slate-500">Dokumen</label>
              <select :id="`kait-${idAman}-${r.n}`" class="input-kecil w-auto max-w-full sm:max-w-[26rem]" :value="r.b.dokumen && slot.some((x) => x.kunci === r.b.dokumen) ? r.b.dokumen : ''"
                      :disabled="!!sibuk" @change="kaitkan(r.b, ($event.target as HTMLSelectElement).value)">
                <option value="">— Berkas lain (belum dikaitkan) —</option>
                <option v-for="x in slotUrut" :key="x.kunci" :value="x.kunci">{{ x.jenis }}: {{ x.nama }}</option>
              </select>
            </div>

            <!-- "Pakai juga untuk" dokumen lain yang sesuai -->
            <div v-if="r.s && r.b.bisaPakai && (!r.b.asal || r.b.asal === 'asal') && opsiPakai(r.b, r.s).length" class="mt-2">
              <button type="button" class="text-[11.5px] font-semibold text-brand-700 hover:underline" :aria-expanded="aturPakai === r.key" @click="bukaPakai(r)">
                {{ aturPakai === r.key ? 'Tutup' : 'Pakai juga untuk dokumen lain…' }}
              </button>
              <div v-if="aturPakai === r.key" class="mt-1.5 rounded-lg border border-slate-200 bg-slate-50/70 p-2.5 space-y-1.5">
                <label v-for="o in opsiPakai(r.b, r.s)" :key="o.nilai" class="flex items-start gap-2 text-[12px] text-slate-600">
                  <input v-model="pakaiUbah" type="checkbox" :value="o.nilai" class="mt-0.5">
                  <span><span class="tabular-nums font-semibold text-navy-900">{{ o.kode }}</span> {{ o.nama }}</span>
                </label>
                <div class="flex justify-end gap-1.5 pt-1">
                  <button type="button" class="btn-hantu btn-kecil" @click="aturPakai = null">Batal</button>
                  <button type="button" class="btn-utama btn-kecil" :disabled="!!sibuk" @click="simpanPakai(r.b)">{{ sibuk === r.b.id ? 'Menyimpan…' : 'Simpan' }}</button>
                </div>
              </div>
            </div>
            <p v-if="galatBerkas[r.b.id]" class="galat">{{ galatBerkas[r.b.id] }}</p>
          </div>

          <div class="absolute right-2.5 top-2.5 flex items-center gap-0.5">
            <button v-if="r.b.pratinjau" type="button" class="grid place-items-center w-8 h-8 rounded-lg text-slate-400 hover:text-navy-900 hover:bg-slate-100" :aria-label="`Pratinjau ${r.b.nama}`" title="Pratinjau" @click="lihat = r.b">
              <Ikon nama="mata" class="w-4 h-4" />
            </button>
            <a :href="r.b.url" :target="r.b.drive ? '_blank' : undefined" :rel="r.b.drive ? 'noopener noreferrer' : undefined"
               class="grid place-items-center w-8 h-8 rounded-lg text-slate-400 hover:text-navy-900 hover:bg-slate-100" :aria-label="r.b.drive ? `Buka ${r.b.nama} di Drive` : `Unduh ${r.b.nama}`" :title="r.b.drive ? 'Buka di Drive' : 'Unduh'">
              <Ikon :nama="r.b.drive ? 'luar' : 'unduh'" class="w-4 h-4" />
            </a>
            <button v-if="r.b.bisaHapus && (!r.b.asal || r.b.asal === 'asal')" type="button" class="grid place-items-center w-8 h-8 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 disabled:opacity-40"
                    :disabled="!!sibuk" :aria-label="`Hapus ${r.b.nama}`" title="Hapus" @click="hapus(r.b)">
              <Ikon nama="hapus" class="w-4 h-4" />
            </button>
          </div>
        </li>

        <!-- Unggah -->
        <li v-else-if="r.t === 'unggah'" class="p-3.5 space-y-3" :class="adaIsi ? 'bg-slate-50/50' : ''">
          <p v-if="slotTerbuka" class="text-[12px] text-slate-600">Bukti untuk <b class="font-semibold text-navy-900">{{ slotTerbuka.jenis }}: {{ slotTerbuka.nama }}</b></p>

          <div v-if="bisaTautan" class="inline-flex rounded-lg border border-slate-200 bg-white p-0.5 text-[12px] font-semibold" role="group" aria-label="Bentuk bukti">
            <button type="button" class="rounded-md px-3 py-1" :class="jenisUnggah === 'berkas' ? 'bg-navy-900 text-white' : 'text-slate-500 hover:text-navy-900'" :aria-pressed="jenisUnggah === 'berkas'" @click="jenisUnggah = 'berkas'">
              <Ikon nama="unggah" class="inline w-3.5 h-3.5 -mt-0.5" /> Berkas
            </button>
            <button type="button" class="rounded-md px-3 py-1" :class="jenisUnggah === 'tautan' ? 'bg-navy-900 text-white' : 'text-slate-500 hover:text-navy-900'" :aria-pressed="jenisUnggah === 'tautan'" @click="jenisUnggah = 'tautan'">
              <Ikon nama="tautan" class="inline w-3.5 h-3.5 -mt-0.5" /> Tautan Google Drive
            </button>
          </div>

          <template v-if="jenisUnggah === 'berkas'">
            <label class="flex flex-col sm:flex-row items-center justify-center gap-x-3 gap-y-1.5 rounded-xl border-2 border-dashed px-4 py-4 text-center sm:text-left cursor-pointer transition-colors"
                   :class="seret ? 'border-brand-400 bg-brand-50/60' : 'border-slate-300 bg-white hover:border-brand-400 hover:bg-brand-50/40'">
              <span class="grid place-items-center w-9 h-9 rounded-lg bg-brand-50 text-brand-600 shrink-0"><Ikon nama="unggah" class="w-[18px] h-[18px]" /></span>
              <span class="min-w-0">
                <span class="block text-[13px] text-slate-600"><b class="text-navy-900">Pilih berkas</b> atau seret ke sini</span>
                <span class="block text-[11.5px] text-slate-400">{{ labelJenis }} · maks. {{ batas.jumlah }} berkas, {{ batasUkuran }} per berkas, total 12 MB</span>
              </span>
              <input ref="masukan" type="file" multiple class="sr-only" :accept="terima" @change="pilihBerkas">
            </label>

            <ul v-if="pilihan.length" class="space-y-1.5">
              <li v-for="(f, i) in pilihan" :key="`${f.name}-${f.size}-${f.lastModified}`"
                  class="flex items-center gap-2.5 rounded-lg border px-3 py-2 text-[12.5px]"
                  :class="masalahBerkas(f) ? 'border-rose-200 bg-rose-50/60' : 'border-slate-200 bg-white'">
                <Ikon :nama="masalahBerkas(f) ? 'peringatan' : 'file-text'" class="w-4 h-4 shrink-0" :class="masalahBerkas(f) ? 'text-rose-500' : 'text-slate-400'" />
                <span class="flex-1 min-w-0 truncate text-slate-700">{{ f.name }}</span>
                <span v-if="masalahBerkas(f)" class="hidden sm:inline text-[11.5px] text-rose-600 whitespace-nowrap">{{ masalahBerkas(f) }}</span>
                <span class="tabular-nums text-slate-400 whitespace-nowrap">{{ ukuranBerkas(f.size) }}</span>
                <button type="button" class="p-1 rounded text-slate-400 hover:text-rose-600" :disabled="mengunggah" :aria-label="`Buang ${f.name}`" @click="buang(i)">
                  <Ikon nama="tutup" class="w-3.5 h-3.5" />
                </button>
              </li>
            </ul>
          </template>
          <div v-else class="grid gap-2 sm:grid-cols-2">
            <div class="sm:col-span-2">
              <label :for="`tautan-${idAman}`" class="block text-[11.5px] font-semibold text-slate-500 mb-1">Tautan Google Drive</label>
              <input :id="`tautan-${idAman}`" v-model="tautan" type="url" class="input-kecil" maxlength="1000" inputmode="url"
                     placeholder="https://drive.google.com/file/d/…/view" @keydown.enter.prevent>
              <p class="mt-1 text-[11.5px] text-slate-400">Bagikan berkas/folder Drive kepada auditor ("Siapa saja yang memiliki link" atau email auditor) sebelum menempelkan tautannya.</p>
            </div>
            <div class="sm:col-span-2">
              <label :for="`nama-tautan-${idAman}`" class="block text-[11.5px] font-semibold text-slate-500 mb-1">Nama bukti <span class="font-normal text-slate-400">(opsional)</span></label>
              <input :id="`nama-tautan-${idAman}`" v-model="namaTautan" class="input-kecil" maxlength="190" :placeholder="slotTerbuka?.nama ?? 'mis. Folder rekaman inspeksi Jan–Mar'" @keydown.enter.prevent>
            </div>
          </div>

          <!-- "Pakai juga untuk" dokumen lain yang namanya mirip -->
          <fieldset v-if="slotTerbuka?.saran.length && (jenisUnggah === 'tautan' || pilihan.length)" class="rounded-lg border border-slate-200 bg-white p-2.5">
            <legend class="px-1 text-[11.5px] font-semibold text-slate-500">Pakai juga untuk <span class="font-normal text-slate-400">(dokumen lain yang sesuai)</span></legend>
            <label v-for="o in slotTerbuka.saran" :key="`${o.kode}|${o.kunci}`" class="flex items-start gap-2 py-0.5 text-[12px] text-slate-600">
              <input v-model="pakaiPilih" type="checkbox" :value="`${o.kode}|${o.kunci}`" class="mt-0.5">
              <span><span class="tabular-nums font-semibold text-navy-900">{{ o.kode }}</span> {{ o.jenis }}: {{ o.nama }}</span>
            </label>
          </fieldset>

          <div v-if="jenisUnggah === 'tautan' || pilihan.length">
            <label :for="`ket-bukti-${idAman}`" class="block text-[11.5px] font-semibold text-slate-500 mb-1">Keterangan <span class="font-normal text-slate-400">(opsional)</span></label>
            <input :id="`ket-bukti-${idAman}`" v-model="keterangan" class="input-kecil" maxlength="500"
                   placeholder="mis. Prosedur izin kerja rev. 3 beserta 3 sampel izin kerja Jan–Mar" @keydown.enter.prevent>
          </div>

          <ul v-if="(jenisUnggah === 'berkas' && masalah.length) || (jenisUnggah === 'tautan' && masalahTautan) || galatUnggah.length" class="space-y-0.5">
            <li v-for="(g, i) in [...(jenisUnggah === 'berkas' ? masalah : masalahTautan ? [masalahTautan] : []), ...galatUnggah]" :key="i" class="galat mt-0">{{ g }}</li>
          </ul>

          <div v-if="mengunggah && progres !== null" class="bilah h-1.5" role="progressbar" :aria-valuenow="progres" aria-valuemin="0" aria-valuemax="100">
            <i class="bg-brand-500" :style="{ width: `${progres}%` }" />
          </div>

          <div class="flex flex-wrap items-center justify-end gap-2">
            <span v-if="jenisUnggah === 'berkas' && pilihan.length" class="mr-auto text-[11.5px] text-slate-400 tabular-nums">{{ pilihan.length }} berkas · {{ ukuranBerkas(totalPilihan) }}</span>
            <button type="button" class="btn-hantu btn-kecil" :disabled="mengunggah" @click="batalUnggah">Batal</button>
            <button type="button" class="btn-utama btn-kecil" :disabled="mengunggah || !siapKirim" @click="unggah">
              <Ikon :nama="jenisUnggah === 'tautan' ? 'tautan' : 'unggah'" class="w-3.5 h-3.5" />
              <template v-if="mengunggah">{{ progres ? `Mengunggah ${progres}%` : 'Mengirim…' }}</template>
              <template v-else-if="jenisUnggah === 'tautan'">Simpan tautan</template>
              <template v-else>{{ pilihan.length ? `Unggah ${pilihan.length} berkas` : 'Unggah' }}</template>
            </button>
          </div>
        </li>
      </template>
    </ul>

    <!-- Lapisan seret -->
    <div v-if="seret" class="pointer-events-none absolute inset-0 grid place-items-center rounded-xl bg-brand-50/85">
      <p class="flex items-center gap-2 text-[13px] font-semibold text-brand-700"><Ikon nama="unggah" class="w-4 h-4" /> Lepaskan untuk menambahkan bukti {{ slotTerbuka ? slotTerbuka.nama : `butir ${kode}` }}</p>
    </div>
    <Pratinjau :berkas="lihat" @tutup="lihat = null" />
    <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
  </section>
</template>
