<script setup lang="ts">
/**
 * Matriks RKL-RPL, realisasi per semester, dan laporan pelaksanaan (Update 83).
 *
 * Angka dihitung server (App\Support\RklRpl::susun): realisasi tiap baris,
 * cakupan jadwal pemantauan per slot untuk baris RPL, hasil uji yang sudah
 * disetujui, dan persen ketaatan. Klaim "terlaksana" pada baris RPL yang
 * berjadwal ditolak server bila masih ada slot yang belum terpenuhi.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import RklNav from '../../Components/RklNav.vue';

type Opsi = { value: string; label: string };
type Dokumen = {
  id: number; jenis: string; jenisLabel: string; judul: string; label: string; nomorPersetujuan: string;
  tanggalPersetujuan: string | null; tanggalLabel: string | null; penerbit: string | null; penerimaLaporan: string | null;
  aktif: boolean; catatan: string | null; rkl?: number; rpl?: number; titik?: number;
};
type Realisasi = { id: number; status: string; statusLabel: string; uraian: string; bukti: string | null; kendala: string | null; oleh: string | null; diperbarui: string | null };
type Cakupan = { jadwal: number; jumlah: number; wajib: number; terpenuhi: number; menunggu: number; terlewat: number; berjalan: number; belum: number; persen: number | null; lengkap: boolean };
type Komitmen = {
  id: number; dokumenId: number; jenis: 'rkl' | 'rpl'; jenisLabel: string; kode: string; dampak: string; sumberDampak: string | null;
  tolokUkur: string | null; uraian: string; lokasi: string | null; periode: string | null; pelaksana: string | null; pengawas: string | null;
  aktif: boolean; realisasi: Realisasi | null; jadwal: number; cakupan: Cakupan | null;
};
type Hitung = { jumlah: number; terlaksana: number; sebagian: number; tidak: number; tidak_berlaku: number; kosong: number; persen: number | null };
type Hasil = {
  titik: string; titikKode: string | null; parameter: string | null; kode: string | null; satuan: string | null; rentang: string | null;
  acuan: string | null; jumlah: number; min: number; maks: number; rata: number; melampaui: number; tanggalMelampaui: string[];
};
type Laporan = { id: number; tahun: number; semester: number; nama: string; tanggal: string | null; nomor: string | null; catatan: string | null; oleh: string | null; ketaatan: number | null; cakupan: number | null };

const props = defineProps<{
  dokumen: Dokumen[];
  pilihan: Dokumen | null;
  periode: { tahun: number; semester: number; nama: string; awal: string; akhir: string; berakhir: boolean };
  semesterOpsi: Array<{ tahun: number; semester: number; label: string }>;
  komitmen: Komitmen[];
  hasil: Hasil[];
  ringkas: { semua: Hitung; rkl: Hitung; rpl: Hitung; pemantauan: Cakupan; uji: number; melampaui: number; rplTanpaJadwal: string[] } | null;
  laporan: Laporan | null;
  riwayat: Laporan[];
  alerts: Array<{ kode: string; level: string; judul: string; ket: string; saran: string }>;
  opsi: { jenisDokumen: Opsi[]; jenisKomitmen: Opsi[]; status: Opsi[]; slotLabel: Record<string, string>; hariLapor: number; kini: string };
  bolehKelola: boolean;
  tautan: Record<string, string | null>;
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const judulIsian = 'text-[11px] font-bold text-stone-500';
const angka = (v: number | null | undefined, d = 1) => v === null || v === undefined ? '—' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);
const persen = (v: number | null | undefined) => v === null || v === undefined ? '—' : `${angka(v)}%`;
const keIso = (dmy: string | null) => dmy ? dmy.split('-').reverse().join('-') : '';
const url = (k: string) => props.tautan[k] ?? '';

const warnaStatus: Record<string, string> = {
  terlaksana: 'bg-emerald-50 text-emerald-700',
  sebagian: 'bg-amber-50 text-amber-800',
  tidak: 'bg-red-50 text-red-700',
  tidak_berlaku: 'bg-stone-100 text-stone-600',
};
const warnaPersen = (p: number | null | undefined) => p === null || p === undefined ? 'text-stone-500' : p >= 90 ? 'text-emerald-700' : p >= 70 ? 'text-amber-700' : 'text-red-700';

/* ══════════ pilihan dokumen dan semester ══════════ */
const pilihDokumen = ref<number | string>(props.pilihan?.id ?? '');
const pilihSemester = ref(`${props.periode.tahun}-${props.periode.semester}`);
function muat() {
  const [tahun, semester] = pilihSemester.value.split('-');
  router.get(url('rkl'), { dokumen: pilihDokumen.value || undefined, tahun, semester }, { preserveScroll: true });
}

