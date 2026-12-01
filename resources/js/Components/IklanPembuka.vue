<script setup lang="ts">
/**
 * Iklan pembuka modul untuk pengguna Bronze (FSD §11.4, K-16).
 *
 * Datanya diputuskan server (prop bersama `iklanPembuka`); komponen ini
 * hanya menggambar. Halaman modul tetap dimuat di belakangnya, tetapi
 * tidak dapat dipakai sampai iklan ditutup: dialog modal, fokus terkunci,
 * isi di belakang `inert`, Lewati/Esc aktif sesudah hitung mundur.
 *
 * Beacon hanya menaikkan statistik agregat harian (tanpa data pribadi).
 */
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import type { PenawaranLanjut } from '../anggota';

interface IklanPembuka {
  token: string;
  modul: string;
  labelModul: string;
  kampanye: {
    judul: string; isi: string | null; jenis: string; gambar: string | null; ajakan: string | null;
    tautan: string | null; pengiklan: string | null; durasi: number; prospek: boolean;
  };
  lewatiSetelah: number;
  ajakan: { silver: string; harga: string; ujiCoba: string | null; penawaran?: PenawaranLanjut | null };
  beacon: string;
  prospekUrl: string;
  kontak: { nama: string; perusahaan: string | null };
}

const halaman = usePage<any>();
/* Paket & lama uji coba (Update 35) — dari prop bersama `hak`, bukan teks tetap. */
const hak = computed(() => (halaman.props.hak ?? null) as { ujiCoba?: { nama: string; hari: number } } | null);
const iklan = ref<IklanPembuka | null>(null);
const sisa = ref(0);
const kotak = ref<HTMLElement | null>(null);
let pewaktu: ReturnType<typeof setInterval> | null = null;
let selesaiTerkirim = false;

const bolehTutup = computed(() => sisa.value <= 0);

/* Item bersponsor Monetag (Update 29) — HANYA saat yang tayang promosi
   EQOHSEE sendiri. Sponsor langsung membayar tempat ini, dan sponsor
   eksklusif membayar supaya tidak berbagi tempat dengan siapa pun. */
const sponsorMonetag = computed<string | null>(() =>
  (halaman.props.iklanJaringan as { monetag?: { tautan?: Record<string, string> } | null } | null | undefined)
    ?.monetag?.tautan?.pembuka ?? null);

/* ── "Minta penawaran" (prospek berbayar per lead) ──
   Kontak diketik sendiri dan hanya terkirim bila disetujui. */
const formProspek = ref(false);
const prospek = ref({ nama: '', perusahaan: '', jabatan: '', surel: '', telepon: '', pesan: '', setuju: false });
const galatProspek = ref<Record<string, string>>({});
const pesanProspek = ref<string | null>(null);
const kirimProspek = ref(false);

function bukaProspek() {
  if (!iklan.value) return;
  prospek.value = { nama: iklan.value.kontak.nama ?? '', perusahaan: iklan.value.kontak.perusahaan ?? '', jabatan: '', surel: '', telepon: '', pesan: '', setuju: false };
  galatProspek.value = {};
  pesanProspek.value = null;
  formProspek.value = true;
  klik('klik');
}

async function kirimFormProspek() {
  if (!iklan.value || kirimProspek.value) return;
  kirimProspek.value = true;
  galatProspek.value = {};
  try {
    const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
    const res = await fetch(iklan.value.prospekUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(prospek.value),
    });
    const isi = await res.json().catch(() => ({}));
    if (res.status === 422) {
      galatProspek.value = Object.fromEntries(Object.entries(isi.errors ?? {}).map(([k, v]) => [k, (v as string[])[0]]));
    } else {
      pesanProspek.value = isi.message ?? (res.ok ? 'Terkirim.' : 'Permintaan belum dapat dikirim.');
      if (res.ok) formProspek.value = false;
    }
  } catch {
    pesanProspek.value = 'Jaringan bermasalah — coba lagi.';
  } finally {
    kirimProspek.value = false;
  }
}

function beacon(peristiwa: string) {
  if (!iklan.value) return;
  const url = iklan.value.beacon.replace('PERISTIWA', peristiwa);
  try {
    if (navigator.sendBeacon) navigator.sendBeacon(url);
    else fetch(url, { method: 'POST', keepalive: true, credentials: 'same-origin' });
  } catch { /* statistik tidak boleh mengganggu halaman */ }
}

