<script setup lang="ts">
/**
 * Surat penawaran harga EQOHSEE, untuk dicetak atau disimpan PDF.
 *
 * Dokumennya berbentuk penawaran dagang, bukan surat dengan lampiran:
 *
 *   sampul            untuk siapa, tentang apa, berapa nilainya, sampai kapan,
 *                     dan daftar isi dengan nomor halaman
 *   surat pengantar   salam, pembuka, dan tentang EQOHSEE
 *   01 Isi penawaran  apa yang ditawarkan, satu baris per butir
 *   02 Rincian        komposisi nilai, tabel harga, potongan, PPN, total
 *   03 Pembayaran     skema tahap, cara bayar, rekening, langkah sesudah setuju
 *   04 Jaminan dan    panel jaminan, cakupan, ketentuan
 *      ketentuan
 *   penutup           salam penutup, tanda tangan penawar, kolom persetujuan
 *
 * Bagian yang tidak ada isinya tidak dicetak dan nomornya menyesuaikan.
 *
 * Apa yang ditawarkan dan berapa harganya sengaja dua bagian: uraian panjang
 * di dalam tabel harga membuat angka sulit dipindai, dan tabel yang ringkas
 * membuat uraian tidak perlu dipotong.
 *
 * Seluruh angka dan kalimat sudah jadi dari peladen
 * (PenawaranController::susunCetak): kata ganti sudah terisi, jumlah dan
 * terbilang dibaca dari angka yang tersimpan. Halaman ini hanya menata dan
 * tidak menghitung ulang uang. Satu-satunya hitungan di sini adalah bagian
 * dari subtotal (komposisi) dan lama berlaku dalam hari, keduanya turunan
 * tampilan dari angka tersimpan, bukan harga.
 *
 * Tata letak memakai lembar A4 tetap (Components/Cetak, halamanCetak.ts).
 * Sampul adalah lembar pertama yang tingginya pasti; selebihnya dibagi dari
 * blok-blok yang diberi tinggi perkiraan dalam mm. Angka-angka itu harus
 * tetap sejalan dengan CSS di bawah. Atribut data-taksir pada tiap blok
 * memuat perkiraannya, untuk dibandingkan dengan tinggi yang digambar saat
 * mengkalibrasi.
 */
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import BlankLayout from '../../Layouts/BlankLayout.vue';
import PrintShell from '../../Components/PrintShell.vue';
import Lembar from '../../Components/Cetak/Lembar.vue';
import KopEqohsee from '../../Components/Cetak/KopEqohsee.vue';
import KonturCetak from '../../Components/Cetak/KonturCetak.vue';
import TandaTangan from '../../Components/Cetak/TandaTangan.vue';
import { atas, bagiHalaman, ikatSatuan, jumlahBaris, type Blok } from '../../halamanCetak';
import { rincianBertingkat } from '../../hargaBertingkat';
import { kakiKontak, TINGGI_KOP_RINGKAS } from '../../kopCetak';
import { rupiah } from '../../penawaran';
import { GARIS_TTD, susunanPenutup } from '../../tandaTangan';

defineOptions({ layout: BlankLayout });

interface Butir {
  no: number; nama: string; keterangan: string | null; jenis: string; kelompok: string;
  jumlah: number; harga: number; hargaTambahan: number | null; subtotal: number;
  masa: string; siklus: 'sekali' | 'berlangganan'; spesifikasi: string | null;
  otomatis: boolean; disesuaikan: boolean;
}

interface Pasangan { istilah: string | null; isi: string }
interface Langkah { judul: string; ket: string | null }

interface Cetak {
  nomor: string; tanggal: string | null; tanggalPanjang: string; kota: string | null;
  berlaku: string | null; berlakuPanjang: string; status: string; statusLabel: string;
  penerima: { nama: string | null; jabatan: string | null; perusahaan: string | null; alamat: string | null; email: string | null; telepon: string | null };
  perihal: string; pembuka: string[]; penutup: string[];
  judulSampul: string; jaminanJudul: string; jaminan: { judul: string; ket: string | null }[];
  tentang: string | null; langkah: Langkah[]; tidakTermasuk: string[];
  butir: Butir[]; modul: number;
  subtotal: number; diskon: number; diskonLabel: string; diskonJenis: string | null; diskonPersen: number;
  dpp: number; ppn: number; ppnPersen: number; total: number; terbilang: string;
  termin: { label: string; persen: number; nominal: number }[];
  ruangLingkup: string[]; syarat: Pasangan[]; pembayaran: string[]; catatan: string[];
  rekening: { bank: string | null; nomor: string; atasNama: string | null } | null;
  penjual: { nama: string; situs: string; email: string | null; whatsapp: string | null; alamat: string | null };
  penandatangan: { nama: string | null; jabatan: string | null; otomatis: boolean; gambar: string | null };
  catatanKaki: string | null; lembarPersetujuan: boolean;
}

const props = defineProps<{ p: Cetak; kembali?: string }>();

type KunciBagian = 'isi' | 'rincian' | 'pembayaran' | 'ketentuan' | 'penutup';

type Jenis =
  | 'kepada' | 'salam' | 'para' | 'tentang' | 'bagian'
  | 'lingkup' | 'komposisi' | 'baris' | 'total'
  | 'termin' | 'isi' | 'rekening' | 'langkah'
  | 'jaminan' | 'subjudul' | 'cakupanKepala' | 'cakupan' | 'butir' | 'ketentuan' | 'ttd';

interface Isi {
  jenis: Jenis; i?: number; teks?: string; no?: number; judul?: string; kunci?: KunciBagian; nomor?: string;
}

/* ── ukuran lembar (mm); sama dengan CSS di bawah dan cetak.css ── */

const LEMBAR = 296.4;
const KAKI = 16;
const ATAS_LANJUTAN = 8;
const RUANG_AMAN = 5;
const KEPALA_TABEL = 8.4;
const BARIS = 5.4;
const KECIL = 4.4;
const LEBAR_ISI = 170;

/**
 * Karakter per baris untuk lebar kolom dan ukuran huruf tertentu. Satu
 * karakter Inter rata-rata selebar 0,17 mm per pt ukuran huruf; dipakai 0,182
 * supaya perkiraannya sedikit di atas kenyataan, karena perkiraan yang kurang
 * membuat isi terpotong. Huruf tebal 7% lebih lebar.
 */
const LEBAR_HURUF = 0.182;
const cpl = (lebar: number, pt = 10, tebal = false): number => Math.max(4, Math.floor(lebar / (LEBAR_HURUF * pt * (tebal ? 1.07 : 1))));
const baris = (teks: string | null | undefined, lebar: number, pt = 10, tebal = false): number => jumlahBaris(teks, cpl(lebar, pt, tebal));

/* ── isi yang dihitung dari data ── */

const penerima = computed(() => props.p.penerima);
const usaha = computed(() => penerima.value.perusahaan || penerima.value.nama || '');

/** Alamat penerima apa adanya dari formulir, tanpa baris kosong berderet. */
const alamatSurat = computed(() => (penerima.value.alamat ?? '').trim().replace(/\n{2,}/g, '\n'));

const kontak = computed(() => ({
  situs: props.p.penjual.situs, email: props.p.penjual.email, whatsapp: props.p.penjual.whatsapp,
  alamat: props.p.penjual.alamat,
}));

/** Surat yang belum terkirim, atau sudah lewat masa berlakunya, tidak boleh tampak seperti surat sah. */
const tanda = computed(() => (props.p.status === 'draf' ? 'Draf' : props.p.status === 'kedaluwarsa' ? 'Kedaluwarsa' : null));

const persen = (n: number): string => String(n).replace('.', ',');

/** Lama berlaku dalam hari kalender, dari tanggal surat sampai tanggal berakhir. */
const hariBerlaku = computed<number | null>(() => {
  const a = props.p.tanggal ? Date.parse(props.p.tanggal) : Number.NaN;
  const b = props.p.berlaku ? Date.parse(props.p.berlaku) : Number.NaN;

  return Number.isFinite(a) && Number.isFinite(b) ? Math.round((b - a) / 86_400_000) : null;
});

const tempatTanggal = computed(() => [(props.p.kota ?? '').trim(), props.p.tanggalPanjang].filter(Boolean).join(', '));

/** Teks butir yang sama dipakai penaksir tinggi dan penggambar: pengikatan satuan mengubah di mana baris putus. */
interface ButirCetak extends Butir { tier: string | null }

const butir = computed<ButirCetak[]>(() => props.p.butir.map((b) => {
  /* Penjelasan harga bertingkat disembunyikan bila harga barisnya diatur tangan: angkanya tidak lagi mengikuti aturan itu. */
  const tier = b.hargaTambahan === null || b.hargaTambahan === undefined || b.disesuaikan
    ? null
    : rincianBertingkat(b.harga, b.hargaTambahan, b.jumlah, rupiah);

  return {
    ...b,
    nama: ikatSatuan(b.nama),
    keterangan: b.keterangan ? ikatSatuan(b.keterangan) : null,
    spesifikasi: b.spesifikasi ? ikatSatuan(b.spesifikasi) : null,
    masa: ikatSatuan(b.masa),
    tier: tier ? ikatSatuan(tier) : null,
  };
}));

