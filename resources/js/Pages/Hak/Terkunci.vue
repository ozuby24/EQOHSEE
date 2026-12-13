<script setup lang="ts">
/**
 * Layar 402 — modul di luar paket workspace (FSD §13). Bukan galat: ini
 * ajakan. Menyebut modulnya, paket termurah yang membukanya, harganya,
 * dan satu langkah berikutnya yang paling masuk akal untuk akun ini.
 */
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, ref } from 'vue';
import LencanaAnggota from '../../Components/LencanaAnggota.vue';
import { rupiah, type RingkasHak } from '../../anggota';

const props = defineProps<{
  nama: string;
  kunci: string;
  pembuka: { paket: string | null; nama: string | null; harga: number | null; tambahan: string | null; namaTambahan: string | null };
  ringkas: RingkasHak | null;
  bolehUjiCoba: boolean;
  pemilik: boolean;
  tautan: { harga: string; langganan: string; workspace: string; checkout: string | null };
  /** Paket gratis (Update 56): modul dibuka sementara dengan menonton iklan, hanya baca. */
  iklan?: { aktif: boolean; menit: number; detik: number; mulai: string; buka: string } | null;
  /** Batas uji coba (Update 35): bukan modul di luar paket, tetapi pintu yang terbuka sesudah membayar. */
  ujiCoba?: {
    alasan: 'kuota' | 'cetak' | 'lanjut'; uraian: string; sisaHari: number | null;
    paket: Array<{ kode: string; nama: string; harga: number | null; checkout: string }>;
  } | null;
}>();

const LENCANA: Record<string, string> = { SILVER: 'perak', GOLD: 'emas', DIAMOND: 'berlian', VVIP: 'vvip' };
const diDemo = computed(() => props.ringkas?.demo ?? false);
const tawaranUjiCoba = computed(() => props.ringkas?.ujiCoba ?? null);

/* ── Buka dengan iklan (Update 56) ──
   Server mencatat waktu mulai (`mulai`) dan baru membuka modul bila detik
   tayangan sudah berlalu (`buka`); hitung mundur di sini hanya tampilannya. */
interface MateriIklan {
  judul: string; isi: string | null; gambar: string | null; ajakan: string | null;
  tautan: string | null; pengiklan: string | null;
}
const halaman = usePage<any>();
const tahap = ref<'tutup' | 'memuat' | 'iklan' | 'membuka'>('tutup');
const materi = ref<MateriIklan | null>(null);
const sisa = ref(0);
const galat = ref<string | null>(null);
const kotak = ref<HTMLElement | null>(null);
let beacon: string | null = null;
let pewaktu: number | null = null;

const lamaBuka = computed(() => {
  const m = props.iklan?.menit ?? 60;
  return m >= 60 && m % 60 === 0 ? `${m / 60} jam` : `${m} menit`;
});

/* Tautan sponsor Monetag (Direct Link) bila admin memasangnya untuk iklan pembuka — ditawarkan, tidak diwajibkan. */
const sponsorMonetag = computed<string | null>(() =>
  (halaman.props.iklanJaringan as { monetag?: { tautan?: Record<string, string> } | null } | null | undefined)
    ?.monetag?.tautan?.pembuka ?? null);

function tokenXsrf(): string {
  const m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
  return m ? decodeURIComponent(m[1]) : '';
}

function kirim(url: string) {
  return fetch(url, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': tokenXsrf() },
  });
}

function catat(peristiwa: string) {
  if (!beacon) return;
  const url = beacon.replace('PERISTIWA', peristiwa);
  try { navigator.sendBeacon?.(url) || kirim(url); } catch { /* statistik saja */ }
}

function hentikan() {
  if (pewaktu !== null) { window.clearInterval(pewaktu); pewaktu = null; }
}

function hitungMundur(detik: number) {
  hentikan();
  sisa.value = Math.max(0, Math.ceil(detik));
  pewaktu = window.setInterval(() => {
    sisa.value = Math.max(0, sisa.value - 1);
    if (sisa.value === 0) { hentikan(); catat('selesai'); }
  }, 1000);
}

