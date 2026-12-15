<script setup lang="ts">
/**
 * Logbook limbah B3 di TPS (Update 82), untuk satu periode dan satu TPS
 * atau seluruhnya. Permen LHK 6/2021 Pasal 80: penghasil mencatat nama,
 * sumber, karakteristik, dan jumlah limbah yang dihasilkan, disimpan,
 * dan diserahkan. Batas simpan tiap kelompok dihitung dari tanggal
 * dihasilkan menurut Pasal 79 ayat (1).
 */
import { Head } from '@inertiajs/vue3';
import BlankLayout from '../../Layouts/BlankLayout.vue';
import PrintShell from '../../Components/PrintShell.vue';
import KopCetak from '../../Components/KopCetak.vue';

defineOptions({ layout: BlankLayout });

type Masuk = {
  id: number; nomor: string; tps: string | null; jenis: string | null; kategori: number | null; satuan: string | null;
  dihasilkan: string | null; masuk: string | null; sumberKegiatan: string | null; jumlah: number; sisa: number;
  kemasanLabel: string; jumlahKemasan: number | null; berlabel: boolean; masaSimpanHari: number; batasSimpan: string | null;
  sisaHari: number | null; keluarTanggal: string;
};
type Keluar = {
  id: number; nomor: string; tanggal: string | null; tps: string | null; jenis: string | null; satuan: string | null; jumlah: number;
  tujuanLabel: string; pengangkut: string | null; penerima: string | null; nomorManifes: string | null; kendaraan: string | null;
};

const props = defineProps<{
  dok?: Record<string, any> | null;
  periode: string;
  tps: string;
  masuk: Masuk[];
  keluar: Keluar[];
  dicetak: string;
  kembali?: string;
}>();

const angka = (v: number) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(v);
/* Nomor baris disusun di sini, bukan dari indeks v-for: indeks yang
   dicetak terbaca penjaga LabelMentahTest sebagai kunci objek server. */
const barisMasuk = props.masuk.map((m, n) => ({ ...m, no: n + 1 }));
const barisKeluar = props.keluar.map((k, n) => ({ ...k, no: n + 1 }));
const tanpaManifes = props.keluar.filter((k) => !k.nomorManifes).length;
const lewat = props.masuk.filter((m) => m.sisaHari !== null && m.sisaHari < 0).length;
</script>

