<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { propHalaman } from '../halaman';
import PilihBahasa from '../Components/Tamu/PilihBahasa.vue';
import { useBahasa } from '../tamu/bahasa';
import { KONTUR } from '../kontur';
import '../../css/masuk.css';

/**
 * Kerangka halaman tamu: masuk, daftar, lupa sandi, atur ulang sandi,
 * verifikasi email, dua faktor, dan konfirmasi sandi.
 *
 * ── RANCANGAN: KARTU MELAYANG ──
 *
 * Di layar lebar seluruh halaman adalah satu kartu kaca yang melayang di
 * atas latar lembut berpita dan berkontur, dengan tiga bintik jendela ala
 * macOS di pojoknya. Kiri: foto tambang resmi paket merek (unit dump
 * truck, matahari terbit, bukit reklamasi) bertirai Deep Teal dan
 * berkontur di sisi kosongnya. Kanan: panel kaca formulir. Di ponsel
 * kartunya menjadi selebar layar: foto di atas, kartu kaca formulir
 * menumpang di tepi bawahnya.
 *
 * Kaca kiri-bawah (statistik dan pilar) dibatasi sebelah kiri panel foto
 * supaya tidak pernah menutupi unit dump truck yang melintas di kanan-
 * bawah fotonya — posisi fotonya disetel bersama (masuk.css, .ms-foto).
 *
 * ── HANYA YANG BENAR ──
 *
 * Semua angka di panel dihitung server (App\Support\RingkasPlatform):
 * pengguna, pengunjung situs anonim, modul dan sebarannya per pilar,
 * serta aspek OHSE. Angka nol tidak ditampilkan. Tombol masuk
 * dengan Google/Microsoft hanya tergambar bila kredensialnya dipasang
 * (lihat Auth/Login.vue). Lencana Turnstile hanya tampil bila Turnstile
 * memang aktif, lencana koneksi terenkripsi hanya pada HTTPS.
 */
const prop = propHalaman();
const { bahasa, t, angka } = useBahasa();

/**
 * Pesan kilat pada halaman yang belum masuk.
 *
 * Sebelumnya bilah ini HANYA ada di AppLayout — yaitu di balik login.
 * Akibatnya setiap pesan yang ditujukan kepada orang yang belum masuk
 * hilang tanpa jejak, dan yang paling merugikan adalah pesan sesudah
 * verifikasi email berhasil: sesinya ditutup, orangnya dipulangkan ke
 * halaman masuk, dan halaman itu menyambutnya persis seperti kalau
 * kodenya salah.
 */
const kilat = computed<any>(() => prop.kilat ?? {});

type Ringkas = {
  modul: number; aspek: number; pengguna: number; pengunjung: number; tren: number[];
  modulPerPilar: { kunci: string; nama: string; jumlah: number }[];
};
const ringkas = computed<Ringkas | null>(() => prop.ringkasPlatform ?? null);

/* ── Angka yang menghitung naik saat halaman dibuka ──
   Sekali, dalam ±1,2 detik, berhenti tepat di nilai sebenarnya. Bagi
   yang meminta gerakan dikurangi, angkanya langsung tampil. */
const kemajuan = ref(0);
let bingkai = 0;
function hitungNaik(): void {
  if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) { kemajuan.value = 1; return; }
  const mulai = performance.now();
  const langkah = (kini: number) => {
    const p = Math.min(1, (kini - mulai) / 1200);
    kemajuan.value = 1 - Math.pow(1 - p, 3);
    if (p < 1) bingkai = requestAnimationFrame(langkah);
  };
  bingkai = requestAnimationFrame(langkah);
}
const tampil = (n: number): string => angka(Math.round(n * kemajuan.value));

/**
 * Butir statistik. Angka nol tidak ditampilkan — "0 pengunjung" di pintu
 * masuk terbaca sebagai situs yang mati, bukan sebagai fakta. Dalam
 * praktiknya keduanya tidak pernah nol: pengunjung dicatat sebelum
 * halamannya digambar (CatatPengunjung), dan setiap pemasangan punya admin.
 */
const butirStat = computed(() => {
  const r = ringkas.value;
  if (!r) return [];
  return [
    { kunci: 'pengguna', nilai: r.pengguna, label: t('stat.pengguna') },
    { kunci: 'pengunjung', nilai: r.pengunjung, label: t('stat.pengunjung') },
    { kunci: 'modul', nilai: r.modul, label: t('stat.modul') },
    { kunci: 'aspek', nilai: r.aspek, label: t('stat.aspek') },
  ].filter((b) => b.nilai > 0);
});

