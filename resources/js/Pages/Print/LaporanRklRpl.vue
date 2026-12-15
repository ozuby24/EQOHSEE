<script setup lang="ts">
/**
 * Laporan pelaksanaan RKL-RPL (atau UKL-UPL) satu semester (Update 83).
 * Keputusan kelayakan dan PKPLH mewajibkan laporan pelaksanaan
 * persyaratan dan kewajiban lingkungan setiap enam bulan (PP 22/2021
 * Pasal 49 dan Pasal 63). Isinya dihitung server dari matriks,
 * realisasi, jadwal pemantauan, dan hasil uji yang sudah disetujui.
 */
import { Head } from '@inertiajs/vue3';
import BlankLayout from '../../Layouts/BlankLayout.vue';
import PrintShell from '../../Components/PrintShell.vue';
import KopCetak from '../../Components/KopCetak.vue';

defineOptions({ layout: BlankLayout });

type Realisasi = { status: string; statusLabel: string; uraian: string; bukti: string | null; kendala: string | null; oleh: string | null; diperbarui: string | null };
type Cakupan = { jadwal?: number; jumlah: number; wajib: number; terpenuhi: number; menunggu: number; terlewat: number; berjalan: number; belum: number; persen: number | null; lengkap: boolean };
type Komitmen = {
  id: number; jenis: 'rkl' | 'rpl'; kode: string; dampak: string; sumberDampak: string | null; tolokUkur: string | null; uraian: string;
  lokasi: string | null; periode: string | null; pelaksana: string | null; pengawas: string | null; aktif: boolean;
  realisasi: Realisasi | null; jadwal: number; cakupan: Cakupan | null;
};
type Slot = { awal: string; akhir: string; label: string; pendek: string; status: string; uji: number };
type Jadwal = {
  id: number; titik: string | null; titikKode: string | null; parameter: string | null; parameterKode: string | null; satuan: string | null;
  rentang: string | null; komitmen: string | null; frekuensiLabel: string; cakupan: Cakupan & { slot: Slot[] };
};
type Hasil = {
  titik: string; titikKode: string | null; parameter: string | null; kode: string | null; satuan: string | null; rentang: string | null;
  acuan: string | null; jumlah: number; min: number; maks: number; rata: number; melampaui: number; tanggalMelampaui: string[];
};
type Hitung = { jumlah: number; terlaksana: number; sebagian: number; tidak: number; tidak_berlaku: number; kosong: number; persen: number | null };

const props = defineProps<{
  dok?: Record<string, any> | null;
  dokumen: {
    label: string; judul: string; jenisLabel: string; nomorPersetujuan: string; tanggalLabel: string | null;
    penerbit: string | null; penerimaLaporan: string | null;
  } | null;
  periode: { tahun: number; semester: number; nama: string; awal: string; akhir: string; berakhir: boolean };
  komitmen: Komitmen[];
  jadwal: Jadwal[];
  hasil: Hasil[];
  ringkas: { semua: Hitung; rkl: Hitung; rpl: Hitung; pemantauan: Cakupan; uji: number; melampaui: number; rplTanpaJadwal: string[] } | null;
  laporan: { tanggal: string | null; nomor: string | null } | null;
  dicetak: string;
  kembali?: string;
}>();

const angka = (v: number | null | undefined, d = 3) => v === null || v === undefined ? '—' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);
const persen = (v: number | null | undefined) => v === null || v === undefined ? '—' : `${angka(v, 1)}%`;
const judulCetak = `Laporan pelaksanaan RKL-RPL ${props.periode.nama}`;

/* Hanya baris aktif yang dilaporkan; nomor baris disusun di sini, bukan dari indeks v-for. */
const aktif = props.komitmen.filter((k) => k.aktif);
const barisRkl = aktif.filter((k) => k.jenis === 'rkl').map((k, n) => ({ ...k, no: n + 1 }));
const barisRpl = aktif.filter((k) => k.jenis === 'rpl').map((k, n) => ({ ...k, no: n + 1 }));
const barisJadwal = props.jadwal.map((j, n) => ({ ...j, no: n + 1 }));
const barisHasil = props.hasil.map((h, n) => ({ ...h, no: n + 1 }));

const ringkasan = props.ringkas
  ? [
      { kunci: 'rkl', nama: 'Pengelolaan (RKL atau UKL)', h: props.ringkas.rkl },
      { kunci: 'rpl', nama: 'Pemantauan (RPL atau UPL)', h: props.ringkas.rpl },
      { kunci: 'semua', nama: 'Seluruh komitmen', h: props.ringkas.semua },
    ]
  : [];