/* ══════════ matriks ══════════ */
const SARING = ['semua', 'rkl', 'rpl'] as const;
const saring = ref<(typeof SARING)[number]>('semua');
const tampil = computed(() => props.komitmen.filter((k) => saring.value === 'semua' || k.jenis === saring.value));
const berlaku = computed(() => props.ringkas ? props.ringkas.semua.jumlah - props.ringkas.semua.tidak_berlaku : 0);
const terisi = computed(() => props.ringkas ? props.ringkas.semua.jumlah - props.ringkas.semua.kosong : 0);
const terkunci = computed(() => props.laporan !== null);

/* ══════════ realisasi ══════════ */
const buka = ref<number | null>(null);
const real = useForm({ tahun: props.periode.tahun, semester: props.periode.semester, status: 'terlaksana', uraian: '', bukti: '', kendala: '' });
function isiRealisasi(k: Komitmen) {
  buka.value = buka.value === k.id ? null : k.id;
  real.clearErrors();
  real.tahun = props.periode.tahun;
  real.semester = props.periode.semester;
  real.status = k.realisasi?.status ?? (k.cakupan && !k.cakupan.lengkap ? 'sebagian' : 'terlaksana');
  real.uraian = k.realisasi?.uraian ?? '';
  real.bukti = k.realisasi?.bukti ?? '';
  real.kendala = k.realisasi?.kendala ?? '';
}
function simpanRealisasi(k: Komitmen) {
  real.post(url('simpanRealisasi').replace('__ID__', String(k.id)), { preserveScroll: true, onSuccess: () => { buka.value = null; } });
}
const perluKendala = computed(() => real.status === 'sebagian' || real.status === 'tidak');

/* ══════════ tambah dan ubah baris ══════════ */
const ubahKomitmenId = ref<number | null>(null);
const km = useForm({
  dokumen_id: props.pilihan?.id ?? '', jenis: 'rkl', kode: '', dampak: '', sumber_dampak: '', tolok_ukur: '', uraian: '',
  lokasi: '', periode: '', pelaksana: '', pengawas: '', aktif: true,
});
function ubahKomitmen(k: Komitmen) {
  ubahKomitmenId.value = k.id;
  km.clearErrors();
  Object.assign(km, {
    dokumen_id: k.dokumenId, jenis: k.jenis, kode: k.kode, dampak: k.dampak, sumber_dampak: k.sumberDampak ?? '', tolok_ukur: k.tolokUkur ?? '',
    uraian: k.uraian, lokasi: k.lokasi ?? '', periode: k.periode ?? '', pelaksana: k.pelaksana ?? '', pengawas: k.pengawas ?? '', aktif: k.aktif,
  });
  document.getElementById('form-komitmen')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
}
function batalKomitmen() {
  ubahKomitmenId.value = null;
  km.reset();
  km.clearErrors();
}
function simpanKomitmen() {
  if (ubahKomitmenId.value) {
    km.put(url('ubahKomitmen').replace('__ID__', String(ubahKomitmenId.value)), { preserveScroll: true, onSuccess: batalKomitmen });
  } else {
    km.post(url('simpanKomitmen'), { preserveScroll: true, onSuccess: () => km.reset('kode', 'dampak', 'sumber_dampak', 'tolok_ukur', 'uraian', 'lokasi', 'periode') });
  }
}

/* ══════════ laporan semester ══════════ */
const lap = useForm({
  dokumen_id: props.pilihan?.id ?? '', tahun: props.periode.tahun, semester: props.periode.semester,
  tanggal_kirim: keIso(props.laporan?.tanggal ?? null) || props.opsi.kini, nomor_tanda_terima: props.laporan?.nomor ?? '', catatan: props.laporan?.catatan ?? '',
});
function simpanLaporan() {
  lap.post(url('simpanLaporan'), { preserveScroll: true });
}

