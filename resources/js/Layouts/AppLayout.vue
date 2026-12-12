<script setup lang="ts">
/**
 * Kerangka halaman Inertia.
 *
 * Menggambar bilah samping dan bilah atas yang sama dengan
 * layouts/app.blade.php, memakai kelas CSS yang sama pula (eq-*, dari
 * resources/css/eq-visual.css). Gayanya sengaja tidak ditulis ulang di
 * sini: dua salinan aturan warna yang panjang pasti berbeda isinya cepat
 * atau lambat, dan bedanya baru ketahuan saat orang membandingkan dua
 * halaman berdampingan.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { bersihkanSimpanan } from '../lapangan/pekerja';
import type { PropBersama } from '../types';
import KopHalaman from '../Components/KopHalaman.vue';
import KutipanKaki from '../Components/KutipanKaki.vue';
import TurSelamatDatang from '../Components/TurSelamatDatang.vue';
import MuatBerjalan from '../Components/MuatBerjalan.vue';
import LencanaAnggota from '../Components/LencanaAnggota.vue';
import IklanPembuka from '../Components/IklanPembuka.vue';
import IklanAdsense from '../Components/IklanAdsense.vue';
import type { RingkasHak } from '../anggota';

/*
  `<Link>` HANYA untuk tujuan yang benar-benar dirender Inertia.

  `<a href>` selalu memicu navigasi peramban penuh — Inertia tidak
  mencegat klik anchor apa pun kecuali lewat komponennya sendiri. Ini
  pernah tertinggal: sidebar Vue ini menyalin markup sidebar Blade apa
  adanya, termasuk `<a href>`-nya, sehingga berpindah antar DUA halaman
  yang sama-sama Inertia pun tetap memuat ulang penuh — persis cacat
  yang seharusnya sudah tidak ada begitu keduanya sama-sama Vue.

  Dugaan bahwa <Link> otomatis jatuh ke navigasi penuh ketika tanggapannya
  bukan Inertia itu KELIRU, dan keliru dengan cara yang mahal: ia mengirim
  permintaan ber-header X-Inertia, menerima HTML utuh, lalu menampilkan
  modal galat dan tetap diam. Sempat terjadi persis begitu — seluruh menu
  memakai <Link>, dan dari halaman Vue tidak satu pun menu bisa diklik.

  Karena itu server menandai tiap tautan (`inertia: true/false`, dari
  App\Support\RuteInertia) dan komponen di bawah memilih bentuk tautannya
  sesuai tanda itu.
*/
const tautan = (inertia: boolean) => (inertia ? Link : 'a');

const halaman = usePage<PropBersama>();
const menu    = computed(() => halaman.props.menu);

/*
  Sampul hanya dikirim server pada halaman AWAL tiap modul — lihat
  HandleInertiaRequests::sampul(). Di sini tidak ada aturan kedua tentang
  kapan ia muncul: aturan yang ditulis di dua tempat akan berselisih, dan
  yang di sisi peramban adalah yang paling sulit diperiksa.
*/
const sampul  = computed(() => (halaman.props as Record<string, unknown>).sampul as any ?? null);

/*
  Pengenalan situs.

  Server mengirim LANGKAHNYA, bukan sekadar penanda, dan hanya kepada
  akun yang memang belum menyelesaikannya. Karena isinya sudah ada
  bersama halaman, sambutan bagi pengguna baru tidak menyentuh jaringan
  sama sekali — tidak ada permintaan yang dapat gagal, dan tidak ada
  kotak galat yang muncul lagi pada tiap penyegaran.

  Terbukanya DIPEGANG DI SINI sesudah itu, tidak terus terikat pada
  prop-nya: penanda di server baru berubah setelah permintaan
  penyelesaiannya sampai, dan sepanjang jeda itu tiap perpindahan
  halaman akan menyalakan ulang sambutan yang baru saja ditutup orangnya.
*/
const turBawaan  = computed(() => (halaman.props as Record<string, unknown>).tur as any[] | null ?? null);
const sampulHalaman = computed(() =>
  ((halaman.props as Record<string, unknown>).sampul as
    { gambar: string; webp?: string | null; srcset?: string | null; keterangan?: string | null } | null) ?? null);
const turTerbuka = ref(Boolean(turBawaan.value?.length));

/* Membuka lagi dari menu akun.
 *
 * Pengguna lama tidak membawa `tur` pada propnya — server hanya
 * menyusunnya bagi yang belum menyelesaikan pengenalan — sehingga di
 * sini isinya memang diambil lewat /tur. Itu satu-satunya jalur yang
 * masih menyentuh jaringan, dan satu-satunya yang pantas menampilkan
 * pesan bila gagal. */
function bukaTur() {
  akunTerbuka.value = false;
  turTerbuka.value  = true;
}

/** Ikon modul yang sedang dibuka, untuk kotak pemindah modul. */
const ikonModul = computed(() => menu.value?.modul?.find((m) => m.aktif)?.ikon ?? null);

/** Butir menu yang sedang dibuka, untuk remah roti dan judul cadangan. */
const butirAktif = computed(() => menu.value?.grup
  ?.flatMap((g) => g.butir).find((b) => b.aktif) ?? null);

/**
 * Judul halaman.
 *
 * CADANGANNYA BUKAN KATA UMUM. "Dashboard" sebagai cadangan membuat
 * enam modul berbeda — Energi, Lingkungan, Biaya, Geoteknik, Peledakan,
 * Angkutan — mencetak judul yang sama persis di kopnya, sebab keenam
 * controllernya memang tidak mengirim `judul`. Yang terbaca bukan
 * "judulnya belum diisi" melainkan "saya sedang di dasbor", pada enam
 * halaman yang bukan dasbor.
 *
 * Jatuhnya ke butir menu yang sedang dibuka, lalu ke nama modulnya:
 * keduanya selalu ada, dan keduanya selalu menyebut tempat yang benar.
 */
const judul = computed(() => (halaman.props as Record<string, unknown>).judul as string
  || butirAktif.value?.label
  || menu.value?.label
  || 'EQOHSEE');
const subjudul   = computed(() => (halaman.props as Record<string, unknown>).subjudul as string | undefined);
const pengguna   = computed(() => halaman.props.pengguna);

/* Membership Cloud (null di mode dedicated): lencana di avatar, chip
   status di bilah atas, dan butir Langganan di menu akun. */
const hak = computed(() => ((halaman.props as Record<string, unknown>).hak as RingkasHak | null | undefined) ?? null);
const chipHak = computed<{ teks: string; url: string; nada: string } | null>(() => {
  /* Akun demo (Update 52): sisa waktunya lebih penting daripada paket
     apa pun — sesudah tanggal itu akunnya tidak dapat masuk lagi. */
  const demo = pengguna.value?.demoBerakhir;
  if (demo) {
    const t = new Date(demo);
    const label = t.toLocaleString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
    return { teks: `Akun demo · berakhir ${label}`, url: '/harga', nada: 'eq-chip-hak-uji' };
  }
  const h = hak.value;
  if (!h || pengguna.value?.admin) return null;
  if (h.status === 'uji_coba') return { teks: `Uji coba ${h.namaPaket.split(' — ')[0]} · ${h.sisaHari ?? 0} hari`, url: '/langganan', nada: 'eq-chip-hak-uji' };
  if (h.status === 'tenggang') return { teks: 'Masa tenggang — perpanjang', url: '/langganan', nada: 'eq-chip-hak-peringatan' };
  if (h.status === 'terbatas') return { teks: 'Masa terbatas — hanya baca', url: '/langganan', nada: 'eq-chip-hak-peringatan' };
  // Penawaran lanjut personal (Update 33) mengalahkan ajakan umum.
  if (h.penawaran) return { teks: `Hemat ${h.penawaran.label} · ${h.penawaran.sisaHari} hari lagi`, url: h.penawaran.tautan, nada: 'eq-chip-hak-uji' };
  if (h.paket === 'BRONZE') {
    return h.pernahUjiCoba || h.workspace
      ? { teks: 'Upgrade', url: '/harga', nada: 'eq-chip-hak-upgrade' }
      : { teks: `Coba ${h.ujiCoba?.nama ?? 'Silver'} gratis`, url: '/workspace/baru', nada: 'eq-chip-hak-upgrade' };
  }

  return null;
});
const kilat      = computed(() => halaman.props.kilat);
const pengumuman = computed(() => halaman.props.pengumuman ?? 0);