/* Akar aplikasi Inertia (#app) dibuat inert; dialognya di-Teleport ke
   <body>, di luar akar itu, sehingga hanya dialog yang dapat dipakai. */
function setelBelakang(inert: boolean) {
  const akar = document.getElementById('app');
  if (!akar) return;
  if (inert) akar.setAttribute('inert', ''); else akar.removeAttribute('inert');
}

function tutup(lewati: boolean) {
  if (!iklan.value || !bolehTutup.value) return;
  // Sudah tayang penuh → 'selesai' sudah terkirim; ditutup lebih awal → 'lewati'.
  if (lewati && !selesaiTerkirim) beacon('lewati');
  berhenti();
}

function berhenti() {
  if (pewaktu) clearInterval(pewaktu);
  pewaktu = null;
  iklan.value = null;
  setelBelakang(false);
  document.removeEventListener('keydown', tombol, true);
}

function tombol(e: KeyboardEvent) {
  if (!iklan.value) return;
  if (e.key === 'Escape') {
    e.preventDefault();
    tutup(true);
  }
  if (e.key === 'Tab' && kotak.value) {
    const fokus = kotak.value.querySelectorAll<HTMLElement>('a[href], button:not([disabled]), input, textarea');
    if (!fokus.length) return;
    const awal = fokus[0];
    const akhir = fokus[fokus.length - 1];
    if (e.shiftKey && document.activeElement === awal) { e.preventDefault(); akhir.focus(); }
    else if (!e.shiftKey && document.activeElement === akhir) { e.preventDefault(); awal.focus(); }
  }
}

function klik(jenis: 'klik' | 'klik_upgrade') {
  beacon(jenis);
}

async function mulai(baru: IklanPembuka) {
  berhenti();
  formProspek.value = false;
  pesanProspek.value = null;
  iklan.value = baru;
  selesaiTerkirim = false;
  sisa.value = Math.max(0, baru.lewatiSetelah);
  setelBelakang(true);
  document.addEventListener('keydown', tombol, true);
  beacon('tampil');

  const durasi = Math.max(1, baru.kampanye.durasi);
  let berjalan = 0;
  pewaktu = setInterval(() => {
    berjalan++;
    if (sisa.value > 0) sisa.value--;
    if (!selesaiTerkirim && berjalan >= durasi) { selesaiTerkirim = true; beacon('selesai'); }
  }, 1000);

  await nextTick();
  kotak.value?.querySelector<HTMLElement>('a[href], button:not([disabled])')?.focus();
}

watch(() => halaman.props.iklanPembuka as IklanPembuka | null | undefined, (baru) => {
  if (baru && baru.token !== iklan.value?.token) mulai(baru);
}, { immediate: true });

onBeforeUnmount(berhenti);
</script>

