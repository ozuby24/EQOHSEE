<script setup lang="ts">
/**
 * Notulen satu rapat komite: daftar hadir, agenda, pembahasan, keputusan.
 *
 * Setiap keputusan wajib punya PIC dan target, dan langsung menjadi
 * tindak lanjut. Notulen diajukan oleh notulis dan disahkan ketua
 * komite; notulis tidak dapat mengesahkan notulennya sendiri.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Hadir { anggota_id: number | null; nama: string; hadir: boolean; keterangan: string | null }
interface Keputusan {
  id: number; uraian: string; pic: string; target: string | null; rapat: string | null; status: string; terlambat: boolean; urlHapus?: string | null;
}

const props = defineProps<{
  judul: string;
  subjudul: string;
  r: {
    id: number; kode: string; status: string; labelStatus: string; tanggal: string; tempat: string | null;
    agenda: string[]; pembahasan: string | null; catatanRevisi: string | null; notulis: string | null; pengesah: string | null;
    kuorum: boolean | null;
  };
  hadir: Hadir[];
  keputusan: Keputusan[];
  terbuka: Keputusan[];
  boleh: { sunting: boolean; ajukan: boolean; sahkan: boolean; revisi: boolean };
  tautan: { simpan: string; hadir: string; keputusan: string; ajukan: string; sahkan: string; revisi: string; cetak: string; daftar: string };
}>();

const { dialog, tanya, minta, batal: tutupDialog, lanjut } = useDialog();

const form = useForm({
  tanggal: props.r.tanggal,
  tempat: props.r.tempat ?? '',
  agenda: props.r.agenda.join('\n'),
  pembahasan: props.r.pembahasan ?? '',
});
function simpan() {
  form.transform((d) => ({ ...d, agenda: d.agenda.split('\n').map((s) => s.trim()).filter(Boolean) }))
    .patch(props.tautan.simpan, { preserveScroll: true });
}

const daftarHadir = useForm({ hadir: props.hadir.map((h) => ({ ...h })) });
const tamu = useForm({ nama: '' });
function tambahTamu() {
  const nama = tamu.nama.trim();
  if (!nama) return;
  daftarHadir.hadir.push({ anggota_id: null, nama, hadir: true, keterangan: 'Tamu' });
  tamu.nama = '';
}
function simpanHadir() {
  daftarHadir.post(props.tautan.hadir, { preserveScroll: true });
}

const putusan = useForm({ uraian: '', pic: '', target: '' });
function tambahKeputusan() {
  putusan.post(props.tautan.keputusan, { preserveScroll: true, onSuccess: () => putusan.reset() });
}
async function hapusKeputusan(k: Keputusan) {
  if (!k.urlHapus) return;
  if (!(await tanya({ judul: 'Hapus keputusan?', pesan: 'Tindak lanjut yang belum dikerjakan ikut dihapus.', labelAksi: 'Hapus', nada: 'bahaya' }))) return;
  router.delete(k.urlHapus, { preserveScroll: true });
}

async function ajukan() {
  if (form.isDirty && !(await tanya({ judul: 'Notulen belum disimpan', pesan: 'Yang diajukan adalah isi yang tersimpan. Lanjutkan tanpa menyimpan?', labelAksi: 'Ajukan' }))) return;
  router.post(props.tautan.ajukan, {}, { preserveScroll: true });
}
async function sahkan() {
  if (!(await tanya({ judul: 'Sahkan notulen?', pesan: 'Notulen yang disahkan tidak dapat disunting lagi.', labelAksi: 'Sahkan' }))) return;
  router.post(props.tautan.sahkan, {}, { preserveScroll: true });
}
async function kembalikan() {
  const catatan = await minta({ judul: 'Kembalikan ke notulis', label: 'Catatan perbaikan', jenis: 'panjang', wajib: true, labelAksi: 'Kembalikan' });
  if (catatan === null || catatan === undefined) return;
  router.post(props.tautan.revisi, { catatan }, { preserveScroll: true });
}

const warnaStatus: Record<string, string> = { rencana: '#9AA3AE', berjalan: '#D97706', selesai: '#16A34A', batal: '#6B7280' };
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
      <Link :href="tautan.daftar" class="text-[12px] font-bold text-stone-500 hover:underline">Kembali ke program rapat</Link>
      <div class="flex flex-wrap items-center gap-2">
        <span :class="chip" class="bg-cam-ink text-white">{{ r.labelStatus }}</span>
        <span v-if="r.kuorum === false" :class="chip" class="bg-amber-100 text-amber-800">Tidak kuorum</span>
        <a :href="tautan.cetak" target="_blank" rel="noopener" :class="tombolKecil">Cetak notulen</a>
      </div>
    </div>

    <div v-if="r.catatanRevisi" class="rounded-2xl bg-red-50 border border-red-200 p-4 text-[12.5px] text-red-800">
      <span class="font-bold">Dikembalikan untuk diperbaiki:</span> {{ r.catatanRevisi }}
    </div>

    <div v-if="terbuka.length" class="rounded-2xl bg-amber-50 border border-amber-200 p-4">
      <div class="text-[12px] font-bold text-amber-800 mb-1.5">Keputusan rapat sebelumnya yang belum selesai</div>
      <ul class="space-y-1 text-[12px] text-amber-900">
        <li v-for="k in terbuka" :key="k.id">{{ k.rapat }} · {{ k.uraian }} · {{ k.pic }}, target {{ k.target }}<template v-if="k.terlambat"> (terlambat)</template></li>
      </ul>
    </div>

    <section :class="kartu" class="space-y-3">
      <h2 class="text-[13.5px] font-bold text-cam-ink">Daftar hadir</h2>
      <ul class="divide-y divide-stone-100">
        <li v-for="(h, i) in daftarHadir.hadir" :key="i" class="py-2 flex flex-wrap items-center justify-between gap-3">
          <label class="flex items-center gap-2 text-[12.5px] text-cam-ink">
            <input v-model="h.hadir" type="checkbox" class="rounded border-stone-300" :disabled="!boleh.sunting"> {{ h.nama }}
          </label>
          <input v-model="h.keterangan" :disabled="!boleh.sunting" maxlength="160" placeholder="Keterangan" :aria-label="'Keterangan ' + h.nama"
                 class="ring-focus w-48 rounded-lg border border-stone-200 px-2.5 py-1.5 text-[11.5px]">
        </li>
      </ul>
      <p v-if="!daftarHadir.hadir.length" class="text-[12px] text-stone-400">Belum ada anggota komite aktif. Isi susunan komite lebih dahulu, atau tambah peserta tamu.</p>
      <div v-if="boleh.sunting" class="flex flex-wrap items-end gap-2">
        <label class="flex-1 min-w-[180px]"><span :class="label">Tambah peserta tamu</span>
          <input v-model="tamu.nama" :class="isian" maxlength="150" @keydown.enter.prevent="tambahTamu">
        </label>
        <button type="button" :class="tombolKecil" @click="tambahTamu">Tambah</button>
        <button type="button" :disabled="daftarHadir.processing" class="lime-gradient rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold disabled:opacity-60" @click="simpanHadir">Simpan daftar hadir</button>
      </div>
    </section>

    <form :class="kartu" class="space-y-3" @submit.prevent="simpan">
      <h2 class="text-[13.5px] font-bold text-cam-ink">Notulen</h2>
      <fieldset :disabled="!boleh.sunting" class="grid gap-3 md:grid-cols-2">
        <label><span :class="label">Tanggal rapat</span>
          <input v-model="form.tanggal" type="date" :class="isian" required>
        </label>
        <label><span :class="label">Tempat</span>
          <input v-model="form.tempat" :class="isian" maxlength="160">
        </label>
        <label class="md:col-span-2"><span :class="label">Agenda (satu butir per baris)</span>
          <textarea v-model="form.agenda" rows="5" :class="isian" />
        </label>
        <label class="md:col-span-2"><span :class="label">Pembahasan</span>
          <textarea v-model="form.pembahasan" rows="8" :class="isian" maxlength="20000" />
        </label>
      </fieldset>
      <button v-if="boleh.sunting" type="submit" :disabled="form.processing" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold disabled:opacity-60">Simpan notulen</button>
    </form>

    <section :class="kartu" class="space-y-3">
      <h2 class="text-[13.5px] font-bold text-cam-ink">Keputusan rapat</h2>
      <ul v-if="keputusan.length" class="divide-y divide-stone-100">
        <li v-for="k in keputusan" :key="k.id" class="py-2.5 flex flex-wrap items-start justify-between gap-3">
          <div class="min-w-0 flex-1">
            <div class="text-[12.5px] text-cam-ink whitespace-pre-line">{{ k.uraian }}</div>
            <div class="text-[11px] text-stone-400 flex flex-wrap items-center gap-2 mt-0.5">
              <span>{{ k.pic }} · target {{ k.target }}</span>
              <span :class="chip" class="text-white" :style="{ background: warnaStatus[k.status] ?? '#9AA3AE' }">{{ k.status }}</span>
              <span v-if="k.terlambat" class="text-red-600 font-bold">Terlambat</span>
            </div>
          </div>
          <button v-if="k.urlHapus" type="button" class="rounded-lg border border-red-200 px-3 py-1.5 text-[11.5px] font-bold text-red-600 hover:bg-red-50" @click="hapusKeputusan(k)">Hapus</button>
        </li>
      </ul>
      <p v-else class="text-[12px] text-stone-400">Belum ada keputusan.</p>

      <form v-if="boleh.sunting" class="grid gap-3 md:grid-cols-4" @submit.prevent="tambahKeputusan">
        <label class="md:col-span-2"><span :class="label">Keputusan</span>
          <input v-model="putusan.uraian" :class="isian" required maxlength="2000">
          <span v-if="putusan.errors.uraian" class="block text-[11px] text-red-600 mt-1">{{ putusan.errors.uraian }}</span>
        </label>
        <label><span :class="label">PIC</span>
          <input v-model="putusan.pic" :class="isian" required maxlength="150">
        </label>
        <label><span :class="label">Target</span>
          <input v-model="putusan.target" type="date" :class="isian" required>
        </label>
        <div class="md:col-span-4">
          <button type="submit" :disabled="putusan.processing" :class="tombolKecil">Tambah keputusan</button>
        </div>
      </form>
    </section>

    <section :class="kartu" class="flex flex-wrap items-center justify-between gap-3">
      <div class="text-[11.5px] text-stone-500">Notulis {{ r.notulis ?? '—' }} · disahkan {{ r.pengesah ?? '—' }}</div>
      <div class="flex flex-wrap gap-2">
        <button v-if="boleh.ajukan" type="button" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold" @click="ajukan">Ajukan untuk disahkan</button>
        <button v-if="boleh.revisi" type="button" :class="tombolKecil" @click="kembalikan">Kembalikan</button>
        <button v-if="boleh.sahkan" type="button" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold" @click="sahkan">Sahkan</button>
      </div>
    </section>
  </div>
</template>
