<script setup lang="ts">
/**
 * Kartu APD pekerja (Update 81): kebutuhan menurut matriks jabatan,
 * keadaan saat dicetak, dan seluruh riwayat penyerahan dengan kolom
 * paraf penerima. Dicetak untuk arsip personalia dan pemeriksaan.
 */
import { Head } from '@inertiajs/vue3';
import BlankLayout from '../../Layouts/BlankLayout.vue';
import PrintShell from '../../Components/PrintShell.vue';
import KopCetak from '../../Components/KopCetak.vue';

defineOptions({ layout: BlankLayout });

type Baris = { jenis: string; nama: string; sifatLabel: string; keterangan: string | null; perlu: number; ada: number; sifat: string; status: string; jatuhTempo: string | null };
type Riwayat = {
  id: number; tanggal: string | null; jenisLabel: string; barang: string | null; kode: string | null; jumlah: number; ukuran: string | null;
  alasanLabel: string; jatuhTempo: string | null; statusLabel: string; kembali: string | null; kondisiLabel: string | null; nomorMutasi: string | null;
};

const props = defineProps<{
  dok?: Record<string, any> | null;
  pekerja: { nama: string; induk: string | null; jabatan: string | null; departemen: string | null; mitra: string | null };
  keadaan: Baris[];
  riwayat: Riwayat[];
  dicetak: string;
  kembali?: string;
}>();

const LABEL: Record<string, string> = { kurang: 'Kurang', tempo: 'Lewat masa pakai', segera: 'Segera diganti', lengkap: 'Lengkap', opsional: 'Bila perlu' };
</script>

<template>
  <Head :title="'Kartu APD ' + props.pekerja.nama" />
  <PrintShell :title="'Kartu APD ' + props.pekerja.nama" :kembali="props.kembali">
    <section class="lembar bg-white p-5 print:p-0 text-[11.5px]">
      <KopCetak :dok="props.dok" />

      <div class="space-y-4">
        <table class="eq-reg-tabel">
          <tbody>
            <tr><td class="w-1/3 font-bold">Nama</td><td>{{ props.pekerja.nama }}</td></tr>
            <tr><td class="font-bold">Nomor induk</td><td>{{ props.pekerja.induk || '—' }}</td></tr>
            <tr><td class="font-bold">Jabatan</td><td>{{ props.pekerja.jabatan || '—' }}</td></tr>
            <tr><td class="font-bold">Departemen</td><td>{{ props.pekerja.departemen || '—' }}</td></tr>
            <tr v-if="props.pekerja.mitra"><td class="font-bold">Perusahaan mitra</td><td>{{ props.pekerja.mitra }}</td></tr>
            <tr><td class="font-bold">Dicetak</td><td>{{ props.dicetak }}</td></tr>
          </tbody>
        </table>

        <div>
          <h2 class="font-bold text-[13px] mb-1.5">Kebutuhan dan keadaan APD</h2>
          <table class="eq-reg-tabel">
            <thead><tr><th>Jenis APD</th><th>Sifat</th><th>Perlu</th><th>Dipegang</th><th>Keadaan</th><th>Masa pakai terdekat</th></tr></thead>
            <tbody>
              <tr v-for="b in props.keadaan" :key="b.jenis">
                <td>{{ b.nama }}<span v-if="b.keterangan" class="block text-[10px]">{{ b.keterangan }}</span></td>
                <td>{{ b.sifatLabel }}</td>
                <td class="text-center">{{ b.sifat === 'wajib' ? b.perlu : '—' }}</td>
                <td class="text-center">{{ b.ada }}</td>
                <td>{{ LABEL[b.status] ?? b.status }}</td>
                <td>{{ b.jatuhTempo || '—' }}</td>
              </tr>
              <tr v-if="!props.keadaan.length"><td colspan="6">Jabatan pekerja ini belum punya matriks APD dan belum ada APD yang diserahkan.</td></tr>
            </tbody>
          </table>
        </div>

        <div>
          <h2 class="font-bold text-[13px] mb-1.5">Riwayat penyerahan</h2>
          <table class="eq-reg-tabel">
            <thead><tr><th>Tanggal</th><th>APD</th><th>Jumlah</th><th>Alasan</th><th>Masa pakai</th><th>Status</th><th>Mutasi</th><th>Paraf penerima</th></tr></thead>
            <tbody>
              <tr v-for="d in props.riwayat" :key="d.id">
                <td>{{ d.tanggal }}</td>
                <td>{{ d.jenisLabel }}<span class="block text-[10px]">{{ d.kode }} {{ d.barang }}{{ d.ukuran ? ', ' + d.ukuran : '' }}</span></td>
                <td class="text-center">{{ d.jumlah }}</td>
                <td>{{ d.alasanLabel }}</td>
                <td>{{ d.jatuhTempo || '—' }}</td>
                <td>{{ d.statusLabel }}<span v-if="d.kembali" class="block text-[10px]">{{ d.kembali }}{{ d.kondisiLabel ? ', ' + d.kondisiLabel : '' }}</span></td>
                <td class="text-[10px]">{{ d.nomorMutasi || 'Pencatatan awal' }}</td>
                <td class="w-24"></td>
              </tr>
              <tr v-if="!props.riwayat.length"><td colspan="8">Belum ada APD yang diserahkan.</td></tr>
            </tbody>
          </table>
        </div>

        <p class="text-[10.5px]">Pekerja wajib memakai APD sesuai potensi bahaya pekerjaannya dan menjaganya tetap layak pakai. APD yang rusak atau hilang segera dilaporkan untuk diganti (Permenakertrans PER.08/MEN/VII/2010 Pasal 6).</p>

        <div class="break-inside-avoid-page">
          <table class="eq-reg-tabel">
            <thead><tr><th>Pekerja</th><th>Petugas APD</th><th>Mengetahui</th></tr></thead>
            <tbody>
              <tr>
                <td class="h-20 align-bottom text-center"><div class="font-bold">{{ props.pekerja.nama }}</div></td>
                <td class="h-20 align-bottom text-center"><div class="font-bold">..........................</div></td>
                <td class="h-20 align-bottom text-center"><div class="font-bold">..........................</div></td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>
  </PrintShell>
</template>
