<script setup lang="ts">
/*
  Jam kerja harian — pembagi FR dan SR.

  Admin site / timekeeper mengisi hadir per area, golongan, dan shift
  untuk SATU tanggal; jam reguler = hadir × durasi shift, ditambah
  lembur, dikurangi izin. Rantai persetujuannya: draf → diajukan →
  diverifikasi HSE → disetujui KTT/PJO. Hanya yang disetujui masuk FR/SR.

  Pagar kelelahan: rata-rata jam per orang melebihi batas per shift
  ditolak server kecuali alasan darurat diisi — pratinjaunya
  ditampilkan di sini sebelum disimpan, dengan rumus yang sama.
*/
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import NavGrup from '../../Components/Aplikasi/NavGrup.vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';
import { n } from '../../energi';
import { alamat } from './bantu';
import './statistik.css';

type Baris = { area: string; kategori: string; shift: string; hadir: number | string; durasi_shift: number | string; jam_lembur: number | string; jam_izin: number | string; alasan_darurat: string; catatan: string };

const props = propHalaman();
const app = computed(() => props.aplikasi);
const izin = computed(() => props.izin ?? {});
const setelan = computed(() => props.setelan ?? { durasi: {}, batas_jam_shift: 14, batas_jam_minggu: 60, jam_tenggat: '09:00' });
const pilihan = computed(() => props.pilihan ?? { perusahaan: [], area: [], kategori: [], shift: [] });
const kelelahan = computed<any[]>(() => props.kelelahan ?? []);
const { dialog, tanya, minta, batal, lanjut } = useDialog();

const STATUS: Record<string, { label: string; kelas: string }> = {
  draf: { label: 'Draf', kelas: 'st-abu' }, diajukan: { label: 'Diajukan', kelas: 'st-biru' }, diverifikasi: { label: 'Diverifikasi HSE', kelas: 'st-ungu' },
  disetujui: { label: 'Disetujui', kelas: 'st-hijau' }, ditolak: { label: 'Ditolak', kelas: 'st-merah' },
};
const label = (s: string) => STATUS[s]?.label ?? s;
const kelas = (s: string) => STATUS[s]?.kelas ?? 'st-abu';

/* ── navigasi tanggal ── */
function keTanggal(t: string) {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(t)) return;
  const q = Object.fromEntries(new URLSearchParams(window.location.search));
  router.get('/statistik/manpower', { ...q, tanggal: t }, { preserveScroll: true });
}
function geser(hari: number) {
  const d = new Date(`${props.tanggal}T00:00:00`);
  d.setDate(d.getDate() + hari);
  const t = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  if (t > props.kemarin) return;
  keTanggal(t);
}
const namaBulan = computed(() => new Date(`${props.bulan}-01T00:00:00`).toLocaleDateString('id-ID', { month: 'long', year: 'numeric' }));
const namaTanggal = computed(() => new Date(`${props.tanggal}T00:00:00`).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }));

/* ── formulir harian ── */
const perusahaan = ref<string>('');
const isian = reactive<{ baris: Baris[] }>({ baris: [] });
const galat = ref<Record<string, string>>({});
const sibuk = ref(false);

const barisTanggal = computed<any[]>(() => props.baris ?? []);
const milikPerusahaan = (p: string) => barisTanggal.value.filter(b => b.milik && (b.tertulis ?? '') === p);

function barisKosong(shift?: string): Baris {
  return { area: '', kategori: 'Operator', shift: shift ?? pilihan.value.shift[0] ?? 'Siang', hadir: '', durasi_shift: '', jam_lembur: '', jam_izin: '', alasan_darurat: '', catatan: '' };
}
function muat() {
  const ada = milikPerusahaan(perusahaan.value).filter(b => ['draf', 'ditolak'].includes(b.status));
  isian.baris = ada.length
    ? ada.map(b => ({ area: b.area ?? '', kategori: b.kategori, shift: b.shift, hadir: b.hadir, durasi_shift: b.durasi_shift ?? '', jam_lembur: b.jam_lembur || '', jam_izin: b.jam_izin || '', alasan_darurat: b.alasan_darurat ?? '', catatan: b.catatan ?? '' }))
    : pilihan.value.shift.map((s: string) => barisKosong(s));
  galat.value = {};
}
watch(() => [props.tanggal, perusahaan.value, barisTanggal.value.length], muat, { immediate: true });