/* Tanda slot untuk cetakan hitam putih. */
const TANDA: Record<string, string> = { terpenuhi: '✓', menunggu: '…', terlewat: '✗', berjalan: '○', belum: '·', luar: '–' };
const tanda = (s: string) => TANDA[s] ?? s;
const cakupanTeks = (c: Cakupan | null) => c ? `${c.terpenuhi} dari ${c.wajib} slot jatuh tempo (${persen(c.persen)})` : '';
</script>

<template>
  <Head :title="judulCetak" />
  <PrintShell :title="judulCetak" :kembali="props.kembali">
    <section class="lembar bg-white p-5 print:p-0 text-[10.5px]">
      <KopCetak :dok="props.dok" />

      <table class="eq-reg-tabel mb-4">
        <tbody>
          <tr>
            <td class="w-1/4 font-bold">Dokumen lingkungan</td>
            <td>
              <template v-if="props.dokumen">{{ props.dokumen.jenisLabel }}: {{ props.dokumen.judul }}</template>
              <template v-else>Belum ada dokumen persetujuan lingkungan yang terdaftar.</template>
            </td>
          </tr>
          <tr v-if="props.dokumen">
            <td class="font-bold">Keputusan persetujuan</td>
            <td>
              {{ props.dokumen.nomorPersetujuan }}<template v-if="props.dokumen.tanggalLabel">, tanggal {{ props.dokumen.tanggalLabel }}</template>
              <template v-if="props.dokumen.penerbit">, diterbitkan {{ props.dokumen.penerbit }}</template>
            </td>
          </tr>
          <tr v-if="props.dokumen?.penerimaLaporan"><td class="font-bold">Disampaikan kepada</td><td>{{ props.dokumen.penerimaLaporan }}</td></tr>
          <tr><td class="font-bold">Periode</td><td>{{ props.periode.nama }}: {{ props.periode.awal }} sampai {{ props.periode.akhir }}</td></tr>
          <tr v-if="!props.periode.berakhir"><td class="font-bold">Keadaan</td><td>Semester masih berjalan; isi laporan ini belum final.</td></tr>
          <tr>
            <td class="font-bold">Laporan</td>
            <td>
              <template v-if="props.laporan">Disampaikan {{ props.laporan.tanggal }}<template v-if="props.laporan.nomor">, tanda terima {{ props.laporan.nomor }}</template></template>
              <template v-else>Belum tercatat disampaikan</template>
            </td>
          </tr>
        </tbody>
      </table>

      <h3 class="mb-1.5 text-[12px] font-bold">A. Ringkasan pelaksanaan</h3>
      <table class="eq-reg-tabel mb-2">
        <thead>
          <tr>
            <th>Kelompok</th><th class="text-center">Baris aktif</th><th class="text-center">Terlaksana</th><th class="text-center">Sebagian</th>
            <th class="text-center">Tidak terlaksana</th><th class="text-center">Tidak berlaku</th><th class="text-center">Belum diisi</th><th class="text-center">Ketaatan</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="r in ringkasan" :key="r.kunci" :class="r.kunci === 'semua' ? 'font-bold' : ''">
            <td>{{ r.nama }}</td>
            <td class="text-center">{{ r.h.jumlah }}</td>
            <td class="text-center">{{ r.h.terlaksana }}</td>
            <td class="text-center">{{ r.h.sebagian }}</td>
            <td class="text-center">{{ r.h.tidak }}</td>
            <td class="text-center">{{ r.h.tidak_berlaku }}</td>
            <td class="text-center">{{ r.h.kosong }}</td>
            <td class="text-center">{{ persen(r.h.persen) }}</td>
          </tr>
          <tr v-if="!ringkasan.length"><td colspan="8" class="text-center text-stone-500">Tidak ada data.</td></tr>
        </tbody>
      </table>
      <table v-if="props.ringkas" class="eq-reg-tabel mb-5">
        <thead>
          <tr>
            <th>Jadwal pemantauan</th><th class="text-center">Slot jatuh tempo</th><th class="text-center">Terpenuhi</th><th class="text-center">Menunggu tinjauan</th>
            <th class="text-center">Terlewat</th><th class="text-center">Cakupan</th><th class="text-center">Hasil uji disetujui</th><th class="text-center">Melampaui baku mutu</th>
          </tr>
        </thead>
        <tbody>
          <tr class="text-center">
            <td class="text-left">{{ props.ringkas.pemantauan.jadwal ?? 0 }} jadwal</td>
            <td>{{ props.ringkas.pemantauan.wajib }}</td>
            <td>{{ props.ringkas.pemantauan.terpenuhi }}</td>
            <td>{{ props.ringkas.pemantauan.menunggu }}</td>
            <td :class="props.ringkas.pemantauan.terlewat > 0 ? 'font-bold' : ''">{{ props.ringkas.pemantauan.terlewat }}</td>
            <td class="font-bold">{{ persen(props.ringkas.pemantauan.persen) }}</td>
            <td>{{ props.ringkas.uji }}</td>
            <td :class="props.ringkas.melampaui > 0 ? 'font-bold' : ''">{{ props.ringkas.melampaui }}</td>
          </tr>
        </tbody>
      </table>

      <h3 class="mb-1.5 text-[12px] font-bold">B. Pengelolaan lingkungan (RKL atau UKL)</h3>
      <table class="eq-reg-tabel mb-5">
        <thead>
          <tr>
            <th class="w-[4%]">No</th><th class="w-[7%]">Kode</th><th class="w-[18%]">Dampak dan sumbernya</th><th class="w-[24%]">Bentuk pengelolaan dan tolok ukur</th>
            <th class="w-[13%]">Lokasi, periode, pelaksana</th><th class="w-[10%]">Status</th><th>Realisasi</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="k in barisRkl" :key="k.id" class="align-top">
            <td class="text-center">{{ k.no }}</td>
            <td>{{ k.kode }}</td>
            <td>{{ k.dampak }}<span v-if="k.sumberDampak" class="block text-stone-500">Sumber: {{ k.sumberDampak }}</span></td>
            <td>{{ k.uraian }}<span v-if="k.tolokUkur" class="block text-stone-500">Tolok ukur: {{ k.tolokUkur }}</span></td>
            <td>
              <span v-if="k.lokasi" class="block">{{ k.lokasi }}</span>
              <span v-if="k.periode" class="block">{{ k.periode }}</span>
              <span v-if="k.pelaksana" class="block text-stone-500">Pelaksana: {{ k.pelaksana }}</span>
            </td>
            <td class="font-bold">{{ k.realisasi?.statusLabel ?? 'Belum diisi' }}</td>
            <td>
              <template v-if="k.realisasi">
                {{ k.realisasi.uraian }}
                <span v-if="k.realisasi.bukti" class="block text-stone-500">Bukti: {{ k.realisasi.bukti }}</span>
                <span v-if="k.realisasi.kendala" class="block">Kendala dan tindak lanjut: {{ k.realisasi.kendala }}</span>
              </template>
            </td>
          </tr>
          <tr v-if="!barisRkl.length"><td colspan="7" class="text-center text-stone-500">Tidak ada baris pengelolaan aktif.</td></tr>
        </tbody>
      </table>

      <h3 class="mb-1.5 text-[12px] font-bold">C. Pemantauan lingkungan (RPL atau UPL)</h3>
      <table class="eq-reg-tabel mb-5">
        <thead>
          <tr>
            <th class="w-[4%]">No</th><th class="w-[7%]">Kode</th><th class="w-[18%]">Dampak yang dipantau</th><th class="w-[24%]">Bentuk pemantauan dan tolok ukur</th>
            <th class="w-[13%]">Lokasi, periode, pelaksana</th><th class="w-[10%]">Status</th><th>Realisasi dan cakupan jadwal</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="k in barisRpl" :key="k.id" class="align-top">
            <td class="text-center">{{ k.no }}</td>
            <td>{{ k.kode }}</td>
            <td>{{ k.dampak }}<span v-if="k.sumberDampak" class="block text-stone-500">Sumber: {{ k.sumberDampak }}</span></td>
            <td>{{ k.uraian }}<span v-if="k.tolokUkur" class="block text-stone-500">Tolok ukur: {{ k.tolokUkur }}</span></td>
            <td>
              <span v-if="k.lokasi" class="block">{{ k.lokasi }}</span>
              <span v-if="k.periode" class="block">{{ k.periode }}</span>
              <span v-if="k.pelaksana" class="block text-stone-500">Pelaksana: {{ k.pelaksana }}</span>
            </td>
            <td class="font-bold">{{ k.realisasi?.statusLabel ?? 'Belum diisi' }}</td>
            <td>
              <span v-if="k.cakupan" class="block font-bold">Jadwal: {{ cakupanTeks(k.cakupan) }}</span>
              <span v-else class="block text-stone-500">Tanpa jadwal pemantauan di aplikasi.</span>
              <template v-if="k.realisasi">
                {{ k.realisasi.uraian }}
                <span v-if="k.realisasi.bukti" class="block text-stone-500">Bukti: {{ k.realisasi.bukti }}</span>
                <span v-if="k.realisasi.kendala" class="block">Kendala dan tindak lanjut: {{ k.realisasi.kendala }}</span>
              </template>
            </td>
          </tr>
          <tr v-if="!barisRpl.length"><td colspan="7" class="text-center text-stone-500">Tidak ada baris pemantauan aktif.</td></tr>
        </tbody>
      </table>

      <h3 class="mb-1.5 text-[12px] font-bold">D. Jadwal pemantauan dan cakupannya</h3>
      <table class="eq-reg-tabel mb-1">
        <thead>
          <tr>
            <th class="w-[4%]">No</th><th>Titik</th><th>Parameter</th><th>Frekuensi</th><th>Baris RPL</th><th>Slot pada semester ini</th><th class="text-center">Cakupan</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="j in barisJadwal" :key="j.id" class="align-top">
            <td class="text-center">{{ j.no }}</td>
            <td>{{ j.titik }}</td>
            <td>{{ j.parameter }}<span v-if="j.satuan" class="text-stone-500"> ({{ j.satuan }})</span></td>
            <td>{{ j.frekuensiLabel }}</td>
            <td>{{ j.komitmen ?? '—' }}</td>
            <td>
              <span v-for="s in j.cakupan.slot" :key="s.awal" class="mr-2 inline-block whitespace-nowrap">{{ s.pendek }} {{ tanda(s.status) }}</span>
            </td>
            <td class="text-center">{{ persen(j.cakupan.persen) }}</td>
          </tr>
          <tr v-if="!barisJadwal.length"><td colspan="7" class="text-center text-stone-500">Belum ada jadwal pemantauan untuk dokumen ini.</td></tr>
        </tbody>
      </table>
      <p class="mb-5 text-[9.5px] text-stone-500">
        ✓ hasil uji disetujui, … hasil uji menunggu tinjauan, ✗ terlewat tanpa hasil uji, ○ sedang berjalan, · belum dimulai, – jatuh tempo sesudah semester ini.
      </p>

      <h3 class="mb-1.5 text-[12px] font-bold">E. Hasil pemantauan yang sudah disetujui</h3>
      <table class="eq-reg-tabel mb-4">
        <thead>
          <tr>
            <th class="w-[4%]">No</th><th>Titik</th><th>Parameter</th><th>Baku mutu</th><th class="text-center">Contoh</th>
            <th class="text-right">Minimum</th><th class="text-right">Maksimum</th><th class="text-right">Rata-rata</th><th>Melampaui baku mutu</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="h in barisHasil" :key="h.no" class="align-top">
            <td class="text-center">{{ h.no }}</td>
            <td>{{ h.titik }}</td>
            <td>{{ h.parameter }}<span v-if="h.satuan" class="text-stone-500"> ({{ h.satuan }})</span></td>
            <td>{{ h.rentang ?? '—' }}<span v-if="h.acuan" class="block text-stone-500">{{ h.acuan }}</span></td>
            <td class="text-center">{{ h.jumlah }}</td>
            <td class="text-right">{{ angka(h.min) }}</td>
            <td class="text-right">{{ angka(h.maks) }}</td>
            <td class="text-right">{{ angka(h.rata) }}</td>
            <td :class="h.melampaui > 0 ? 'font-bold' : ''">
              <template v-if="h.melampaui > 0">{{ h.melampaui }} kali: {{ h.tanggalMelampaui.join(', ') }}</template>
              <template v-else>Tidak ada</template>
            </td>
          </tr>
          <tr v-if="!barisHasil.length"><td colspan="9" class="text-center text-stone-500">Belum ada hasil uji yang disetujui pada semester ini.</td></tr>
        </tbody>
      </table>

      <p class="mb-6 text-[9.5px] text-stone-500">
        Ketaatan = baris terlaksana ÷ baris aktif yang berlaku pada semester ini; terlaksana sebagian dan yang belum diisi dihitung belum taat.
        Cakupan = slot berisi hasil uji yang disetujui ÷ slot yang jatuh tempo. Kedua rumus ini ketetapan aplikasi. Laporan pelaksanaan disampaikan
        setiap enam bulan sesuai keputusan kelayakan lingkungan hidup atau PKPLH (PP 22/2021 Pasal 49 dan Pasal 63). Dicetak {{ props.dicetak }}.
      </p>

      <div class="grid grid-cols-2 gap-10 text-center">
        <div>
          <p>Disusun oleh,</p>
          <p class="mt-14 border-t border-stone-400 pt-1">Petugas lingkungan</p>
        </div>
        <div>
          <p>Disetujui oleh,</p>
          <p class="mt-14 border-t border-stone-400 pt-1">Kepala Teknik Tambang</p>
        </div>
      </div>
    </section>
  </PrintShell>
</template>
