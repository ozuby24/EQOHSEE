<script setup lang="ts">
/**
 * Tim Tanggap Darurat: regu per peran dan shift beserta anggotanya.
 *
 * Anggota dipilih dari data pekerja Miners bila ada, supaya nama dan
 * nomor teleponnya tidak diketik dua kali; nama manual tetap boleh untuk
 * anggota dari kontraktor yang belum terdaftar. Anggota dihitung siap
 * hanya bila sertifikatnya tercatat dan masih berlaku.
 *
 * Update 64: tiap regu menetapkan kompetensi wajibnya (usulan per peran
 * dicentangkan otomatis saat regu dibuat), dan tiap anggota menampilkan
 * kesiapan penuhnya terhadap kompetensi itu, MCU, dan fit test. Rincian
 * sertifikat diurus di halaman Kompetensi ERT.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Opsi { nilai: string; label: string }
interface Anggota {
  id: number; nama: string; jabatan: string | null; telepon: string | null; pimpinan_regu: boolean;
  sertifikat: string | null; pekerja_id: number | null; berlaku_sampai: string | null; berlakuLabel: string | null;
  siap: boolean; segeraHabis: boolean; urlUbah: string; urlHapus: string;
  mitra_id: number | null; mitra: string | null; golongan_darah: string | null;
  kesiapan: { status: 'siap' | 'segera' | 'belum'; kurang: string[]; segera: string[] };
}
interface Regu {
  id: number; nama: string; peran: string; labelPeran: string; shift: string | null; tugas: string | null; urutan: number;
  kompetensi_wajib: string[]; labelWajib: string[];
  urlUbah: string; urlHapus: string; urlAnggota: string; anggota: Anggota[];
}

const props = defineProps<{
  judul: string;
  subjudul: string;
  tim: Regu[];
  opsi: {
    peran: Opsi[]; pekerja: Array<Opsi & { telepon: string | null }>; kompetensi: Opsi[];
    usulan: Record<string, string[]>; mitra: Opsi[];
  };
  tautan: { simpan: string; dasbor: string; cetak: string; kompetensi: string; struktur: string };
}>();

const { dialog, tanya, batal: tutupDialog, lanjut } = useDialog();

const regu = useForm({ nama: '', peran: 'ketua', shift: '', tugas: '', urutan: 0 as number, kompetensi_wajib: [] as string[] });
const reguSunting = ref<Regu | null>(null);
const reguBuka = ref(false);

function reguBaru() {
  reguSunting.value = null;
  regu.nama = ''; regu.peran = 'ketua'; regu.shift = ''; regu.tugas = ''; regu.urutan = props.tim.length;
  regu.kompetensi_wajib = [...(props.opsi.usulan.ketua ?? [])];
  regu.clearErrors();
  reguBuka.value = true;
}
function reguUbah(t: Regu) {
  reguSunting.value = t;
  regu.nama = t.nama; regu.peran = t.peran; regu.shift = t.shift ?? ''; regu.tugas = t.tugas ?? ''; regu.urutan = t.urutan;
  regu.kompetensi_wajib = [...t.kompetensi_wajib];
  regu.clearErrors();
  reguBuka.value = true;
}
/* Mengganti peran pada regu BARU mengganti centang dengan usulan peran
   itu. Pada regu yang sedang diubah, pilihan yang sudah disimpan tidak
   ditimpa diam-diam. */
function gantiPeran() {
  if (!reguSunting.value) regu.kompetensi_wajib = [...(props.opsi.usulan[regu.peran] ?? [])];
}
function reguSimpan() {
  const selesai = { preserveScroll: true, onSuccess: () => { reguBuka.value = false; } };
  if (reguSunting.value) regu.put(reguSunting.value.urlUbah, selesai);
  else regu.post(props.tautan.simpan, selesai);
}
async function reguHapus(t: Regu) {
  if (!(await tanya({ judul: 'Hapus regu?', pesan: `${t.nama} beserta ${t.anggota.length} anggotanya akan dihapus.`, labelAksi: 'Hapus', nada: 'bahaya' }))) return;
  router.delete(t.urlHapus, { preserveScroll: true });
}

