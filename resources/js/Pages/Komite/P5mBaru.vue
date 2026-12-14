<script setup lang="ts">
/**
 * Formulir P5M di lapangan, satu layar ponsel.
 *
 * Memilih regu mengisi daftar peserta dari HRIS, semua tercentang hadir;
 * pemimpin cukup menghapus centang yang tidak datang. Tanpa regu HRIS,
 * isi nama regu dan jumlah yang hadir saja.
 */
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

interface Opsi { nilai: string; label: string }
interface Regu extends Opsi { shift: string | null; anggota: Array<{ pekerja_id: number | null; nama: string }> }
interface Topik extends Opsi { isi: string | null }

const props = defineProps<{
  judul: string;
  subjudul: string;
  awal: { tanggal: string };
  regu: Regu[];
  topik: Topik[];
  opsi: { shift: Opsi[]; jenis: Opsi[] };
  tautan: { simpan: string; daftar: string };
}>();

const form = useForm({
  tanggal: props.awal.tanggal,
  shift: 'siang',
  regu_id: '' as string | number,
  regu_nama: '',
  lokasi: '',
  topik_id: '' as string | number,
  topik: '',
  catatan: '',
  jumlah_hadir: '' as number | '',
  hadir: [] as Array<{ pekerja_id: number | null; nama: string; hadir: boolean }>,
  masukan: [] as Array<{ uraian: string; jenis: string; perlu_tindakan: boolean }>,
});

function pilihRegu() {
  const r = props.regu.find((x) => x.nilai === String(form.regu_id));
  form.hadir = r ? r.anggota.map((a) => ({ ...a, hadir: true })) : [];
  if (r?.shift) form.shift = r.shift;
}

const pilihanTopik = ref('');
const isiTopik = computed(() => props.topik.find((t) => t.label === pilihanTopik.value)?.isi ?? null);
function pilihTopik() {
  const t = props.topik.find((x) => x.label === pilihanTopik.value);
  if (!t) return;
  form.topik = t.label;
  form.topik_id = t.nilai ? Number(t.nilai) : '';
}

const jumlahCentang = computed(() => form.hadir.filter((h) => h.hadir).length);

function tambahMasukan() {
  form.masukan.push({ uraian: '', jenis: 'bahaya', perlu_tindakan: true });
}
function buangMasukan(i: number) {
  form.masukan.splice(i, 1);
}

function simpan() {
  form.transform((d) => ({
    ...d,
    regu_id: d.regu_id || null,
    topik_id: d.topik_id || null,
    jumlah_hadir: d.hadir.length ? null : (d.jumlah_hadir === '' ? null : d.jumlah_hadir),
    masukan: d.masukan.filter((m) => m.uraian.trim() !== ''),
  })).post(props.tautan.simpan);
}

const label = 'block text-[11px] font-bold text-stone-500 mb-1';
const isian = 'ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[13px] transition';
const tombolKecil = 'rounded-lg border border-stone-200 px-3 py-1.5 text-[11.5px] font-bold text-stone-600 hover:bg-stone-50';
const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-4 space-y-3';
</script>