const barisTotal = computed(() => {
  const p = props.p;
  const hasil: { label: string; nilai: string; kurang?: boolean }[] = [{ label: 'Subtotal', nilai: rupiah(p.subtotal) }];

  if (p.diskon > 0) {
    const label = p.diskonJenis === 'persen' ? `${p.diskonLabel} (${persen(p.diskonPersen)}%)` : p.diskonLabel;
    hasil.push({ label, nilai: rupiah(p.diskon), kurang: true });
  }
  if (p.ppn > 0) {
    hasil.push({ label: p.diskon > 0 ? 'Setelah diskon' : 'Dasar pengenaan pajak', nilai: rupiah(p.dpp) });
    hasil.push({ label: `PPN ${persen(p.ppnPersen)}%`, nilai: rupiah(p.ppn) });
  }

  return hasil;
});

const keteranganPajak = computed(() => (props.p.ppn > 0 ? `Sudah termasuk PPN ${persen(props.p.ppnPersen)}%` : 'Tidak memuat PPN'));

/**
 * Bagian subtotal yang dibayar sekali dan yang berlangganan. Dihitung dari
 * subtotal butir yang tersimpan, sebelum potongan dan pajak; persennya hanya
 * untuk tampilan. Tidak digambar bila hanya satu jenis: satu batang penuh
 * tidak memberi tahu apa-apa.
 */
const komposisi = computed(() => {
  const sekali = props.p.butir.filter((b) => b.siklus === 'sekali').reduce((j, b) => j + b.subtotal, 0);
  const langganan = props.p.butir.filter((b) => b.siklus !== 'sekali').reduce((j, b) => j + b.subtotal, 0);
  const jumlah = sekali + langganan;

  if (sekali <= 0 || langganan <= 0 || jumlah <= 0) return null;

  const pSekali = Math.round((sekali / jumlah) * 100);

  return [
    { kunci: 'sekali', label: 'Sekali bayar', nilai: sekali, persen: pSekali, ket: 'Dibayar satu kali' },
    { kunci: 'langganan', label: 'Berlangganan', nilai: langganan, persen: 100 - pSekali, ket: 'Berulang tiap masa langganan' },
  ];
});

const adaBagianBayar = computed(() => props.p.termin.length > 0 || props.p.pembayaran.length > 0 || props.p.rekening !== null || props.p.langkah.length > 0);

/**
 * Daftar yang butuh nomor atau warna menurut urutan dihitung di sini, bukan di
 * templat dari indeks v-for. Templat hanya menggambar apa yang sudah jadi, dan
 * kuncinya tidak pernah ikut tercetak sebagai teks.
 */
const langkahBernomor = computed(() => props.p.langkah.map((s, n) => ({ no: n + 1, judul: s.judul, ket: s.ket })));
const jaminanBernomor = computed(() => props.p.jaminan.map((j, n) => ({ no: n + 1, judul: j.judul, ket: j.ket })));
const terminBerwarna = computed(() => props.p.termin.map((t, n) => ({ label: t.label, persen: t.persen, nominal: t.nominal, warna: n % 4 })));

/** Pasangan baris untuk daftar "Termasuk" dan "Tidak termasuk" yang bersisian. */
const cakupan = computed(() => {
  const kiri = props.p.ruangLingkup;
  const kanan = props.p.tidakTermasuk;

  return Array.from({ length: Math.max(kiri.length, kanan.length) }, (_, i) => ({ kiri: kiri[i] ?? null, kanan: kanan[i] ?? null }));
});

const adaCakupan = computed(() => props.p.ruangLingkup.length > 0 || props.p.tidakTermasuk.length > 0);
const cakupanDua = computed(() => props.p.ruangLingkup.length > 0 && props.p.tidakTermasuk.length > 0);
const adaKetentuan = computed(() => props.p.jaminan.length > 0 || adaCakupan.value || props.p.syarat.length > 0);

/** Nomor bagian mengikuti bagian yang benar-benar tercetak: tanpa bagian pembayaran, ketentuan menjadi 03. */
const nomorBagian = computed(() => {
  const nomor = (n: number) => String(n).padStart(2, '0');
  let urut = 1;

  return {
    isi: nomor(urut++),
    rincian: nomor(urut++),
    pembayaran: adaBagianBayar.value ? nomor(urut++) : '',
    ketentuan: adaKetentuan.value ? nomor(urut++) : '',
  };
});

const judulKetentuan = computed(() => {
  if (props.p.jaminan.length > 0) return 'Jaminan dan ketentuan';
  if (adaCakupan.value && props.p.syarat.length > 0) return 'Cakupan dan ketentuan';

  return adaCakupan.value ? 'Cakupan penawaran' : 'Ketentuan';
});

/** Sub-judul hanya bila bagian ini punya lebih dari satu jenis isi; satu jenis saja sudah dinamai judul bagiannya. */
const perluSubjudul = computed(() => (props.p.jaminan.length > 0 ? 1 : 0) + (adaCakupan.value ? 1 : 0) + (props.p.syarat.length > 0 ? 1 : 0) >= 2);

/* ── perkiraan tinggi blok (mm); angkanya mengikuti CSS di bawah ── */

const para = (t: string, tambah: number): number => atas(Math.max(1, baris(t, LEBAR_ISI)) * BARIS + tambah);

function tinggiKepada(): number {
  const r = penerima.value;
  let n = 0;

  if (r.nama) n += baris(r.nama, 100, 10, true);
  if (r.jabatan) n += baris(r.jabatan, 100);
  if (r.perusahaan) n += baris(r.perusahaan, 100, 10, true);
  n += alamatSurat.value ? baris(alamatSurat.value, 100) : 1;

  return atas(4 + 1.2 + n * BARIS + 5);
}

const TINGGI_SALAM = BARIS + 2.4;

const tinggiTentang = (t: string): number => atas(2 + 0.26 + 4 + Math.max(1, baris(t, 128)) * BARIS + 5);

const TINGGI_BAGIAN = 16.4;
const TINGGI_SUB = 9.6;

/** Baris isi penawaran: nomor, nama dan uraian di kiri, kelompok dan masa di kanan. */
function tinggiLingkup(b: ButirCetak): number {
  const nama = Math.max(1, baris(b.nama, 114, 10.5, true));
  const ket = b.keterangan ? baris(b.keterangan, 114, 9) : 0;
  const kiri = nama * BARIS + (ket ? 0.8 + ket * 4.6 : 0);

  const kanan = Math.max(1, baris(b.kelompok, 38, 8, true)) * KECIL
    + Math.max(1, baris(b.masa, 38, 8.5)) * KECIL
    + (b.spesifikasi ? baris(b.spesifikasi, 38, 8.5) * KECIL : 0);

  return atas(6.4 + 0.3 + Math.max(kiri, kanan));
}

const TINGGI_KOMPOSISI = 38.6;

function tinggiBaris(b: ButirCetak): number {
  const nama = Math.max(1, baris(b.nama, 80, 10, true)) * BARIS;
  const tier = b.tier ? baris(b.tier, 80, 8.5) * KECIL : 0;

  return atas(4.4 + 0.3 + nama + tier);
}

const TINGGI_PITA_TOTAL = 22;

/** Label potongan ditulis pengguna dan bisa panjang: ia membungkus di lebar sisa dari kolom angka (96 mm dikurangi jarak dan angka). */
function tinggiTotal(): number {
  const isi = barisTotal.value.reduce((jumlah, r) => {
    const lebarAngka = (r.nilai.length + (r.kurang ? 2 : 0)) * 2;

    return jumlah + Math.max(1, baris(r.label, 96 - 4 - lebarAngka)) * BARIS + 0.6;
  }, 0);

  return atas(4 + isi + 3.6 + TINGGI_PITA_TOTAL + 5);
}

function tinggiTermin(): number {
  const rows = props.p.termin.reduce((j, t) => j + Math.max(1, baris(t.label, 100)) * BARIS + 2.8 + 0.3, 0);

  return atas(3 + 7 + 1.6 + KEPALA_TABEL + rows + 4);
}

function tinggiRekening(): number {
  const r = props.p.rekening;
  if (!r) return 0;

  const isi = Math.max(BARIS * Math.max(1, baris(r.bank ?? '', 40)), 6.4, BARIS * Math.max(1, baris(r.atasNama ?? '', 40)));

  return atas(1 + 3.2 + KECIL + 0.6 + isi + 3.2 + 0.6 + 3);
}