const terkunci = computed(() => milikPerusahaan(perusahaan.value).filter(b => !['draf', 'ditolak'].includes(b.status)));

function hitung(b: Baris) {
  const hadir = Math.max(0, Number(b.hadir) || 0);
  const durasi = Number(b.durasi_shift) || Number(setelan.value.durasi[b.shift] ?? 0);
  const reguler = hadir * durasi;
  const total = Math.max(0, reguler + Math.max(0, Number(b.jam_lembur) || 0) - Math.max(0, Number(b.jam_izin) || 0));
  const perOrang = hadir > 0 ? total / hadir : 0;
  return { reguler, total, perOrang, lelah: perOrang > Number(setelan.value.batas_jam_shift) };
}
const jumlah = computed(() => isian.baris.reduce((a, b) => ({ hadir: a.hadir + (Number(b.hadir) || 0), jam: a.jam + hitung(b).total }), { hadir: 0, jam: 0 }));

function simpan(ajukan: boolean) {
  sibuk.value = true;
  galat.value = {};
  router.post(alamat('/statistik/manpower', props.perusahaan), { tanggal: props.tanggal, perusahaan: perusahaan.value, ajukan, baris: isian.baris }, {
    preserveScroll: true,
    onError: (e) => { galat.value = e as Record<string, string>; },
    onFinish: () => { sibuk.value = false; },
  });
}
const galatUmum = computed(() => Object.entries(galat.value).filter(([k]) => !/^baris\.\d+\./.test(k)).map(([, v]) => v));
const galatBaris = (i: number, k: string) => galat.value[`baris.${i}.${k}`];

/* ── keputusan berjenjang ── */
const pilih = ref<number[]>([]);
const antrean = computed<any[]>(() => props.antrean ?? []);
function centangSemua(daftar: any[], status: string[]) {
  const id = daftar.filter(b => status.includes(b.status)).map(b => b.id);
  pilih.value = id.every(i => pilih.value.includes(i)) ? pilih.value.filter(i => !id.includes(i)) : [...new Set([...pilih.value, ...id])];
}
async function putuskan(aksi: 'verifikasi' | 'setujui' | 'tolak' | 'buka', id?: number[]) {
  const daftar = id ?? pilih.value;
  if (!daftar.length) return;
  let catatan: string | null = null;
  if (aksi === 'tolak' || aksi === 'buka') {
    catatan = await minta({ judul: aksi === 'tolak' ? `Tolak ${daftar.length} baris` : `Buka kembali ${daftar.length} baris`, label: aksi === 'tolak' ? 'Alasan penolakan' : 'Alasan membuka kembali', jenis: 'panjang', wajib: true, labelAksi: aksi === 'tolak' ? 'Tolak' : 'Buka', nada: 'bahaya' });
    if (catatan === null) return;
  } else if (!await tanya({ judul: aksi === 'setujui' ? 'Setujui jam kerja' : 'Verifikasi jam kerja', pesan: `${daftar.length} baris akan ${aksi === 'setujui' ? 'disetujui dan masuk perhitungan FR/SR' : 'diverifikasi dan diteruskan ke KTT/PJO'}.`, labelAksi: aksi === 'setujui' ? 'Setujui' : 'Verifikasi' })) return;
  router.post(alamat('/statistik/manpower/putuskan', props.perusahaan), { id: daftar, aksi, catatan }, { preserveScroll: true, onSuccess: () => { pilih.value = []; } });
}
async function hapusBaris(b: any) {
  if (!await tanya({ judul: 'Hapus baris jam kerja', pesan: `${b.perusahaan} · ${b.kategori} · ${b.shift}${b.area ? ' · ' + b.area : ''} pada ${b.tanggal}.`, labelAksi: 'Hapus', nada: 'bahaya' })) return;
  router.delete(alamat(`/statistik/manpower/${b.id}`, props.perusahaan), { preserveScroll: true });
}