async function tonton() {
  if (!props.iklan || tahap.value !== 'tutup') return;
  galat.value = null;
  tahap.value = 'memuat';
  try {
    const r = await kirim(props.iklan.mulai);
    const j = await r.json().catch(() => null);
    if (!r.ok || !j?.ok) {
      galat.value = j?.pesan ?? 'Iklan belum dapat dimuat. Coba lagi.';
      tahap.value = 'tutup';
      return;
    }
    materi.value = j.kampanye ?? null;
    beacon = j.beacon ?? null;
    tahap.value = 'iklan';
    document.documentElement.style.overflow = 'hidden';
    catat('tampil');
    hitungMundur(Number(j.detik ?? props.iklan.detik));
    await nextTick();
    kotak.value?.focus();
  } catch {
    galat.value = 'Tidak ada sambungan. Periksa sinyal lalu coba lagi.';
    tahap.value = 'tutup';
  }
}

async function bukaModul() {
  if (!props.iklan || sisa.value > 0) return;
  tahap.value = 'membuka';
  galat.value = null;
  try {
    const r = await kirim(props.iklan.buka);
    const j = await r.json().catch(() => null);
    if (r.ok && j?.ok) {
      hentikan();
      document.documentElement.style.overflow = '';
      // Muat ulang alamat yang sama: modulnya kini terbuka.
      router.visit(window.location.href, { replace: true, preserveScroll: false });
      return;
    }
    galat.value = j?.pesan ?? 'Modul belum dapat dibuka. Coba lagi.';
    if (Number(j?.sisa) > 0) hitungMundur(Math.min(60, Number(j.sisa)));
    tahap.value = 'iklan';
  } catch {
    galat.value = 'Tidak ada sambungan. Periksa sinyal lalu coba lagi.';
    tahap.value = 'iklan';
  }
}

function batalkan() {
  hentikan();
  catat('lewati');
  tahap.value = 'tutup';
  materi.value = null;
  document.documentElement.style.overflow = '';
}

function klikSponsor() { catat('klik'); }

onBeforeUnmount(() => { hentikan(); document.documentElement.style.overflow = ''; });
</script>