function tinggiLangkah(): number {
  const n = Math.max(1, props.p.langkah.length);
  const lebar = LEBAR_ISI / n - 4;

  const isi = props.p.langkah.reduce((maks, s) => Math.max(
    maks,
    Math.max(1, baris(s.judul, lebar, 10, true)) * BARIS + (s.ket ? 0.8 + baris(s.ket, lebar, 8.5) * KECIL : 0),
  ), 0);

  return atas(2 + 4 + 2.4 + 0.5 + 3 + 7 + isi + 4);
}

/** Panel jaminan: satu kolom per butir (paling banyak empat), tinggi mengikuti kolom yang paling panjang. */
function tinggiJaminan(): number {
  const n = Math.max(1, props.p.jaminan.length);
  const lebar = 160 / n - (n > 1 ? 6 : 0);

  const isi = props.p.jaminan.reduce((maks, j) => Math.max(
    maks,
    Math.max(1, baris(j.judul, lebar, 9.5, true)) * 4.6 + (j.ket ? 1 + baris(j.ket, lebar, 8.5) * KECIL : 0),
  ), 0);

  return atas(2 + 4 + 4 + 2.4 + isi + 4.5 + 0.5 + 0.3 + 3);
}

const tinggiButir = (t: string): number => atas(Math.max(1, baris(t, 160)) * BARIS + 1.2);

const tinggiCakupan = (c: { kiri: string | null; kanan: string | null }): number => atas(Math.max(1, baris(c.kiri, 76), baris(c.kanan, 76)) * BARIS + 1.2);

function tinggiKetentuan(k: Pasangan): number {
  const kiri = k.istilah ? baris(k.istilah, 42, 10, true) : 1;
  const kanan = baris(k.isi, 123);

  return atas(Math.max(1, kiri, kanan) * BARIS + 4.4 + 0.3);
}

/** Kalimat di atas kolom tanda tangan: mengikat tanda tangan pembeli pada penawaran dan nilainya. */
const kalimatSetuju = computed(() => ikatSatuan(
  `Dengan menandatangani kolom di sebelah kanan, ${usaha.value} menyetujui penawaran ${props.p.nomor} senilai ${rupiah(props.p.total)} dan ketentuan yang tertulis di dalamnya.`,
));

/**
 * Susunan dua kolom penutup. Bila penandatangannya bernama sama dengan penjual
 * ("Eqohsee" untuk EQOHSEE), baris nama penjual di atas tanda tangan hanya
 * mengulang dan dilewati; tingginya pindah ke ruang stempel, sehingga garis
 * kolom persetujuan pembeli di sebelahnya tetap sejajar.
 */
const ttd = computed(() => susunanPenutup(props.p.penandatangan, props.p.penjual.nama));

function tinggiTtd(): number {
  const t = props.p.penandatangan;
  const g = ttd.value;
  const kiri = 3 + BARIS + (g.barisPenjual ? BARIS : 0) + g.ruangKiri + GARIS_TTD + (t.nama ? BARIS : 0) + (t.jabatan ? BARIS : 0);
  const kanan = props.p.lembarPersetujuan ? 3 + BARIS + BARIS + g.ruangKanan + GARIS_TTD + KECIL : 0;
  /* Kalimat persetujuan: dua garis halus, jarak 3,4 mm di dalamnya, dan 3 mm sebelum kolom tanda tangan. */
  const setuju = props.p.lembarPersetujuan ? 0.26 + 3.4 + Math.max(1, baris(kalimatSetuju.value, 128)) * BARIS + 3.4 + 0.26 + 3 : 0;

  return atas(setuju + Math.max(kiri, kanan) + 2);
}

const blok = computed<Blok<Isi>[]>(() => {
  const p = props.p;
  const daftar: Blok<Isi>[] = [];
  const tambah = (tinggi: number, data: Isi, ekstra: Partial<Blok<Isi>> = {}) => daftar.push({ tinggi, data, ...ekstra });

  /* ── surat pengantar ── */
  tambah(tinggiKepada(), { jenis: 'kepada' });
  tambah(TINGGI_SALAM, { jenis: 'salam' }, { tahan: true });
  p.pembuka.forEach((t) => tambah(para(t, 3), { jenis: 'para', teks: t }));
  if (p.tentang) tambah(tinggiTentang(p.tentang), { jenis: 'tentang', teks: p.tentang });

  /* ── 01 isi penawaran ── */
  tambah(TINGGI_BAGIAN, { jenis: 'bagian', kunci: 'isi', judul: 'Isi penawaran', nomor: nomorBagian.value.isi }, { tahan: true });
  butir.value.forEach((b, i) => tambah(tinggiLingkup(b), { jenis: 'lingkup', i }));

  /* ── 02 rincian investasi ── */
  tambah(TINGGI_BAGIAN, { jenis: 'bagian', kunci: 'rincian', judul: 'Rincian investasi', nomor: nomorBagian.value.rincian }, { tahan: true });
  if (komposisi.value) tambah(TINGGI_KOMPOSISI, { jenis: 'komposisi' }, { tahan: true });
  butir.value.forEach((b, i) => tambah(tinggiBaris(b), { jenis: 'baris', i }, { tahan: i === butir.value.length - 1 }));
  tambah(tinggiTotal(), { jenis: 'total' });

  /* ── 03 pembayaran ── */
  if (adaBagianBayar.value) {
    tambah(TINGGI_BAGIAN, { jenis: 'bagian', kunci: 'pembayaran', judul: 'Pembayaran', nomor: nomorBagian.value.pembayaran }, { tahan: true });
    if (p.termin.length) tambah(tinggiTermin(), { jenis: 'termin' });
    p.pembayaran.forEach((t, i) => tambah(para(t, 2.4), { jenis: 'isi', teks: t }, { tahan: i === p.pembayaran.length - 1 && p.rekening !== null }));
    if (p.rekening) tambah(tinggiRekening(), { jenis: 'rekening' });
    if (p.langkah.length) tambah(tinggiLangkah(), { jenis: 'langkah' });
  }

  /* ── 04 jaminan dan ketentuan ── */
  if (adaKetentuan.value) {
    tambah(TINGGI_BAGIAN, { jenis: 'bagian', kunci: 'ketentuan', judul: judulKetentuan.value, nomor: nomorBagian.value.ketentuan }, { tahan: true });

    if (p.jaminan.length) tambah(tinggiJaminan(), { jenis: 'jaminan' });

    if (cakupanDua.value) {
      tambah(TINGGI_SUB, { jenis: 'cakupanKepala' }, { tahan: true });
      cakupan.value.forEach((c, i) => tambah(tinggiCakupan(c), { jenis: 'cakupan', i }));
    } else if (adaCakupan.value) {
      if (perluSubjudul.value) tambah(TINGGI_SUB, { jenis: 'subjudul', judul: p.ruangLingkup.length ? 'Ruang lingkup' : 'Tidak termasuk' }, { tahan: true });
      (p.ruangLingkup.length ? p.ruangLingkup : p.tidakTermasuk).forEach((t) => tambah(tinggiButir(t), { jenis: 'butir', teks: t }));
    }

    if (p.syarat.length) {
      if (perluSubjudul.value) tambah(TINGGI_SUB, { jenis: 'subjudul', judul: 'Ketentuan' }, { tahan: true });
      p.syarat.forEach((k, i) => tambah(tinggiKetentuan(k), { jenis: 'ketentuan', i, no: i + 1 }));
    }
  }

  if (p.catatan.length) {
    tambah(TINGGI_SUB, { jenis: 'subjudul', judul: 'Catatan' }, { tahan: true });
    p.catatan.forEach((t) => tambah(para(t, 2.4), { jenis: 'isi', teks: t }));
  }

  /* Paragraf penutup terakhir tidak dipisahkan dari tanda tangan: salam
     penutup yang jatuh sendirian di lembar baru tampak seperti surat yang robek. */
  p.penutup.forEach((t, i) => tambah(para(t, 3), { jenis: 'para', teks: t }, { tahan: i === p.penutup.length - 1 }));
  tambah(tinggiTtd(), { jenis: 'ttd', kunci: 'penutup' });

  return daftar;
});

/** Lembar sesudah sampul: kopnya ringkas, jadi semuanya berkapasitas sama. */
const halaman = computed(() => bagiHalaman<Isi>(blok.value, {
  kapasitas: () => LEMBAR - KAKI - RUANG_AMAN - TINGGI_KOP_RINGKAS - ATAS_LANJUTAN,
  beban: (isi) => (isi.some((b) => b.data.jenis === 'baris') ? KEPALA_TABEL : 0),
}));

const jumlahLembar = computed(() => halaman.value.length + 1);

/** Lembar tempat bagian dimulai; lembar pertama sesudah sampul adalah halaman 2. */
const halamanBagian = (kunci: KunciBagian): number | null => {
  const i = halaman.value.findIndex((isi) => isi.some((b) => b.data.kunci === kunci));

  return i < 0 ? null : i + 2;
};