/* ── kalender bulan ── */
const hariBulan = computed(() => Array.from({ length: props.hariBulan ?? 30 }, (_, i) => i + 1));
const kalender = computed<Record<string, Record<string, any>>>(() => props.kalender ?? {});
const tglBulan = (h: number) => `${props.bulan}-${String(h).padStart(2, '0')}`;
const WARNA_KAL: Record<string, string> = { disetujui: 'k-setuju', diverifikasi: 'k-verif', diajukan: 'k-aju', draf: 'k-draf', ditolak: 'k-tolak' };

/* ── impor & setelan ── */
const berkas = ref<File | null>(null);
function impor() {
  if (!berkas.value) return;
  router.post(alamat('/statistik/manpower/impor', props.perusahaan), { berkas: berkas.value }, { forceFormData: true, preserveScroll: true, onSuccess: () => { berkas.value = null; } });
}
const panelSetelan = ref(false);
const setelanIsian = reactive<{ durasi: { nama: string; jam: number | string }[]; batas_jam_shift: number | string; batas_jam_minggu: number | string; jam_tenggat: string }>({ durasi: [], batas_jam_shift: 14, batas_jam_minggu: 60, jam_tenggat: '09:00' });
function bukaSetelan() {
  setelanIsian.durasi = Object.entries(setelan.value.durasi).map(([nama, jam]) => ({ nama, jam: jam as number }));
  setelanIsian.batas_jam_shift = setelan.value.batas_jam_shift;
  setelanIsian.batas_jam_minggu = setelan.value.batas_jam_minggu;
  setelanIsian.jam_tenggat = setelan.value.jam_tenggat;
  panelSetelan.value = true;
}
function simpanSetelan() {
  router.put(alamat('/statistik/setelan', props.perusahaan), {
    durasi: Object.fromEntries(setelanIsian.durasi.filter(d => d.nama.trim()).map(d => [d.nama.trim(), d.jam])),
    batas_jam_shift: setelanIsian.batas_jam_shift, batas_jam_minggu: setelanIsian.batas_jam_minggu, jam_tenggat: setelanIsian.jam_tenggat,
  }, { preserveScroll: true, onSuccess: () => { panelSetelan.value = false; } });
}
</script>