const anggota = useForm({
  pekerja_id: '' as string | number, nama: '', jabatan: '', telepon: '', pimpinan_regu: false, sertifikat: '', berlaku_sampai: '',
  mitra_id: '' as string | number, golongan_darah: '',
});
const anggotaUntuk = ref<number | null>(null);
const anggotaSunting = ref<Anggota | null>(null);

function anggotaBaru(t: Regu) {
  anggotaSunting.value = null;
  anggota.pekerja_id = ''; anggota.nama = ''; anggota.jabatan = ''; anggota.telepon = '';
  anggota.pimpinan_regu = false; anggota.sertifikat = ''; anggota.berlaku_sampai = '';
  anggota.mitra_id = ''; anggota.golongan_darah = '';
  anggota.clearErrors();
  anggotaUntuk.value = t.id;
}
function anggotaUbah(t: Regu, a: Anggota) {
  anggotaSunting.value = a;
  anggota.pekerja_id = a.pekerja_id ?? ''; anggota.nama = a.nama; anggota.jabatan = a.jabatan ?? '';
  anggota.telepon = a.telepon ?? ''; anggota.pimpinan_regu = a.pimpinan_regu; anggota.sertifikat = a.sertifikat ?? '';
  anggota.berlaku_sampai = a.berlaku_sampai ?? '';
  anggota.mitra_id = a.mitra_id ?? ''; anggota.golongan_darah = a.golongan_darah ?? '';
  anggota.clearErrors();
  anggotaUntuk.value = t.id;
}
function anggotaSimpan(t: Regu) {
  const kirim = anggota.transform((d) => ({
    ...d, pekerja_id: d.pekerja_id || null, berlaku_sampai: d.berlaku_sampai || null,
    mitra_id: d.mitra_id || null, golongan_darah: d.golongan_darah || null,
  }));
  const selesai = { preserveScroll: true, onSuccess: () => { anggotaUntuk.value = null; } };
  if (anggotaSunting.value) kirim.put(anggotaSunting.value.urlUbah, selesai);
  else kirim.post(t.urlAnggota, selesai);
}
async function anggotaHapus(a: Anggota) {
  if (!(await tanya({ judul: 'Keluarkan anggota?', pesan: `${a.nama} akan dikeluarkan dari regu.`, labelAksi: 'Keluarkan', nada: 'bahaya' }))) return;
  router.delete(a.urlHapus, { preserveScroll: true });
}

const NADA_KESIAPAN: Record<string, { teks: string; kelas: string }> = {
  siap: { teks: 'Siap penuh', kelas: 'bg-emerald-50 text-emerald-700' },
  segera: { teks: 'Segera habis', kelas: 'bg-amber-50 text-amber-700' },
  belum: { teks: 'Belum siap', kelas: 'bg-red-50 text-red-600' },
};

const label = 'block text-[11px] font-bold text-stone-500 mb-1';
const isian = 'ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[12.5px] transition';
const chip = 'text-[9.5px] font-bold uppercase tracking-wide px-2 py-0.5 rounded';
const tombolKecil = 'rounded-lg border border-stone-200 px-3 py-1.5 text-[11.5px] font-bold text-stone-600 hover:bg-stone-50';
</script>

