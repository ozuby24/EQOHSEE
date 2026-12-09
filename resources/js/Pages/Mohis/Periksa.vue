<script setup lang="ts">
/*
  Input pemeriksaan — satu MCU satu pekerja.

  Nilai diketik SEPERTI di lembar hasil, lengkap dengan satuannya:
  gula darah 5,4 mmol/L tidak perlu dihitung dulu menjadi mg/dL. Server
  menyimpan angka aslinya, membakukannya, lalu menghitung seluruh skor
  — RAHMA, CKD-EPI, FIB-4, STOP-BANG, ESS, spirometri, audiometri — dan
  membuat tugas tindak lanjut bila prioritasnya menuntut.

  Observasi yang dikosongkan tidak dikirim; skor yang datanya kurang
  ditandai "tidak dihitung", tidak pernah ditebak.
*/
import { computed, reactive, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import IsianObservasi from '../../Components/Mohis/IsianObservasi.vue';
import { alamat, angkaIsian, hariIni, type KamusObservasi } from './bantu';
import './mohis.css';

type Pekerja = { id: number; kode: string; nama: string; jk: string | null; departemen: string | null; jabatan: string | null; kritis: boolean; lahir: boolean };

const props = propHalaman();
const kamus = computed<KamusObservasi[]>(() => props.kamus ?? []);
const pekerja = computed<Pekerja[]>(() => props.pekerja ?? []);
const u = (jalur: string) => alamat(jalur, props.perusahaan);

/* ── isian ── */
const daftarJenis = computed<string[]>(() => props.jenis ?? []);
const f = reactive<{ pekerja_id: number | null; tanggal: string; jenis: string; klinik: string; usia: string }>({
  pekerja_id: typeof props.pilih === 'number' ? props.pilih : null, tanggal: hariIni(), jenis: '', klinik: '', usia: '',
});
f.jenis = daftarJenis.value.includes('Berkala') ? 'Berkala' : (daftarJenis.value[0] ?? '');
const obs = reactive<Record<string, { nilai: string; satuan: string }>>({});
for (const k of kamus.value) obs[k.kode] = { nilai: '', satuan: k.satuan?.[0] ?? '' };

const galat = ref<Record<string, string>>({});
const sibuk = ref(false);
/** Galat server `observasi.KODE.nilai` → per kode, untuk formulir observasi. */
const galatObs = computed(() => Object.fromEntries(Object.entries(galat.value)
  .map(([k, v]) => [k.match(/^observasi\.([A-Z0-9_]+)\.nilai$/)?.[1] ?? '', v]).filter(([k]) => k)));
const galatUmum = computed(() => Object.entries(galat.value).filter(([k]) => !/^observasi\.[A-Z0-9_]+\.nilai$/.test(k)));

/* ── pemilih pekerja ── */
const cari = ref('');
const terpilih = computed(() => pekerja.value.find(p => p.id === f.pekerja_id) ?? null);
const calon = computed(() => {
  const c = cari.value.trim().toLowerCase();
  if (!c) return [];

  return pekerja.value.filter(p => `${p.kode} ${p.nama} ${p.departemen ?? ''}`.toLowerCase().includes(c)).slice(0, 8);
});
function pilihPekerja(p: Pekerja) {
  f.pekerja_id = p.id;
  cari.value = '';
}

const jumlahTerisi = computed(() => kamus.value.filter(k => (obs[k.kode]?.nilai ?? '').trim() !== '').length);
const tdSalah = computed(() => {
  const s = angkaIsian(obs.TD_SIS?.nilai);
  const d = angkaIsian(obs.TD_DIA?.nilai);

  return s !== null && d !== null && d >= s;
});

/* ── kirim ── */
const bolehKirim = computed(() => !!f.pekerja_id && !!f.tanggal && !!f.jenis && jumlahTerisi.value > 0 && !tdSalah.value && !sibuk.value);
function kirim() {
  if (!bolehKirim.value) return;
  const isian: Record<string, { nilai: string; satuan: string | null }> = {};
  for (const k of kamus.value) {
    const o = obs[k.kode];
    if (o && o.nilai.trim() !== '') isian[k.kode] = { nilai: o.nilai.trim(), satuan: k.opsi ? null : (o.satuan || null) };
  }
  router.post(u('/mohis/pemeriksaan'), {
    pekerja_id: f.pekerja_id, tanggal: f.tanggal, jenis: f.jenis, klinik: f.klinik.trim() || null,
    usia: f.usia === '' ? null : Number(f.usia), observasi: isian,
  }, {
    preserveScroll: true, preserveState: true,
    onStart: () => { sibuk.value = true; },
    onFinish: () => { sibuk.value = false; },
    onError: (e: Record<string, string>) => { galat.value = e; },
    onSuccess: () => { galat.value = {}; },
  });
}
function kosongkan() {
  for (const k of kamus.value) obs[k.kode] = { nilai: '', satuan: k.satuan?.[0] ?? '' };
  galat.value = {};
}
</script>

<template>
  <Head title="MOHIS — Input Pemeriksaan" />
  <form class="mh-hal space-y-4" novalidate @submit.prevent="kirim">
    <section class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <p class="mh-kepala-panel">MOHIS · Klinis</p>
        <h1 class="text-[20px] font-black text-cam-ink leading-tight">Input Pemeriksaan</h1>
        <p class="text-[12px] text-stone-500">Ketik nilai seperti di lembar hasil beserta satuannya. Skor dihitung otomatis setelah disimpan.</p>
      </div>
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" kosong="Semua perusahaan" />
    </section>

    <div v-if="galatUmum.length" class="mh-catatan bahaya" role="alert">
      <p v-for="[k, v] in galatUmum" :key="k">{{ v }}</p>
    </div>

    <section class="grid gap-4 xl:grid-cols-[340px_minmax(0,1fr)] items-start">
      <div class="space-y-4 xl:sticky xl:top-4">
        <Kartu judul="Pekerja & pemeriksaan" ikon="user-check" warna="toska">
          <div class="space-y-3">
            <div v-if="terpilih" class="mh-pekerja">
              <div class="min-w-0">
                <p class="font-extrabold text-cam-ink truncate">{{ terpilih.nama }}</p>
                <p class="text-[11px] text-stone-500"><span class="mh-kode">{{ terpilih.kode }}</span> · {{ terpilih.jk ?? '—' }} · {{ terpilih.departemen ?? '—' }}</p>
                <p class="text-[11px] text-stone-500">{{ terpilih.jabatan ?? '—' }}<template v-if="terpilih.kritis"> · <span class="mh-pita polos mh-ungu">safety-critical</span></template></p>
              </div>
              <button type="button" class="eq-btn-mini" @click="f.pekerja_id = null">Ganti</button>
            </div>
            <div v-else class="relative">
              <label class="mh-label">Cari pekerja
                <input v-model="cari" type="search" class="mh-isian" :class="{ salah: galat.pekerja_id }" placeholder="Nama, NRP, atau departemen" autocomplete="off">
              </label>
              <ul v-if="calon.length" class="mh-calon" role="listbox">
                <li v-for="p in calon" :key="p.id">
                  <button type="button" role="option" :aria-selected="false" @click="pilihPekerja(p)">
                    <b>{{ p.nama }}</b><small><span class="mh-kode">{{ p.kode }}</span> · {{ p.departemen ?? '—' }}</small>
                  </button>
                </li>
              </ul>
              <p v-else-if="cari.trim()" class="mh-petunjuk mt-1">Tidak ada pekerja aktif yang cocok.</p>
              <span v-if="galat.pekerja_id" class="mh-galat">{{ galat.pekerja_id }}</span>
            </div>

            <div class="grid grid-cols-2 gap-3">
              <label class="mh-label">Tanggal
                <input v-model="f.tanggal" type="date" class="mh-isian" :class="{ salah: galat.tanggal }" :max="hariIni()" required>
              </label>
              <label class="mh-label">Jenis
                <select v-model="f.jenis" class="mh-isian" :class="{ salah: galat.jenis }">
                  <option v-for="j in daftarJenis" :key="j" :value="j">{{ j }}</option>
                </select>
              </label>
            </div>
            <span v-if="galat.tanggal" class="mh-galat block">{{ galat.tanggal }}</span>
            <label class="mh-label">Klinik / provider
              <input v-model="f.klinik" type="text" class="mh-isian" maxlength="150" placeholder="Mis. Klinik site">
            </label>
            <label class="mh-label">Usia saat diperiksa
              <input v-model="f.usia" type="number" min="15" max="80" step="1" class="mh-isian" :class="{ salah: galat.usia }" placeholder="tahun">
              <span v-if="terpilih && !terpilih.lahir" class="mh-petunjuk text-amber-700">Tanggal lahir pekerja kosong — isi usia agar JCS dapat dihitung.</span>
              <span v-else class="mh-petunjuk">Kosongkan bila tanggal lahir tercatat; usia dihitung dari sana.</span>
              <span v-if="galat.usia" class="mh-galat">{{ galat.usia }}</span>
            </label>
          </div>
        </Kartu>

        <div class="mh-kirim">
          <p class="text-[12px] font-bold text-stone-600"><b class="num text-cam-ink text-[16px]">{{ jumlahTerisi }}</b> observasi terisi</p>
          <div class="flex gap-2">
            <button type="button" class="eq-btn-lain" :disabled="!jumlahTerisi" @click="kosongkan">Kosongkan</button>
            <button type="submit" class="eq-btn-utama" :disabled="!bolehKirim">{{ sibuk ? 'Menyimpan…' : 'Simpan & hitung skor' }}</button>
          </div>
          <p v-if="!f.pekerja_id" class="mh-petunjuk w-full">Pilih pekerja lebih dulu.</p>
          <p v-else-if="tdSalah" class="mh-galat w-full">Diastolik harus lebih rendah daripada sistolik.</p>
          <Link v-if="terpilih" :href="u(`/mohis/pekerja/${terpilih.id}`)" class="mh-tautan text-[11.5px] w-full">Buka profil {{ terpilih.nama }}</Link>
        </div>
      </div>

      <div class="min-w-0">
        <IsianObservasi :kamus="kamus" :obs="obs" :galat="galatObs" />
      </div>
    </section>
  </form>
</template>

<style scoped>
.mh-pekerja { display: flex; align-items: flex-start; justify-content: space-between; gap: 10px; padding: 10px 12px; border-radius: 12px; background: #F2F9F8; border: 1px solid #CFE7E3; }
.mh-calon { position: absolute; z-index: 30; left: 0; right: 0; top: 100%; margin-top: 4px; background: #fff; border: 1px solid #E7E5E4; border-radius: 12px; box-shadow: 0 12px 28px -14px rgba(16, 38, 46, .45); overflow: hidden; }
.mh-calon button { width: 100%; text-align: left; padding: 8px 12px; display: flex; flex-direction: column; min-height: 40px; }
.mh-calon button:hover, .mh-calon button:focus-visible { background: #F3FAF9; outline: none; }
.mh-calon b { font-size: 12.5px; font-weight: 800; color: #10262E; }
.mh-calon small { font-size: 11px; color: #78716C; }
.mh-kirim { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding: 14px 16px; border-radius: 16px; background: #fff; border: 1px solid #E7E5E4; }

:root[data-tema="gelap"] .mh-pekerja { background: #132225; border-color: #1E3A3D; }
:root[data-tema="gelap"] .mh-calon { background: #18252A; border-color: #2E3F45; }
:root[data-tema="gelap"] .mh-calon button:hover, :root[data-tema="gelap"] .mh-calon button:focus-visible { background: #1F2F35; }
:root[data-tema="gelap"] .mh-calon b { color: #E8EDEF; }
:root[data-tema="gelap"] .mh-calon small { color: #93A3AA; }
:root[data-tema="gelap"] .mh-kirim { background: #141F23; border-color: #26363C; }
</style>