interface Entri { nomor: string; judul: string; ket: string; hal: number }

/** Daftar pendek untuk keterangan daftar isi: "a", "a dan b", "a, b, dan c". */
const rangkai = (bagian: string[]): string => {
  if (bagian.length < 2) return bagian[0] ?? '';
  if (bagian.length === 2) return `${bagian[0]} dan ${bagian[1]}`;

  return `${bagian.slice(0, -1).join(', ')}, dan ${bagian[bagian.length - 1]}`;
};

/** Rangkaian yang muat satu baris daftar isi; butir yang tidak muat diganti "lainnya". */
const rangkaiMuat = (bagian: string[], maks = 58): string => {
  for (let n = bagian.length; n > 0; n--) {
    const teks = rangkai(n === bagian.length ? bagian : [...bagian.slice(0, n), 'lainnya']);

    if (teks.length <= maks) return teks;
  }

  return bagian[0] ?? '';
};

const hurufAwalBesar = (teks: string): string => teks.replace(/^./, (c) => c.toUpperCase());

const daftarIsi = computed<Entri[]>(() => {
  const n = nomorBagian.value;
  const p = props.p;
  const kandidat: { nomor: string; judul: string; ket: string; hal: number | null }[] = [
    { nomor: '', judul: 'Surat pengantar', ket: p.tentang ? 'Salam pembuka dan tentang EQOHSEE' : 'Salam pembuka', hal: 2 },
    {
      nomor: n.isi, judul: 'Isi penawaran', hal: halamanBagian('isi'),
      ket: `${p.butir.length} butir${p.modul > 0 ? `, ${p.modul} modul platform` : ''}`,
    },
    {
      nomor: n.rincian, judul: 'Rincian investasi', hal: halamanBagian('rincian'),
      ket: rangkai(['Harga per butir', ...(p.diskon > 0 ? ['potongan'] : []), ...(p.ppn > 0 ? ['PPN'] : []), 'total']),
    },
    {
      nomor: n.pembayaran, judul: 'Pembayaran', hal: halamanBagian('pembayaran'),
      ket: hurufAwalBesar(rangkaiMuat([
        ...(p.termin.length ? ['skema tahap'] : []),
        ...(p.rekening ? ['rekening'] : []),
        ...(p.langkah.length ? ['langkah sesudah setuju'] : []),
      ])),
    },
    {
      nomor: n.ketentuan, judul: judulKetentuan.value, hal: halamanBagian('ketentuan'),
      /* Isi yang benar-benar tercetak, bukan ulangan judulnya: nama ketentuan diambil dari baris "Istilah | isi". */
      ket: hurufAwalBesar(rangkaiMuat([
        ...(p.jaminan.length && !judulKetentuan.value.startsWith('Jaminan') ? ['jaminan'] : []),
        ...(p.ruangLingkup.length ? ['ruang lingkup'] : []),
        ...(p.tidakTermasuk.length ? ['pengecualian'] : []),
        ...p.syarat.map((k) => (k.istilah ?? '').trim().toLowerCase()).filter((t) => t !== ''),
      ])),
    },
    {
      nomor: '', judul: p.lembarPersetujuan ? 'Penutup dan persetujuan' : 'Penutup', hal: halamanBagian('penutup'),
      ket: p.lembarPersetujuan ? 'Tanda tangan dan kolom persetujuan' : 'Tanda tangan',
    },
  ];

  return kandidat.filter((e): e is Entri => e.hal !== null);
});

/* Baris berderet di satu lembar menjadi satu tabel atau daftar. */
type Segmen =
  | { jenis: 'tabel'; baris: Blok<Isi>[] }
  | { jenis: 'lingkup'; baris: Blok<Isi>[] }
  | { jenis: 'cakupan'; baris: Blok<Isi>[] }
  | { jenis: 'butir'; butir: Blok<Isi>[] }
  | { jenis: 'ketentuan'; butir: Blok<Isi>[] }
  | { jenis: 'satu'; b: Blok<Isi> };

function susunSegmen(isi: Blok<Isi>[]): Segmen[] {
  const hasil: Segmen[] = [];

  for (const b of isi) {
    const j = b.data.jenis;
    const akhir = hasil[hasil.length - 1];

    if (j === 'baris' || j === 'lingkup' || j === 'cakupan') {
      const jenis = j === 'baris' ? 'tabel' : j;

      if (akhir && akhir.jenis === jenis) (akhir as { baris: Blok<Isi>[] }).baris.push(b);
      else hasil.push({ jenis, baris: [b] } as Segmen);
    } else if (j === 'butir' || j === 'ketentuan') {
      if (akhir && akhir.jenis === j) (akhir as { butir: Blok<Isi>[] }).butir.push(b);
      else hasil.push({ jenis: j, butir: [b] } as Segmen);
    } else {
      hasil.push({ jenis: 'satu', b });
    }
  }

  return hasil;
}

const segmenHalaman = computed(() => halaman.value.map(susunSegmen));

/* ── sampul ── */

const faktaSampul = computed(() => {
  const p = props.p;
  const fakta: { label: string; nilai: string; ket: string | null }[] = [
    { label: 'Nilai penawaran', nilai: rupiah(p.total), ket: keteranganPajak.value },
    { label: 'Isi penawaran', nilai: `${p.butir.length} butir`, ket: p.modul > 0 ? `${p.modul} modul platform` : null },
  ];

  if (p.berlakuPanjang) {
    fakta.push({ label: 'Berlaku sampai', nilai: p.berlakuPanjang, ket: hariBerlaku.value !== null ? `${hariBerlaku.value} hari kalender` : null });
  }

  return fakta;
});

/** Kolom fakta: yang pertama (nilai) satu setengah kali selebar yang lain, karena angkanya paling panjang dan paling dicari. */
const kolomFakta = computed(() => (faktaSampul.value.length === 1 ? '1fr' : `1.5fr ${'1fr '.repeat(faktaSampul.value.length - 1)}`.trim()));

/** Penerima di sampul: perusahaan sebagai yang utama, orangnya di bawah; tanpa perusahaan, orangnya yang utama. */
const sampulUtama = computed(() => usaha.value);
const sampulOrang = computed(() => (penerima.value.perusahaan
  ? [penerima.value.nama, penerima.value.jabatan].filter(Boolean).join(', ')
  : (penerima.value.jabatan ?? '')));
const sampulAlamat = computed(() => alamatSurat.value.replace(/\n+/g, ', '));

/** Surel, WhatsApp, dan situs penjual sudah ada di kop sampul; di sini hanya yang tidak ada di sana. */
const metaSampul = computed(() => {
  const p = props.p;
  const oleh = [p.penandatangan.nama, p.penandatangan.jabatan].filter(Boolean).join(', ');

  return [
    { label: 'Tanggal', nilai: tempatTanggal.value },
    { label: 'Disiapkan oleh', nilai: oleh || p.penjual.nama },
  ];
});

/** Ukuran judul sampul menurut panjangnya, lengkap dengan tinggi barisnya (mm); terpanjang yang diizinkan, 160 karakter, tetap muat empat baris. */
const ukuranJudul = computed(() => {
  const n = props.p.judulSampul.length;

  if (n <= 42) return { pt: 24, baris: 10.4 };
  if (n <= 80) return { pt: 21, baris: 9.2 };
  if (n <= 120) return { pt: 18, baris: 8 };

  return { pt: 16, baris: 7.2 };
});

/* ── lembar yang meluap ── */

const meluap = ref<number[]>([]);
const catatMeluap = (n: number) => { if (!meluap.value.includes(n)) meluap.value.push(n); };

/** Nama berkas PDF mengikuti judul halaman; garis miring pada nomor surat tidak boleh masuk ke nama berkas. */
const judulHalaman = computed(() => `Surat penawaran ${props.p.nomor.replace(/\//g, '-')}`);

/** Catatan kaki pemilik bila ada; bila tidak, kontak, supaya lembar yang terlepas tetap dapat dihubungi. */
const kakiKiri = computed(() => props.p.catatanKaki || kakiKontak(kontak.value));

const butirKe = (i: number): ButirCetak => butir.value[i];
const ketentuanKe = (i: number): Pasangan => props.p.syarat[i];
/* Tanpa nol di depan: nomor butir sama dengan nomor baris di tabel harga, dan tidak tertukar dengan nomor bagian ("01"). */
const nomorButir = (i: number): string => String(i + 1);
const sel = (i: number) => cakupan.value[i];
</script>

