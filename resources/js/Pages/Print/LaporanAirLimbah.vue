<script setup lang="ts">
/**
 * Laporan triwulan penaatan air limbah penambangan (Update 84).
 * Kepmen LH 113/2003 Pasal 10 ayat (2): pH diperiksa dan debit dicatat
 * harian (huruf a), seluruh parameter diuji bulanan di laboratorium
 * terakreditasi (huruf b), dan hasilnya dilaporkan paling sedikit tiga
 * bulan sekali (huruf c). Isinya dihitung server dari catatan harian
 * kolam dan hasil uji yang sudah disetujui.
 */
import { Head } from '@inertiajs/vue3';
import BlankLayout from '../../Layouts/BlankLayout.vue';
import PrintShell from '../../Components/PrintShell.vue';
import KopCetak from '../../Components/KopCetak.vue';

defineOptions({ layout: BlankLayout });

type Izin = { kode: string; label: string; boleh: boolean; ket: string; sisa: number | null; sejak: string | null };
type Slot = { awal: string; akhir: string; label: string; pendek: string; status: string; uji: number };
type Cakupan = { jumlah: number; wajib: number; terpenuhi: number; menunggu: number; terlewat: number; berjalan: number; belum: number; persen: number | null; lengkap: boolean; slot?: Slot[] };
type Harian = {
  hari: number; tercatat: number; menunggu: number; kosong: number | null; membuang: number; tanpaPh: number; phLampau: number;
  phMin: number | null; phMaks: number | null; debitLampau: number; volume: number; debitMaks: number | null; debitRata: number | null;
  hariTaat: number; ketaatan: number | null;
};
type BebanBulan = { bulan: Array<{ label: string; kadar: number | null; volume: number; beban: number | null }>; total: number; lengkap: boolean };
type Lab = {
  parameterId: number; kode: string | null; nama: string | null; satuan: string | null; batas: string; bebanMaks: number | null; acuan: string | null;
  cakupan: Cakupan; uji: number; menunggu: number; min: number | null; maks: number | null; rata: number | null; lampau: number;
  bermassa: boolean; bebanTertinggi: number | null; bebanLampau: number; bebanBulan: BebanBulan | null;
};
type Catatan = {
  id: number; penyebabLabel: string; curahHujan: number | null; uraian: string; tindakan: string;
  dilaporkanLabel: string | null; nomorSurat: string | null;
};
type Temuan = {
  kunci: string; titik: string; jenisLabel: string; tanggal: string; tanggalLabel: string; parameter: string;
  nilai: number; satuan: string | null; batas: string; curahHujan: number | null; catatan: Catatan | null;
};
type Data = {
  id: number; izin: Izin; harian: Harian; lab: Lab[]; cakupan: Cakupan; ketaatanLab: number | null; ujiSah: number; ujiLampau: number;
  temuan: Temuan[]; temuanJumlah: number; temuanDicatat: number; temuanDilapor: number;
};
type Titik = {
  id: number; kode: string; nama: string | null; lokasi: string | null; koordinat: string | null; kolam: string | null;
  kegiatanLabel: string; badanAir: string | null; jenisIzin: string; jenisIzinLabel: string; izinNomor: string | null;
  izinTanggalLabel: string | null; izinPenerbit: string | null; izinBerlakuLabel: string | null; ujiCobaLabel: string | null;
  sloNomor: string | null; sloTanggalLabel: string | null; debitMaks: number | null; debitMaksLdet: number | null;
  penaatan: Data | null;
};
type Ringkas = {
  titik: number; izinBermasalah: number; membuang: number; tanpaPh: number; volume: number; ketaatanHarian: number | null;
  ujiSah: number; ujiLampau: number; ketaatanLab: number | null; cakupan: Cakupan; temuan: number; dicatat: number; dilaporkan: number;
};

const props = defineProps<{
  dok?: Record<string, any> | null;
  periode: { tahun: number; triwulan: number; nama: string; awal: string; akhir: string; berakhir: boolean };
  titik: Titik[];
  ringkas: Ringkas;
  laporan: { tanggal: string | null; nomor: string | null; penerima: string | null } | null;
  penerima: string | null;
  dicetak: string;
  kembali?: string;
}>();

const angka = (v: number | null | undefined, d = 3) => v === null || v === undefined ? '—' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);
const persen = (v: number | null | undefined) => v === null || v === undefined ? '—' : `${angka(v, 1)}%`;
const satuan = (s: string | null | undefined) => s && s !== '-' ? ` ${s}` : '';
const judulCetak = `Laporan penaatan air limbah ${props.periode.nama}`;

