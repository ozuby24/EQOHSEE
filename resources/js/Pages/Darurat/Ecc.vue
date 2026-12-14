<script setup lang="ts">
/**
 * Layar ECC satu aktivasi darurat.
 *
 * Disusun menurut pertanyaan yang datang berurutan saat radio berbunyi:
 * apa yang terjadi dan di mana (ETHANE), siapa yang terdekat dan ke mana
 * korban dibawa (rekomendasi zona, siaga, sarana, faskes), siapa yang
 * sudah berangkat (pengerahan), bagaimana keadaan korban (triase), dan
 * apa yang sudah dilakukan (log). Jam berangkat, tiba, dan penanganan
 * dicatat dengan satu tekan, bukan diketik, supaya waktu respon yang
 * terhitung adalah waktu yang sebenarnya.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Opsi { nilai: string; label: string }
interface Korban {
  id: number; nama: string; perusahaan: string | null; jabatan: string | null; triase: string; warna: string;
  kesadaran: string | null; labelKesadaran: string | null; kondisi: number[]; labelKondisi: string[];
  keluhan: string | null; tindakan: string | null; catatan: string | null; status: string; labelStatus: string;
  kontak_id: number | null; faskes: string | null; ditemukan: string | null; ditangani: string | null;
  berangkat: string | null; tibaFaskes: string | null; tangani: string; mendesak: boolean; urlUbah: string; urlHapus: string;
}
interface Pengerahan {
  id: number; jenis: string; labelJenis: string; nama: string; pic: string | null; catatan: string | null;
  dikirim: string; tiba: string | null; kembali: string | null; tempuh: string | null; urlTiba: string; urlKembali: string; urlHapus: string;
}
interface Aktivasi {
  id: number; nomor: string; simulasi: boolean; judul: string; jenis: string; labelJenis: string; skenario_id: number | null; skenario: string | null;
  tingkat: number; labelTingkat: string; status: string; labelStatus: string; lokasi: string; km: number | null; zona_id: number | null; zona: string | null;
  kejadian: string | null; bahaya: string | null; akses: string | null; jumlah_korban: number; kebutuhan: string | null;
  pelapor: string | null; kanal: string; labelKanal: string; komandan: string | null; waktuLapor: string;
  jam: { lapor: string; dispatch: string | null; tiba: string | null; terkendali: string | null; ditutup: string | null };
  respon: string; ringkasan: string | null; pelajaran: string | null; naskah: string; berjalan: number;
  insiden: { nomor: string; url: string } | null;
}
interface Rekomendasi {
  zona: { id: number; kode: string; nama: string; pos: string | null; ambulans: string | null; pic: string | null; telepon: string | null; warna: string } | null;
  kecepatan: number;
  siaga: Array<{ nama: string; posisi: string; telepon: string | null; mitra: string | null; zona: string | null }>;
  sarana: Array<{ id: number; kode: string; nama: string; lokasi: string | null; jenis: string; siap: boolean; alasan: string | null }>;
  faskes: Array<{ id: number; nama: string; telepon: string | null; rujukan: string | null; labelRujukan: string | null; jarak: number; menit: number }>;
}
interface Kondisi { nama: string; golden: string; tindakan: string; prioritas: string[]; catatan: string }

const props = defineProps<{
  judul: string;
  subjudul: string;
  aktivasi: Aktivasi;
  rekomendasi: Rekomendasi;
  log: Array<{ id: number; jam: string; tanggal: string; jenis: string; labelJenis: string; isi: string; oleh: string | null; otomatis: boolean }>;
  pengerahan: Pengerahan[];
  korban: Korban[];
  opsi: {
    jenis: Opsi[]; tingkat: Opsi[]; kanal: Opsi[]; skenario: Opsi[]; zona: Opsi[]; jenisPengerahan: Opsi[];
    tim: Opsi[]; sarana: Opsi[]; mitra: Opsi[]; kontak: Array<Opsi & { jenis: string }>;
    triase: Array<Opsi & { warna: string }>; kesadaran: Opsi[]; statusKorban: Opsi[]; kondisi: Opsi[]; jenisLog: Opsi[]; kecepatan: number[];
  };
  kondisiMedis: Record<string, Kondisi>;
  triase: Record<string, { label: string; warna: string; respon: string; contoh: string }>;
  tautan: { daftar: string; ubah: string; log: string; pengerahan: string; korban: string; terkendali: string; tutup: string; hapus: string; cetak: string; medis: string; ini: string };
}>();

const { dialog, tanya, batal: tutupDialog, lanjut } = useDialog();
const terbuka = computed(() => props.aktivasi.status !== 'ditutup');

/* ── jam berjalan ── */
const detik = ref(props.aktivasi.berjalan);
let pewaktu: ReturnType<typeof setInterval> | null = null;
onMounted(() => { if (terbuka.value) pewaktu = setInterval(() => { detik.value++; }, 1000); });
onBeforeUnmount(() => { if (pewaktu) clearInterval(pewaktu); });
const berjalan = computed(() => {
  const j = Math.floor(detik.value / 3600), m = Math.floor((detik.value % 3600) / 60), d = detik.value % 60;
  return (j ? `${j}:` : '') + `${String(m).padStart(2, '0')}:${String(d).padStart(2, '0')}`;
});

