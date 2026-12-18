<script setup lang="ts">
/**
 * Isian Laporan Audit (format Kepdirjen 185.K/37.04/DJB/2019) untuk bagian
 * yang tidak dapat diturunkan dari data audit. Bagian lain — tim auditor,
 * gambaran penerapan per elemen, praktik terbaik, temuan, dan tingkat
 * pencapaian — tersusun otomatis di halaman cetak.
 */
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import KepalaAudit from '../../Components/Smkp/KepalaAudit.vue';
import Ikon from '../../Components/Smkp/Ikon.vue';
import StatusSimpan from '../../Components/Smkp/StatusSimpan.vue';
import { useAutosimpan } from '../../smkp/lib/autosimpan';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';
import type { RingkasAudit } from '../../smkp/types';

/* Penegasan memakai dialog EQOHSEE (useDialog), pengganti window.confirm Aurorasys:
   confirm() bawaan peramban dibungkam pada webview ponsel dan memulangkan false. */
const { dialog, tanya, batal, lanjut } = useDialog();

interface Isian {
  status_perusahaan: string; sk_izin: string; wiup: string; legalitas: string; kegiatan: string; penerapan: string;
  satuan_produksi: string; produksi: Array<{ periode: string; jumlah: string }>; pekerja: Array<{ jabatan: string; jumlah: string }>;
  peralatan: Array<{ jenis: string; tipe: string; produktivitas: string; jumlah: string }>;
  area: string[]; distribusi: string; tempat: string; tanggal: string;
}

interface GambarIsian {
  kunci: string; nama: string; ukuran: number; lebar: number; tinggi: number;
  judul: string; pengantar: string; letak: string; waktu: string; oleh: string; src: string;
}

const props = defineProps<{
  audit: RingkasAudit;
  isian: Isian;
  bawaan: { penerapan: string; distribusi: string };
  otomatis: { periode: string; alamatSite: string; jumlahPekerja: string; areaLingkup: string[]; tim: number; praktik: number; temuan: number; dinilai: number; berlaku: number };
  versiSimpan: string;
  gambar: {
    daftar: GambarIsian[]; letak: Record<string, string>; bawaan: string;
    contoh: Array<{ kunci: string; judul: string; pengantar: string }>; maks: number; maksMb: number;
  };
  bisaSunting: boolean;
}>();

/* Daftar kosong mendapat satu baris isian agar langsung dapat diketik; baris kosong dibuang server. */
const salin = JSON.parse(JSON.stringify(props.isian)) as Isian;
if (!salin.produksi.length) salin.produksi.push({ periode: '', jumlah: '' });
if (!salin.pekerja.length) salin.pekerja.push({ jabatan: '', jumlah: '' });
if (!salin.peralatan.length) salin.peralatan.push({ jenis: '', tipe: '', produktivitas: '', jumlah: '' });
if (!salin.area.length) salin.area.push('');
const form = useForm(salin);

/* Simpan otomatis (port DBEST): beberapa detik setelah berhenti mengetik. */
const simpanOto = useAutosimpan({
  form, url: `/smkp/${props.audit.id}/laporan`, versi: props.versiSimpan, aktif: () => props.bisaSunting,
});
watch(() => props.versiSimpan, (v) => simpanOto.sudahDisimpan(v));

const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
function isiBulan() {
  const ada = form.produksi.filter((r) => r.periode.trim() || r.jumlah.trim());
  form.produksi = BULAN.map((b) => ada.find((r) => r.periode.trim().toLowerCase() === b.toLowerCase()) ?? { periode: b, jumlah: '' });
}
const adaArea = computed(() => form.area.some((a) => a.trim() !== ''));
/* Tambahkan lokasi Ruang Lingkup yang belum tercantum, tanpa membuang isian yang sudah ada. */
function isiDariLingkup() {
  const ada = form.area.map((a) => a.trim()).filter((a) => a !== '');
  const kecil = new Set(ada.map((a) => a.toLowerCase()));
  const baru = props.otomatis.areaLingkup.filter((a) => !kecil.has(a.toLowerCase()));
  form.area = [...ada, ...baru].slice(0, 40);
  if (!form.area.length) form.area.push('');
}
const totalPekerja = computed(() => form.pekerja.reduce((n, r) => n + (Number(r.jumlah.replace(/\D/g, '')) || 0), 0));

