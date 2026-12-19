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
  singkatan: string; direktur: string; pimpinan_ohse: string; jumlah_pekerja: string;
  status_perusahaan: string; sk_izin: string; wiup: string; legalitas: string; kegiatan: string; penerapan: string;
  satuan_produksi: string; produksi: Array<{ periode: string; jumlah: string }>; pekerja: Array<{ jabatan: string; jumlah: string }>;
  peralatan: Array<{ jenis: string; tipe: string; produktivitas: string; jumlah: string }>;
  area: string[]; distribusi: string; tempat: string; tanggal: string;
}

/** Berkas sah (port DBEST): pindaian Laporan & lampiran yang sudah ditandatangani dan dicap. */
interface BerkasSah {
  kunci: string; label: string; wajib: boolean;
  berkas: { nama: string; ukuran: number; waktu: string; oleh: string; pdf: boolean; url: string } | null;
}

/** Gambar laporan (port DBEST): bisnis proses, struktur organisasi, struktur KKP — bernomor urut laporan. */
interface GambarLaporan {
  kunci: string; nomor: number; nama: string; judul: string; pengantar: string; letak: string;
  lebar: number; tinggi: number; ukuran: number; waktu: string; oleh: string; buram: boolean; url: string;
}
interface KetGambar { judul: string; pengantar: string; letak: string }