<template>
  <Head :title="`${nama} terkunci`" />

  <div class="max-w-[760px] mx-auto">
    <!-- ══ Batas uji coba (Update 35) ══ -->
    <section v-if="ujiCoba" class="rounded-3xl bg-white border border-stone-100 shadow-card overflow-hidden">
      <div class="px-6 py-8 sm:px-10 text-white"
           style="background: linear-gradient(135deg, #072420 0%, #0F5C52 60%, #13806B 100%)">
        <p class="text-[11px] font-bold uppercase tracking-[0.2em] text-cam-lime-light">
          Uji coba {{ ringkas?.namaPaket?.split(' — ')[0] ?? '' }}<template v-if="ujiCoba.sisaHari !== null"> · {{ ujiCoba.sisaHari }} hari lagi</template>
        </p>
        <h1 class="text-[26px] sm:text-[30px] font-extrabold mt-3 leading-tight">{{ nama }}</h1>
        <p class="text-[13.5px] text-white/80 mt-2 max-w-xl leading-relaxed">{{ ujiCoba.uraian }}</p>
      </div>

      <div class="px-6 py-6 sm:px-10">
        <p class="text-[12px] font-bold uppercase tracking-[0.14em] text-stone-500">Lanjutkan dengan berlangganan</p>
        <div class="mt-3 grid gap-3 sm:grid-cols-2">
          <div v-for="(p, i) in ujiCoba.paket" :key="p.kode"
               class="rounded-2xl border p-4 flex flex-col gap-3"
               :class="i === 0 ? 'border-cam-lime/50 bg-cam-lime-soft/40' : 'border-stone-200'">
            <div class="flex items-center gap-3">
              <LencanaAnggota :lencana="LENCANA[p.kode] ?? 'vvip'" :ukuran="34" />
              <div>
                <p class="text-[14px] font-bold text-cam-ink">{{ p.nama }}</p>
                <p v-if="p.harga" class="text-[12.5px] text-stone-600"><span class="num font-semibold text-cam-ink">{{ rupiah(p.harga) }}</span>/bulan</p>
              </div>
            </div>
            <a v-if="pemilik" :href="p.checkout"
               class="inline-flex justify-center rounded-xl px-4 py-2.5 text-[13px] font-bold transition"
               :class="i === 0 ? 'bg-cam-lime text-white hover:bg-cam-lime-dark' : 'border border-stone-200 text-cam-ink hover:bg-stone-50'">
              Bayar {{ p.nama.split(' — ')[0] }}
            </a>
          </div>
        </div>
        <p class="mt-4 text-[12px] text-stone-600 leading-relaxed">
          Data yang sudah Anda isi selama uji coba tetap ada, dan langsung terbuka penuh begitu pembayaran lunas —
          QRIS lewat gateway dikonfirmasi otomatis.
        </p>
        <p v-if="!pemilik" class="mt-2 text-[11.5px] text-stone-500">Minta pemilik workspace Anda untuk berlangganan.</p>
      </div>
    </section>

    <!-- ══ Paket gratis: buka dengan iklan (Update 56) ══ -->
    <section v-if="!ujiCoba && iklan" class="mb-5 rounded-3xl border border-cam-lime/40 bg-cam-lime-soft/40 p-5 sm:p-6">
      <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
          <p class="text-[11px] font-bold uppercase tracking-[0.16em] text-cam-lime-deep">Paket gratis</p>
          <h2 class="text-[18px] font-extrabold text-cam-ink mt-1">Buka {{ nama }} dengan menonton iklan</h2>
          <p class="text-[12.5px] text-stone-600 mt-1 leading-relaxed">
            Tonton iklan {{ iklan.detik }} detik, lalu modul ini terbuka selama {{ lamaBuka }} untuk dibaca.
            Untuk mengisi data sendiri, berlanggananlah.
          </p>
          <p v-if="galat && tahap === 'tutup'" class="text-[12px] font-semibold text-red-700 mt-2" role="alert">{{ galat }}</p>
        </div>
        <button type="button" class="inline-flex shrink-0 justify-center rounded-xl bg-cam-lime px-5 py-3 text-[13.5px] font-bold text-white hover:bg-cam-lime-dark disabled:opacity-60"
                :disabled="tahap !== 'tutup'" @click="tonton">
          {{ tahap === 'memuat' ? 'Memuat iklan…' : `Tonton iklan (${iklan.detik} detik)` }}
        </button>
      </div>
    </section>

    <section v-if="!ujiCoba" class="rounded-3xl bg-white border border-stone-100 shadow-card overflow-hidden">
      <div class="px-6 py-8 sm:px-10 text-white"
           style="background: linear-gradient(135deg, #072420 0%, #0F5C52 60%, #13806B 100%)">
        <div class="flex items-center gap-3">
          <span class="inline-grid place-items-center w-11 h-11 rounded-2xl bg-white/10">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <rect x="4.5" y="10.5" width="15" height="10" rx="2.2" /><path d="M8 10.5V7.8a4 4 0 0 1 8 0v2.7" />
            </svg>
          </span>
          <p class="text-[11px] font-bold uppercase tracking-[0.2em] text-cam-lime-light">Tidak termasuk paket Anda</p>
        </div>
        <h1 class="text-[26px] sm:text-[30px] font-extrabold mt-4 leading-tight">{{ nama }}</h1>
        <p class="text-[13.5px] text-white/75 mt-2 max-w-xl leading-relaxed">
          Paket workspace Anda saat ini
          <strong class="text-white">{{ ringkas?.namaPaket ?? 'Bronze — Free' }}</strong>
          belum membuka modul ini. Data Anda tidak hilang — modulnya terbuka begitu paket yang sesuai aktif.
        </p>
      </div>

      <div class="px-6 py-6 sm:px-10 grid gap-5 sm:grid-cols-[1fr_auto] items-center">
        <div v-if="pembuka.paket" class="flex items-start gap-3">
          <LencanaAnggota :lencana="LENCANA[pembuka.paket] ?? 'vvip'" :ukuran="40" />
          <div>
            <p class="text-[12px] text-stone-500">Paket termurah yang membukanya</p>
            <p class="text-[16px] font-bold text-cam-ink">{{ pembuka.nama }}</p>
            <p v-if="pembuka.harga" class="text-[13px] text-stone-600 mt-0.5">
              mulai <span class="num font-semibold text-cam-ink">{{ rupiah(pembuka.harga) }}</span>/bulan
              <template v-if="pembuka.namaTambahan"> + add-on <strong>{{ pembuka.namaTambahan }}</strong></template>
            </p>
            <p v-else class="text-[13px] text-stone-600 mt-0.5">Harga sesuai kontrak — hubungi tim EQOHSEE.</p>
          </div>
        </div>

        <div class="flex flex-col gap-2 sm:items-end">
          <template v-if="diDemo">
            <a v-if="bolehUjiCoba" :href="tautan.workspace"
               class="inline-flex justify-center rounded-xl bg-cam-lime px-4 py-2.5 text-[13px] font-bold text-white hover:bg-cam-lime-dark">
              Coba {{ tawaranUjiCoba?.nama ?? 'Silver' }} gratis {{ tawaranUjiCoba?.hari ?? 7 }} hari
            </a>
            <a :href="tautan.harga" class="inline-flex justify-center rounded-xl border border-stone-200 px-4 py-2.5 text-[13px] font-bold text-cam-ink hover:bg-stone-50">
              Lihat paket
            </a>
          </template>
          <template v-else>
            <a v-if="pemilik && tautan.checkout" :href="tautan.checkout"
               class="inline-flex justify-center rounded-xl bg-cam-lime px-4 py-2.5 text-[13px] font-bold text-white hover:bg-cam-lime-dark">
              Upgrade ke {{ pembuka.nama?.split(' — ')[0] }}
            </a>
            <Link :href="tautan.langganan" class="inline-flex justify-center rounded-xl border border-stone-200 px-4 py-2.5 text-[13px] font-bold text-cam-ink hover:bg-stone-50">
              Kelola langganan
            </Link>
            <p v-if="!pemilik" class="text-[11.5px] text-stone-500 max-w-[220px] sm:text-right">
              Minta pemilik workspace Anda untuk meng-upgrade paket.
            </p>
          </template>
        </div>
      </div>
    </section>

    <Teleport to="body">
      <div v-if="iklan && (tahap === 'iklan' || tahap === 'membuka')" class="buka-iklan" role="dialog" aria-modal="true" aria-labelledby="buka-iklan-judul">
        <div ref="kotak" tabindex="-1" class="buka-kotak">
          <div class="buka-kepala">
            <span class="buka-label">{{ materi?.pengiklan ? `Iklan · ${materi.pengiklan}` : 'Iklan' }}</span>
            <button type="button" class="buka-batal" @click="batalkan">Batal</button>
          </div>

          <div class="buka-isi" :class="{ 'buka-isi-sponsor': materi?.pengiklan }">
            <img v-if="materi?.gambar" :src="materi.gambar" alt="" class="buka-gambar" loading="eager">
            <p class="buka-modul">Membuka {{ nama }}</p>
            <h2 id="buka-iklan-judul" class="buka-judul">{{ materi?.judul ?? 'EQOHSEE' }}</h2>
            <p v-if="materi?.isi" class="buka-teks">{{ materi.isi }}</p>
            <div class="buka-aksi-sponsor">
              <a v-if="materi?.tautan && materi?.ajakan" :href="materi.tautan" class="buka-tautan"
                 :target="materi.pengiklan ? '_blank' : undefined" :rel="materi.pengiklan ? 'noopener sponsored' : undefined"
                 @click="klikSponsor">{{ materi.ajakan }} →</a>
              <a v-if="!materi?.pengiklan && sponsorMonetag" :href="sponsorMonetag" target="_blank" rel="sponsored noopener"
                 class="buka-sponsor">Penawaran sponsor ↗</a>
            </div>
          </div>

          <div class="buka-bawah">
            <p v-if="galat" class="buka-galat" role="alert">{{ galat }}</p>
            <button type="button" class="buka-tombol" :disabled="sisa > 0 || tahap === 'membuka'" @click="bukaModul">
              <template v-if="tahap === 'membuka'">Membuka…</template>
              <template v-else-if="sisa > 0">Modul terbuka dalam {{ sisa }} detik</template>
              <template v-else>Buka {{ nama }}</template>
            </button>
            <p class="buka-catatan">Terbuka {{ lamaBuka }}, hanya baca. Berlangganan untuk tanpa iklan.</p>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<style scoped>