<template>
  <Head :title="judulHalaman" />

  <PrintShell :title="judulHalaman" :kembali="props.kembali">
    <p v-if="meluap.length" class="cx-peringatan" role="alert">
      Isi halaman {{ meluap.join(' dan ') }} melebihi kertas dan akan terpotong di cetakan.
      Sampaikan ke pengembang bersama nomor surat {{ props.p.nomor }}.
    </p>

    <div class="cx-tumpukan">
      <!-- ══ lembar 1: sampul ══ -->
      <Lembar :nomor="1" :jumlah="jumlahLembar" :kiri="kakiKiri" :seni-kaki="false" @meluap="catatMeluap">
        <!-- Kontur tambang di bawah daftar isi: ciri EQOHSEE, dan mengisi kertas yang tidak butuh teks. -->
        <template #latar>
          <KonturCetak class="cx-latar pw-sp-kontur" view-box="0 230 1000 400" warna="#0F4C45" :kekuatan="0.34" memudar="atas" />
        </template>

        <template #kop>
          <KopEqohsee judul="Penawaran" :nomor="props.p.nomor" :tanda="tanda" :kontak="kontak" />
        </template>

        <div class="pw-sp">
          <section class="pw-sp-judul-blok">
            <h1 class="pw-sp-judul cp-display"
                :style="{ fontSize: `${ukuranJudul.pt}pt`, lineHeight: `${ukuranJudul.baris}mm` }">{{ props.p.judulSampul }}</h1>
            <p v-if="props.p.perihal" class="pw-sp-sub">{{ props.p.perihal }}</p>
          </section>

          <dl class="pw-fakta" :style="{ gridTemplateColumns: kolomFakta }">
            <div v-for="f in faktaSampul" :key="f.label" class="pw-fakta-butir">
              <dt class="cp-label">{{ f.label }}</dt>
              <dd class="pw-fakta-nilai cp-display cp-angka">{{ f.nilai }}</dd>
              <dd v-if="f.ket" class="cp-kecil">{{ f.ket }}</dd>
            </div>
          </dl>

          <section class="pw-sp-atas">
            <div class="pw-sp-penerima">
              <p class="cp-label">Disiapkan untuk</p>
              <p class="pw-sp-utama cp-display">{{ sampulUtama }}</p>
              <p v-if="sampulOrang" class="pw-sp-orang">{{ sampulOrang }}</p>
              <p v-if="sampulAlamat" class="pw-sp-alamat">{{ sampulAlamat }}</p>
            </div>

            <dl class="pw-sp-meta">
              <template v-for="m in metaSampul" :key="m.label">
                <dt>{{ m.label }}</dt>
                <dd>{{ m.nilai }}</dd>
              </template>
            </dl>
          </section>

          <section class="pw-daftar-isi" aria-label="Isi dokumen">
            <div class="pw-di-kepala">
              <p class="cp-label">Isi dokumen</p>
              <span class="pw-di-garis"></span>
            </div>

            <ol class="pw-di-daftar">
              <li v-for="e in daftarIsi" :key="e.judul">
                <span class="pw-di-no cp-display cp-angka">{{ e.nomor }}</span>
                <span class="pw-di-judul">{{ e.judul }}</span>
                <span class="pw-di-ket">{{ e.ket }}</span>
                <span class="pw-di-titik"></span>
                <span class="pw-di-hal cp-angka">{{ e.hal }}</span>
              </li>
            </ol>
          </section>
        </div>
      </Lembar>

      <!-- ══ lembar 2 dan seterusnya ══ -->
      <Lembar v-for="(isi, n) in halaman" :key="n" :nomor="n + 2" :jumlah="jumlahLembar" :kiri="kakiKiri"
              @meluap="catatMeluap">
        <template #kop>
          <KopEqohsee ringkas judul="Surat penawaran" :nomor="props.p.nomor" :tanda="tanda" />
        </template>

        <div class="pw-kolom">
          <template v-for="(sg, k) in segmenHalaman[n]" :key="k">

            <!-- ══ isi penawaran: satu baris per butir ══ -->
            <ol v-if="sg.jenis === 'lingkup'" class="pw-lingkup">
              <li v-for="r in sg.baris" :key="r.data.i" :data-taksir="r.tinggi">
                <span class="pw-li-no cp-display cp-angka">{{ nomorButir(r.data.i as number) }}</span>
                <div class="pw-li-isi">
                  <p class="pw-li-nama">{{ butirKe(r.data.i as number).nama }}</p>
                  <p v-if="butirKe(r.data.i as number).keterangan" class="pw-li-ket">{{ butirKe(r.data.i as number).keterangan }}</p>
                </div>
                <div class="pw-li-meta">
                  <p class="pw-li-kelompok">{{ butirKe(r.data.i as number).kelompok }}</p>
                  <p>{{ butirKe(r.data.i as number).masa }}</p>
                  <p v-if="butirKe(r.data.i as number).spesifikasi">{{ butirKe(r.data.i as number).spesifikasi }}</p>
                </div>
              </li>
            </ol>

            <!-- ══ rincian: tabel harga ══ -->
            <table v-else-if="sg.jenis === 'tabel'" class="pw-harga">
              <thead>
                <tr>
                  <th class="pw-kiri">No</th>
                  <th class="pw-kiri">Butir</th>
                  <th>Jumlah</th>
                  <th>Harga satuan</th>
                  <th>Subtotal</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="r in sg.baris" :key="r.data.i" :data-taksir="r.tinggi">
                  <td class="pw-no cp-angka">{{ butirKe(r.data.i as number).no }}</td>
                  <td>
                    <p class="pw-h-nama">{{ butirKe(r.data.i as number).nama }}</p>
                    <p v-if="butirKe(r.data.i as number).tier" class="pw-h-kecil">{{ butirKe(r.data.i as number).tier }}</p>
                  </td>
                  <td class="pw-kanan cp-angka">{{ butirKe(r.data.i as number).jumlah }}</td>
                  <td class="pw-kanan cp-angka">{{ rupiah(butirKe(r.data.i as number).harga) }}</td>
                  <td class="pw-kanan cp-angka pw-sub">{{ rupiah(butirKe(r.data.i as number).subtotal) }}</td>
                </tr>
              </tbody>
            </table>

            <!-- ══ cakupan dua kolom: termasuk dan tidak termasuk ══ -->
            <ul v-else-if="sg.jenis === 'cakupan'" class="pw-cakupan">
              <li v-for="r in sg.baris" :key="r.data.i" :data-taksir="r.tinggi">
                <span class="pw-ck-sel pw-ck-ya">{{ sel(r.data.i as number).kiri }}</span>
                <span class="pw-ck-sel pw-ck-tidak">{{ sel(r.data.i as number).kanan }}</span>
              </li>
            </ul>

            <ul v-else-if="sg.jenis === 'butir'" class="pw-daftar">
              <li v-for="(b, i) in sg.butir" :key="i" :data-taksir="b.tinggi">{{ b.data.teks }}</li>
            </ul>

            <dl v-else-if="sg.jenis === 'ketentuan'" class="pw-ketentuan">
              <div v-for="b in sg.butir" :key="b.data.i" class="pw-ket-baris" :data-taksir="b.tinggi">
                <dt v-if="ketentuanKe(b.data.i as number).istilah">{{ ketentuanKe(b.data.i as number).istilah }}</dt>
                <dt v-else class="pw-ket-no cp-angka">{{ b.data.no }}.</dt>
                <dd>{{ ketentuanKe(b.data.i as number).isi }}</dd>
              </div>
            </dl>

            <template v-else>

              <!-- ══ surat pengantar ══ -->
              <section v-if="sg.b.data.jenis === 'kepada'" class="pw-kepada" :data-taksir="sg.b.tinggi">
                <p class="cp-label pw-kepada-label">Kepada Yth.</p>
                <p v-if="penerima.nama" class="pw-tebal">{{ penerima.nama }}</p>
                <p v-if="penerima.jabatan">{{ penerima.jabatan }}</p>
                <p v-if="penerima.perusahaan" class="pw-tebal">{{ penerima.perusahaan }}</p>
                <p v-if="alamatSurat" class="pw-alamat-isi">{{ alamatSurat }}</p>
                <p v-else>di tempat</p>
              </section>

              <p v-else-if="sg.b.data.jenis === 'salam'" class="pw-salam" :data-taksir="sg.b.tinggi">Dengan hormat,</p>

              <p v-else-if="sg.b.data.jenis === 'para'" class="pw-para" :data-taksir="sg.b.tinggi">{{ sg.b.data.teks }}</p>

              <section v-else-if="sg.b.data.jenis === 'tentang'" class="pw-tentang" :data-taksir="sg.b.tinggi">
                <p class="cp-label">Tentang EQOHSEE</p>
                <p>{{ sg.b.data.teks }}</p>
              </section>

              <!-- ══ judul bagian bernomor ══ -->
              <div v-else-if="sg.b.data.jenis === 'bagian'" class="pw-bagian" :data-taksir="sg.b.tinggi">
                <span class="pw-bagian-no cp-display cp-angka">{{ sg.b.data.nomor }}</span>
                <h2 class="pw-bagian-judul cp-display">{{ sg.b.data.judul }}</h2>
                <span class="pw-bagian-garis"></span>
              </div>

              <!-- ══ rincian: komposisi sekali bayar dan berlangganan ══ -->
              <section v-else-if="sg.b.data.jenis === 'komposisi' && komposisi" class="pw-komposisi" :data-taksir="sg.b.tinggi">
                <p class="cp-label pw-kp-judul">Komposisi subtotal, sebelum potongan dan pajak</p>
                <div class="pw-kp-bar" role="img"
                     :aria-label="komposisi.map((k) => `${k.label} ${k.persen} persen`).join(', ')">
                  <span v-for="k in komposisi" :key="k.kunci" class="pw-kp-seg" :class="`pw-kp-${k.kunci}`"
                        :style="{ flexGrow: k.persen }">{{ k.persen >= 12 ? `${k.persen}%` : '' }}</span>
                </div>
                <dl class="pw-kp-legenda">
                  <div v-for="k in komposisi" :key="k.kunci" class="pw-kp-butir">
                    <dt><span class="pw-kp-kotak" :class="`pw-kp-${k.kunci}`"></span>{{ k.label }}</dt>
                    <dd class="pw-kp-nilai cp-display cp-angka">{{ rupiah(k.nilai) }}</dd>
                    <dd class="cp-kecil">{{ k.ket }}</dd>
                  </div>
                </dl>
              </section>

              <!-- ══ rincian: pajak dan pita total ══ -->
              <section v-else-if="sg.b.data.jenis === 'total'" class="pw-total" :data-taksir="sg.b.tinggi">
                <dl class="pw-total-garis">
                  <div v-for="r in barisTotal" :key="r.label" class="pw-total-baris">
                    <dt>{{ r.label }}</dt>
                    <dd class="cp-angka">{{ r.kurang ? '− ' : '' }}{{ r.nilai }}</dd>
                  </div>
                </dl>

                <div class="pw-pita">
                  <KonturCetak class="pw-pita-seni" view-box="0 380 1000 129" latar="#0C3F39" warna="#B4D96A"
                               :kekuatan="0.5" :teras="0.1" :tebal="0.9" memudar="kiri" />
                  <div class="pw-pita-isi">
                    <div>
                      <p class="pw-pita-label">Total investasi</p>
                      <p class="pw-pita-besar cp-display cp-angka">{{ rupiah(props.p.total) }}</p>
                      <p class="pw-pita-ket">{{ keteranganPajak }}</p>
                    </div>
                    <div class="pw-pita-bilang">
                      <p class="pw-pita-label">Terbilang</p>
                      <p class="pw-pita-terbilang">{{ props.p.terbilang }}</p>
                    </div>
                  </div>
                </div>
              </section>

              <!-- ══ pembayaran ══ -->
              <section v-else-if="sg.b.data.jenis === 'termin'" class="pw-termin" :data-taksir="sg.b.tinggi">
                <div class="pw-termin-bar" role="img" :aria-label="props.p.termin.map((t) => `${t.label} ${persen(t.persen)} persen`).join(', ')">
                  <span v-for="t in terminBerwarna" :key="t.label" class="pw-termin-seg" :class="`pw-termin-${t.warna}`"
                        :style="{ flexGrow: t.persen }">{{ t.persen >= 10 ? `${persen(t.persen)}%` : '' }}</span>
                </div>
                <table class="pw-termin-tabel">
                  <thead>
                    <tr>
                      <th class="pw-kiri">Tahap</th>
                      <th>Porsi</th>
                      <th>Nominal</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="t in props.p.termin" :key="t.label">
                      <td>{{ t.label }}</td>
                      <td class="pw-kanan cp-angka">{{ persen(t.persen) }}%</td>
                      <td class="pw-kanan cp-angka pw-sub">{{ rupiah(t.nominal) }}</td>
                    </tr>
                  </tbody>
                </table>
              </section>

              <p v-else-if="sg.b.data.jenis === 'isi'" class="pw-isi-bagian" :data-taksir="sg.b.tinggi">{{ sg.b.data.teks }}</p>

              <div v-else-if="sg.b.data.jenis === 'rekening' && props.p.rekening" class="pw-rekening-blok" :data-taksir="sg.b.tinggi">
                <div class="pw-rekening">
                  <div>
                    <p class="cp-label">Bank</p>
                    <p class="pw-rekening-nilai">{{ props.p.rekening.bank }}</p>
                  </div>
                  <div>
                    <p class="cp-label">Nomor rekening</p>
                    <p class="pw-rekening-nomor cp-mono">{{ props.p.rekening.nomor }}</p>
                  </div>
                  <div>
                    <p class="cp-label">Atas nama</p>
                    <p class="pw-rekening-nilai">{{ props.p.rekening.atasNama }}</p>
                  </div>
                </div>
              </div>

              <!-- ══ pembayaran: langkah sesudah persetujuan ══ -->
              <section v-else-if="sg.b.data.jenis === 'langkah'" class="pw-langkah" :data-taksir="sg.b.tinggi">
                <p class="cp-label pw-langkah-judul">Langkah sesudah penawaran disetujui</p>
                <ol class="pw-langkah-grid" :style="{ gridTemplateColumns: `repeat(${props.p.langkah.length}, 1fr)` }">
                  <li v-for="s in langkahBernomor" :key="s.no" class="pw-langkah-butir">
                    <span class="pw-langkah-no cp-display cp-angka">{{ s.no }}</span>
                    <p class="pw-langkah-nama">{{ s.judul }}</p>
                    <p v-if="s.ket" class="pw-langkah-ket">{{ s.ket }}</p>
                  </li>
                </ol>
              </section>

              <!-- ══ ketentuan: panel jaminan ══ -->
              <section v-else-if="sg.b.data.jenis === 'jaminan'" class="pw-jaminan-blok" :data-taksir="sg.b.tinggi">
                <div class="pw-jaminan">
                  <p class="cp-label pw-jaminan-judul">{{ props.p.jaminanJudul }}</p>
                  <div class="pw-jaminan-grid" :style="{ gridTemplateColumns: `repeat(${props.p.jaminan.length}, 1fr)` }">
                    <div v-for="j in jaminanBernomor" :key="j.no" class="pw-jaminan-butir">
                      <p class="pw-jaminan-nama cp-display">{{ j.judul }}</p>
                      <p v-if="j.ket" class="pw-jaminan-ket">{{ j.ket }}</p>
                    </div>
                  </div>
                </div>
              </section>

              <div v-else-if="sg.b.data.jenis === 'cakupanKepala'" class="pw-subjudul pw-ck-kepala" :data-taksir="sg.b.tinggi">
                <p class="cp-label">Termasuk</p>
                <p class="cp-label">Tidak termasuk</p>
              </div>

              <div v-else-if="sg.b.data.jenis === 'subjudul'" class="pw-subjudul" :data-taksir="sg.b.tinggi">
                <p class="cp-label">{{ sg.b.data.judul }}</p>
              </div>

              <!-- ══ penutup: tanda tangan penawar dan kolom persetujuan pembeli ══ -->
              <section v-else-if="sg.b.data.jenis === 'ttd'" class="pw-tanda" :data-taksir="sg.b.tinggi">
                <p v-if="props.p.lembarPersetujuan" class="pw-setuju">
                  <span class="cp-label">Persetujuan</span>
                  <span>{{ kalimatSetuju }}</span>
                </p>

                <div class="pw-tanda-kolom" :class="{ 'pw-tanda-dua': props.p.lembarPersetujuan }">
                  <div>
                    <p>Hormat kami,</p>
                    <p v-if="ttd.barisPenjual" class="pw-ttd-org cp-display">{{ props.p.penjual.nama }}</p>
                    <TandaTangan :nama="props.p.penandatangan.nama" :jabatan="props.p.penandatangan.jabatan"
                                 :otomatis="props.p.penandatangan.otomatis" :gambar="props.p.penandatangan.gambar"
                                 :ruang="ttd.ruangKiri" />
                  </div>

                  <div v-if="props.p.lembarPersetujuan">
                    <p>Menyetujui,</p>
                    <p class="pw-ttd-org cp-display">{{ usaha }}</p>
                    <div class="pw-ttd-ruang" :style="{ height: `${ttd.ruangKanan}mm` }"></div>
                    <div class="pw-ttd-garis">
                      <p class="cp-kecil">Nama terang, jabatan, dan tanggal</p>
                    </div>
                  </div>
                </div>
              </section>
            </template>
          </template>
        </div>
      </Lembar>
    </div>
  </PrintShell>
