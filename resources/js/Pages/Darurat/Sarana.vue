<script setup lang="ts">
/**
 * Register sarana darurat. Status yang tampil adalah status EFEKTIF:
 * sarana yang lewat jadwal cek, sudah kedaluwarsa, atau belum pernah
 * diperiksa dihitung tidak siap, apa pun hasil cek terakhirnya.
 *
 * Update 64: dibagi dua kelompok, sarana darurat (APAR, hydrant, P3K,
 * titik kumpul) dan peralatan rescue (SCBA, gas detector, AED, rope
 * rescue, fire truck). Peralatan yang kalibrasinya lewat ikut terhitung
 * tidak siap. Tiap sarana dapat ditautkan ke zona operasinya.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Opsi { nilai: string; label: string }
interface Baris {
  id: number; kode: string; jenis: string; labelJenis: string; nama: string; lokasi: string | null;
  lat: number | null; lng: number | null; isi_ulang_terakhir: string | null; kedaluwarsa: string | null;
  jadwal_cek_hari: number; kode_barang: string | null; catatan: string | null; cekTerakhir: string | null;
  kalibrasi_sampai: string | null; kalibrasiLabel: string | null; zona_id: number | null; zona: string | null; kelompok: string;
  status: string; labelStatus: string; alasan: string | null; urlCek: string; urlUbah: string; urlHapus: string;
}

const props = defineProps<{
  judul: string;
  subjudul: string;
  f: { jenis: string; kelompok: string };
  sarana: Baris[];
  opsi: { jenis: Array<Opsi & { kelompok: string }>; kelompok: Opsi[]; zona: Opsi[] };
  tautan: { simpan: string; daftar: string; dasbor: string; cetak: string };
}>();

const { dialog, tanya, batal: tutupDialog, lanjut } = useDialog();

const saring = ref(props.f.jenis);
const kelompok = ref(props.f.kelompok);
function terapkan() {
  router.get(props.tautan.daftar, {
    jenis: saring.value || undefined, kelompok: kelompok.value || undefined,
  }, { preserveState: true, replace: true });
}
function pilihKelompok(k: string) {
  kelompok.value = k;
  if (saring.value && !opsiJenis.value.some((o) => o.nilai === saring.value)) saring.value = '';
  terapkan();
}
const opsiJenis = computed(() => props.opsi.jenis.filter((o) => !kelompok.value || o.kelompok === kelompok.value));
const hitung = computed(() => ({
  siap: props.sarana.filter((s) => s.status === 'siap').length,
  perbaikan: props.sarana.filter((s) => s.status === 'perlu_perbaikan').length,
  tidak: props.sarana.filter((s) => s.status === 'tidak_siap').length,
}));

const kosong = () => ({
  jenis: 'apar', nama: '', lokasi: '', lat: '' as string | number, lng: '' as string | number,
  isi_ulang_terakhir: '', kedaluwarsa: '', kalibrasi_sampai: '', zona_id: '' as string | number,
  jadwal_cek_hari: 30 as number, kode_barang: '', catatan: '',
});
const form = useForm(kosong());
const sunting = ref<Baris | null>(null);
const buka = ref(false);

function baru() {
  sunting.value = null;
  Object.assign(form, kosong(), { jenis: kelompok.value === 'peralatan' ? 'scba' : 'apar' });
  form.clearErrors();
  buka.value = true;
}
function ubah(s: Baris) {
  sunting.value = s;
  Object.assign(form, {
    jenis: s.jenis, nama: s.nama, lokasi: s.lokasi ?? '', lat: s.lat ?? '', lng: s.lng ?? '',
    isi_ulang_terakhir: s.isi_ulang_terakhir ?? '', kedaluwarsa: s.kedaluwarsa ?? '',
    kalibrasi_sampai: s.kalibrasi_sampai ?? '', zona_id: s.zona_id ?? '',
    jadwal_cek_hari: s.jadwal_cek_hari, kode_barang: s.kode_barang ?? '', catatan: s.catatan ?? '',
  });
  form.clearErrors();
  buka.value = true;
}
function simpan() {
  const kirim = form.transform((d) => ({
    ...d, lat: d.lat === '' ? null : d.lat, lng: d.lng === '' ? null : d.lng,
    isi_ulang_terakhir: d.isi_ulang_terakhir || null, kedaluwarsa: d.kedaluwarsa || null,
    kalibrasi_sampai: d.kalibrasi_sampai || null, zona_id: d.zona_id || null,
  }));
  const selesai = { preserveScroll: true, onSuccess: () => { buka.value = false; } };
  if (sunting.value) kirim.put(sunting.value.urlUbah, selesai);
  else kirim.post(props.tautan.simpan, selesai);
}
async function hapus(s: Baris) {
  if (!(await tanya({ judul: 'Hapus sarana?', pesan: `${s.kode} beserta riwayat ceknya akan dihapus.`, labelAksi: 'Hapus', nada: 'bahaya' }))) return;
  router.delete(s.urlHapus, { preserveScroll: true });
}

const warnaStatus: Record<string, string> = { siap: '#16A34A', perlu_perbaikan: '#D97706', tidak_siap: '#DC2626' };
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
      <div class="flex flex-wrap items-center gap-2">
        <select v-model="saring" aria-label="Saring jenis sarana" class="ring-focus rounded-xl border border-stone-200 px-3.5 py-2.5 text-[12.5px] font-semibold text-stone-600" @change="terapkan">
          <option value="">Semua jenis</option>
          <option v-for="o in opsiJenis" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
        </select>
        <a :href="tautan.cetak" target="_blank" rel="noopener" class="rounded-xl border border-stone-200 px-4 py-2.5 text-[12.5px] font-bold text-stone-600 hover:bg-stone-50">Cetak register</a>
        <button type="button" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold hover:brightness-105 transition" @click="baru">+ Sarana</button>
      </div>
    </div>

    <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Kelompok sarana">
      <button v-for="k in [{ nilai: '', label: 'Semua' }, ...opsi.kelompok]" :key="k.nilai" type="button"
              class="rounded-xl px-4 py-2 text-[12px] font-bold border transition"
              :class="kelompok === k.nilai ? 'bg-cam-ink text-white border-cam-ink' : 'bg-white border-stone-200 text-stone-600 hover:bg-stone-50'"
              @click="pilihKelompok(k.nilai)">{{ k.label }}</button>
      <span class="ml-auto text-[12px] text-stone-500">
        <b class="text-emerald-600">{{ hitung.siap }}</b> siap ·
        <b class="text-amber-600">{{ hitung.perbaikan }}</b> perlu perbaikan ·
        <b class="text-red-600">{{ hitung.tidak }}</b> tidak siap
      </span>
    </div>

    <form v-if="buka" class="bg-white rounded-2xl shadow-card border border-stone-100 p-5 space-y-3" @submit.prevent="simpan">
      <div class="text-[13.5px] font-bold text-cam-ink">{{ sunting ? 'Ubah ' + sunting.kode : 'Sarana baru' }}</div>
      <div class="grid gap-3 md:grid-cols-3">
        <label><span :class="label">Jenis</span>
          <select v-model="form.jenis" :class="isian" :disabled="!!sunting">
            <option v-for="o in opsi.jenis" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
        </label>
        <label class="md:col-span-2"><span :class="label">Nama</span>
          <input v-model="form.nama" :class="isian" required maxlength="160" placeholder="APAR CO2 5 kg">
        </label>
        <label><span :class="label">Lokasi</span>
          <input v-model="form.lokasi" :class="isian" maxlength="160">
        </label>
        <label><span :class="label">Lintang</span>
          <input v-model="form.lat" type="number" step="any" :class="isian">
        </label>
        <label><span :class="label">Bujur</span>
          <input v-model="form.lng" type="number" step="any" :class="isian">
        </label>
        <label><span :class="label">Isi ulang terakhir</span>
          <input v-model="form.isi_ulang_terakhir" type="date" :class="isian">
        </label>
        <label><span :class="label">Kedaluwarsa</span>
          <input v-model="form.kedaluwarsa" type="date" :class="isian">
        </label>
        <label><span :class="label">Kalibrasi berlaku sampai</span>
          <input v-model="form.kalibrasi_sampai" type="date" :class="isian">
        </label>
        <label><span :class="label">Zona</span>
          <select v-model="form.zona_id" :class="isian">
            <option value="">Tanpa zona</option>
            <option v-for="o in opsi.zona" :key="o.nilai" :value="Number(o.nilai)">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Cek setiap (hari)</span>
          <input v-model.number="form.jadwal_cek_hari" type="number" min="1" max="366" required :class="isian">
        </label>
        <label><span :class="label">Kode barang</span>
          <input v-model="form.kode_barang" :class="isian" maxlength="60">
        </label>
        <label class="md:col-span-2"><span :class="label">Catatan</span>
          <input v-model="form.catatan" :class="isian" maxlength="2000">
        </label>
      </div>
      <div class="flex flex-wrap gap-2">
        <button type="submit" :disabled="form.processing" class="lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold disabled:opacity-60">Simpan</button>
        <button type="button" :class="tombolKecil" @click="buka = false">Batal</button>
      </div>
    </form>

    <div class="space-y-2.5">
      <div v-for="s in sarana" :key="s.id" class="bg-white rounded-2xl shadow-card border border-stone-100 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
              <span class="num text-[11.5px] font-bold text-stone-500">{{ s.kode }}</span>
              <span :class="chip" class="text-white" :style="{ background: warnaStatus[s.status] ?? '#9AA3AE' }">{{ s.labelStatus }}</span>
              <span :class="chip" class="bg-stone-100 text-stone-500">{{ s.labelJenis }}</span>
            </div>
            <div class="text-[13px] font-bold text-cam-ink mt-1">{{ s.nama }}</div>
            <div class="text-[11px] text-stone-400 mt-0.5">
              {{ s.lokasi || 'Lokasi belum diisi' }}<template v-if="s.zona"> · {{ s.zona }}</template> · cek terakhir {{ s.cekTerakhir ?? 'belum ada' }}
              <template v-if="s.kalibrasiLabel"> · kalibrasi sampai {{ s.kalibrasiLabel }}</template>
              <template v-if="s.alasan"> · {{ s.alasan }}</template>
            </div>
          </div>
          <div class="flex flex-wrap gap-2 shrink-0">
            <Link :href="s.urlCek" class="lime-gradient rounded-lg text-white px-3 py-1.5 text-[11.5px] font-bold">Cek</Link>
            <button type="button" :class="tombolKecil" @click="ubah(s)">Ubah</button>
            <button type="button" class="rounded-lg border border-red-200 px-3 py-1.5 text-[11.5px] font-bold text-red-600 hover:bg-red-50" @click="hapus(s)">Hapus</button>
          </div>
        </div>
      </div>
      <div v-if="!sarana.length" class="bg-white rounded-2xl border border-dashed border-stone-200 p-10 text-center text-[13px] text-stone-400">
        Belum ada sarana tercatat.
      </div>
    </div>
  </div>
</template>
