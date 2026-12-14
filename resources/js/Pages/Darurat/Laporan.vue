<script setup lang="ts">
/**
 * Laporan satu latihan, dipakai di lapangan dan di meja.
 *
 * Tiga tombol pengukur waktu mencatat jam SERVER: Alarm berbunyi, Semua
 * tiba di titik kumpul, dan Hitung orang selesai. Jam ponsel tidak
 * dipakai karena ponsel pengamat yang berbeda bisa berselisih menit.
 * Penghitung yang berjalan di layar hanya penunjuk; angka resminya
 * dihitung dari cap waktu yang tersimpan.
 *
 * Bila waktu kumpul melebihi target skenario, server menambahkan temuan
 * otomatis beserta tindak lanjutnya.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Opsi { nilai: string; label: string }
interface Kredit { kuota: number; terpakai: number; sisa: number; takTerbatas: boolean }
interface Temuan {
  id: number; uraian: string; tingkat: string; otomatis: boolean;
  tindakLanjut: { status: string; target: string | null } | null; urlHapus: string | null;
}
interface Laporan {
  id: number; kode: string; status: string; labelStatus: string; skenario: string | null; rencana: string;
  tanggal_pelaksanaan: string | null; lokasi: string | null; jumlah_peserta: number | null; jumlah_hadir: number | null;
  alarm_pada: string | null; kumpul_pada: string | null; hitung_selesai_pada: string | null;
  pengamat: string | null; ringkasan: string | null; ringkasanAi: string | null; nilai: number | null; catatanRevisi: string | null;
  durasiKumpul: string; durasiHitung: string; target: number | null; lewatTarget: boolean;
  penyusun: string | null; penyetuju: string | null; pengesah: string | null;
}

const props = defineProps<{
  judul: string;
  subjudul: string;
  l: Laporan;
  temuan: Temuan[];
  boleh: { sunting: boolean; ajukan: boolean; sahkan: boolean; revisi: boolean; ai: boolean };
  menungguSetuju: boolean;
  kini: string;
  kredit: Kredit;
  biayaAi: number;
  opsi: { tingkat: Opsi[] };
  tautan: {
    simpan: string; alarm: string; kumpul: string; hitung: string; temuan: string; ajukan: string; sahkan: string;
    revisi: string; ai: string; aiTerima: string; aiTolak: string; cetak: string; daftar: string;
  };
}>();

const { dialog, tanya, minta, batal: tutupDialog, lanjut } = useDialog();

/* Selisih jam peramban terhadap jam server, supaya penghitung tidak
   melompat bila zona waktu atau jam ponselnya berbeda. */
const selisih = Date.now() - new Date(props.kini).getTime();
const sekarang = ref(Date.now());
let detak: ReturnType<typeof setInterval> | undefined;
onMounted(() => { detak = setInterval(() => { sekarang.value = Date.now(); }, 1000); });
onBeforeUnmount(() => { if (detak) clearInterval(detak); });

const berjalan = computed(() => {
  if (!props.l.alarm_pada || props.l.hitung_selesai_pada) return null;
  const mulai = new Date(props.l.alarm_pada).getTime();
  const detik = Math.max(0, Math.floor((sekarang.value - selisih - mulai) / 1000));
  return `${Math.floor(detik / 60)}:${String(detik % 60).padStart(2, '0')}`;
});

const jam = (v: string | null) => (v ? v.slice(11, 19) : '—');

async function catatWaktu(titik: 'alarm' | 'kumpul' | 'hitung') {
  const sudah = { alarm: props.l.alarm_pada, kumpul: props.l.kumpul_pada, hitung: props.l.hitung_selesai_pada }[titik];
  if (sudah && !(await tanya({ judul: 'Timpa waktu yang sudah tercatat?', pesan: `Tercatat ${jam(sudah)}. Waktu baru diambil dari jam server sekarang.`, labelAksi: 'Timpa' }))) return;
  router.post(props.tautan[titik], {}, { preserveScroll: true });
}

