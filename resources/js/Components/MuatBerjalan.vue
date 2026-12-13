<script setup lang="ts">
/**
 * Penanda "sedang memuat" untuk seluruh perpindahan dan muat ulang.
 *
 * ── Kenapa tidak cukup bilah bawaan Inertia ──
 *
 * Inertia sudah menggambar bilah tipis di puncak halaman, dan pada
 * perpindahan halaman penuh itu memang terlihat. Yang tidak terlihat
 * adalah MUAT ULANG SEBAGIAN — dan justru itu yang paling banyak
 * dipakai situs ini: pemilih perusahaan di bilah atas, saringan tanggal
 * di dua belas modul, kotak cari, pemilih tahun. Semuanya memanggil
 * router dengan `preserveState`, sehingga halamannya tidak berkedip
 * sama sekali: angka lama tetap terpampang, lalu berganti begitu saja
 * beberapa detik kemudian.
 *
 * Yang dilihat pemakainya adalah situs yang tidak bereaksi. Maka ia
 * menekannya lagi. Di site tambang dengan sambungan yang lambat, itu
 * berarti empat permintaan untuk satu pertanyaan — dan yang terakhir
 * menang, belum tentu yang dikehendakinya.
 *
 * ── Tiga hal yang membuatnya tidak mengganggu ──
 *
 * 1. TERTUNDA. Tidak digambar sebelum 280 md. Permintaan yang selesai
 *    lebih cepat dari itu tidak pernah memunculkan apa pun; bilah yang
 *    berkedip pada tiap klik lebih berisik daripada tidak ada bilah.
 *
 * 2. BERTAHAN SEBENTAR. Begitu tergambar, ia bertahan sekurangnya
 *    320 md. Tanpa itu, permintaan yang selesai pada 300 md membuat
 *    bilahnya muncul dan hilang dalam 20 md — kilatan yang terbaca
 *    sebagai kerusakan, bukan sebagai kabar.
 *
 * 3. TIDAK PERNAH TERSANGKUT. `finish` menyala untuk SEMUA akhir,
 *    termasuk yang dibatalkan dan yang disela permintaan berikutnya.
 *    Yang hanya mendengarkan `success` meninggalkan bilah berjalan
 *    selamanya pada permintaan yang gagal — penanda memuat yang
 *    berbohong lebih buruk daripada tidak ada.
 *
 * ── Unggahan berkas dapat persentase sungguhan ──
 *
 * Untuk perpindahan biasa tidak ada persentase yang jujur: yang
 * ditunggu adalah server berpikir, dan tidak ada yang tahu berapa
 * lama. Bilahnya karena itu bergerak tanpa akhir yang dijanjikan.
 *
 * Unggahan berkas lain: Inertia memberi `progress.percentage`
 * sungguhan dari XHR-nya. Foto laporan bahaya dari site berukuran
 * beberapa megabita di sambungan yang lambat — di situlah angka
 * sungguhan paling berharga, dan di situ pula ia tersedia.
 */
/*
 * ── Kerangka halaman saat PINDAH halaman (Update 57) ──
 *
 * Perpindahan ke halaman lain yang lewat 450 md menggambar kerangka
 * isi — kartu dan baris abu-abu yang berkilau — di atas kolom isi,
 * menggantikan keping "Memuat…". Halaman lama yang tetap terpampang
 * sesudah tautan ditekan terbaca sebagai klik yang tidak kena; bentuk
 * halaman yang sedang datang terbaca sebagai halaman yang sedang
 * datang.
 *
 * Hanya untuk kunjungan GET yang mengganti halaman. Muat ulang sebagian
 * (`only`, `except`, `preserveState`) — pemilih perusahaan, saringan,
 * kotak cari — tetap memakai keping: menutup angka yang sedang dibaca
 * orangnya dengan kerangka kosong justru menghapus yang hendak ia
 * bandingkan. Kiriman formulir juga tetap memakai keping.
 *
 * Letaknya dihitung dari <main> dan bilah atas pada saat tergambar,
 * bukan dari lebar bilah samping yang ditebak: bilah samping punya tiga
 * lebar (terlipat, terbuka, tersembunyi di ponsel), dan kerangka yang
 * menutupi sebagian bilah samping lebih buruk daripada tidak ada.
 */
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';