<template>
  <Head :title="judul" />
  <Dialog v-bind="dialog" @batal="tutupDialog" @lanjut="lanjut" />

  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <Link :href="tautan.dasbor" class="text-[12px] font-bold text-stone-500 hover:underline">Kembali ke dasbor</Link>
      <div class="flex flex-wrap gap-2">
        <Link :href="tautan.struktur" class="rounded-xl border border-stone-200 px-4 py-2.5 text-[12.5px] font-bold text-stone-600 hover:bg-stone-50">Struktur komando</Link>
        <Link :href="tautan.kompetensi" class="rounded-xl border border-stone-200 px-4 py-2.5 text-[12.5px] font-bold text-stone-600 hover:bg-stone-50">Matriks kompetensi</Link>
        <a :href="tautan.cetak" target="_blank" rel="noopener" class="rounded-xl border border-stone-200 px-4 py-2.5 text-[12.5px] font-bold text-stone-600 hover:bg-stone-50">Cetak susunan tim</a>
        <button type="button" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold hover:brightness-105 transition" @click="reguBaru">+ Regu</button>
      </div>
    </div>

    <form v-if="reguBuka" class="bg-white rounded-2xl shadow-card border border-stone-100 p-5 space-y-3" @submit.prevent="reguSimpan">
      <div class="text-[13.5px] font-bold text-cam-ink">{{ reguSunting ? 'Ubah regu' : 'Regu baru' }}</div>
      <div class="grid gap-3 md:grid-cols-4">
        <label class="md:col-span-2"><span :class="label">Nama regu</span>
          <input v-model="regu.nama" :class="isian" required maxlength="120" placeholder="Regu Pemadam Shift A">
        </label>
        <label><span :class="label">Peran</span>
          <select v-model="regu.peran" :class="isian" @change="gantiPeran">
            <option v-for="o in opsi.peran" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Shift</span>
          <input v-model="regu.shift" :class="isian" maxlength="40" placeholder="A / B / Non-shift">
        </label>
        <label class="md:col-span-4"><span :class="label">Tugas</span>
          <textarea v-model="regu.tugas" rows="2" :class="isian" maxlength="2000" />
        </label>
      </div>
      <fieldset class="rounded-xl bg-stone-50 p-3">
        <legend class="text-[11px] font-bold text-stone-500 px-1">Kompetensi wajib anggota regu ini</legend>
        <div class="grid gap-1 sm:grid-cols-2 lg:grid-cols-3">
          <label v-for="o in opsi.kompetensi" :key="o.nilai" class="flex items-center gap-2 text-[12px] text-stone-600 py-1">
            <input v-model="regu.kompetensi_wajib" type="checkbox" :value="o.nilai" class="rounded border-stone-300"> {{ o.label }}
          </label>
        </div>
        <p class="text-[11px] text-stone-400 mt-1">Centang awal adalah usulan untuk peran ini. Sesuaikan dengan ketentuan perusahaan.</p>
      </fieldset>
      <div class="flex flex-wrap gap-2">
        <button type="submit" :disabled="regu.processing" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold disabled:opacity-60">Simpan</button>
        <button type="button" :class="tombolKecil" @click="reguBuka = false">Batal</button>
      </div>
    </form>

    <section v-for="t in tim" :key="t.id" class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <span :class="chip" class="bg-stone-100 text-stone-500">{{ t.labelPeran }}</span>
            <span v-if="t.shift" :class="chip" class="bg-stone-100 text-stone-500">Shift {{ t.shift }}</span>
          </div>
          <h2 class="text-[13.5px] font-bold text-cam-ink mt-1.5">{{ t.nama }}</h2>
          <p v-if="t.tugas" class="text-[12px] text-stone-500 mt-0.5 whitespace-pre-line">{{ t.tugas }}</p>
          <div v-if="t.labelWajib.length" class="flex flex-wrap gap-1 mt-1.5">
            <span class="text-[10.5px] text-stone-400">Wajib:</span>
            <span v-for="k in t.labelWajib" :key="k" class="rounded bg-lime-50 px-1.5 py-0.5 text-[10.5px] font-semibold text-lime-800">{{ k }}</span>
          </div>
        </div>
        <div class="flex flex-wrap gap-2 shrink-0">
          <button type="button" :class="tombolKecil" @click="anggotaBaru(t)">+ Anggota</button>
          <button type="button" :class="tombolKecil" @click="reguUbah(t)">Ubah</button>
          <button type="button" class="rounded-lg border border-red-200 px-3 py-1.5 text-[11.5px] font-bold text-red-600 hover:bg-red-50" @click="reguHapus(t)">Hapus</button>
        </div>
      </div>

      <form v-if="anggotaUntuk === t.id" class="mt-4 rounded-xl bg-stone-50 p-4 space-y-3" @submit.prevent="anggotaSimpan(t)">
        <div class="grid gap-3 md:grid-cols-3">
          <label><span :class="label">Dari data pekerja</span>
            <select v-model="anggota.pekerja_id" :class="isian">
              <option value="">Isi nama manual</option>
              <option v-for="p in opsi.pekerja" :key="p.nilai" :value="Number(p.nilai)">{{ p.label }}</option>
            </select>
          </label>
          <label><span :class="label">Nama</span>
            <input v-model="anggota.nama" :class="isian" maxlength="150" placeholder="Kosongkan bila memilih pekerja">
            <span v-if="anggota.errors.nama" class="block text-[11px] text-red-600 mt-1">{{ anggota.errors.nama }}</span>
          </label>
          <label><span :class="label">Jabatan</span>
            <input v-model="anggota.jabatan" :class="isian" maxlength="120">
          </label>
          <label><span :class="label">Telepon</span>
            <input v-model="anggota.telepon" :class="isian" maxlength="30">
          </label>
          <label><span :class="label">Sertifikat</span>
            <input v-model="anggota.sertifikat" :class="isian" maxlength="160" placeholder="Damkar kelas D, P3K, …">
          </label>
          <label><span :class="label">Berlaku sampai</span>
            <input v-model="anggota.berlaku_sampai" type="date" :class="isian">
          </label>
          <label><span :class="label">Dari kontraktor mitra</span>
            <select v-model="anggota.mitra_id" :class="isian">
              <option value="">Perusahaan sendiri</option>
              <option v-for="o in opsi.mitra" :key="o.nilai" :value="Number(o.nilai)">{{ o.label }}</option>
            </select>
          </label>
          <label><span :class="label">Golongan darah</span>
            <select v-model="anggota.golongan_darah" :class="isian">
              <option value="">Belum diisi</option>
              <option v-for="g in ['A', 'B', 'AB', 'O', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']" :key="g" :value="g">{{ g }}</option>
            </select>
          </label>
          <label class="flex items-center gap-2 text-[12.5px] text-stone-600">
            <input v-model="anggota.pimpinan_regu" type="checkbox" class="rounded border-stone-300"> Pimpinan regu
          </label>
        </div>
        <div class="flex flex-wrap gap-2">
          <button type="submit" :disabled="anggota.processing" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2 text-[12px] font-bold disabled:opacity-60">Simpan anggota</button>
          <button type="button" :class="tombolKecil" @click="anggotaUntuk = null">Batal</button>
        </div>
      </form>

      <ul v-if="t.anggota.length" class="mt-4 divide-y divide-stone-100">
        <li v-for="a in t.anggota" :key="a.id" class="py-2.5 flex flex-wrap items-start justify-between gap-3">
          <div class="min-w-0">
            <div class="text-[12.5px] font-bold text-cam-ink flex flex-wrap items-center gap-1.5">
              {{ a.nama }}<span v-if="a.pimpinan_regu" class="text-[10.5px] font-bold text-cam-lime-deep">Pimpinan regu</span>
              <span :class="[chip, NADA_KESIAPAN[a.kesiapan.status].kelas]">{{ NADA_KESIAPAN[a.kesiapan.status].teks }}</span>
              <span v-if="a.mitra" :class="chip" class="bg-sky-50 text-sky-700">{{ a.mitra }}</span>
              <span v-if="a.golongan_darah" :class="chip" class="bg-red-50 text-red-700">{{ a.golongan_darah }}</span>
            </div>
            <div class="text-[11px] text-stone-400">
              {{ a.jabatan || 'Jabatan belum diisi' }}<template v-if="a.telepon"> · {{ a.telepon }}</template>
            </div>
            <div class="text-[11px]" :class="a.siap ? (a.segeraHabis ? 'text-amber-600' : 'text-emerald-600') : 'text-red-600'">
              <template v-if="a.sertifikat">{{ a.sertifikat }} · berlaku sampai {{ a.berlakuLabel ?? 'tanggal belum diisi' }}</template>
              <template v-else>Sertifikat belum dicatat</template>
            </div>
            <div v-if="a.kesiapan.kurang.length" class="text-[11px] text-red-600">Kurang: {{ a.kesiapan.kurang.join(', ') }}</div>
          </div>
          <div class="flex gap-2 shrink-0">
            <button type="button" :class="tombolKecil" @click="anggotaUbah(t, a)">Ubah</button>
            <button type="button" class="rounded-lg border border-red-200 px-3 py-1.5 text-[11.5px] font-bold text-red-600 hover:bg-red-50" @click="anggotaHapus(a)">Keluarkan</button>
          </div>
        </li>
      </ul>
      <p v-else class="mt-3 text-[12px] text-stone-400">Belum ada anggota.</p>
    </section>

    <div v-if="!tim.length" class="bg-white rounded-2xl border border-dashed border-stone-200 p-10 text-center text-[13px] text-stone-400">
      Belum ada regu. Mulai dari ketua tim dan regu pemadam.
    </div>
  </div>
</template>