</template>

<style scoped>
.pw-kolom {
  padding-top: 8mm;
}

.pw-kanan { text-align: right; }

.pw-tebal { font-weight: 600; }

/* Zaitun yang lebih tua untuk tulisan kecil: zaitun aksen (#7A9E3A) hanya 3,1:1 di atas putih. */
.pw-di-no,
.pw-langkah-no {
  --zaitun-teks: #55732A;
}

/*
  ── sampul: kertas putih di bawah kop ──

  Versi pertama memakai bidang gelap setengah halaman dengan judul 34 pt dan
  dicoret pemilik: "terlalu besar, kurang menarik". Sampul kini memakai kop
  yang sama dengan faktur (bidang gelap hanya di kop), judul 16 sampai 24 pt
  di atas kertas putih, dan fakta pokok sebagai satu baris angka bergaris.
*/
.pw-sp {
  padding-top: 15mm;
}

/* 400 satuan kanvas pada lebar 210 mm = 84 mm; berkelanjutan dengan skala kop (0,21 mm per satuan). */
.pw-sp-kontur {
  height: 84mm;
}

.pw-sp-judul {
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 4;
  overflow: hidden;
  max-width: 150mm;
  font-weight: 800;
  letter-spacing: -.01em;
  text-wrap: balance;
  color: var(--ink);
}

