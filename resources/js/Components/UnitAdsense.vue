<script setup lang="ts">
/**
 * Satu unit Google AdSense berjenis (PASANG Update 32).
 *
 *  - tampilan   display responsif — banner di bawah isi halaman modul
 *               (dipasang tata letak lewat IklanAdsense.vue);
 *  - multipleks rekomendasi (autorelaxed) — penutup bacaan & dasbor;
 *  - infeed     fluid dengan layout key — di sela daftar, menyerupai butirnya;
 *  - artikel    in-article — di antara paragraf isi bacaan.
 *
 * Server yang memutuskan siapa dan di mana (App\Support\Iklan\Jaringan,
 * prop bersama `iklanJaringan`): akun paket gratis saja, tidak pernah di
 * formulir, cetak, pembayaran, atau admin, dan hanya jenis yang dinyalakan
 * admin. Komponen ini diam — tidak menggambar apa pun — bila tidak.
 *
 * Unit didorong sekali saat terpasang. Halaman baru memasang unit baru
 * (tayangan baru atas tindakan pengguna, yang diizinkan AdSense);
 * menyegarkan unit tanpa tindakan pengguna tidak diizinkan.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watchEffect } from 'vue';
import { usePage } from '@inertiajs/vue3';
import type { IklanJaringan } from '../types';
import {
  KOMPONEN_TANPA_IKLAN, dokumenBeriklan, iklanHalaman, laporUnitAdsense, muatSkripAdsense,
  type JenisUnitAdsense, type StatusUnitAdsense,
} from '../iklan';

const props = withDefaults(defineProps<{
  jenis?: JenisUnitAdsense;
  /** Unit ini menutup isi halaman — banner display tata letak mengalah. */
  penutup?: boolean;
}>(), { jenis: 'tampilan', penutup: false });

const halaman = usePage<{ iklanJaringan?: IklanJaringan | null }>();
/* Dokumen beriklan: skripnya sudah ada, atau CSP-nya longgar sehingga unit
   ini boleh memasangnya sendiri (Update 34). Diperiksa sinkron — lihat
   catatan pendaftaran unit penutup di bawah. */
const skripAda = dokumenBeriklan();
const el = ref<HTMLElement | null>(null);

const jaringan = computed(() => halaman.props.iklanJaringan ?? null);
const adsense = computed(() => jaringan.value?.adsense ?? null);
const unit = computed(() => adsense.value?.unit?.[props.jenis] ?? null);

const halamanBoleh = computed(() =>
  !!adsense.value && !KOMPONEN_TANPA_IKLAN.some((k) => halaman.component.startsWith(k)));
/** Unit AdSense-nya sendiri dapat dipasang. */
const tampil = computed(() => skripAda && halamanBoleh.value && !!unit.value?.slot);

/* Promosi cadangan (Update 35). Tempat yang tidak diisi Google — situs
   belum disetujui AdSense, nomor unit belum diisi admin, pemblokir iklan —
   menampilkan ajakan naik paket dari EQOHSEE sendiri alih-alih menghilang,
   sehingga akun Bronze selalu melihat tempat iklannya bekerja. Hanya
   banner bawah dan penutup halaman; unit di sela daftar dan di tengah
   bacaan tetap menghilang bila kosong. Isinya disusun server
   (Jaringan::cadangan) sesuai keadaan akun. */
const cadangan = computed(() => jaringan.value?.cadangan ?? null);
const cadanganBoleh = computed(() =>
  !!cadangan.value && halamanBoleh.value && (props.jenis === 'tampilan' || props.jenis === 'multipleks'));
/** Wadahnya tergambar: unit AdSense, atau tempat untuk promosi cadangan. */
const wadah = computed(() => tampil.value || cadanganBoleh.value);

/* Alamat tanpa kueri — alamat yang dilaporkan ke AdSense. Kueri pencarian
   dapat memuat nama orang, dan kebijakan AdSense melarang data pribadi
   ikut terkirim lewat alamat. */
