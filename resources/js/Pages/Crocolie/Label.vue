<script setup lang="ts">
/*
  Label kirim A6 dan slip packing Crocolie — dua halaman cetak:
  label untuk ditempel di paket, slip untuk dimasukkan ke dalamnya.
*/
import { Head } from '@inertiajs/vue3';
import BlankLayout from '../../Layouts/BlankLayout.vue';

defineOptions({ layout: BlankLayout });

const props = defineProps<{
  toko: string; telepon: string | null; berat: number;
  pesanan: { kode: string; pelanggan: string; alamat: string | null; kurir: string | null; layanan: string | null; resi: string | null; catatan: string | null; tanggal: string | null; status: string };
  barang: { sku: string; nama: string; grade: string | null; ukuran_label: string | null; berat_g: number | null }[];
}>();

function cetak() { window.print(); }
</script>

<template>
  <Head :title="`Label ${props.pesanan.kode}`" />
  <div class="lb-layar">
    <div class="lb-alat">
      <a href="/crocolie/antrean" class="text-[12px] font-bold hover:underline">← Antrean</a>
      <button type="button" class="lb-cetak" @click="cetak">Cetak label & slip</button>
    </div>

    <section class="lb-a6">
      <header class="lb-kepala">
        <b>{{ props.pesanan.kurir ?? 'Kurir' }}</b><span>{{ props.pesanan.layanan ?? '' }}</span>
      </header>
      <p v-if="props.pesanan.resi" class="lb-resi">{{ props.pesanan.resi }}</p>
      <div class="lb-blok">
        <p class="lb-kecil">Penerima</p>
        <p class="lb-nama">{{ props.pesanan.pelanggan }}</p>
        <p v-if="props.telepon">{{ props.telepon }}</p>
        <p class="whitespace-pre-line">{{ props.pesanan.alamat || 'Alamat belum diisi' }}</p>
      </div>
      <div class="lb-blok">
        <p class="lb-kecil">Pengirim</p>
        <p class="font-bold">{{ props.toko }}</p>
      </div>
      <footer class="lb-kaki">
        <span>{{ props.pesanan.kode }}</span><span>{{ props.barang.length }} barang · {{ (props.berat / 1000).toLocaleString('id-ID', { maximumFractionDigits: 2 }) }} kg</span>
      </footer>
    </section>

    <section class="lb-a6 lb-putus">
      <header class="lb-kepala"><b>Slip packing</b><span>{{ props.pesanan.kode }}</span></header>
      <p class="text-[11px] mt-1">Untuk {{ props.pesanan.pelanggan }} · {{ props.pesanan.tanggal }}</p>
      <table class="lb-tabel">
        <thead><tr><th>SKU</th><th>Barang</th><th>Grade</th><th>Ukuran</th></tr></thead>
        <tbody>
          <tr v-for="b in props.barang" :key="b.sku"><td>{{ b.sku }}</td><td>{{ b.nama }}</td><td>{{ b.grade ?? '—' }}</td><td>{{ b.ukuran_label ?? '—' }}</td></tr>
        </tbody>
      </table>
      <p v-if="props.pesanan.catatan" class="text-[11px] mt-2">Catatan: {{ props.pesanan.catatan }}</p>
      <p class="lb-pesan">Setiap barang hanya ada satu. Rekam video saat membuka paket — komplain dilayani 2×24 jam sejak paket diterima.</p>
    </section>
  </div>
</template>

<style scoped>
.lb-layar { min-height: 100vh; background: #F5F5F4; padding: 20px 12px 40px; display: flex; flex-direction: column; align-items: center; gap: 16px; color: #111; }
.lb-alat { width: 105mm; max-width: 100%; display: flex; align-items: center; justify-content: space-between; }
.lb-cetak { padding: 7px 14px; border-radius: 10px; background: #5E3447; color: #fff; font-size: 12px; font-weight: 800; }
.lb-a6 { width: 105mm; max-width: 100%; min-height: 148mm; background: #fff; border: 1px solid #D6D3D1; padding: 6mm; font-size: 12px; display: flex; flex-direction: column; }
.lb-kepala { display: flex; justify-content: space-between; align-items: baseline; border-bottom: 2px solid #111; padding-bottom: 3mm; font-size: 14px; }
.lb-resi { font-family: ui-monospace, monospace; font-size: 20px; font-weight: 800; letter-spacing: .08em; text-align: center; padding: 4mm 0; border-bottom: 1px dashed #999; }
.lb-blok { padding: 3mm 0; border-bottom: 1px dashed #999; line-height: 1.45; }
.lb-kecil { font-size: 10px; text-transform: uppercase; letter-spacing: .08em; color: #555; }
.lb-nama { font-size: 16px; font-weight: 900; }
.lb-kaki { margin-top: auto; display: flex; justify-content: space-between; font-size: 11px; font-weight: 700; padding-top: 3mm; }
.lb-tabel { width: 100%; margin-top: 3mm; border-collapse: collapse; font-size: 11px; }
.lb-tabel th, .lb-tabel td { border-bottom: 1px solid #ddd; padding: 1.5mm 1mm; text-align: left; vertical-align: top; }
.lb-pesan { margin-top: auto; font-size: 10.5px; color: #444; padding-top: 4mm; }
@media print {
  @page { size: A6; margin: 0; }
  .lb-layar { background: #fff; padding: 0; gap: 0; }
  .lb-alat { display: none; }
  .lb-a6 { border: 0; width: 105mm; height: 148mm; }
  .lb-putus { break-before: page; }
}
</style>