.pw-sp-sub {
  max-width: 150mm;
  margin-top: 3mm;
  font-size: 11pt;
  line-height: 6mm;
  color: var(--redam);
}

/* Fakta pokok: garis teal di atas, garis halus di bawah; yang pertama (nilai) paling besar. */
.pw-fakta {
  display: grid;
  margin-top: 11mm;
  padding: 4mm 0 4.4mm;
  border-top: 0.5mm solid var(--teal);
  border-bottom: 0.26mm solid var(--garis);
}

.pw-fakta-butir + .pw-fakta-butir {
  padding-left: 6mm;
  border-left: 0.26mm solid var(--garis);
}

.pw-fakta-nilai {
  font-size: 14pt;
  line-height: 9mm;
  font-weight: 800;
  color: var(--ink);
}

.pw-fakta-butir:first-child .pw-fakta-nilai {
  font-size: 21pt;
  color: var(--teal);
}

.pw-sp-atas {
  display: grid;
  grid-template-columns: 1fr 74mm;
  gap: 10mm;
  margin-top: 12mm;
}

.pw-sp-penerima {
  min-width: 0;
}

.pw-sp-penerima .cp-label {
  margin-bottom: 1.4mm;
}

.pw-sp-utama {
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  overflow: hidden;
  font-size: 15pt;
  line-height: 7mm;
  font-weight: 800;
  color: var(--ink);
}

.pw-sp-orang {
  margin-top: 1mm;
  font-weight: 600;
}

.pw-sp-alamat {
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  overflow: hidden;
  margin-top: 0.4mm;
  font-size: 9pt;
  line-height: 4.6mm;
  color: var(--redam);
}

.pw-sp-meta {
  display: grid;
  grid-template-columns: 24mm 1fr;
  align-content: start;
  row-gap: 1.2mm;
}

.pw-sp-meta dt {
  font-size: 8pt;
  line-height: 5.4mm;
  font-weight: 600;
  color: var(--redam);
}

.pw-sp-meta dd {
  overflow-wrap: anywhere;
}

/* ── sampul: daftar isi dengan nomor halaman ── */
.pw-daftar-isi {
  margin-top: 13mm;
}

.pw-di-kepala {
  display: flex;
  align-items: center;
  gap: 4mm;
  height: 4mm;
  margin-bottom: 3mm;
}

.pw-di-garis {
  flex: 1 1 auto;
  border-top: 0.26mm solid var(--garis);
}

.pw-di-daftar li {
  display: flex;
  align-items: baseline;
  gap: 3mm;
  height: 6.6mm;
  line-height: 6.6mm;
}

.pw-di-no {
  flex: 0 0 9mm;
  font-size: 10pt;
  font-weight: 800;
  color: var(--zaitun-teks);
}

.pw-di-judul {
  flex: 0 0 auto;
  font-weight: 600;
}

.pw-di-ket {
  flex: 0 1 auto;
  min-width: 0;
  overflow: hidden;
  font-size: 9pt;
  white-space: nowrap;
  text-overflow: ellipsis;
  color: var(--redam);
}

.pw-di-titik {
  flex: 1 1 auto;
  min-width: 6mm;
  height: 0;
  border-top: 0.3mm dotted var(--garis);
  transform: translateY(-1.1mm);
}

.pw-di-hal {
  flex: 0 0 auto;
  font-weight: 600;
}

/* ── surat pengantar ── */
.pw-kepada {
  padding-bottom: 5mm;
}

.pw-kepada-label {
  margin-bottom: 1.2mm;
}

.pw-alamat-isi {
  white-space: pre-line;
}

.pw-salam {
  padding-bottom: 2.4mm;
}

.pw-para {
  padding-bottom: 3mm;
  white-space: pre-line;
}

.pw-tentang {
  display: grid;
  grid-template-columns: 36mm 1fr;
  gap: 6mm;
  margin-top: 2mm;
  padding: 4mm 0 5mm;
  border-top: 0.26mm solid var(--garis);
}

/* ── judul bagian bernomor ── */
.pw-bagian {
  display: flex;
  align-items: center;
  gap: 3mm;
  height: 16.4mm;
  padding: 6mm 0 3.4mm;
}

.pw-bagian-no {
  font-size: 13pt;
  line-height: 7mm;
  font-weight: 800;
  color: var(--zaitun);
}

.pw-bagian-judul {
  font-size: 13pt;
  line-height: 7mm;
  font-weight: 800;
  color: var(--ink);
}

.pw-bagian-garis {
  flex: 1 1 auto;
  border-top: 0.26mm solid var(--garis);
}

.pw-subjudul {
  height: 9.6mm;
  padding: 4mm 0 1.6mm;
}

/* ── 01 isi penawaran ── */
.pw-lingkup li {
  display: grid;
  grid-template-columns: 10mm 1fr 38mm;
  column-gap: 4mm;
  padding: 3.2mm 0;
  border-bottom: 0.26mm solid var(--garis-halus);
}

/* Teal, bukan zaitun: zaitun dipakai untuk nomor bagian, dan dua nomor "01" yang sewarna tampak sama arti. */
.pw-li-no {
  font-size: 11pt;
  line-height: 5.4mm;
  font-weight: 700;
  color: var(--teal);
}

.pw-li-isi {
  min-width: 0;
}

.pw-li-nama {
  font-size: 10.5pt;
  line-height: 5.4mm;
  font-weight: 700;
  color: var(--ink);
}

.pw-li-ket {
  margin-top: 0.8mm;
  font-size: 9pt;
  line-height: 4.6mm;
  color: var(--redam);
}

.pw-li-meta {
  font-size: 8.5pt;
  line-height: 4.4mm;
  color: var(--redam);
}

.pw-li-meta .pw-li-kelompok {
  font-size: 8pt;
  font-weight: 600;
  color: var(--ink);
}

/* ── 02 rincian: komposisi ── */
.pw-komposisi {
  padding: 3mm 0 5mm;
}

.pw-kp-judul {
  height: 4mm;
  margin-bottom: 2.2mm;
}

.pw-kp-bar {
  display: flex;
  gap: 0.6mm;
  height: 7mm;
}

/* Lebar sesuai porsi lewat flex-grow (basis 0): jarak antarsegmen ikut dihitung, jadi batang tidak melewati margin. */
.pw-kp-seg {
  display: flex;
  align-items: center;
  justify-content: center;
  flex: 1 1 0%;
  min-width: 0;
  font-size: 8.5pt;
  font-weight: 700;
}

