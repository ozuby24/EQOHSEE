<script setup lang="ts">
/**
 * Lembar satu izin kerja (Update 69): yang ditempel di lokasi kerja.
 *
 * QR di pojok membuka halaman cek publik. Kertas tidak bisa berubah
 * ketika izinnya dihentikan, diperpanjang, atau ditutup; QR-nya bisa.
 * Siapa pun yang lewat, pengawas, inspektur tambang, atau pekerja shift
 * berikutnya, memindai dan langsung tahu apakah izin itu masih berlaku
 * saat ini, tanpa masuk ke aplikasi.
 */
import { ref, onMounted } from 'vue';
import { Head } from '@inertiajs/vue3';
import QRCode from 'qrcode';
import BlankLayout from '../../Layouts/BlankLayout.vue';
import PrintShell from '../../Components/PrintShell.vue';
import KopCetak from '../../Components/KopCetak.vue';

defineOptions({ layout: BlankLayout });

const props = defineProps<{
  dok: any;
  izin: Record<string, any>;
  isolasi: Array<Record<string, any>>;
  pekerja: Array<Record<string, any>>;
  serahTerima: Array<Record<string, any>>;
  cek: string;
  kembali: string;
}>();

const qr = ref('');
onMounted(async () => { qr.value = await QRCode.toDataURL(props.cek, { margin: 1, width: 240 }); });

const label = (v: string) => String(v || '').replaceAll('-', ' ').replaceAll('_', ' ').replace(/\b\w/g, (c) => c.toUpperCase());
const sel = 'border border-stone-300 p-1.5';
</script>

