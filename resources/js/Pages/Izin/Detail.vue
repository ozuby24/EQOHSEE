<script setup lang="ts">
/**
 * Berkas satu izin kerja (Update 67): kesiapan terbit, daftar periksa,
 * uji gas, isolasi energi (LOTO), pekerja masuk/keluar, dan izin lain
 * yang berbarengan di lokasi yang sama.
 *
 * Seluruh aturan dijaga server. Halaman ini menyebut alasannya lebih
 * dulu supaya orang melengkapi syaratnya, bukan mencari jalan lain.
 */
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Opsi { nilai: string; label: string }
interface Isolasi {
  id: number; urutan: number; peralatan: string; titik: string; jenisEnergi: string; labelEnergi: string;
  metode: string; labelMetode: string; gembok: string | null; tag: string | null; keadaan: string; labelKeadaan: string;
  dipasangOleh: string | null; dipasangPada: string | null; diverifikasiOleh: string | null; diverifikasiPada: string | null;
  dilepasOleh: string | null; dilepasPada: string | null; catatan: string | null;
}
interface Pekerja {
  id: number; nama: string; nomorInduk: string | null; perusahaan: string | null; peran: string; labelPeran: string;
  gembok: string | null; masuk: string | null; keluar: string | null; diDalam: boolean; menit: number | null;
}
interface Simultan { id: number; nomor: string; jenis: string; status: string; mulai: string; selesai: string; bentrok: boolean; alasan: string | null; url: string }

const props = defineProps<{
  izin: any;
  wewenang: { boleh: boolean; alasan: string | null; modeKetat: boolean };
  simultan: Simultan[];
  isolasi: Isolasi[];
  pekerja: Pekerja[];
  jeda: any[];
  perpanjangan: any[];
  serahTerima: any[];
  audit: any[];
  bolehLanjut: boolean;
  ambang: Record<string, any>;
  opsi: {
    energi: Opsi[]; metode: Opsi[]; peran: Opsi[]; batasUjiBawaan: number;
    alasanJeda: Opsi[]; butirAudit: Opsi[]; ambangAudit: number; perpanjanganMaksKali: number; perpanjanganMaksJam: number;
  };
  tautan: Record<string, string>;
}>();

const { dialog, tanya, minta, batal, lanjut } = useDialog();
const page = usePage();
const galat = computed(() => (page.props.errors || {}) as Record<string, string>);
const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const untuk = (pola: string, id: number) => pola.replace('__ID__', String(id));
const label = (v: string) => String(v || '').replaceAll('-', ' ').replace(/\b\w/g, (c) => c.toUpperCase());
const sibuk = reactive<Record<string, boolean>>({});

const i = computed(() => props.izin);
const diDalam = computed(() => props.pekerja.filter((p) => p.diDalam));
const riwayat = computed(() => props.pekerja.filter((p) => !p.diDalam));

/* ── keselamatan (draf) ── */
const aman = useForm({
  perlu_isolasi: Boolean(props.izin.perluIsolasi),
  penjaga_siaga: props.izin.penjagaSiaga ?? '',
  rencana_penyelamatan: props.izin.rencanaPenyelamatan ?? '',
});
function simpanAman() { aman.put(props.tautan.keselamatan, { preserveScroll: true }); }

/* ── isolasi ── */
const iso = useForm({ peralatan: '', titik: '', jenis_energi: 'listrik', metode: 'gembok-tag', nomor_gembok: '', nomor_tag: '', catatan: '' });
function tambahIsolasi() {
  iso.post(props.tautan.isolasiSimpan, { preserveScroll: true, onSuccess: () => iso.reset('peralatan', 'titik', 'nomor_gembok', 'nomor_tag', 'catatan') });
}
async function langkahIsolasi(x: Isolasi, aksi: 'pasang' | 'verifikasi' | 'lepas') {
  const judul = {
    pasang: `Catat gembok terpasang di ${x.peralatan}`,
    verifikasi: `Uji nol energi ${x.peralatan}`,
    lepas: `Lepas gembok ${x.peralatan}`,
  }[aksi];
  const pesan = {
    pasang: 'Nama orang yang memasang gembok dan tag.',
    verifikasi: 'Nama orang yang menguji nol energi (try-out). Harus orang lain dari pemasangnya.',
    lepas: 'Nama orang yang melepas gembok. Semua orang harus sudah keluar dari izin.',
  }[aksi];
  const oleh = await minta({ judul, label: 'Nama', pesan, labelAksi: 'Catat' });
  if (oleh === null) return;
  const pola = { pasang: props.tautan.isolasiPasang, verifikasi: props.tautan.isolasiVerifikasi, lepas: props.tautan.isolasiLepas }[aksi];
  sibuk['i' + x.id] = true;
  router.post(untuk(pola, x.id), { oleh }, { preserveScroll: true, onFinish: () => { sibuk['i' + x.id] = false; } });
}
async function hapusIsolasi(x: Isolasi) {
  if (!await tanya(`Hapus rencana titik isolasi ${x.peralatan}?`)) return;
  router.delete(untuk(props.tautan.isolasiHapus, x.id), { preserveScroll: true });
}
const warnaIsolasi: Record<string, string> = {
  rencana: 'bg-stone-100 text-stone-600', terpasang: 'bg-amber-100 text-amber-700',
  terverifikasi: 'bg-emerald-100 text-emerald-700', dilepas: 'bg-sky-100 text-sky-700',
};

/* ── pekerja ── */
const orang = useForm({ nama: '', nomor_induk: '', perusahaan: '', peran: 'pelaksana', gembok_pribadi: '' });
function catatMasuk() {
  orang.post(props.tautan.masuk, { preserveScroll: true, onSuccess: () => orang.reset('nama', 'nomor_induk', 'gembok_pribadi') });
}
async function catatKeluar(p: Pekerja) {
  if (!await tanya(`Catat ${p.nama} keluar dari izin?`)) return;
  sibuk['p' + p.id] = true;
  router.post(untuk(props.tautan.keluar, p.id), {}, { preserveScroll: true, onFinish: () => { sibuk['p' + p.id] = false; } });
}