/** Pengunjung hari ini — batang terakhir grafik mini. */
const hariIni = computed(() => {
  const tren = ringkas.value?.tren ?? [];
  return tren.length ? tren[tren.length - 1] : 0;
});

/**
 * Pita warna di bawah angka modul: sebaran modul per pilar utamanya,
 * selebar banyaknya modul. Warnanya satu keluarga dengan panel foto —
 * hijau zaitun, teal, pasir, langit, kuning tembaga — bukan warna pilar
 * lama di registri yang berulang tiga warna untuk delapan pilar.
 */
const WARNA_PILAR: Record<string, string> = {
  engineering: '#7FD1B9', environment: '#3FB58F', safety: '#C6E38A', occhealth: '#E9C46A',
  quality: '#8EC9E8', energy: '#F4A259', hygiene: '#C9B6F2', konservasi: '#A3B18A',
};
const modulPilar = computed(() => (ringkas.value?.modulPerPilar ?? [])
  .map((m) => ({ ...m, warna: WARNA_PILAR[m.kunci] ?? '#DDE7E2' })));

/* Grafik mini pengunjung tujuh hari: batang setinggi relatif terhadap
   hari tertinggi; hari tanpa pengunjung tetap tampak sebagai garis dasar. */
const batangTren = computed(() => {
  const tren = ringkas.value?.tren ?? [];
  const puncak = Math.max(1, ...tren);
  return tren.map((n, i) => ({ x: i * 9, tinggi: Math.max(2, Math.round((n / puncak) * 18)) }));
});

const sekarang = ref(new Date());
let detak: number | undefined;
/* Diperbarui tiap 15 detik: menitnya tidak pernah tertinggal lebih dari
   seperempat menit, tanpa membangunkan halaman tiap detik. Tata letak
   ini tetap terpasang saat berpindah antarhalaman tamu, jadi pengatur
   waktunya dilepas hanya saat keluar dari halaman tamu. */
onMounted(() => {
  detak = window.setInterval(() => { sekarang.value = new Date(); }, 15000);
  hitungNaik();
});
onBeforeUnmount(() => {
  if (detak !== undefined) window.clearInterval(detak);
  cancelAnimationFrame(bingkai);
});

const lokal = computed(() => (bahasa.value === 'en' ? 'en-GB' : 'id-ID'));
const jam = computed(() => new Intl.DateTimeFormat(lokal.value, { hour: '2-digit', minute: '2-digit' }).format(sekarang.value));
const tanggal = computed(() => new Intl.DateTimeFormat(lokal.value, { weekday: 'short', day: 'numeric', month: 'short' }).format(sekarang.value));

/* Lencana keamanan hanya untuk yang benar-benar berlaku di halaman ini. */
const terenkripsi = ref(false);
onMounted(() => { terenkripsi.value = window.location.protocol === 'https:'; });
const adaTurnstile = computed(() => Boolean(prop.turnstile));

/* Garis kontur topografi untuk sisi kosong panel foto. Sumbernya satu berkas
   (kontur.ts) yang juga dipakai kop kwitansi dan surat penawaran, supaya
   medan yang sama tampil di layar masuk dan di cetakan. Tiap garis digambar
   bergiliran saat halaman dibuka; `indeks` menandai garis kelipatan kelima
   yang lebih tebal. */

/** Tujuh pilar merek EQOHSEE ditambah Konservasi — disorot bergiliran.
    Tujuh nama pilar merek tetap berbahasa Inggris di kedua bahasa; hanya
    Konservasi (Minerba) yang diterjemahkan. */
const PILAR = computed(() => ['Energy', 'Quality', 'OHS', 'Hygiene', 'Safety', 'Environment', 'Engineering', t('pilar.konservasi')]);
</script>