/* ── ETHANE ── */
const ubahLaporan = ref(false);
const laporan = useForm({
  judul: props.aktivasi.judul, jenis: props.aktivasi.jenis, skenario_id: (props.aktivasi.skenario_id ?? '') as number | '',
  tingkat: props.aktivasi.tingkat, lokasi: props.aktivasi.lokasi, km: (props.aktivasi.km ?? '') as number | '',
  zona_id: (props.aktivasi.zona_id ?? '') as number | '', kejadian: props.aktivasi.kejadian ?? '', bahaya: props.aktivasi.bahaya ?? '',
  akses: props.aktivasi.akses ?? '', jumlah_korban: props.aktivasi.jumlah_korban, kebutuhan: props.aktivasi.kebutuhan ?? '',
  pelapor: props.aktivasi.pelapor ?? '', kanal: props.aktivasi.kanal, komandan: props.aktivasi.komandan ?? '',
});
function simpanLaporan() {
  laporan.transform((d) => ({ ...d, skenario_id: d.skenario_id || null, zona_id: d.zona_id || null, km: d.km === '' ? null : d.km }))
    .put(props.tautan.ubah, { preserveScroll: true, onSuccess: () => { ubahLaporan.value = false; } });
}

const tersalin = ref(false);
async function salinNaskah() {
  try {
    await navigator.clipboard.writeText(props.aktivasi.naskah);
    tersalin.value = true;
    setTimeout(() => { tersalin.value = false; }, 2000);
  } catch { tersalin.value = false; }
}

function gantiKecepatan(e: Event) {
  router.get(props.tautan.ini, { kecepatan: (e.target as HTMLSelectElement).value }, { preserveScroll: true, preserveState: true, replace: true, only: ['rekomendasi'] });
}

/* ── log ── */
const catatan = useForm({ jenis: 'catatan', isi: '', jam: '' });
function kirimLog() {
  catatan.post(props.tautan.log, { preserveScroll: true, onSuccess: () => catatan.reset('isi', 'jam') });
}

/* ── pengerahan ── */
const kirimForm = useForm({ jenis: 'regu', tim_id: '' as number | '', sarana_id: '' as number | '', mitra_id: '' as number | '', kontak_id: '' as number | '', nama: '', pic: '', catatan: '' });
const pilihanKirim = computed<Opsi[]>(() => ({ regu: props.opsi.tim, sarana: props.opsi.sarana, mitra: props.opsi.mitra, luar: props.opsi.kontak } as Record<string, Opsi[]>)[kirimForm.jenis] ?? []);
const kolomKirim = computed(() => ({ regu: 'tim_id', sarana: 'sarana_id', mitra: 'mitra_id', luar: 'kontak_id' } as const)[kirimForm.jenis as 'regu' | 'sarana' | 'mitra' | 'luar']);
const pilihKirim = computed({
  get: () => kirimForm[kolomKirim.value],
  set: (v: number | '') => { kirimForm[kolomKirim.value] = v; },
});
function kerahkan() {
  kirimForm.transform((d) => ({
    ...d, tim_id: d.tim_id || null, sarana_id: d.sarana_id || null, mitra_id: d.mitra_id || null, kontak_id: d.kontak_id || null,
  })).post(props.tautan.pengerahan, { preserveScroll: true, onSuccess: () => kirimForm.reset() });
}
function kerahkanSarana(id: number) {
  kirimForm.jenis = 'sarana';
  kirimForm.sarana_id = id;
  kerahkan();
}
function tandai(url: string) {
  router.post(url, {}, { preserveScroll: true });
}
async function batalKerah(p: Pengerahan) {
  if (!(await tanya({ judul: 'Batalkan pengerahan?', pesan: `${p.nama} dihapus dari daftar pengerahan. Pembatalan tetap tercatat di log.`, labelAksi: 'Batalkan', nada: 'bahaya' }))) return;
  router.delete(p.urlHapus, { preserveScroll: true });
}