const props = defineProps<{
  audit: RingkasAudit;
  isian: Isian;
  bawaan: { penerapan: string; distribusi: string; singkatan: string; pimpinan: string; jumlahPekerja: string };
  sah: BerkasSah[];
  sahMaksMb: number;
  gambar: {
    daftar: GambarLaporan[];
    letak: Record<string, string>;
    contoh: Record<string, { label: string; judul: string; pengantar: string }>;
    maks: number;
    maksMb: number;
    bawaan: string;
  };
  otomatis: { periode: string; alamatSite: string; jumlahPekerja: string; tim: number; praktik: number; temuan: number; dinilai: number; berlaku: number };
  versiSimpan: string;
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

const jasa = computed(() => props.audit.perusahaan.kodeKategori === 'pjp');

/* Berkas sah — unggah langsung saat berkas dipilih; ganti menimpa berkas lama. */
const sahKurang = computed(() => props.sah.filter((d) => d.wajib && !d.berkas));
const sahProses = ref<string | null>(null);
const sahGalat = ref('');
function unggahSah(d: BerkasSah, e: Event) {
  const input = e.target as HTMLInputElement;
  const f = input.files?.[0];
  input.value = '';
  if (!f) return;
  sahGalat.value = '';
  if (f.size > props.sahMaksMb * 1024 * 1024) { sahGalat.value = `Pindaian paling besar ${props.sahMaksMb} MB.`; return; }
  sahProses.value = d.kunci;
  router.post(`/smkp/${props.audit.id}/berkas-sah/${d.kunci}`, { berkas: f }, {
    forceFormData: true, preserveScroll: true,
    onError: (er) => { sahGalat.value = Object.values(er)[0] ?? 'Berkas gagal diunggah.'; },
    onFinish: () => { sahProses.value = null; },
  });
}
async function hapusSah(d: BerkasSah) {
  if (!await tanya({ judul: 'Hapus berkas bertanda tangan?', pesan: `${d.label} yang sudah diunggah akan dihapus.`, labelAksi: 'Hapus', nada: 'bahaya' })) return;
  sahProses.value = d.kunci;
  router.delete(`/smkp/${props.audit.id}/berkas-sah/${d.kunci}`, { preserveScroll: true, onFinish: () => { sahProses.value = null; } });
}
/*
 * Gambar laporan. Tindakan memakai preserveState: isian laporan yang sedang
 * diketik (belum tersimpan otomatis) tidak ikut hilang saat halaman dimuat ulang.
 */
const gambarProses = ref<string | null>(null);
const gambarGalat = ref('');
const gambarBaru = useForm<{ berkas: File | null } & KetGambar>({ berkas: null, judul: '', pengantar: '', letak: props.gambar.bawaan });
const gambarBerkas = ref<HTMLInputElement | null>(null);
function pilihGambar(e: Event) {
  const f = (e.target as HTMLInputElement).files?.[0] ?? null;
  gambarBaru.clearErrors('berkas');
  if (f && f.size > props.gambar.maksMb * 1024 * 1024) {
    gambarBaru.setError('berkas', `Gambar paling besar ${props.gambar.maksMb} MB.`);
    (e.target as HTMLInputElement).value = '';
    gambarBaru.berkas = null;
    return;
  }
  gambarBaru.berkas = f;
}
// Contoh hanya menimpa kolom yang kosong atau yang masih berisi contoh lain.
const dariContoh = (v: string, k: 'judul' | 'pengantar') => !v.trim() || Object.values(props.gambar.contoh).some((c) => c[k] === v);
function pakaiContoh(c: { judul: string; pengantar: string }) {
  if (dariContoh(gambarBaru.judul, 'judul')) gambarBaru.judul = c.judul;
  if (dariContoh(gambarBaru.pengantar, 'pengantar')) gambarBaru.pengantar = c.pengantar;
}
function unggahGambar() {
  if (!gambarBaru.berkas) { gambarBaru.setError('berkas', 'Pilih berkas gambar (JPG atau PNG).'); return; }
  gambarGalat.value = '';
  gambarBaru.post(`/smkp/${props.audit.id}/gambar-laporan`, {
    forceFormData: true, preserveScroll: true, preserveState: true,
    onSuccess: () => {
      gambarBaru.reset();
      if (gambarBerkas.value) gambarBerkas.value.value = '';
    },
  });
}

// Keterangan tiap gambar yang sedang disunting; disegarkan dari server kecuali sedang diubah pengguna.
const ketGambar = reactive<Record<string, KetGambar>>({});
const ketServer: Record<string, KetGambar> = {};
const sama = (a: KetGambar, b: KetGambar) => a.judul === b.judul && a.pengantar === b.pengantar && a.letak === b.letak;
watch(() => props.gambar.daftar, (daftar) => {
  for (const g of daftar) {
    const server = { judul: g.judul, pengantar: g.pengantar, letak: g.letak };
    const kini = ketGambar[g.kunci];
    if (!kini || !ketServer[g.kunci] || sama(kini, ketServer[g.kunci])) ketGambar[g.kunci] = { ...server };
    ketServer[g.kunci] = server;
  }
}, { immediate: true });
const ketBerubah = (g: GambarLaporan) => !!ketGambar[g.kunci] && !sama(ketGambar[g.kunci], { judul: g.judul, pengantar: g.pengantar, letak: g.letak });
const galatGambar = (er: Record<string, string>) => { gambarGalat.value = Object.values(er)[0] ?? 'Gambar gagal diproses.'; };
function simpanKetGambar(g: GambarLaporan) {
  gambarGalat.value = '';
  gambarProses.value = g.kunci;
  router.patch(`/smkp/${props.audit.id}/gambar-laporan/${g.kunci}`, { ...ketGambar[g.kunci] }, {
    preserveScroll: true, preserveState: true, onError: galatGambar, onFinish: () => { gambarProses.value = null; },
  });
}
// Naik/turun hanya di antara gambar pada letak yang sama (nomor gambar ikut berubah).
const tetangga = (i: number, arah: -1 | 1) => props.gambar.daftar[i + arah]?.letak === props.gambar.daftar[i].letak;
function geserGambar(g: GambarLaporan, arah: 'naik' | 'turun') {
  gambarProses.value = g.kunci;
  router.post(`/smkp/${props.audit.id}/gambar-laporan/${g.kunci}/geser`, { arah }, {
    preserveScroll: true, preserveState: true, onError: galatGambar, onFinish: () => { gambarProses.value = null; },
  });
}
async function hapusGambar(g: GambarLaporan) {
  if (!await tanya({ judul: `Hapus Gambar ${g.nomor}?`, pesan: `${g.judul || g.nama} dihapus dari Laporan Audit; nomor gambar sesudahnya bergeser.`, labelAksi: 'Hapus', nada: 'bahaya' })) return;
  gambarProses.value = g.kunci;
  router.delete(`/smkp/${props.audit.id}/gambar-laporan/${g.kunci}`, {
    preserveScroll: true, preserveState: true, onFinish: () => { gambarProses.value = null; },
  });
}

function ukuran(b: number) {
  return b >= 1048576 ? `${(b / 1048576).toFixed(1).replace('.', ',')} MB` : `${Math.max(1, Math.round(b / 1024))} KB`;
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
            <div>
              <label class="label" for="l-singkat">Sebutan singkat</label>
              <input id="l-singkat" v-model="form.singkatan" class="input" maxlength="60" :placeholder="bawaan.singkatan">
              <p class="bantu">Dipakai sejak bab 1, mis. “PT ABC”. Kosong = {{ bawaan.singkatan }}.</p>
            </div>
            <div><label class="label" for="l-direktur">Direktur</label><input id="l-direktur" v-model="form.direktur" class="input" maxlength="150"></div>
            <div><label class="label" for="l-ohse">Pimpinan OHSE</label><input id="l-ohse" v-model="form.pimpinan_ohse" class="input" maxlength="150"></div>
            <div>
              <label class="label" for="l-pekerja">Jumlah pekerja</label>
              <input id="l-pekerja" v-model="form.jumlah_pekerja" class="input" maxlength="150" :placeholder="bawaan.jumlahPekerja || 'mis. 65 (perusahaan) dan 2.326 (mitra kerja)'">
              <p class="bantu">Kosong = jumlah pekerja Tahap I{{ bawaan.jumlahPekerja ? ` (${bawaan.jumlahPekerja})` : '' }}.</p>
            </div>
            <div>
              <p class="label">{{ jasa ? 'PJO' : 'KTT' }}</p>
              <p class="py-2 text-[13px] text-navy-900">{{ bawaan.pimpinan || '—' }}</p>
              <p class="bantu">Dari pengesahan Rencana Audit.</p>
            </div>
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
          <h2 class="kartu-judul">{{ jasa ? 'Kegiatan Perusahaan' : 'Kegiatan Operasional Tambang' }}</h2>
          <p class="kartu-sub">Laporan bagian 2.2: kegiatan, jumlah produksi, pekerja, dan peralatan (tabel “Data Sarana, Prasarana, Instalasi dan Peralatan Pertambangan”).</p>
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
          <p class="kartu-sub">Laporan bagian 2.3 — dicetak untuk perusahaan jasa, atau pemegang IUP bila pengantar diisi. Ringkasan per elemen disusun otomatis dari uraian tingkat nilai Kepdirjen 185 sesuai hasil Penilaian.</p>
          <div class="mt-5">
            <label class="label" for="l-penerapan">Pengantar <span class="font-normal text-slate-400">(opsional)</span></label>
            <textarea id="l-penerapan" v-model="form.penerapan" rows="4" class="input" maxlength="5000" :placeholder="bawaan.penerapan" />
            <p class="bantu">Kosong: memakai teks bawaan di atas.</p>
          </div>
        </section>

        <!-- 3 -->
        <section :class="bagian">
          <h2 class="kartu-judul">Lingkup Audit</h2>
          <p class="kartu-sub">Laporan bagian 3: area kegiatan yang menjadi objek audit. Kosong: memakai ruang lingkup Rencana Audit.
            Periode penilaian: <b>{{ otomatis.periode || audit.periode }}</b> (<Link :href="`/smkp/${audit.id}/tahap-1`" class="font-semibold text-navy-700 hover:underline">ubah di Tahap I</Link>).</p>
          <div class="mt-4 space-y-2">
            <div v-for="(_, i) in form.area" :key="i" class="flex items-center gap-1.5">
              <span class="block w-9 shrink-0 text-[11.5px] text-slate-400 tabular-nums">3.{{ i + 1 }}.</span>
              <input v-model="form.area[i]" class="input-kecil" maxlength="300" placeholder="mis. Area Front Penambangan" :aria-label="`Area ${i + 1}`">
              <button type="button" :class="hapus" :aria-label="`Hapus area ${i + 1}`" @click="form.area.splice(i, 1)"><Ikon nama="tutup" class="w-4 h-4" /></button>
            </div>
          </div>
          <button v-if="form.area.length < 40" type="button" class="mt-2 btn-garis btn-kecil" @click="form.area.push('')"><Ikon nama="tambah" class="w-4 h-4" /> Area</button>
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
              <p class="bantu">Satu penerima per baris. Dicetak hanya bila diisi (contoh penerima di atas).</p>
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

    <!-- Gambar laporan (port DBEST): bisnis proses, struktur organisasi, struktur KKP, peta, dokumentasi. -->
    <section id="l-gambar" class="mt-5 kartu p-5 sm:p-6">
      <h2 class="kartu-judul">Gambar Laporan</h2>
      <p class="kartu-sub">Bisnis proses, struktur organisasi, struktur Komite Keselamatan Pertambangan (KKP), peta area, atau dokumentasi.
        Dicetak selebar isi didahului kalimat pengantar dan label “Gambar n. Judul” di letak pilihannya; nomor gambar urut sepanjang laporan.
        JPG atau PNG, paling besar {{ gambar.maksMb }} MB, paling banyak {{ gambar.maks }} gambar.</p>
      <p v-if="gambarGalat" class="galat mt-3" role="alert">{{ gambarGalat }}</p>

      <ul v-if="gambar.daftar.length" class="mt-4 space-y-3">
        <li v-for="(g, i) in gambar.daftar" :key="g.kunci" class="rounded-xl border border-slate-200 p-3 sm:p-4">
          <div class="flex flex-col sm:flex-row gap-4">
            <a :href="g.url" target="_blank" rel="noopener" class="block shrink-0 w-full sm:w-44" :aria-label="`Buka Gambar ${g.nomor} ukuran penuh`">
              <img :src="g.url" alt="" loading="lazy" class="w-full h-36 sm:h-32 object-contain rounded-lg border border-slate-200 bg-slate-50">
            </a>
            <div class="min-w-0 flex-1">
              <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                <b class="text-[13px] text-navy-900">Gambar {{ g.nomor }}.</b>
                <span class="text-[12px] text-slate-500">{{ gambar.letak[g.letak] ?? g.letak }}</span>
                <span v-if="g.buram" class="rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-800">Resolusi rendah ({{ g.lebar }} px) — bisa tampak buram saat dicetak</span>
              </div>
              <div v-if="bisaSunting && ketGambar[g.kunci]" class="mt-3 grid sm:grid-cols-2 gap-3">
                <div>
                  <label class="label" :for="`g-judul-${g.kunci}`">Judul</label>
                  <input :id="`g-judul-${g.kunci}`" v-model="ketGambar[g.kunci].judul" class="input-kecil" maxlength="200">
                </div>
                <div>
                  <label class="label" :for="`g-letak-${g.kunci}`">Letak di laporan</label>
                  <select :id="`g-letak-${g.kunci}`" v-model="ketGambar[g.kunci].letak" class="input-kecil">
                    <option v-for="(l, k) in gambar.letak" :key="k" :value="k">{{ l }}</option>
                  </select>
                </div>
                <div class="sm:col-span-2">
                  <label class="label" :for="`g-pengantar-${g.kunci}`">Kalimat pengantar</label>
                  <textarea :id="`g-pengantar-${g.kunci}`" v-model="ketGambar[g.kunci].pengantar" rows="2" class="input-kecil" maxlength="600" />
                </div>
              </div>
              <template v-else>
                <p v-if="g.judul" class="mt-2 text-[12.5px] text-navy-900">{{ g.judul }}</p>
                <p v-if="g.pengantar" class="mt-1 text-[12.5px] text-slate-600">{{ g.pengantar }}</p>
              </template>
              <p class="bantu">{{ g.nama }} · {{ g.lebar }}×{{ g.tinggi }} px · {{ ukuran(g.ukuran) }} · {{ g.waktu }}{{ g.oleh ? ` · ${g.oleh}` : '' }}</p>
              <div v-if="bisaSunting" class="mt-2 flex flex-wrap items-center gap-2">
                <button type="button" class="btn-garis btn-kecil" :disabled="!ketBerubah(g) || !!gambarProses" @click="simpanKetGambar(g)">
                  <Ikon nama="simpan" class="w-4 h-4" /> {{ gambarProses === g.kunci ? 'Menyimpan…' : 'Simpan' }}
                </button>
                <button type="button" class="btn-garis btn-kecil" :disabled="!tetangga(i, -1) || !!gambarProses" :aria-label="`Naikkan urutan Gambar ${g.nomor}`" @click="geserGambar(g, 'naik')">▲</button>
                <button type="button" class="btn-garis btn-kecil" :disabled="!tetangga(i, 1) || !!gambarProses" :aria-label="`Turunkan urutan Gambar ${g.nomor}`" @click="geserGambar(g, 'turun')">▼</button>
                <button type="button" :class="hapus" :disabled="!!gambarProses" :aria-label="`Hapus Gambar ${g.nomor}`" @click="hapusGambar(g)"><Ikon nama="hapus" class="w-4 h-4" /></button>
              </div>
            </div>
          </div>
        </li>
      </ul>
      <p v-else class="mt-4 text-[12.5px] text-slate-400">Belum ada gambar di laporan.</p>

      <form v-if="bisaSunting && gambar.daftar.length < gambar.maks" class="mt-5 rounded-xl border border-dashed border-slate-300 p-4" @submit.prevent="unggahGambar">
        <div class="flex flex-wrap items-center gap-2">
          <p class="mr-auto text-[13px] font-semibold text-navy-900">Tambah gambar</p>
          <span class="text-[11.5px] text-slate-400">Isi contoh:</span>
          <button v-for="(c, k) in gambar.contoh" :key="k" type="button" class="btn-garis btn-kecil" @click="pakaiContoh(c)">{{ c.label }}</button>
        </div>
        <div class="mt-3 grid sm:grid-cols-2 gap-3">
          <div class="sm:col-span-2">
            <label class="label" for="g-berkas">Berkas gambar (JPG/PNG)</label>
            <input id="g-berkas" ref="gambarBerkas" type="file" accept=".jpg,.jpeg,.png,image/jpeg,image/png" class="input" @change="pilihGambar">
            <p v-if="gambarBaru.errors.berkas" class="galat mt-1">{{ gambarBaru.errors.berkas }}</p>
            <p class="bantu">Bagan bertulisan kecil sebaiknya selebar 1.600 px atau lebih agar tetap tajam saat dicetak.</p>
          </div>
          <div>
            <label class="label" for="g-judul">Judul</label>
            <input id="g-judul" v-model="gambarBaru.judul" class="input" maxlength="200" placeholder="mis. Struktur Organisasi PT ABC">
            <p v-if="gambarBaru.errors.judul" class="galat mt-1">{{ gambarBaru.errors.judul }}</p>
          </div>
          <div>
            <label class="label" for="g-letak">Letak di laporan</label>
            <select id="g-letak" v-model="gambarBaru.letak" class="input">
              <option v-for="(l, k) in gambar.letak" :key="k" :value="k">{{ l }}</option>
            </select>
          </div>
          <div class="sm:col-span-2">
            <label class="label" for="g-pengantar">Kalimat pengantar <span class="font-normal text-slate-400">(opsional)</span></label>
            <textarea id="g-pengantar" v-model="gambarBaru.pengantar" rows="2" class="input" maxlength="600" />
            <p v-if="gambarBaru.errors.pengantar" class="galat mt-1">{{ gambarBaru.errors.pengantar }}</p>
          </div>
        </div>
        <button class="mt-3 btn-utama btn-kecil" :disabled="gambarBaru.processing">
          <Ikon nama="unggah" class="w-4 h-4" /> {{ gambarBaru.processing ? 'Mengunggah…' : 'Unggah gambar' }}
        </button>
      </form>
      <p v-else-if="bisaSunting" class="mt-4 text-[12.5px] text-slate-500">Sudah {{ gambar.maks }} gambar — hapus gambar yang tidak dipakai untuk menambah yang baru.</p>
    </section>

    <!-- Berkas sah: pindaian laporan & lampiran yang sudah ditandatangani dan dicap (port DBEST). -->
    <section id="l-sah" class="mt-5 kartu p-5 sm:p-6">
      <h2 class="kartu-judul">Berkas Sah (laporan bertanda tangan)</h2>
      <p class="kartu-sub">Setelah Laporan Audit dan lampirannya ditandatangani (digital atau basah) dan dicap, unggah pindaiannya di sini sebagai arsip pengesahan.
        <b>Laporan Audit wajib diunggah</b> sebelum audit dinyatakan selesai. PDF, JPG, atau PNG, paling besar {{ sahMaksMb }} MB per berkas.</p>
      <div v-if="sahKurang.length" class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-[12.5px] text-amber-800" role="status">
        <b>Belum disahkan.</b> Laporan Audit bertanda tangan &amp; cap belum diunggah; audit belum dapat dinyatakan selesai.
      </div>
      <p v-if="sahGalat" class="galat mt-3" role="alert">{{ sahGalat }}</p>
      <div class="mt-4 gulir-x scrollbar-tipis">
        <table class="w-full min-w-[640px] text-[12.5px]">
          <thead><tr :class="kepala"><th class="py-2 pr-2">Dokumen</th><th class="py-2 px-2 w-[42%]">Berkas bertanda tangan</th><th class="w-48" /></tr></thead>
          <tbody>
            <tr v-for="d in sah" :key="d.kunci" class="border-t border-slate-100 align-top">
              <td class="py-2.5 pr-2 text-navy-900">{{ d.label }}<b v-if="d.wajib" class="ml-1 text-[11px] text-rose-700">· wajib</b></td>
              <td class="py-2.5 px-2">
                <template v-if="d.berkas">
                  <a :href="d.berkas.url" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 font-semibold text-navy-700 hover:underline break-all">
                    <Ikon nama="file-check" class="w-4 h-4 shrink-0" /> {{ d.berkas.nama }}</a>
                  <p class="bantu">{{ d.berkas.waktu }}{{ d.berkas.oleh ? ` · ${d.berkas.oleh}` : '' }} · {{ ukuran(d.berkas.ukuran) }}</p>
                </template>
                <span v-else class="text-slate-400">Belum diunggah</span>
              </td>
              <td class="py-2 text-right whitespace-nowrap">
                <template v-if="bisaSunting">
                  <label class="btn-garis btn-kecil cursor-pointer" :class="sahProses ? 'opacity-60 pointer-events-none' : ''">
                    <Ikon nama="unggah" class="w-4 h-4" /> {{ sahProses === d.kunci ? 'Memproses…' : (d.berkas ? 'Ganti' : 'Unggah') }}
                    <input type="file" class="sr-only" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                           :aria-label="`Unggah ${d.label} bertanda tangan`" @change="unggahSah(d, $event)">
                  </label>
                  <button v-if="d.berkas" type="button" :class="hapus" class="ml-1 align-middle" :disabled="!!sahProses"
                          :aria-label="`Hapus ${d.label} bertanda tangan`" @click="hapusSah(d)"><Ikon nama="hapus" class="w-4 h-4" /></button>
                </template>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
    <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
  </div>
</template>