/* ══════════ dokumen ══════════ */
const tampilDokumen = ref(props.dokumen.length === 0);
const ubahDokumenId = ref<number | null>(null);
const dk = useForm({ jenis: 'amdal', judul: '', nomor_persetujuan: '', tanggal_persetujuan: '', penerbit: '', penerima_laporan: '', aktif: true, catatan: '' });
function ubahDokumen(d: Dokumen) {
  tampilDokumen.value = true;
  ubahDokumenId.value = d.id;
  dk.clearErrors();
  Object.assign(dk, {
    jenis: d.jenis, judul: d.judul, nomor_persetujuan: d.nomorPersetujuan, tanggal_persetujuan: d.tanggalPersetujuan ?? '',
    penerbit: d.penerbit ?? '', penerima_laporan: d.penerimaLaporan ?? '', aktif: d.aktif, catatan: d.catatan ?? '',
  });
}
function batalDokumen() {
  ubahDokumenId.value = null;
  dk.reset();
  dk.clearErrors();
}
function simpanDokumen() {
  if (ubahDokumenId.value) {
    dk.put(url('ubahDokumen').replace('__ID__', String(ubahDokumenId.value)), { preserveScroll: true, onSuccess: batalDokumen });
  } else {
    dk.post(url('simpanDokumen'), { onSuccess: batalDokumen });
  }
}
</script>