<template>
  <Head :title="judul" />

  <form class="space-y-4" @submit.prevent="simpan">
    <Link :href="tautan.daftar" class="text-[12px] font-bold text-stone-500 hover:underline">Kembali ke riwayat P5M</Link>

    <section :class="kartu">
      <div class="grid gap-3 grid-cols-2">
        <label><span :class="label">Tanggal</span>
          <input v-model="form.tanggal" type="date" :class="isian" required>
        </label>
        <label><span :class="label">Shift</span>
          <select v-model="form.shift" :class="isian">
            <option v-for="o in opsi.shift" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
        </label>
        <label class="col-span-2"><span :class="label">Regu</span>
          <select v-model="form.regu_id" :class="isian" @change="pilihRegu">
            <option value="">Regu tidak ada di HRIS</option>
            <option v-for="r in regu" :key="r.nilai" :value="Number(r.nilai)">{{ r.label }}</option>
          </select>
        </label>
        <label v-if="!form.regu_id" class="col-span-2"><span :class="label">Nama regu</span>
          <input v-model="form.regu_nama" :class="isian" maxlength="80" placeholder="Regu A Pit 2">
        </label>
        <label class="col-span-2"><span :class="label">Lokasi</span>
          <input v-model="form.lokasi" :class="isian" maxlength="160">
        </label>
      </div>
    </section>

    <section :class="kartu">
      <label><span :class="label">Ambil dari pustaka topik</span>
        <select v-model="pilihanTopik" :class="isian" @change="pilihTopik">
          <option value="">Tulis topik sendiri</option>
          <option v-for="t in topik" :key="t.label" :value="t.label">{{ t.label }}</option>
        </select>
      </label>
      <p v-if="isiTopik" class="text-[12px] text-stone-500 whitespace-pre-line">{{ isiTopik }}</p>
      <label><span :class="label">Topik yang disampaikan</span>
        <input v-model="form.topik" :class="isian" required maxlength="200">
        <span v-if="form.errors.topik" class="block text-[11px] text-red-600 mt-1">{{ form.errors.topik }}</span>
      </label>
    </section>

    <section :class="kartu">
      <div class="flex items-center justify-between gap-3">
        <h2 class="text-[13px] font-bold text-cam-ink">Kehadiran</h2>
        <span v-if="form.hadir.length" class="text-[12px] text-stone-500">{{ jumlahCentang }} dari {{ form.hadir.length }} hadir</span>
      </div>
      <ul v-if="form.hadir.length" class="divide-y divide-stone-100">
        <li v-for="(h, i) in form.hadir" :key="i" class="py-2">
          <label class="flex items-center gap-3 text-[13px] text-cam-ink">
            <input v-model="h.hadir" type="checkbox" class="h-5 w-5 rounded border-stone-300"> {{ h.nama }}
          </label>
        </li>
      </ul>
      <label v-else><span :class="label">Jumlah yang hadir</span>
        <input v-model="form.jumlah_hadir" type="number" min="1" max="2000" :class="isian" inputmode="numeric">
      </label>
      <span v-if="form.errors.jumlah_hadir" class="block text-[11px] text-red-600">{{ form.errors.jumlah_hadir }}</span>
    </section>

    <section :class="kartu">
      <div class="flex items-center justify-between gap-3">
        <h2 class="text-[13px] font-bold text-cam-ink">Masukan pekerja</h2>
        <button type="button" :class="tombolKecil" @click="tambahMasukan">+ Masukan</button>
      </div>
      <div v-for="(m, i) in form.masukan" :key="i" class="rounded-xl border border-stone-100 p-3 space-y-2">
        <label><span :class="label">Uraian</span>
          <textarea v-model="m.uraian" rows="2" :class="isian" maxlength="2000" />
        </label>
        <div class="flex flex-wrap items-center gap-3">
          <label class="flex-1 min-w-[140px]"><span :class="label">Jenis</span>
            <select v-model="m.jenis" :class="isian">
              <option v-for="o in opsi.jenis" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
            </select>
          </label>
          <label class="flex items-center gap-2 text-[12.5px] text-stone-600 pt-4">
            <input v-model="m.perlu_tindakan" type="checkbox" class="rounded border-stone-300"> Perlu tindakan
          </label>
          <button type="button" class="rounded-lg border border-red-200 px-3 py-1.5 text-[11.5px] font-bold text-red-600 hover:bg-red-50 mt-4" @click="buangMasukan(i)">Buang</button>
        </div>
      </div>
      <p v-if="!form.masukan.length" class="text-[12px] text-stone-400">Catat bahaya atau usulan yang disampaikan pekerja. Yang ditandai perlu tindakan menjadi tindak lanjut.</p>
    </section>

    <section :class="kartu">
      <label><span :class="label">Catatan</span>
        <textarea v-model="form.catatan" rows="2" :class="isian" maxlength="2000" />
      </label>
    </section>

    <button type="submit" :disabled="form.processing" class="w-full lime-gradient shadow-glow rounded-xl text-white px-4 py-3 text-[13.5px] font-bold disabled:opacity-60">
      Simpan P5M
    </button>
  </form>
</template>