function simpan() {
  form.post(`/smkp/${props.audit.id}/laporan`, { preserveScroll: true });
}

// Cetak & Word memakai isian tersimpan; perubahan yang belum disimpan hilang saat halaman ditinggalkan.
async function bukaHasil(e: MouseEvent) {
  if (!form.isDirty) return;
  e.preventDefault();
  const tujuan = (e.currentTarget as HTMLAnchorElement).href;
  if (await tanya({
    judul: 'Lanjutkan tanpa menyimpan?',
    pesan: 'Ada perubahan isian laporan yang belum disimpan dan tidak akan ikut ke dokumen. Tetap lanjutkan tanpa menyimpan?',
    labelAksi: 'Tetap lanjutkan',
  })) window.location.href = tujuan;
}

/* ---------- Gambar laporan (port DBEST #55) ---------- */
const urlGambar = `/smkp/${props.audit.id}/laporan/gambar`;
const segarGambar = { preserveScroll: true, preserveState: true, only: ['gambar', 'kilat'] };
/** Urutan cetak: per letak, lalu urutan unggahan; nomor gambar mengikuti urutan ini. */
const gambarUrut = computed(() => Object.keys(props.gambar.letak).flatMap((l) => props.gambar.daftar.filter((g) => g.letak === l)));
const kb = (b: number) => (b >= 1048576 ? `${(b / 1048576).toFixed(1).replace('.', ',')} MB` : `${Math.max(1, Math.round(b / 1024))} KB`);

const inputGambar = ref<HTMLInputElement | null>(null);
const unggahan = reactive({ berkas: null as File | null, judul: '', pengantar: '', letak: props.gambar.bawaan, galat: '', proses: false });
function pilihGambar(e: Event) {
  unggahan.berkas = (e.target as HTMLInputElement).files?.[0] ?? null;
  unggahan.galat = '';
}
function pakaiContoh(c: { judul: string; pengantar: string }) {
  unggahan.judul = c.judul;
  unggahan.pengantar = c.pengantar;
}
function unggahGambar() {
  if (!unggahan.berkas || unggahan.proses) return;
  unggahan.proses = true;
  router.post(urlGambar, { berkas: unggahan.berkas, judul: unggahan.judul, pengantar: unggahan.pengantar, letak: unggahan.letak }, {
    ...segarGambar, forceFormData: true,
    onSuccess: () => {
      Object.assign(unggahan, { berkas: null, judul: '', pengantar: '', galat: '' });
      if (inputGambar.value) inputGambar.value.value = '';
    },
    onError: (e) => { unggahan.galat = e.berkas ?? Object.values(e)[0] ?? 'Gambar belum tersimpan.'; },
    onFinish: () => { unggahan.proses = false; },
  });
}

const sunting = reactive<Record<string, { judul: string; pengantar: string; letak: string; galat: string }>>({});
function mulaiSunting(g: GambarIsian) {
  sunting[g.kunci] = { judul: g.judul, pengantar: g.pengantar, letak: g.letak, galat: '' };
}
function simpanGambar(kunci: string) {
  const d = sunting[kunci];
  if (!d) return;
  router.put(`${urlGambar}/${kunci}`, { judul: d.judul, pengantar: d.pengantar, letak: d.letak }, {
    ...segarGambar,
    onSuccess: () => { delete sunting[kunci]; },
    onError: (e) => { d.galat = Object.values(e)[0] ?? 'Keterangan gambar belum tersimpan.'; },
  });
}
function geserGambar(kunci: string, arah: 'naik' | 'turun') {
  router.post(`${urlGambar}/${kunci}/geser`, { arah }, segarGambar);
}
async function hapusGambar(g: GambarIsian, nomor: number) {
  if (!await tanya({
    judul: 'Hapus gambar?',
    pesan: `Gambar ${nomor}${g.judul ? ` (${g.judul})` : ''} akan dihapus dari Laporan Audit. Nomor gambar sesudahnya ikut bergeser.`,
    labelAksi: 'Hapus',
  })) return;
  router.delete(`${urlGambar}/${g.kunci}`, segarGambar);
}

const bagian = 'kartu p-5 sm:p-6';
const hapus = 'p-1.5 rounded-md text-slate-300 hover:text-rose-600 hover:bg-rose-50';
const kepala = 'text-left text-[10.5px] font-semibold uppercase tracking-[0.08em] text-slate-400';
</script>

