<script setup lang="ts">
/**
 * Pengaturan Backup (Update 73, diperluas Update 85): sandi arsip, jadwal,
 * tujuan (lokal, Google Drive, S3/R2, server lain lewat SFTP), retensi, dan
 * pemberitahuan yang hanya dikirim ke akun administrator. Setiap perubahan
 * menuntut sandi akun diketik ulang.
 */
import { computed, ref, shallowRef, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import InputSandi from '../../../Components/InputSandi.vue';
import Dialog from '../../../Components/Dialog.vue';
import { useDialog } from '../../../dialog';
import { propHalaman } from '../../../halaman';

interface Tujuan {
  id: number; jenis: string; jenisLabel: string; nama: string; aktif: boolean; status: string; pesan: string | null; akun: string | null;
  diuji: string | null; terakhir: string | null; jumlah: number; folder: string | null;
  retensi: { harian: number; mingguan: number; bulanan: number };
  s3: { endpoint?: string; bucket?: string; region?: string; path_style?: boolean } | null;
  sftp: { host?: string; port?: number; user?: string; known_hosts?: string; kunci_publik?: string } | null;
  gas: { url?: string | null } | null;
}
interface Jadwal { id: number | null; nama: string; profil: string; ekspresi_cron: string; aktif: boolean; terakhir?: string | null; berikutnya?: string | null; hapus?: boolean }

const props = propHalaman<{
  setelan: { sandiAda: boolean; sertakanEnv: boolean; penerimaBawaan: string[]; ambangJam: number; heartbeat: string };
  jadwal: Jadwal[];
  tujuan: Tujuan[];
  google: { siap: boolean; kembali: string };
  s3Paket: boolean;
  rclone: boolean;
  skripDrive: string;
  rahasiaBaru: string;
  mailer: boolean;
  zona: string;
}>();

const kelas = 'mt-1 w-full rounded-xl border-stone-200 text-[12.5px]';

/* ── umum ── */
const umum = useForm({
  sandi_akun: '',
  sandi_baru: '',
  sandi_baru_confirmation: '',
  sudah_disimpan: false,
  sertakan_env: props.setelan.sertakanEnv,
  ambang_jam: props.setelan.ambangJam,
  heartbeat: props.setelan.heartbeat,
});
function simpanUmum() {
  umum.put('/admin/backup/pengaturan', {
    preserveScroll: true,
    onSuccess: () => umum.reset('sandi_akun', 'sandi_baru', 'sandi_baru_confirmation', 'sudah_disimpan'),
  });
}

/* ── jadwal ── */
const jadwal = useForm({ jadwal: props.jadwal.map((j) => ({ id: j.id, nama: j.nama, profil: j.profil, ekspresi_cron: j.ekspresi_cron, aktif: j.aktif, hapus: false })) as Jadwal[] });
function tambahJadwal() {
  jadwal.jadwal.push({ id: null, nama: 'Jadwal baru', profil: 'penuh', ekspresi_cron: '0 2 * * 0', aktif: true, hapus: false });
}
function simpanJadwal() {
  jadwal.put('/admin/backup/jadwal', { preserveScroll: true });
}
const contohCron = [
  ['30 1 * * *', 'tiap hari 01:30'],
  ['0 */6 * * *', 'tiap 6 jam'],
  ['0 * * * *', 'tiap jam'],
  ['0 2 * * 0', 'tiap Minggu 02:00'],
  ['0 3 1 * *', 'tiap tanggal 1, 03:00'],
];

/* ── tujuan ── */
const formTujuan = shallowRef<Record<number, ReturnType<typeof buatForm>>>({});
function buatForm(t: Tujuan | null, jenisBaru: 's3' | 'sftp' | 'gas' = 's3') {
  return useForm({
    jenis: t ? t.jenis : jenisBaru,
    nama: t?.nama ?? (jenisBaru === 'sftp' ? 'Server cadangan' : jenisBaru === 'gas' ? 'Google Drive' : 'Cloudflare R2'),
    aktif: t?.aktif ?? true,
    folder: t?.folder ?? 'eqohsee-backup',
    harian: t?.retensi.harian ?? (jenisBaru === 'gas' ? 7 : 14),
    mingguan: t?.retensi.mingguan ?? (jenisBaru === 'gas' ? 4 : 8),
    bulanan: t?.retensi.bulanan ?? (jenisBaru === 'gas' ? 6 : 12),
    endpoint: t?.s3?.endpoint ?? '',
    bucket: t?.s3?.bucket ?? '',
    region: t?.s3?.region ?? 'auto',
    key: '',
    secret: '',
    path_style: t?.s3?.path_style ?? true,
    host: t?.sftp?.host ?? '',
    port: t?.sftp?.port ?? 22,
    user: t?.sftp?.user ?? '',
    known_hosts: t?.sftp?.known_hosts ?? '',
    kunci_baru: false,
    url: t?.gas?.url ?? '',
    rahasia: t ? '' : (jenisBaru === 'gas' ? props.rahasiaBaru : ''),
  });
}
watch(() => props.tujuan, (daftar) => {
  const baru: Record<number, ReturnType<typeof buatForm>> = {};
  for (const t of daftar) baru[t.id] = formTujuan.value[t.id] ?? buatForm(t);
  formTujuan.value = baru;
}, { immediate: true });
const baruS3 = shallowRef<ReturnType<typeof buatForm> | null>(null);
const baruSftp = shallowRef<ReturnType<typeof buatForm> | null>(null);
const baruGas = shallowRef<ReturnType<typeof buatForm> | null>(null);
const galatHalaman = computed(() => (usePage().props as any).errors?.tujuan as string | undefined);

function simpanTujuan(t: Tujuan) {
  formTujuan.value[t.id].put(`/admin/backup/tujuan/${t.id}`, { preserveScroll: true });
}
function simpanBaru() {
  baruS3.value?.post('/admin/backup/tujuan', { preserveScroll: true, onSuccess: () => { baruS3.value = null; router.reload(); } });
}
function simpanBaruSftp() {
  baruSftp.value?.post('/admin/backup/tujuan', { preserveScroll: true, onSuccess: () => { baruSftp.value = null; router.reload(); } });
}
function simpanBaruGas() {
  baruGas.value?.post('/admin/backup/tujuan', { preserveScroll: true, onSuccess: () => { baruGas.value = null; router.reload(); } });
}
function uji(t: Tujuan) {
  router.post(`/admin/backup/tujuan/${t.id}/uji`, {}, { preserveScroll: true });
}
const { dialog, tanya, batal, lanjut } = useDialog();
const putus = useForm({ sandi_akun: '' });
const putusId = ref<number | null>(null);
async function hapusTujuan(t: Tujuan) {
  if (!(await tanya({
    judul: `Putus ${t.nama}?`,
    pesan: 'Backup berikutnya tidak lagi disalin ke tujuan ini. Berkas yang sudah ada di sana tidak dihapus.',
    labelAksi: 'Putus tujuan',
    nada: 'bahaya',
  }))) return;
  putus.delete(`/admin/backup/tujuan/${t.id}`, { preserveScroll: true, onSuccess: () => { putusId.value = null; putus.reset(); } });
}
const warnaStatus: Record<string, string> = { ok: 'text-emerald-700', belum: 'text-stone-500', galat: 'text-red-600', perlu_hubung: 'text-red-600' };
const labelStatus: Record<string, string> = { ok: 'terhubung', belum: 'belum diuji', galat: 'galat', perlu_hubung: 'perlu dihubungkan ulang' };
const adaDrive = props.tujuan.some((t) => t.jenis === 'gdrive');
</script>

<template>
  <Head title="Pengaturan Backup" />

  <div class="space-y-5">
    <Link href="/admin/backup" class="text-[12px] font-semibold text-cam-lime-deep hover:underline">← Kembali ke Backup Data</Link>

    <p v-if="galatHalaman" class="rounded-xl border border-red-200 bg-red-50/70 p-3 text-[12.5px] text-red-800">{{ galatHalaman }}</p>

    <!-- Sandi dan pemberitahuan -->
    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[14px] font-bold text-cam-ink">Sandi arsip dan pemberitahuan</h3>
      <p class="text-[11.5px] text-stone-500 mt-1 max-w-3xl leading-relaxed">
        Setiap arsip dikunci AES-256 dengan sandi ini. <b>Simpan salinannya di pengelola sandi.</b> Tanpa sandi itu, backup tidak bisa dibuka oleh
        siapa pun, termasuk kami. Mengganti sandi tidak mengubah arsip lama: arsip lama tetap memakai sandi lamanya.
      </p>
      <div class="mt-3 rounded-xl border p-3 text-[12.5px]" :class="props.setelan.sandiAda ? 'border-emerald-200 bg-emerald-50/60' : 'border-amber-200 bg-amber-50/60'">
        {{ props.setelan.sandiAda ? 'Sandi arsip sudah diatur. Backup berjalan sesuai jadwal.' : 'Sandi arsip belum diatur. Backup belum berjalan sampai sandi diisi.' }}
      </div>

      <form class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="simpanUmum">
        <label class="block">
          <span class="block text-[12px] font-semibold text-cam-ink">{{ props.setelan.sandiAda ? 'Ganti sandi arsip' : 'Sandi arsip' }} <span class="font-normal text-stone-400">(min. 12 karakter)</span></span>
          <InputSandi v-model="umum.sandi_baru" :kelas="kelas" autocomplete="new-password" label="Sandi arsip" />
          <span v-if="umum.errors.sandi_baru" class="block text-[11px] text-red-600 mt-1">{{ umum.errors.sandi_baru }}</span>
        </label>
        <label class="block">
          <span class="block text-[12px] font-semibold text-cam-ink">Ulangi sandi arsip</span>
          <InputSandi v-model="umum.sandi_baru_confirmation" :kelas="kelas" autocomplete="new-password" label="Ulangi sandi arsip" />
        </label>
        <label v-if="umum.sandi_baru" class="sm:col-span-2 flex items-start gap-2 text-[12.5px]">
          <input v-model="umum.sudah_disimpan" type="checkbox" class="mt-0.5 rounded border-stone-300">
          <span>Sandi arsip ini sudah saya simpan di tempat lain (pengelola sandi atau brankas).</span>
        </label>
        <p v-if="umum.errors.sudah_disimpan" class="sm:col-span-2 text-[11px] text-red-600 -mt-2">{{ umum.errors.sudah_disimpan }}</p>

        <label class="sm:col-span-2 flex items-start gap-2 text-[12.5px]">
          <input v-model="umum.sertakan_env" type="checkbox" class="mt-0.5 rounded border-stone-300">
          <span>Sertakan <span class="font-mono">.env</span> dalam backup penuh, dienkripsi dua lapis. Tanpa <span class="font-mono">APP_KEY</span> yang sama,
            data terenkripsi (rahasia 2FA, token Google Drive) tidak terbaca setelah pemulihan ke server baru.</span>
        </label>

        <div class="block sm:col-span-2">
          <span class="block text-[12px] font-semibold text-cam-ink">Penerima pemberitahuan</span>
          <span class="block text-[11.5px] text-stone-600 mt-1">Hanya akun administrator: {{ props.setelan.penerimaBawaan.join(', ') || 'belum ada akun administrator dengan alamat surel' }}.
            Daftar ini mengikuti akun administrator dan tidak bisa diarahkan ke alamat lain.
            <template v-if="!props.mailer"> Mailer masih "log", surel belum benar-benar terkirim.</template></span>
        </div>

        <label class="block">
          <span class="block text-[12px] font-semibold text-cam-ink">Peringatan bila tidak ada backup penuh sukses selama (jam)</span>
          <input v-model.number="umum.ambang_jam" type="number" min="2" max="720" :class="kelas">
        </label>
        <label class="block">
          <span class="block text-[12px] font-semibold text-cam-ink">URL heartbeat <span class="font-normal text-stone-400">(opsional, Healthchecks.io)</span></span>
          <input v-model="umum.heartbeat" type="url" :class="kelas" placeholder="https://hc-ping.com/…">
          <span class="block text-[11px] text-stone-500 mt-1">Dipanggil tiap backup sukses. Bila VPS mati total, layanan itu yang memberi tahu.</span>
          <span v-if="umum.errors.heartbeat" class="block text-[11px] text-red-600 mt-1">{{ umum.errors.heartbeat }}</span>
        </label>

        <div class="sm:col-span-2 grid gap-3 sm:grid-cols-[1fr,auto] items-end border-t border-stone-100 pt-4">
          <label class="block">
            <span class="block text-[12px] font-semibold text-cam-ink">Sandi akun Anda <span class="font-normal text-stone-400">(wajib untuk menyimpan)</span></span>
            <InputSandi v-model="umum.sandi_akun" :kelas="kelas" autocomplete="current-password" label="Sandi akun" required />
            <span v-if="umum.errors.sandi_akun" class="block text-[11px] text-red-600 mt-1">{{ umum.errors.sandi_akun }}</span>
          </label>
          <button type="submit" class="eq-btn-utama text-[12.5px]" :disabled="umum.processing">Simpan pengaturan</button>
        </div>
      </form>
    </section>

    <!-- Jadwal -->
    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[14px] font-bold text-cam-ink">Jadwal</h3>
      <p class="text-[11.5px] text-stone-500 mt-1">Ekspresi cron dalam zona waktu {{ props.zona }}. Dijalankan oleh cron <span class="font-mono">schedule:run</span> yang sudah ada; tidak perlu worker antrian.</p>
      <p class="text-[11px] text-stone-500 mt-1">Contoh: <span v-for="c in contohCron" :key="c[0]" class="mr-3"><span class="font-mono">{{ c[0] }}</span> {{ c[1] }}</span></p>
      <form class="mt-3 space-y-2" @submit.prevent="simpanJadwal">
        <div v-for="(j, i) in jadwal.jadwal" :key="i" class="grid gap-2 sm:grid-cols-[1.4fr,1fr,1fr,auto,auto] items-center" :class="j.hapus ? 'opacity-40' : ''">
          <input v-model="j.nama" type="text" :class="kelas + ' mt-0'" aria-label="Nama jadwal">
          <select v-model="j.profil" :class="kelas + ' mt-0'" aria-label="Profil">
            <option value="penuh">Penuh</option><option value="db">Basis data saja</option><option value="berkas">Berkas saja</option>
          </select>
          <input v-model="j.ekspresi_cron" type="text" :class="kelas + ' mt-0 font-mono'" aria-label="Ekspresi cron">
          <label class="flex items-center gap-1.5 text-[12px]"><input v-model="j.aktif" type="checkbox" class="rounded border-stone-300"> aktif</label>
          <label class="flex items-center gap-1.5 text-[12px] text-red-600"><input v-model="j.hapus" type="checkbox" class="rounded border-stone-300"> hapus</label>
          <p v-if="(jadwal.errors as any)[`jadwal.${i}.ekspresi_cron`]" class="sm:col-span-5 text-[11px] text-red-600">{{ (jadwal.errors as any)[`jadwal.${i}.ekspresi_cron`] }}</p>
        </div>
        <div class="flex gap-2 pt-1">
          <button type="button" class="eq-btn-lain text-[12px]" @click="tambahJadwal">Tambah jadwal</button>
          <button type="submit" class="eq-btn-utama text-[12px]" :disabled="jadwal.processing">Simpan jadwal</button>
        </div>
      </form>
    </section>

    <!-- Tujuan -->
    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[14px] font-bold text-cam-ink">Tujuan penyimpanan dan retensi</h3>
      <p class="text-[11.5px] text-stone-500 mt-1 max-w-3xl">
        Retensi GFS: simpan N backup harian, mingguan, dan bulanan terakhir per profil. Backup terbaru dan yang ditandai permanen tidak pernah dihapus.
      </p>

      <div class="mt-4 space-y-4">
        <div v-for="t in props.tujuan" :key="t.id" class="rounded-xl border border-stone-200 p-4">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <b class="text-[13px] text-cam-ink">{{ t.nama }}</b>
              <span class="ml-2 text-[11px] text-stone-500">{{ t.jenisLabel }}</span>
              <span class="ml-2 text-[11px] font-semibold" :class="warnaStatus[t.status] ?? 'text-stone-500'">{{ labelStatus[t.status] ?? t.status }}</span>
              <p class="text-[11px] text-stone-500 mt-0.5">
                <template v-if="t.akun">{{ t.akun }} · </template>{{ t.jumlah }} arsip<template v-if="t.terakhir"> · terakhir {{ t.terakhir }}</template>
                <template v-if="t.folder"> · folder {{ t.folder }}</template>
              </p>
              <p v-if="t.pesan" class="text-[11px] text-red-600 mt-0.5">{{ t.pesan }}</p>
            </div>
            <div class="flex gap-2">
              <a v-if="t.jenis === 'gdrive'" href="/admin/backup/google/hubungkan" class="eq-btn-lain text-[11.5px]">Hubungkan ulang</a>
              <button type="button" class="eq-btn-lain text-[11.5px]" @click="uji(t)">Uji koneksi</button>
              <button v-if="t.jenis !== 'lokal'" type="button" class="eq-btn-tolak text-[11.5px]" @click="putusId = putusId === t.id ? null : t.id">Putus</button>
            </div>
          </div>

          <form v-if="formTujuan[t.id]" class="mt-3 grid gap-3 sm:grid-cols-6 items-end" @submit.prevent="simpanTujuan(t)">
            <label class="block sm:col-span-2"><span class="block text-[11.5px] font-semibold">Nama</span><input v-model="formTujuan[t.id].nama" type="text" :class="kelas"></label>
            <label class="block"><span class="block text-[11.5px] font-semibold">Harian</span><input v-model.number="formTujuan[t.id].harian" type="number" min="0" :class="kelas"></label>
            <label class="block"><span class="block text-[11.5px] font-semibold">Mingguan</span><input v-model.number="formTujuan[t.id].mingguan" type="number" min="0" :class="kelas"></label>
            <label class="block"><span class="block text-[11.5px] font-semibold">Bulanan</span><input v-model.number="formTujuan[t.id].bulanan" type="number" min="0" :class="kelas"></label>
            <label class="flex items-center gap-1.5 text-[12px] pb-2"><input v-model="formTujuan[t.id].aktif" type="checkbox" class="rounded border-stone-300" :disabled="t.jenis === 'lokal'"> aktif</label>

            <template v-if="t.jenis === 's3'">
              <label class="block sm:col-span-3"><span class="block text-[11.5px] font-semibold">Endpoint</span><input v-model="formTujuan[t.id].endpoint" type="url" :class="kelas"></label>
              <label class="block sm:col-span-2"><span class="block text-[11.5px] font-semibold">Bucket</span><input v-model="formTujuan[t.id].bucket" type="text" :class="kelas"></label>
              <label class="block"><span class="block text-[11.5px] font-semibold">Region</span><input v-model="formTujuan[t.id].region" type="text" :class="kelas"></label>
              <label class="block sm:col-span-2"><span class="block text-[11.5px] font-semibold">Folder</span><input v-model="formTujuan[t.id].folder" type="text" :class="kelas"></label>
              <label class="block sm:col-span-2"><span class="block text-[11.5px] font-semibold">Access key <span class="font-normal text-stone-400">(kosong = tetap)</span></span><input v-model="formTujuan[t.id].key" type="text" autocomplete="off" :class="kelas"></label>
              <label class="block sm:col-span-2"><span class="block text-[11.5px] font-semibold">Secret <span class="font-normal text-stone-400">(kosong = tetap)</span></span>
                <InputSandi v-model="formTujuan[t.id].secret" :kelas="kelas" autocomplete="off" label="Secret S3" />
              </label>
            </template>
            <template v-if="t.jenis === 'gas'">
              <label class="block sm:col-span-4"><span class="block text-[11.5px] font-semibold">URL aplikasi web Apps Script</span><input v-model="formTujuan[t.id].url" type="url" class="font-mono" :class="kelas"></label>
              <label class="block sm:col-span-2"><span class="block text-[11.5px] font-semibold">Kata rahasia <span class="font-normal text-stone-400">(kosong = tetap)</span></span><input v-model="formTujuan[t.id].rahasia" type="text" autocomplete="off" class="font-mono" :class="kelas"></label>
            </template>
            <template v-if="t.jenis === 'sftp'">
              <label class="block sm:col-span-3"><span class="block text-[11.5px] font-semibold">Host</span><input v-model="formTujuan[t.id].host" type="text" :class="kelas"></label>
              <label class="block"><span class="block text-[11.5px] font-semibold">Port</span><input v-model.number="formTujuan[t.id].port" type="number" min="1" :class="kelas"></label>
              <label class="block sm:col-span-2"><span class="block text-[11.5px] font-semibold">Pengguna</span><input v-model="formTujuan[t.id].user" type="text" :class="kelas"></label>
              <label class="block sm:col-span-2"><span class="block text-[11.5px] font-semibold">Folder</span><input v-model="formTujuan[t.id].folder" type="text" :class="kelas"></label>
              <label class="block sm:col-span-4"><span class="block text-[11.5px] font-semibold">Sidik kunci host <span class="font-normal text-stone-400">(hasil ssh-keyscan, disarankan)</span></span>
                <input v-model="formTujuan[t.id].known_hosts" type="text" class="font-mono" :class="kelas"></label>
              <div v-if="t.sftp?.kunci_publik" class="sm:col-span-6">
                <span class="block text-[11.5px] font-semibold">Kunci publik untuk <span class="font-mono">~/.ssh/authorized_keys</span> di server tujuan</span>
                <textarea readonly rows="2" class="font-mono text-[11px]" :class="kelas" :value="t.sftp.kunci_publik"></textarea>
              </div>
              <label class="sm:col-span-6 flex items-center gap-1.5 text-[12px]"><input v-model="formTujuan[t.id].kunci_baru" type="checkbox" class="rounded border-stone-300"> Buat ulang kunci SSH (kunci lama tidak berlaku lagi)</label>
            </template>
            <div class="sm:col-span-6 flex items-center gap-3">
              <button type="submit" class="eq-btn-utama text-[12px]" :disabled="formTujuan[t.id].processing">Simpan</button>
              <span v-for="(e, k) in formTujuan[t.id].errors" :key="k" class="text-[11px] text-red-600">{{ e }}</span>
            </div>
          </form>

          <form v-if="putusId === t.id" class="mt-3 rounded-xl border border-red-200 bg-red-50/40 p-3 grid gap-2 sm:grid-cols-[1fr,auto] items-end" @submit.prevent="hapusTujuan(t)">
            <label class="block text-[12px]">Putus {{ t.nama }}? Berkas yang sudah ada di sana tidak dihapus. Ketik sandi akun:
              <InputSandi v-model="putus.sandi_akun" :kelas="kelas" autocomplete="current-password" label="Sandi akun" required />
              <span v-if="putus.errors.sandi_akun" class="block text-[11px] text-red-600 mt-1">{{ putus.errors.sandi_akun }}</span>
            </label>
            <button type="submit" class="eq-btn-tolak text-[12px]" :disabled="putus.processing">Putus tujuan</button>
          </form>
        </div>
      </div>

      <div class="mt-5 grid gap-4 md:grid-cols-2">
        <div class="rounded-xl border border-dashed border-stone-300 p-4">
          <b class="text-[13px] text-cam-ink">Google Drive</b>
          <p class="text-[11.5px] text-stone-500 mt-1 leading-relaxed">
            Salinan ke Drive akun Gmail Anda (gratis 15 GB, dibagi dengan Gmail dan Foto). Izin yang diminta hanya <span class="font-mono">drive.file</span>:
            aplikasi hanya bisa melihat berkas yang dibuatnya sendiri.
          </p>
          <template v-if="props.google.siap">
            <a v-if="!adaDrive" href="/admin/backup/google/hubungkan" class="eq-btn-utama text-[12px] mt-3 inline-block">Hubungkan Google Drive</a>
            <p v-else class="text-[11.5px] text-emerald-700 mt-2">Sudah terhubung; lihat daftar di atas.</p>
          </template>
          <div v-else class="mt-2 text-[11.5px] text-amber-800 leading-relaxed">
            Isi dulu <span class="font-mono">GOOGLE_DRIVE_CLIENT_ID</span> dan <span class="font-mono">GOOGLE_DRIVE_CLIENT_SECRET</span> di .env server.
            Redirect URI yang didaftarkan di Google Cloud: <span class="font-mono break-all">{{ props.google.kembali }}</span>.
            Layar persetujuan OAuth harus berstatus <b>In production</b>; pada status Testing, Google memutus akses setelah 7 hari.
          </div>
        </div>

        <div class="rounded-xl border border-dashed border-stone-300 p-4">
          <b class="text-[13px] text-cam-ink">S3 / Cloudflare R2</b>
          <p class="text-[11.5px] text-stone-500 mt-1 leading-relaxed">Salinan kedua di luar VPS untuk data besar. R2 gratis 10 GB per bulan dan unduhnya gratis.
            Buat kunci API khusus untuk satu bucket.</p>
          <p v-if="!props.s3Paket" class="mt-2 text-[11.5px] text-amber-800">Paket <span class="font-mono">league/flysystem-aws-s3-v3</span> belum terpasang di server. Tujuan bisa diisi sekarang, tetapi pengiriman menunggu paket itu dipasang.</p>
          <button v-if="!baruS3" type="button" class="eq-btn-lain text-[12px] mt-3" @click="baruS3 = buatForm(null, 's3')">Tambah tujuan S3/R2</button>
          <form v-else class="mt-3 grid gap-2 sm:grid-cols-2" @submit.prevent="simpanBaru">
            <label class="block sm:col-span-2"><span class="block text-[11.5px] font-semibold">Nama</span><input v-model="baruS3.nama" type="text" :class="kelas"></label>
            <label class="block sm:col-span-2"><span class="block text-[11.5px] font-semibold">Endpoint</span><input v-model="baruS3.endpoint" type="url" :class="kelas" placeholder="https://<akun>.r2.cloudflarestorage.com"></label>
            <label class="block"><span class="block text-[11.5px] font-semibold">Bucket</span><input v-model="baruS3.bucket" type="text" :class="kelas"></label>
            <label class="block"><span class="block text-[11.5px] font-semibold">Region</span><input v-model="baruS3.region" type="text" :class="kelas"></label>
            <label class="block"><span class="block text-[11.5px] font-semibold">Access key</span><input v-model="baruS3.key" type="text" autocomplete="off" :class="kelas"></label>
            <label class="block"><span class="block text-[11.5px] font-semibold">Secret</span><InputSandi v-model="baruS3.secret" :kelas="kelas" autocomplete="off" label="Secret S3" /></label>
            <div class="sm:col-span-2 flex flex-wrap items-center gap-2">
              <button type="submit" class="eq-btn-utama text-[12px]" :disabled="baruS3.processing">Simpan tujuan</button>
              <button type="button" class="eq-btn-lain text-[12px]" @click="baruS3 = null">Batal</button>
              <span v-for="(e, k) in baruS3.errors" :key="k" class="text-[11px] text-red-600">{{ e }}</span>
            </div>
          </form>
        </div>

        <div class="rounded-xl border border-dashed border-stone-300 p-4 md:col-span-2">
          <b class="text-[13px] text-cam-ink">Google Drive lewat Apps Script</b>
          <p class="text-[11.5px] text-stone-500 mt-1 leading-relaxed">Tanpa Google Cloud Console. Tempel skrip di bawah di script.google.com dengan akun Drive tujuan, isi <span class="font-mono">RAHASIA</span> dengan kata rahasia formulir ini dan <span class="font-mono">FOLDER_ID</span> dengan ID folder Drive (bagian alamat folder sesudah <span class="font-mono">/folders/</span>).
            Terapkan sebagai Aplikasi web (jalankan sebagai: Saya, akses: Siapa saja), lalu tempel URL <span class="font-mono">/exec</span>-nya di sini dan tekan Uji koneksi.</p>
          <button v-if="!baruGas" type="button" class="eq-btn-lain text-[12px] mt-3" @click="baruGas = buatForm(null, 'gas')">Tambah tujuan Drive (Apps Script)</button>
          <form v-else class="mt-3 grid gap-2 sm:grid-cols-4" @submit.prevent="simpanBaruGas">
            <label class="block sm:col-span-2"><span class="block text-[11.5px] font-semibold">Nama</span><input v-model="baruGas.nama" type="text" :class="kelas"></label>
            <label class="block sm:col-span-2"><span class="block text-[11.5px] font-semibold">Kata rahasia <span class="font-normal text-stone-400">(salin ke RAHASIA di skrip)</span></span><input v-model="baruGas.rahasia" type="text" autocomplete="off" class="font-mono" :class="kelas"></label>
            <label class="block sm:col-span-4"><span class="block text-[11.5px] font-semibold">URL aplikasi web</span><input v-model="baruGas.url" type="url" class="font-mono" :class="kelas" placeholder="https://script.google.com/macros/s/.../exec"></label>
            <div class="sm:col-span-4 flex flex-wrap items-center gap-2">
              <button type="submit" class="eq-btn-utama text-[12px]" :disabled="baruGas.processing">Simpan tujuan</button>
              <button type="button" class="eq-btn-lain text-[12px]" @click="baruGas = null">Batal</button>
              <span v-for="(e, k) in baruGas.errors" :key="k" class="text-[11px] text-red-600">{{ e }}</span>
            </div>
          </form>
          <details class="mt-3">
            <summary class="text-[12px] font-semibold cursor-pointer">Lihat skrip Apps Script</summary>
            <pre class="mt-2 max-h-80 overflow-auto rounded-lg border border-stone-200 bg-stone-50 p-2 text-[11px] leading-snug select-all">{{ props.skripDrive }}</pre>
          </details>
        </div>

        <div class="rounded-xl border border-dashed border-stone-300 p-4 md:col-span-2">
          <b class="text-[13px] text-cam-ink">Server lain (SFTP)</b>
          <p class="text-[11.5px] text-stone-500 mt-1 leading-relaxed">Salinan ke VPS lain milik sendiri, dikirim dengan rclone. EQOHSEE membuat kunci SSH saat tujuan disimpan;
            tempel kunci publiknya ke <span class="font-mono">~/.ssh/authorized_keys</span> pengguna khusus backup di server tujuan (bukan root), lalu tekan Uji koneksi.</p>
          <p v-if="!props.rclone" class="mt-2 text-[11.5px] text-amber-800">rclone belum terpasang di server. Pasang dulu: <span class="font-mono">apt install rclone</span>.</p>
          <button v-if="!baruSftp" type="button" class="eq-btn-lain text-[12px] mt-3" @click="baruSftp = buatForm(null, 'sftp')">Tambah tujuan SFTP</button>
          <form v-else class="mt-3 grid gap-2 sm:grid-cols-4" @submit.prevent="simpanBaruSftp">
            <label class="block sm:col-span-2"><span class="block text-[11.5px] font-semibold">Nama</span><input v-model="baruSftp.nama" type="text" :class="kelas"></label>
            <label class="block sm:col-span-2"><span class="block text-[11.5px] font-semibold">Folder</span><input v-model="baruSftp.folder" type="text" :class="kelas" placeholder="backup/eqohsee"></label>
            <label class="block sm:col-span-2"><span class="block text-[11.5px] font-semibold">Host</span><input v-model="baruSftp.host" type="text" :class="kelas" placeholder="203.0.113.10"></label>
            <label class="block"><span class="block text-[11.5px] font-semibold">Port</span><input v-model.number="baruSftp.port" type="number" min="1" :class="kelas"></label>
            <label class="block"><span class="block text-[11.5px] font-semibold">Pengguna</span><input v-model="baruSftp.user" type="text" :class="kelas" placeholder="backup"></label>
            <label class="block sm:col-span-4"><span class="block text-[11.5px] font-semibold">Sidik kunci host <span class="font-normal text-stone-400">(opsional: ssh-keyscan -t ed25519 HOST)</span></span>
              <input v-model="baruSftp.known_hosts" type="text" class="font-mono" :class="kelas"></label>
            <div class="sm:col-span-4 flex flex-wrap items-center gap-2">
              <button type="submit" class="eq-btn-utama text-[12px]" :disabled="baruSftp.processing">Simpan tujuan</button>
              <button type="button" class="eq-btn-lain text-[12px]" @click="baruSftp = null">Batal</button>
              <span v-for="(e, k) in baruSftp.errors" :key="k" class="text-[11px] text-red-600">{{ e }}</span>
            </div>
          </form>
        </div>
      </div>
    </section>
  </div>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