/** Jeda sebelum kerangka halaman digambar. */
const JEDA_KERANGKA = 450;

const kerangka = ref(false);
const letak = ref<Record<string, string>>({});
let pewaktuKerangka: ReturnType<typeof setTimeout> | null = null;

function pindahHalaman(visit: any): boolean {
  if (!visit) return false;
  if (String(visit.method ?? 'get').toLowerCase() !== 'get') return false;
  if (visit.prefetch) return false;
  if (Array.isArray(visit.only) && visit.only.length) return false;
  if (Array.isArray(visit.except) && visit.except.length) return false;

  return !visit.preserveState;
}

function ukurLetak(): Record<string, string> | null {
  const main = document.querySelector('main');
  if (!main) return null;

  const r = main.getBoundingClientRect();
  const bilah = document.querySelector('.eq-topbar')?.getBoundingClientRect();
  const atas = Math.max(0, Math.round(bilah ? bilah.bottom : r.top));

  return {
    top: `${atas}px`,
    left: `${Math.round(Math.max(0, r.left))}px`,
    width: `${Math.round(r.width)}px`,
  };
}

function mulaiKerangka(e: any): void {
  pewaktuKerangka = batal(pewaktuKerangka);
  if (kerangka.value || !pindahHalaman(e?.detail?.visit)) return;

  pewaktuKerangka = setTimeout(() => {
    pewaktuKerangka = null;
    const l = ukurLetak();
    if (!l) return;
    letak.value = l;
    kerangka.value = true;
  }, JEDA_KERANGKA);
}

function usaiKerangka(): void {
  pewaktuKerangka = batal(pewaktuKerangka);
  kerangka.value = false;
}

/** Jeda sebelum digambar. Di bawah ini, tidak ada yang muncul. */
const JEDA = 280;

/** Bertahan sekurangnya ini begitu tergambar. */
const TAHAN = 320;

const tampil  = ref(false);
const persen  = ref<number | null>(null);
const selesai = ref(false);

let pewaktuTampil: ReturnType<typeof setTimeout> | null = null;
let pewaktuTahan: ReturnType<typeof setTimeout> | null = null;
let pewaktuBersih: ReturnType<typeof setTimeout> | null = null;
let tampilSejak = 0;

const lepas: Array<() => void> = [];

function batal(p: ReturnType<typeof setTimeout> | null) {
  if (p) clearTimeout(p);
  return null;
}

function mulai(): void {
  /* Permintaan baru saat yang lama masih berjalan: pewaktu penyembunyian
     dibatalkan, bilahnya diteruskan. Menyembunyikan lalu menggambar lagi
     membuat dua permintaan beruntun terlihat seperti satu yang gagal. */
  pewaktuTahan  = batal(pewaktuTahan);
  pewaktuBersih = batal(pewaktuBersih);
  selesai.value = false;
  persen.value  = null;

  if (tampil.value || pewaktuTampil) return;

  pewaktuTampil = setTimeout(() => {
    pewaktuTampil = null;
    tampil.value  = true;
    tampilSejak   = Date.now();
  }, JEDA);
}

function kemajuan(e: any): void {
  const p = e?.detail?.progress?.percentage;

  /* Hanya unggahan berkas yang punya angka jujur. Selain itu biarkan
     null supaya bilahnya tetap bergerak tanpa akhir yang dijanjikan. */
  if (typeof p === 'number' && p > 0 && p < 100) persen.value = Math.round(p);
}