.buka-iklan {
  position: fixed; inset: 0; z-index: 95;
  display: grid; place-items: center; padding: 16px;
  background: rgba(7, 36, 32, 0.78);
  backdrop-filter: blur(3px);
}
.buka-kotak {
  width: min(560px, 100%); max-height: calc(100dvh - 32px); overflow: auto; outline: none;
  border-radius: 22px; background: #fff; color: #072420;
  box-shadow: 0 30px 80px -20px rgba(0, 0, 0, 0.45);
}
.buka-kepala { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 18px 0; }
.buka-label { font-size: 10.5px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: #5b6b66; }
.buka-batal {
  font-size: 12px; font-weight: 700; padding: 7px 12px; border-radius: 999px;
  background: #F3F5F2; color: #072420; border: 1px solid #E5E9E4;
}
.buka-isi {
  margin: 14px 18px 0; padding: 26px 22px; border-radius: 18px; color: #fff;
  background: linear-gradient(135deg, #0B2E29 0%, #13806B 70%, #A9CF5E 140%);
}
.buka-isi-sponsor { background: linear-gradient(135deg, #072420 0%, #123A34 100%); }
.buka-gambar { display: block; width: 100%; max-height: 240px; object-fit: contain; border-radius: 12px; background: rgba(255,255,255,.06); margin-bottom: 14px; }
.buka-modul { font-size: 11px; font-weight: 600; opacity: .7; }
.buka-judul { font-size: 24px; line-height: 1.2; font-weight: 800; margin-top: 8px; }
.buka-teks { font-size: 13.5px; line-height: 1.6; margin-top: 10px; opacity: .88; }
.buka-aksi-sponsor { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 16px; margin-top: 16px; }
.buka-tautan { font-size: 13px; font-weight: 700; color: #A9CF5E; }
.buka-sponsor { font-size: 12.5px; font-weight: 700; padding: 8px 14px; border-radius: 999px; background: #A9CF5E; color: #072420; }
.buka-bawah { display: grid; gap: 8px; padding: 16px 18px 18px; }
.buka-tombol {
  display: block; width: 100%; text-align: center; font-size: 13.5px; font-weight: 700; padding: 12px 14px;
  border-radius: 12px; background: #13806B; color: #fff;
}
.buka-tombol:disabled { background: #C9D3CF; color: #3e4d49; cursor: default; }
.buka-catatan { font-size: 11.5px; color: #5b6b66; text-align: center; }
.buka-galat { font-size: 12px; font-weight: 600; color: #B42318; text-align: center; }
.buka-tombol:focus-visible, .buka-batal:focus-visible, .buka-tautan:focus-visible, .buka-sponsor:focus-visible { outline: 3px solid #A9CF5E; outline-offset: 2px; }
</style>