<template>
  <Teleport to="body">
    <div v-if="iklan" class="iklan-pembuka" role="dialog" aria-modal="true"
         aria-labelledby="iklan-judul" aria-describedby="iklan-isi">
      <div ref="kotak" class="iklan-kotak">
        <div class="iklan-kepala">
          <span class="iklan-label">{{ iklan.kampanye.pengiklan ? `Iklan · ${iklan.kampanye.pengiklan}` : 'Dari EQOHSEE' }}</span>
          <button type="button" class="iklan-lewati" :disabled="!bolehTutup" @click="tutup(true)">
            {{ bolehTutup ? 'Lewati ✕' : `Lewati dalam ${sisa}` }}
          </button>
        </div>

        <div class="iklan-isi" :class="{ 'iklan-isi-sponsor': iklan.kampanye.pengiklan }">
          <img v-if="iklan.kampanye.gambar" :src="iklan.kampanye.gambar" alt="" class="iklan-gambar" loading="eager">
          <p class="iklan-modul">Membuka {{ iklan.labelModul }}</p>
          <h2 id="iklan-judul" class="iklan-judul">{{ iklan.kampanye.judul }}</h2>
          <p v-if="iklan.kampanye.isi" id="iklan-isi" class="iklan-teks">{{ iklan.kampanye.isi }}</p>
          <div class="iklan-aksi-sponsor">
            <a v-if="iklan.kampanye.tautan && iklan.kampanye.ajakan" :href="iklan.kampanye.tautan"
               class="iklan-tautan" :target="iklan.kampanye.pengiklan ? '_blank' : undefined"
               :rel="iklan.kampanye.pengiklan ? 'noopener sponsored' : undefined"
               @click="klik(iklan.kampanye.pengiklan ? 'klik' : 'klik_upgrade')">{{ iklan.kampanye.ajakan }} →</a>
            <button v-if="iklan.kampanye.prospek && !formProspek && !pesanProspek" type="button" class="iklan-minta"
                    @click="bukaProspek">Minta penawaran</button>
            <a v-if="!iklan.kampanye.pengiklan && sponsorMonetag" :href="sponsorMonetag" target="_blank"
               rel="sponsored noopener" class="iklan-minta">Penawaran sponsor ↗</a>
          </div>
          <p v-if="pesanProspek" class="iklan-terkirim" role="status">{{ pesanProspek }}</p>
        </div>

        <form v-if="formProspek" class="iklan-form" @submit.prevent="kirimFormProspek">
          <p class="iklan-form-judul">Minta penawaran dari {{ iklan.kampanye.pengiklan }}</p>
          <div class="iklan-form-grid">
            <label>Nama<input v-model="prospek.nama" type="text" required maxlength="150" autocomplete="name"></label>
            <label>Perusahaan<input v-model="prospek.perusahaan" type="text" maxlength="150" autocomplete="organization"></label>
            <label>Surel<input v-model="prospek.surel" type="email" maxlength="150" autocomplete="email"></label>
            <label>Telepon/WA<input v-model="prospek.telepon" type="tel" maxlength="40" autocomplete="tel"></label>
          </div>
          <label><span>Kebutuhan <span class="iklan-opsional">(opsional)</span></span>
            <textarea v-model="prospek.pesan" rows="2" maxlength="1000" placeholder="mis. 40 set APD untuk site Morowali"></textarea>
          </label>
          <label class="iklan-setuju">
            <input v-model="prospek.setuju" type="checkbox">
            <span>Saya setuju kontak di atas diteruskan ke <strong>{{ iklan.kampanye.pengiklan }}</strong> untuk penawaran ini.</span>
          </label>
          <p v-for="(g, k) in galatProspek" :key="k" class="iklan-galat">{{ g }}</p>
          <button type="submit" class="iklan-tombol iklan-tombol-utama" :disabled="kirimProspek || !prospek.setuju">
            {{ kirimProspek ? 'Mengirim…' : 'Kirim permintaan' }}
          </button>
        </form>

        <!-- Ajakan menurut keadaan akun (Update 33): penawaran lanjut personal →
             uji coba (bila dapat dimulai; Silver 7 hari sejak Update 35) → Silver. -->
        <div class="iklan-ajakan">
          <template v-if="iklan.ajakan.penawaran">
            <a :href="iklan.ajakan.penawaran.tautan" class="iklan-tombol iklan-tombol-utama" @click="klik('klik_upgrade')">
              Lanjutkan {{ iklan.ajakan.penawaran.paket }} — hemat {{ iklan.ajakan.penawaran.label }} · {{ iklan.ajakan.penawaran.sisaHari }} hari lagi
            </a>
            <a :href="iklan.ajakan.penawaran.tautanGold" class="iklan-tombol" @click="klik('klik_upgrade')">
              Naik ke Gold — hemat {{ iklan.ajakan.penawaran.label }}
            </a>
          </template>
          <template v-else-if="iklan.ajakan.ujiCoba">
            <a :href="iklan.ajakan.ujiCoba" class="iklan-tombol iklan-tombol-utama" @click="klik('klik_upgrade')">
              Coba {{ hak?.ujiCoba?.nama ?? 'Silver' }} gratis {{ hak?.ujiCoba?.hari ?? 7 }} hari — tanpa iklan
            </a>
            <a :href="iklan.ajakan.silver" class="iklan-tombol" @click="klik('klik_upgrade')">
              Hilangkan iklan — mulai Silver Rp149rb/bln
            </a>
          </template>
          <template v-else>
            <a :href="iklan.ajakan.silver" class="iklan-tombol iklan-tombol-utama" @click="klik('klik_upgrade')">
              Hilangkan iklan — mulai Silver Rp149rb/bln
            </a>
            <a :href="iklan.ajakan.harga" class="iklan-tombol" @click="klik('klik_upgrade')">
              Bandingkan paket
            </a>
          </template>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<style scoped>