<template>
  <Head title="Jam Kerja Harian · OHSEC Statistik" />
  <div class="space-y-4">
    <section class="flex flex-wrap items-center justify-between gap-3">
      <NavGrup :aplikasi="app.kunci" :nav="props.nav" grup="Keselamatan" aktif="_manpower" :tambahan="props.halaman?.Keselamatan ?? []" />
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" />
    </section>

    <Kartu :judul="namaTanggal" :ket="props.subjudul" ikon="clock" warna="toska">
      <template #aksi>
        <div class="flex flex-wrap items-end gap-2 st-tanpa-cetak">
          <button type="button" class="eq-btn-mini" @click="geser(-1)">‹ Hari sebelumnya</button>
          <label class="st-label">Tanggal
            <input type="date" class="st-isian kecil" :value="props.tanggal" :max="props.kemarin" @change="keTanggal(($event.target as HTMLInputElement).value)">
          </label>
          <button type="button" class="eq-btn-mini" :disabled="props.tanggal >= props.kemarin" @click="geser(1)">Hari berikutnya ›</button>
          <button v-if="props.tanggal !== props.kemarin" type="button" class="eq-btn-mini" @click="keTanggal(props.kemarin)">Kemarin</button>
        </div>
      </template>

      <p class="st-catatan mb-4">
        Batas lapor H+1 pukul {{ setelan.jam_tenggat }} waktu tambang. Durasi shift:
        <template v-for="(j, s, i) in setelan.durasi" :key="s">{{ i ? ', ' : '' }}{{ s }} {{ n(j, 1) }} jam</template>.
        Batas kelelahan {{ n(setelan.batas_jam_shift, 0) }} jam per orang per shift dan {{ n(setelan.batas_jam_minggu, 0) }} jam per minggu.
        <button v-if="izin.master" type="button" class="st-tautan ml-1" @click="bukaSetelan">Ubah setelan</button>
      </p>

      <form v-if="izin.tambah" class="space-y-3" @submit.prevent="simpan(false)">
        <div class="flex flex-wrap items-end gap-3">
          <label class="st-label grow basis-[260px]">Perusahaan (kosongkan untuk akun sendiri)
            <input v-model="perusahaan" type="text" class="st-isian" list="st-perusahaan" maxlength="150" placeholder="Nama IUP / IUJP / subkon">
          </label>
          <datalist id="st-perusahaan"><option v-for="p in pilihan.perusahaan" :key="p" :value="p" /></datalist>
          <p class="text-[12px] text-stone-500 pb-2">Σ hadir <b class="num text-cam-ink">{{ n(jumlah.hadir, 0) }}</b> · Σ jam <b class="num text-cam-ink">{{ n(jumlah.jam, 1) }}</b></p>
        </div>

        <p v-if="terkunci.length" class="st-catatan peringatan">
          {{ terkunci.length }} baris tanggal ini sudah {{ [...new Set(terkunci.map(b => label(b.status).toLowerCase()))].join(' / ') }} dan tidak ikut disunting di sini.
        </p>
        <p v-for="g in galatUmum" :key="g" class="st-galat">{{ g }}</p>

        <div class="overflow-x-auto -mx-5">
          <table class="st-tabel">
            <thead>
              <tr><th>Area</th><th>Golongan</th><th>Shift</th><th class="text-right">Hadir</th><th class="text-right">Durasi (jam)</th><th class="text-right">Lembur</th><th class="text-right">Izin</th><th class="text-right">Jam total</th><th class="text-right">Jam/orang</th><th /></tr>
            </thead>
            <tbody>
              <template v-for="(b, i) in isian.baris" :key="i">
                <tr>
                  <td class="min-w-[150px]">
                    <label class="st-label"><span class="sr-only block">Area baris {{ i + 1 }}</span>
                      <input v-model="b.area" type="text" class="st-isian kecil" list="st-area" maxlength="120" placeholder="Pit / area">
                    </label>
                    <span v-if="galatBaris(i, 'area')" class="st-galat">{{ galatBaris(i, 'area') }}</span>
                  </td>
                  <td>
                    <label class="st-label"><span class="sr-only block">Golongan baris {{ i + 1 }}</span>
                      <select v-model="b.kategori" class="st-isian kecil"><option v-for="k in pilihan.kategori" :key="k" :value="k">{{ k }}</option></select>
                    </label>
                  </td>
                  <td>
                    <label class="st-label"><span class="sr-only block">Shift baris {{ i + 1 }}</span>
                      <select v-model="b.shift" class="st-isian kecil"><option v-for="s in pilihan.shift" :key="s" :value="s">{{ s }}</option></select>
                    </label>
                  </td>
                  <td class="w-[92px]">
                    <label class="st-label"><span class="sr-only block">Hadir baris {{ i + 1 }}</span>
                      <input v-model="b.hadir" type="number" min="0" step="1" class="st-isian kecil num text-right" required>
                    </label>
                    <span v-if="galatBaris(i, 'hadir')" class="st-galat">{{ galatBaris(i, 'hadir') }}</span>
                  </td>
                  <td class="w-[92px]">
                    <label class="st-label"><span class="sr-only block">Durasi shift baris {{ i + 1 }}</span>
                      <input v-model="b.durasi_shift" type="number" min="0" max="24" step="0.5" class="st-isian kecil num text-right" :placeholder="String(setelan.durasi[b.shift] ?? '')">
                    </label>
                  </td>
                  <td class="w-[92px]">
                    <label class="st-label"><span class="sr-only block">Jam lembur baris {{ i + 1 }}</span>
                      <input v-model="b.jam_lembur" type="number" min="0" step="0.5" class="st-isian kecil num text-right" placeholder="0">
                    </label>
                  </td>
                  <td class="w-[92px]">
                    <label class="st-label"><span class="sr-only block">Jam izin baris {{ i + 1 }}</span>
                      <input v-model="b.jam_izin" type="number" min="0" step="0.5" class="st-isian kecil num text-right" placeholder="0">
                    </label>
                  </td>
                  <td class="text-right num font-bold">{{ n(hitung(b).total, 1) }}</td>
                  <td class="text-right num" :class="{ 'text-red-600 font-black': hitung(b).lelah }">{{ n(hitung(b).perOrang, 2) }}</td>
                  <td class="text-right"><button type="button" class="eq-btn-mini bahaya" :aria-label="`Buang baris ${i + 1}`" @click="isian.baris.splice(i, 1)">×</button></td>
                </tr>
                <tr v-if="hitung(b).lelah || b.alasan_darurat || galatBaris(i, 'alasan_darurat')">
                  <td colspan="10">
                    <label class="st-label">Alasan darurat — rata-rata {{ n(hitung(b).perOrang, 2) }} jam per orang melebihi batas {{ n(setelan.batas_jam_shift, 0) }} jam
                      <input v-model="b.alasan_darurat" type="text" class="st-isian kecil" maxlength="300" placeholder="Mis. penanganan longsor, evakuasi, perbaikan darurat">
                    </label>
                    <span v-if="galatBaris(i, 'alasan_darurat')" class="st-galat">{{ galatBaris(i, 'alasan_darurat') }}</span>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
        <datalist id="st-area"><option v-for="a in pilihan.area" :key="a.kode" :value="a.kode">{{ a.nama }}</option></datalist>

        <div class="flex flex-wrap items-center gap-2">
          <button type="button" class="eq-btn-mini" @click="isian.baris.push(barisKosong())">+ Baris</button>
          <span class="grow" />
          <button type="submit" class="eq-btn-lain" :disabled="sibuk || !isian.baris.length">Simpan draf</button>
          <button type="button" class="eq-btn-utama" :disabled="sibuk || !isian.baris.length" @click="simpan(true)">Simpan &amp; ajukan</button>
        </div>
      </form>
      <p v-else class="st-catatan">Peran Anda hanya dapat melihat jam kerja.</p>
    </Kartu>

    <Kartu judul="Jam kerja tanggal ini" :ket="`${barisTanggal.length} baris dari seluruh perusahaan dalam lingkup`" ikon="list-checks" warna="biru" rapat>
      <template #aksi>
        <div class="flex flex-wrap gap-2 st-tanpa-cetak">
          <button v-if="izin.verifikasi" type="button" class="eq-btn-mini" :disabled="!pilih.length" @click="putuskan('verifikasi')">Verifikasi</button>
          <button v-if="izin.setujui" type="button" class="eq-btn-mini" :disabled="!pilih.length" @click="putuskan('setujui')">Setujui</button>
          <button v-if="izin.verifikasi || izin.setujui" type="button" class="eq-btn-mini bahaya" :disabled="!pilih.length" @click="putuskan('tolak')">Tolak</button>
        </div>
      </template>
      <div class="overflow-x-auto">
        <table class="st-tabel">
          <thead>
            <tr>
              <th v-if="izin.verifikasi || izin.setujui" class="w-8">
                <label class="st-label"><span class="sr-only block">Pilih semua yang menunggu</span><input type="checkbox" @change="centangSemua(barisTanggal, ['diajukan', 'diverifikasi'])"></label>
              </th>
              <th>Perusahaan</th><th>Area</th><th>Golongan · Shift</th><th class="text-right">Hadir</th><th class="text-right">Jam total</th><th class="text-right">Jam/orang</th><th>Status</th><th />
            </tr>
          </thead>
          <tbody>
            <tr v-for="b in barisTanggal" :key="b.id">
              <td v-if="izin.verifikasi || izin.setujui">
                <label v-if="['diajukan', 'diverifikasi'].includes(b.status)" class="st-label"><span class="sr-only block">Pilih baris {{ b.id }}</span><input v-model="pilih" type="checkbox" :value="b.id"></label>
              </td>
              <td class="font-bold text-cam-ink">{{ b.perusahaan }}</td>
              <td>{{ b.area || '—' }}</td>
              <td>{{ b.kategori }} · {{ b.shift }}</td>
              <td class="text-right num">{{ n(b.hadir, 0) }}</td>
              <td class="text-right num">{{ n(b.jam_total, 1) }}</td>
              <td class="text-right num">{{ n(b.per_orang, 2) }}<p v-if="b.alasan_darurat" class="text-[10.5px] text-amber-700 text-left">{{ b.alasan_darurat }}</p></td>
              <td><span class="st-pita" :class="kelas(b.status)">{{ label(b.status) }}</span><p v-if="b.status === 'ditolak' && b.catatan" class="text-[10.5px] text-red-700 mt-1">{{ b.catatan }}</p></td>
              <td class="text-right whitespace-nowrap">
                <button v-if="izin.setujui && b.status === 'disetujui'" type="button" class="eq-btn-mini" @click="putuskan('buka', [b.id])">Buka</button>
                <button v-if="b.milik && izin.hapus && ['draf', 'ditolak'].includes(b.status)" type="button" class="eq-btn-mini bahaya" @click="hapusBaris(b)">Hapus</button>
              </td>
            </tr>
            <tr v-if="!barisTanggal.length"><td colspan="9" class="st-kosong">Belum ada jam kerja untuk tanggal ini.</td></tr>
          </tbody>
        </table>
      </div>
    </Kartu>

    <Kartu v-if="(izin.verifikasi || izin.setujui) && antrean.length" judul="Antrean persetujuan" :ket="`${antrean.length} baris menunggu dari semua tanggal`" ikon="clipboard-check" warna="ungu" rapat>
      <template #aksi>
        <div class="flex flex-wrap gap-2">
          <button type="button" class="eq-btn-mini" @click="centangSemua(antrean, izin.setujui ? ['diajukan', 'diverifikasi'] : ['diajukan'])">Pilih semua</button>
          <button v-if="izin.verifikasi" type="button" class="eq-btn-mini" :disabled="!pilih.length" @click="putuskan('verifikasi')">Verifikasi</button>
          <button v-if="izin.setujui" type="button" class="eq-btn-mini" :disabled="!pilih.length" @click="putuskan('setujui')">Setujui</button>
        </div>
      </template>
      <div class="overflow-x-auto max-h-[420px]">
        <table class="st-tabel">
          <thead><tr><th class="w-8" /><th>Tanggal</th><th>Perusahaan</th><th>Golongan · Shift · Area</th><th class="text-right">Hadir</th><th class="text-right">Jam</th><th>Status</th></tr></thead>
          <tbody>
            <tr v-for="b in antrean" :key="b.id">
              <td><label class="st-label"><span class="sr-only block">Pilih antrean {{ b.id }}</span><input v-model="pilih" type="checkbox" :value="b.id"></label></td>
              <td class="num whitespace-nowrap"><button type="button" class="st-tautan" @click="keTanggal(b.tanggal)">{{ b.tanggal }}</button></td>
              <td class="font-bold text-cam-ink">{{ b.perusahaan }}</td>
              <td>{{ b.kategori }} · {{ b.shift }}<template v-if="b.area"> · {{ b.area }}</template></td>
              <td class="text-right num">{{ n(b.hadir, 0) }}</td>
              <td class="text-right num">{{ n(b.jam_total, 1) }}</td>
              <td><span class="st-pita" :class="kelas(b.status)">{{ label(b.status) }}</span></td>
            </tr>
          </tbody>
        </table>
      </div>
    </Kartu>

    <Kartu v-if="kelelahan.length" judul="Peringatan kelelahan mingguan" :ket="`Rata-rata jam per orang tujuh hari terakhir melebihi ${n(setelan.batas_jam_minggu, 0)} jam`" ikon="triangle-alert" warna="merah" rapat>
      <table class="st-tabel">
        <thead><tr><th>Perusahaan</th><th>Area</th><th>Golongan</th><th class="text-right">Jam/orang (7 hari)</th><th class="text-right">Hari terlapor</th></tr></thead>
        <tbody>
          <tr v-for="k in kelelahan" :key="`${k.perusahaan}|${k.area}|${k.kategori}`">
            <td class="font-bold text-cam-ink">{{ k.perusahaan }}</td><td>{{ k.area || '—' }}</td><td>{{ k.kategori }}</td>
            <td class="text-right num text-red-600 font-black">{{ n(k.jam_orang, 1) }}</td><td class="text-right num">{{ k.hari }}</td>
          </tr>
        </tbody>
      </table>
    </Kartu>

    <Kartu :judul="`Kalender lapor ${namaBulan}`" ket="Status terendah tiap hari per perusahaan — klik tanggal untuk membukanya" ikon="calendar-clock" warna="hijau" rapat>
      <template #aksi>
        <div class="flex flex-wrap items-center gap-2 text-[10.5px] font-bold">
          <span class="kal-contoh k-setuju">Disetujui</span><span class="kal-contoh k-verif">Diverifikasi</span><span class="kal-contoh k-aju">Diajukan</span>
          <span class="kal-contoh k-draf">Draf</span><span class="kal-contoh k-tolak">Ditolak</span><span class="kal-contoh">Kosong</span>
        </div>
      </template>
      <div class="overflow-x-auto pb-3">
        <table class="kal">
          <thead><tr><th class="kal-nama">Perusahaan</th><th v-for="h in hariBulan" :key="h" class="num">{{ h }}</th></tr></thead>
          <tbody>
            <tr v-for="(hari, p) in kalender" :key="p">
              <td class="kal-nama">{{ p }}</td>
              <td v-for="h in hariBulan" :key="h">
                <button type="button" class="kal-sel" :class="WARNA_KAL[hari[tglBulan(h)]?.status] ?? ''" :title="hari[tglBulan(h)] ? `${tglBulan(h)} · ${label(hari[tglBulan(h)].status)} · ${n(hari[tglBulan(h)].hadir, 0)} hadir · ${n(hari[tglBulan(h)].jam, 0)} jam` : `${tglBulan(h)} · belum ada laporan`"
                        :aria-label="`${p} ${tglBulan(h)}`" :disabled="tglBulan(h) > props.kemarin" @click="keTanggal(tglBulan(h))" />
              </td>
            </tr>
            <tr v-if="!Object.keys(kalender).length"><td :colspan="hariBulan.length + 1" class="st-kosong">Belum ada laporan bulan ini.</td></tr>
          </tbody>
        </table>
      </div>
    </Kartu>

    <Kartu judul="Impor & ekspor" ket="CSV berkolom: tanggal, perusahaan, area, golongan, shift, hadir, durasi, lembur, izin, alasan_darurat — masuk sebagai draf" ikon="file-spreadsheet" warna="amber">
      <div class="flex flex-wrap items-end gap-3">
        <label v-if="izin.tambah" class="st-label grow basis-[260px]">Berkas CSV
          <input type="file" accept=".csv,text/csv" class="st-isian" @change="berkas = ($event.target as HTMLInputElement).files?.[0] ?? null">
        </label>
        <button v-if="izin.tambah" type="button" class="eq-btn-lain" :disabled="!berkas" @click="impor">Impor</button>
        <a :href="`/statistik/manpower/csv?bulan=${props.bulan}${props.perusahaan ? '&perusahaan=' + props.perusahaan : ''}`" class="eq-btn-lain inline-flex items-center gap-2"><Ikon nama="download" :ukuran="15" />Unduh CSV bulan ini</a>
        <Link href="/statistik/area" class="eq-btn-mini">Data master area</Link>
      </div>
    </Kartu>

    <Teleport to="body">
      <div v-if="panelSetelan" class="st-latar" @click.self="panelSetelan = false">
        <form class="st-panel" role="dialog" aria-modal="true" aria-label="Setelan jam kerja" @submit.prevent="simpanSetelan">
          <header class="flex items-start justify-between gap-3">
            <div><p class="st-kepala-panel">{{ app.nama }} · Jam kerja</p><p class="text-[17px] font-black text-cam-ink">Setelan shift & kelelahan</p></div>
            <button type="button" class="st-x" aria-label="Tutup" @click="panelSetelan = false">×</button>
          </header>
          <div class="mt-4 space-y-2">
            <p class="text-[11.5px] font-bold text-stone-500">Shift dan durasinya (jam)</p>
            <div v-for="(d, i) in setelanIsian.durasi" :key="i" class="flex items-end gap-2">
              <label class="st-label grow">Nama shift<input v-model="d.nama" type="text" maxlength="10" class="st-isian kecil"></label>
              <label class="st-label w-28">Jam<input v-model="d.jam" type="number" min="1" max="24" step="0.5" class="st-isian kecil num"></label>
              <button type="button" class="eq-btn-mini bahaya" :disabled="setelanIsian.durasi.length <= 1" @click="setelanIsian.durasi.splice(i, 1)">×</button>
            </div>
            <button v-if="setelanIsian.durasi.length < 6" type="button" class="eq-btn-mini" @click="setelanIsian.durasi.push({ nama: '', jam: 8 })">+ Shift</button>
          </div>
          <div class="grid gap-3 sm:grid-cols-3 mt-4">
            <label class="st-label">Batas jam/orang per shift<input v-model="setelanIsian.batas_jam_shift" type="number" min="4" max="24" step="0.5" class="st-isian num"></label>
            <label class="st-label">Batas jam/orang per minggu<input v-model="setelanIsian.batas_jam_minggu" type="number" min="20" max="168" step="1" class="st-isian num"></label>
            <label class="st-label">Tenggat lapor H+1<input v-model="setelanIsian.jam_tenggat" type="time" class="st-isian"></label>
          </div>
          <footer class="mt-5 flex justify-end gap-2">
            <button type="button" class="eq-btn-lain" @click="panelSetelan = false">Batal</button>
            <button type="submit" class="eq-btn-utama">Simpan</button>
          </footer>
        </form>
      </div>
    </Teleport>

    <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
  </div>