<template>
  <div class="smkp-ui">
    <Head title="Laporan Audit" />
    <KepalaAudit :audit="audit" aktif="laporan" :bisa-sunting="bisaSunting" />

    <form class="grid xl:grid-cols-[1fr_300px] gap-5 items-start" @submit.prevent="simpan">
      <fieldset :disabled="!bisaSunting" class="space-y-5 min-w-0">
        <!-- 2.1 -->
        <section :class="bagian">
          <h2 class="kartu-judul">Domisili dan Legalitas</h2>
          <p class="kartu-sub">Laporan bagian 2.1. Alamat kantor pusat & site serta jenis perizinan diambil dari Tahap I.</p>
          <div class="mt-5 grid sm:grid-cols-3 gap-4">
            <div><label class="label" for="l-status">Status perusahaan</label><input id="l-status" v-model="form.status_perusahaan" class="input" maxlength="150" placeholder="mis. Penanaman Modal Dalam Negeri (PMDN)"></div>
            <div><label class="label" for="l-sk">Nomor SK perizinan</label><input id="l-sk" v-model="form.sk_izin" class="input" maxlength="200"></div>
            <div><label class="label" for="l-wiup">WIUP</label><input id="l-wiup" v-model="form.wiup" class="input tabular-nums" maxlength="100"></div>
            <div class="sm:col-span-3">
              <label class="label" for="l-legal">Uraian domisili & legalitas</label>
              <textarea id="l-legal" v-model="form.legalitas" rows="6" class="input" maxlength="10000"
                        placeholder="Badan usaha, lokasi, riwayat perizinan, luas wilayah, dokumen lingkungan (AMDAL), dan lainnya." />
              <p class="bantu">Pisahkan paragraf dengan satu baris kosong.</p>
            </div>
          </div>
        </section>

        <!-- 2.2 -->
        <section :class="bagian">
          <h2 class="kartu-judul">Kegiatan Pertambangan</h2>
          <p class="kartu-sub">Laporan bagian 2.2: kegiatan, jumlah produksi, pekerja, dan peralatan.</p>
          <div class="mt-5 space-y-5">
            <div>
              <label class="label" for="l-kegiatan">Uraian kegiatan pertambangan</label>
              <textarea id="l-kegiatan" v-model="form.kegiatan" rows="6" class="input" maxlength="10000"
                        placeholder="Kegiatan operasional: land clearing, pengupasan tanah penutup, pemboran & peledakan, pemuatan & pengangkutan, reklamasi, dan lainnya." />
            </div>

            <div>
              <div class="flex flex-wrap items-end justify-between gap-2">
                <p class="text-[13px] font-semibold text-navy-900">Jumlah produksi</p>
                <div class="flex items-end gap-2">
                  <div><label class="label" for="l-satuan">Satuan</label><input id="l-satuan" v-model="form.satuan_produksi" class="input-kecil w-44" maxlength="60" placeholder="Metrik Ton (MT)"></div>
                  <button type="button" class="btn-garis btn-kecil" @click="isiBulan"><Ikon nama="kalender" class="w-4 h-4" /> 12 bulan</button>
                </div>
              </div>
              <table class="mt-2 w-full text-[12.5px]">
                <thead><tr :class="kepala"><th class="py-2 pr-2">Periode</th><th class="py-2 px-2 w-48">Jumlah</th><th class="w-10" /></tr></thead>
                <tbody>
                  <tr v-for="(r, i) in form.produksi" :key="i" class="border-t border-slate-100">
                    <td class="py-1.5 pr-2"><input v-model="r.periode" class="input-kecil" maxlength="60" :aria-label="`Periode produksi ${i + 1}`"></td>
                    <td class="py-1.5 px-2"><input v-model="r.jumlah" class="input-kecil tabular-nums" maxlength="60" :aria-label="`Jumlah produksi ${i + 1}`"></td>
                    <td class="py-1.5 text-center"><button type="button" :class="hapus" aria-label="Hapus baris produksi" @click="form.produksi.splice(i, 1)"><Ikon nama="tutup" class="w-4 h-4" /></button></td>
                  </tr>
                </tbody>
              </table>
              <button v-if="form.produksi.length < 24" type="button" class="mt-2 btn-garis btn-kecil" @click="form.produksi.push({ periode: '', jumlah: '' })"><Ikon nama="tambah" class="w-4 h-4" /> Baris</button>
            </div>

            <div>
              <p class="text-[13px] font-semibold text-navy-900">Jumlah pekerja tambang <span class="font-normal text-slate-500">— total {{ totalPekerja }} orang</span></p>
              <table class="mt-2 w-full text-[12.5px]">
                <thead><tr :class="kepala"><th class="py-2 pr-2">Jabatan</th><th class="py-2 px-2 w-40">Jumlah (orang)</th><th class="w-10" /></tr></thead>
                <tbody>
                  <tr v-for="(r, i) in form.pekerja" :key="i" class="border-t border-slate-100">
                    <td class="py-1.5 pr-2"><input v-model="r.jabatan" class="input-kecil" maxlength="150" placeholder="mis. Pengawas" :aria-label="`Jabatan ${i + 1}`"></td>
                    <td class="py-1.5 px-2"><input v-model="r.jumlah" inputmode="numeric" class="input-kecil tabular-nums" maxlength="30" :aria-label="`Jumlah pekerja ${i + 1}`"></td>
                    <td class="py-1.5 text-center"><button type="button" :class="hapus" aria-label="Hapus baris pekerja" @click="form.pekerja.splice(i, 1)"><Ikon nama="tutup" class="w-4 h-4" /></button></td>
                  </tr>
                </tbody>
              </table>
              <button v-if="form.pekerja.length < 40" type="button" class="mt-2 btn-garis btn-kecil" @click="form.pekerja.push({ jabatan: '', jumlah: '' })"><Ikon nama="tambah" class="w-4 h-4" /> Jabatan</button>
              <p v-if="otomatis.jumlahPekerja" class="bantu">Tahap I mencatat {{ otomatis.jumlahPekerja }} pekerja auditi.</p>
            </div>

            <div>
              <p class="text-[13px] font-semibold text-navy-900">Peralatan tambang</p>
              <div class="mt-2 gulir-x scrollbar-tipis">
                <table class="w-full min-w-[620px] text-[12.5px]">
                  <thead><tr :class="kepala"><th class="py-2 pr-2">Jenis</th><th class="py-2 px-2">Tipe</th><th class="py-2 px-2 w-40">Produktivitas</th><th class="py-2 px-2 w-24">Jumlah</th><th class="w-10" /></tr></thead>
                  <tbody>
                    <tr v-for="(r, i) in form.peralatan" :key="i" class="border-t border-slate-100">
                      <td class="py-1.5 pr-2"><input v-model="r.jenis" class="input-kecil" maxlength="150" placeholder="Excavator" :aria-label="`Jenis peralatan ${i + 1}`"></td>
                      <td class="py-1.5 px-2"><input v-model="r.tipe" class="input-kecil" maxlength="150" placeholder="PC 500" :aria-label="`Tipe peralatan ${i + 1}`"></td>
                      <td class="py-1.5 px-2"><input v-model="r.produktivitas" class="input-kecil" maxlength="100" placeholder="395 Ton/Jam" :aria-label="`Produktivitas ${i + 1}`"></td>
                      <td class="py-1.5 px-2"><input v-model="r.jumlah" class="input-kecil tabular-nums" maxlength="30" :aria-label="`Jumlah alat ${i + 1}`"></td>
                      <td class="py-1.5 text-center"><button type="button" :class="hapus" aria-label="Hapus peralatan" @click="form.peralatan.splice(i, 1)"><Ikon nama="tutup" class="w-4 h-4" /></button></td>
                    </tr>
                  </tbody>
                </table>
              </div>
              <button v-if="form.peralatan.length < 80" type="button" class="mt-2 btn-garis btn-kecil" @click="form.peralatan.push({ jenis: '', tipe: '', produktivitas: '', jumlah: '' })"><Ikon nama="tambah" class="w-4 h-4" /> Peralatan</button>
            </div>
          </div>
        </section>

        <!-- 2.3 -->
        <section :class="bagian">
          <h2 class="kartu-judul">Gambaran Umum Penerapan SMKP Minerba</h2>
          <p class="kartu-sub">Laporan bagian 2.3. Ringkasan per elemen disusun otomatis dari uraian tingkat nilai Kepdirjen 185 sesuai hasil Penilaian.</p>
          <div class="mt-5">
            <label class="label" for="l-penerapan">Pengantar <span class="font-normal text-slate-400">(opsional)</span></label>
            <textarea id="l-penerapan" v-model="form.penerapan" rows="4" class="input" maxlength="5000" :placeholder="bawaan.penerapan" />
            <p class="bantu">Kosong: memakai teks bawaan di atas.</p>
          </div>
        </section>

        <!-- 3 -->
        <section :class="bagian">
          <h2 class="kartu-judul">Lingkup Audit</h2>
          <p class="kartu-sub">Laporan bagian 3: area kegiatan yang menjadi objek audit.
            Periode penilaian: <b>{{ otomatis.periode || audit.periode }}</b> (<Link :href="`/smkp/${audit.id}/tahap-1`" class="font-semibold text-navy-700 hover:underline">ubah di Tahap I</Link>).</p>
          <div class="mt-4 space-y-2">
            <div v-for="(_, i) in form.area" :key="i" class="flex items-center gap-1.5">
              <span class="block w-9 shrink-0 text-[11.5px] text-slate-400 tabular-nums">3.{{ i + 1 }}.</span>
              <input v-model="form.area[i]" class="input-kecil" maxlength="300" placeholder="mis. Area Front Penambangan" :aria-label="`Area ${i + 1}`">
              <button type="button" :class="hapus" :aria-label="`Hapus area ${i + 1}`" @click="form.area.splice(i, 1)"><Ikon nama="tutup" class="w-4 h-4" /></button>
            </div>
          </div>
          <p v-if="otomatis.areaLingkup.length && !adaArea" class="mt-3 text-[12px] text-slate-500">Bila dibiarkan kosong, laporan memakai lokasi dari Ruang Lingkup Rencana Audit: {{ otomatis.areaLingkup.join('; ') }}.</p>
          <div class="mt-2 flex flex-wrap gap-2">
            <button v-if="form.area.length < 40" type="button" class="btn-garis btn-kecil" @click="form.area.push('')"><Ikon nama="tambah" class="w-4 h-4" /> Area</button>
            <button v-if="otomatis.areaLingkup.length" type="button" class="btn-garis btn-kecil" @click="isiDariLingkup">Isi dari Ruang Lingkup</button>
          </div>
        </section>

        <!-- Gambar laporan -->
        <section id="l-gambar" :class="bagian">
          <h2 class="kartu-judul">Gambar Laporan</h2>
          <p class="kartu-sub">Bisnis proses, struktur organisasi, struktur KKP, atau peta area. Dicetak sebagai kalimat pengantar,
            "Gambar n. Judul", lalu gambar selebar isi di bagian laporan yang dipilih. Foto diputar sesuai kamera dan data lokasinya dibuang.</p>

          <ol v-if="gambarUrut.length" class="mt-4 space-y-3">
            <li v-for="(g, i) in gambarUrut" :key="g.kunci" class="flex flex-col gap-3 rounded-lg border border-slate-200 p-3 sm:flex-row">
              <a :href="g.src" target="_blank" rel="noopener" class="block shrink-0 sm:w-40">
                <img :src="g.src" :alt="g.judul || `Gambar ${i + 1}`" class="h-28 w-full rounded border border-slate-100 bg-slate-50 object-contain" loading="lazy">
              </a>
              <div v-if="sunting[g.kunci]" class="min-w-0 flex-1 space-y-2">
                <div class="grid gap-2 sm:grid-cols-[1fr_220px]">
                  <input v-model="sunting[g.kunci].judul" class="input-kecil" maxlength="200" placeholder="Judul gambar" :aria-label="`Judul gambar ${i + 1}`" @keydown.enter.prevent>
                  <select v-model="sunting[g.kunci].letak" class="input-kecil" :aria-label="`Letak gambar ${i + 1}`">
                    <option v-for="(label, k) in gambar.letak" :key="k" :value="k">{{ label }}</option>
                  </select>
                </div>
                <textarea v-model="sunting[g.kunci].pengantar" rows="2" class="input-kecil" maxlength="600" placeholder="Kalimat pengantar (boleh kosong)" :aria-label="`Pengantar gambar ${i + 1}`" />
                <p v-if="sunting[g.kunci].galat" class="galat">{{ sunting[g.kunci].galat }}</p>
                <div class="flex gap-2">
                  <button type="button" class="btn-utama btn-kecil" @click="simpanGambar(g.kunci)">Simpan</button>
                  <button type="button" class="btn-garis btn-kecil" @click="delete sunting[g.kunci]">Batal</button>
                </div>
              </div>
              <div v-else class="min-w-0 flex-1">
                <p class="text-[13px] font-semibold text-navy-900">Gambar {{ i + 1 }}.<template v-if="g.judul"> {{ g.judul }}</template><span v-else class="font-normal text-amber-700"> (belum berjudul)</span></p>
                <p v-if="g.pengantar" class="mt-1 text-[12.5px] text-slate-600">{{ g.pengantar }}</p>
                <p class="mt-1 text-[11.5px] text-slate-400">{{ gambar.letak[g.letak] }} · {{ g.lebar }} × {{ g.tinggi }} px · {{ kb(g.ukuran) }} · {{ g.oleh }}, {{ g.waktu }}</p>
                <div v-if="bisaSunting" class="mt-2 flex flex-wrap gap-1.5">
                  <button type="button" class="btn-garis btn-kecil" @click="mulaiSunting(g)">Ubah</button>
                  <button type="button" class="btn-garis btn-kecil" :aria-label="`Naikkan gambar ${i + 1}`" @click="geserGambar(g.kunci, 'naik')">Naik</button>
                  <button type="button" class="btn-garis btn-kecil" :aria-label="`Turunkan gambar ${i + 1}`" @click="geserGambar(g.kunci, 'turun')">Turun</button>
                  <button type="button" class="btn-garis btn-kecil text-rose-700" @click="hapusGambar(g, i + 1)">Hapus</button>
                </div>
              </div>
            </li>
          </ol>
          <p v-else class="mt-4 text-[12.5px] text-slate-500">Belum ada gambar.</p>

          <div v-if="bisaSunting && gambar.daftar.length < gambar.maks" class="mt-5 rounded-lg bg-slate-50 p-4 space-y-3">
            <p class="text-[13px] font-semibold text-navy-900">Tambah gambar</p>
            <div class="flex flex-wrap gap-1.5">
              <span class="text-[12px] text-slate-500 self-center">Contoh:</span>
              <button v-for="c in gambar.contoh" :key="c.kunci" type="button" class="btn-garis btn-kecil" @click="pakaiContoh(c)">{{ c.judul }}</button>
            </div>
            <div class="grid gap-3 sm:grid-cols-[1fr_220px]">
              <div><label class="label" for="g-judul">Judul</label><input id="g-judul" v-model="unggahan.judul" class="input" maxlength="200" @keydown.enter.prevent></div>
              <div>
                <label class="label" for="g-letak">Letak di laporan</label>
                <select id="g-letak" v-model="unggahan.letak" class="input">
                  <option v-for="(label, k) in gambar.letak" :key="k" :value="k">{{ label }}</option>
                </select>
              </div>
            </div>
            <div><label class="label" for="g-pengantar">Kalimat pengantar</label><textarea id="g-pengantar" v-model="unggahan.pengantar" rows="2" class="input" maxlength="600" /></div>
            <div class="flex flex-wrap items-center gap-3">
              <input id="g-berkas" ref="inputGambar" type="file" accept=".jpg,.jpeg,.png,image/jpeg,image/png" class="text-[12.5px]" @change="pilihGambar">
              <button type="button" class="btn-utama btn-kecil" :disabled="!unggahan.berkas || unggahan.proses" @click="unggahGambar">
                <Ikon nama="unggah" class="w-4 h-4" /> {{ unggahan.proses ? 'Mengunggah…' : 'Unggah gambar' }}
              </button>
            </div>
            <p class="bantu">JPG atau PNG, paling besar {{ gambar.maksMb }} MB, paling banyak {{ gambar.maks }} gambar. Bagan lebih tajam bila lebarnya minimal 1.200 px.</p>
            <p v-if="unggahan.galat" class="galat">{{ unggahan.galat }}</p>
          </div>
          <p v-else-if="bisaSunting" class="mt-4 text-[12px] text-slate-500">Sudah {{ gambar.maks }} gambar. Hapus gambar yang tidak dipakai untuk menambah yang baru.</p>
        </section>

        <!-- Penutup -->
        <section :class="bagian">
          <h2 class="kartu-judul">Penutup & Distribusi</h2>
          <p class="kartu-sub">Tempat dan tanggal laporan dibuat. Tanda tangan tim auditor dibubuhkan di halaman cetak.</p>
          <div class="mt-5 grid sm:grid-cols-2 gap-4">
            <div><label class="label" for="l-tempat">Tempat</label><input id="l-tempat" v-model="form.tempat" class="input" maxlength="100" placeholder="mis. Padang"></div>
            <div><label class="label" for="l-tanggal">Tanggal laporan</label><input id="l-tanggal" v-model="form.tanggal" type="date" class="input"></div>
            <div class="sm:col-span-2">
              <label class="label" for="l-distribusi">Distribusi laporan</label>
              <textarea id="l-distribusi" v-model="form.distribusi" rows="4" class="input" maxlength="3000" :placeholder="bawaan.distribusi" />
              <p class="bantu">Satu penerima per baris. Kosong: memakai daftar distribusi Kepdirjen 185 di atas.</p>
            </div>
          </div>
        </section>
      </fieldset>

      <aside class="xl:sticky xl:top-24 space-y-4">
        <div class="kartu p-5">
          <p class="text-[13px] font-bold text-navy-900">Tersusun otomatis</p>
          <ul class="mt-3 space-y-2 text-[12.5px] text-slate-600">
            <li class="flex items-start gap-2"><Ikon nama="users" class="mt-0.5 w-4 h-4 text-slate-400" /><span><b class="tabular-nums">{{ otomatis.tim }}</b> anggota tim auditor — <Link :href="`/smkp/${audit.id}/rencana#k-tugas`" class="text-navy-700 hover:underline">Rencana Audit</Link></span></li>
            <li class="flex items-start gap-2"><Ikon nama="clipboard-check" class="mt-0.5 w-4 h-4 text-slate-400" /><span><b class="tabular-nums">{{ otomatis.dinilai }}/{{ otomatis.berlaku }}</b> butir dinilai — gambaran penerapan & tingkat pencapaian</span></li>
            <li class="flex items-start gap-2"><Ikon nama="penghargaan" class="mt-0.5 w-4 h-4 text-slate-400" /><span><b class="tabular-nums">{{ otomatis.praktik }}</b> praktik terbaik — <Link :href="`/smkp/${audit.id}/kesesuaian-ofi`" class="text-navy-700 hover:underline">Kesesuaian &amp; OFI</Link></span></li>
            <li class="flex items-start gap-2"><Ikon nama="peringatan" class="mt-0.5 w-4 h-4 text-slate-400" /><span><b class="tabular-nums">{{ otomatis.temuan }}</b> ketidaksesuaian — <Link :href="`/smkp/${audit.id}/temuan`" class="text-navy-700 hover:underline">Temuan & CAR</Link></span></li>
          </ul>
          <a :href="`/smkp/${audit.id}/laporan`" class="mt-4 btn-garis btn-kecil w-full" @click="bukaHasil"><Ikon nama="cetak" class="w-4 h-4" /> Cetak Laporan Audit</a>
          <a :href="`/smkp/${audit.id}/laporan?unduh=word`" class="mt-2 btn-garis btn-kecil w-full" @click="bukaHasil"><Ikon nama="unduh" class="w-4 h-4" /> Unduh Word (.docx)</a>
        </div>
        <div v-if="bisaSunting" class="kartu p-5">
          <p class="text-[12.5px] text-slate-500" :class="form.isDirty ? 'text-amber-700 font-semibold' : ''">{{ form.isDirty ? 'Ada perubahan yang belum disimpan.' : 'Seluruh isian laporan tersimpan.' }}</p>
          <StatusSimpan :keadaan="simpanOto.keadaan.value" :teks="simpanOto.teks.value" :pulihan="simpanOto.pulihan.value" @pulihkan="simpanOto.pulihkan" @buang="simpanOto.buangPulihan" />
          <p v-if="Object.keys(form.errors).length" class="galat mt-2">{{ Object.values(form.errors)[0] }}</p>
          <button class="mt-3 btn-utama w-full" :disabled="form.processing || !form.isDirty"><Ikon nama="simpan" class="w-4 h-4" /> {{ form.processing ? 'Menyimpan…' : 'Simpan Isian Laporan' }}</button>
        </div>
      </aside>
    </form>
    <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
  </div>
</template>