/* Nomor baris disusun di sini, bukan dari indeks v-for. */
const barisTitik = props.titik.map((t, n) => ({ ...t, no: n + 1 }));
const barisLab = props.titik.flatMap((t) => (t.penaatan?.lab ?? []).map((l) => ({ ...l, titik: t.kode })))
  .map((l, n) => ({ ...l, no: n + 1 }));
const barisBeban = barisLab.filter((l) => l.bebanBulan !== null).map((l, n) => ({ ...l, nomor: n + 1 }));
const barisTemuan = props.titik.flatMap((t) => t.penaatan?.temuan ?? [])
  .sort((a, b) => (a.tanggal === b.tanggal ? a.kunci.localeCompare(b.kunci) : a.tanggal.localeCompare(b.tanggal)))
  .map((x, n) => ({ ...x, no: n + 1 }));

/* Tanda slot untuk cetakan hitam putih. */
const TANDA: Record<string, string> = { terpenuhi: '✓', menunggu: '…', terlewat: '✗', berjalan: '○', belum: '·', luar: '–' };
const tanda = (s: string) => TANDA[s] ?? s;
const penerimaLaporan = props.laporan?.penerima || props.penerima;
</script>

<template>
  <Head :title="judulCetak" />
  <PrintShell :title="judulCetak" :kembali="props.kembali">
    <section class="lembar bg-white p-5 print:p-0 text-[10.5px]">
      <KopCetak :dok="props.dok" />

      <table class="eq-reg-tabel mb-4">
        <tbody>
          <tr><td class="w-1/4 font-bold">Periode</td><td>{{ props.periode.nama }}: {{ props.periode.awal }} sampai {{ props.periode.akhir }}</td></tr>
          <tr v-if="!props.periode.berakhir"><td class="font-bold">Keadaan</td><td>Triwulan masih berjalan; isi laporan ini belum final.</td></tr>
          <tr><td class="font-bold">Titik penaatan</td><td>{{ props.ringkas.titik }} titik aktif<template v-if="props.ringkas.izinBermasalah">, {{ props.ringkas.izinBermasalah }} tanpa persetujuan yang berlaku pada tanggal cetak</template></td></tr>
          <tr v-if="penerimaLaporan"><td class="font-bold">Disampaikan kepada</td><td>{{ penerimaLaporan }}</td></tr>
          <tr>
            <td class="font-bold">Laporan</td>
            <td>
              <template v-if="props.laporan">Disampaikan {{ props.laporan.tanggal }}<template v-if="props.laporan.nomor">, nomor {{ props.laporan.nomor }}</template></template>
              <template v-else>Belum tercatat disampaikan</template>
            </td>
          </tr>
        </tbody>
      </table>

      <h3 class="mb-1.5 text-[12px] font-bold">A. Ringkasan penaatan</h3>
      <table class="eq-reg-tabel mb-5">
        <thead>
          <tr>
            <th>Hari membuang</th><th class="text-right">Volume dibuang</th><th class="text-center">Tanpa pH</th><th class="text-center">Ketaatan harian</th>
            <th class="text-center">Uji disetujui</th><th class="text-center">Melampaui</th><th class="text-center">Ketaatan uji</th>
            <th class="text-center">Cakupan uji bulanan</th><th class="text-center">Pelampauan dicatat</th><th class="text-center">Dilaporkan</th>
          </tr>
        </thead>
        <tbody>
          <tr class="text-center">
            <td class="text-left">{{ props.ringkas.membuang }} hari-titik</td>
            <td class="text-right">{{ angka(props.ringkas.volume, 0) }} m³</td>
            <td :class="props.ringkas.tanpaPh ? 'font-bold' : ''">{{ props.ringkas.tanpaPh }}</td>
            <td class="font-bold">{{ persen(props.ringkas.ketaatanHarian) }}</td>
            <td>{{ props.ringkas.ujiSah }}</td>
            <td :class="props.ringkas.ujiLampau ? 'font-bold' : ''">{{ props.ringkas.ujiLampau }}</td>
            <td class="font-bold">{{ persen(props.ringkas.ketaatanLab) }}</td>
            <td>{{ props.ringkas.cakupan.terpenuhi }} dari {{ props.ringkas.cakupan.wajib }} ({{ persen(props.ringkas.cakupan.persen) }})</td>
            <td :class="props.ringkas.dicatat < props.ringkas.temuan ? 'font-bold' : ''">{{ props.ringkas.dicatat }} dari {{ props.ringkas.temuan }}</td>
            <td>{{ props.ringkas.dilaporkan }}</td>
          </tr>
        </tbody>
      </table>

      <h3 class="mb-1.5 text-[12px] font-bold">B. Titik penaatan dan persetujuannya</h3>
      <table class="eq-reg-tabel mb-5">
        <thead>
          <tr>
            <th class="w-[4%]">No</th><th class="w-[18%]">Titik penaatan</th><th class="w-[16%]">Kegiatan dan badan air penerima</th>
            <th>Persetujuan pembuangan</th><th class="w-[16%]">Status pada tanggal cetak</th><th class="w-[13%]">Debit maksimum</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="t in barisTitik" :key="t.id" class="align-top">
            <td class="text-center">{{ t.no }}</td>
            <td>
              <b>{{ t.kode }}</b> {{ t.nama }}
              <span v-if="t.lokasi" class="block text-stone-500">{{ t.lokasi }}</span>
              <span v-if="t.koordinat" class="block text-stone-500">{{ t.koordinat }}</span>
              <span v-if="t.kolam" class="block">Kolam: {{ t.kolam }}</span>
            </td>
            <td>{{ t.kegiatanLabel }}<span class="block">{{ t.badanAir || 'Badan air belum dicatat' }}</span></td>
            <td>
              {{ t.jenisIzinLabel }}: {{ t.izinNomor || 'nomor belum dicatat' }}<template v-if="t.izinTanggalLabel">, tanggal {{ t.izinTanggalLabel }}</template>
              <span v-if="t.izinPenerbit" class="block text-stone-500">Diterbitkan {{ t.izinPenerbit }}</span>
              <span v-if="t.izinBerlakuLabel" class="block">Berlaku sampai {{ t.izinBerlakuLabel }}</span>
              <span v-if="t.ujiCobaLabel" class="block">Uji coba sampai {{ t.ujiCobaLabel }}</span>
              <span v-if="t.sloNomor" class="block">SLO {{ t.sloNomor }}<template v-if="t.sloTanggalLabel">, {{ t.sloTanggalLabel }}</template></span>
            </td>
            <td><b>{{ t.penaatan?.izin.label ?? '—' }}</b><span v-if="t.penaatan" class="block text-stone-500">{{ t.penaatan.izin.ket }}</span></td>
            <td>
              <template v-if="t.debitMaks !== null">{{ angka(t.debitMaks, 2) }} m³/hari<span v-if="t.debitMaksLdet !== null" class="block text-stone-500">{{ angka(t.debitMaksLdet, 2) }} L/detik</span></template>
              <template v-else>Belum ditetapkan</template>
            </td>
          </tr>
          <tr v-if="!barisTitik.length"><td colspan="6" class="text-center text-stone-500">Belum ada titik penaatan aktif.</td></tr>
        </tbody>
      </table>

      <h3 class="mb-1.5 text-[12px] font-bold">C. Pemantauan harian pH dan debit</h3>
      <table class="eq-reg-tabel mb-5">
        <thead>
          <tr>
            <th class="w-[4%]">No</th><th>Titik</th><th class="text-center">Hari tercatat</th><th class="text-center">Hari membuang</th><th class="text-center">Tanpa pH</th>
            <th class="text-center">pH terendah sampai tertinggi</th><th class="text-center">pH di luar baku</th><th class="text-right">Volume dibuang</th>
            <th class="text-right">Debit tertinggi</th><th class="text-center">Melampaui debit</th><th class="text-center">Ketaatan</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="t in barisTitik" :key="t.id" class="align-top">
            <td class="text-center">{{ t.no }}</td>
            <td>{{ t.kode }}</td>
            <template v-if="t.penaatan">
              <td class="text-center">
                {{ t.penaatan.harian.tercatat }} dari {{ t.penaatan.harian.hari }}
                <span v-if="t.penaatan.harian.menunggu" class="block text-stone-500">{{ t.penaatan.harian.menunggu }} menunggu tinjauan</span>
                <span v-if="t.penaatan.harian.kosong === null" class="block text-stone-500">tanpa kolam terhubung</span>
              </td>
              <td class="text-center">{{ t.penaatan.harian.membuang }}</td>
              <td class="text-center" :class="t.penaatan.harian.tanpaPh ? 'font-bold' : ''">{{ t.penaatan.harian.tanpaPh }}</td>
              <td class="text-center">{{ t.penaatan.harian.phMin === null ? '—' : `${angka(t.penaatan.harian.phMin, 2)} sampai ${angka(t.penaatan.harian.phMaks, 2)}` }}</td>
              <td class="text-center" :class="t.penaatan.harian.phLampau ? 'font-bold' : ''">{{ t.penaatan.harian.phLampau }}</td>
              <td class="text-right">{{ angka(t.penaatan.harian.volume, 0) }} m³</td>
              <td class="text-right">{{ t.penaatan.harian.debitMaks === null ? '—' : `${angka(t.penaatan.harian.debitMaks, 0)} m³/hari` }}</td>
              <td class="text-center" :class="t.penaatan.harian.debitLampau ? 'font-bold' : ''">{{ t.penaatan.harian.debitLampau }}</td>
              <td class="text-center font-bold">{{ persen(t.penaatan.harian.ketaatan) }}</td>
            </template>
            <td v-else colspan="9" class="text-center text-stone-500">Tidak ada data.</td>
          </tr>
          <tr v-if="!barisTitik.length"><td colspan="11" class="text-center text-stone-500">Tidak ada data.</td></tr>
        </tbody>
      </table>

      <h3 class="mb-1.5 text-[12px] font-bold">D. Uji laboratorium bulanan</h3>
      <table class="eq-reg-tabel mb-1">
        <thead>
          <tr>
            <th class="w-[4%]">No</th><th>Titik</th><th>Parameter</th><th>Baku mutu</th><th>Slot bulanan</th><th class="text-center">Uji</th>
            <th class="text-right">Minimum</th><th class="text-right">Maksimum</th><th class="text-right">Rata-rata</th><th class="text-center">Melampaui</th>
            <th class="text-right">Beban tertinggi</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="l in barisLab" :key="`${l.titik}-${l.parameterId}`" class="align-top">
            <td class="text-center">{{ l.no }}</td>
            <td>{{ l.titik }}</td>
            <td>{{ l.kode }}<span v-if="l.satuan && l.satuan !== '-'" class="text-stone-500"> ({{ l.satuan }})</span></td>
            <td>{{ l.batas }}<span v-if="l.bebanMaks !== null" class="block">beban maks {{ angka(l.bebanMaks) }} kg/hari</span><span v-if="l.acuan" class="block text-stone-500">{{ l.acuan }}</span></td>
            <td><span v-for="s in l.cakupan.slot ?? []" :key="s.awal" class="mr-2 inline-block whitespace-nowrap">{{ s.pendek }} {{ tanda(s.status) }}</span></td>
            <td class="text-center">{{ l.uji }}<span v-if="l.menunggu" class="block text-stone-500">+{{ l.menunggu }} menunggu</span></td>
            <td class="text-right">{{ angka(l.min) }}</td>
            <td class="text-right">{{ angka(l.maks) }}</td>
            <td class="text-right">{{ angka(l.rata) }}</td>
            <td class="text-center" :class="l.lampau ? 'font-bold' : ''">{{ l.lampau }}</td>
            <td class="text-right">
              <template v-if="l.bermassa">{{ l.bebanTertinggi === null ? '—' : `${angka(l.bebanTertinggi)} kg/hari` }}<span v-if="l.bebanLampau" class="block font-bold">{{ l.bebanLampau }} kali melampaui</span></template>
              <template v-else>—</template>
            </td>
          </tr>
          <tr v-if="!barisLab.length"><td colspan="11" class="text-center text-stone-500">Belum ada baku mutu yang ditetapkan untuk titik penaatan.</td></tr>
        </tbody>
      </table>
      <p class="mb-5 text-[9.5px] text-stone-500">
        ✓ hasil uji disetujui, … hasil uji menunggu tinjauan, ✗ terlewat tanpa hasil uji, ○ bulan berjalan, · belum dimulai, – jatuh tempo sesudah triwulan ini. Bulan sebelum persetujuan terbit tidak dihitung.
        Beban harian = kadar uji × debit keluar pada tanggal pengambilan contoh ÷ 1.000 (kg/hari).
      </p>

      <template v-if="barisBeban.length">
        <h3 class="mb-1.5 text-[12px] font-bold">E. Beban pencemaran bulanan</h3>
        <table class="eq-reg-tabel mb-1">
          <thead>
            <tr><th class="w-[4%]">No</th><th>Titik</th><th>Parameter</th><th>Per bulan (kadar rata-rata × volume dibuang)</th><th class="text-right">Jumlah triwulan</th></tr>
          </thead>
          <tbody>
            <tr v-for="l in barisBeban" :key="`b-${l.titik}-${l.parameterId}`" class="align-top">
              <td class="text-center">{{ l.nomor }}</td>
              <td>{{ l.titik }}</td>
              <td>{{ l.kode }}</td>
              <td>
                <span v-for="b in l.bebanBulan?.bulan ?? []" :key="b.label" class="block">
                  {{ b.label }}: <template v-if="b.beban !== null">{{ angka(b.kadar) }}{{ satuan(l.satuan) }} × {{ angka(b.volume, 0) }} m³ = <b>{{ angka(b.beban, 2) }} kg</b></template>
                  <template v-else-if="b.volume > 0">{{ angka(b.volume, 0) }} m³ dibuang tanpa hasil uji</template>
                  <template v-else>tidak membuang</template>
                </span>
              </td>
              <td class="text-right font-bold">{{ angka(l.bebanBulan?.total ?? null, 2) }} kg<span v-if="l.bebanBulan && !l.bebanBulan.lengkap" class="block font-normal text-stone-500">belum lengkap</span></td>
            </tr>
          </tbody>
        </table>
        <p class="mb-5 text-[9.5px] text-stone-500">Beban bulanan = rata-rata kadar uji yang disetujui pada bulan itu × volume air yang dibuang pada bulan itu ÷ 1.000 (kg). Rumus ini ketetapan aplikasi.</p>
      </template>

      <h3 class="mb-1.5 text-[12px] font-bold">{{ barisBeban.length ? 'F' : 'E' }}. Pelampauan dan penanggulangannya</h3>
      <table class="eq-reg-tabel mb-4">
        <thead>
          <tr>
            <th class="w-[4%]">No</th><th class="w-[8%]">Tanggal</th><th class="w-[7%]">Titik</th><th class="w-[12%]">Sumber dan parameter</th>
            <th class="w-[10%]">Hasil dan batas</th><th class="w-[6%]">Hujan</th><th>Penyebab dan penanggulangan</th><th class="w-[14%]">Dilaporkan</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="x in barisTemuan" :key="`${x.titik}-${x.kunci}`" class="align-top">
            <td class="text-center">{{ x.no }}</td>
            <td>{{ x.tanggalLabel }}</td>
            <td>{{ x.titik }}</td>
            <td>{{ x.jenisLabel }}<span class="block">{{ x.parameter }}</span></td>
            <td><b>{{ angka(x.nilai) }}{{ satuan(x.satuan) }}</b><span class="block text-stone-500">{{ x.batas }}</span></td>
            <td>{{ x.curahHujan === null ? '—' : `${angka(x.curahHujan, 1)} mm` }}</td>
            <td>
              <template v-if="x.catatan">
                <b>{{ x.catatan.penyebabLabel }}.</b> {{ x.catatan.uraian }}
                <span class="block">Penanggulangan: {{ x.catatan.tindakan }}</span>
              </template>
              <b v-else>Belum dicatat.</b>
            </td>
            <td>
              <template v-if="x.catatan?.dilaporkanLabel">{{ x.catatan.dilaporkanLabel }}<span v-if="x.catatan.nomorSurat" class="block">{{ x.catatan.nomorSurat }}</span></template>
              <template v-else>Belum</template>
            </td>
          </tr>
          <tr v-if="!barisTemuan.length"><td colspan="8" class="text-center text-stone-500">Tidak ada pelampauan baku mutu atau debit pada triwulan ini.</td></tr>
        </tbody>
      </table>

      <p class="mb-6 text-[9.5px] text-stone-500">
        Baku mutu air limbah kegiatan pertambangan batu bara menurut Kepmen LH 113/2003 tidak boleh dilampaui (Pasal 3 ayat (1)); pelampauan karena
        keadaan atau kondisi cuaca tertentu wajib dilaporkan beserta penanggulangannya (Pasal 3 ayat (2)). Titik penaatan berada di saluran keluar kolam
        pengendapan sebelum dibuang ke air permukaan (Pasal 8). pH diperiksa dan debit dicatat harian, seluruh parameter diuji bulanan di laboratorium
        terakreditasi, dan hasilnya dilaporkan paling sedikit tiga bulan sekali (Pasal 10 ayat (2)). Sesudah masa uji coba berakhir, pembuangan dihentikan
        sampai Surat Kelayakan Operasional terbit (Permen LHK 5/2021 Pasal 18 ayat (2)). Ketaatan harian = hari membuang dengan pH dalam baku mutu dan debit
        tidak melampaui batas ÷ hari membuang; ketaatan uji = hasil uji dalam baku mutu ÷ hasil uji disetujui. Kedua rumus ini ketetapan aplikasi. Dicetak {{ props.dicetak }}.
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