/* Lonceng tugas persetujuan Miners — TugasSaya Safe Track: hanya modul
   yang memang ada isinya, dan angka yang sama dengan penanda butir
   "Outstanding" di bilah samping. Kosong berarti tidak digambar. */
const tugasMiners = computed<{ kunci: string; label: string; jumlah: number; url: string; sebut: string }[]>(
  () => ((halaman.props as Record<string, unknown>).tugasMiners as any[]) ?? []);
const totalTugas = computed(() => tugasMiners.value.reduce((n, t) => n + t.jumlah, 0));
const tugasTerbuka = ref(false);

const lacisTerbuka = ref(false);
const sempit       = ref(false);

/* ─────────── Kop halaman ───────────
 *
 * DIRENDER DI SINI, BUKAN DI TIAP HALAMAN. Kop adalah kerangka, sama
 * seperti bilah atas dan bilah samping: ia menyebut di mana pembacanya
 * berada. Ditulis ulang pada dua ratusan halaman, tingginya akan
 * berselisih, jarak remahnya berselisih, dan ukuran judulnya
 * berselisih — dan selisih itu terbaca sebagai aplikasi yang
 * dikerjakan beberapa orang yang tidak pernah bertemu.
 *
 * Halaman yang memang perlu kop khusus mengirim `kop: false` dari
 * controllernya lalu menggambar kopnya sendiri.
 */

const kopSendiri = computed(() => (halaman.props as Record<string, unknown>).kop === false);

/**
 * Isian tambahan kop yang dikirim halaman lewat controllernya.
 *
 * Kop dirender kerangka, sehingga halaman tidak dapat mengisi slotnya.
 * Yang dapat dikirimnya adalah DATA — dan itu memang batas yang benar:
 * kop yang dapat diisi markup sembarang akan segera berbeda-beda
 * bentuknya, dan seluruh alasan memindahkannya ke kerangka hilang.
 */
const kopIsi = computed(() => {
  const k = (halaman.props as Record<string, unknown>).kop;

  return k && typeof k === 'object' ? k as Record<string, any> : {};
});

const remahKop = computed<[string, string | null][]>(() => {
  const r: [string, string | null][] = [];
  const m = menu.value;

  if (!m) return r;

  // Akar modul menjadi tautan HANYA bila pembacanya tidak sedang
  // berdiri di sana. Remah yang menautkan ke halaman yang sedang
  // dibuka terlihat dapat ditekan dan tidak membawa ke mana pun.
  r.push([m.label, butirAktif.value && m.akar && !butirAktif.value.aktif ? m.akar : null]);

  if (butirAktif.value && butirAktif.value.label !== m.label) {
    r.push([butirAktif.value.label, null]);
  }

  return r;
});

/* ─────────── Bilah pindah sub-halaman ───────────
 *
 * HANYA DI HALAMAN BERANDA MODUL, bukan di tiap halaman. Bilah samping
 * sudah memuat daftar yang sama persis dan selalu terlihat; digambar
 * lagi di atas tiap halaman, yang bertambah bukan kemudahan berpindah
 * melainkan dua salinan daftar yang sama pada satu layar — dan yang
 * kedua memakan tiga baris tepat di tempat isi halaman seharusnya
 * dimulai.
 *
 * Di beranda modul ia bukan salinan melainkan INDEKS: halaman itu
 * memang bertugas memperkenalkan isi modulnya, dan di situlah daftar
 * lengkap justru yang dicari.
 */

const diBeranda = computed(() => {
  // Server yang memutuskan (HandleInertiaRequests::diBeranda): butir yang
  // menyala di seluruh halaman modulnya — Daftar Audit SMKP — tidak
  // menjadikan tiap halamannya beranda.
  if (typeof menu.value?.beranda === 'boolean') return menu.value.beranda;

  const pertama = menu.value?.grup?.[0]?.butir?.[0];

  return !!pertama && !!butirAktif.value && pertama.url === butirAktif.value.url;
});

const pindahCepat = computed(() => {
  if (!diBeranda.value) return [];

  const grup = menu.value?.grup ?? [];
  const semua = grup.flatMap((g) => g.butir.map((b) => ({ butir: b, grup: g.nama })));

  // Satu butir tidak perlu bilah pindah: tidak ada tempat lain untuk
  // dituju, dan barisnya hanya menggambar tombol menuju halaman yang
  // sedang dibuka.
  if (semua.length < 2) return [];

  /* LABEL YANG BERULANG DIBERI NAMA GRUPNYA.
   *
   * Bilah samping membedakan butir bernama sama lewat judul grup di
   * atasnya — Miners punya "MCU" pada Pendaftaran, pada Riwayat, dan
   * pada Outstanding. Diratakan menjadi satu baris, judul grupnya
   * hilang dan yang tersisa adalah tiga pil bertuliskan "MCU" yang
   * menuju tiga tempat berbeda. Itu bukan navigasi yang padat,
   * melainkan navigasi yang tidak dapat dipakai.
   */
  const hitung = new Map<string, number>();
  for (const { butir } of semua) hitung.set(butir.label, (hitung.get(butir.label) ?? 0) + 1);

  return semua.map(({ butir, grup: nama }) => ({
    ...butir,
    label: (hitung.get(butir.label) ?? 0) > 1 && nama
      ? `${nama} · ${butir.label}`
      : butir.label,
  }));
});

/* ─────────── Akun ─────────── */

const akunTerbuka = ref(false);

/**
 * Inisial: satu huruf dari dua kata pertama namanya.
 *
 * Bukan satu huruf saja. Pada daftar pengguna sungguhan, "Budi" dan
 * "Bambang" menghasilkan lingkaran yang sama persis — dan lingkaran
 * itulah satu-satunya penanda akun siapa yang sedang dibuka.
 */
const inisial = computed(() => (pengguna.value?.nama ?? '?')
  .split(/\s+/).filter(Boolean).slice(0, 2)
  .map((k) => k.charAt(0).toUpperCase()).join('') || '?');

/* ─────────── Pintasan pencarian ─────────── */

const kotakCari = ref<HTMLInputElement | null>(null);

/* ─────────── Perusahaan yang sedang dilihat ─────────── */

const perusahaanTerbuka = ref(false);

const pilihanPerusahaan = computed(() => pengguna.value?.perusahaanPilihan ?? []);

/**
 * Keterangan "data gabungan" bagi administrator.
 *
 * Administrator yang belum menyempitkan pandangannya melihat data SELURUH
 * perusahaan sekaligus, dan sebagian besar daftar tidak menyebut
 * perusahaan pemilik barisnya. Pada pemasangan contoh — lima perusahaan
 * dengan isi yang sama — hasilnya setiap barang, kontrak, periode gaji,
 * dan pekerja tampil berulang tanpa pembeda, dan yang terbaca adalah
 * data yang tergandakan, bukan data lima perusahaan.
 *
 * Pengguna perusahaan tidak pernah melihat bilah ini: datanya memang
 * selalu satu perusahaan. Ditutup sekali, ia diam sampai sesi peramban
 * berakhir — cukup untuk tidak mengganggu, tidak cukup untuk terlupa.
 */
const KUNCI_GABUNGAN = 'eq-gabungan-ditutup';
const gabunganDitutup = ref(false);
try { gabunganDitutup.value = sessionStorage.getItem(KUNCI_GABUNGAN) === '1'; } catch { /* mode privat */ }

const tampilGabungan = computed(() => !!pengguna.value?.admin
  && pilihanPerusahaan.value.length > 1
  && !pengguna.value?.perusahaanDilihat
  && !gabunganDitutup.value);

function tutupGabungan() {
  gabunganDitutup.value = true;
  try { sessionStorage.setItem(KUNCI_GABUNGAN, '1'); } catch { /* mode privat */ }
}

