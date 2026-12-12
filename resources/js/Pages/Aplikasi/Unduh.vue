<script setup lang="ts">
/**
 * Unduh aplikasi Android EQOHSEE (PASANG Update 54).
 *
 * Halaman terbuka. Bila server mengirim `gerbang`, tombol unduh membuka
 * layar sponsor penuh (1–3 langkah, masing-masing dengan hitung mundur)
 * sebelum berkasnya terbuka. Hitung mundur di sini hanya tampilan: izin
 * unduhnya diberikan server sesudah waktunya benar-benar berlalu
 * (AplikasiController::izin), dan rute berkas menolak tanpa izin itu.
 *
 * Tautan sponsor DITAWARKAN, tidak diwajibkan: mewajibkan klik iklan
 * adalah klik berinsentif, dan jaringan iklan membatalkan pendapatan dari
 * klik semacam itu.
 */
import { computed, onBeforeUnmount, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import BlankLayout from '../../Layouts/BlankLayout.vue';
import { salinTeks } from '../../salin';

defineOptions({ layout: BlankLayout });

const p = defineProps<{
  rilis: {
    tersedia: boolean; versi: string | null; ukuran: string | null; sha256: string | null;
    catatan: string | null; android: string | null; diperbarui: string | null;
  };
  gerbang: { detik: number; langkah: number; sponsor: string | null } | null;
  tautan: { izin: string; berkas: string; masuk: string; beranda: string; privasi: string };
  masuk: boolean;
}>();

const LAYAR = [1, 2, 3, 4, 5, 6, 7, 8].map((n) => `/media/android/layar-${n}.webp`);

const FITUR = [
  { judul: 'Mode lapangan', ket: 'Beranda awal shift: peringatan lereng & kolam, tugas berurut tenggat, kinerja 30 hari.' },
  { judul: 'Tetap jalan tanpa sinyal', ket: 'Laporan bahaya dan P2H diantre di ponsel, terkirim sendiri saat sinyal kembali.' },
  { judul: 'Lapor bahaya 5×5', ket: 'Matriks risiko, foto, dan lokasi dalam satu layar; tenggat tindak lanjut otomatis.' },
  { judul: 'P2H & izin kerja', ket: 'Pemeriksaan pra-operasi unit, uji gas, dan penutupan izin dari muka tambang.' },
  { judul: 'Kunci sidik jari', ket: 'Opsional. Terkunci lagi setelah 2 menit di latar belakang.' },
  { judul: 'Semua modul EQOHSEE', ket: 'SMKP, LMS, HRIS, lingkungan, dan lainnya — aturan yang sama dengan versi web.' },
];

const IZIN_APL = [
  ['Internet & status jaringan', 'Mengirim data dan mengetahui kapan sinyal kembali.'],
  ['Lokasi (saat dipakai)', 'Titik temuan pada laporan bahaya. Tidak berjalan di latar.'],
  ['Biometrik', 'Hanya bila kunci sidik jari dinyalakan.'],
];

const LANGKAH_PASANG = [
  'Tekan Unduh APK dan tunggu berkasnya selesai.',
  'Buka berkas EQOHSEE.apk dari notifikasi atau folder Unduhan.',
  'Bila diminta, izinkan "Pasang aplikasi tak dikenal" untuk peramban Anda.',
  'Tekan Pasang, lalu masuk dengan akun EQOHSEE Anda.',
];

/* ── Gerbang sponsor ── */
type Tahap = 'tutup' | 'iklan' | 'periksa' | 'siap';
const tahap = ref<Tahap>('tutup');
const langkah = ref(1);
const sisa = ref(0);
const galat = ref<string | null>(null);
let pewaktu: number | undefined;

const jumlahLangkah = computed(() => p.gerbang?.langkah ?? 1);
const persen = computed(() => (p.gerbang ? Math.round(((p.gerbang.detik - sisa.value) / p.gerbang.detik) * 100) : 100));

function hentikan() {
  if (pewaktu !== undefined) window.clearInterval(pewaktu);
  pewaktu = undefined;
}

function mulaiLangkah() {
  hentikan();
  sisa.value = p.gerbang?.detik ?? 0;
  pewaktu = window.setInterval(() => {
    sisa.value = Math.max(0, sisa.value - 1);
    if (sisa.value === 0) hentikan();
  }, 1000);
}

function unduh() {
  galat.value = null;
  if (!p.gerbang) {
    window.location.href = p.tautan.berkas;
    return;
  }
  langkah.value = 1;
  tahap.value = 'iklan';
  document.documentElement.style.overflow = 'hidden';
  mulaiLangkah();
}

function tokenXsrf(): string {
  const m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
  return m ? decodeURIComponent(m[1]) : '';
}

async function lanjut() {
  if (sisa.value > 0) return;
  if (langkah.value < jumlahLangkah.value) {
    langkah.value += 1;
    mulaiLangkah();
    return;
  }

  tahap.value = 'periksa';
  try {
    const r = await fetch(p.tautan.izin, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': tokenXsrf() },
    });
    const j = await r.json().catch(() => null);
    if (r.ok && j?.ok) {
      tahap.value = 'siap';
      return;
    }
    galat.value = j?.pesan ?? 'Unduhan belum dapat dibuka. Coba lagi.';
    if (j?.sisa > 0) {
      sisa.value = Math.min(60, Number(j.sisa));
      pewaktu = window.setInterval(() => {
        sisa.value = Math.max(0, sisa.value - 1);
        if (sisa.value === 0) hentikan();
      }, 1000);
    }
    tahap.value = 'iklan';
  } catch {
    galat.value = 'Tidak ada sambungan. Periksa sinyal lalu coba lagi.';
    tahap.value = 'iklan';
  }
}