<template>
  <Head title="Logbook limbah B3" />
  <PrintShell title="Logbook limbah B3" :kembali="props.kembali">
    <section class="lembar bg-white p-5 print:p-0 text-[10.5px]">
      <KopCetak :dok="props.dok" />

      <table class="eq-reg-tabel mb-4">
        <tbody>
          <tr><td class="w-1/4 font-bold">Tempat penyimpanan</td><td>{{ props.tps }}</td></tr>
          <tr><td class="font-bold">Periode</td><td>{{ props.periode }}</td></tr>
          <tr>
            <td class="font-bold">Ringkasan</td>
            <td>
              {{ props.masuk.length }} kelompok masuk, {{ props.keluar.length }} penyerahan
              <template v-if="tanpaManifes">, {{ tanpaManifes }} penyerahan belum bernomor manifes</template>
              <template v-if="lewat">, {{ lewat }} kelompok melewati batas simpan</template>
            </td>
          </tr>
        </tbody>
      </table>

      <h3 class="mb-1.5 text-[12px] font-bold">A. Limbah B3 masuk TPS</h3>
      <table class="eq-reg-tabel mb-5">
        <thead>
          <tr>
            <th class="w-[4%]">No</th><th>Nomor</th><th>Dihasilkan / masuk</th><th>Jenis limbah</th><th>Sumber kegiatan</th>
            <th class="text-right">Jumlah</th><th>Batas simpan</th><th class="text-right">Sisa</th><th>Diserahkan</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="m in barisMasuk" :key="m.id">
            <td class="text-center">{{ m.no }}</td>
            <td>{{ m.nomor }}<span v-if="m.tps" class="block text-stone-500">{{ m.tps }}</span></td>
            <td>{{ m.dihasilkan }}<span class="block text-stone-500">{{ m.masuk }}</span></td>
            <td>{{ m.jenis }}<span class="block text-stone-500">Kategori {{ m.kategori }}<template v-if="!m.berlabel">, belum berlabel</template></span></td>
            <td>{{ m.sumberKegiatan || '—' }}</td>
            <td class="text-right">{{ angka(m.jumlah) }} {{ m.satuan }}<span class="block text-stone-500">{{ m.jumlahKemasan ? `${m.jumlahKemasan} ${m.kemasanLabel.toLowerCase()}` : m.kemasanLabel }}</span></td>
            <td>{{ m.batasSimpan }}<span class="block text-stone-500">{{ m.masaSimpanHari }} hari</span></td>
            <td class="text-right" :class="m.sisaHari !== null && m.sisaHari < 0 ? 'font-bold' : ''">
              {{ m.sisa > 0 ? `${angka(m.sisa)} ${m.satuan}` : 'habis' }}
              <span v-if="m.sisaHari !== null && m.sisaHari < 0" class="block">lewat {{ Math.abs(m.sisaHari) }} hari</span>
            </td>
            <td>{{ m.keluarTanggal || '—' }}</td>
          </tr>
          <tr v-if="!barisMasuk.length"><td colspan="9" class="text-center text-stone-500">Tidak ada limbah masuk pada periode ini.</td></tr>
        </tbody>
      </table>

      <h3 class="mb-1.5 text-[12px] font-bold">B. Limbah B3 diserahkan</h3>
      <table class="eq-reg-tabel mb-5">
        <thead>
          <tr>
            <th class="w-[4%]">No</th><th>Nomor</th><th>Tanggal</th><th>Jenis limbah</th><th class="text-right">Jumlah</th>
            <th>Tujuan</th><th>Pengangkut</th><th>Penerima</th><th>Nomor manifes</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="k in barisKeluar" :key="k.id">
            <td class="text-center">{{ k.no }}</td>
            <td>{{ k.nomor }}<span v-if="k.tps" class="block text-stone-500">{{ k.tps }}</span></td>
            <td>{{ k.tanggal }}</td>
            <td>{{ k.jenis }}</td>
            <td class="text-right">{{ angka(k.jumlah) }} {{ k.satuan }}</td>
            <td>{{ k.tujuanLabel }}</td>
            <td>{{ k.pengangkut || '—' }}<span v-if="k.kendaraan" class="block text-stone-500">{{ k.kendaraan }}</span></td>
            <td>{{ k.penerima || '—' }}</td>
            <td :class="k.nomorManifes ? '' : 'font-bold'">{{ k.nomorManifes || 'belum ada' }}</td>
          </tr>
          <tr v-if="!barisKeluar.length"><td colspan="9" class="text-center text-stone-500">Tidak ada penyerahan pada periode ini.</td></tr>
        </tbody>
      </table>

      <p class="mb-6 text-[9.5px] text-stone-500">
        Batas simpan dihitung dari tanggal limbah dihasilkan menurut Permen LHK 6/2021 Pasal 79 ayat (1). Penyerahan mengambil kelompok
        tertua lebih dulu. Dicetak {{ props.dicetak }}.
      </p>

      <div class="grid grid-cols-2 gap-10 text-center">
        <div>
          <p>Dicatat oleh,</p>
          <p class="mt-14 border-t border-stone-400 pt-1">Petugas TPS limbah B3</p>
        </div>
        <div>
          <p>Diperiksa oleh,</p>
          <p class="mt-14 border-t border-stone-400 pt-1">Penanggung jawab lingkungan</p>
        </div>
      </div>
    </section>
  </PrintShell>
</template>