/* ── daftar periksa dan gas ── */
function ubahPeriksa(p: any, nilai: boolean) {
  router.put(untuk(props.tautan.periksaUbah, p.id), { terpenuhi: nilai, keterangan: p.keterangan || '' }, { preserveScroll: true });
}
const gas = useForm({ waktu_uji: '', o2: '', lel: '', co: '', h2s: '', alat: '', petugas: '' });
function simpanGas() { gas.post(props.tautan.gasSimpan, { preserveScroll: true, onSuccess: () => gas.reset() }); }

/* ── alur ── */
function kirim(pola: string, isi: Record<string, unknown> = {}) {
  sibuk.alur = true;
  router.post(pola, isi as any, { preserveScroll: true, onFinish: () => { sibuk.alur = false; } });
}
async function terbitkan() {
  if (!await tanya(`Terbitkan izin ${i.value.nomor}? Pekerjaan boleh dimulai setelah ini.`)) return;
  kirim(props.tautan.terbitkan);
}
async function tolak() {
  const a = await minta({ judul: `Tolak izin ${i.value.nomor}?`, label: 'Alasan penolakan', jenis: 'panjang', min: 5, labelAksi: 'Tolak', nada: 'bahaya' });
  if (a === null) return;
  kirim(props.tautan.tolak, { alasan_tolak: a });
}
async function tutup() {
  const c = await minta({ judul: `Tutup izin ${i.value.nomor}?`, label: 'Catatan penutupan',
    pesan: 'Keadaan area, peralatan sudah diamankan, dan sebagainya.', jenis: 'panjang', min: 5, labelAksi: 'Tutup izin' });
  if (c === null) return;
  kirim(props.tautan.tutup, { catatan_penutupan: c });
}

/* ── penangguhan (stop work) ── */
const henti = reactive({ buka: false, alasan: 'perubahan-kondisi', keterangan: '' });
async function hentikan() {
  if (!await tanya({ judul: `Hentikan pekerjaan ${i.value.nomor}?`, pesan: 'Semua orang di dalam izin dicatat keluar. Hanya penerbit yang dapat melanjutkan.', labelAksi: 'Hentikan', nada: 'bahaya' })) return;
  kirim(props.tautan.hentikan, { alasan: henti.alasan, keterangan: henti.keterangan });
  henti.buka = false;
}
async function lanjutkan(j: any) {
  const c = await minta({ judul: `Lanjutkan izin ${i.value.nomor}?`, label: 'Catatan pemeriksaan ulang',
    pesan: i.value.perluUjiGas ? 'Pastikan uji gas sesudah penghentian sudah dicatat dan dalam ambang.' : 'Apa yang sudah diperiksa sebelum pekerjaan dilanjutkan.',
    jenis: 'panjang', min: 5, labelAksi: 'Lanjutkan' });
  if (c === null) return;
  kirim(untuk(props.tautan.lanjutkan, j.id), { catatan_lanjut: c });
}

/* ── perpanjangan ── */
const panjang = useForm({ selesai_baru: '', alasan: '' });
function ajukanPanjang() { panjang.post(props.tautan.perpanjang, { preserveScroll: true, onSuccess: () => panjang.reset() }); }
async function tinjauPanjang(x: any, keputusan: 'setuju' | 'tolak') {
  const c = await minta({ judul: keputusan === 'setuju' ? 'Setujui perpanjangan?' : 'Tolak perpanjangan?', label: 'Catatan',
    jenis: 'panjang', wajib: keputusan === 'tolak', labelAksi: keputusan === 'setuju' ? 'Setujui' : 'Tolak', nada: keputusan === 'tolak' ? 'bahaya' : 'utama' });
  if (c === null) return;
  kirim(untuk(props.tautan.tinjauPerpanjangan, x.id), { keputusan, catatan: c });
}

/* ── serah terima ── */
const serah = useForm({ dari_pengawas: props.izin.pengawas ?? '', ke_pengawas: '', keadaan_pekerjaan: '', bahaya_tersisa: '', isolasi_diperiksa: false });
function catatSerah() { serah.post(props.tautan.serahTerima, { preserveScroll: true, onSuccess: () => serah.reset('ke_pengawas', 'keadaan_pekerjaan', 'bahaya_tersisa', 'isolasi_diperiksa') }); }

/* ── audit lapangan ── */
const auditBuka = reactive({ buka: false });
const auditForm = useForm<{ auditor: string; temuan: string; hentikan: boolean; jawaban: Record<string, string> }>({
  auditor: '', temuan: '', hentikan: false,
  jawaban: Object.fromEntries(props.opsi.butirAudit.map((b) => [b.nilai, 'ya'])),
});
const skorAudit = computed(() => {
  const v = Object.values(auditForm.jawaban).filter((j) => j !== 'na');
  return v.length ? Math.round((v.filter((j) => j === 'ya').length / v.length) * 100) : 100;
});
function simpanAudit() {
  auditForm.post(props.tautan.auditSimpan, { preserveScroll: true, onSuccess: () => { auditBuka.buka = false; auditForm.reset(); } });
}