const alamatHalaman = computed(() =>
  (typeof window === 'undefined' ? '' : window.location.origin) + halaman.url.split(/[?#]/)[0]);

/* Daftar sebagai unit penutup selama unit ini memang tampil. watchEffect
   berjalan seketika saat setup, sebelum banner tata letak (yang digambar
   sesudah isi halaman) sempat meminta iklan. */
let terdaftar = false;
function daftar(nyala: boolean) {
  if (nyala === terdaftar) return;
  terdaftar = nyala;
  iklanHalaman.penutup += nyala ? 1 : -1;
}
watchEffect(() => daftar(props.penutup && wadah.value));

/* Unit yang tidak terisi disembunyikan, bukan dibiarkan sebagai kotak
   kosong berlabel "Iklan": AdSense menandainya data-ad-status="unfilled"
   (cara yang dianjurkan Google sendiri), dan skrip yang gagal dimuat —
   pemblokir iklan, jaringan tambang yang tertutup — tidak pernah
   menyisipkan iframe sama sekali. */
const kosong = ref(false);
/** Promosi cadangan menggantikan unit: tidak ada unit, atau Google tidak mengisinya. */
const pakaiCadangan = computed(() => cadanganBoleh.value && (!tampil.value || kosong.value));
let pemeriksa: ReturnType<typeof setTimeout> | null = null;
let penilai: ReturnType<typeof setTimeout> | null = null;
let pengamat: MutationObserver | null = null;

function terisi(u: HTMLElement): boolean {
  return u.getAttribute('data-ad-status') === 'filled' || !!u.querySelector('iframe');
}

/* Hasil unit dilaporkan SEKALI ke Monetization Center (Update 34): dari
   data-ad-status bila AdSense sudah menyatakannya; "diblokir" bila skripnya
   tidak pernah memproses unit ini (pemblokir iklan, jaringan site yang
   menutup Google, skrip gagal dimuat). */
let terlapor = false;
/* Pratinjau admin (Update 35): iklan uji tidak dilaporkan, dan keadaannya
   ditampilkan di kotak unit alih-alih unitnya disembunyikan. */
const uji = computed(() => !!adsense.value?.uji);
const keadaanUji = ref<StatusUnitAdsense | null>(null);
function lapor(status: StatusUnitAdsense) {
  if (terlapor) return;
  terlapor = true;
  keadaanUji.value = status;
  if (!uji.value) laporUnitAdsense(props.jenis, status);
}

function statusDari(u: HTMLElement, akhir: boolean): StatusUnitAdsense | null {
  const s = u.getAttribute('data-ad-status');
  if (s === 'filled') return 'terisi';
  if (s === 'unfilled') return 'kosong';
  if (!akhir) return null;
  if (u.getAttribute('data-adsbygoogle-status') !== 'done') return 'diblokir';

  return u.querySelector('iframe') ? 'terisi' : 'kosong';
}

function amati() {
  pengamat?.disconnect();
  const u = el.value;
  if (!u || typeof MutationObserver === 'undefined') return;
  pengamat = new MutationObserver(() => {
    if (u.getAttribute('data-ad-status') === 'unfilled') kosong.value = true;
    else if (terisi(u)) kosong.value = false;
    const s = statusDari(u, false);
    if (s) lapor(s);
  });
  pengamat.observe(u, { attributes: true, attributeFilter: ['data-ad-status'], childList: true, subtree: true });
}

function dorong() {
  if (!tampil.value || !el.value || !adsense.value) return;
  muatSkripAdsense(adsense.value.client, !!adsense.value.npa);
  try {
    const w = window as unknown as { adsbygoogle?: unknown[] };
    (w.adsbygoogle = w.adsbygoogle || []).push({});
  } catch {
    /* AdSense menolak unit yang sudah terisi; iklan tidak boleh
       mengganggu halaman yang sedang dipakai. */
  }
  amati();
  pemeriksa = setTimeout(() => {
    const u = el.value;
    if (u) kosong.value = u.getAttribute('data-ad-status') === 'unfilled' || !terisi(u);
  }, 8000);
  /* Penilaian akhir lebih longgar daripada penyembunyian: jaringan tambang
     yang lambat tidak boleh terhitung sebagai "diblokir". */
  penilai = setTimeout(() => {
    const u = el.value;
    const s = u ? statusDari(u, true) : null;
    if (s) lapor(s);
  }, 20000);
}

onMounted(async () => {
  await nextTick();
  dorong();
});

onBeforeUnmount(() => {
  daftar(false);
  if (pemeriksa) clearTimeout(pemeriksa);
  if (penilai) clearTimeout(penilai);
  pengamat?.disconnect();
});

const kelas = computed(() => `eq-adsense eq-adsense-${props.jenis}`);
</script>

<template>
  <aside v-if="wadah && adsense" v-show="!kosong || uji || pakaiCadangan"
         :class="[kelas, { 'eq-adsense-uji': uji, 'eq-adsense-cadangan': pakaiCadangan }]" aria-label="Iklan">
    <div class="eq-adsense-kepala">
      <span class="eq-adsense-label">Iklan<template v-if="uji"> · uji ({{ jenis }})</template><template v-else-if="pakaiCadangan"> · EQOHSEE</template></span>
      <a v-if="jaringan?.hilangkan && !pakaiCadangan" :href="jaringan.hilangkan" class="eq-adsense-hilangkan">Hilangkan iklan</a>
    </div>

    <template v-if="tampil && unit">
      <ins v-if="jenis === 'multipleks'" ref="el" class="adsbygoogle eq-adsense-unit" :class="{ 'eq-adsense-sembunyi': pakaiCadangan && !uji }"
           :data-ad-client="adsense.client" :data-ad-slot="unit.slot" :data-adtest="uji ? 'on' : undefined"
           data-ad-format="autorelaxed" :data-page-url="alamatHalaman" />

      <ins v-else-if="jenis === 'infeed'" ref="el" class="adsbygoogle eq-adsense-unit" :class="{ 'eq-adsense-sembunyi': pakaiCadangan && !uji }"
           :data-ad-client="adsense.client" :data-ad-slot="unit.slot" :data-adtest="uji ? 'on' : undefined"
           data-ad-format="fluid" :data-ad-layout-key="unit.layout" :data-page-url="alamatHalaman" />

      <ins v-else-if="jenis === 'artikel'" ref="el" class="adsbygoogle eq-adsense-unit" :class="{ 'eq-adsense-sembunyi': pakaiCadangan && !uji }" style="text-align:center"
           :data-ad-client="adsense.client" :data-ad-slot="unit.slot" :data-adtest="uji ? 'on' : undefined"
           data-ad-layout="in-article" data-ad-format="fluid" :data-page-url="alamatHalaman" />

      <ins v-else ref="el" class="adsbygoogle eq-adsense-unit" :class="{ 'eq-adsense-sembunyi': pakaiCadangan && !uji }"
           :data-ad-client="adsense.client" :data-ad-slot="unit.slot" :data-adtest="uji ? 'on' : undefined"
           data-ad-format="auto" data-full-width-responsive="true" :data-page-url="alamatHalaman" />
    </template>

    <a v-if="pakaiCadangan && cadangan" :href="cadangan.tautan" class="eq-cadangan">
      <span class="eq-cadangan-teks">
        <strong>{{ cadangan.judul }}</strong>
        <span>{{ cadangan.uraian }}</span>
      </span>
      <span class="eq-cadangan-ajakan">{{ cadangan.ajakan }} <span aria-hidden="true">→</span></span>
    </a>

    <p v-if="uji" class="eq-adsense-keadaan" role="status">
      <template v-if="!tampil">Nomor unit "{{ jenis }}" belum diisi di Monetisasi → Pengaturan — tempat ini menampilkan promosi EQOHSEE.</template>
      <template v-else-if="keadaanUji === 'terisi'">Google mengisi unit ini — iklan tayang.</template>
      <template v-else-if="keadaanUji === 'kosong'">Google belum mengisi unit ini (unfilled) — periksa status situs di AdSense → Situs. Pengguna Bronze melihat promosi EQOHSEE di bawah ini.</template>
      <template v-else-if="keadaanUji === 'diblokir'">Skrip AdSense tidak memproses unit ini — pemblokir iklan atau jaringan menutup Google.</template>
      <template v-else>Menunggu jawaban Google… (unit {{ unit?.slot }})</template>
    </p>
  </aside>
</template>

<style>
.eq-adsense {
  margin-top: 1.25rem;
  margin-bottom: 1rem;
  padding: .6rem .75rem .75rem;
  border-radius: 1rem;
  border: 1px dashed var(--adsense-garis, #D5DED8);
  background: var(--adsense-latar, #FAFBF9);
}
.eq-adsense-kepala {
  display: flex; align-items: center; justify-content: space-between; gap: .75rem;
  margin-bottom: .45rem;
}
.eq-adsense-label {
  font-size: 10px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase;
  color: var(--adsense-label, #6B7C76);
}
.eq-adsense-hilangkan {
  font-size: 11px; font-weight: 600; color: var(--adsense-tautan, #0F5C52);
}
.eq-adsense-hilangkan:hover { text-decoration: underline; }
.eq-adsense-unit { display: block; }
.eq-adsense-tampilan .eq-adsense-unit { min-height: 90px; }

/* In-feed: berbingkai seperti butir daftar di sekitarnya — itu maksud
   formatnya — tetapi tetap berlabel jelas sebagai iklan. */
.eq-adsense-infeed {
  margin: 0;
  border-style: solid;
  background: var(--adsense-kartu, #FFFFFF);
  box-shadow: 0 1px 2px rgba(15, 23, 20, .04);
}

/* In-article: di antara paragraf, tanpa kotak tebal yang memutus bacaan. */
.eq-adsense-artikel {
  margin: 1.5rem 0;
  border-width: 1px 0;
  border-style: solid;
  border-radius: 0;
  background: transparent;
  padding: .55rem 0 .7rem;
}
.eq-adsense-artikel .eq-adsense-kepala { justify-content: center; }
.eq-adsense-artikel .eq-adsense-hilangkan { display: none; }

/* Multipleks: penutup halaman — rekomendasi, lebar penuh isi. */
.eq-adsense-multipleks .eq-adsense-unit { min-height: 200px; }

/* Anjuran Google untuk unit tanpa iklan; berlaku seketika, sebelum
   pemeriksaan berwaktu di atas sempat berjalan. */
.eq-adsense:has(ins.adsbygoogle[data-ad-status="unfilled"]):not(.eq-adsense-uji):not(.eq-adsense-cadangan) { display: none; }
.eq-adsense-sembunyi { display: none !important; }

/* Promosi cadangan (Update 35): satu baris ajakan, bukan tiruan iklan Google. */
.eq-cadangan {
  display: flex; align-items: center; justify-content: space-between; gap: .9rem;
  padding: .8rem .95rem; border-radius: .8rem;
  background: var(--cadangan-latar, #F1F6E9); color: var(--cadangan-teks, #14231F);
  text-decoration: none;
}
.eq-cadangan:hover { background: var(--cadangan-latar-sorot, #E7F0D8); }
.eq-cadangan-teks { display: flex; flex-direction: column; gap: .15rem; min-width: 0; }
.eq-cadangan-teks strong { font-size: 14px; font-weight: 800; }
.eq-cadangan-teks span { font-size: 12.5px; color: var(--cadangan-redup, #4B5E57); line-height: 1.45; }
.eq-cadangan-ajakan {
  flex-shrink: 0; border-radius: .65rem; padding: .5rem .85rem;
  background: var(--cadangan-tombol, #0F5C52); color: #FFFFFF;
  font-size: 12.5px; font-weight: 700; white-space: nowrap;
}
@media (max-width: 560px) {
  .eq-cadangan { flex-direction: column; align-items: stretch; }
  .eq-cadangan-ajakan { text-align: center; }
}
.eq-adsense-uji { border-color: #D97706; }
.eq-adsense-keadaan { margin-top: .45rem; font-size: 11.5px; font-weight: 600; color: #92400E; }

:root[data-tema="gelap"] .eq-adsense {
  --adsense-garis: #2A3B40; --adsense-latar: #121C20; --adsense-label: #8FA39C; --adsense-tautan: #A9CF5E;
  --adsense-kartu: #152126;
  --cadangan-latar: #1A2A22; --cadangan-latar-sorot: #20332A; --cadangan-teks: #E8F0EC;
  --cadangan-redup: #A9BBB4; --cadangan-tombol: #A9CF5E;
}
:root[data-tema="gelap"] .eq-cadangan-ajakan { color: #0E1A16; }
</style>
