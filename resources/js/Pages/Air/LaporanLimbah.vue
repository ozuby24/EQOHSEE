<script setup lang="ts">
/**
 * Pelampauan & laporan triwulan air limbah (Update 84).
 *
 * Pelampauan dihitung server dari data yang sudah disetujui: uji
 * laboratorium, beban pencemaran, pemantauan harian (pH, TSS, Fe, Mn), dan
 * debit harian. Yang dicatat di sini adalah penyebab, curah hujan,
 * penanggulangan, dan surat laporannya kepada instansi (Kepmen LH 113/2003
 * Pasal 3 ayat (2)). Laporan triwulan baru dapat dicatat sesudah
 * triwulannya berakhir dan seluruh pelampauannya dicatat (Pasal 10 ayat (2)
 * huruf c).
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AirNav from '../../Components/AirNav.vue';

type Opsi = { value: string; label: string };
type Izin = { kode: string; label: string; boleh: boolean; ket: string; sisa: number | null; sejak: string | null };
type Catatan = {
  id: number; penyebab: string; penyebabLabel: string; curahHujan: number | null; uraian: string; tindakan: string;
  dilaporkan: string | null; dilaporkanLabel: string | null; nomorSurat: string | null; oleh: string | null;
};
type Temuan = {
  kunci: string; penaatanId: number; titik: string; jenis: string; jenisLabel: string; tanggal: string; tanggalLabel: string;
  parameter: string; nama: string; nilai: number; satuan: string | null; batas: string; curahHujan: number | null; catatan: Catatan | null;
};
type Ringkas = {
  titik: number; izinBermasalah: number; membuang: number; tanpaPh: number; volume: number; ketaatanHarian: number | null;
  ujiSah: number; ujiLampau: number; ketaatanLab: number | null; cakupan: { persen: number | null; terpenuhi: number; wajib: number };
  temuan: number; dicatat: number; dilaporkan: number;
};
type TitikRingkas = {
  id: number; kode: string; label: string; izin: Izin; kolam: string | null;
  harian: { membuang: number; tanpaPh: number; ketaatan: number | null; volume: number };
  cakupan: { persen: number | null; terpenuhi: number; wajib: number }; ketaatanLab: number | null;
  temuanJumlah: number; temuanDicatat: number; temuanDilapor: number;
};
type Laporan = {
  id: number; tahun: number; triwulan: number; nama: string; tanggal: string | null; nomor: string; penerima: string | null;
  catatan: string | null; oleh: string | null; ketaatanHarian: number | null; ketaatanLab: number | null; temuan: number | null;
};

const props = defineProps<{
  periode: { tahun: number; triwulan: number; nama: string; awal: string; akhir: string; berakhir: boolean };
  triwulanOpsi: Array<{ tahun: number; triwulan: number; label: string }>;
  titik: TitikRingkas[];
  ringkas: Ringkas;
  temuan: Temuan[];
  laporan: Laporan | null;
  riwayat: Laporan[];
  penerima: string | null;
  opsi: { penyebab: Opsi[]; kini: string };
  bolehKelola: boolean;
  tautan: Record<string, string | null>;
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const judulIsian = 'text-[11px] font-bold text-stone-500';
const url = (k: string) => props.tautan[k] ?? '';
const angka = (v: number | null | undefined, d = 2) => v === null || v === undefined ? '—' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);
const persen = (v: number | null | undefined) => v === null || v === undefined ? '—' : `${angka(v, 1)}%`;
const warnaPersen = (p: number | null | undefined) => p === null || p === undefined ? 'text-stone-500' : p >= 95 ? 'text-emerald-700' : p >= 80 ? 'text-amber-700' : 'text-red-700';

const pilihTriwulan = ref(`${props.periode.tahun}-${props.periode.triwulan}`);
function muat() {
  const [tahun, triwulan] = pilihTriwulan.value.split('-');
  router.get(url('laporanLimbah'), { tahun, triwulan }, { preserveScroll: true });
}
const belumDicatat = computed(() => props.ringkas.temuan - props.ringkas.dicatat);

/* ══════════ catatan pelampauan ══════════ */
const dipilih = ref<Temuan | null>(null);
const lp = useForm({
  penyebab: 'cuaca', curah_hujan_mm: '' as number | string, uraian: '', tindakan: '', dilaporkan_pada: '', nomor_surat: '',
});
function catat(x: Temuan) {
  dipilih.value = x;
  lp.clearErrors();
  const c = x.catatan;
  Object.assign(lp, {
    penyebab: c?.penyebab ?? 'cuaca', curah_hujan_mm: c?.curahHujan ?? x.curahHujan ?? '', uraian: c?.uraian ?? '',
    tindakan: c?.tindakan ?? '', dilaporkan_pada: c?.dilaporkan ?? '', nomor_surat: c?.nomorSurat ?? '',
  });
  document.getElementById('form-lampau')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
}
function batalCatat() {
  dipilih.value = null;
  lp.reset();
  lp.clearErrors();
}
function simpanCatat() {
  const x = dipilih.value;
  if (!x) return;
  const isi = (d: Record<string, any>) => ({
    penyebab: d.penyebab, curah_hujan_mm: d.curah_hujan_mm === '' ? null : d.curah_hujan_mm, uraian: d.uraian, tindakan: d.tindakan,
    dilaporkan_pada: d.dilaporkan_pada || null, nomor_surat: d.nomor_surat,
  });
  if (x.catatan) {
    lp.transform((d) => isi(d)).put(url('ubahPelampauan').replace('__ID__', String(x.catatan.id)), { preserveScroll: true, onSuccess: batalCatat });
  } else {
    lp.transform((d) => ({ ...isi(d), penaatan_id: x.penaatanId, kunci: x.kunci })).post(url('simpanPelampauan'), { preserveScroll: true, onSuccess: batalCatat });
  }
}