/* ── langkah kesiapan ── */
const langkah = computed(() => {
  const x = i.value;
  const daftar = [
    { label: 'Daftar periksa wajib', ok: x.wajibKurang === 0, ket: x.wajibKurang ? `${x.wajibKurang} belum terpenuhi` : 'lengkap' },
  ];
  if (x.perluUjiGas) daftar.push({ label: 'Uji gas segar dan dalam ambang', ok: x.ujiSegar && (x.gas?.[0]?.lulus ?? false), ket: x.gas?.length ? (x.ujiSegar ? (x.gas[0].lulus ? 'dalam ambang' : 'di luar ambang') : 'basi') : 'belum diukur' });
  if (x.perluIsolasi) daftar.push({ label: 'Isolasi energi terverifikasi', ok: x.isolasiJumlah > 0 && x.isolasiBelumVerifikasi === 0, ket: x.isolasiJumlah ? `${x.isolasiJumlah - x.isolasiBelumVerifikasi}/${x.isolasiJumlah} titik` : 'belum ada titik' });
  if (x.perluPenjaga) daftar.push({ label: 'Petugas jaga & rencana penyelamatan', ok: Boolean(x.penjagaSiaga && x.rencanaPenyelamatan), ket: x.penjagaSiaga || 'belum ditunjuk' });
  if (props.wewenang.modeKetat) daftar.push({ label: 'Wewenang penerbit Anda', ok: props.wewenang.boleh, ket: props.wewenang.boleh ? 'berlaku' : (props.wewenang.alasan || '') });
  return daftar;
});
const warnaStatus: Record<string, string> = {
  draf: 'bg-stone-100 text-stone-600', diajukan: 'bg-amber-100 text-amber-700',
  disetujui: 'bg-emerald-100 text-emerald-700', ditolak: 'bg-red-100 text-red-700',
};
</script>