<template>
  <Head title="RKL-RPL & Laporan Semester" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <RklNav :tautan="props.tautan" aktif="rkl" />

    <!-- ═══════════ pilihan ═══════════ -->
    <section :class="kartu" class="flex flex-wrap items-end gap-3">
      <label :class="judulIsian" class="min-w-[260px] flex-1">Dokumen lingkungan
        <select v-model="pilihDokumen" :class="masukan" @change="muat">
          <option v-if="!dokumen.length" value="">Belum ada dokumen</option>
          <option v-for="d in dokumen" :key="d.id" :value="d.id">{{ d.label }} · {{ d.judul }}{{ d.aktif ? '' : ' (nonaktif)' }}</option>
        </select>
      </label>
      <label :class="judulIsian" class="min-w-[220px]">Semester
        <select v-model="pilihSemester" :class="masukan" @change="muat">
          <option v-for="s in semesterOpsi" :key="`${s.tahun}-${s.semester}`" :value="`${s.tahun}-${s.semester}`">{{ s.label }}</option>
        </select>
      </label>
      <a v-if="props.tautan.cetak" :href="props.tautan.cetak" target="_blank" rel="noopener" class="eq-btn-utama">Cetak laporan semester</a>
    </section>

    <section v-if="alerts.length" class="grid gap-3 md:grid-cols-2">
      <div v-for="p in alerts" :key="p.kode" class="rounded-2xl border p-4" :class="p.level === 'tinggi' ? 'border-red-100 bg-red-50' : 'border-amber-100 bg-amber-50'">
        <p class="text-[12.5px] font-bold" :class="p.level === 'tinggi' ? 'text-red-700' : 'text-amber-800'">{{ p.judul }}</p>
        <p class="mt-1 text-[11.5px] text-stone-600">{{ p.ket }}</p>
        <p class="mt-1 text-[11.5px] text-stone-500"><span class="font-bold">Saran:</span> {{ p.saran }}</p>
      </div>
    </section>

    <!-- ═══════════ belum ada dokumen ═══════════ -->
    <section v-if="!pilihan" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Mulai dari dokumen persetujuan lingkungannya</h2>
      <p class="mt-1 text-[12px] text-stone-600">
        Matriks RKL-RPL (atau UKL-UPL), jadwal pemantauan, dan laporan semester menginduk pada dokumen lingkungan yang sudah disetujui.
        Keputusan persetujuannya memuat kewajiban menyampaikan laporan pelaksanaan setiap enam bulan (PP 22/2021 Pasal 49 dan Pasal 63).
      </p>
      <p v-if="!bolehKelola" class="mt-2 text-[12px] text-stone-500">Dokumen didaftarkan admin, KTT, atau petugas OHSE.</p>
    </section>

    <template v-if="pilihan && ringkas">
      <!-- ═══════════ kartu ringkas ═══════════ -->
      <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div :class="kartu">
          <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Ketaatan {{ periode.nama }}</p>
          <p class="mt-1 text-[26px] font-extrabold" :class="warnaPersen(ringkas.semua.persen)">{{ persen(ringkas.semua.persen) }}</p>
          <p class="text-[11px] text-stone-500">{{ ringkas.semua.terlaksana }} dari {{ berlaku }} baris terlaksana · {{ ringkas.semua.sebagian }} sebagian · {{ ringkas.semua.tidak }} tidak</p>
        </div>
        <div :class="kartu">
          <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Realisasi terisi</p>
          <p class="mt-1 text-[26px] font-extrabold" :class="ringkas.semua.kosong ? 'text-amber-700' : 'text-emerald-700'">{{ terisi }}/{{ ringkas.semua.jumlah }}</p>
          <p class="text-[11px] text-stone-500">RKL {{ ringkas.rkl.jumlah - ringkas.rkl.kosong }}/{{ ringkas.rkl.jumlah }} · RPL {{ ringkas.rpl.jumlah - ringkas.rpl.kosong }}/{{ ringkas.rpl.jumlah }}</p>
        </div>
        <div :class="kartu">
          <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Cakupan pemantauan</p>
          <p class="mt-1 text-[26px] font-extrabold" :class="warnaPersen(ringkas.pemantauan.persen)">{{ persen(ringkas.pemantauan.persen) }}</p>
          <p class="text-[11px] text-stone-500">{{ ringkas.pemantauan.terpenuhi }} dari {{ ringkas.pemantauan.wajib }} slot jatuh tempo · {{ ringkas.pemantauan.terlewat }} terlewat · {{ ringkas.pemantauan.menunggu }} menunggu tinjauan</p>
        </div>
        <div :class="kartu">
          <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Laporan semester</p>
          <p class="mt-1 text-[15px] font-extrabold" :class="laporan ? 'text-emerald-700' : periode.berakhir ? 'text-amber-700' : 'text-stone-600'">
            {{ laporan ? 'Terkirim ' + laporan.tanggal : periode.berakhir ? 'Belum dicatat' : 'Semester berjalan' }}
          </p>
          <p class="text-[11px] text-stone-500">{{ periode.awal }} sampai {{ periode.akhir }} · {{ ringkas.uji }} hasil uji disetujui · {{ ringkas.melampaui }} melampaui baku mutu</p>
        </div>
      </section>

      <!-- ═══════════ matriks ═══════════ -->
      <section :class="kartu">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
          <div>
            <h2 class="text-[14px] font-bold text-cam-ink">Matriks RKL-RPL dan realisasi {{ periode.nama }}</h2>
            <p class="text-[11.5px] text-stone-500">{{ pilihan.label }} · {{ pilihan.judul }}</p>
          </div>
          <div class="flex gap-1">
            <button v-for="s in SARING" :key="s" type="button" class="rounded-full px-3 py-1 text-[11px] font-bold"
                    :class="saring === s ? 'bg-cam-ink text-white' : 'border border-stone-200 bg-white text-stone-500'" @click="saring = s">
              {{ s === 'semua' ? 'Semua' : s.toUpperCase() }}
            </button>
          </div>
        </div>
        <p v-if="terkunci" class="mt-2 rounded-lg bg-stone-100 px-3 py-2 text-[11.5px] text-stone-600">
          Laporan semester ini sudah tercatat terkirim, jadi realisasinya terkunci. Perbaikan dicatat pada semester berikutnya.
        </p>
        <p v-if="ringkas.rplTanpaJadwal.length" class="mt-2 text-[11.5px] text-amber-700">
          Baris RPL tanpa jadwal: {{ ringkas.rplTanpaJadwal.join(', ') }}. Cakupannya tidak dapat diperiksa sampai jadwalnya ditautkan di halaman titik dan jadwal pantau.
        </p>
        <p v-if="!komitmen.length" class="mt-3 text-[12px] text-stone-400">Matriks dokumen ini masih kosong.</p>
        <div v-else class="mt-3 overflow-x-auto">
          <table class="w-full min-w-[980px] text-[12px]">
            <thead>
              <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
                <th class="py-2 pr-3">Kode</th><th class="py-2 pr-3">Dampak dan sumbernya</th><th class="py-2 pr-3">Tolok ukur</th>
                <th class="py-2 pr-3">Pengelolaan atau pemantauan</th><th class="py-2 pr-3">Institusi</th><th class="py-2 pr-3">Realisasi</th><th class="py-2"></th>
              </tr>
            </thead>
            <tbody>
              <template v-for="k in tampil" :key="k.id">
                <tr class="border-t border-stone-100 align-top" :class="k.aktif ? '' : 'opacity-60'">
                  <td class="py-2 pr-3 font-bold text-cam-ink">{{ k.kode }}<span class="block text-[10.5px] font-normal text-stone-500">{{ k.jenis.toUpperCase() }}{{ k.aktif ? '' : ' · nonaktif' }}</span></td>
                  <td class="py-2 pr-3">{{ k.dampak }}<span v-if="k.sumberDampak" class="block text-[10.5px] text-stone-500">Sumber: {{ k.sumberDampak }}</span></td>
                  <td class="py-2 pr-3 text-stone-600">{{ k.tolokUkur || '—' }}</td>
                  <td class="py-2 pr-3">
                    <span class="whitespace-pre-line">{{ k.uraian }}</span>
                    <span v-if="k.lokasi || k.periode" class="block text-[10.5px] text-stone-500">{{ [k.lokasi, k.periode].filter(Boolean).join(' · ') }}</span>
                  </td>
                  <td class="py-2 pr-3 text-[11px] text-stone-600">
                    <span v-if="k.pelaksana" class="block">Pelaksana: {{ k.pelaksana }}</span>
                    <span v-if="k.pengawas" class="block">Pengawas: {{ k.pengawas }}</span>
                  </td>
                  <td class="py-2 pr-3">
                    <span v-if="k.realisasi" class="rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="warnaStatus[k.realisasi.status]">{{ k.realisasi.statusLabel }}</span>
                    <span v-else-if="k.aktif" class="text-[11px] text-stone-400">Belum diisi</span>
                    <span v-if="k.cakupan" class="mt-1 block text-[10.5px]" :class="k.cakupan.lengkap ? 'text-emerald-700' : 'text-stone-600'">
                      Contoh {{ k.cakupan.terpenuhi }}/{{ k.cakupan.jumlah }} slot<span v-if="k.cakupan.terlewat"> · {{ k.cakupan.terlewat }} terlewat</span><span v-if="k.cakupan.menunggu"> · {{ k.cakupan.menunggu }} menunggu tinjauan</span>
                    </span>
                    <span v-else-if="k.jenis === 'rpl' && k.aktif" class="mt-1 block text-[10.5px] text-amber-700">Belum berjadwal</span>
                  </td>
                  <td class="whitespace-nowrap py-2 text-right">
                    <button v-if="bolehKelola && k.aktif && !terkunci" type="button" class="text-[11px] font-bold text-emerald-700" @click="isiRealisasi(k)">
                      {{ buka === k.id ? 'Tutup' : k.realisasi ? 'Ubah realisasi' : 'Isi realisasi' }}
                    </button>
                    <button v-if="bolehKelola" type="button" class="ml-3 text-[11px] font-bold text-stone-500" @click="ubahKomitmen(k)">Ubah baris</button>
                  </td>
                </tr>
                <tr v-if="k.realisasi && buka !== k.id" class="align-top">
                  <td></td>
                  <td colspan="6" class="pb-3 pr-3 text-[11px] text-stone-600">
                    <span class="font-bold">Realisasi:</span> {{ k.realisasi.uraian }}
                    <span v-if="k.realisasi.bukti"> · <span class="font-bold">Bukti:</span> {{ k.realisasi.bukti }}</span>
                    <span v-if="k.realisasi.kendala" class="block text-amber-800"><span class="font-bold">Kendala:</span> {{ k.realisasi.kendala }}</span>
                    <span class="block text-[10.5px] text-stone-400">{{ k.realisasi.oleh ?? 'Tanpa nama' }} · {{ k.realisasi.diperbarui }}</span>
                  </td>
                </tr>
                <tr v-if="buka === k.id" class="bg-stone-50">
                  <td colspan="7" class="p-3">
                    <form class="grid gap-3 md:grid-cols-4" @submit.prevent="simpanRealisasi(k)">
                      <label :class="judulIsian">Status pada {{ periode.nama }}
                        <select v-model="real.status" :class="masukan" required>
                          <option v-for="s in opsi.status" :key="s.value" :value="s.value">{{ s.label }}</option>
                        </select>
                      </label>
                      <label :class="judulIsian" class="md:col-span-3">Uraian realisasi
                        <textarea v-model="real.uraian" rows="2" :class="masukan" required minlength="5" maxlength="3000"
                                  placeholder="Apa yang dilakukan, di mana, berapa banyak, dan hasilnya"></textarea>
                      </label>
                      <label :class="judulIsian" class="md:col-span-2">Bukti
                        <input v-model="real.bukti" type="text" :class="masukan" maxlength="300" placeholder="Nomor dokumen, foto, laporan pelaksana, atau catatan lapangan" />
                      </label>
                      <label v-if="perluKendala" :class="judulIsian" class="md:col-span-2">Kendala dan rencana perbaikan
                        <textarea v-model="real.kendala" rows="2" :class="masukan" maxlength="3000" required></textarea>
                      </label>
                      <p v-if="k.cakupan" class="text-[11px] text-stone-600 md:col-span-4">
                        Baris ini berjadwal: {{ k.cakupan.terpenuhi }} dari {{ k.cakupan.jumlah }} slot pada semester ini berisi hasil uji yang disetujui.
                        Terlaksana hanya dapat dipilih bila seluruh slotnya terpenuhi; hasil uji itu sendiri menjadi buktinya.
                      </p>
                      <div class="flex items-end gap-2 md:col-span-4">
                        <button class="eq-btn-utama" :disabled="real.processing">Simpan realisasi</button>
                        <button type="button" class="text-[11px] font-bold text-stone-500" @click="buka = null">Batal</button>
                      </div>
                    </form>
                    <p v-for="(e, kunci) in real.errors" :key="kunci" class="mt-2 text-[11px] text-red-600">{{ e }}</p>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </section>

      <!-- ═══════════ hasil pemantauan ═══════════ -->
      <section :class="kartu">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
          <h2 class="text-[14px] font-bold text-cam-ink">Hasil pemantauan {{ periode.nama }}</h2>
          <Link :href="url('titik')" class="text-[11.5px] font-bold text-cam-orange-dark hover:underline">Titik dan jadwal pantau</Link>
        </div>
        <p class="text-[11.5px] text-stone-500">Hanya hasil uji yang sudah disetujui, pada titik yang ditetapkan dokumen ini atau berjadwal untuk baris RPL-nya.</p>
        <p v-if="!hasil.length" class="mt-2 text-[12px] text-stone-400">Belum ada hasil uji yang disetujui pada semester ini.</p>
        <div v-else class="mt-3 overflow-x-auto">
          <table class="w-full min-w-[760px] text-[12px]">
            <thead>
              <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
                <th class="py-2 pr-3">Titik</th><th class="py-2 pr-3">Parameter</th><th class="py-2 pr-3 text-right">Uji</th>
                <th class="py-2 pr-3 text-right">Terendah</th><th class="py-2 pr-3 text-right">Tertinggi</th><th class="py-2 pr-3 text-right">Rata-rata</th>
                <th class="py-2 pr-3">Baku mutu</th><th class="py-2">Melampaui</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="h in hasil" :key="`${h.titik}-${h.kode}`" class="border-t border-stone-100">
                <td class="py-2 pr-3 font-bold text-cam-ink">{{ h.titik }}</td>
                <td class="py-2 pr-3">{{ h.parameter }}<span v-if="h.satuan" class="text-stone-500"> ({{ h.satuan }})</span></td>
                <td class="py-2 pr-3 text-right">{{ h.jumlah }}</td>
                <td class="py-2 pr-3 text-right">{{ angka(h.min, 3) }}</td>
                <td class="py-2 pr-3 text-right">{{ angka(h.maks, 3) }}</td>
                <td class="py-2 pr-3 text-right">{{ angka(h.rata, 3) }}</td>
                <td class="py-2 pr-3 text-stone-600">{{ h.rentang }}</td>
                <td class="py-2" :class="h.melampaui ? 'font-bold text-red-700' : 'text-emerald-700'">
                  {{ h.melampaui ? `${h.melampaui} kali (${h.tanggalMelampaui.join(', ')})` : 'Tidak' }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <!-- ═══════════ laporan semester ═══════════ -->
      <section class="grid gap-4 lg:grid-cols-2">
        <div :class="kartu">
          <h2 class="text-[14px] font-bold text-cam-ink">Laporan pelaksanaan {{ periode.nama }}</h2>
          <p class="text-[11.5px] text-stone-500">
            Dikirim lewat sistem pelaporan instansi lingkungan kepada {{ pilihan.penerimaLaporan || 'instansi penerima laporan' }}.
            Catat di sini sesudah terkirim; seluruh baris aktif harus sudah berisi realisasi. Lewat {{ opsi.hariLapor }} hari sesudah semester berakhir, peringatannya naik menjadi tinggi.
          </p>
          <p v-if="laporan" class="mt-2 rounded-lg bg-emerald-50 px-3 py-2 text-[12px] text-emerald-700">
            Terkirim {{ laporan.tanggal }}<span v-if="laporan.nomor">, tanda terima {{ laporan.nomor }}</span><span v-if="laporan.oleh">, dicatat {{ laporan.oleh }}</span>.
          </p>
          <form v-if="bolehKelola" class="mt-3 grid gap-3 sm:grid-cols-2" @submit.prevent="simpanLaporan">
            <label :class="judulIsian">Tanggal kirim
              <input v-model="lap.tanggal_kirim" type="date" :class="masukan" :max="opsi.kini" required />
            </label>
            <label :class="judulIsian">Nomor tanda terima
              <input v-model="lap.nomor_tanda_terima" type="text" :class="masukan" maxlength="80" />
            </label>
            <label :class="judulIsian" class="sm:col-span-2">Catatan
              <input v-model="lap.catatan" type="text" :class="masukan" maxlength="300" />
            </label>
            <div class="sm:col-span-2">
              <button class="eq-btn-utama" :disabled="lap.processing">{{ laporan ? 'Perbarui catatan laporan' : 'Catat laporan terkirim' }}</button>
            </div>
          </form>
          <p v-for="(e, kunci) in lap.errors" :key="kunci" class="mt-2 text-[11px] text-red-600">{{ e }}</p>
        </div>
        <div :class="kartu">
          <h2 class="text-[14px] font-bold text-cam-ink">Riwayat laporan</h2>
          <p v-if="!riwayat.length" class="mt-2 text-[12px] text-stone-400">Belum ada laporan yang dicatat untuk dokumen ini.</p>
          <table v-else class="mt-3 w-full text-[12px]">
            <thead>
              <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
                <th class="py-2 pr-3">Semester</th><th class="py-2 pr-3">Dikirim</th><th class="py-2 pr-3">Tanda terima</th>
                <th class="py-2 pr-3 text-right">Ketaatan</th><th class="py-2 text-right">Cakupan</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="r in riwayat" :key="r.id" class="border-t border-stone-100">
                <td class="py-2 pr-3">{{ r.nama }}</td>
                <td class="py-2 pr-3">{{ r.tanggal }}</td>
                <td class="py-2 pr-3">{{ r.nomor || '—' }}</td>
                <td class="py-2 pr-3 text-right" :class="warnaPersen(r.ketaatan)">{{ persen(r.ketaatan) }}</td>
                <td class="py-2 text-right" :class="warnaPersen(r.cakupan)">{{ persen(r.cakupan) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </template>

    <!-- ═══════════ tambah atau ubah baris matriks ═══════════ -->
    <section v-if="bolehKelola && pilihan" id="form-komitmen" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">{{ ubahKomitmenId ? `Ubah baris ${km.kode}` : 'Tambah baris matriks' }}</h2>
      <p class="text-[11.5px] text-stone-500">Salin dari matriks RKL-RPL atau UKL-UPL yang disetujui. Baris RPL dihubungkan ke titik dan parameternya lewat jadwal pemantauan.</p>
      <form class="mt-3 grid gap-3 md:grid-cols-4" @submit.prevent="simpanKomitmen">
        <label :class="judulIsian">Jenis
          <select v-model="km.jenis" :class="masukan" required>
            <option v-for="j in opsi.jenisKomitmen" :key="j.value" :value="j.value">{{ j.label }}</option>
          </select>
        </label>
        <label :class="judulIsian">Kode
          <input v-model="km.kode" type="text" :class="masukan" maxlength="30" required placeholder="RKL-01" />
        </label>
        <label :class="judulIsian" class="md:col-span-2">Dampak lingkungan
          <input v-model="km.dampak" type="text" :class="masukan" maxlength="200" required placeholder="Peningkatan erosi dan sedimentasi" />
        </label>
        <label :class="judulIsian" class="md:col-span-2">Sumber dampak
          <input v-model="km.sumber_dampak" type="text" :class="masukan" maxlength="200" />
        </label>
        <label :class="judulIsian" class="md:col-span-2">Tolok ukur atau indikator
          <input v-model="km.tolok_ukur" type="text" :class="masukan" maxlength="300" />
        </label>
        <label :class="judulIsian" class="md:col-span-4">Bentuk pengelolaan atau metode pemantauan
          <textarea v-model="km.uraian" rows="2" :class="masukan" maxlength="3000" required></textarea>
        </label>
        <label :class="judulIsian">Lokasi
          <input v-model="km.lokasi" type="text" :class="masukan" maxlength="200" />
        </label>
        <label :class="judulIsian">Periode atau frekuensi
          <input v-model="km.periode" type="text" :class="masukan" maxlength="150" placeholder="Setiap bulan selama operasi" />
        </label>
        <label :class="judulIsian">Pelaksana
          <input v-model="km.pelaksana" type="text" :class="masukan" maxlength="150" />
        </label>
        <label :class="judulIsian">Pengawas
          <input v-model="km.pengawas" type="text" :class="masukan" maxlength="150" />
        </label>
        <label class="flex items-center gap-2 text-[12px] text-stone-600">
          <input v-model="km.aktif" type="checkbox" class="rounded border-stone-300" /> Baris aktif
        </label>
        <div class="flex items-end gap-2 md:col-span-3">
          <button class="eq-btn-utama" :disabled="km.processing">{{ ubahKomitmenId ? 'Simpan perubahan' : 'Tambah baris' }}</button>
          <button v-if="ubahKomitmenId" type="button" class="text-[11px] font-bold text-stone-500" @click="batalKomitmen">Batal</button>
        </div>
      </form>
      <p v-for="(e, kunci) in km.errors" :key="kunci" class="mt-2 text-[11px] text-red-600">{{ e }}</p>
    </section>

    <!-- ═══════════ dokumen lingkungan ═══════════ -->
    <section :class="kartu">
      <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="text-[14px] font-bold text-cam-ink">Dokumen persetujuan lingkungan</h2>
        <button v-if="bolehKelola" type="button" class="text-[11.5px] font-bold text-cam-orange-dark hover:underline" @click="tampilDokumen = !tampilDokumen">
          {{ tampilDokumen ? 'Tutup formulir' : 'Tambah dokumen' }}
        </button>
      </div>
      <table v-if="dokumen.length" class="mt-3 w-full text-[12px]">
        <thead>
          <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
            <th class="py-2 pr-3">Dokumen</th><th class="py-2 pr-3">Keputusan persetujuan</th><th class="py-2 pr-3">Isi</th><th class="py-2"></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="d in dokumen" :key="d.id" class="border-t border-stone-100 align-top" :class="d.aktif ? '' : 'opacity-60'">
            <td class="py-2 pr-3"><span class="font-bold text-cam-ink">{{ d.judul }}</span><span class="block text-[10.5px] text-stone-500">{{ d.jenisLabel }}{{ d.aktif ? '' : ' · nonaktif' }}</span></td>
            <td class="py-2 pr-3">{{ d.nomorPersetujuan }}<span class="block text-[10.5px] text-stone-500">{{ d.tanggalLabel }}<span v-if="d.penerbit"> · {{ d.penerbit }}</span></span></td>
            <td class="py-2 pr-3 text-stone-600">{{ d.rkl ?? 0 }} RKL · {{ d.rpl ?? 0 }} RPL · {{ d.titik ?? 0 }} titik</td>
            <td class="py-2 text-right"><button v-if="bolehKelola" type="button" class="text-[11px] font-bold text-stone-500" @click="ubahDokumen(d)">Ubah</button></td>
          </tr>
        </tbody>
      </table>
      <form v-if="bolehKelola && tampilDokumen" class="mt-4 grid gap-3 md:grid-cols-4" @submit.prevent="simpanDokumen">
        <label :class="judulIsian">Jenis dokumen
          <select v-model="dk.jenis" :class="masukan" required>
            <option v-for="j in opsi.jenisDokumen" :key="j.value" :value="j.value">{{ j.label }}</option>
          </select>
        </label>
        <label :class="judulIsian" class="md:col-span-3">Judul kegiatan
          <input v-model="dk.judul" type="text" :class="masukan" maxlength="200" required />
        </label>
        <label :class="judulIsian" class="md:col-span-2">Nomor keputusan persetujuan
          <input v-model="dk.nomor_persetujuan" type="text" :class="masukan" maxlength="120" required />
        </label>
        <label :class="judulIsian">Tanggal persetujuan
          <input v-model="dk.tanggal_persetujuan" type="date" :class="masukan" :max="opsi.kini" required />
        </label>
        <label :class="judulIsian">Penerbit
          <input v-model="dk.penerbit" type="text" :class="masukan" maxlength="150" />
        </label>
        <label :class="judulIsian" class="md:col-span-4">Instansi penerima laporan
          <input v-model="dk.penerima_laporan" type="text" :class="masukan" maxlength="300" placeholder="Pisahkan dengan titik koma" />
        </label>
        <label :class="judulIsian" class="md:col-span-3">Catatan
          <input v-model="dk.catatan" type="text" :class="masukan" maxlength="2000" />
        </label>
        <label class="flex items-center gap-2 text-[12px] text-stone-600">
          <input v-model="dk.aktif" type="checkbox" class="rounded border-stone-300" /> Dokumen berlaku
        </label>
        <div class="flex items-end gap-2 md:col-span-4">
          <button class="eq-btn-utama" :disabled="dk.processing">{{ ubahDokumenId ? 'Simpan perubahan' : 'Daftarkan dokumen' }}</button>
          <button v-if="ubahDokumenId" type="button" class="text-[11px] font-bold text-stone-500" @click="batalDokumen">Batal</button>
        </div>
      </form>
      <p v-for="(e, kunci) in dk.errors" :key="kunci" class="mt-2 text-[11px] text-red-600">{{ e }}</p>
    </section>
  </div>
</template>