<template>
  <div class="ms min-h-screen min-h-[100dvh]">
    <div class="ms-bingkai grid grid-rows-[auto_1fr] lg:grid-rows-1 lg:grid-cols-[minmax(0,1.16fr)_minmax(0,.84fr)]">
      <!-- Tiga bintik jendela ala macOS — aksesori, bukan tombol. -->
      <span class="ms-jendela" aria-hidden="true"><i></i><i></i><i></i></span>

      <!--
        Ponsel: panelnya menjadi foto setinggi sepertiga layar dengan kartu
        formulir yang menumpang di tepi bawahnya — formulirnya di jangkauan
        ibu jari, bukan di bawah satu layar penuh kalimat pembuka.
      -->
      <section class="pendar-rekaman ms-panel text-white px-5 pt-6 pb-28 sm:px-10 sm:pt-9 sm:pb-12 lg:px-14 lg:pt-16 lg:pb-11 flex flex-col justify-between gap-8 min-h-[340px] sm:min-h-[420px]">
        <!-- 2080w diperbesar dengan model super-resolusi dari 1040w aslinya:
             di laptop 150% dan layar retina panel ini butuh ±1.500–2.000
             piksel perangkat, dan 1040 px yang direntang peramban kabur. -->
        <img src="/brand/masuk-tambang.webp" alt="" aria-hidden="true"
             srcset="/brand/masuk-tambang.webp 1040w, /brand/masuk-tambang-2x.webp 2080w"
             sizes="(min-width: 1024px) min(1000px, 56vw), 100vw"
             width="1040" height="1160" decoding="async" fetchpriority="high"
             class="ms-foto absolute inset-0 w-full h-full object-cover">
        <div class="ms-tirai absolute inset-0" aria-hidden="true"></div>
        <!-- Kontur topografi di sisi kosong panel (bidang gelap di kiri-atas
             foto). Garisnya tergambar bergiliran saat halaman dibuka, lalu
             memudar ke kanan sebelum mengenai foto truk — tidak pernah
             bersaing dengan gambarnya (masuk.css: .ms-panel-kontur). Tanpa
             label teks: posisinya mengikuti skala gambar, bukan tata letak
             tulisan, dan label yang menabrak judul terbaca sebagai tulisan
             nyasar. -->
        <svg class="ms-panel-kontur absolute inset-0 w-full h-full" viewBox="0 0 1000 1000"
             preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false">
          <path v-for="(k, i) in KONTUR" :key="i" :d="k.d" pathLength="1"
                :class="k.indeks ? 'ms-kontur-indeks' : 'ms-kontur-garis'"
                :style="{ animationDelay: `${i * 70}ms` }" />
        </svg>

        <div class="ms-panel-atas relative z-10 flex items-start justify-between gap-3">
          <Link href="/" class="ms-merek ms-kaca-gelap" :aria-label="t('merek.ke_depan')">
            <img src="/brand/eqohsee-icon-dark.svg" alt="" width="54" height="54" class="ms-merek-lambang">
            <span class="ms-merek-teks">
              <img src="/brand/eqohsee-wordmark-dark.svg" alt="" width="172" height="24" class="ms-merek-nama">
              <span class="ms-merek-sub">Integrated Mining OHSE Platform</span>
            </span>
          </Link>
          <!-- Ponsel & tablet — dan layar lebar yang pendek (masuk.css):
               pilihan bahasa di pojok foto. -->
          <PilihBahasa class="ms-bahasa-foto lg:hidden" />
        </div>

        <div class="relative z-10 max-w-[660px]">
          <span class="ms-garis" aria-hidden="true"></span>
          <!-- Tanda "&" dari Inter: ampersand Archivo berbentuk "Et" yang
               tidak terbaca sebagai "dan" pada ukuran judul. -->
          <h1 class="ms-h1">Integrated Mining OHSE <span class="ms-amp">&amp;</span> Compliance <em>Platform</em></h1>
          <p class="ms-hero-sub hidden sm:block">{{ t('hero.sub') }}</p>
        </div>

        <!-- Kaca kiri-bawah: ringkasan platform dan pilar merek. -->
        <div class="ms-kaca-kiri relative z-10 hidden sm:grid">
          <div v-if="ringkas" class="ms-statistik ms-kaca-gelap" role="group" :aria-label="t('stat.ringkas')">
            <div class="ms-statistik-atas">
              <span class="ms-widget-label"><i class="ms-titik" aria-hidden="true"></i>{{ t('stat.sistem_aktif') }}</span>
              <span class="ms-statistik-jam"><b>{{ jam }}</b><span class="ms-statistik-tgl"> · {{ tanggal }}</span></span>
            </div>
            <div class="ms-statistik-isi">
              <div v-for="s in butirStat" :key="s.kunci" class="ms-stat">
                <b class="ms-stat-angka">{{ tampil(s.nilai) }}</b>
                <span class="ms-stat-ket">{{ s.label }}</span>
                <!-- Grafik mini tujuh hari; batang hari ini dan tanda "+n"
                     di sebelahnya sewarna, jadi keduanya terbaca satu. -->
                <span v-if="s.kunci === 'pengunjung'" class="ms-stat-grafik">
                  <svg class="ms-stat-tren" viewBox="0 0 61 20" role="img"
                       :aria-label="t('stat.tren', { daftar: (ringkas?.tren ?? []).join(', ') })">
                    <rect v-for="(b, i) in batangTren" :key="i" :x="b.x" :y="20 - b.tinggi" width="6" :height="b.tinggi" rx="1.5"
                          :class="i === batangTren.length - 1 ? 'kini' : ''" />
                  </svg>
                  <span v-if="hariIni > 0" class="ms-stat-naik" :title="`+${angka(hariIni)} ${t('stat.hari_ini')}`">
                    +{{ angka(hariIni) }}<span class="sr-only"> {{ t('stat.hari_ini') }}</span>
                  </span>
                </span>
                <span v-else-if="s.kunci === 'modul' && modulPilar.length" class="ms-stat-pita" role="img"
                      :aria-label="t('stat.modul_pilar', { daftar: modulPilar.map((m) => `${m.nama} ${m.jumlah}`).join(', ') })">
                  <i v-for="m in modulPilar" :key="m.kunci" :title="`${m.nama} · ${m.jumlah}`"
                     :style="{ flexGrow: m.jumlah, backgroundColor: m.warna }"></i>
                </span>
              </div>
            </div>
          </div>

          <!-- Pilar merek dalam kapsul kaca. Sorotannya berjalan bergantian
               (masuk.css), bukan menetap pada satu kata — sorotan tetap
               terbaca sebagai animasi yang macet. -->
          <div class="ms-pilar ms-kaca-gelap">
            <div class="ms-huruf grid" role="img" :aria-label="t('pilar.label', { daftar: PILAR.join(', ') })">
              <b v-for="(p, i) in PILAR" :key="i" aria-hidden="true">{{ p }}</b>
            </div>
          </div>
        </div>
      </section>

      <section class="ms-lembar relative z-10 flex items-start sm:items-center justify-center px-4 pb-10 sm:px-10 sm:py-12 lg:px-10 xl:px-14 lg:pt-16 lg:pb-8">
        <!-- Layar lebar: pilihan bahasa di pojok panel formulir. -->
        <PilihBahasa class="ms-bahasa-panel hidden lg:block" />

        <div class="ms-kartu relative z-10 w-full max-w-[460px] lg:max-w-[420px]">
          <!-- role=status, bukan alert: kabarnya baik, dan alert merebut
               pembacaan di tengah orang membaca judul halamannya. -->
          <div v-if="kilat.sukses" role="status"
               class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3
                      flex items-start gap-2.5 text-emerald-800">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
                 stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4 mt-0.5 shrink-0"
                 aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
            <p class="text-[13px] font-semibold leading-relaxed">{{ kilat.sukses }}</p>
          </div>

          <div v-if="kilat.galat" role="alert"
               class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-red-700">
            <p class="text-[13px] font-semibold leading-relaxed">{{ kilat.galat }}</p>
          </div>

          <slot />

          <!-- Lencana keamanan: hanya yang benar-benar berlaku di halaman ini. -->
          <p v-if="terenkripsi || adaTurnstile" class="ms-aman">
            <span v-if="terenkripsi">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="10.5" width="14" height="10" rx="2.4" /><path d="M8.5 10.5V7.8a3.5 3.5 0 0 1 7 0v2.7" /></svg>
              {{ t('aman.koneksi') }}
            </span>
            <span v-if="adaTurnstile">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 5 5.8v5.5c0 4.4 2.9 8.2 7 9.5 4.1-1.3 7-5.1 7-9.5V5.8Z" /><path d="m9 12.2 2.1 2.1 4-4.3" /></svg>
              {{ t('aman.turnstile') }}
            </span>
          </p>

          <p class="ms-kaki">
            <Link href="/">{{ t('kaki.depan') }}</Link>
            <a :href="bahasa === 'en' ? '/privacy-policy' : '/kebijakan-privasi'">{{ t('kaki.privasi') }}</a>
            <a href="/syarat-layanan">{{ t('kaki.syarat') }}</a>
          </p>
        </div>
      </section>
    </div>
  </div>
</template>