function tutup() {
  hentikan();
  tahap.value = 'tutup';
  document.documentElement.style.overflow = '';
}

onBeforeUnmount(() => {
  hentikan();
  document.documentElement.style.overflow = '';
});

const tersalin = ref(false);
async function salinSha() {
  if (p.rilis.sha256 && (await salinTeks(p.rilis.sha256))) {
    tersalin.value = true;
    window.setTimeout(() => (tersalin.value = false), 1800);
  }
}
</script>

<template>
  <Head title="Unduh aplikasi Android">
    <meta name="description" content="Unduh EQOHSEE untuk Android: mode lapangan, lapor bahaya tanpa sinyal, P2H, izin kerja, dan seluruh modul HSE dalam satu aplikasi.">
    <meta name="theme-color" content="#072420">
  </Head>

  <div class="un">
    <header class="un-atas">
      <a :href="tautan.beranda" class="un-merek" aria-label="EQOHSEE — halaman depan">
        <img src="/media/android/ikon-192.png" alt="" width="32" height="32">
        <span>EQOHSEE</span>
      </a>
      <a :href="masuk ? tautan.beranda : tautan.masuk" class="un-masuk">{{ masuk ? 'Buka aplikasi web' : 'Masuk' }}</a>
    </header>

    <section class="un-hero">
      <div class="un-hero-isi">
        <p class="un-label">APLIKASI ANDROID</p>
        <h1>EQOHSEE di saku Anda, sampai ke muka tambang.</h1>
        <p class="un-lead">Lapor bahaya, P2H, izin kerja, dan seluruh modul HSE — tetap berjalan saat sinyal hilang.</p>

        <div class="un-aksi">
          <button v-if="rilis.tersedia" type="button" class="un-tombol" @click="unduh">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v11m-4.5-4.5L12 15l4.5-4.5M5 19.5h14"/></svg>
            Unduh APK<template v-if="rilis.ukuran"> · {{ rilis.ukuran }}</template>
          </button>
          <span v-else class="un-belum">Berkas aplikasi sedang disiapkan. Kembali lagi nanti.</span>
          <a :href="masuk ? tautan.beranda : tautan.masuk" class="un-tombol garis">Pakai versi web</a>
        </div>

        <dl class="un-meta">
          <div v-if="rilis.versi"><dt>Versi</dt><dd>{{ rilis.versi }}</dd></div>
          <div v-if="rilis.ukuran"><dt>Ukuran</dt><dd>{{ rilis.ukuran }}</dd></div>
          <div v-if="rilis.android"><dt>Perangkat</dt><dd>{{ rilis.android }}</dd></div>
          <div v-if="rilis.diperbarui"><dt>Diperbarui</dt><dd>{{ rilis.diperbarui }}</dd></div>
        </dl>
        <p v-if="gerbang && rilis.tersedia" class="un-catatan-iklan">
          Unduhan gratis ini didukung tayangan sponsor singkat sebelum berkasnya terbuka.
        </p>
      </div>
    </section>

    <section class="un-galeri" aria-label="Tangkapan layar aplikasi">
      <img v-for="(s, i) in LAYAR" :key="s" :src="s" :alt="`Tangkapan layar ${i + 1}`" width="216" height="384" loading="lazy">
    </section>

    <main class="un-badan">
      <section>
        <h2>Yang Anda dapat</h2>
        <div class="un-fitur">
          <article v-for="f in FITUR" :key="f.judul">
            <h3>{{ f.judul }}</h3>
            <p>{{ f.ket }}</p>
          </article>
        </div>
      </section>

      <section class="un-dua">
        <div>
          <h2>Cara memasang</h2>
          <ol class="un-langkah">
            <li v-for="(l, i) in LANGKAH_PASANG" :key="i"><b>{{ i + 1 }}</b><span>{{ l }}</span></li>
          </ol>
        </div>
        <div>
          <h2>Izin yang diminta</h2>
          <ul class="un-izin">
            <li v-for="[j, k] in IZIN_APL" :key="j"><b>{{ j }}</b><span>{{ k }}</span></li>
          </ul>
          <p class="un-kecil">Tanpa izin kamera dan galeri: foto diambil lewat aplikasi kamera dan pemilih foto bawaan Android.</p>
        </div>
      </section>

      <section v-if="rilis.catatan">
        <h2>Yang baru<template v-if="rilis.versi"> di versi {{ rilis.versi }}</template></h2>
        <p class="un-rilis">{{ rilis.catatan }}</p>
      </section>

      <section v-if="rilis.sha256" class="un-sha">
        <h2>Periksa keaslian berkas</h2>
        <p class="un-kecil">Sidik SHA-256 berkas resmi. Cocokkan dengan hasil <code>sha256sum EQOHSEE.apk</code> bila berkas Anda terima dari orang lain.</p>
        <div class="un-sha-baris">
          <code>{{ rilis.sha256 }}</code>
          <button type="button" class="un-salin" @click="salinSha">{{ tersalin ? 'Tersalin' : 'Salin' }}</button>
        </div>
      </section>
    </main>

    <footer class="un-kaki">
      <span>© EQOHSEE</span>
      <a :href="tautan.privasi">Kebijakan privasi</a>
      <a :href="tautan.beranda">Halaman depan</a>
    </footer>

    <!-- Layar sponsor penuh. -->
    <div v-if="tahap !== 'tutup'" class="un-gerbang" role="dialog" aria-modal="true" aria-labelledby="un-gerbang-judul">
      <div class="un-gerbang-atas">
        <span class="un-label">SPONSOR · LANGKAH {{ Math.min(langkah, jumlahLangkah) }} DARI {{ jumlahLangkah }}</span>
        <button type="button" class="un-tutup" aria-label="Tutup dan batalkan unduhan" @click="tutup">✕</button>
      </div>

      <div v-if="tahap === 'siap'" class="un-gerbang-isi">
        <div class="un-cincin selesai" aria-hidden="true">✓</div>
        <h2 id="un-gerbang-judul">Unduhan siap</h2>
        <p>Terima kasih sudah mendukung EQOHSEE. Berkas terbuka di tab ini; buka dari notifikasi unduhan untuk memasang.</p>
        <a :href="tautan.berkas" class="un-tombol besar" @click="tutup">Unduh sekarang<template v-if="rilis.ukuran"> · {{ rilis.ukuran }}</template></a>
      </div>

      <div v-else class="un-gerbang-isi">
        <div class="un-cincin" role="timer" :aria-label="sisa > 0 ? `${sisa} detik lagi` : 'Selesai'"
             :style="{ '--p': persen + '%' }">
          <span>{{ sisa > 0 ? sisa : '✓' }}</span>
        </div>
        <h2 id="un-gerbang-judul">{{ sisa > 0 ? 'Tayangan sponsor' : (langkah < jumlahLangkah ? 'Lanjut ke langkah berikutnya' : 'Hampir selesai') }}</h2>
        <p>Iklan membuat EQOHSEE dapat diunduh gratis.
          <template v-if="sisa > 0">Tombol lanjut terbuka dalam {{ sisa }} detik.</template></p>

        <a v-if="gerbang?.sponsor" :href="gerbang.sponsor" target="_blank" rel="sponsored noopener" class="un-sponsor">
          <span class="un-sponsor-label">Iklan</span>
          <strong>Penawaran sponsor hari ini</strong>
          <span>Buka di tab baru — unduhan Anda tetap berjalan di sini.</span>
        </a>

        <p v-if="galat" class="un-galat" role="alert">{{ galat }}</p>

        <button type="button" class="un-tombol besar" :disabled="sisa > 0 || tahap === 'periksa'" @click="lanjut">
          {{ tahap === 'periksa' ? 'Memeriksa…' : sisa > 0 ? `Tunggu ${sisa} detik` : (langkah < jumlahLangkah ? 'Lanjut' : 'Buka unduhan') }}
        </button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.un {
  --ink: #072420; --teal: #13806B; --sinyal: #A9CF5E; --kertas: #F5F7F6; --abu: #5B6670; --garis: #E1E6E4;
  min-height: 100vh; background: var(--kertas); color: #0F1720;
  font-family: 'Archivo', system-ui, -apple-system, 'Segoe UI', sans-serif;
}
.un a { text-decoration: none; }