const form = useForm({
  tanggal_pelaksanaan: props.l.tanggal_pelaksanaan ?? '',
  lokasi: props.l.lokasi ?? '',
  jumlah_peserta: props.l.jumlah_peserta ?? ('' as number | ''),
  jumlah_hadir: props.l.jumlah_hadir ?? ('' as number | ''),
  pengamat: props.l.pengamat ?? '',
  ringkasan: props.l.ringkasan ?? '',
  nilai: props.l.nilai ?? ('' as number | ''),
});

function simpan() {
  form.transform((d) => ({
    ...d,
    tanggal_pelaksanaan: d.tanggal_pelaksanaan || null,
    jumlah_peserta: d.jumlah_peserta === '' ? null : d.jumlah_peserta,
    jumlah_hadir: d.jumlah_hadir === '' ? null : d.jumlah_hadir,
    nilai: d.nilai === '' ? null : d.nilai,
  })).patch(props.tautan.simpan, { preserveScroll: true });
}

const temuanBaru = useForm({ uraian: '', tingkat: 'sedang' });
function tambahTemuan() {
  temuanBaru.post(props.tautan.temuan, { preserveScroll: true, onSuccess: () => temuanBaru.reset() });
}
async function hapusTemuan(t: Temuan) {
  if (!t.urlHapus) return;
  if (!(await tanya({ judul: 'Hapus temuan?', pesan: 'Tindak lanjut yang belum berjalan ikut dihapus.', labelAksi: 'Hapus', nada: 'bahaya' }))) return;
  router.delete(t.urlHapus, { preserveScroll: true });
}

async function ajukan() {
  if (form.isDirty && !(await tanya({ judul: 'Isian belum disimpan', pesan: 'Laporan yang diajukan adalah isi yang tersimpan. Lanjutkan tanpa menyimpan?', labelAksi: 'Ajukan' }))) return;
  router.post(props.tautan.ajukan, {}, { preserveScroll: true });
}
async function sahkan() {
  if (!(await tanya({ judul: 'Sahkan laporan?', pesan: 'Laporan yang disahkan tidak dapat disunting lagi.', labelAksi: 'Sahkan' }))) return;
  router.post(props.tautan.sahkan, {}, { preserveScroll: true });
}
async function kembalikan() {
  const catatan = await minta({ judul: 'Kembalikan ke penyusun', label: 'Catatan perbaikan', jenis: 'panjang', wajib: true, labelAksi: 'Kembalikan' });
  if (catatan === null || catatan === undefined) return;
  router.post(props.tautan.revisi, { catatan }, { preserveScroll: true });
}
async function mintaAi() {
  if (!(await tanya({ judul: `Susun usulan ringkasan dengan AI (${props.biayaAi} kredit)?`, pesan: 'AI hanya memakai data laporan ini. Hasilnya berupa usulan yang dapat Anda terima atau tolak.', labelAksi: 'Susun' }))) return;
  router.post(props.tautan.ai, {}, { preserveScroll: true });
}

const label = 'block text-[11px] font-bold text-stone-500 mb-1';
const isian = 'ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[12.5px] transition';
const chip = 'text-[9.5px] font-bold uppercase tracking-wide px-2 py-0.5 rounded';
const tombolKecil = 'rounded-lg border border-stone-200 px-3 py-1.5 text-[11.5px] font-bold text-stone-600 hover:bg-stone-50';
const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
</script>