</template>

<style scoped>
.kal { border-collapse: separate; border-spacing: 3px; font-size: 10.5px; margin: 0 14px; }
.kal th { font-weight: 700; color: #78716C; text-align: center; min-width: 20px; }
.kal-nama { text-align: left !important; white-space: nowrap; padding-right: 8px; font-weight: 800; color: #1C1917; max-width: 220px; overflow: hidden; text-overflow: ellipsis; }
.kal-sel { display: block; width: 20px; height: 20px; border-radius: 5px; background: #F5F5F4; border: 1px solid #E7E5E4; }
.kal-sel:disabled { opacity: .35; }
.kal-contoh { display: inline-flex; align-items: center; padding: 2px 7px; border-radius: 6px; background: #F5F5F4; border: 1px solid #E7E5E4; }
.k-setuju { background: #16A34A; border-color: #15803D; color: #fff; }
.k-verif { background: #7C3AED; border-color: #6D28D9; color: #fff; }
.k-aju { background: #2563EB; border-color: #1D4ED8; color: #fff; }
.k-draf { background: #D6D3D1; border-color: #A8A29E; }
.k-tolak { background: #DC2626; border-color: #B91C1C; color: #fff; }
:root[data-tema="gelap"] .kal-nama { color: #E8EDEF; }
:root[data-tema="gelap"] .kal-sel:not(.k-setuju):not(.k-verif):not(.k-aju):not(.k-draf):not(.k-tolak),
:root[data-tema="gelap"] .kal-contoh:not(.k-setuju):not(.k-verif):not(.k-aju):not(.k-draf):not(.k-tolak) { background: #20272B; border-color: #2E373C; }
</style>
