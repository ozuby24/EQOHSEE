<script setup lang="ts">
/**
 * Berita acara pemusnahan APD (Update 81), Permenakertrans
 * PER.08/MEN/VII/2010 Pasal 8 ayat (3): pemusnahan APD yang mengandung
 * bahan berbahaya dilengkapi berita acara. Nomornya BA-APD/tahun/bulan/urut.
 */
import { Head } from '@inertiajs/vue3';
import BlankLayout from '../../Layouts/BlankLayout.vue';
import PrintShell from '../../Components/PrintShell.vue';
import KopCetak from '../../Components/KopCetak.vue';

defineOptions({ layout: BlankLayout });

const props = defineProps<{
  dok?: Record<string, any> | null;
  ba: {
    nomor: string; tanggal: string | null; lokasi: string | null; metodeLabel: string; b3: boolean; penerima: string | null;
    manifes: string | null; pelaksana: string; saksi: string[]; jumlah: number; catatan: string | null;
  };
  kembalian: Array<{
    pekerja: string | null; induk: string | null; jenisLabel: string; barang: string | null; kode: string | null; satuan: string | null;
    jumlah: number; serah: string | null; kembali: string | null; kondisiLabel: string | null;
  }>;
  stok: Array<{ kode: string | null; nama: string | null; satuan: string | null; jumlah: number; nomorMutasi: string | null }>;
  dicetak: string;
  kembali?: string;
}>();

const angka = (v: number) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(v);
/* Nomor baris disusun di sini, bukan dari indeks v-for: indeks yang
   dicetak terbaca penjaga LabelMentahTest sebagai kunci objek server. */
const barisKembalian = props.kembalian.map((k, n) => ({ ...k, no: n + 1 }));
const barisStok = props.stok.map((s, n) => ({ ...s, no: n + 1 }));
const penandatangan = [
  { peran: 'Pelaksana', nama: props.ba.pelaksana },
  ...props.ba.saksi.map((s, i) => ({ peran: `Saksi ${i + 1}`, nama: s })),
  ...(props.ba.penerima ? [{ peran: 'Penerima limbah', nama: props.ba.penerima }] : []),
];
</script>

<template>
  <Head :title="'Berita acara ' + props.ba.nomor" />
  <PrintShell :title="'Berita acara ' + props.ba.nomor" :kembali="props.kembali">
    <section class="lembar bg-white p-5 print:p-0 text-[11.5px]">
      <KopCetak :dok="props.dok" />

      <div class="space-y-4">
        <p>
          Pada tanggal {{ props.ba.tanggal }} di {{ props.ba.lokasi || '..........' }} telah dilaksanakan pemusnahan alat pelindung diri
          sebanyak {{ props.ba.jumlah }} satuan dengan rincian di bawah ini, dengan cara: {{ props.ba.metodeLabel.toLowerCase() }}.
        </p>

        <table class="eq-reg-tabel">
          <tbody>
            <tr><td class="w-1/3 font-bold">Nomor berita acara</td><td>{{ props.ba.nomor }}</td></tr>
            <tr><td class="font-bold">Mengandung bahan berbahaya (B3)</td><td>{{ props.ba.b3 ? 'Ya' : 'Tidak' }}</td></tr>
            <tr v-if="props.ba.penerima"><td class="font-bold">Penerima limbah</td><td>{{ props.ba.penerima }}</td></tr>
            <tr v-if="props.ba.b3 || props.ba.manifes"><td class="font-bold">Nomor manifes</td><td>{{ props.ba.manifes || 'Belum ada' }}</td></tr>
          </tbody>
        </table>

        <div v-if="props.kembalian.length">
          <h2 class="font-bold text-[13px] mb-1.5">APD kembalian pekerja</h2>
          <table class="eq-reg-tabel">
            <thead><tr><th>No</th><th>Jenis APD</th><th>Barang</th><th>Jumlah</th><th>Pekerja</th><th>Diserahkan</th><th>Dikembalikan</th><th>Kondisi</th></tr></thead>
            <tbody>
              <tr v-for="k in barisKembalian" :key="k.no">
                <td class="text-center">{{ k.no }}</td><td>{{ k.jenisLabel }}</td><td>{{ k.kode }} {{ k.barang }}</td>
                <td class="text-center">{{ k.jumlah }} {{ k.satuan }}</td><td>{{ k.pekerja }}<span v-if="k.induk" class="block text-[10px]">{{ k.induk }}</span></td>
                <td>{{ k.serah || '—' }}</td><td>{{ k.kembali || '—' }}</td><td>{{ k.kondisiLabel || '—' }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <div v-if="props.stok.length">
          <h2 class="font-bold text-[13px] mb-1.5">Barang APD dari stok gudang</h2>
          <table class="eq-reg-tabel">
            <thead><tr><th>No</th><th>Barang</th><th>Jumlah</th><th>Mutasi gudang</th></tr></thead>
            <tbody>
              <tr v-for="s in barisStok" :key="s.no">
                <td class="text-center">{{ s.no }}</td><td>{{ s.kode }} {{ s.nama }}</td><td class="text-center">{{ angka(s.jumlah) }} {{ s.satuan }}</td><td>{{ s.nomorMutasi || '—' }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <p v-if="props.ba.catatan" class="whitespace-pre-line"><span class="font-bold">Catatan:</span> {{ props.ba.catatan }}</p>
        <p class="text-[10.5px]">Dasar: Permenakertrans PER.08/MEN/VII/2010 Pasal 8. Dicetak {{ props.dicetak }}.</p>

        <div class="break-inside-avoid-page">
          <table class="eq-reg-tabel">
            <thead><tr><th v-for="t in penandatangan" :key="t.peran">{{ t.peran }}</th></tr></thead>
            <tbody>
              <tr>
                <td v-for="t in penandatangan" :key="t.peran" class="h-20 align-bottom text-center"><div class="font-bold">{{ t.nama }}</div></td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>
  </PrintShell>
</template>