<template>
  <Head :title="judul" />
  <Dialog v-bind="dialog" @batal="tutupDialog" @lanjut="lanjut" />

  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <Link :href="tautan.daftar" class="text-[12px] font-bold text-stone-500 hover:underline">Kembali ke program</Link>
      <div class="flex flex-wrap items-center gap-2">
        <span :class="chip" class="bg-cam-ink text-white">{{ l.labelStatus }}</span>
        <a :href="tautan.cetak" target="_blank" rel="noopener" :class="tombolKecil">Cetak laporan</a>
      </div>
    </div>

    <div v-if="menungguSetuju" class="rounded-2xl bg-amber-50 border border-amber-200 p-4 text-[12.5px] text-amber-900">
      Rencana latihan ini belum disetujui. Pengukur waktu dan isian laporan terbuka setelah orang lain menyetujuinya di Program Latihan.
    </div>
    <div v-if="l.catatanRevisi" class="rounded-2xl bg-red-50 border border-red-200 p-4 text-[12.5px] text-red-800">
      <span class="font-bold">Dikembalikan untuk diperbaiki:</span> {{ l.catatanRevisi }}
    </div>

    <section :class="kartu">
      <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
          <h2 class="text-[13.5px] font-bold text-cam-ink">Pengukur waktu evakuasi</h2>
          <p class="text-[11.5px] text-stone-400 mt-0.5">
            {{ l.skenario }} · rencana {{ l.rencana }}<template v-if="l.target"> · target {{ l.target }} menit</template>
          </p>
        </div>
        <div v-if="berjalan" class="stat stat-sm leading-none text-cam-lime-deep num" aria-live="off">{{ berjalan }}</div>
      </div>

      <div class="grid gap-3 sm:grid-cols-3 mt-4">
        <button type="button" :disabled="!boleh.sunting"
                class="rounded-2xl border-2 border-red-500 p-4 text-left disabled:opacity-50 hover:bg-red-50 transition" @click="catatWaktu('alarm')">
          <div class="text-[12.5px] font-bold text-red-600">1. Alarm berbunyi</div>
          <div class="num text-[18px] font-bold text-cam-ink mt-1">{{ jam(l.alarm_pada) }}</div>
        </button>
        <button type="button" :disabled="!boleh.sunting || !l.alarm_pada"
                class="rounded-2xl border-2 border-amber-500 p-4 text-left disabled:opacity-50 hover:bg-amber-50 transition" @click="catatWaktu('kumpul')">
          <div class="text-[12.5px] font-bold text-amber-600">2. Semua di titik kumpul</div>
          <div class="num text-[18px] font-bold text-cam-ink mt-1">{{ jam(l.kumpul_pada) }}</div>
          <div class="text-[11px]" :class="l.lewatTarget ? 'text-red-600 font-bold' : 'text-stone-400'">Durasi {{ l.durasiKumpul }}</div>
        </button>
        <button type="button" :disabled="!boleh.sunting || !l.alarm_pada"
                class="rounded-2xl border-2 border-emerald-600 p-4 text-left disabled:opacity-50 hover:bg-emerald-50 transition" @click="catatWaktu('hitung')">
          <div class="text-[12.5px] font-bold text-emerald-700">3. Hitung orang selesai</div>
          <div class="num text-[18px] font-bold text-cam-ink mt-1">{{ jam(l.hitung_selesai_pada) }}</div>
          <div class="text-[11px] text-stone-400">Durasi {{ l.durasiHitung }}</div>
        </button>
      </div>
      <p v-if="l.lewatTarget" class="text-[12px] text-red-600 mt-3">Waktu evakuasi melebihi target. Temuan dan tindak lanjutnya sudah dibuat otomatis.</p>
    </section>

    <form :class="kartu" class="space-y-3" @submit.prevent="simpan">
      <h2 class="text-[13.5px] font-bold text-cam-ink">Isi laporan</h2>
      <fieldset :disabled="!boleh.sunting" class="grid gap-3 md:grid-cols-3">
        <label><span :class="label">Tanggal pelaksanaan</span>
          <input v-model="form.tanggal_pelaksanaan" type="date" :class="isian">
        </label>
        <label><span :class="label">Jumlah peserta</span>
          <input v-model="form.jumlah_peserta" type="number" min="0" :class="isian">
        </label>
        <label><span :class="label">Hadir di titik kumpul</span>
          <input v-model="form.jumlah_hadir" type="number" min="0" :class="isian">
        </label>
        <label class="md:col-span-2"><span :class="label">Lokasi</span>
          <input v-model="form.lokasi" :class="isian" maxlength="160">
        </label>
        <label><span :class="label">Nilai (0 sampai 100)</span>
          <input v-model="form.nilai" type="number" min="0" max="100" :class="isian">
        </label>
        <label class="md:col-span-3"><span :class="label">Pengamat</span>
          <input v-model="form.pengamat" :class="isian" maxlength="300">
        </label>
        <label class="md:col-span-3"><span :class="label">Ringkasan evaluasi</span>
          <textarea v-model="form.ringkasan" rows="5" :class="isian" maxlength="5000" />
        </label>
      </fieldset>

      <div v-if="l.ringkasanAi" class="rounded-xl border border-cam-lime/40 bg-lime-50/60 p-4">
        <div class="text-[11.5px] font-bold text-cam-lime-deep mb-1">Usulan ringkasan dari AI</div>
        <p class="text-[12.5px] text-stone-700 whitespace-pre-line">{{ l.ringkasanAi }}</p>
        <div class="flex flex-wrap gap-2 mt-3">
          <button type="button" class="lime-gradient rounded-lg text-white px-3 py-1.5 text-[11.5px] font-bold" @click="router.post(tautan.aiTerima, {}, { preserveScroll: true })">Pakai usulan</button>
          <button type="button" :class="tombolKecil" @click="router.post(tautan.aiTolak, {}, { preserveScroll: true })">Tolak</button>
        </div>
      </div>

      <div class="flex flex-wrap gap-2">
        <button v-if="boleh.sunting" type="submit" :disabled="form.processing" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold disabled:opacity-60">Simpan laporan</button>
        <button v-if="boleh.ai && !l.ringkasanAi" type="button" :class="tombolKecil" @click="mintaAi">
          Usulan ringkasan AI ({{ biayaAi }} kredit, sisa {{ kredit.takTerbatas ? 'tak terbatas' : kredit.sisa }})
        </button>
      </div>
    </form>

    <section :class="kartu">
      <h2 class="text-[13.5px] font-bold text-cam-ink mb-3">Temuan</h2>
      <ul v-if="temuan.length" class="divide-y divide-stone-100 mb-4">
        <li v-for="t in temuan" :key="t.id" class="py-2.5 flex flex-wrap items-start justify-between gap-3">
          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
              <span :class="chip" class="bg-stone-100 text-stone-500">{{ t.tingkat }}</span>
              <span v-if="t.otomatis" :class="chip" class="bg-red-100 text-red-700">Otomatis</span>
            </div>
            <div class="text-[12.5px] text-cam-ink mt-1 whitespace-pre-line">{{ t.uraian }}</div>
            <div v-if="t.tindakLanjut" class="text-[11px] text-stone-400">Tindak lanjut {{ t.tindakLanjut.status }}<template v-if="t.tindakLanjut.target">, target {{ t.tindakLanjut.target }}</template></div>
          </div>
          <button v-if="t.urlHapus && boleh.sunting" type="button" class="rounded-lg border border-red-200 px-3 py-1.5 text-[11.5px] font-bold text-red-600 hover:bg-red-50" @click="hapusTemuan(t)">Hapus</button>
        </li>
      </ul>
      <p v-else class="text-[12px] text-stone-400 mb-4">Belum ada temuan.</p>

      <form v-if="boleh.sunting" class="grid gap-3 md:grid-cols-4" @submit.prevent="tambahTemuan">
        <label class="md:col-span-3"><span :class="label">Temuan baru</span>
          <input v-model="temuanBaru.uraian" :class="isian" required maxlength="2000" placeholder="Jalur evakuasi B terhalang material">
        </label>
        <label><span :class="label">Tingkat</span>
          <select v-model="temuanBaru.tingkat" :class="isian">
            <option v-for="o in opsi.tingkat" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
        </label>
        <div class="md:col-span-4">
          <button type="submit" :disabled="temuanBaru.processing" :class="tombolKecil">Tambah temuan</button>
        </div>
      </form>
    </section>

    <section :class="kartu" class="flex flex-wrap items-center justify-between gap-3">
      <div class="text-[11.5px] text-stone-500">
        Disusun {{ l.penyusun ?? '—' }} · rencana disetujui {{ l.penyetuju ?? '—' }} · disahkan {{ l.pengesah ?? '—' }}
      </div>
      <div class="flex flex-wrap gap-2">
        <button v-if="boleh.ajukan" type="button" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold" @click="ajukan">Ajukan untuk disahkan</button>
        <button v-if="boleh.revisi" type="button" :class="tombolKecil" @click="kembalikan">Kembalikan</button>
        <button v-if="boleh.sahkan" type="button" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold" @click="sahkan">Sahkan</button>
      </div>
    </section>
  </div>
</template>