/* ── korban ── */
const kosongKorban = () => ({
  nama: '', perusahaan: '', jabatan: '', triase: 'P3', kesadaran: '', kondisi: [] as number[], keluhan: '', tindakan: '',
  status: 'di_tkp', kontak_id: '' as number | '', catatan: '',
});
const korbanForm = useForm(kosongKorban());
const korbanSunting = ref<Korban | null>(null);
const korbanBuka = ref(false);
function korbanBaru() {
  korbanSunting.value = null;
  korbanForm.defaults(kosongKorban()); korbanForm.reset(); korbanForm.clearErrors();
  korbanBuka.value = true;
}
function korbanUbah(k: Korban) {
  korbanSunting.value = k;
  korbanForm.defaults({
    nama: k.nama, perusahaan: k.perusahaan ?? '', jabatan: k.jabatan ?? '', triase: k.triase, kesadaran: k.kesadaran ?? '',
    kondisi: [...k.kondisi], keluhan: k.keluhan ?? '', tindakan: k.tindakan ?? '', status: k.status, kontak_id: k.kontak_id ?? '', catatan: k.catatan ?? '',
  });
  korbanForm.reset(); korbanForm.clearErrors();
  korbanBuka.value = true;
}
function korbanSimpan() {
  const f = korbanForm.transform((d) => ({ ...d, kesadaran: d.kesadaran || null, kontak_id: d.kontak_id || null }));
  const selesai = { preserveScroll: true, onSuccess: () => { korbanBuka.value = false; } };
  if (korbanSunting.value) f.put(korbanSunting.value.urlUbah, selesai);
  else f.post(props.tautan.korban, selesai);
}
function korbanStatus(k: Korban, status: string, kontak?: number) {
  router.put(k.urlUbah, {
    nama: k.nama, perusahaan: k.perusahaan, jabatan: k.jabatan, triase: k.triase, kesadaran: k.kesadaran, kondisi: k.kondisi,
    keluhan: k.keluhan, tindakan: k.tindakan, catatan: k.catatan, status, kontak_id: kontak ?? k.kontak_id,
  }, { preserveScroll: true });
}
async function korbanHapus(k: Korban) {
  if (!(await tanya({ judul: 'Hapus catatan korban?', pesan: `Catatan ${k.nama} dihapus. Penghapusan tercatat di log.`, labelAksi: 'Hapus', nada: 'bahaya' }))) return;
  router.delete(k.urlHapus, { preserveScroll: true });
}
const faskesOpsi = computed(() => props.opsi.kontak.filter((k) => k.jenis === 'rumah_sakit' || k.jenis === 'klinik'));
const kondisiPilih = computed(() => korbanForm.kondisi.map((n) => ({ n, k: props.kondisiMedis[String(n)] })).filter((x) => x.k));
const faskesUsul = computed(() => {
  const berat = ['P1', 'P2'].includes(korbanForm.triase);
  return props.rekomendasi.faskes.filter((f) => !f.rujukan || f.rujukan === 'semua' || f.rujukan === (berat ? 'berat' : 'ringan'));
});

/* ── status aktivasi ── */
async function tandaiTerkendali() {
  if (!(await tanya({ judul: 'Nyatakan terkendali?', pesan: 'Sumber bahaya sudah dikendalikan dan tidak ada korban baru yang diperkirakan.', labelAksi: 'Terkendali' }))) return;
  router.post(props.tautan.terkendali, {}, { preserveScroll: true });
}
const tutupForm = useForm({ ringkasan: '', pelajaran: '', buat_insiden: !props.aktivasi.simulasi });
const tutupBuka = ref(false);
function tutup() {
  tutupForm.post(props.tautan.tutup, { preserveScroll: true, onSuccess: () => { tutupBuka.value = false; } });
}
async function hapusSimulasi() {
  if (!(await tanya({ judul: 'Hapus simulasi ini?', pesan: `${props.aktivasi.nomor} beserta log, pengerahan, dan korbannya dihapus.`, labelAksi: 'Hapus', nada: 'bahaya' }))) return;
  router.delete(props.tautan.hapus);
}

const urutJam = computed(() => [
  ['Lapor', props.aktivasi.jam.lapor], ['Dispatch', props.aktivasi.jam.dispatch], ['Tiba', props.aktivasi.jam.tiba],
  ['Terkendali', props.aktivasi.jam.terkendali], ['Ditutup', props.aktivasi.jam.ditutup],
] as Array<[string, string | null]>);
const hitungTriase = computed(() => {
  const h: Record<string, number> = { P1: 0, P2: 0, P3: 0, P4: 0 };
  for (const k of props.korban) h[k.triase] = (h[k.triase] ?? 0) + 1;
  return h;
});
const urutTriase = ['P1', 'P2', 'P3', 'P4'];
const mendesak = computed(() => props.korban.filter((k) => k.mendesak));

const nadaTriase: Record<string, string> = {
  P1: 'bg-red-600 text-white', P2: 'bg-orange-500 text-white', P3: 'bg-amber-400 text-amber-950', P4: 'bg-emerald-500 text-white',
};
const nadaStatus: Record<string, string> = {
  aktif: 'bg-white/25 text-white', terkendali: 'bg-amber-300 text-amber-950', ditutup: 'bg-white/15 text-white/80',
};
const nadaLog: Record<string, string> = {
  status: 'bg-red-50 text-red-700', eskalasi: 'bg-orange-50 text-orange-700', pengerahan: 'bg-sky-50 text-sky-700',
  korban: 'bg-amber-50 text-amber-700', tindakan: 'bg-emerald-50 text-emerald-700', komunikasi: 'bg-stone-100 text-stone-600', catatan: 'bg-stone-100 text-stone-600',
};

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100';
const label = 'block text-[11px] font-bold text-stone-500 mb-1';
const isian = 'ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[12.5px] transition';
const chip = 'text-[9.5px] font-bold uppercase tracking-wide px-2 py-0.5 rounded';
const tombolUtama = 'rounded-xl bg-red-600 px-4 py-2.5 text-[12.5px] font-bold text-white hover:bg-red-700 disabled:opacity-60';
const tombolKecil = 'rounded-lg border border-stone-200 px-3 py-1.5 text-[11.5px] font-bold text-stone-600 hover:bg-stone-50';
const tombolHapus = 'rounded-lg border border-red-100 px-3 py-1.5 text-[11.5px] font-bold text-red-700 hover:bg-red-50';
</script>