function usai(): void {
  /* Belum sempat tergambar — batalkan saja, jangan digambar sekarang
     justru pada saat pekerjaannya sudah selesai. */
  if (pewaktuTampil) {
    pewaktuTampil = batal(pewaktuTampil);
    tampil.value  = false;
    return;
  }

  if (!tampil.value) return;

  const sisa = Math.max(0, TAHAN - (Date.now() - tampilSejak));

  /* Ditutup dengan penuh dulu, baru menghilang. Bilah yang lenyap di
     tengah jalan terbaca sebagai permintaan yang putus. */
  selesai.value = true;

  pewaktuTahan = setTimeout(() => {
    pewaktuTahan  = null;
    tampil.value  = false;
    persen.value  = null;

    pewaktuBersih = setTimeout(() => {
      pewaktuBersih = null;
      selesai.value = false;
    }, 200);
  }, sisa + 160);
}

onMounted(() => {
  lepas.push(router.on('start', mulai));
  lepas.push(router.on('start', mulaiKerangka));
  lepas.push(router.on('progress', kemajuan));

  /* `finish`, bukan `success`: ia menyala juga untuk permintaan yang
     gagal, dibatalkan, atau disela — dan itulah justru saat bilahnya
     paling mungkin tertinggal berjalan selamanya. */
  lepas.push(router.on('finish', usai));
  lepas.push(router.on('finish', usaiKerangka));
});

onBeforeUnmount(() => {
  lepas.forEach((f) => f());
  pewaktuTampil = batal(pewaktuTampil);
  pewaktuTahan  = batal(pewaktuTahan);
  pewaktuBersih = batal(pewaktuBersih);
  pewaktuKerangka = batal(pewaktuKerangka);
});
</script>

<template>
  <!-- Bilah puncak. aria-hidden: yang perlu dibacakan pembaca layar
       adalah pesannya di bawah, bukan grafiknya. -->
  <div v-if="tampil || selesai" class="eq-muat-bilah" aria-hidden="true">
    <div class="eq-muat-laju"
         :class="{ 'is-tentu': persen !== null, 'is-usai': selesai }"
         :style="persen !== null ? { width: persen + '%' } : undefined" />
  </div>

  <!-- Keping kabar. role=status supaya dibacakan tanpa merebut fokus. -->
  <Transition name="eq-muat-keping">
    <div v-if="tampil && !kerangka" class="eq-muat-keping" role="status" aria-live="polite">
      <span class="eq-muat-putar" aria-hidden="true" />
      <span class="eq-muat-teks">
        {{ persen !== null ? `Mengunggah ${persen}%` : 'Memuat…' }}
      </span>
    </div>
  </Transition>

  <!-- Kerangka halaman. Bentuknya umum — judul, dua kartu angka, satu
       panel, empat baris, satu panel — karena halaman yang sedang datang
       belum diketahui; yang penting adalah tanda bahwa halaman BARU
       sedang datang, bukan tiruan persis halamannya. -->
  <Transition name="eq-kerangka">
    <div v-if="kerangka" class="eq-kerangka" :style="letak" role="status" aria-live="polite">
      <span class="eq-kerangka-sr">Memuat halaman…</span>
      <div class="eq-kerangka-isi" aria-hidden="true">
        <i class="k-judul" /><i class="k-sub" />
        <div class="k-dua"><i class="k-kartu"><b /></i><i class="k-kartu"><b /></i></div>
        <i class="k-panel" />
        <i class="k-baris" /><i class="k-baris" /><i class="k-baris" /><i class="k-baris" />
        <i class="k-panel k-pendek" />
      </div>
    </div>
  </Transition>
</template>

<style scoped>
/* ── bilah puncak ── */
.eq-muat-bilah {
  position: fixed;
  inset: 0 0 auto;
  z-index: 90;
  height: 3px;
  background: color-mix(in srgb, var(--eq-aksen) 14%, transparent);
  pointer-events: none;
}

