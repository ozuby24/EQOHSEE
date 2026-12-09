<script setup lang="ts">
/*
  Diagnosis Penyakit Akibat Kerja — daftar kasus.

  Tujuh langkah diagnosis PAK: diagnosis klinis, pajanan di tempat kerja,
  hubungan pajanan–penyakit, besarnya pajanan, faktor individu, pajanan
  di luar pekerjaan, lalu keputusan. Langkah 1–6 diisi tenaga kesehatan;
  langkah 7 hanya oleh dokter dan hanya sesudah langkah 1–6 lengkap.
  Kasus yang sudah ditetapkan tidak disunting diam-diam — dokter
  membukanya kembali dengan alasan tertulis.

  Status dan pencarian disaring server (daftar dibatasi 500 kasus);
  `?pekerja=` dari profil pekerja menyaring di peramban dan menyiapkan
  pekerjanya di formulir kasus baru.
*/
import { computed, reactive, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import BatangSegmen from '../../Components/Mohis/BatangSegmen.vue';
import { AKSEN, KATEGORI } from '../../Grafik/warna';
import { n, tgl } from '../../energi';
import { alamat, fokusPanel, hariIni } from './bantu';
import './mohis.css';

type Kasus = {
  id: number; nomor: string; tanggal: string | null; icd10: string | null; kelompok: string | null; langkah: number | null;
  keputusan: string | null; keputusan_label: string | null; status: 'draf' | 'dirujuk' | 'ditetapkan'; penetap: string | null;
  ditetapkan_pada: string | null; sinkron: string | null; sinkron_pesan: string | null;
  pekerja: { id: number | null; kode: string | null; nama: string | null; departemen: string | null; jabatan: string | null };
};
type Calon = { id: number; kode: string; nama: string; departemen: string | null };

const props = propHalaman();
const u = (jalur: string) => alamat(jalur, props.perusahaan);
const baris = computed<Kasus[]>(() => props.baris ?? []);
const hitung = computed<Record<string, number>>(() => props.hitung ?? { semua: 0 });
const thn = computed(() => props.tahunIni ?? { tahun: new Date().getFullYear(), pak: 0, bukan: 0, dirujuk: 0, draf: 0, kelompok: [] });
const labelStatus = computed<Record<string, string>>(() => props.labelStatus ?? {});
const pekerjaOpsi = computed<Calon[]>(() => props.pekerjaOpsi ?? []);
const bolehBuat = computed(() => !!props.hak?.periksa);

const PITA_STATUS: Record<string, string> = { draf: 'mh-abu', dirujuk: 'mh-biru', ditetapkan: 'mh-toska' };
const PITA_KEPUTUSAN: Record<string, string> = { CONFIRMED_PAK: 'mh-merah', NON_PAK: 'mh-hijau', REFERRED: 'mh-biru' };
const SINKRON: Record<string, { l: string; p: string }> = {
  terkirim: { l: 'Terkirim', p: 'mh-hijau' }, tertahan: { l: 'Tertahan', p: 'mh-emas' }, nonaktif: { l: 'Tidak dikirim', p: 'mh-abu' },
};

/* ── grafik tahun ini ── */
const segmenTahun = computed(() => [
  { kunci: 'pak', label: 'Ditetapkan PAK', n: thn.value.pak, warna: KATEGORI[0], ket: 'Langkah 1–7 lengkap; masuk register PAK OHSEC Statistik' },
  { kunci: 'bukan', label: 'Bukan PAK', n: thn.value.bukan, warna: KATEGORI[1], ket: 'Hubungan dengan pekerjaan tidak terbukti' },
  { kunci: 'dirujuk', label: 'Dirujuk', n: thn.value.dirujuk, warna: KATEGORI[2], ket: 'Menunggu spesialis okupasi; tercatat sebagai dugaan' },
  { kunci: 'draf', label: 'Draf', n: thn.value.draf, warna: '#A8A29E', ket: 'Langkah diagnosis masih berjalan' },
]);
const kelompok = computed<{ kelompok: string; n: number }[]>(() => thn.value.kelompok ?? []);
const maksKelompok = computed(() => Math.max(1, ...kelompok.value.map(k => k.n)));
const pisahKelompok = (k: string) => {
  const [rom, ...sisa] = k.split(' — ');

  return { rom, nama: sisa.join(' — ') || k };
};

/* ── penyaring ── */
const saring = computed(() => props.saring ?? { status: null, cari: null });
const q0 = typeof window === 'undefined' ? new URLSearchParams() : new URLSearchParams(window.location.search);
const pekerjaKueri = ref<number | null>(Number(q0.get('pekerja')) || null);
const cari = ref<string>(saring.value.cari ?? '');
function kueri(ubah: Record<string, string | null>) {
  const q: Record<string, string> = Object.fromEntries(new URLSearchParams(window.location.search));
  for (const [k, v] of Object.entries(ubah)) {
    if (v === null || v === '') delete q[k];
    else q[k] = v;
  }
  router.get(window.location.pathname, q, { preserveScroll: true, preserveState: true, replace: true });
}
function pilihStatus(s: string | null) {
  kueri({ status: s });
}
function cariKasus() {
  kueri({ cari: cari.value.trim() || null });
}
function lepasPekerja() {
  pekerjaKueri.value = null;
  kueri({ pekerja: null });
}
const tampil = computed(() => (pekerjaKueri.value ? baris.value.filter(b => b.pekerja.id === pekerjaKueri.value) : baris.value));
const namaPekerjaKueri = computed(() => {
  const id = pekerjaKueri.value;
  if (!id) return null;

  return pekerjaOpsi.value.find(p => p.id === id)?.nama ?? baris.value.find(b => b.pekerja.id === id)?.pekerja.nama ?? `#${id}`;
});

const TAB = computed(() => [
  { k: null, l: 'Semua', n: hitung.value.semua ?? 0 },
  ...Object.entries(labelStatus.value).map(([k, l]) => ({ k, l, n: hitung.value[k] ?? 0 })),
]);

/* ── kasus baru ── */
const panel = ref(false);
const f = reactive({ pekerja_id: null as number | null, tanggal: hariIni(), diagnosis: '', icd10: '', kelompok: '' });
const galat = ref<Record<string, string>>({});
const sibuk = ref(false);
const cariPekerja = ref('');
const terpilih = computed(() => pekerjaOpsi.value.find(p => p.id === f.pekerja_id) ?? null);
const calon = computed(() => {
  const c = cariPekerja.value.trim().toLowerCase();
  if (!c) return [];

  return pekerjaOpsi.value.filter(p => `${p.kode} ${p.nama} ${p.departemen ?? ''}`.toLowerCase().includes(c)).slice(0, 8);
});
const ICD = /^[A-Z][0-9]{2}(\.[0-9A-Z]{1,4})?$/;
const icdSalah = computed(() => !!f.icd10.trim() && !ICD.test(f.icd10.trim().toUpperCase()));
const bolehKirim = computed(() => !sibuk.value && !!f.pekerja_id && !!f.tanggal && f.diagnosis.trim().length >= 3 && !icdSalah.value);

const formPanel = ref<HTMLFormElement | null>(null);
function bukaBaru() {
  galat.value = {};
  Object.assign(f, { pekerja_id: pekerjaKueri.value && pekerjaOpsi.value.some(p => p.id === pekerjaKueri.value) ? pekerjaKueri.value : null,
    tanggal: hariIni(), diagnosis: '', icd10: '', kelompok: '' });
  cariPekerja.value = '';
  panel.value = true;
}
function tutupPanel() {
  if (!sibuk.value) panel.value = false;
}
fokusPanel(panel, formPanel, 'input, textarea');
function kirim() {
  if (!bolehKirim.value) return;
  router.post(u('/mohis/pak'), {
    pekerja_id: f.pekerja_id, tanggal: f.tanggal, diagnosis: f.diagnosis.trim(),
    icd10: f.icd10.trim().toUpperCase() || null, kelompok: f.kelompok || null,
  }, {
    preserveScroll: true,
    onStart: () => { sibuk.value = true; },
    onFinish: () => { sibuk.value = false; },
    onError: (e: Record<string, string>) => { galat.value = e; },
    onSuccess: () => { galat.value = {}; panel.value = false; },
  });
}
</script>

<template>
  <Head title="MOHIS — Diagnosis PAK" />
  <div class="mh-hal space-y-4">
    <section class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <p class="mh-kepala-panel">MOHIS · Kelayakan &amp; PAK</p>
        <h1 class="text-[20px] font-black text-cam-ink leading-tight">Diagnosis Penyakit Akibat Kerja</h1>
        <p class="text-[12px] text-stone-500">Tujuh langkah diagnosis PAK. Keputusan akhir hanya oleh dokter, sesudah langkah 1–6 lengkap.</p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <button v-if="bolehBuat" type="button" class="eq-btn-utama inline-flex items-center gap-1.5" @click="bukaBaru"><Ikon nama="plus" :ukuran="15" />Kasus baru</button>
        <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" kosong="Semua perusahaan" />
      </div>
    </section>

    <section class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
      <Kartu :judul="`Hasil diagnosis ${thn.tahun}`" ket="Kasus bertanggal tahun ini menurut status dan keputusannya." ikon="gavel" warna="ungu">
        <div class="pk-ringkas mb-4">
          <div><b class="num">{{ n(thn.pak, 0) }}</b><span>Ditetapkan PAK</span></div>
          <div><b class="num">{{ n(thn.bukan, 0) }}</b><span>Bukan PAK</span></div>
          <div><b class="num">{{ n(thn.dirujuk, 0) }}</b><span>Dirujuk</span></div>
          <div><b class="num">{{ n(thn.draf, 0) }}</b><span>Masih draf</span></div>
        </div>
        <BatangSegmen :segmen="segmenTahun" :ambang="0" satuan="kasus" />
      </Kartu>

      <Kartu :judul="`PAK ditetapkan per kelompok · ${thn.tahun}`" ket="Empat kelompok PAK menurut Perpres 7/2019." ikon="book-check" warna="toska">
        <p v-if="!thn.pak" class="mh-kosong">Belum ada kasus yang ditetapkan sebagai PAK tahun ini.</p>
        <ul v-else class="pk-kelompok">
          <li v-for="k in kelompok" :key="k.kelompok">
            <span class="pk-rom">{{ pisahKelompok(k.kelompok).rom }}</span>
            <span class="min-w-0">
              <span class="pk-nama">{{ pisahKelompok(k.kelompok).nama }}</span>
              <span class="pk-rel" role="img" :aria-label="`${k.kelompok}: ${k.n} kasus`"><i :style="{ width: k.n ? Math.max((k.n / maksKelompok) * 100, 3) + '%' : '0', background: AKSEN }" /></span>
            </span>
            <b class="num">{{ n(k.n, 0) }}</b>
          </li>
        </ul>
        <p class="mh-petunjuk mt-3">Kasus tanpa kelompok tidak masuk hitungan ini — lengkapi kelompoknya di rincian kasus.</p>
      </Kartu>
    </section>

    <section class="rounded-2xl bg-white border border-stone-100 shadow-card overflow-hidden">
      <div class="flex flex-wrap items-center justify-between gap-3 px-4 pt-4">
        <div class="mh-tab" role="tablist" aria-label="Status kasus">
          <button v-for="t in TAB" :key="t.k ?? 'semua'" type="button" role="tab" :aria-selected="saring.status === t.k" :class="{ aktif: saring.status === t.k }" @click="pilihStatus(t.k)">
            {{ t.l }}<span class="jml">{{ n(t.n, 0) }}</span>
          </button>
        </div>
        <form class="flex items-center gap-2" role="search" @submit.prevent="cariKasus">
          <input v-model="cari" type="search" class="mh-isian kecil w-[230px]" placeholder="Nomor kasus, NRP, atau nama" aria-label="Cari kasus" maxlength="60">
          <button type="submit" class="eq-btn-mini">Cari</button>
        </form>
      </div>

      <div v-if="pekerjaKueri || saring.cari" class="flex flex-wrap items-center gap-2 px-4 pt-3 text-[12px]">
        <span v-if="pekerjaKueri" class="pk-chip">Pekerja: <b>{{ namaPekerjaKueri }}</b>
          <button type="button" aria-label="Hapus saringan pekerja" @click="lepasPekerja">×</button>
        </span>
        <span v-if="saring.cari" class="pk-chip">Cari: <b>{{ saring.cari }}</b>
          <button type="button" aria-label="Hapus pencarian" @click="cari = ''; cariKasus()">×</button>
        </span>
      </div>

      <div class="overflow-x-auto mt-3">
        <table class="mh-tabel pk-tabel">
          <thead>
            <tr>
              <th scope="col">Kasus</th>
              <th scope="col">Pekerja</th>
              <th scope="col">Kelompok &amp; ICD-10</th>
              <th scope="col">Langkah</th>
              <th scope="col">Status</th>
              <th scope="col">OHSEC Statistik</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="k in tampil" :key="k.id">
              <td class="whitespace-nowrap">
                <Link :href="u(`/mohis/pak/${k.id}`)" class="mh-kode mh-sasaran font-extrabold text-cam-ink hover:underline">{{ k.nomor }}</Link>
                <span class="block text-[11px] text-stone-500 num">{{ tgl(k.tanggal) }}</span>
              </td>
              <td class="min-w-[190px]">
                <span class="font-bold text-cam-ink">{{ k.pekerja.nama ?? '—' }}</span>
                <span class="block text-[11px] text-stone-500"><span class="mh-kode">{{ k.pekerja.kode ?? '—' }}</span> · {{ k.pekerja.departemen ?? '—' }}</span>
              </td>
              <td class="max-w-[260px] text-[12px]">
                <span class="block">{{ k.kelompok ?? 'Kelompok belum dipilih' }}</span>
                <span v-if="k.icd10" class="mh-kode text-[11px]">{{ k.icd10 }}</span>
              </td>
              <td class="whitespace-nowrap">
                <span class="pk-langkah" role="img" :aria-label="`${Math.min(k.langkah ?? 0, 7)} dari 7 langkah`">
                  <i v-for="i in 7" :key="i" :class="{ isi: i <= (k.langkah ?? 0) }" />
                </span>
                <span class="block text-[10.5px] text-stone-500 mt-0.5">{{ Math.min(k.langkah ?? 0, 7) }}/7 langkah</span>
              </td>
              <td class="whitespace-nowrap">
                <span class="mh-pita polos" :class="PITA_STATUS[k.status] ?? 'mh-abu'">{{ labelStatus[k.status] ?? k.status }}</span>
                <span v-if="k.keputusan_label" class="mh-pita polos block mt-1" :class="PITA_KEPUTUSAN[k.keputusan ?? ''] ?? 'mh-abu'">{{ k.keputusan_label }}</span>
                <span v-if="k.penetap" class="block text-[10.5px] text-stone-500 mt-0.5">{{ k.penetap }}</span>
              </td>
              <td class="whitespace-nowrap">
                <span v-if="k.sinkron" class="mh-pita polos" :class="SINKRON[k.sinkron]?.p ?? 'mh-abu'" :title="k.sinkron_pesan ?? undefined">{{ SINKRON[k.sinkron]?.l ?? k.sinkron }}</span>
                <span v-else class="text-stone-500 text-[12px]">Belum dikirim</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-if="!tampil.length" class="m-4">
        <p class="mh-kosong">{{ hitung.semua ? 'Tidak ada kasus yang cocok dengan saringan ini.' : 'Belum ada kasus PAK.' }}</p>
        <p v-if="bolehBuat && pekerjaKueri" class="text-center mt-2"><button type="button" class="eq-btn-lain" @click="bukaBaru">Buka kasus baru untuk {{ namaPekerjaKueri }}</button></p>
      </div>
      <p v-if="baris.length >= 500" class="mh-petunjuk px-4 pb-4">Menampilkan 500 kasus terbaru — persempit dengan status atau pencarian.</p>
    </section>

    <!-- kasus baru -->
    <div v-if="panel" class="mh-latar" @click.self="tutupPanel" @keydown.esc="tutupPanel">
      <form ref="formPanel" class="mh-panel" role="dialog" aria-modal="true" aria-label="Buka kasus PAK baru" novalidate @submit.prevent="kirim">
        <div class="flex items-start justify-between gap-3 mb-4">
          <div>
            <p class="mh-kepala-panel">Kasus baru · langkah 1</p>
            <h2 class="text-[17px] font-black text-cam-ink">Diagnosis klinis</h2>
            <p class="text-[11.5px] text-stone-500">Nomor kasus dibuat otomatis. Langkah 2–6 dilengkapi di halaman kasus.</p>
          </div>
          <button type="button" class="mh-x" aria-label="Tutup" @click="tutupPanel">×</button>
        </div>

        <div class="space-y-3">
          <div v-if="terpilih" class="pk-pekerja">
            <div class="min-w-0">
              <p class="font-extrabold text-cam-ink truncate">{{ terpilih.nama }}</p>
              <p class="text-[11px] text-stone-500"><span class="mh-kode">{{ terpilih.kode }}</span> · {{ terpilih.departemen ?? '—' }}</p>
            </div>
            <button type="button" class="eq-btn-mini" @click="f.pekerja_id = null">Ganti</button>
          </div>
          <div v-else class="relative">
            <label class="mh-label">Pekerja
              <input v-model="cariPekerja" type="search" class="mh-isian" :class="{ salah: galat.pekerja_id }" placeholder="Nama, NRP, atau departemen" autocomplete="off">
            </label>
            <ul v-if="calon.length" class="pk-calon" role="listbox" aria-label="Pekerja yang cocok">
              <li v-for="p in calon" :key="p.id">
                <button type="button" role="option" :aria-selected="false" @click="f.pekerja_id = p.id; cariPekerja = ''">
                  <b>{{ p.nama }}</b><small><span class="mh-kode">{{ p.kode }}</span> · {{ p.departemen ?? '—' }}</small>
                </button>
              </li>
            </ul>
            <p v-else-if="cariPekerja.trim()" class="mh-petunjuk mt-1">Tidak ada pekerja aktif yang cocok.</p>
            <span v-if="galat.pekerja_id" class="mh-galat">{{ galat.pekerja_id }}</span>
          </div>

          <label class="mh-label">Tanggal kasus
            <input v-model="f.tanggal" type="date" class="mh-isian" :class="{ salah: galat.tanggal }" :max="hariIni()" min="1990-01-01" required>
            <span v-if="galat.tanggal" class="mh-galat">{{ galat.tanggal }}</span>
          </label>

          <label class="mh-label">Diagnosis klinis
            <textarea v-model="f.diagnosis" rows="3" maxlength="2000" class="mh-isian" :class="{ salah: galat.diagnosis }" required
                      placeholder="Mis. gangguan dengar sensorineural bilateral, takik 4 kHz" />
            <span class="mh-petunjuk">Disimpan terenkripsi; jejak audit tidak pernah memuat diagnosisnya.</span>
            <span v-if="galat.diagnosis" class="mh-galat">{{ galat.diagnosis }}</span>
          </label>

          <div class="grid gap-3 sm:grid-cols-[140px_minmax(0,1fr)]">
            <label class="mh-label">ICD-10 (opsional)
              <input v-model="f.icd10" type="text" maxlength="10" class="mh-isian mh-kode uppercase" :class="{ salah: galat.icd10 || icdSalah }" placeholder="H83.3" autocomplete="off">
            </label>
            <label class="mh-label">Kelompok PAK (opsional)
              <select v-model="f.kelompok" class="mh-isian" :class="{ salah: galat.kelompok }">
                <option value="">Belum dipilih</option>
                <option v-for="k in props.kelompokOpsi ?? []" :key="k" :value="k">{{ k }}</option>
              </select>
            </label>
          </div>
          <span v-if="galat.icd10" class="mh-galat block">{{ galat.icd10 }}</span>
          <span v-else-if="icdSalah" class="mh-galat block">Bentuk kode ICD-10 tidak dikenali — contoh: H83.3 atau J62.8.</span>
          <span v-if="galat.kelompok" class="mh-galat block">{{ galat.kelompok }}</span>
        </div>

        <div class="flex flex-wrap justify-end gap-2 mt-5">
          <button type="button" class="eq-btn-lain" :disabled="sibuk" @click="tutupPanel">Batal</button>
          <button type="submit" class="eq-btn-utama" :disabled="!bolehKirim">{{ sibuk ? 'Membuka…' : 'Buka kasus' }}</button>
        </div>
      </form>
    </div>
  </div>
</template>

<style scoped>
.pk-ringkas { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; }
.pk-ringkas div { border: 1px solid #ECEBE9; border-radius: 12px; padding: 8px 10px; }
.pk-ringkas b { display: block; font-size: 20px; font-weight: 900; color: #10262E; line-height: 1.15; }
.pk-ringkas span { font-size: 11px; font-weight: 700; color: #78716C; }
.pk-kelompok { display: grid; gap: 10px; }
.pk-kelompok li { display: grid; grid-template-columns: 30px minmax(0, 1fr) 36px; align-items: center; gap: 10px; }
.pk-rom { font-size: 12px; font-weight: 900; color: #0C6670; background: #E3F3F1; border-radius: 8px; text-align: center; padding: 4px 0; }
.pk-nama { display: block; font-size: 12px; font-weight: 700; color: #44403C; margin-bottom: 4px; }
.pk-rel { display: block; height: 10px; border-radius: 99px; background: #F1F0EE; overflow: hidden; }
.pk-rel i { display: block; height: 100%; border-radius: 99px; }
.pk-kelompok b { font-size: 13px; font-weight: 800; color: #10262E; text-align: right; }
.pk-tabel td { vertical-align: top; }
.pk-langkah { display: inline-flex; gap: 3px; }
.pk-langkah i { width: 12px; height: 6px; border-radius: 3px; background: #E7E5E4; display: block; }
.pk-langkah i.isi { background: #13806B; }
.pk-chip { display: inline-flex; align-items: center; gap: 6px; padding: 3px 4px 3px 10px; border-radius: 99px; background: #F2F9F8; border: 1px solid #CFE7E3; color: #10262E; }
.pk-chip button { width: 24px; height: 24px; border-radius: 99px; font-size: 16px; line-height: 1; color: #57534E; }
.pk-chip button:hover { background: #DDEFEC; }
.pk-pekerja { display: flex; align-items: flex-start; justify-content: space-between; gap: 10px; padding: 10px 12px; border-radius: 12px; background: #F2F9F8; border: 1px solid #CFE7E3; }
.pk-calon { position: absolute; z-index: 30; left: 0; right: 0; top: 100%; margin-top: 4px; background: #fff; border: 1px solid #E7E5E4; border-radius: 12px; box-shadow: 0 12px 28px -14px rgba(16, 38, 46, .45); overflow: hidden; }
.pk-calon button { width: 100%; text-align: left; padding: 8px 12px; display: flex; flex-direction: column; min-height: 40px; }
.pk-calon button:hover, .pk-calon button:focus-visible { background: #F3FAF9; outline: none; }
.pk-calon b { font-size: 12.5px; font-weight: 800; color: #10262E; }
.pk-calon small { font-size: 11px; color: #78716C; }
@media (max-width: 640px) {
  .pk-ringkas { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}

:root[data-tema="gelap"] .pk-ringkas div { border-color: #26363C; }
:root[data-tema="gelap"] .pk-ringkas b, :root[data-tema="gelap"] .pk-kelompok b { color: #E8EDEF; }
:root[data-tema="gelap"] .pk-ringkas span { color: #93A3AA; }
:root[data-tema="gelap"] .pk-rom { background: #10282B; color: #8DE0D2; }
:root[data-tema="gelap"] .pk-nama { color: #C8D3D7; }
:root[data-tema="gelap"] .pk-rel { background: #1F2B30; }
:root[data-tema="gelap"] .pk-langkah i { background: #2A383E; }
:root[data-tema="gelap"] .pk-langkah i.isi { background: #3FB89E; }
:root[data-tema="gelap"] .pk-chip { background: #132225; border-color: #1E3A3D; color: #E8EDEF; }
:root[data-tema="gelap"] .pk-chip button { color: #C8D3D7; }
:root[data-tema="gelap"] .pk-chip button:hover { background: #1F3438; }
:root[data-tema="gelap"] .pk-pekerja { background: #132225; border-color: #1E3A3D; }
:root[data-tema="gelap"] .pk-calon { background: #18252A; border-color: #2E3F45; }
:root[data-tema="gelap"] .pk-calon button:hover, :root[data-tema="gelap"] .pk-calon button:focus-visible { background: #1F2F35; }
:root[data-tema="gelap"] .pk-calon b { color: #E8EDEF; }
:root[data-tema="gelap"] .pk-calon small { color: #93A3AA; }
</style>