<template>
  <Head :title="`Izin ${i.nomor}`" />

  <div class="space-y-5">
    <section class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <span class="flex flex-wrap gap-4">
          <Link :href="tautan.daftar" class="text-[11.5px] font-bold text-cam-orange-dark hover:underline">← Daftar izin</Link>
          <a :href="tautan.lembar" target="_blank" rel="noopener" class="text-[11.5px] font-bold text-cam-orange-dark hover:underline">Cetak lembar izin (QR)</a>
          <a v-if="tautan.cek" :href="tautan.cek" target="_blank" rel="noopener" class="text-[11.5px] font-bold text-stone-500 hover:underline">Halaman cek publik</a>
        </span>
        <h1 class="mt-1 text-[20px] font-extrabold text-cam-ink">{{ i.nomor }} · {{ label(i.jenis) }}</h1>
        <p class="text-[12px] text-stone-500">{{ i.lokasi }} · {{ i.mulai }} sampai {{ i.selesai }}</p>
        <p class="mt-1 text-[12.5px] text-stone-700 max-w-2xl">{{ i.uraian }}</p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <span class="rounded-full px-3 py-1 text-[11px] font-bold" :class="warnaStatus[i.status]">{{ i.statusLabel }}</span>
        <span v-if="i.ditutup" class="rounded-full px-3 py-1 text-[11px] font-bold bg-stone-800 text-white">Ditutup</span>
        <span v-else-if="i.ditangguhkan" class="rounded-full px-3 py-1 text-[11px] font-bold bg-red-700 text-white">Dihentikan</span>
        <span v-else-if="i.sedangBerlaku" class="rounded-full px-3 py-1 text-[11px] font-bold bg-emerald-600 text-white">Sedang berlaku</span>
        <span v-else-if="i.lewatBelumDitutup" class="rounded-full px-3 py-1 text-[11px] font-bold bg-red-600 text-white">Lewat waktu</span>
      </div>
    </section>

    <p v-if="galat.alur" class="rounded-xl bg-red-50 border border-red-100 px-4 py-2.5 text-[12px] text-red-700">{{ galat.alur }}</p>
    <p v-if="galat.jeda" class="rounded-xl bg-red-50 border border-red-100 px-4 py-2.5 text-[12px] text-red-700">{{ galat.jeda }}</p>

    <section v-if="i.jedaBerjalan" class="rounded-2xl p-5 text-white shadow-card" style="background: linear-gradient(135deg, #7f1d1d, #b91c1c)">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <p class="text-[10.5px] font-bold uppercase tracking-wide text-white/70">Pekerjaan dihentikan</p>
          <p class="text-[15px] font-bold">{{ i.jedaBerjalan.labelAlasan }}</p>
          <p class="text-[12px] text-white/85">Sejak {{ i.jedaBerjalan.mulai }} oleh {{ i.jedaBerjalan.olehHenti || '—' }} · {{ i.jedaBerjalan.menit }} menit
            <template v-if="i.jedaBerjalan.orangDikeluarkan"> · {{ i.jedaBerjalan.orangDikeluarkan }} orang dikeluarkan</template></p>
          <p v-if="i.jedaBerjalan.keterangan" class="mt-1 text-[12px]">{{ i.jedaBerjalan.keterangan }}</p>
        </div>
        <button v-if="bolehLanjut" type="button" class="rounded-full bg-white px-4 py-2 text-[12px] font-bold text-red-700" :disabled="sibuk.alur"
                @click="lanjutkan(i.jedaBerjalan)">Lanjutkan pekerjaan</button>
        <p v-else class="text-[11.5px] text-white/80">Hanya penerbit izin yang dapat melanjutkan.</p>
      </div>
    </section>

    <!-- Kesiapan dan alur -->
    <div class="grid gap-5 lg:grid-cols-[1.4fr_1fr]">
      <section :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Kesiapan terbit</h2>
        <ul class="mt-3 space-y-2">
          <li v-for="l in langkah" :key="l.label" class="flex items-start gap-3 rounded-xl px-3 py-2.5"
              :class="l.ok ? 'bg-emerald-50 border border-emerald-100' : 'bg-amber-50 border border-amber-100'">
            <span class="mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold text-white"
                  :class="l.ok ? 'bg-emerald-600' : 'bg-amber-500'" aria-hidden="true">{{ l.ok ? '✓' : '!' }}</span>
            <div>
              <p class="text-[12.5px] font-bold text-cam-ink">{{ l.label }}</p>
              <p class="text-[11.5px] text-stone-500">{{ l.ket }}</p>
            </div>
          </li>
        </ul>
        <div v-if="i.status !== 'disetujui' && (i.siap?.alasan || []).length" class="mt-3 text-[11.5px] text-stone-600">
          <p v-for="(a, n) in i.siap.alasan" :key="n">• {{ a }}</p>
        </div>
      </section>

      <section :class="kartu" class="space-y-3">
        <h2 class="text-[14px] font-bold text-cam-ink">Alur izin</h2>
        <dl class="grid grid-cols-2 gap-2 text-[12px]">
          <div><dt class="text-stone-400">Pelaksana</dt><dd class="font-semibold">{{ i.pelaksana || '—' }}</dd></div>
          <div><dt class="text-stone-400">Pengawas</dt><dd class="font-semibold">{{ i.pengawas || '—' }}</dd></div>
          <div><dt class="text-stone-400">Jumlah pekerja</dt><dd class="font-semibold">{{ i.pekerja || '—' }}</dd></div>
          <div><dt class="text-stone-400">Di dalam sekarang</dt><dd class="font-semibold" :class="i.pekerja && i.pekerjaDiDalam > i.pekerja ? 'text-red-600' : ''">{{ i.pekerjaDiDalam }}</dd></div>
          <div><dt class="text-stone-400">Diajukan</dt><dd class="font-semibold">{{ i.alur?.pengaju || '—' }}</dd></div>
          <div><dt class="text-stone-400">Diterbitkan</dt><dd class="font-semibold">{{ i.status === 'disetujui' ? (i.alur?.peninjau || '—') : '—' }}</dd></div>
        </dl>
        <p v-if="i.alur?.alasanTolak" class="text-[11.5px] text-red-600">Ditolak: {{ i.alur.alasanTolak }}</p>
        <div class="flex flex-wrap gap-2 pt-1">
          <button v-if="i.alur?.dapatDiajukan" type="button" class="eq-btn-utama" :disabled="sibuk.alur" @click="kirim(tautan.ajukan)">Ajukan</button>
          <template v-if="i.alur?.dapatDitinjau">
            <button type="button" class="eq-btn-utama" :disabled="sibuk.alur || !i.siap?.boleh || !wewenang.boleh"
                    :title="[...(i.siap?.alasan || []), wewenang.alasan || ''].join(' ')" @click="terbitkan">Terbitkan</button>
            <button type="button" class="eq-btn-lain" :disabled="sibuk.alur" @click="tolak">Tolak</button>
          </template>
          <button v-if="i.alur?.dapatDitutup" type="button" class="eq-btn-lain" :disabled="sibuk.alur || !i.siapTutup?.boleh"
                  :title="(i.siapTutup?.alasan || []).join(' ')" @click="tutup">Tutup izin</button>
          <button v-if="i.status === 'disetujui' && !i.ditutup && !i.ditangguhkan" type="button"
                  class="rounded-full border border-red-200 bg-red-50 px-4 py-2 text-[12px] font-bold text-red-700" :disabled="sibuk.alur"
                  @click="henti.buka = !henti.buka">Hentikan pekerjaan</button>
        </div>
        <form v-if="henti.buka" class="grid gap-2 rounded-xl border border-red-100 bg-red-50 p-3" @submit.prevent="hentikan">
          <p class="text-[11.5px] text-red-700">Siapa pun boleh menghentikan pekerjaan bila keadaannya tidak aman.</p>
          <select v-model="henti.alasan" aria-label="Alasan penghentian" class="rounded-lg border-stone-200 text-[12px]">
            <option v-for="o in opsi.alasanJeda" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
          <input v-model="henti.keterangan" type="text" placeholder="Keterangan" aria-label="Keterangan" class="rounded-lg border-stone-200 text-[12px]">
          <button class="rounded-full bg-red-600 px-4 py-2 text-[12px] font-bold text-white" :disabled="sibuk.alur">Hentikan sekarang</button>
        </form>
        <p v-for="(a, n) in (i.alur?.dapatDitutup ? i.siapTutup?.alasan : [])" :key="'t' + n" class="text-[11.5px] text-amber-700">{{ a }}</p>
        <div v-if="i.ditutup" class="rounded-xl bg-stone-50 px-3 py-2 text-[11.5px]">
          Ditutup {{ i.ditutupPada }} oleh {{ i.ditutupOleh || '—' }}. {{ i.catatanPenutupan }}
        </div>
      </section>
    </div>

    <!-- Ruang terbatas & isolasi: pengaturan selama draf -->
    <section v-if="i.alur?.dapatDiubah" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Pengaturan keselamatan</h2>
      <p class="text-[11.5px] text-stone-500 mt-1">Dapat diubah selama izin masih draf atau dikembalikan.</p>
      <form class="mt-3 grid gap-3 md:grid-cols-3" @submit.prevent="simpanAman">
        <label class="flex items-center gap-2 text-[12px] font-bold text-stone-600">
          <input v-model="aman.perlu_isolasi" type="checkbox" class="rounded border-stone-300" :disabled="i.jenis === 'listrik'">
          Pekerjaan ini menuntut isolasi energi (LOTO)
          <span v-if="i.jenis === 'listrik'" class="text-[10.5px] text-stone-400">(selalu untuk jenis listrik)</span>
        </label>
        <label class="text-[11px] font-bold text-stone-500">Petugas jaga lubang masuk
          <input v-model="aman.penjaga_siaga" type="text" class="mt-1 w-full rounded-lg border-stone-200 text-[12px]"></label>
        <label class="md:col-span-3 text-[11px] font-bold text-stone-500">Rencana penyelamatan
          <textarea v-model="aman.rencana_penyelamatan" rows="2" class="mt-1 w-full rounded-lg border-stone-200 text-[12px]"
                    placeholder="Alat angkat penyelamat, tim penyelamat yang siaga, jalur evakuasi, komunikasi"></textarea></label>
        <button class="eq-btn-utama md:col-start-3" :disabled="aman.processing">Simpan</button>
      </form>
    </section>
    <section v-else-if="i.perluPenjaga" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Ruang terbatas</h2>
      <p class="mt-1 text-[12px]"><span class="text-stone-400">Petugas jaga:</span> <b>{{ i.penjagaSiaga || '—' }}</b></p>
      <p class="mt-1 text-[12px] text-stone-600 whitespace-pre-line">{{ i.rencanaPenyelamatan || 'Rencana penyelamatan belum diisi.' }}</p>
    </section>

    <!-- Isolasi energi -->
    <section :class="kartu">
      <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="text-[14px] font-bold text-cam-ink">Isolasi energi (LOTO)</h2>
        <Link :href="tautan.isolasi" class="text-[12px] font-bold text-cam-orange-dark hover:underline">Register isolasi semua izin</Link>
      </div>
      <p class="text-[11.5px] text-stone-500 mt-1">
        <template v-if="i.perluIsolasi">Izin ini tidak dapat terbit sebelum semua titik terverifikasi nol energi, dan tidak dapat ditutup selama masih ada gembok terpasang.</template>
        <template v-else>Izin ini tidak ditandai menuntut isolasi. Titik isolasi tetap dapat dicatat bila ada.</template>
        Uji nol energi dilakukan orang lain dari pemasang gembok.
      </p>
      <p v-if="galat.isolasi" class="mt-2 text-[11.5px] text-red-600">{{ galat.isolasi }}</p>

      <div class="mt-3 overflow-x-auto">
        <table class="w-full text-[11.5px]">
          <thead class="bg-stone-50 text-left text-stone-400 uppercase text-[10px] tracking-wide">
            <tr><th class="px-3 py-2">#</th><th class="px-3 py-2">Peralatan · titik</th><th class="px-3 py-2">Energi · metode</th>
              <th class="px-3 py-2">Gembok / tag</th><th class="px-3 py-2">Keadaan</th><th class="px-3 py-2">Jejak</th><th class="px-3 py-2 text-right">Aksi</th></tr>
          </thead>
          <tbody>
            <tr v-for="x in isolasi" :key="x.id" class="border-b border-stone-50 align-top">
              <td class="px-3 py-2.5 text-stone-400">{{ x.urutan }}</td>
              <td class="px-3 py-2.5"><b>{{ x.peralatan }}</b><span class="block text-stone-500">{{ x.titik }}</span></td>
              <td class="px-3 py-2.5">{{ x.labelEnergi }}<span class="block text-stone-500">{{ x.labelMetode }}</span></td>
              <td class="px-3 py-2.5">{{ x.gembok || '—' }}<span class="block text-stone-500">{{ x.tag || '' }}</span></td>
              <td class="px-3 py-2.5"><span class="rounded-full px-2 py-0.5 text-[10px] font-bold" :class="warnaIsolasi[x.keadaan]">{{ x.labelKeadaan }}</span></td>
              <td class="px-3 py-2.5 text-[11px] text-stone-500">
                <p v-if="x.dipasangPada">Pasang: {{ x.dipasangOleh }} · {{ x.dipasangPada }}</p>
                <p v-if="x.diverifikasiPada">Uji: {{ x.diverifikasiOleh }} · {{ x.diverifikasiPada }}</p>
                <p v-if="x.dilepasPada">Lepas: {{ x.dilepasOleh }} · {{ x.dilepasPada }}</p>
              </td>
              <td class="px-3 py-2.5 text-right whitespace-nowrap">
                <button v-if="x.keadaan === 'rencana'" type="button" class="font-bold text-cam-orange-dark py-1" :disabled="sibuk['i' + x.id]" @click="langkahIsolasi(x, 'pasang')">Pasang</button>
                <button v-if="x.keadaan === 'terpasang'" type="button" class="font-bold text-emerald-700 py-1" :disabled="sibuk['i' + x.id]" @click="langkahIsolasi(x, 'verifikasi')">Uji nol energi</button>
                <button v-if="x.keadaan === 'terpasang' || x.keadaan === 'terverifikasi'" type="button" class="ml-3 font-bold text-sky-700 py-1" :disabled="sibuk['i' + x.id]" @click="langkahIsolasi(x, 'lepas')">Lepas</button>
                <button v-if="x.keadaan === 'rencana'" type="button" class="ml-3 text-stone-400 py-1" @click="hapusIsolasi(x)">Hapus</button>
              </td>
            </tr>
            <tr v-if="!isolasi.length"><td colspan="7" class="px-3 py-6 text-center text-stone-400">Belum ada titik isolasi.</td></tr>
          </tbody>
        </table>
      </div>

      <form v-if="!i.ditutup" class="mt-4 grid gap-3 md:grid-cols-6" @submit.prevent="tambahIsolasi">
        <label class="md:col-span-2 text-[11px] font-bold text-stone-500">Peralatan / nomor tag
          <input v-model="iso.peralatan" type="text" required class="mt-1 w-full rounded-lg border-stone-200 text-[12px]" placeholder="Conveyor CV-02"></label>
        <label class="md:col-span-2 text-[11px] font-bold text-stone-500">Titik isolasi
          <input v-model="iso.titik" type="text" required class="mt-1 w-full rounded-lg border-stone-200 text-[12px]" placeholder="MCC-2 panel 4, pemutus Q12"></label>
        <label class="text-[11px] font-bold text-stone-500">Energi
          <select v-model="iso.jenis_energi" class="mt-1 w-full rounded-lg border-stone-200 text-[12px]">
            <option v-for="o in opsi.energi" :key="o.nilai" :value="o.nilai">{{ o.label }}</option></select></label>
        <label class="text-[11px] font-bold text-stone-500">Metode
          <select v-model="iso.metode" class="mt-1 w-full rounded-lg border-stone-200 text-[12px]">
            <option v-for="o in opsi.metode" :key="o.nilai" :value="o.nilai">{{ o.label }}</option></select></label>
        <label class="text-[11px] font-bold text-stone-500">Nomor gembok
          <input v-model="iso.nomor_gembok" type="text" class="mt-1 w-full rounded-lg border-stone-200 text-[12px]"></label>
        <label class="text-[11px] font-bold text-stone-500">Nomor tag
          <input v-model="iso.nomor_tag" type="text" class="mt-1 w-full rounded-lg border-stone-200 text-[12px]"></label>
        <label class="md:col-span-3 text-[11px] font-bold text-stone-500">Catatan
          <input v-model="iso.catatan" type="text" class="mt-1 w-full rounded-lg border-stone-200 text-[12px]"></label>
        <button class="eq-btn-utama self-end" :disabled="iso.processing">+ Titik isolasi</button>
      </form>
      <p v-for="(e, k) in iso.errors" :key="k" class="mt-1 text-[11px] text-red-600">{{ e }}</p>
    </section>

    <!-- Pekerja -->
    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Pekerja di bawah izin</h2>
      <p class="text-[11.5px] text-stone-500 mt-1">
        Catat setiap orang saat masuk dan keluar area kerja. Izin tidak dapat ditutup dan gembok tidak dapat dilepas selama masih ada orang di dalam.
        <template v-if="i.perluPenjaga"> Orang yang masuk ruang terbatas hanya dapat dicatat bila petugas jaga sudah tercatat di pos.</template>
      </p>
      <p v-if="galat.pekerja" class="mt-2 text-[11.5px] text-red-600">{{ galat.pekerja }}</p>

      <form v-if="i.sedangBerlaku" class="mt-3 grid gap-3 md:grid-cols-6" @submit.prevent="catatMasuk">
        <label class="md:col-span-2 text-[11px] font-bold text-stone-500">Nama
          <input v-model="orang.nama" type="text" required class="mt-1 w-full rounded-lg border-stone-200 text-[12px]"></label>
        <label class="text-[11px] font-bold text-stone-500">NIK / NRP
          <input v-model="orang.nomor_induk" type="text" class="mt-1 w-full rounded-lg border-stone-200 text-[12px]"></label>
        <label class="text-[11px] font-bold text-stone-500">Perusahaan
          <input v-model="orang.perusahaan" type="text" class="mt-1 w-full rounded-lg border-stone-200 text-[12px]"></label>
        <label class="text-[11px] font-bold text-stone-500">Peran
          <select v-model="orang.peran" class="mt-1 w-full rounded-lg border-stone-200 text-[12px]">
            <option v-for="o in opsi.peran" :key="o.nilai" :value="o.nilai">{{ o.label }}</option></select></label>
        <label class="text-[11px] font-bold text-stone-500">Gembok pribadi
          <input v-model="orang.gembok_pribadi" type="text" class="mt-1 w-full rounded-lg border-stone-200 text-[12px]"></label>
        <button class="eq-btn-utama md:col-start-6" :disabled="orang.processing">Catat masuk</button>
      </form>
      <p v-else class="mt-3 rounded-xl bg-stone-50 px-3 py-2 text-[11.5px] text-stone-500">Orang hanya dapat dicatat masuk selama izin sedang berlaku.</p>

      <div class="mt-4 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
        <div v-for="p in diDalam" :key="p.id" class="rounded-xl border border-emerald-100 bg-emerald-50 px-3 py-2.5 flex items-start justify-between gap-2">
          <div>
            <p class="text-[10.5px] font-bold uppercase tracking-wide text-emerald-700">{{ p.labelPeran }}</p>
            <p class="text-[13px] font-bold text-cam-ink">{{ p.nama }}</p>
            <p class="text-[11px] text-stone-500">{{ [p.nomorInduk, p.perusahaan].filter(Boolean).join(' · ') || '—' }}<template v-if="p.gembok"> · gembok {{ p.gembok }}</template></p>
            <p class="text-[11px] text-stone-500">Masuk {{ p.masuk }} · {{ p.menit }} menit</p>
          </div>
          <button type="button" class="text-[11.5px] font-bold text-cam-orange-dark py-1" :disabled="sibuk['p' + p.id]" @click="catatKeluar(p)">Keluar</button>
        </div>
        <p v-if="!diDalam.length" class="text-[12px] text-stone-400">Tidak ada orang tercatat di dalam.</p>
      </div>

      <details v-if="riwayat.length" class="mt-3">
        <summary class="cursor-pointer text-[12px] font-bold text-stone-500">Riwayat keluar ({{ riwayat.length }})</summary>
        <table class="w-full mt-2 text-[11.5px]">
          <tbody>
            <tr v-for="p in riwayat" :key="p.id" class="border-t border-stone-100">
              <td class="py-1.5 font-semibold">{{ p.nama }}</td><td class="py-1.5 text-stone-500">{{ p.labelPeran }}</td>
              <td class="py-1.5 text-stone-500">{{ p.masuk }} → {{ p.keluar }}</td><td class="py-1.5 text-right text-stone-400">{{ p.menit }} mnt</td>
            </tr>
          </tbody>
        </table>
      </details>
    </section>

    <div v-if="i.status === 'disetujui'" class="grid gap-5 lg:grid-cols-2">
      <!-- Perpanjangan -->
      <section :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Perpanjangan</h2>
        <p class="text-[11.5px] text-stone-500 mt-1">
          Paling banyak {{ opsi.perpanjanganMaksKali }} kali dan {{ opsi.perpanjanganMaksJam }} jam dari jam selesai semula ({{ i.selesaiSemula }}).
          Disetujui penerbit selain pengajunya; izin dengan uji gas butuh uji yang masih segar.
        </p>
        <p v-if="galat.perpanjangan || galat.selesai_baru" class="mt-2 text-[11.5px] text-red-600">{{ galat.perpanjangan || galat.selesai_baru }}</p>
        <ul class="mt-2 space-y-2">
          <li v-for="x in perpanjangan" :key="x.id" class="rounded-xl px-3 py-2 text-[12px]"
              :class="x.status === 'disetujui' ? 'bg-emerald-50' : x.status === 'ditolak' ? 'bg-stone-50' : 'bg-amber-50'">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <span><b>{{ x.selesaiLama }} → {{ x.selesaiBaru }}</b> · +{{ Math.round((x.tambahMenit || 0) / 60 * 10) / 10 }} jam · {{ x.status }}</span>
              <span v-if="x.bolehTinjau" class="whitespace-nowrap">
                <button type="button" class="font-bold text-emerald-700 py-1" @click="tinjauPanjang(x, 'setuju')">Setujui</button>
                <button type="button" class="ml-3 font-bold text-red-600 py-1" @click="tinjauPanjang(x, 'tolak')">Tolak</button>
              </span>
            </div>
            <p class="text-stone-600">{{ x.alasan }} · diajukan {{ x.pengaju || '—' }}<template v-if="x.peninjau">, ditinjau {{ x.peninjau }}</template></p>
          </li>
        </ul>
        <form v-if="!i.ditutup && !i.perpanjanganMenunggu && i.jumlahPerpanjangan < opsi.perpanjanganMaksKali"
              class="mt-3 grid gap-2 sm:grid-cols-[12rem_1fr_auto]" @submit.prevent="ajukanPanjang">
          <input v-model="panjang.selesai_baru" type="datetime-local" required aria-label="Jam selesai baru" class="rounded-lg border-stone-200 text-[12px]">
          <input v-model="panjang.alasan" type="text" required placeholder="Alasan perpanjangan" class="rounded-lg border-stone-200 text-[12px]">
          <button class="eq-btn-lain" :disabled="panjang.processing">Ajukan</button>
        </form>
      </section>

      <!-- Serah terima -->
      <section :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Serah terima shift</h2>
        <p class="text-[11.5px] text-stone-500 mt-1">Pengawas bertugas sekarang: <b>{{ i.pengawas || '—' }}</b>. Bila ada gembok terpasang, penerima memeriksa titik isolasi bersama.</p>
        <p v-if="galat.serah" class="mt-2 text-[11.5px] text-red-600">{{ galat.serah }}</p>
        <form v-if="!i.ditutup" class="mt-2 grid gap-2 sm:grid-cols-2" @submit.prevent="catatSerah">
          <input v-model="serah.dari_pengawas" type="text" required placeholder="Dari pengawas" aria-label="Dari pengawas" class="rounded-lg border-stone-200 text-[12px]">
          <input v-model="serah.ke_pengawas" type="text" required placeholder="Ke pengawas" aria-label="Ke pengawas" class="rounded-lg border-stone-200 text-[12px]">
          <textarea v-model="serah.keadaan_pekerjaan" rows="2" required placeholder="Keadaan pekerjaan saat diserahkan" aria-label="Keadaan pekerjaan" class="sm:col-span-2 rounded-lg border-stone-200 text-[12px]" />
          <input v-model="serah.bahaya_tersisa" type="text" placeholder="Bahaya yang masih ada" aria-label="Bahaya tersisa" class="sm:col-span-2 rounded-lg border-stone-200 text-[12px]">
          <label class="flex items-center gap-2 text-[12px] text-stone-600">
            <input v-model="serah.isolasi_diperiksa" type="checkbox" class="rounded border-stone-300"> Titik isolasi diperiksa bersama</label>
          <button class="eq-btn-lain" :disabled="serah.processing">Catat serah terima</button>
        </form>
        <ul class="mt-3 space-y-2">
          <li v-for="x in serahTerima" :key="x.id" class="rounded-xl bg-stone-50 px-3 py-2 text-[12px]">
            <b>{{ x.waktu }} · {{ x.dari }} → {{ x.ke }}</b>
            <p class="text-stone-600">{{ x.keadaan }}</p>
            <p v-if="x.bahaya" class="text-amber-700">Bahaya: {{ x.bahaya }}</p>
          </li>
        </ul>
      </section>

      <!-- Audit lapangan -->
      <section :class="kartu" class="lg:col-span-2">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
          <h2 class="text-[14px] font-bold text-cam-ink">Audit lapangan</h2>
          <span class="text-[12px]">
            <Link :href="tautan.audit" class="font-bold text-cam-orange-dark hover:underline">Rekap audit</Link>
            <button v-if="!auditBuka.buka" type="button" class="ml-4 font-bold text-cam-orange-dark py-1" @click="auditBuka.buka = true">+ Audit izin ini</button>
          </span>
        </div>
        <p v-if="galat.audit" class="mt-2 text-[11.5px] text-red-600">{{ galat.audit }}</p>
        <form v-if="auditBuka.buka" class="mt-3 space-y-3" @submit.prevent="simpanAudit">
          <div class="overflow-x-auto">
            <table class="w-full text-[12px]">
              <tbody>
                <tr v-for="b in opsi.butirAudit" :key="b.nilai" class="border-t border-stone-100">
                  <td class="py-2 pr-3">{{ b.label }}</td>
                  <td class="py-2 whitespace-nowrap text-right">
                    <label v-for="j in ['ya', 'tidak', 'na']" :key="j" class="ml-2 inline-flex items-center gap-1">
                      <input v-model="auditForm.jawaban[b.nilai]" type="radio" :name="'a-' + b.nilai" :value="j"> {{ j === 'na' ? 'N/A' : j }}
                    </label>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="grid gap-2 sm:grid-cols-[1fr_2fr]">
            <input v-model="auditForm.auditor" type="text" required placeholder="Nama auditor" aria-label="Auditor" class="rounded-lg border-stone-200 text-[12px]">
            <input v-model="auditForm.temuan" type="text" placeholder="Temuan" aria-label="Temuan" class="rounded-lg border-stone-200 text-[12px]">
          </div>
          <div class="flex flex-wrap items-center gap-4">
            <span class="text-[13px] font-bold" :class="skorAudit >= opsi.ambangAudit ? 'text-emerald-700' : 'text-red-600'">Skor {{ skorAudit }}</span>
            <label class="flex items-center gap-2 text-[12px] font-bold text-red-700">
              <input v-model="auditForm.hentikan" type="checkbox" class="rounded border-stone-300"> Hentikan pekerjaan</label>
            <button class="eq-btn-utama ml-auto" :disabled="auditForm.processing">Simpan audit</button>
            <button type="button" class="eq-btn-lain" @click="auditBuka.buka = false">Batal</button>
          </div>
        </form>
        <ul class="mt-3 space-y-2">
          <li v-for="a in audit" :key="a.id" class="rounded-xl px-3 py-2 text-[12px]" :class="a.lulus ? 'bg-emerald-50' : 'bg-red-50'">
            <b>{{ a.waktu }} · {{ a.auditor }} · skor {{ a.skor }}</b><span v-if="a.hentikan" class="font-bold text-red-700"> · pekerjaan dihentikan</span>
            <p v-if="a.tidak.length" class="text-stone-600">Tidak sesuai: {{ a.tidak.join('; ') }}</p>
            <p v-if="a.temuan" class="text-stone-600">{{ a.temuan }}</p>
          </li>
          <li v-if="!audit.length" class="text-[12px] text-stone-400">Belum ada audit lapangan untuk izin ini.</li>
        </ul>
      </section>
    </div>

    <section v-if="jeda.length" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Riwayat penghentian</h2>
      <ul class="mt-2 space-y-1.5 text-[12px]">
        <li v-for="j in jeda" :key="j.id">
          <b>{{ j.mulai }}<template v-if="j.selesai"> – {{ j.selesai }}</template></b> · {{ j.labelAlasan }} · {{ j.menit }} menit
          <span class="text-stone-500">· dihentikan {{ j.olehHenti || '—' }}<template v-if="j.olehLanjut">, dilanjutkan {{ j.olehLanjut }}: {{ j.catatanLanjut }}</template></span>
        </li>
      </ul>
    </section>

    <div class="grid gap-5 lg:grid-cols-2">
      <!-- Daftar periksa -->
      <section :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Daftar periksa</h2>
        <p v-if="!(i.periksa || []).length" class="text-[11.5px] text-amber-700 mt-1">Jenis ini belum punya daftar periksa.</p>
        <ul class="mt-2 space-y-1.5">
          <li v-for="p in i.periksa" :key="p.id" class="flex items-start gap-2 text-[12px]">
            <input type="checkbox" :checked="p.terpenuhi" :disabled="i.status === 'disetujui'" class="mt-0.5 rounded border-stone-300"
                   :aria-label="p.teks" @change="ubahPeriksa(p, ($event.target as HTMLInputElement).checked)">
            <span>{{ p.teks }} <span v-if="p.wajib" class="text-[10px] font-bold text-red-600">wajib</span></span>
          </li>
        </ul>
      </section>

      <!-- Uji gas -->
      <section v-if="i.perluUjiGas" :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Uji gas</h2>
        <p class="text-[11.5px] text-stone-500 mt-1">Batas umur {{ i.batasUji }} menit. Ukur ulang setiap kali regu keluar-masuk.</p>
        <form class="mt-2 grid gap-2 grid-cols-2 md:grid-cols-4" @submit.prevent="simpanGas">
          <input v-model="gas.waktu_uji" type="datetime-local" required class="col-span-2 rounded-lg border-stone-200 text-[11.5px]" aria-label="Waktu uji">
          <input v-model="gas.petugas" type="text" placeholder="Petugas" class="col-span-2 rounded-lg border-stone-200 text-[11.5px]">
          <input v-model="gas.o2" type="number" step="0.01" placeholder="O₂ %" class="rounded-lg border-stone-200 text-[11.5px]">
          <input v-model="gas.lel" type="number" step="0.01" placeholder="LEL %" class="rounded-lg border-stone-200 text-[11.5px]">
          <input v-model="gas.co" type="number" step="0.01" placeholder="CO ppm" class="rounded-lg border-stone-200 text-[11.5px]">
          <input v-model="gas.h2s" type="number" step="0.01" placeholder="H₂S ppm" class="rounded-lg border-stone-200 text-[11.5px]">
          <button class="eq-btn-lain col-span-2 md:col-span-4" :disabled="gas.processing">+ Catat uji gas</button>
        </form>
        <p v-for="(e, k) in gas.errors" :key="k" class="mt-1 text-[11px] text-red-600">{{ e }}</p>
        <table v-if="(i.gas || []).length" class="w-full mt-3 text-[11.5px]">
          <tbody>
            <tr v-for="g in i.gas" :key="g.id" class="border-t border-stone-100">
              <td class="py-1.5">{{ g.waktu }}</td>
              <td class="py-1.5">
                <span v-for="r in g.rinci" :key="r.kode" class="mr-2" :class="r.keadaan === 'di-luar-ambang' ? 'text-red-600 font-bold' : r.keadaan === 'tidak-diukur' ? 'text-stone-400' : ''">
                  {{ r.kode.toUpperCase() }} {{ r.nilai === null ? '—' : r.nilai }}</span>
              </td>
              <td class="py-1.5 font-bold text-right" :class="g.lulus ? 'text-emerald-700' : 'text-red-600'">{{ g.lulus ? 'Dalam ambang' : 'Di luar ambang' }}</td>
            </tr>
          </tbody>
        </table>
      </section>

      <!-- Izin berbarengan -->
      <section :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Izin lain di {{ i.lokasi }}</h2>
        <p class="text-[11.5px] text-stone-500 mt-1">Izin terbuka yang waktunya bersinggungan dengan izin ini (SIMOPS).</p>
        <ul class="mt-2 space-y-2">
          <li v-for="s in simultan" :key="s.id" class="rounded-xl px-3 py-2"
              :class="s.bentrok ? 'bg-red-50 border border-red-100' : 'bg-stone-50'">
            <Link :href="s.url" class="text-[12.5px] font-bold text-cam-ink hover:underline">{{ s.nomor }}</Link>
            <span class="text-[11.5px] text-stone-500"> · {{ label(s.jenis) }} · {{ s.mulai }}–{{ s.selesai }}</span>
            <p v-if="s.bentrok" class="text-[11.5px] font-bold text-red-700">{{ s.alasan }}</p>
          </li>
          <li v-if="!simultan.length" class="text-[12px] text-stone-400">Tidak ada izin lain yang berbarengan.</li>
        </ul>
      </section>
    </div>
  </div>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