.iklan-pembuka {
  position: fixed; inset: 0; z-index: 90;
  display: grid; place-items: center; padding: 16px;
  background: rgba(7, 36, 32, 0.72);
  backdrop-filter: blur(3px);
}
.iklan-kotak {
  width: min(560px, 100%); max-height: calc(100dvh - 32px); overflow: auto;
  border-radius: 22px; background: #fff; color: #072420;
  box-shadow: 0 30px 80px -20px rgba(0, 0, 0, 0.45);
}
.iklan-kepala { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 18px 0; }
.iklan-label { font-size: 10.5px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: #5b6b66; }
.iklan-lewati {
  font-size: 12px; font-weight: 700; padding: 7px 12px; border-radius: 999px;
  background: #F3F5F2; color: #072420; border: 1px solid #E5E9E4;
}
.iklan-lewati:disabled { color: #8a9692; cursor: default; }
.iklan-isi {
  margin: 14px 18px 0; padding: 26px 22px; border-radius: 18px; color: #fff;
  background: linear-gradient(135deg, #0B2E29 0%, #13806B 70%, #A9CF5E 140%);
}
.iklan-modul { font-size: 11px; font-weight: 600; opacity: .7; }
.iklan-judul { font-size: 24px; line-height: 1.2; font-weight: 800; margin-top: 8px; }
.iklan-teks { font-size: 13.5px; line-height: 1.6; margin-top: 10px; opacity: .88; }
.iklan-tautan { display: inline-block; margin-top: 16px; font-size: 13px; font-weight: 700; color: #A9CF5E; }
.iklan-ajakan { display: grid; gap: 8px; padding: 16px 18px 18px; }
.iklan-tombol {
  display: block; text-align: center; font-size: 13px; font-weight: 700; padding: 11px 14px;
  border-radius: 12px; border: 1px solid #13806B; color: #0F5C52; background: #fff;
}
.iklan-tombol-utama { background: #13806B; color: #fff; }
.iklan-tombol:focus-visible, .iklan-lewati:focus-visible, .iklan-tautan:focus-visible, .iklan-minta:focus-visible { outline: 3px solid #A9CF5E; outline-offset: 2px; }
.iklan-isi-sponsor { background: linear-gradient(135deg, #072420 0%, #123A34 100%); }
.iklan-gambar { display: block; width: 100%; max-height: 220px; object-fit: contain; border-radius: 12px; background: rgba(255,255,255,.06); margin-bottom: 14px; }
.iklan-aksi-sponsor { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 16px; margin-top: 16px; }
.iklan-aksi-sponsor .iklan-tautan { margin-top: 0; }
.iklan-minta { font-size: 12.5px; font-weight: 700; padding: 8px 14px; border-radius: 999px; background: #A9CF5E; color: #072420; }
.iklan-terkirim { margin-top: 12px; font-size: 12.5px; font-weight: 600; color: #A9CF5E; }
.iklan-form { display: grid; gap: 10px; margin: 14px 18px 0; padding: 16px; border-radius: 16px; border: 1px solid #E5E9E4; background: #F9FAF8; font-size: 12px; color: #33433f; }
.iklan-form-judul { font-size: 13px; font-weight: 800; color: #072420; }
.iklan-form-grid { display: grid; gap: 10px; }
@media (min-width: 520px) { .iklan-form-grid { grid-template-columns: 1fr 1fr; } }
.iklan-form label { display: grid; gap: 4px; font-weight: 600; }
.iklan-form input[type='text'], .iklan-form input[type='email'], .iklan-form input[type='tel'], .iklan-form textarea {
  width: 100%; border: 1px solid #D5DBD6; border-radius: 10px; padding: 8px 10px; font-size: 12.5px; font-weight: 500; background: #fff; color: #072420;
}
.iklan-opsional { font-weight: 400; color: #8a9692; }
.iklan-setuju { display: flex !important; grid-template-columns: none; align-items: flex-start; gap: 8px !important; font-weight: 500 !important; }
.iklan-setuju input { margin-top: 2px; accent-color: #13806B; }
.iklan-galat { color: #B42318; font-weight: 600; }
@media (min-width: 640px) { .iklan-ajakan { grid-template-columns: 1fr 1fr; } }
</style>