/* ══════════ laporan triwulan ══════════ */
const lap = useForm({ tanggal_kirim: props.opsi.kini, nomor: '', penerima: props.penerima ?? '', catatan: '' });
function simpanLaporan() {
  lap.transform((d) => ({ ...d, tahun: props.periode.tahun, triwulan: props.periode.triwulan }))
    .post(url('simpanLaporan'), { preserveScroll: true, onSuccess: () => lap.reset('nomor', 'catatan') });
}
</script>

<template>
  <Head title="Pelampauan & Laporan Air Limbah" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <AirNav :tautan="props.tautan" aktif="laporanLimbah" />

    <section :class="kartu" class="flex flex-wrap items-end justify-between gap-3">
      <label :class="judulIsian" class="min-w-[260px]">Triwulan
        <select v-model="pilihTriwulan" :class="masukan" @change="muat">
          <option v-for="s in triwulanOpsi" :key="`${s.tahun}-${s.triwulan}`" :value="`${s.tahun}-${s.triwulan}`">{{ s.label }}</option>
        </select>
      </label>
      <p class="max-w-[620px] text-[11.5px] text-stone-500">
        {{ periode.awal }} sampai {{ periode.akhir }}{{ periode.berakhir ? '' : ' (masih berjalan)' }}. Pelampauan karena keadaan atau cuaca tertentu
        wajib dilaporkan beserta penanggulangannya kepada bupati/wali kota dengan tembusan gubernur dan menteri.
      </p>
      <a :href="url('cetak')" class="eq-btn-lain">Cetak laporan triwulan</a>
    </section>

    <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Pelampauan</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="ringkas.temuan ? 'text-red-700' : 'text-emerald-700'">{{ ringkas.temuan }}</p>
        <p class="text-[11px] text-stone-500">
          {{ ringkas.dicatat }} dicatat · {{ ringkas.dilaporkan }} dilaporkan<span v-if="belumDicatat" class="font-bold text-red-700"> · {{ belumDicatat }} belum dicatat</span>
        </p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Ketaatan harian</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="warnaPersen(ringkas.ketaatanHarian)">{{ persen(ringkas.ketaatanHarian) }}</p>
        <p class="text-[11px] text-stone-500">{{ ringkas.membuang }} hari membuang · {{ angka(ringkas.volume, 0) }} m³</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Ketaatan uji laboratorium</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="warnaPersen(ringkas.ketaatanLab)">{{ persen(ringkas.ketaatanLab) }}</p>
        <p class="text-[11px] text-stone-500">cakupan bulanan {{ persen(ringkas.cakupan.persen) }} ({{ ringkas.cakupan.terpenuhi }} dari {{ ringkas.cakupan.wajib }} slot)</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Laporan triwulan</p>
        <p class="mt-1 text-[18px] font-extrabold" :class="laporan ? 'text-emerald-700' : periode.berakhir ? 'text-red-700' : 'text-stone-500'">
          {{ laporan ? 'Terkirim' : periode.berakhir ? 'Belum tercatat' : 'Triwulan berjalan' }}
        </p>
        <p class="text-[11px] text-stone-500">{{ laporan ? `${laporan.tanggal} · ${laporan.nomor}` : 'paling sedikit tiga bulan sekali' }}</p>
      </div>
    </section>

    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Penaatan per titik</h2>
      <p v-if="!titik.length" class="mt-2 text-[12px] text-stone-500">
        Belum ada titik penaatan aktif. <Link :href="url('limbah')" class="font-bold hover:underline">Daftarkan titik penaatan</Link>.
      </p>
      <div v-else class="mt-2 overflow-x-auto">
        <table class="w-full min-w-[860px] text-[12px]">
          <thead>
            <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
              <th class="py-2 pr-3">Titik</th><th class="py-2 pr-3">Persetujuan</th><th class="py-2 pr-3">Hari membuang</th>
              <th class="py-2 pr-3">Ketaatan harian</th><th class="py-2 pr-3">Cakupan uji</th><th class="py-2 pr-3">Ketaatan uji</th><th class="py-2">Pelampauan</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="t in titik" :key="t.id" class="border-t border-stone-100">
              <td class="py-2 pr-3"><b class="text-cam-ink">{{ t.kode }}</b> <span class="text-stone-500">{{ t.label.replace(t.kode, '').trim() }}</span></td>
              <td class="py-2 pr-3" :class="t.izin.boleh ? 'text-stone-600' : 'font-bold text-red-700'">{{ t.izin.label }}</td>
              <td class="py-2 pr-3">{{ t.harian.membuang }}<span v-if="t.harian.tanpaPh" class="text-amber-700"> ({{ t.harian.tanpaPh }} tanpa pH)</span></td>
              <td class="py-2 pr-3 font-bold" :class="warnaPersen(t.harian.ketaatan)">{{ persen(t.harian.ketaatan) }}</td>
              <td class="py-2 pr-3">{{ persen(t.cakupan.persen) }} <span class="text-stone-500">({{ t.cakupan.terpenuhi }}/{{ t.cakupan.wajib }})</span></td>
              <td class="py-2 pr-3 font-bold" :class="warnaPersen(t.ketaatanLab)">{{ persen(t.ketaatanLab) }}</td>
              <td class="py-2" :class="t.temuanJumlah > t.temuanDicatat ? 'font-bold text-red-700' : 'text-stone-600'">
                {{ t.temuanDicatat }}/{{ t.temuanJumlah }} dicatat
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- ═══════════ temuan pelampauan ═══════════ -->
    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Pelampauan {{ periode.nama }}</h2>
      <p class="text-[11.5px] text-stone-500">Dihitung dari data yang sudah disetujui terhadap baku mutu dan debit maksimum tiap titik. Yang belum dicatat tampil di atas.</p>
      <p v-if="!temuan.length" class="mt-3 text-[12px] text-emerald-700">Tidak ada pelampauan pada triwulan ini.</p>
      <div v-else class="mt-2 overflow-x-auto">
        <table class="w-full min-w-[980px] text-[12px]">
          <thead>
            <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
              <th class="py-2 pr-3">Tanggal</th><th class="py-2 pr-3">Titik</th><th class="py-2 pr-3">Sumber</th><th class="py-2 pr-3">Parameter</th>
              <th class="py-2 pr-3">Hasil</th><th class="py-2 pr-3">Batas</th><th class="py-2 pr-3">Hujan</th><th class="py-2 pr-3">Catatan</th><th class="py-2"></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="x in temuan" :key="`${x.penaatanId}-${x.kunci}`" class="border-t border-stone-100 align-top">
              <td class="whitespace-nowrap py-2 pr-3">{{ x.tanggalLabel }}</td>
              <td class="py-2 pr-3 font-bold text-cam-ink">{{ x.titik }}</td>
              <td class="py-2 pr-3 text-stone-600">{{ x.jenisLabel }}</td>
              <td class="py-2 pr-3">{{ x.parameter }}</td>
              <td class="py-2 pr-3 font-bold text-red-700">{{ angka(x.nilai, 3) }}<span v-if="x.satuan && x.satuan !== '-'"> {{ x.satuan }}</span></td>
              <td class="py-2 pr-3 text-stone-600">{{ x.batas }}</td>
              <td class="py-2 pr-3 text-stone-600">{{ x.curahHujan === null ? '—' : `${angka(x.curahHujan, 1)} mm` }}</td>
              <td class="py-2 pr-3">
                <span v-if="!x.catatan" class="rounded-full bg-red-50 px-2 py-0.5 text-[10.5px] font-bold text-red-700">Belum dicatat</span>
                <template v-else>
                  <span class="text-stone-600">{{ x.catatan.penyebabLabel }}</span>
                  <span class="block text-[11px]" :class="x.catatan.dilaporkan ? 'text-emerald-700' : 'text-amber-700'">
                    {{ x.catatan.dilaporkan ? `Dilaporkan ${x.catatan.dilaporkanLabel} · ${x.catatan.nomorSurat}` : 'Belum dilaporkan ke instansi' }}
                  </span>
                </template>
              </td>
              <td class="whitespace-nowrap py-2 text-right">
                <button v-if="bolehKelola" type="button" class="py-1 text-[11px] font-bold text-cam-orange-dark" @click="catat(x)">{{ x.catatan ? 'Ubah' : 'Catat' }}</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section v-if="bolehKelola && dipilih" id="form-lampau" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">{{ dipilih.catatan ? 'Ubah catatan pelampauan' : 'Catat pelampauan' }}</h2>
      <p class="text-[11.5px] text-stone-500">
        {{ dipilih.titik }} · {{ dipilih.tanggalLabel }} · {{ dipilih.jenisLabel }} {{ dipilih.parameter }}:
        <b class="text-red-700">{{ angka(dipilih.nilai, 3) }}{{ dipilih.satuan && dipilih.satuan !== '-' ? ' ' + dipilih.satuan : '' }}</b> (batas {{ dipilih.batas }})
      </p>
      <form class="mt-3 grid gap-3 sm:grid-cols-2" @submit.prevent="simpanCatat">
        <label :class="judulIsian">Penyebab
          <select v-model="lp.penyebab" :class="masukan" required>
            <option v-for="o in opsi.penyebab" :key="o.value" :value="o.value">{{ o.label }}</option>
          </select>
        </label>
        <label :class="judulIsian">Curah hujan hari itu (mm)
          <input v-model="lp.curah_hujan_mm" type="number" step="any" min="0" :class="masukan">
        </label>
        <label :class="judulIsian" class="sm:col-span-2">Kronologi dan penyebab
          <textarea v-model="lp.uraian" rows="3" minlength="10" maxlength="3000" :class="masukan" required></textarea>
        </label>
        <label :class="judulIsian" class="sm:col-span-2">Penanggulangan
          <textarea v-model="lp.tindakan" rows="3" minlength="10" maxlength="3000" :class="masukan" required></textarea>
        </label>
        <label :class="judulIsian">Tanggal dilaporkan ke instansi
          <input v-model="lp.dilaporkan_pada" type="date" :min="dipilih.tanggal" :max="opsi.kini" :class="masukan">
        </label>
        <label :class="judulIsian">Nomor surat
          <input v-model="lp.nomor_surat" type="text" maxlength="120" :class="masukan" :required="lp.dilaporkan_pada !== ''">
        </label>
        <div class="flex gap-3 sm:col-span-2">
          <button class="eq-btn-utama" :disabled="lp.processing">Simpan</button>
          <button type="button" class="eq-btn-lain" @click="batalCatat">Batal</button>
        </div>
      </form>
      <p v-for="(e, k) in lp.errors" :key="k" class="mt-1 text-[11px] text-red-600">{{ e }}</p>
    </section>

    <!-- ═══════════ laporan triwulan ═══════════ -->
    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Laporan {{ periode.nama }}</h2>
      <div v-if="laporan" class="mt-2 text-[12px] text-stone-600">
        <p>Dikirim {{ laporan.tanggal }} dengan nomor <b>{{ laporan.nomor }}</b><span v-if="laporan.penerima"> kepada {{ laporan.penerima }}</span>.</p>
        <p class="text-[11.5px] text-stone-500">
          Saat dicatat: ketaatan harian {{ persen(laporan.ketaatanHarian) }}, ketaatan uji {{ persen(laporan.ketaatanLab) }},
          {{ laporan.temuan ?? 0 }} pelampauan<span v-if="laporan.oleh"> · dicatat {{ laporan.oleh }}</span>.
        </p>
        <p v-if="laporan.catatan" class="text-[11.5px] text-stone-500">{{ laporan.catatan }}</p>
      </div>
      <p v-else-if="!periode.berakhir" class="mt-2 text-[12px] text-stone-500">Triwulan ini masih berjalan. Laporannya dicatat sesudah {{ periode.akhir }}.</p>
      <p v-else-if="belumDicatat > 0" class="mt-2 text-[12px] font-bold text-red-700">
        {{ belumDicatat }} pelampauan belum dicatat. Catat penyebab dan penanggulangannya lebih dulu supaya laporannya lengkap.
      </p>
      <form v-else-if="bolehKelola" class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="simpanLaporan">
        <label :class="judulIsian">Tanggal kirim
          <input v-model="lap.tanggal_kirim" type="date" :max="opsi.kini" :class="masukan" required>
        </label>
        <label :class="judulIsian">Nomor surat atau tanda terima
          <input v-model="lap.nomor" type="text" maxlength="120" :class="masukan" required>
        </label>
        <label :class="judulIsian" class="sm:col-span-2">Penerima
          <input v-model="lap.penerima" type="text" maxlength="300" :class="masukan" placeholder="Bupati/Wali Kota, tembusan Gubernur dan Menteri">
        </label>
        <label :class="judulIsian" class="sm:col-span-2 lg:col-span-3">Catatan
          <input v-model="lap.catatan" type="text" maxlength="2000" :class="masukan">
        </label>
        <div class="flex items-end">
          <button class="eq-btn-utama" :disabled="lap.processing">Catat laporan</button>
        </div>
      </form>
      <p v-else class="mt-2 text-[12px] text-stone-500">Laporan dicatat oleh admin, KTT, atau petugas OHSE.</p>
      <p v-for="(e, k) in lap.errors" :key="k" class="mt-1 text-[11px] text-red-600">{{ e }}</p>

      <div v-if="riwayat.length" class="mt-4 overflow-x-auto">
        <table class="w-full min-w-[720px] text-[12px]">
          <thead>
            <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
              <th class="py-2 pr-3">Triwulan</th><th class="py-2 pr-3">Dikirim</th><th class="py-2 pr-3">Nomor</th>
              <th class="py-2 pr-3">Ketaatan harian</th><th class="py-2 pr-3">Ketaatan uji</th><th class="py-2">Pelampauan</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="r in riwayat" :key="r.id" class="border-t border-stone-100">
              <td class="py-2 pr-3">{{ r.nama }}</td>
              <td class="py-2 pr-3">{{ r.tanggal }}</td>
              <td class="py-2 pr-3">{{ r.nomor }}</td>
              <td class="py-2 pr-3">{{ persen(r.ketaatanHarian) }}</td>
              <td class="py-2 pr-3">{{ persen(r.ketaatanLab) }}</td>
              <td class="py-2">{{ r.temuan ?? 0 }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