.eq-muat-laju {
  height: 100%;
  width: 45%;
  border-radius: 0 99px 99px 0;
  background: linear-gradient(90deg, var(--eq-aksen), var(--eq-aksen-terang) 55%, #A9CF5E);
  box-shadow: 0 0 10px color-mix(in srgb, var(--eq-aksen-terang) 75%, transparent);
  animation: eq-muat-geser 1.15s cubic-bezier(.4, 0, .2, 1) infinite;
}

/* Ada persentase sungguhan: berhenti bergoyang dan tumbuh apa adanya. */
.eq-muat-laju.is-tentu {
  animation: none;
  transition: width .18s ease-out;
}

/* Ditutup penuh sebelum menghilang. */
.eq-muat-laju.is-usai {
  animation: none;
  width: 100% !important;
  transition: width .22s ease-out, opacity .2s ease-in .18s;
  opacity: 0;
}

@keyframes eq-muat-geser {
  0%   { transform: translateX(-100%); }
  100% { transform: translateX(240%); }
}

/* ── keping kabar ── */
/* DI POJOK KANAN BAWAH, bukan di tengah atas.
 *
 * Di tengah atas ia duduk persis di atas kotak cari bilah atas —
 * menutupi kendali yang sedang dipakai orangnya, pada saat yang justru
 * paling mungkin ia hendak mengetik lagi. Penanda yang menghalangi
 * pekerjaan yang sedang ditunggunya adalah penanda yang salah tempat.
 *
 * Pojok kanan bawah tidak pernah ditempati kendali apa pun di situs
 * ini, terlihat tanpa perlu dicari, dan `pointer-events: none`
 * memastikan ia tidak menghalangi klik pada apa pun di bawahnya. */
.eq-muat-keping {
  position: fixed;
  z-index: 90;
  right: 1.1rem;
  bottom: 1.1rem;
  display: flex;
  align-items: center;
  gap: .5rem;
  padding: .42rem .8rem .42rem .62rem;
  border-radius: 99px;
  border: 1px solid color-mix(in srgb, var(--eq-aksen) 28%, transparent);
  background: rgb(255 255 255 / .94);
  backdrop-filter: blur(6px);
  box-shadow: 0 6px 20px rgb(28 25 23 / .16);
  pointer-events: none;
}

.eq-muat-putar {
  flex: none;
  width: .85rem;
  height: .85rem;
  border-radius: 99px;
  border: 2px solid color-mix(in srgb, var(--eq-aksen) 20%, transparent);
  border-top-color: var(--eq-aksen);
  border-right-color: #8BB243;
  animation: eq-muat-putar .62s linear infinite;
}

@keyframes eq-muat-putar {
  to { transform: rotate(360deg); }
}

.eq-muat-teks {
  font-size: 11.5px;
  font-weight: 600;
  letter-spacing: .01em;
  color: #57534E;
  font-variant-numeric: tabular-nums;
}

.eq-muat-keping-enter-active { transition: opacity .18s ease-out, transform .18s ease-out; }
.eq-muat-keping-leave-active { transition: opacity .14s ease-in,  transform .14s ease-in; }

.eq-muat-keping-enter-from,
.eq-muat-keping-leave-to {
  opacity: 0;
  transform: translateY(.5rem) scale(.96);
}

/* ── kerangka halaman ── */
.eq-kerangka {
  position: fixed;
  bottom: 0;
  z-index: 25;
  overflow: hidden;
  background: #F5F7F9;
  pointer-events: none;
}

.eq-kerangka-sr {
  position: absolute;
  width: 1px; height: 1px;
  overflow: hidden;
  clip: rect(0 0 0 0);
  white-space: nowrap;
}

.eq-kerangka-isi {
  max-width: 1760px;
  margin: 0 auto;
  padding: 1.5rem;
  display: flex;
  flex-direction: column;
  gap: .75rem;
}

@media (max-width: 1023px) {
  .eq-kerangka-isi { padding: 1rem; }
}

.eq-kerangka-isi i,
.eq-kerangka-isi b {
  display: block;
  border-radius: 10px;
  background-color: #DFE8E4; /* peramban tanpa color-mix (Safari < 16.2) */
  background-color: color-mix(in srgb, var(--eq-aksen, #13806B) 9%, #E7ECEA);
  background-image: linear-gradient(100deg, transparent 20%, rgb(255 255 255 / .55) 50%, transparent 80%);
  background-size: 220% 100%;
  background-repeat: no-repeat;
  animation: eq-kerangka-kilau 1.25s ease-in-out infinite;
}

.eq-kerangka-isi .k-judul { width: min(320px, 70%); height: 22px; }
.eq-kerangka-isi .k-sub   { width: min(200px, 45%); height: 13px; margin-bottom: .5rem; }
.eq-kerangka-isi .k-dua   { display: grid; grid-template-columns: 1fr 1fr; gap: .75rem; }
.eq-kerangka-isi .k-kartu { height: 96px; border-radius: 16px; padding: 14px; }
.eq-kerangka-isi .k-kartu b {
  width: 34px; height: 34px;
  background-color: #CBDDD5; /* peramban tanpa color-mix (Safari < 16.2) */
  background-color: color-mix(in srgb, var(--eq-aksen, #13806B) 18%, #E7ECEA);
}
.eq-kerangka-isi .k-panel  { height: 150px; border-radius: 16px; }
.eq-kerangka-isi .k-pendek { height: 110px; }
.eq-kerangka-isi .k-baris  { height: 36px; }

@media (min-width: 1024px) {
  .eq-kerangka-isi .k-dua { grid-template-columns: repeat(4, 1fr); }
}

@keyframes eq-kerangka-kilau {
  0%   { background-position: 140% 0; }
  100% { background-position: -40% 0; }
}

.eq-kerangka-enter-active { transition: opacity .16s ease-out; }
.eq-kerangka-leave-active { transition: opacity .12s ease-in; }
.eq-kerangka-enter-from,
.eq-kerangka-leave-to { opacity: 0; }

[data-tema='gelap'] .eq-kerangka { background: #0D1417; }

[data-tema='gelap'] .eq-kerangka-isi i,
[data-tema='gelap'] .eq-kerangka-isi b {
  background-color: #1C2B2C; /* peramban tanpa color-mix (Safari < 16.2) */
  background-color: color-mix(in srgb, var(--eq-aksen, #13806B) 14%, #1A2429);
  background-image: linear-gradient(100deg, transparent 20%, rgb(255 255 255 / .07) 50%, transparent 80%);
}

[data-tema='gelap'] .eq-kerangka-isi .k-kartu b {
  background-color: #1F3633; /* peramban tanpa color-mix (Safari < 16.2) */
  background-color: color-mix(in srgb, var(--eq-aksen, #13806B) 26%, #1A2429);
}

/* ── mode gelap ── */
[data-tema='gelap'] .eq-muat-bilah { background: rgb(169 207 94 / .16); }

[data-tema='gelap'] .eq-muat-keping {
  background: rgb(11 46 41 / .94);
  border-color: rgb(169 207 94 / .3);
  box-shadow: 0 6px 20px rgb(0 0 0 / .45);
}

[data-tema='gelap'] .eq-muat-teks { color: #D6D3D1; }

/* ── yang meminta gerakan seminimal mungkin ──

   Bilahnya TIDAK disembunyikan, hanya berhenti bergerak. Menghapusnya
   sama sekali berarti orang yang paling terganggu gerakan justru
   kehilangan satu-satunya kabar bahwa situsnya sedang bekerja. */
@media (prefers-reduced-motion: reduce) {
  .eq-muat-laju,
  .eq-muat-putar,
  .eq-kerangka-isi i,
  .eq-kerangka-isi b {
    animation: none;
  }

  .eq-muat-laju { width: 100%; opacity: .75; }

  .eq-muat-keping-enter-active,
  .eq-muat-keping-leave-active { transition: opacity .1s linear; }

  .eq-muat-keping-enter-from,
  .eq-muat-keping-leave-to { transform: none; }
}
</style>