function pilihDariGabungan() {
  perusahaanTerbuka.value = true;
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

/**
 * Nama yang ditulis di bilah atas.
 *
 * "Semua perusahaan" bukan teks cadangan melainkan keadaan yang sah:
 * administrator yang belum menyempitkan pandangannya memang sedang
 * melihat seluruhnya, dan kotak kosong di tempat itu terbaca sebagai
 * data yang gagal dimuat.
 */
const namaPerusahaan = computed(() => pengguna.value?.perusahaan ?? 'Semua perusahaan');

function gantiPerusahaan(id: number | null) {
  perusahaanTerbuka.value = false;

  // Seluruh halaman dimuat ulang, bukan sebagian: yang berubah adalah
  // lingkup DATA, sehingga tiap angka di layar — termasuk yang di bilah
  // samping dan di dasbor — harus dihitung ulang. Menjaga sebagian
  // keadaan akan menyisakan angka perusahaan sebelumnya di samping
  // angka perusahaan yang baru.
  router.post('/perusahaan-dilihat', { perusahaan: id });
}

/**
 * Panel pemindah modul.
 *
 * Menggantikan kisi 22 ikon telanjang yang dulu duduk di atas menu.
 * Kisi itu padat dan tidak dapat dibaca: ikon tanpa label memaksa orang
 * menghafal posisi, dan yang tidak hafal menekan satu per satu sampai
 * ketemu. Sekarang yang terlihat hanya NAMA modul yang sedang dibuka;
 * daftar lengkapnya — beserta labelnya — muncul saat diminta.
 */
const modulTerbuka = ref(false);

/* ─────────── Bilah samping yang DILIPAT ───────────
 *
 * Keadaan terlipat hanya ada di layar ≥ 1024 px; di bawahnya bilah
 * samping berupa laci berlabel penuh. `sempit` bertahan di
 * localStorage, jadi yang menentukan perilakunya adalah keduanya
 * sekaligus — tanpa ini, memperkecil jendela di keadaan terlipat
 * membuat laci ponsel ikut memindahkan daftar modulnya ke panel
 * melayang yang tidak pada tempatnya.
 */
const layarLebar = ref(true);
let mqLebar: MediaQueryList | null = null;
const ubahLebar = () => { layarLebar.value = !!mqLebar?.matches; };
const lipatAktif = computed(() => sempit.value && layarLebar.value);

/*
 * DAFTAR MODUL SAAT TERLIPAT: panel melayang di kanan bilah, berlabel.
 *
 * Dulu daftarnya tetap dirender di dalam kolom selebar 48 px — tiap nama
 * modul tersusun berdiri satu huruf per baris ("D-a-s-h-b-o-a-r-d"),
 * setinggi 140–218 px per butir, dan menunya praktis hilang. Panelnya
 * di-Teleport ke <body> dengan posisi fixed: bilah samping memotong
 * luapannya (overflow:hidden), dan apa pun yang menjorok ke kanan dari
 * dalamnya akan terpangkas.
 */
const tombolModul = ref<HTMLElement | null>(null);
const panelModul  = ref<HTMLElement | null>(null);
const posModul    = ref<{ top: number; left: number; maxH: number } | null>(null);

function letakkanModul() {
  const r = tombolModul.value?.getBoundingClientRect();
  if (!r) return;
  /* Dari tepi kanan BILAHNYA, bukan tombolnya: tombol berbantalan 12 px
     di dalam bilah, dan panel yang diukur dari tombol menempel tepat di
     tepi bilah tanpa celah. */
  const kanan = sisi.value?.getBoundingClientRect().right ?? r.right;
  const top = Math.max(8, Math.round(r.top));
  posModul.value = { top, left: Math.round(kanan + 10), maxH: Math.max(220, window.innerHeight - top - 16) };
}

function alihModul() {
  modulTerbuka.value = !modulTerbuka.value;
  tip.value = null;
  if (modulTerbuka.value && lipatAktif.value) letakkanModul();
}

/* Klik di luar panel melayang menutupnya. Hanya saat terlipat: daftar
   sebaris di bilah yang lebar memang dibuka-tutup dari tombolnya. */
function tutupModulLuar(e: MouseEvent) {
  if (!modulTerbuka.value || !lipatAktif.value) return;
  const t = e.target as Node;
  if (panelModul.value?.contains(t) || tombolModul.value?.contains(t)) return;
  modulTerbuka.value = false;
}

/*
 * KETERANGAN BUTIR SAAT TERLIPAT.
 *
 * Bilah selebar 72 px hanya memuat ikon. Tanpa keterangan, orang harus
 * menebak — dan beberapa ikon memang mirip. Keterangannya digambar di
 * luar bilah (Teleport, fixed) karena alasan yang sama dengan panel
 * modul. Label aslinya tetap ada untuk pembaca layar (disembunyikan
 * secara visual saja), jadi keterangan ini aria-hidden.
 */
const tip = ref<{ teks: string; x: number; y: number } | null>(null);
const sisi = ref<HTMLElement | null>(null);

function tunjukTip(e: Event) {
  if (!lipatAktif.value) { tip.value = null; return; }
  const el = (e.target as HTMLElement | null)?.closest?.('[data-tip]') as HTMLElement | null;
  if (!el || !sisi.value?.contains(el)) return;
  const r = el.getBoundingClientRect();
  const a = sisi.value.getBoundingClientRect();
  tip.value = { teks: el.dataset.tip ?? '', x: Math.round(a.right + 10), y: Math.round(r.top + r.height / 2 - 14) };
}

function sembunyiTip(e: MouseEvent | FocusEvent) {
  const dari = (e.target as HTMLElement | null)?.closest?.('[data-tip]');
  const ke = (e.relatedTarget as HTMLElement | null)?.closest?.('[data-tip]');
  if (dari && ke === dari) return;
  tip.value = null;
}

watch(lipatAktif, () => { tip.value = null; modulTerbuka.value = false; });
watch(() => halaman.url, () => {
  tip.value = null;
  if (lipatAktif.value) modulTerbuka.value = false;
});

/**
 * Tanggal hari ini, ditulis lengkap dalam bahasa Indonesia.
 *
 * Menggantikan nama penyapa di baris kecil ini. Namanya PINDAH ke chip
 * akun di ujung kanan — dicetak di kedua ujung, nama yang sama muncul
 * dua kali pada satu baris pandang.
 *
 * Dihitung di peramban dengan alasan yang sama seperti sapaannya:
 * server berjalan pada UTC, dan tanggal UTC berganti pukul delapan pagi
 * di lokasi tambang — "Senin" yang tercetak sepanjang Minggu malam
 * terbaca sebagai kalender aplikasi yang salah.
 */
const hariIni = computed(() => new Intl.DateTimeFormat('id-ID', {
  weekday: 'long', day: 'numeric', month: 'long', year: 'numeric',
}).format(new Date()));

/**
 * Sapaan menurut jam setempat.
 *
 * Dihitung di peramban, bukan di server. Server berjalan pada UTC,
 * sedangkan yang membaca sapaan ini duduk di lokasi tambang: sapaan
 * "Selamat malam" pada pukul sembilan pagi terbaca sebagai jam aplikasi
 * yang salah, bukan sebagai basa-basi yang keliru.
 */
const sapaan = computed(() => {
  const j = new Date().getHours();

  if (j < 11) return 'Selamat pagi';
  if (j < 15) return 'Selamat siang';
  if (j < 19) return 'Selamat sore';

  return 'Selamat malam';
});

/* Penggal nama depan DIBUANG bersama sapaan bernamanya. Chip akun
   mencetak nama LENGKAP beserta gelarnya — di sana gelar memang bagian
   dari identitas, bukan sisipan yang mengganggu seperti pada sapaan. */

const cari = ref('');

/**
 * Modul audit SMKP (porting Aurorasys) memakai kotak cari, lonceng
 * temuan lewat target, dan keterangan penempatan akunnya sendiri —
 * seperti bilah atas Aurorasys. Modul lain tidak berubah.
 */
const modulAudit = computed(() => menu.value?.kunci === 'smkp');

/** Temuan SMKP lewat target yang belum ditutup (prop bersama `peringatan`). */
const peringatan = computed(() => Number(halaman.props.peringatan ?? 0));

/**
 * Pencarian menuju daftar pekerja, sebab hanya itu yang benar-benar
 * dapat dicari hari ini — nama, NIK, dan jabatan, lewat `q` pada
 * /miners. Kotak cari yang tidak menuju ke mana-mana lebih buruk
 * daripada tidak ada: ia menjanjikan sesuatu lalu diam.
 *
 * Di modul audit SMKP kotak yang sama mencari AUDIT — judul,
 * perusahaan, ketua auditor — lewat `q` pada /smkp, persis bilah atas
 * Aurorasys.
 */
function kirimCari() {
  const q = cari.value.trim();

  if (modulAudit.value) {
    router.get('/smkp', q ? { q } : {}, { preserveState: false });
    return;
  }

  router.get('/miners', q ? { q } : {}, { preserveState: false });
}

/* Tinggi bilah atas diterbitkan sebagai `--eq-topbar-h`.

   Halaman yang punya kepala MELEKAT sendiri — daftar periksa inspeksi,
   misalnya — harus melekat tepat di bawah bilah ini, dan tingginya
   tidak tetap: 66px di ponsel, 71px di layar lebar, dan berubah lagi
   bila judul halamannya memerlukan dua baris. Angka yang ditulis
   tangan di halaman itu benar pada satu lebar saja; pada lebar yang
   lain kepalanya tersembunyi sebagian di balik bilah atas, atau
   menyisakan celah tempat baris tabel lewat. */
let ukur: ResizeObserver | null = null;

onMounted(() => {
  try {
    sempit.value = localStorage.getItem('eq-sisi-sempit') === '1';
  } catch { /* mode privat */ }

  if (sempit.value) document.body.classList.add('eq-sempit');

  window.addEventListener('keydown', pintasan);
  document.addEventListener('click', tutupModulLuar);

  if (typeof window.matchMedia === 'function') {
    mqLebar = window.matchMedia('(min-width: 1024px)');
    ubahLebar();
    mqLebar.addEventListener?.('change', ubahLebar);
  }

  const bilah = document.querySelector('.eq-topbar');

  if (bilah && typeof ResizeObserver !== 'undefined') {
    /* `getBoundingClientRect`, bukan `contentRect`: yang dipakai
       sebagai jarak melekat adalah tinggi kotak tepi — bilah atas
       punya garis bawah 1px, dan kepala yang melekat setinggi kotak
       isi berhenti satu piksel terlalu tinggi. */
    ukur = new ResizeObserver(([e]) => {
      document.documentElement.style.setProperty(
        '--eq-topbar-h', `${Math.round(e.target.getBoundingClientRect().height)}px`,
      );
    });
    ukur.observe(bilah);
  }
});

onBeforeUnmount(() => {
  window.removeEventListener('keydown', pintasan);
  document.removeEventListener('click', tutupModulLuar);
  mqLebar?.removeEventListener?.('change', ubahLebar);
  ukur?.disconnect();
});

function pintasan(e: KeyboardEvent) {
  if (e.key?.toLowerCase() === 'k' && (e.metaKey || e.ctrlKey)) {
    e.preventDefault();
    kotakCari.value?.focus();
    return;
  }

  // Escape menutup apa pun yang sedang terbuka. Tanpa ini, panel yang
  // terbuka hanya dapat ditutup dengan menekan ke luar — dan yang
  // menekan Escape lebih dahulu menyimpulkan panelnya macet.
  if (e.key === 'Escape') {
    akunTerbuka.value = false;
    perusahaanTerbuka.value = false;
    if (modulTerbuka.value) {
      modulTerbuka.value = false;
      tombolModul.value?.focus();
    }
    tip.value = null;
  }
}

function lipat() {
  sempit.value = !sempit.value;
  document.body.classList.toggle('eq-sempit', sempit.value);

  try {
    localStorage.setItem('eq-sisi-sempit', sempit.value ? '1' : '0');
  } catch { /* mode privat */ }
}

/**
 * Sakelar tema.
 *
 * Tampilan berubah lebih dulu, pilihannya dikirim ke server sesudahnya —
 * menunggu jawaban server membuat tombolnya terasa macet pada sambungan
 * lapangan yang lambat. Kalau pengirimannya gagal, yang hilang hanya
 * keawetan pilihan antar perangkat, bukan sakelarnya sendiri.
 */
function gantiTema() {
  const akar = document.documentElement;
  const kini = akar.getAttribute('data-tema')
    ?? (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'gelap' : 'terang');
  const baru = kini === 'gelap' ? 'terang' : 'gelap';

  akar.setAttribute('data-tema', baru);
  try { localStorage.setItem('eqTema', baru); } catch { /* mode privat */ }

  router.post('/personalia/tema', { tema: baru }, {
    preserveScroll: true,
    preserveState: true,
    only: [],
  });
}

async function keluar() {
  /* Salinan layar mode lapangan di perangkat ini ikut dibuang —
     lihat lapangan/pekerja.ts. */
  await bersihkanSimpanan();
  router.post('/logout');
}
</script>

<template>
  <div class="min-h-screen flex">

    <!-- Penanda "sedang memuat". Di tata letak, bukan di tiap halaman:
         yang paling perlu ditandai justru muat ulang sebagian, dan itu
         terjadi di dua belas modul lewat pemilih dan saringan yang
         masing-masing tidak tahu satu sama lain. -->
    <MuatBerjalan />

    <!-- ═══════════ BILAH SAMPING ═══════════ -->
    <div v-show="lacisTerbuka" class="fixed inset-0 bg-black/40 backdrop-blur-sm z-30 lg:hidden"
         @click="lacisTerbuka = false"></div>

    <!-- SETINGGI LAYAR DAN MELEKAT, bukan setinggi halaman.

         Dengan `lg:static` di dalam pembungkus `min-h-screen`, bilah ini
         ikut memanjang mengikuti isi halaman: pada halaman sepanjang
         1300px ia menjadi setinggi 1300px, dan kakinya — tombol bantuan,
         kartu semboyan, tombol lipat — berhenti di titik yang tidak
         pernah terlihat tanpa menggulir sampai dasar halaman. Daftar
         menunya pun tidak pernah bergulir sendiri, sebab ia tidak pernah
         kehabisan ruang.

         Dipaku setinggi layar, kakinya selalu terlihat dan menunya
         bergulir di dalam dirinya sendiri. `sticky`, bukan `fixed`:
         fixed melepasnya dari aliran dan kolom isi di sebelahnya
         kehilangan lebarnya. -->
    <aside id="eqSidebar" ref="sisi"
           class="brand-gradient fixed lg:sticky lg:top-0 lg:h-screen inset-y-0 left-0 z-40
                  w-[248px] shrink-0 flex flex-col
                  text-white/70 transition-transform duration-300"
           :class="lacisTerbuka ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
           @mouseover="tunjukTip" @mouseout="sembunyiTip" @focusin="tunjukTip" @focusout="sembunyiTip"
           @scroll.capture="tip = null">

      <!-- Lambang dan wordmark berupa vektor resmi (varian latar gelap):
           tajam di layar berkerapatan tinggi dan hanya beberapa kilobita.
           Nama tautannya ditulis di aria-label karena saat bilahnya
           dilipat yang tersisa hanya lambangnya. -->
      <a href="/dashboard" class="eq-merek" aria-label="EQOHSEE — ke Dashboard" data-tip="Dashboard">
        <img src="/brand/eqohsee-icon-dark.svg" alt="" width="40" height="40">
        <span>
          <img class="eq-merek-nama" src="/brand/eqohsee-wordmark-dark.svg" alt="" width="122" height="17">
          <small>Safe Today · Sustainable Tomorrow</small>
        </span>
      </a>

      <!-- ── Pemindah modul ──

           Dulu di sini duduk kisi 22 ikon telanjang. Ikon tanpa label
           memaksa orang menghafal posisinya, dan yang belum hafal
           menekan satu per satu sampai ketemu — dua puluh dua kotak
           yang seluruhnya terlihat sama.

           Sekarang yang terlihat hanya modul yang sedang dibuka.
           Daftar lengkapnya muncul saat diminta, dengan LABELNYA, jadi
           tidak ada yang perlu dihafal. -->
      <div class="px-3 pt-3.5">
        <button ref="tombolModul" type="button" class="eq-modul-pilih" :aria-expanded="modulTerbuka"
                :aria-label="`Pindah modul — sekarang ${menu.label}`" :data-tip="`Pindah modul · ${menu.label}`"
                @click="alihModul">
          <!-- IKONNYA IKUT, DAN ITU YANG TERSISA SAAT BILAHNYA DILIPAT.
               Tanpa ikon, kotak ini menjadi kotak kosong berisi satu
               panah — tidak menyebutkan modul apa yang sedang dibuka,
               padahal itulah satu-satunya tugasnya. -->
          <svg v-if="ikonModul" class="eq-modul-ikon" viewBox="0 0 24 24" fill="none"
               stroke="currentColor" stroke-width="2" stroke-linecap="round"
               stroke-linejoin="round" aria-hidden="true">
            <path :d="ikonModul"/>
          </svg>

          <span class="eq-modul-nama">{{ menu.label }}</span>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
               stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"
               :style="modulTerbuka ? 'transform:rotate(180deg)' : ''">
            <path d="m6 9 6 6 6-6"/>
          </svg>
        </button>

        <!-- Satu daftar, dua tempat: sebaris di bilah yang lebar, panel
             melayang di kanan bilah yang dilipat (Teleport ke <body>,
             karena bilah samping memangkas luapannya). -->
        <Teleport to="body" :disabled="!lipatAktif">
          <div v-if="modulTerbuka" ref="panelModul" class="eq-modul-daftar"
               :class="{ 'eq-modul-melayang': lipatAktif }"
               :style="lipatAktif && posModul
                 ? { top: `${posModul.top}px`, left: `${posModul.left}px`, maxHeight: `${posModul.maxH}px` }
                 : undefined">
            <p v-if="lipatAktif" class="eq-modul-melayang-judul">Pindah modul</p>
            <component :is="tautan(m.inertia)"
               v-for="m in menu.modul" :key="m.kunci" :href="m.url"
               class="eq-modul-butir" :class="m.aktif ? 'eq-modul-aktif' : ''"
               :aria-current="m.aktif ? 'page' : undefined">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                   stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path :d="m.ikon"/>
              </svg>
              <span>{{ m.label }}</span>
              <span v-if="m.lencana" class="eq-modul-titik"></span>
              <svg v-if="m.terkunci" class="eq-modul-gembok" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                   stroke-width="2" stroke-linecap="round" stroke-linejoin="round" role="img"
                   aria-label="Tidak termasuk paket — buka untuk melihat paket yang membukanya">
                <rect x="5" y="11" width="14" height="9.5" rx="2"/><path d="M8.5 11V8a3.5 3.5 0 0 1 7 0v3"/>
              </svg>
            </component>
          </div>
        </Teleport>
      </div>

      <!-- BOLEH MENYUSUT, TIDAK BOLEH MEMBESAR.

           Dengan `flex-1`, nav menyerap seluruh sisa ruang kolom —
           sehingga pada modul bermenu pendek seperti Administrasi,
           antara butir terakhir dan kaki bilah terbentang rongga gelap
           setinggi sepertiga layar. Yang mengisi rongga itu tidak ada,
           dan sudut kiri bawah terbaca sepi.

           Sekarang sisanya jatuh ke kaki, tempat kartu semboyan
           memuainya. Menu yang panjang tetap menyusut dan bergulir
           seperti sebelumnya. -->
      <nav class="min-h-0 shrink basis-auto grow-0 overflow-y-auto px-3 py-3">
        <template v-for="(g, i) in menu.grup" :key="i">
          <p v-if="g.nama" class="px-3 mt-3 mb-1 text-[9.5px] font-semibold uppercase
                                  tracking-[0.12em] text-white/55">{{ g.nama }}</p>
          <div class="space-y-0.5">
            <component :is="tautan(b.inertia)"
               v-for="b in g.butir" :key="b.url" :href="b.url"
               :data-tip="b.modulLain ? `${b.label} · buka ${b.modulLain}` : b.label"
               :title="b.modulLain ? `Membuka modul ${b.modulLain}` : undefined"
               class="relative flex items-center gap-3 rounded-xl px-3 py-2.5 text-[12.5px]
                      font-semibold hover:bg-white/5 hover:text-white transition"
               :class="b.aktif ? 'nav-active' : ''" :aria-current="b.aktif ? 'page' : undefined">
              <span class="nav-accent absolute left-0 top-1/2 -translate-y-1/2 w-[3px] h-5
                           rounded-r-full bg-cam-lime-light opacity-0"></span>
              <svg class="eq-navico" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                   stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path :d="b.ikon"/>
              </svg>
              <span>{{ b.label }}</span>
              <!-- Butir yang pindah modul (Update 53): panah kecil "keluar"
                   dan nama modulnya untuk pembaca layar. Bilah samping di
                   tujuannya berganti isi; tanpa tanda, perpindahan itu
                   terbaca sebagai menu yang kacau. -->
              <svg v-if="b.modulLain" class="eq-nav-keluar" viewBox="0 0 24 24" fill="none"
                   stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                   role="img" :aria-label="`membuka modul ${b.modulLain}`">
                <path d="M7 17 17 7M9 7h8v8"/>
              </svg>
              <span v-if="b.lencana" class="eq-lencana ml-auto text-[10px] font-bold leading-none px-1.5 py-1
                                            rounded-full bg-cam-lime-light text-cam-ink">
                {{ b.lencana > 99 ? '99+' : b.lencana }}
              </span>
            </component>
          </div>
        </template>
      </nav>

      <!-- ── Kaki bilah samping ──

           Chip pengguna NAIK dari sini ke bilah atas, dan tempatnya
           diisi kartu semboyan bergambar. Yang naik hanyalah
           lingkarannya: sapaan di bilah atas sudah menyebut namanya,
           dan nama yang tercetak dua kali pada satu baris pandang
           adalah persis alasan chip itu dulu diturunkan ke sini.

           Kartu "Butuh Bantuan?" yang dulu di sini tetap berupa satu
           tombol. Kartu setinggi 96px yang isinya tidak pernah berubah
           memakan ruang yang dibutuhkan menu, dan menu yang terpotong
           membuat butir terbawahnya tidak pernah ditemukan. -->
      <div class="eq-sisi-kaki">
        <Link href="/bantuan" class="eq-bantuan-btn" aria-label="Butuh bantuan?" data-tip="Butuh bantuan?">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
               stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 11.5a8.4 8.4 0 0 1-9 8.4 9 9 0 0 1-3.2-.6L3.5 21l1.7-4.6A8.2 8.2 0 0 1 4 11.5a8.4 8.4 0 0 1 9-8.4 8.4 8.4 0 0 1 8 8.4Z"/>
          </svg>

          <!-- DIBUNGKUS SPAN, bukan dibiarkan sebagai teks telanjang.
               Aturan mode terlipat menyembunyikan `span` di dalam tombol
               ini; teks telanjang tidak dapat disembunyikan CSS mana pun,
               sehingga pada bilah selebar 72px kalimatnya tetap tercetak
               dan membungkus menjadi dua baris di dalam kotak yang tidak
               cukup untuk satu kata pun. -->
          <span>Butuh bantuan?</span>
        </Link>

        <!-- Kartu kaki: bidang bermotif kontur dengan baris hak cipta di
             dalamnya, satu kotak yang TURUN SAMPAI TEPI PALING BAWAH
             bilah — tanpa sudut membulat dan tanpa jarak di bawahnya.

             `aria-hidden` DUDUK PADA SEMBOYANNYA, bukan pada kartunya.
             Baris hak cipta memuat tombol lipat, dan tombol yang dapat
             difokus di dalam wadah ber-aria-hidden adalah cacat yang
             sungguhan: Tab tetap sampai ke sana, pembaca layar tidak
             pernah menyebutkan apa yang sedang difokus.

             Semboyannya pula yang disembunyikan saat bilahnya dilipat
             dan saat layarnya pendek — kartunya tetap ada, sebab tombol
             lipat itulah satu-satunya jalan keluar dari keadaan
             terlipat. -->
        <div class="eq-sisi-kartu">
          <!-- Bidang kontur topografi merek — motif yang sama dengan halaman
               depan dan halaman masuk. Sengaja tanpa semboyan: semboyan
               merek sudah ada di kepala bilah ini, dan semboyan ketiga
               hanya membuat merek berbicara dengan tiga suara. -->
          <div class="eq-semboyan" aria-hidden="true"></div>

          <div class="eq-sisi-bawah">
            <small>&copy; {{ new Date().getFullYear() }} EQOHSEE</small>
            <button type="button" class="eq-lipat" :aria-expanded="!sempit"
                    :aria-label="sempit ? 'Lebarkan bilah samping' : 'Lipat bilah samping'"
                    :data-tip="sempit ? 'Lebarkan bilah samping' : 'Lipat bilah samping'" @click="lipat">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"
                   stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M13 7l-5 5 5 5M18 7l-5 5 5 5"/>
              </svg>
            </button>
          </div>
        </div>
      </div>
    </aside>

    <!-- Keterangan butir bilah yang dilipat — lihat `tip` di skrip. -->
    <Teleport to="body">
      <div v-if="tip && lipatAktif" class="eq-tip" aria-hidden="true"
           :style="{ top: `${tip.y}px`, left: `${tip.x}px` }">{{ tip.teks }}</div>
    </Teleport>

    <!-- ═══════════ ISI ═══════════ -->
    <div class="flex-1 flex flex-col min-w-0">
      <header class="eq-topbar">
        <button class="eq-menu-btn" aria-label="Buka menu" @click="lacisTerbuka = !lacisTerbuka">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
               stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
        </button>

        <!-- ── Sapaan, bukan judul halaman ──

             Judul halaman TIDAK lagi dicetak di sini. Tiap halaman
             sudah mencetak judulnya sendiri di badan halaman, dan
             keduanya bersebelahan membuat kalimat yang sama muncul dua
             kali dengan jarak dua sentimeter — terlihat pada
             /miners/dasbor: "Miners — Ringkasan" tercetak di kepala
             halaman dan langsung diulang di bawahnya.

             NAMANYA PINDAH KE CHIP AKUN di ujung kanan, tempat ia
             berdampingan dengan jabatannya. Dibiarkan di kedua ujung,
             nama yang sama tercetak dua kali pada satu baris pandang —
             persis alasan ia dulu dikeluarkan dari chip. -->
        <div class="eq-sapa min-w-0">
          <small>{{ hariIni }}</small>
          <strong>{{ sapaan }}</strong>
        </div>

        <!-- Kotak cari menuju daftar pekerja: nama, NIK, jabatan.
             Hanya itu yang benar-benar dapat dicari hari ini, dan
             menjanjikan lebih dari itu berarti kotak yang diam. -->
        <form class="eq-cari" role="search" @submit.prevent="kirimCari">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
               stroke-linecap="round" aria-hidden="true">
            <circle cx="11" cy="11" r="7"/><path d="m20 20-3.6-3.6"/>
          </svg>
          <input ref="kotakCari" v-model="cari" type="search"
                 :aria-label="modulAudit ? 'Cari audit' : 'Cari pekerja'"
                 :placeholder="modulAudit ? 'Cari audit, perusahaan, ketua auditor…' : 'Cari pekerja menurut nama, NIK, atau jabatan…'">

          <!-- Lencana "Ctrl K" DIBUANG dari kotak ini. Pintasannya tetap
               bekerja — lihat pemasangan pendengar papan tik di atas —
               yang hilang hanya petunjuknya, yang pada kotak selebar ini
               lebih banyak mengambil ruang teks pencarian daripada
               menolong. -->
        </form>

        <div class="eq-topbar-aksi">
          <button type="button" class="eq-bulat eq-tema-btn" title="Tema terang / gelap"
                  aria-label="Ganti tema terang atau gelap" @click="gantiTema">
            <svg class="eq-ikon-terang" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="1.9" stroke-linecap="round" aria-hidden="true">
              <circle cx="12" cy="12" r="4.2"/>
              <path d="M12 2.5v2.2M12 19.3v2.2M4.2 4.2l1.6 1.6M18.2 18.2l1.6 1.6M2.5 12h2.2M19.3 12h2.2M4.2 19.8l1.6-1.6M18.2 5.8l1.6-1.6"/>
            </svg>
            <svg class="eq-ikon-gelap" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M20.5 14.3A8.6 8.6 0 0 1 9.7 3.5a8.6 8.6 0 1 0 10.8 10.8Z"/>
            </svg>
          </button>

          <!-- Temuan audit SMKP lewat target — lonceng Aurorasys, hanya di
               modul audit: pengguna modul lain tidak perlu dipanggil
               olehnya, dan titik pada pemilih modul sudah memberi tahu
               bahwa ada yang menunggu di sana. -->
          <div v-if="modulAudit" class="eq-lonceng">
            <Link href="/smkp/tindak-lanjut" class="eq-bulat"
                  :title="peringatan ? `${peringatan} temuan lewat target` : 'Tidak ada temuan lewat target'"
                  :aria-label="peringatan ? `${peringatan} temuan lewat target` : 'Tidak ada temuan lewat target'">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                   stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="13" r="7.5"/>
                <path d="M12 9.5V13l2.3 1.6M9.5 2.8h5M12 2.8v2.7"/>
              </svg>
              <span v-if="peringatan > 0" class="eq-lonceng-titik">
                {{ peringatan > 99 ? '99+' : peringatan }}
              </span>
            </Link>
          </div>

          <div class="eq-lonceng">
            <a href="/news" class="eq-bulat" aria-label="Pengumuman">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                   stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M12 3.2a5.3 5.3 0 0 0-5.3 5.3v3.7l-1.9 3.1h14.4l-1.9-3.1V8.5A5.3 5.3 0 0 0 12 3.2Z"/>
                <path d="M9.9 18.4a2.2 2.2 0 0 0 4.2 0"/>
              </svg>
              <span v-if="pengumuman > 0" class="eq-lonceng-titik">
                {{ pengumuman > 9 ? '9+' : pengumuman }}
              </span>
            </a>
          </div>

          <div v-if="totalTugas > 0" class="eq-lonceng eq-tugas">
            <button type="button" class="eq-bulat" :aria-expanded="tugasTerbuka"
                    :aria-label="`${totalTugas} dokumen menunggu persetujuan Anda`"
                    title="Dokumen yang menunggu persetujuan Anda" @click="tugasTerbuka = !tugasTerbuka">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                   stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2m-6 9 2 2 4-4"/>
              </svg>
              <span class="eq-lonceng-titik eq-tugas-titik">{{ totalTugas > 99 ? '99+' : totalTugas }}</span>
            </button>

            <div v-if="tugasTerbuka" class="eq-perusahaan-tirai" @click="tugasTerbuka = false" />
            <div v-if="tugasTerbuka" class="eq-tugas-daftar" role="menu">
              <p class="eq-tugas-judul">Menunggu persetujuan Anda</p>
              <component :is="tautan(true)" v-for="t in tugasMiners" :key="t.kunci" :href="t.url"
                         class="eq-tugas-butir" role="menuitem" @click="tugasTerbuka = false">
                <span>{{ t.label }}</span>
                <b>{{ t.jumlah }}</b>
              </component>
            </div>
          </div>

          <!-- Perusahaan yang sedang dilihat.

               PEMILIH HANYA BAGI YANG BENAR-BENAR PUNYA PILIHAN.
               Administrator menjangkau seluruh perusahaan dan dapat
               menyempitkannya ke salah satu; pengguna biasa terikat
               satu perusahaan dan mendapat label, bukan tombol —
               tombol yang dapat ditekan tetapi tidak mengubah apa pun
               lebih membingungkan daripada tulisan.

               Yang kosong berbunyi "Semua perusahaan", bukan dibiarkan
               kosong: kotak kosong terbaca sebagai data yang hilang. -->
          <div v-if="pengguna && pilihanPerusahaan.length > 1" class="eq-perusahaan-pilih"
               :class="{ 'eq-perusahaan-buka': perusahaanTerbuka }">
            <button type="button" class="eq-perusahaan eq-perusahaan-tombol"
                    :aria-expanded="perusahaanTerbuka" aria-haspopup="listbox"
                    @click="perusahaanTerbuka = !perusahaanTerbuka">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                   stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M4 20V7.5L12 4l8 3.5V20M9 20v-4.5h6V20M8 10.5h.01M12 10.5h.01M16 10.5h.01"/>
              </svg>
              <span>{{ namaPerusahaan }}</span>
              <svg class="eq-perusahaan-panah" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                   stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m6 9.5 6 6 6-6"/>
              </svg>
            </button>

            <div v-if="perusahaanTerbuka" class="eq-perusahaan-tirai" @click="perusahaanTerbuka = false" />

            <ul v-if="perusahaanTerbuka" class="eq-perusahaan-daftar" role="listbox">
              <li>
                <button type="button" class="eq-perusahaan-butir"
                        :class="{ 'eq-perusahaan-kini': !pengguna.perusahaanDilihat }"
                        role="option" :aria-selected="!pengguna.perusahaanDilihat"
                        @click="gantiPerusahaan(null)">
                  Semua perusahaan
                </button>
              </li>

              <li v-for="p in pilihanPerusahaan.filter((x) => x.id !== null)" :key="p.id ?? 'semua'">
                <button type="button" class="eq-perusahaan-butir"
                        :class="{ 'eq-perusahaan-kini': pengguna.perusahaanDilihat === p.id }"
                        role="option" :aria-selected="pengguna.perusahaanDilihat === p.id"
                        @click="gantiPerusahaan(p.id)">
                  {{ p.nama }}
                </button>
              </li>
            </ul>
          </div>

          <span v-else-if="pengguna" class="eq-perusahaan" :title="namaPerusahaan">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M4 20V7.5L12 4l8 3.5V20M9 20v-4.5h6V20M8 10.5h.01M12 10.5h.01M16 10.5h.01"/>
            </svg>
            <span>{{ namaPerusahaan }}</span>
          </span>

          <!-- ── Akun ──

               NAMA DAN JABATAN dicetak di samping lingkarannya. Sapaan
               di ujung kiri tidak lagi menyebut nama — ia menyebut
               tanggal — sehingga namanya hanya muncul sekali pada satu
               baris pandang.

               Teksnya disembunyikan pada layar sempit (lihat
               `.eq-akun-nama` di resources/css/eq-visual.css): jabatan yang
               membungkus menjadi dua baris menaikkan tinggi seluruh
               bilah atas, dan yang tersisa cuma lingkarannya — persis
               bentuk lama. -->
          <a v-if="chipHak" :href="chipHak.url" class="eq-chip-hak" :class="chipHak.nada">{{ chipHak.teks }}</a>

          <div v-if="pengguna" class="eq-akun" :class="{ 'eq-akun-buka': akunTerbuka }">
            <button type="button" class="eq-akun-tombol" :aria-expanded="akunTerbuka"
                    aria-haspopup="menu"
                    :aria-label="`Akun ${pengguna.nama}, ${pengguna.peran}`"
                    @click="akunTerbuka = !akunTerbuka">
              <span class="eq-akun-rupa">
                <img v-if="pengguna.avatar" class="eq-akun-avatar eq-akun-foto"
                     :src="pengguna.avatar" alt="" width="38" height="38">
                <span v-else class="eq-akun-avatar">{{ inisial }}</span>
                <span v-if="hak?.lencana" class="eq-akun-lencana">
                  <LencanaAnggota :lencana="hak.lencana" :status="hak.status" :sisa-hari="hak.sisaHari" :ukuran="17" />
                </span>
                <span v-else class="eq-akun-titik" aria-hidden="true" />
              </span>

              <!-- `aria-hidden` sebab nama dan jabatan yang sama sudah
                   dibacakan lewat aria-label tombolnya; dibiarkan
                   terbaca, pembaca layar menyebut namanya dua kali. -->
              <span class="eq-akun-nama" aria-hidden="true">
                <strong>{{ pengguna.nama }}</strong>
                <small>{{ pengguna.peran }}</small>
              </span>

              <svg class="eq-akun-panah" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                   stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"
                   aria-hidden="true"><path d="m7 10 5 5 5-5"/></svg>
            </button>

            <div v-if="akunTerbuka" class="eq-perusahaan-tirai" @click="akunTerbuka = false" />

            <div v-if="akunTerbuka" class="eq-akun-panel" role="menu">
              <div class="eq-akun-kepala">
                <!-- Fotonya ikut di sini, bukan hanya pada tombol di luar.
                     Sebelumnya kepala menu ini SELALU menggambar inisial,
                     sehingga orang yang sudah memasang foto melihatnya di
                     tombol lalu kehilangannya begitu menu dibuka — tepat
                     di tempat yang paling menegaskan "ini akun siapa". -->
                <img v-if="pengguna.avatar" class="eq-akun-avatar eq-akun-avatar-besar eq-akun-foto"
                     :src="pengguna.avatar" alt="" width="46" height="46">
                <span v-else class="eq-akun-avatar eq-akun-avatar-besar">{{ inisial }}</span>
                <span class="min-w-0">
                  <strong>{{ pengguna.nama }}</strong>
                  <small>{{ pengguna.peran }}</small>
                </span>
              </div>

              <a v-if="hak && !pengguna.admin" href="/langganan" class="eq-akun-butir" role="menuitem">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="m12 3 2.6 5.3 5.8.8-4.2 4.1 1 5.8L12 16.3 6.8 19l1-5.8L3.6 9.1l5.8-.8Z"/>
                </svg>
                Langganan · {{ hak.namaPaket.split(' — ')[0] }}
              </a>

              <!-- Update 31: anggota tim, peran audit, dan IUJP terhubung —
                   sebelumnya hanya dapat dicapai dari halaman Langganan,
                   yang hanya terbuka bagi pemilik. -->
              <a v-if="hak && hak.workspace && !pengguna.admin" href="/workspace/tim" class="eq-akun-butir" role="menuitem">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M16 20v-1.5a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4V20"/>
                  <path d="M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Z"/>
                  <path d="M22 20v-1.5a4 4 0 0 0-3-3.9"/>
                  <path d="M16 4.1a3.5 3.5 0 0 1 0 6.8"/>
                </svg>
                {{ hak.pemilik ? 'Anggota tim & peran' : 'Anggota tim' }}
              </a>

              <a href="/personalia" class="eq-akun-butir" role="menuitem">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M19 20v-1.6a5 5 0 0 0-5-5h-4a5 5 0 0 0-5 5V20"/>
                  <path d="M12 11.5a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z"/>
                </svg>
                Data diri
              </a>

              <!-- Update 53: kata sandi, verifikasi dua langkah, dan perangkat
                   — dulu hanya tercapai dari dalam halaman profil. -->
              <a href="/profile" class="eq-akun-butir" role="menuitem">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M7.5 10.5V8a4.5 4.5 0 0 1 9 0v2.5M6 10.5h12a1 1 0 0 1 1 1V20a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1v-8.5a1 1 0 0 1 1-1Zm6 4.2v2.6"/>
                </svg>
                Keamanan akun
              </a>

              <!-- Administrator: pintu langsung ke Administrasi, tanpa harus
                   membuka pemindah modul lebih dulu. -->
              <a v-if="pengguna.admin" href="/admin/system" class="eq-akun-butir" role="menuitem">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M12 9.2a2.8 2.8 0 1 0 0 5.6 2.8 2.8 0 0 0 0-5.6Zm7.6 4.1.1-1.3-.1-1.3 1.7-1.3-1.4-2.4-2 .8-2.2-1.3-.3-2.1h-2.8l-.3 2.1-2.2 1.3-2-.8-1.4 2.4 1.7 1.3-.1 1.3.1 1.3-1.7 1.3 1.4 2.4 2-.8 2.2 1.3.3 2.1h2.8l.3-2.1 2.2-1.3 2 .8 1.4-2.4Z"/>
                </svg>
                Administrasi
              </a>

              <!-- Tautan biasa, bukan <Link>: mode lapangan adalah cangkang
                   lain dengan pekerja latarnya sendiri, dan halaman itu
                   harus dimuat penuh supaya dapat dipasang. -->
              <a href="/lapangan" class="eq-akun-butir" role="menuitem">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <rect x="6.5" y="2.5" width="11" height="19" rx="2.5"/>
                  <path d="M11 18.5h2"/>
                </svg>
                Mode lapangan
              </a>

              <!-- Update 54: halaman unduh APK Android. Tautan biasa, sebab
                   halaman itu dapat memasang tag sponsornya sendiri. -->
              <a href="/aplikasi" class="eq-akun-butir" role="menuitem">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M12 4v11m-4.5-4.5L12 15l4.5-4.5M5 19.5h14"/>
                </svg>
                Unduh aplikasi Android
              </a>

              <button type="button" class="eq-akun-butir" role="menuitem" @click="bukaTur">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <circle cx="12" cy="12" r="9"/>
                  <path d="M9.6 9.4a2.5 2.5 0 1 1 3.3 2.4c-.6.2-.9.7-.9 1.3v.4"/>
                  <path d="M12 17h.01"/>
                </svg>
                Pengenalan fitur
              </button>

              <button type="button" class="eq-akun-butir eq-akun-keluar" role="menuitem"
                      @click="akunTerbuka = false; keluar()">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M15 17l5-5-5-5M20 12H9M12 19H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h6"/>
                </svg>
                Keluar
              </button>
            </div>
          </div>
        </div>
      </header>

      <!-- Kelas tema datang dari modulnya, bukan dari halamannya.
           Modul yang menyatakan `tema` di Menu::all() berganti palet
           seluruhnya — termasuk halaman yang belum ditulis. Dipasang di
           <main>, bukan di pembungkus terluar, supaya bilah samping dan
           kepala halaman tetap satu rupa di seluruh aplikasi: yang
           berganti isinya, bukan kerangkanya. -->
      <!-- Kolom isi 1760 px: memenuhi monitor 1920 px, dan di monitor 2560 px
           menyisakan tepi seperempat dari sebelumnya (1400 px meninggalkan
           ±430 px kosong di tiap sisi — isi tampak mengapung di tengah
           layar yang tidak dipakai). -->
      <main class="flex-1 p-4 lg:p-6" :class="menu.tema ? `tema-${menu.tema}` : null">
        <div v-if="kilat.sukses" class="max-w-[1760px] mx-auto mb-5">
          <div class="rounded-xl px-4 py-3 text-[12.5px] font-semibold flex items-center gap-2.5"
               style="background:var(--eq-aksen-tipis,rgba(14,116,126,.12));color:var(--eq-aksen,#13806B)">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                 stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4 shrink-0" aria-hidden="true">
              <path d="m5 12.5 4.5 4.5L19 7.5"/>
            </svg>
            {{ kilat.sukses }}
          </div>
        </div>

        <!-- Peringatan sesudah pekerjaan tercatat — mis. pemberitahuan
             yang tidak terkirim karena penerimanya tidak ada. Dipisah
             dari pesan sukses, cara Safe Track (st_sukses dan st_gagal):
             digabung, bagian keduanya terbaca sebagai catatan kaki. -->
        <!-- Halaman audit SMKP menggambar galat ini sendiri sebagai toast
             (Components/Smkp/Kilat.vue, cara Aurorasys); dua pesan yang
             sama pada satu layar terbaca sebagai dua galat. -->
        <div v-if="kilat.galat && !modulAudit" class="max-w-[1760px] mx-auto mb-5">
          <div class="rounded-xl px-4 py-3 text-[12.5px] font-semibold flex items-start gap-2.5"
               style="background:#fdecec;color:#9b1c1c" role="alert">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                 stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4 shrink-0 mt-px" aria-hidden="true">
              <path d="M12 9v4m0 4h.01M10.3 3.9 2.4 17.6A2 2 0 0 0 4.1 20.6h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/>
            </svg>
            {{ kilat.galat }}
          </div>
        </div>

        <div class="max-w-[1760px] mx-auto space-y-4">
          <div v-if="tampilGabungan" class="eq-gabungan" role="note">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M4 20V7.5L12 4l8 3.5V20M9 20v-4.5h6V20M8 10.5h.01M12 10.5h.01M16 10.5h.01"/>
            </svg>
            <p>
              <b>Gabungan {{ pilihanPerusahaan.length }} perusahaan.</b>
              Baris yang tampak kembar berasal dari perusahaan yang berbeda.
            </p>
            <button type="button" class="eq-gabungan-pilih" @click="pilihDariGabungan">Pilih perusahaan</button>
            <button type="button" class="eq-gabungan-tutup" aria-label="Tutup keterangan" @click="tutupGabungan">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                   stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
            </button>
          </div>

          <!-- Akun belum ditempatkan: di modul audit tidak ada satu pun
               audit yang terjangkau (User::jangkauan), dan daftar kosong
               tanpa sebab terbaca sebagai galat. Keterangan Aurorasys. -->
          <div v-if="modulAudit && pengguna && pengguna.ditempatkan === false" class="eq-gabungan" role="note">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7.6h.01"/>
            </svg>
            <p>
              Akun Anda belum ditempatkan pada perusahaan, sehingga belum ada data audit yang dapat dibuka.
              Hubungi administrator EQOHSEE untuk penempatan dan pemberian peran.
            </p>
          </div>

          <KopHalaman v-if="!kopSendiri" :judul="judul" :subjudul="subjudul ?? null"
                      :label="menu?.label ?? null" :tagline="menu?.semboyan ?? null"
                      :remah="remahKop"
                      :gambar="sampul?.gambar ?? null" :webp="sampul?.webp ?? null" :srcset="sampul?.srcset ?? null"
                      :keterangan="sampul?.keterangan ?? null"
                      :kondisi="sampul?.kondisi ?? null"
                      :angka="kopIsi.angka ?? null" :sisi="kopIsi.sisi ?? []"
                      :kanan="kopIsi.kanan ?? null" :kanan-kecil="kopIsi.kananKecil ?? null"
                      :aksi="kopIsi.aksi ?? null"
                      :ringkas="!kopIsi.angka" />

          <nav v-if="pindahCepat.length" class="eq-pindah" aria-label="Isi modul">
            <component :is="tautan(b.inertia)" v-for="b in pindahCepat" :key="b.url"
                       :href="b.url" class="eq-pindah-pil"
                       :class="{ 'eq-pindah-kini': b.aktif }"
                       :aria-current="b.aktif ? 'page' : undefined">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                   stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path :d="b.ikon" />
              </svg>
              <span>{{ b.label }}</span>
              <span v-if="b.lencana" class="eq-pindah-lencana">{{ b.lencana }}</span>
            </component>
          </nav>

          <slot />

          <!-- Banner Google AdSense untuk akun paket gratis (Update 29): di
               bawah isi halaman, tidak pernah di tengah formulir. Server yang
               memutuskan (prop `iklanJaringan`); komponennya diam bila tidak. -->
          <IklanAdsense />

          <!-- Kutipan penutup. Di bawah slot, bukan di dalamnya: ia
               menutup halaman, dan yang menutup halaman tidak boleh
               ikut berpindah tempat mengikuti isi tiap halaman. -->
          <KutipanKaki v-if="menu?.kutipan" :teks="menu.kutipan"
                       :kanan="menu?.semboyan ?? null" />
        </div>
      </main>
    </div>

    <!-- Pengenalan situs. Di sini, bukan di tiap halaman: yang menentukan
         munculnya adalah akunnya, bukan halaman mana yang kebetulan
         sedang dibuka — dan satu halaman yang lupa memasangnya berarti
         pengguna baru yang mendarat di sana tidak pernah disambut. -->
    <!-- Sampul halaman ikut diteruskan: rel pengenalan memakainya untuk
         mengisi rongga di bawah daftar langkahnya. Tidak ada muatan
         tambahan — prop `sampul` memang sudah dikirim halaman ini, dan
         pada halaman yang tidak membawanya rel-nya sekadar tanpa foto. -->
    <TurSelamatDatang :terbuka="turTerbuka" :bawaan="turBawaan"
                      :sampul="sampulHalaman"
                      @tutup="turTerbuka = false" />

    <!-- Iklan pembuka modul untuk Bronze (Cloud). Dipasang sekali di sini;
         server yang memutuskan kapan ia tampil (prop `iklanPembuka`). -->
    <IklanPembuka />
  </div>
</template>