<template>
  <Head :title="judul" />
  <Dialog v-bind="dialog" @batal="tutupDialog" @lanjut="lanjut" />

  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex flex-wrap gap-3">
        <Link :href="tautan.daftar" class="text-[12px] font-bold text-stone-500 hover:underline">Semua aktivasi</Link>
        <Link :href="tautan.medis" class="text-[12px] font-bold text-stone-500 hover:underline">Panduan medis</Link>
        <a :href="tautan.cetak" target="_blank" class="text-[12px] font-bold text-stone-500 hover:underline">Cetak laporan</a>
      </div>
      <div v-if="terbuka" class="flex flex-wrap gap-2">
        <button v-if="aktivasi.status === 'aktif'" type="button" :class="tombolKecil" @click="tandaiTerkendali">Nyatakan terkendali</button>
        <button type="button" :class="tombolUtama" @click="tutupBuka = !tutupBuka">Tutup aktivasi</button>
      </div>
      <button v-else-if="aktivasi.simulasi" type="button" :class="tombolHapus" @click="hapusSimulasi">Hapus simulasi</button>
    </div>

    <section class="rounded-2xl p-5 text-white shadow-card" :style="{ background: terbuka ? 'linear-gradient(135deg, #7f1d1d, #b91c1c 55%, #ea580c)' : 'linear-gradient(135deg, #1f2937, #374151)' }">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-1.5">
            <span :class="chip" class="bg-white/20 text-white">{{ aktivasi.nomor }}</span>
            <span :class="[chip, nadaStatus[aktivasi.status]]">{{ aktivasi.labelStatus }}</span>
            <span :class="chip" class="bg-white/15 text-white">{{ aktivasi.labelTingkat }}</span>
            <span v-if="aktivasi.simulasi" :class="chip" class="bg-sky-400/40 text-white">Simulasi</span>
          </div>
          <div class="text-[17px] font-extrabold mt-1.5">{{ aktivasi.labelJenis }}</div>
          <div class="text-[12.5px] text-white/85">{{ aktivasi.lokasi }}<template v-if="aktivasi.km !== null"> · KM {{ aktivasi.km }}</template><template v-if="aktivasi.zona"> · {{ aktivasi.zona }}</template></div>
          <div class="text-[11.5px] text-white/70 mt-0.5">Dilaporkan {{ aktivasi.waktuLapor }} oleh {{ aktivasi.pelapor || 'pelapor' }} lewat {{ aktivasi.labelKanal }}<template v-if="aktivasi.komandan"> · komandan {{ aktivasi.komandan }}</template></div>
        </div>
        <div class="text-right">
          <div class="text-[10.5px] uppercase tracking-wide text-white/70">{{ terbuka ? 'Berjalan' : 'Durasi' }}</div>
          <div class="text-[28px] font-extrabold tabular-nums leading-none">{{ berjalan }}</div>
          <div class="text-[11.5px] text-white/80 mt-1">Respon {{ aktivasi.respon }}</div>
        </div>
      </div>
      <div class="mt-4 grid grid-cols-5 gap-2 text-center">
        <div v-for="[nama, jam] in urutJam" :key="nama" class="rounded-lg bg-white/10 px-2 py-1.5">
          <div class="text-[10px] uppercase tracking-wide text-white/70">{{ nama }}</div>
          <div class="text-[13px] font-bold tabular-nums">{{ jam ?? '—' }}</div>
        </div>
      </div>
    </section>

    <div v-if="mendesak.length && terbuka" class="rounded-2xl border border-red-100 bg-red-50 px-4 py-3 text-[12.5px] text-red-700">
      <b>Belum ditangani:</b>
      <template v-for="(k, i) in mendesak" :key="k.id">{{ i ? ', ' : ' ' }}{{ k.nama }} ({{ k.triase }})</template>.
      P1 tidak punya waktu tunggu yang aman.
    </div>

    <form v-if="tutupBuka && terbuka" :class="kartu" class="p-5 space-y-3" @submit.prevent="tutup">
      <div class="text-[13.5px] font-bold text-cam-ink">Tutup aktivasi {{ aktivasi.nomor }}</div>
      <label class="block"><span :class="label">Ringkasan penanganan</span>
        <textarea v-model="tutupForm.ringkasan" :class="isian" rows="3" maxlength="5000" required></textarea>
        <span v-if="tutupForm.errors.ringkasan" class="block text-[11px] text-red-600 mt-1">{{ tutupForm.errors.ringkasan }}</span>
      </label>
      <label class="block"><span :class="label">Pelajaran untuk latihan berikutnya</span>
        <textarea v-model="tutupForm.pelajaran" :class="isian" rows="2" maxlength="5000"></textarea>
      </label>
      <label v-if="!aktivasi.simulasi && !aktivasi.insiden" class="flex items-center gap-2 text-[12.5px] font-bold text-stone-600">
        <input v-model="tutupForm.buat_insiden" type="checkbox"> Teruskan ke Investigasi sebagai insiden, berikut daftar korban dan kronologi dari log
      </label>
      <div class="flex justify-end gap-2">
        <button type="button" :class="tombolKecil" @click="tutupBuka = false">Batal</button>
        <button type="submit" :class="tombolUtama" :disabled="tutupForm.processing">Tutup aktivasi</button>
      </div>
    </form>

    <div v-if="!terbuka" :class="kartu" class="p-5 space-y-2">
      <div class="text-[13.5px] font-bold text-cam-ink">Penutupan</div>
      <p class="text-[12.5px] text-stone-600 whitespace-pre-line">{{ aktivasi.ringkasan }}</p>
      <p v-if="aktivasi.pelajaran" class="text-[12.5px] text-stone-600 whitespace-pre-line"><b>Pelajaran:</b> {{ aktivasi.pelajaran }}</p>
      <p v-if="aktivasi.insiden" class="text-[12.5px]">Diteruskan ke Investigasi sebagai <Link :href="aktivasi.insiden.url" class="font-bold text-cam-lime-deep hover:underline">{{ aktivasi.insiden.nomor }}</Link>.</p>
    </div>

    <div class="grid gap-5 xl:grid-cols-3">
      <!-- kolom kiri: ETHANE dan rekomendasi -->
      <div class="space-y-5 xl:col-span-1">
        <section :class="kartu" class="p-5 space-y-3">
          <div class="flex items-center justify-between gap-2">
            <h3 class="text-[13.5px] font-bold text-cam-ink">Laporan ETHANE</h3>
            <button v-if="terbuka" type="button" :class="tombolKecil" @click="ubahLaporan = !ubahLaporan">{{ ubahLaporan ? 'Batal' : 'Ubah' }}</button>
          </div>

          <form v-if="ubahLaporan" class="space-y-3" @submit.prevent="simpanLaporan">
            <label class="block"><span :class="label">Judul</span>
              <input v-model="laporan.judul" :class="isian" maxlength="200" required>
            </label>
            <div class="grid grid-cols-2 gap-3">
              <label><span :class="label">Jenis</span>
                <select v-model="laporan.jenis" :class="isian">
                  <option v-for="o in opsi.jenis" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
                </select>
              </label>
              <label><span :class="label">Tingkat</span>
                <select v-model="laporan.tingkat" :class="isian">
                  <option v-for="o in opsi.tingkat" :key="o.nilai" :value="Number(o.nilai)">{{ o.label }}</option>
                </select>
              </label>
            </div>
            <label class="block"><span :class="label">E · Lokasi</span>
              <input v-model="laporan.lokasi" :class="isian" maxlength="200" required>
            </label>
            <div class="grid grid-cols-2 gap-3">
              <label><span :class="label">Kilometer</span>
                <input v-model="laporan.km" type="number" step="0.1" min="0" :class="isian">
              </label>
              <label><span :class="label">Zona</span>
                <select v-model="laporan.zona_id" :class="isian">
                  <option value="">Dari kilometer</option>
                  <option v-for="o in opsi.zona" :key="o.nilai" :value="Number(o.nilai)">{{ o.label }}</option>
                </select>
              </label>
            </div>
            <label class="block"><span :class="label">T · Kejadian</span>
              <input v-model="laporan.kejadian" :class="isian" maxlength="300">
            </label>
            <label class="block"><span :class="label">H · Bahaya</span>
              <textarea v-model="laporan.bahaya" :class="isian" rows="2" maxlength="2000"></textarea>
            </label>
            <label class="block"><span :class="label">A · Akses</span>
              <input v-model="laporan.akses" :class="isian" maxlength="300">
            </label>
            <div class="grid grid-cols-2 gap-3">
              <label><span :class="label">N · Jumlah korban</span>
                <input v-model.number="laporan.jumlah_korban" type="number" min="0" max="999" :class="isian">
              </label>
              <label><span :class="label">Diterima lewat</span>
                <select v-model="laporan.kanal" :class="isian">
                  <option v-for="o in opsi.kanal" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
                </select>
              </label>
            </div>
            <label class="block"><span :class="label">E · Kebutuhan</span>
              <input v-model="laporan.kebutuhan" :class="isian" maxlength="300">
            </label>
            <div class="grid grid-cols-2 gap-3">
              <label><span :class="label">Pelapor</span>
                <input v-model="laporan.pelapor" :class="isian" maxlength="150">
              </label>
              <label><span :class="label">Komandan</span>
                <input v-model="laporan.komandan" :class="isian" maxlength="150">
              </label>
            </div>
            <div class="flex justify-end">
              <button type="submit" :class="tombolUtama" :disabled="laporan.processing">Simpan laporan</button>
            </div>
          </form>

          <dl v-else class="space-y-2 text-[12.5px]">
            <div><dt class="text-[11px] font-bold text-red-700">E · Lokasi</dt><dd class="text-cam-ink">{{ aktivasi.lokasi }}<template v-if="aktivasi.km !== null"> · KM {{ aktivasi.km }}</template></dd></div>
            <div><dt class="text-[11px] font-bold text-red-700">T · Kejadian</dt><dd class="text-cam-ink">{{ aktivasi.kejadian || aktivasi.labelJenis }}</dd></div>
            <div><dt class="text-[11px] font-bold text-red-700">H · Bahaya</dt><dd class="text-cam-ink whitespace-pre-line">{{ aktivasi.bahaya || '—' }}</dd></div>
            <div><dt class="text-[11px] font-bold text-red-700">A · Akses</dt><dd class="text-cam-ink">{{ aktivasi.akses || '—' }}</dd></div>
            <div><dt class="text-[11px] font-bold text-red-700">N · Korban</dt><dd class="text-cam-ink">{{ aktivasi.jumlah_korban }} orang dilaporkan · {{ korban.length }} tercatat</dd></div>
            <div><dt class="text-[11px] font-bold text-red-700">E · Kebutuhan</dt><dd class="text-cam-ink">{{ aktivasi.kebutuhan || '—' }}</dd></div>
          </dl>

          <div class="rounded-xl bg-stone-100 p-3">
            <div class="flex items-center justify-between gap-2 mb-1">
              <span class="text-[11px] font-bold text-stone-500">Naskah radio</span>
              <button type="button" :class="tombolKecil" @click="salinNaskah">{{ tersalin ? 'Tersalin' : 'Salin' }}</button>
            </div>
            <pre class="whitespace-pre-wrap text-[11.5px] text-stone-600 font-sans">{{ aktivasi.naskah }}</pre>
          </div>
        </section>

        <section :class="kartu" class="p-5 space-y-3">
          <div class="flex items-center justify-between gap-2">
            <h3 class="text-[13.5px] font-bold text-cam-ink">Rekomendasi</h3>
            <select :value="rekomendasi.kecepatan" class="rounded-lg border border-stone-200 px-2 py-1 text-[11.5px]" aria-label="Kecepatan ambulans" @change="gantiKecepatan">
              <option v-for="k in opsi.kecepatan" :key="k" :value="k">{{ k }} km/jam</option>
            </select>
          </div>
          <div v-if="rekomendasi.zona" class="rounded-xl border border-stone-100 p-3 text-[12.5px]">
            <div class="font-bold text-cam-ink">{{ rekomendasi.zona.kode }} · {{ rekomendasi.zona.nama }}</div>
            <div class="text-stone-500">Pos FAR {{ rekomendasi.zona.pos || '—' }} · ambulans {{ rekomendasi.zona.ambulans || '—' }}</div>
            <div class="text-stone-500">PIC {{ rekomendasi.zona.pic || '—' }} <a v-if="rekomendasi.zona.telepon" :href="'tel:' + rekomendasi.zona.telepon" class="font-bold text-cam-lime-deep hover:underline">{{ rekomendasi.zona.telepon }}</a></div>
          </div>
          <p v-else class="text-[12px] text-stone-400">Isi kilometer atau zona supaya Pos FAR dan faskes terdekat dapat ditentukan.</p>

          <div v-if="rekomendasi.faskes.length">
            <div class="text-[11px] font-bold text-stone-500 mb-1">Faskes rujukan dari zona ini</div>
            <ul class="space-y-1">
              <li v-for="f in rekomendasi.faskes" :key="f.id" class="flex items-center justify-between gap-2 text-[12px]">
                <span class="min-w-0"><b class="text-cam-ink">{{ f.nama }}</b><span v-if="f.labelRujukan" class="text-stone-400"> · {{ f.labelRujukan }}</span></span>
                <span class="shrink-0 tabular-nums text-stone-600">{{ f.jarak }} km · {{ f.menit }} mnt</span>
              </li>
            </ul>
          </div>

          <div>
            <div class="text-[11px] font-bold text-stone-500 mb-1">Siaga sekarang</div>
            <ul v-if="rekomendasi.siaga.length" class="space-y-1">
              <li v-for="(s, i) in rekomendasi.siaga" :key="i" class="text-[12px]">
                <b class="text-cam-ink">{{ s.nama }}</b> <span class="text-stone-400">· {{ s.posisi }}<template v-if="s.mitra"> · {{ s.mitra }}</template></span>
                <a v-if="s.telepon" :href="'tel:' + s.telepon" class="ml-1 font-bold text-cam-lime-deep hover:underline">{{ s.telepon }}</a>
              </li>
            </ul>
            <p v-else class="text-[12px] text-stone-400">Roster shift ini kosong.</p>
          </div>

          <div v-if="rekomendasi.sarana.length">
            <div class="text-[11px] font-bold text-stone-500 mb-1">Sarana respon</div>
            <ul class="space-y-1">
              <li v-for="s in rekomendasi.sarana" :key="s.id" class="flex items-center justify-between gap-2 text-[12px]">
                <span class="min-w-0">
                  <span :class="[chip, s.siap ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700']">{{ s.siap ? 'Siap' : 'Tidak siap' }}</span>
                  <b class="text-cam-ink ml-1">{{ s.kode }}</b> <span class="text-stone-400">{{ s.jenis }}<template v-if="!s.siap && s.alasan"> · {{ s.alasan }}</template></span>
                </span>
                <button v-if="terbuka" type="button" :class="tombolKecil" class="shrink-0" @click="kerahkanSarana(s.id)">Kerahkan</button>
              </li>
            </ul>
          </div>
        </section>
      </div>

      <!-- kolom tengah dan kanan -->
      <div class="space-y-5 xl:col-span-2">
        <section :class="kartu" class="p-5 space-y-3">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-[13.5px] font-bold text-cam-ink">Korban</h3>
            <div class="flex flex-wrap items-center gap-1.5">
              <span v-for="t in urutTriase" :key="t" :class="[chip, nadaTriase[t]]">{{ t }} · {{ hitungTriase[t] }}</span>
              <button v-if="terbuka" type="button" :class="tombolKecil" @click="korbanBaru">+ Korban</button>
            </div>
          </div>

          <form v-if="korbanBuka && terbuka" class="rounded-xl border border-stone-100 p-4 space-y-3" @submit.prevent="korbanSimpan">
            <div class="grid gap-3 md:grid-cols-3">
              <label><span :class="label">Nama</span>
                <input v-model="korbanForm.nama" :class="isian" maxlength="150" required>
                <span v-if="korbanForm.errors.nama" class="block text-[11px] text-red-600 mt-1">{{ korbanForm.errors.nama }}</span>
              </label>
              <label><span :class="label">Perusahaan</span>
                <input v-model="korbanForm.perusahaan" :class="isian" maxlength="150">
              </label>
              <label><span :class="label">Jabatan</span>
                <input v-model="korbanForm.jabatan" :class="isian" maxlength="150">
              </label>
            </div>
            <div>
              <span :class="label">Triase</span>
              <div class="flex flex-wrap gap-2">
                <button v-for="t in opsi.triase" :key="t.nilai" type="button"
                  :class="['rounded-lg px-3 py-1.5 text-[12px] font-bold border', korbanForm.triase === t.nilai ? nadaTriase[t.nilai] + ' border-transparent' : 'border-stone-200 text-stone-600']"
                  @click="korbanForm.triase = t.nilai">{{ t.label }}</button>
              </div>
              <p class="text-[11px] text-stone-400 mt-1">{{ triase[korbanForm.triase]?.respon }}</p>
            </div>
            <div class="grid gap-3 md:grid-cols-3">
              <label><span :class="label">Kesadaran</span>
                <select v-model="korbanForm.kesadaran" :class="isian">
                  <option value="">Belum dinilai</option>
                  <option v-for="o in opsi.kesadaran" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
                </select>
              </label>
              <label><span :class="label">Status</span>
                <select v-model="korbanForm.status" :class="isian">
                  <option v-for="o in opsi.statusKorban" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
                </select>
              </label>
              <label><span :class="label">Faskes tujuan</span>
                <select v-model="korbanForm.kontak_id" :class="isian">
                  <option value="">Belum dirujuk</option>
                  <option v-for="o in faskesOpsi" :key="o.nilai" :value="Number(o.nilai)">{{ o.label }}</option>
                </select>
                <span v-if="korbanForm.errors.kontak_id" class="block text-[11px] text-red-600 mt-1">{{ korbanForm.errors.kontak_id }}</span>
              </label>
            </div>
            <p v-if="faskesUsul.length" class="text-[11px] text-stone-500">
              Usulan untuk {{ korbanForm.triase }}: <template v-for="(f, i) in faskesUsul" :key="f.id">{{ i ? ', ' : '' }}{{ f.nama }} ({{ f.menit }} mnt)</template>
            </p>
            <label class="block"><span :class="label">Kondisi medis</span>
              <select v-model="korbanForm.kondisi" multiple :class="isian" class="h-28">
                <option v-for="o in opsi.kondisi" :key="o.nilai" :value="Number(o.nilai)">{{ o.label }}</option>
              </select>
            </label>
            <ul v-if="kondisiPilih.length" class="space-y-1 rounded-xl bg-amber-50 p-3 text-[11.5px] text-amber-700">
              <li v-for="x in kondisiPilih" :key="x.n"><b>{{ x.k.nama }}:</b> {{ x.k.tindakan }}. {{ x.k.catatan }}</li>
            </ul>
            <div class="grid gap-3 md:grid-cols-2">
              <label class="block"><span :class="label">Keluhan dan temuan</span>
                <textarea v-model="korbanForm.keluhan" :class="isian" rows="2" maxlength="2000"></textarea>
              </label>
              <label class="block"><span :class="label">Tindakan yang diberikan</span>
                <textarea v-model="korbanForm.tindakan" :class="isian" rows="2" maxlength="2000"></textarea>
              </label>
            </div>
            <div class="flex justify-end gap-2">
              <button type="button" :class="tombolKecil" @click="korbanBuka = false">Batal</button>
              <button type="submit" :class="tombolUtama" :disabled="korbanForm.processing">{{ korbanSunting ? 'Simpan perubahan' : 'Catat korban' }}</button>
            </div>
          </form>

          <ul v-if="korban.length" class="divide-y divide-stone-100">
            <li v-for="k in korban" :key="k.id" class="py-3 flex flex-wrap items-start gap-3">
              <span :class="['rounded-lg px-2.5 py-1.5 text-[13px] font-extrabold', nadaTriase[k.triase]]">{{ k.triase }}</span>
              <div class="min-w-0 flex-1">
                <div class="text-[13px] font-bold text-cam-ink">{{ k.nama }} <span v-if="k.perusahaan" class="text-[11.5px] font-normal text-stone-400">· {{ k.perusahaan }}</span></div>
                <div class="text-[11.5px] text-stone-500">
                  {{ k.labelStatus }}<template v-if="k.faskes"> · {{ k.faskes }}</template><template v-if="k.labelKesadaran"> · {{ k.labelKesadaran }}</template>
                </div>
                <div v-if="k.labelKondisi.length" class="text-[11.5px] text-stone-500">{{ k.labelKondisi.join(', ') }}</div>
                <div class="text-[11px] text-stone-400 tabular-nums">
                  Ditemukan {{ k.ditemukan ?? '—' }} · ditangani {{ k.ditangani ?? '—' }} ({{ k.tangani }} dari laporan)<template v-if="k.berangkat"> · berangkat {{ k.berangkat }}</template><template v-if="k.tibaFaskes"> · tiba {{ k.tibaFaskes }}</template>
                </div>
              </div>
              <div v-if="terbuka" class="flex flex-wrap gap-1.5">
                <button v-if="k.status === 'di_tkp'" type="button" :class="tombolKecil" @click="korbanStatus(k, 'ditangani')">Mulai ditangani</button>
                <button v-if="k.status === 'dirujuk'" type="button" :class="tombolKecil" @click="korbanStatus(k, 'di_faskes')">Tiba di faskes</button>
                <button type="button" :class="tombolKecil" @click="korbanUbah(k)">Ubah</button>
                <button type="button" :class="tombolHapus" @click="korbanHapus(k)">Hapus</button>
              </div>
            </li>
          </ul>
          <p v-else class="text-[12px] text-stone-400">Belum ada korban tercatat.</p>
        </section>

        <section :class="kartu" class="p-5 space-y-3">
          <h3 class="text-[13.5px] font-bold text-cam-ink">Pengerahan</h3>
          <form v-if="terbuka" class="grid gap-3 md:grid-cols-4 items-end" @submit.prevent="kerahkan">
            <label><span :class="label">Jenis</span>
              <select v-model="kirimForm.jenis" :class="isian">
                <option v-for="o in opsi.jenisPengerahan" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
              </select>
            </label>
            <label><span :class="label">Pilih</span>
              <select v-model="pilihKirim" :class="isian">
                <option value="">Isi nama manual</option>
                <option v-for="o in pilihanKirim" :key="o.nilai" :value="Number(o.nilai)">{{ o.label }}</option>
              </select>
            </label>
            <label><span :class="label">Nama atau PIC</span>
              <input v-if="!pilihKirim" v-model="kirimForm.nama" :class="isian" maxlength="150" placeholder="Nama unit atau tim">
              <input v-else v-model="kirimForm.pic" :class="isian" maxlength="150" placeholder="PIC (opsional)">
              <span v-if="kirimForm.errors.nama" class="block text-[11px] text-red-600 mt-1">{{ kirimForm.errors.nama }}</span>
            </label>
            <button type="submit" :class="tombolUtama" :disabled="kirimForm.processing">Kerahkan sekarang</button>
          </form>

          <div v-if="pengerahan.length" class="tabel-scroll">
            <table class="w-full text-[12px]">
              <thead>
                <tr class="text-left text-[11px] text-stone-400">
                  <th class="py-1.5 pr-2">Unit</th><th class="py-1.5 pr-2">Berangkat</th><th class="py-1.5 pr-2">Tiba</th><th class="py-1.5 pr-2">Kembali</th><th class="py-1.5"></th>
                </tr>
              </thead>
              <tbody class="divide-y divide-stone-100">
                <tr v-for="p in pengerahan" :key="p.id">
                  <td class="py-2 pr-2"><b class="text-cam-ink">{{ p.nama }}</b><div class="text-[11px] text-stone-400">{{ p.labelJenis }}<template v-if="p.pic"> · {{ p.pic }}</template></div></td>
                  <td class="py-2 pr-2 tabular-nums">{{ p.dikirim }}</td>
                  <td class="py-2 pr-2 tabular-nums">
                    <template v-if="p.tiba">{{ p.tiba }} <span class="text-stone-400">({{ p.tempuh }})</span></template>
                    <button v-else-if="terbuka" type="button" :class="tombolKecil" @click="tandai(p.urlTiba)">Tiba</button>
                  </td>
                  <td class="py-2 pr-2 tabular-nums">
                    <template v-if="p.kembali">{{ p.kembali }}</template>
                    <button v-else-if="terbuka && p.tiba" type="button" :class="tombolKecil" @click="tandai(p.urlKembali)">Kembali</button>
                  </td>
                  <td class="py-2 text-right">
                    <button v-if="terbuka" type="button" :class="tombolHapus" @click="batalKerah(p)">Batal</button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <p v-else class="text-[12px] text-stone-400">Belum ada yang dikerahkan.</p>
        </section>

        <section :class="kartu" class="p-5 space-y-3">
          <h3 class="text-[13.5px] font-bold text-cam-ink">Log ECC</h3>
          <form v-if="terbuka" class="grid gap-3 md:grid-cols-6 items-end" @submit.prevent="kirimLog">
            <label class="md:col-span-1"><span :class="label">Jenis</span>
              <select v-model="catatan.jenis" :class="isian">
                <option v-for="o in opsi.jenisLog" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
              </select>
            </label>
            <label class="md:col-span-1"><span :class="label">Jam</span>
              <input v-model="catatan.jam" type="time" :class="isian">
            </label>
            <label class="md:col-span-3"><span :class="label">Isi</span>
              <input v-model="catatan.isi" :class="isian" maxlength="2000" required placeholder="Apa yang terjadi atau dilakukan">
            </label>
            <button type="submit" :class="tombolUtama" :disabled="catatan.processing">Catat</button>
          </form>
          <ol class="space-y-2">
            <li v-for="l in log" :key="l.id" class="flex gap-3">
              <span class="w-16 shrink-0 text-[11.5px] font-bold tabular-nums text-stone-500">{{ l.jam }}</span>
              <div class="min-w-0">
                <span :class="[chip, nadaLog[l.jenis] ?? nadaLog.catatan]">{{ l.labelJenis }}</span>
                <span class="ml-1.5 text-[12.5px] text-cam-ink">{{ l.isi }}</span>
                <span v-if="l.oleh" class="ml-1 text-[11px] text-stone-400">· {{ l.oleh }}</span>
              </div>
            </li>
          </ol>
        </section>
      </div>
    </div>
  </div>
</template>