.un-atas { position: sticky; top: 0; z-index: 10; display: flex; align-items: center; justify-content: space-between; gap: 12px;
  padding: 12px max(20px, calc((100% - 1080px) / 2)); background: var(--ink); color: #fff; border-bottom: 1px solid rgba(255,255,255,.08); }
.un-merek { display: inline-flex; align-items: center; gap: 10px; color: #fff; font-weight: 800; letter-spacing: .02em; }
.un-merek img { border-radius: 8px; }
.un-masuk { color: #fff; font-size: 14px; font-weight: 600; padding: 9px 14px; border: 1px solid rgba(255,255,255,.22); border-radius: 10px; white-space: nowrap; }

.un-hero { background: var(--ink); color: #fff; padding: 40px max(20px, calc((100% - 1080px) / 2)) 56px; }
.un-hero-isi { max-width: 680px; }
.un-label { font-family: 'IBM Plex Mono', ui-monospace, monospace; font-size: 12px; letter-spacing: .14em; color: var(--sinyal); margin: 0; }
.un-hero h1 { font-size: clamp(30px, 6vw, 48px); line-height: 1.05; letter-spacing: -.025em; font-weight: 800; margin: 12px 0 0; }
.un-lead { font-size: 17px; line-height: 1.5; color: rgba(255,255,255,.76); margin: 14px 0 0; max-width: 560px; }
.un-aksi { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 26px; align-items: center; }
.un-tombol { display: inline-flex; align-items: center; justify-content: center; gap: 9px; min-height: 52px; padding: 0 22px;
  border-radius: 14px; background: var(--sinyal); color: var(--ink); font-size: 16px; font-weight: 800; border: 0; cursor: pointer; min-width: fit-content; }
.un-tombol svg { width: 20px; height: 20px; }
.un-tombol.garis { background: transparent; color: #fff; border: 1px solid rgba(255,255,255,.3); font-weight: 700; }
.un-tombol:disabled { background: #2A3B38; color: rgba(255,255,255,.55); cursor: not-allowed; }
.un-tombol.besar { width: 100%; max-width: 380px; min-height: 56px; }
.un-belum { font-size: 14.5px; color: rgba(255,255,255,.8); padding: 14px 16px; border: 1px dashed rgba(255,255,255,.3); border-radius: 14px; }
.un-meta { display: flex; flex-wrap: wrap; gap: 0; margin: 26px 0 0; border-top: 1px solid rgba(255,255,255,.12); padding-top: 16px; }
.un-meta div { padding: 0 18px; border-left: 1px solid rgba(255,255,255,.12); }
.un-meta div:first-child { padding-left: 0; border-left: 0; }
.un-meta dt { font-size: 12px; color: rgba(255,255,255,.55); }
.un-meta dd { margin: 3px 0 0; font-size: 15px; font-weight: 700; }
.un-catatan-iklan { font-size: 12.5px; color: rgba(255,255,255,.55); margin: 16px 0 0; }

.un-galeri { display: flex; gap: 12px; overflow-x: auto; scroll-snap-type: x mandatory; padding: 0 max(20px, calc((100% - 1080px) / 2)) 6px;
  margin-top: -28px; scrollbar-width: none; -webkit-overflow-scrolling: touch; }
.un-galeri::-webkit-scrollbar { display: none; }
.un-galeri img { flex: none; width: 200px; height: auto; aspect-ratio: 9 / 16; border-radius: 18px; scroll-snap-align: start;
  border: 1px solid rgba(7,36,32,.12); box-shadow: 0 18px 40px -24px rgba(7,36,32,.55); background: #0B1A18; }

.un-badan { max-width: 1080px; margin: 0 auto; padding: 18px 20px 40px; }
.un-badan section { margin-top: 34px; }
.un-badan h2 { font-size: 21px; font-weight: 800; letter-spacing: -.015em; color: var(--ink); margin: 0 0 14px; }
.un-fitur { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr)); gap: 12px; }
.un-fitur article { background: #fff; border: 1px solid var(--garis); border-radius: 16px; padding: 16px 18px; }
.un-fitur h3 { margin: 0; font-size: 15.5px; font-weight: 700; color: var(--ink); }
.un-fitur p { margin: 6px 0 0; font-size: 14px; line-height: 1.5; color: var(--abu); }

.un-dua { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 320px), 1fr)); gap: 24px; }
.un-langkah, .un-izin { list-style: none; padding: 0; margin: 0; background: #fff; border: 1px solid var(--garis); border-radius: 16px; overflow: hidden; }
.un-langkah li, .un-izin li { display: flex; gap: 12px; padding: 13px 16px; border-top: 1px solid var(--garis); font-size: 14.5px; line-height: 1.45; }
.un-langkah li:first-child, .un-izin li:first-child { border-top: 0; }
.un-langkah b { flex: none; width: 26px; height: 26px; border-radius: 13px; background: var(--ink); color: var(--sinyal); display: grid; place-items: center; font-size: 13px; }
.un-izin li { flex-direction: column; gap: 2px; }
.un-izin b { color: var(--ink); }
.un-izin span { color: var(--abu); font-size: 13.5px; }
.un-kecil { font-size: 13px; color: var(--abu); line-height: 1.5; margin: 10px 0 0; }
.un-rilis { white-space: pre-line; background: #fff; border: 1px solid var(--garis); border-radius: 16px; padding: 16px 18px; margin: 0; font-size: 14.5px; line-height: 1.55; }
.un-sha-baris { display: flex; gap: 8px; align-items: stretch; margin-top: 10px; }
.un-sha-baris code { flex: 1; min-width: 0; overflow-wrap: anywhere; font-size: 12.5px; background: #fff; border: 1px solid var(--garis); border-radius: 12px; padding: 10px 12px; }
.un-salin { flex: none; min-width: 72px; border-radius: 12px; border: 1px solid var(--garis); background: #fff; font-weight: 700; color: var(--teal); cursor: pointer; }

.un-kaki { display: flex; flex-wrap: wrap; gap: 8px 18px; justify-content: center; padding: 24px 20px 40px; font-size: 13px; color: var(--abu); border-top: 1px solid var(--garis); }
.un-kaki a { color: var(--teal); font-weight: 600; }

/* Layar sponsor */
.un-gerbang { position: fixed; inset: 0; z-index: 100; background: var(--ink); color: #fff; display: flex; flex-direction: column;
  padding: calc(env(safe-area-inset-top, 0px) + 14px) 20px calc(env(safe-area-inset-bottom, 0px) + 20px); overflow-y: auto; }
.un-gerbang-atas { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.un-tutup { width: 44px; height: 44px; border-radius: 22px; border: 1px solid rgba(255,255,255,.2); background: transparent; color: #fff; font-size: 17px; cursor: pointer; }
.un-gerbang-isi { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; gap: 14px; max-width: 460px; width: 100%; margin: 0 auto; padding: 24px 0; }
.un-gerbang-isi h2 { font-size: 26px; font-weight: 800; margin: 6px 0 0; letter-spacing: -.02em; }
.un-gerbang-isi p { margin: 0; font-size: 15px; line-height: 1.5; color: rgba(255,255,255,.74); }
.un-cincin { --p: 0%; width: 132px; height: 132px; border-radius: 50%; display: grid; place-items: center;
  background: conic-gradient(var(--sinyal) var(--p), rgba(255,255,255,.12) 0); }
.un-cincin span, .un-cincin.selesai { width: 112px; height: 112px; border-radius: 50%; background: var(--ink); display: grid; place-items: center;
  font-size: 40px; font-weight: 800; font-variant-numeric: tabular-nums; }
.un-cincin.selesai { width: 132px; height: 132px; background: var(--sinyal); color: var(--ink); }
.un-sponsor { display: flex; flex-direction: column; gap: 4px; width: 100%; text-align: left; padding: 16px 18px; border-radius: 16px;
  background: #fff; color: var(--ink); border: 2px solid var(--sinyal); position: relative; }
.un-sponsor strong { font-size: 17px; }
.un-sponsor span:last-child { font-size: 13px; color: var(--abu); }
.un-sponsor-label { position: absolute; top: 10px; right: 12px; font-size: 10.5px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase;
  color: var(--abu); border: 1px solid var(--garis); border-radius: 6px; padding: 1px 6px; }
.un-galat { color: #FECACA !important; font-weight: 600; }

@media (max-width: 520px) {
  .un-hero { padding-top: 28px; }
  .un-aksi .un-tombol { width: 100%; }
  .un-meta div { padding: 0 12px; }
  .un-galeri img { width: 168px; }
}
</style>
