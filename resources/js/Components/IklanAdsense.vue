<script setup lang="ts">
/**
 * Banner Google AdSense di bawah isi setiap halaman modul (PASANG Update 29).
 *
 * Server yang memutuskan siapa dan di mana (App\Support\Iklan\Jaringan,
 * prop bersama `iklanJaringan`): akun paket gratis saja, tidak pernah di
 * formulir, cetak, pembayaran, atau admin. Komponen ini hanya menggambar
 * satu unit iklan per kunjungan halaman, dan hanya bila:
 *  - admin mengisi nomor unit iklan (data-ad-slot) — tanpa itu yang tayang
 *    hanya Iklan Otomatis dari skrip di <head>;
 *  - skrip AdSense memang dimuat dokumen ini. Dokumen yang dimuat untuk
 *    akun tanpa iklan memakai CSP ketat, dan memaksakan skripnya di sini
 *    hanya akan ditolak peramban.
 *
 * Satu unit baru setiap pindah halaman — itu tayangan baru atas tindakan
 * pengguna, yang diizinkan AdSense; menyegarkan unit tanpa tindakan
 * pengguna tidak.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import type { IklanJaringan } from '../types';

/* Cermin Jaringan::KOMPONEN_TANPA_IKLAN — layar yang dirender di alamat
   modul tetapi bukan isi modul (Terkunci) tetap bersih. */
const KOMPONEN_TANPA_IKLAN = ['Print/', 'Auth/', 'Hak/', 'Harga/', 'Pembelian/', 'Langganan/', 'Workspace/', 'Admin/', 'Error'];

const halaman = usePage<{ iklanJaringan?: IklanJaringan | null }>();
const skripAda = ref(false);
const unit = ref<HTMLElement | null>(null);

/* Unit yang tidak terisi disembunyikan, bukan dibiarkan sebagai kotak
   kosong berlabel "Iklan": AdSense menandainya data-ad-status="unfilled"
   (cara yang dianjurkan Google sendiri), dan skrip yang gagal dimuat —
   pemblokir iklan, jaringan tambang yang tertutup, situs yang belum
   disetujui — tidak pernah menyisipkan iframe sama sekali. */
const kosong = ref(false);
let pemeriksa: ReturnType<typeof setTimeout> | null = null;
let pengamat: MutationObserver | null = null;

function terisi(el: HTMLElement): boolean {
  return el.getAttribute('data-ad-status') === 'filled' || !!el.querySelector('iframe');
}

function periksaTerisi() {
  const el = unit.value;
  if (!el) return;
  kosong.value = el.getAttribute('data-ad-status') === 'unfilled' || !terisi(el);
}

/* Iklan yang datang terlambat (jaringan lambat) dimunculkan lagi begitu
   terisi; yang dinyatakan tidak terisi disembunyikan seketika. */
function amati() {
  pengamat?.disconnect();
  const el = unit.value;
  if (!el || typeof MutationObserver === 'undefined') return;
  pengamat = new MutationObserver(() => {
    if (el.getAttribute('data-ad-status') === 'unfilled') kosong.value = true;
    else if (terisi(el)) kosong.value = false;
  });
  pengamat.observe(el, { attributes: true, attributeFilter: ['data-ad-status'], childList: true, subtree: true });
}

const jaringan = computed(() => halaman.props.iklanJaringan ?? null);
const adsense = computed(() => jaringan.value?.adsense ?? null);

const tampil = computed(() =>
  skripAda.value
  && !!adsense.value?.slot
  && !KOMPONEN_TANPA_IKLAN.some((k) => halaman.component.startsWith(k)));

/* Alamat tanpa kueri: kunci unit per halaman, sekaligus alamat yang
   dilaporkan ke AdSense. Kueri pencarian dapat memuat nama orang, dan
   kebijakan AdSense melarang data pribadi ikut terkirim lewat alamat. */
const jalur = computed(() => halaman.url.split(/[?#]/)[0]);
const alamatHalaman = computed(() => (typeof window === 'undefined' ? '' : window.location.origin) + jalur.value);

function dorong() {
  if (!tampil.value) return;
  kosong.value = false;
  try {
    const w = window as unknown as { adsbygoogle?: unknown[] };
    (w.adsbygoogle = w.adsbygoogle || []).push({});
  } catch {
    /* AdSense menolak unit yang sudah terisi; iklan tidak boleh
       mengganggu halaman yang sedang dipakai. */
  }
  amati();
  if (pemeriksa) clearTimeout(pemeriksa);
  pemeriksa = setTimeout(periksaTerisi, 8000);
}

onMounted(async () => {
  skripAda.value = !!document.querySelector('script[src*="pagead2.googlesyndication.com/pagead/js/adsbygoogle.js"]');
  await nextTick();
  dorong();
});

onBeforeUnmount(() => {
  if (pemeriksa) clearTimeout(pemeriksa);
  pengamat?.disconnect();
});

watch(jalur, async () => {
  await nextTick();
  dorong();
});
</script>

<template>
  <aside v-if="tampil && adsense" v-show="!kosong" class="eq-adsense" aria-label="Iklan">
    <div class="eq-adsense-kepala">
      <span class="eq-adsense-label">Iklan</span>
      <a v-if="jaringan?.hilangkan" :href="jaringan.hilangkan" class="eq-adsense-hilangkan">Hilangkan iklan</a>
    </div>
    <ins :key="jalur" ref="unit" class="adsbygoogle eq-adsense-unit"
         :data-ad-client="adsense.client" :data-ad-slot="adsense.slot ?? undefined"
         data-ad-format="auto" data-full-width-responsive="true"
         :data-page-url="alamatHalaman" />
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
.eq-adsense-unit { display: block; min-height: 90px; }
/* Anjuran Google untuk unit tanpa iklan; berlaku seketika, sebelum
   pemeriksaan berwaktu di atas sempat berjalan. */
.eq-adsense:has(ins.adsbygoogle[data-ad-status="unfilled"]) { display: none; }
:root[data-tema="gelap"] .eq-adsense {
  --adsense-garis: #2A3B40; --adsense-latar: #121C20; --adsense-label: #8FA39C; --adsense-tautan: #A9CF5E;
}
</style>