<template>
  <Head :title="`Lembar izin ${izin.nomor}`" />

  <PrintShell :title="`Lembar izin ${izin.nomor}`" :kembali="kembali">
    <div class="lembar bg-white rounded-2xl border border-stone-100 p-6 print:border-0 print:rounded-none print:p-0 text-[10.5px]">
      <KopCetak :dok="dok" />

      <header class="flex items-start justify-between gap-4 border-b border-stone-200 pb-3 mb-4">
        <div>
          <h1 class="font-bold text-[16px] uppercase">Izin Kerja Aman · {{ label(izin.jenis) }}</h1>
          <p class="text-[13px] font-bold mt-1">{{ izin.nomor }}</p>
          <p class="text-stone-500 mt-0.5">Status: {{ izin.ditutup ? 'Ditutup' : izin.statusLabel }}<template v-if="izin.ditangguhkan"> · DIHENTIKAN SEMENTARA</template></p>
        </div>
        <div class="text-center shrink-0">
          <img v-if="qr" :src="qr" alt="QR cek izin" class="h-28 w-28">
          <p class="text-[8.5px] text-stone-500 max-w-[7.5rem] mt-0.5">Pindai untuk cek apakah izin ini masih berlaku saat ini</p>
        </div>
      </header>

      <h3 class="font-bold text-[12px] mb-1.5">A. Pekerjaan</h3>
      <table class="w-full border-collapse mb-4"><tbody>
        <tr><td :class="sel" class="w-[24%] bg-stone-50">Lokasi</td><td :class="sel">{{ izin.lokasi }}</td></tr>
        <tr><td :class="sel" class="bg-stone-50">Uraian pekerjaan</td><td :class="sel">{{ izin.uraian }}</td></tr>
        <tr><td :class="sel" class="bg-stone-50">Pelaksana</td><td :class="sel">{{ izin.pelaksana || '—' }} · {{ izin.pekerja ?? '—' }} orang diizinkan</td></tr>
        <tr><td :class="sel" class="bg-stone-50">Pengawas lapangan</td><td :class="sel">{{ izin.pengawas || '—' }}</td></tr>
        <tr><td :class="sel" class="bg-stone-50">Masa berlaku</td><td :class="sel">
          {{ izin.mulai }} sampai <b>{{ izin.selesai }}</b>
          <template v-if="izin.jumlahPerpanjangan"> (diperpanjang {{ izin.jumlahPerpanjangan }}×, semula {{ izin.selesaiSemula }})</template>
        </td></tr>
        <tr v-if="izin.perluPenjaga"><td :class="sel" class="bg-stone-50">Penjaga siaga</td><td :class="sel">{{ izin.penjagaSiaga || '—' }}</td></tr>
        <tr v-if="izin.perluPenjaga"><td :class="sel" class="bg-stone-50">Rencana penyelamatan</td><td :class="sel">{{ izin.rencanaPenyelamatan || '—' }}</td></tr>
      </tbody></table>

      <h3 class="font-bold text-[12px] mb-1.5">B. Daftar periksa sebelum mulai</h3>
      <table class="w-full border-collapse mb-4">
        <tbody>
          <tr v-for="(p, n) in (izin.periksa as any[])" :key="p.id">
            <td :class="sel" class="w-6 text-center">{{ n + 1 }}</td>
            <td :class="sel">{{ p.teks }}<b v-if="p.wajib" class="text-red-700"> *</b><span v-if="p.keterangan" class="text-stone-500"> — {{ p.keterangan }}</span></td>
            <td :class="sel" class="w-14 text-center font-bold">{{ p.terpenuhi ? 'Ya' : 'Belum' }}</td>
          </tr>
          <tr v-if="!izin.periksa?.length"><td :class="sel" colspan="3" class="text-stone-400">Tidak ada butir periksa.</td></tr>
        </tbody>
      </table>

      <template v-if="izin.perluUjiGas">
        <h3 class="font-bold text-[12px] mb-1.5">C. Uji gas (batas umur {{ izin.batasUji }} menit)</h3>
        <table class="w-full border-collapse mb-4">
          <thead class="bg-stone-100"><tr>
            <th :class="sel" class="text-left">Waktu</th><th :class="sel">O₂ %</th><th :class="sel">LEL %</th><th :class="sel">CO ppm</th><th :class="sel">H₂S ppm</th><th :class="sel" class="text-left">Petugas</th><th :class="sel">Hasil</th>
          </tr></thead>
          <tbody>
            <tr v-for="g in izin.gas" :key="g.id">
              <td :class="sel">{{ g.waktu }}</td><td :class="sel" class="text-center">{{ g.o2 ?? '—' }}</td><td :class="sel" class="text-center">{{ g.lel ?? '—' }}</td>
              <td :class="sel" class="text-center">{{ g.co ?? '—' }}</td><td :class="sel" class="text-center">{{ g.h2s ?? '—' }}</td><td :class="sel">{{ g.petugas || '—' }}</td>
              <td :class="sel" class="text-center font-bold">{{ g.lulus ? 'Lulus' : 'Gagal' }}</td>
            </tr>
            <tr v-if="!izin.gas?.length"><td :class="sel" colspan="7" class="text-stone-400">Belum ada uji gas.</td></tr>
          </tbody>
        </table>
      </template>

      <template v-if="izin.perluIsolasi || isolasi.length">
        <h3 class="font-bold text-[12px] mb-1.5">{{ izin.perluUjiGas ? 'D' : 'C' }}. Isolasi energi (LOTO)</h3>
        <table class="w-full border-collapse mb-4">
          <thead class="bg-stone-100"><tr>
            <th :class="sel">#</th><th :class="sel" class="text-left">Peralatan · titik</th><th :class="sel" class="text-left">Energi · metode</th><th :class="sel">Gembok / tag</th><th :class="sel" class="text-left">Dipasang</th><th :class="sel" class="text-left">Diverifikasi</th><th :class="sel" class="text-left">Dilepas</th>
          </tr></thead>
          <tbody>
            <tr v-for="i in isolasi" :key="i.id">
              <td :class="sel" class="text-center">{{ i.urutan }}</td>
              <td :class="sel">{{ i.peralatan }} · {{ i.titik }}</td>
              <td :class="sel">{{ i.labelEnergi }} · {{ i.labelMetode }}</td>
              <td :class="sel" class="text-center">{{ i.gembok || '—' }} / {{ i.tag || '—' }}</td>
              <td :class="sel">{{ i.dipasangOleh || '' }} {{ i.dipasangPada || '' }}</td>
              <td :class="sel">{{ i.diverifikasiOleh || '' }} {{ i.diverifikasiPada || '' }}</td>
              <td :class="sel">{{ i.dilepasOleh || '' }} {{ i.dilepasPada || '' }}</td>
            </tr>
            <tr v-if="!isolasi.length"><td :class="sel" colspan="7" class="text-stone-400">Belum ada titik isolasi.</td></tr>
          </tbody>
        </table>
      </template>

      <h3 class="font-bold text-[12px] mb-1.5">Daftar hadir pekerja (sign on / sign off)</h3>
      <table class="w-full border-collapse mb-4">
        <thead class="bg-stone-100"><tr>
          <th :class="sel">#</th><th :class="sel" class="text-left">Nama</th><th :class="sel" class="text-left">Perusahaan</th><th :class="sel" class="text-left">Peran</th><th :class="sel">Gembok</th><th :class="sel">Masuk</th><th :class="sel">Keluar</th><th :class="sel" class="w-24">Paraf</th>
        </tr></thead>
        <tbody>
          <tr v-for="(p, n) in pekerja" :key="p.id">
            <td :class="sel" class="text-center">{{ n + 1 }}</td><td :class="sel">{{ p.nama }}</td><td :class="sel">{{ p.perusahaan || '—' }}</td>
            <td :class="sel">{{ p.labelPeran }}</td><td :class="sel" class="text-center">{{ p.gembok || '—' }}</td>
            <td :class="sel" class="text-center">{{ p.masuk }}</td><td :class="sel" class="text-center">{{ p.keluar || '' }}</td><td :class="sel"></td>
          </tr>
          <tr v-for="n in Math.max(0, 6 - pekerja.length)" :key="`k${n}`" class="h-6">
            <td v-for="c in 8" :key="c" :class="sel"></td>
          </tr>
        </tbody>
      </table>

      <template v-if="serahTerima.length">
        <h3 class="font-bold text-[12px] mb-1.5">Serah terima shift</h3>
        <table class="w-full border-collapse mb-4"><tbody>
          <tr v-for="s in serahTerima" :key="s.id">
            <td :class="sel" class="w-24">{{ s.waktu }}</td>
            <td :class="sel">{{ s.dari }} → {{ s.ke }}<span class="text-stone-500"> · {{ s.keadaan }}</span><template v-if="s.bahaya"> · Bahaya tersisa: {{ s.bahaya }}</template></td>
          </tr>
        </tbody></table>
      </template>

      <section class="grid grid-cols-3 gap-3 mt-6 break-inside-avoid">
        <div v-for="t in ['Pemohon / pelaksana', 'Penerbit izin', 'Pengawas lapangan']" :key="t" class="border border-stone-300 p-2 h-24 flex flex-col justify-between">
          <b>{{ t }}</b>
          <span class="text-stone-400">Nama, tanda tangan, tanggal</span>
        </div>
      </section>
      <section class="mt-3 border border-stone-300 p-2 break-inside-avoid">
        <b>Penutupan izin</b> · Pekerjaan selesai, semua orang keluar, isolasi dilepas, area dirapikan dan aman.
        <div class="mt-6 grid grid-cols-2 gap-3 text-stone-400"><span>Pengawas: ...............................</span><span>Penerbit: ...............................</span></div>
      </section>
    </div>
  </PrintShell>
</template>