.pw-kp-sekali { background: #0F4C45; color: #fff; }
.pw-kp-langganan { background: #8FB8B0; color: var(--ink); }

.pw-kp-legenda {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 6mm;
  margin-top: 3mm;
}

.pw-kp-butir dt {
  display: flex;
  align-items: center;
  gap: 2mm;
  font-size: 8pt;
  line-height: 4mm;
  font-weight: 600;
  color: var(--redam);
}

.pw-kp-kotak {
  flex: 0 0 auto;
  width: 2.6mm;
  height: 2.6mm;
}

.pw-kp-nilai {
  font-size: 12pt;
  line-height: 6mm;
  font-weight: 700;
  color: var(--ink);
}

/* ── 02 rincian: tabel harga ── */
.pw-harga {
  width: 100%;
  table-layout: fixed;
}

.pw-harga th {
  height: 8.4mm;
  padding: 0 2mm 1.6mm;
  vertical-align: bottom;
  font-size: 8pt;
  line-height: 4mm;
  font-weight: 600;
  text-align: right;
  color: var(--redam);
  border-bottom: 0.5mm solid var(--teal);
}

.pw-harga th.pw-kiri {
  text-align: left;
}

.pw-harga th:first-child { width: 9mm; padding-left: 0; }
.pw-harga th:nth-child(3) { width: 15mm; }
.pw-harga th:nth-child(4) { width: 30mm; }
.pw-harga th:nth-child(5) { width: 32mm; padding-right: 0; }

.pw-harga td {
  padding: 2.2mm 2mm;
  vertical-align: top;
  border-bottom: 0.26mm solid var(--garis-halus);
  overflow-wrap: anywhere;
}

.pw-harga td:first-child { padding-left: 0; }
.pw-harga td:last-child { padding-right: 0; }

.pw-no {
  color: var(--redam);
}

.pw-sub {
  font-weight: 600;
}

.pw-h-nama {
  font-weight: 600;
}

.pw-h-kecil {
  font-size: 8.5pt;
  line-height: 4.4mm;
  color: var(--redam);
}

/* ── 02 rincian: pajak dan pita total ── */
.pw-total {
  padding: 4mm 0 5mm;
}

.pw-total-garis {
  width: 96mm;
  margin-left: auto;
}

.pw-total-baris {
  display: flex;
  justify-content: space-between;
  gap: 4mm;
  padding: 0.3mm 0;
  line-height: 5.4mm;
}

.pw-total-baris dt {
  color: var(--redam);
}

.pw-pita {
  position: relative;
  height: 22mm;
  margin-top: 3.6mm;
  overflow: hidden;
  color: #fff;
}

.pw-pita-seni {
  position: absolute;
  inset: 0;
  display: block;
  width: 100%;
  height: 100%;
}

.pw-pita-isi {
  position: relative;
  display: grid;
  grid-template-columns: 1fr 76mm;
  align-items: center;
  gap: 6mm;
  height: 100%;
  padding: 0 6mm;
}

.pw-pita-label {
  font-size: 8pt;
  line-height: 4mm;
  font-weight: 600;
  color: #B7D0CA;
}

.pw-pita-besar {
  font-size: 22pt;
  line-height: 10mm;
  font-weight: 800;
  white-space: nowrap;
}

.pw-pita-ket {
  font-size: 8.5pt;
  line-height: 4.4mm;
  color: #D5E3DF;
}

.pw-pita-bilang {
  padding-left: 5mm;
  border-left: 0.26mm solid rgba(255, 255, 255, .3);
}

.pw-pita-terbilang {
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 3;
  overflow: hidden;
  font-size: 9pt;
  line-height: 4.4mm;
  font-style: italic;
  color: #F2F7F5;
}

/* ── 03 pembayaran ── */
.pw-termin {
  padding: 3mm 0 4mm;
}

.pw-termin-bar {
  display: flex;
  gap: 0.6mm;
  height: 7mm;
  margin-bottom: 1.6mm;
}

.pw-termin-seg {
  display: flex;
  align-items: center;
  justify-content: center;
  flex: 1 1 0%;
  min-width: 0;
  font-size: 8.5pt;
  font-weight: 700;
}

.pw-termin-0 { background: #0F4C45; color: #fff; }
.pw-termin-1 { background: #3F7F76; color: #fff; }
.pw-termin-2 { background: #8FB8B0; color: var(--ink); }
.pw-termin-3 { background: #C5D0CB; color: var(--ink); }

.pw-termin-tabel {
  width: 100%;
  table-layout: fixed;
}

.pw-termin-tabel th {
  height: 8.4mm;
  padding: 0 2mm 1.6mm;
  vertical-align: bottom;
  font-size: 8pt;
  line-height: 4mm;
  font-weight: 600;
  text-align: right;
  color: var(--redam);
  border-bottom: 0.5mm solid var(--teal);
}

.pw-termin-tabel th.pw-kiri {
  text-align: left;
}

.pw-termin-tabel th:first-child,
.pw-termin-tabel td:first-child { padding-left: 0; }
.pw-termin-tabel th:last-child,
.pw-termin-tabel td:last-child { padding-right: 0; }
.pw-termin-tabel th:nth-child(2) { width: 24mm; }
.pw-termin-tabel th:nth-child(3) { width: 44mm; }

.pw-termin-tabel td {
  padding: 1.4mm 2mm;
  vertical-align: top;
  border-bottom: 0.26mm solid var(--garis-halus);
}

.pw-isi-bagian {
  padding-bottom: 2.4mm;
  white-space: pre-line;
}

.pw-rekening-blok {
  padding: 1mm 0 3.8mm;
}

.pw-rekening {
  display: grid;
  grid-template-columns: 1fr 1.2fr 1fr;
  gap: 6mm;
  padding: 3.2mm 4mm;
  border: 0.26mm solid var(--garis);
}

.pw-rekening-nilai {
  font-weight: 600;
}

.pw-rekening-nomor {
  font-size: 11pt;
  line-height: 6.4mm;
  font-weight: 600;
}

/* ── 03 pembayaran: langkah ── */
.pw-langkah {
  padding: 2mm 0 4mm;
}

.pw-langkah-judul {
  height: 4mm;
  margin-bottom: 2.4mm;
}

.pw-langkah-grid {
  display: grid;
}

.pw-langkah-butir {
  padding: 3mm 4mm 0 0;
  border-top: 0.5mm solid var(--teal);
}

.pw-langkah-butir + .pw-langkah-butir {
  padding-left: 4mm;
}

.pw-langkah-no {
  display: block;
  font-size: 15pt;
  line-height: 7mm;
  font-weight: 800;
  color: var(--zaitun-teks);
}

.pw-langkah-nama {
  font-weight: 700;
}

.pw-langkah-ket {
  margin-top: 0.8mm;
  font-size: 8.5pt;
  line-height: 4.4mm;
  color: var(--redam);
}

/* ── 04 jaminan, cakupan, ketentuan ── */
.pw-jaminan-blok {
  padding: 2mm 0 3mm;
}

.pw-jaminan {
  padding: 4mm 5mm 4.5mm;
  border-top: 0.5mm solid var(--teal);
  border-bottom: 0.26mm solid var(--garis);
  background: #F4F8F6;
}

.pw-jaminan-judul {
  margin-bottom: 2.4mm;
}

.pw-jaminan-grid {
  display: grid;
}

.pw-jaminan-butir {
  padding: 0 3mm;
  border-left: 0.26mm solid var(--garis);
}

.pw-jaminan-butir:first-child {
  padding-left: 0;
  border-left: 0;
}

.pw-jaminan-butir:last-child {
  padding-right: 0;
}

.pw-jaminan-nama {
  font-size: 9.5pt;
  line-height: 4.6mm;
  font-weight: 700;
  color: var(--ink);
}

.pw-jaminan-ket {
  margin-top: 1mm;
  font-size: 8.5pt;
  line-height: 4.4mm;
  color: var(--redam);
}

.pw-ck-kepala {
  display: grid;
  grid-template-columns: 1fr 1fr;
  column-gap: 8mm;
}

.pw-cakupan li {
  display: grid;
  grid-template-columns: 1fr 1fr;
  column-gap: 8mm;
  padding-bottom: 1.2mm;
}

.pw-ck-sel {
  position: relative;
  padding-left: 5mm;
}

.pw-ck-sel:empty {
  visibility: hidden;
}

.pw-ck-sel::before {
  content: '';
  position: absolute;
  left: 0.4mm;
  top: 2mm;
  width: 1.4mm;
  height: 1.4mm;
}

.pw-ck-ya::before { background: var(--zaitun); }
.pw-ck-tidak::before { border: 0.26mm solid var(--redam); }

.pw-daftar li {
  position: relative;
  padding: 0 0 1.2mm 5mm;
}

.pw-daftar li::before {
  content: '';
  position: absolute;
  left: 0.4mm;
  top: 2mm;
  width: 1.4mm;
  height: 1.4mm;
  background: var(--zaitun);
}

.pw-ketentuan {
  border-top: 0.26mm solid var(--garis-halus);
}

.pw-ket-baris {
  display: grid;
  grid-template-columns: 42mm 1fr;
  gap: 5mm;
  padding: 2.2mm 0;
  border-bottom: 0.26mm solid var(--garis-halus);
}

.pw-ket-baris dt {
  font-weight: 700;
}

.pw-ket-baris .pw-ket-no {
  font-weight: 400;
  color: var(--redam);
}

/* ── penutup: tanda tangan dan persetujuan ── */

/* Kalimat persetujuan: label di kiri, kalimat di kanan, di antara dua garis halus. */
.pw-setuju {
  display: grid;
  grid-template-columns: 36mm 1fr;
  gap: 6mm;
  margin-bottom: 3mm;
  padding: 3.4mm 0;
  border-top: 0.26mm solid var(--garis);
  border-bottom: 0.26mm solid var(--garis);
}

.pw-tanda-kolom {
  display: grid;
  grid-template-columns: 1fr;
  padding-top: 3mm;
}

.pw-tanda-dua {
  grid-template-columns: 1fr 1fr;
  gap: 14mm;
}

.pw-ttd-org {
  font-weight: 700;
}

.pw-ttd-ruang {
  height: 15mm;
}

.pw-ttd-garis {
  max-width: 70mm;
  padding-top: 1.2mm;
  border-top: 0.3mm solid var(--ink);
}
</style>
