<script setup lang="ts">
/**
 * Laporan aktivasi keadaan darurat: laporan ETHANE, jam-jam penting,
 * pengerahan, korban dengan triase dan rujukannya, log ECC lengkap,
 * serta ringkasan penutupan.
 */
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import BlankLayout from '../../Layouts/BlankLayout.vue';
import PrintShell from '../../Components/PrintShell.vue';
import KopCetak from '../../Components/KopCetak.vue';

defineOptions({ layout: BlankLayout });

const props = defineProps<{
  dok?: Record<string, any> | null;
  aktivasi: {
    nomor: string; simulasi: boolean; judul: string; labelJenis: string; labelTingkat: string; labelStatus: string;
    lokasi: string; km: number | null; zona: string | null; kejadian: string | null; bahaya: string | null; akses: string | null;
    jumlah_korban: number; kebutuhan: string | null; pelapor: string | null; labelKanal: string; komandan: string | null; waktuLapor: string;
    jam: { lapor: string; dispatch: string | null; tiba: string | null; terkendali: string | null; ditutup: string | null };
    respon: string; ringkasan: string | null; pelajaran: string | null; insiden: string | null;
  };
  log: Array<{ jam: string; jenis: string; isi: string; oleh: string | null }>;
  pengerahan: Array<{ nama: string; jenis: string; pic: string | null; dikirim: string; tiba: string | null; kembali: string | null }>;
  korban: Array<{ nama: string; perusahaan: string | null; triase: string; labelKesadaran: string | null; labelKondisi: string[]; labelStatus: string; faskes: string | null; ditangani: string | null; tangani: string; tindakan: string | null }>;
  kembali?: string;
}>();

const daftarLog = computed(() => props.log);
const daftarKerah = computed(() => props.pengerahan);
const daftarKorban = computed(() => props.korban);
const a = computed(() => props.aktivasi);
</script>

<template>
  <Head :title="'Laporan ' + a.nomor" />
  <PrintShell :title="'Laporan Aktivasi ' + a.nomor" :kembali="props.kembali">
    <section class="lembar bg-white p-5 print:p-0 text-[11.5px]">
      <KopCetak :dok="props.dok" />

      <table class="eq-reg-tabel mb-4">
        <tbody>
          <tr><td class="w-40 font-bold">Nomor</td><td>{{ a.nomor }}<template v-if="a.simulasi"> (simulasi)</template></td></tr>
          <tr><td class="font-bold">Judul</td><td>{{ a.judul }}</td></tr>
          <tr><td class="font-bold">Jenis dan tingkat</td><td>{{ a.labelJenis }} · {{ a.labelTingkat }}</td></tr>
          <tr><td class="font-bold">Dilaporkan</td><td>{{ a.waktuLapor }} oleh {{ a.pelapor || '—' }} lewat {{ a.labelKanal }}</td></tr>
          <tr><td class="font-bold">Komandan lapangan</td><td>{{ a.komandan || '—' }}</td></tr>
          <tr><td class="font-bold">Status</td><td>{{ a.labelStatus }}<template v-if="a.insiden"> · diteruskan ke Investigasi {{ a.insiden }}</template></td></tr>
        </tbody>
      </table>

      <h2 class="font-bold text-[13px] mb-2">A. Laporan ETHANE</h2>
      <table class="eq-reg-tabel mb-4">
        <tbody>
          <tr><td class="w-40 font-bold">E · Lokasi</td><td>{{ a.lokasi }}<template v-if="a.km !== null"> · KM {{ a.km }}</template><template v-if="a.zona"> · {{ a.zona }}</template></td></tr>
          <tr><td class="font-bold">T · Kejadian</td><td>{{ a.kejadian || a.labelJenis }}</td></tr>
          <tr><td class="font-bold">H · Bahaya</td><td class="whitespace-pre-line">{{ a.bahaya || '—' }}</td></tr>
          <tr><td class="font-bold">A · Akses</td><td>{{ a.akses || '—' }}</td></tr>
          <tr><td class="font-bold">N · Korban</td><td>{{ a.jumlah_korban }} orang</td></tr>
          <tr><td class="font-bold">E · Kebutuhan</td><td>{{ a.kebutuhan || '—' }}</td></tr>
        </tbody>
      </table>

      <h2 class="font-bold text-[13px] mb-2">B. Waktu Respon</h2>
      <table class="eq-reg-tabel mb-4">
        <thead><tr><th>Lapor</th><th>Dispatch</th><th>Tiba</th><th>Terkendali</th><th>Ditutup</th><th>Waktu respon</th></tr></thead>
        <tbody>
          <tr>
            <td>{{ a.jam.lapor }}</td><td>{{ a.jam.dispatch ?? '—' }}</td><td>{{ a.jam.tiba ?? '—' }}</td>
            <td>{{ a.jam.terkendali ?? '—' }}</td><td>{{ a.jam.ditutup ?? '—' }}</td><td>{{ a.respon }}</td>
          </tr>
        </tbody>
      </table>

      <h2 class="font-bold text-[13px] mb-2">C. Pengerahan</h2>
      <table v-if="daftarKerah.length" class="eq-reg-tabel mb-4">
        <thead><tr><th class="w-8">No</th><th>Unit</th><th>Jenis</th><th>PIC</th><th>Berangkat</th><th>Tiba</th><th>Kembali</th></tr></thead>
        <tbody>
          <tr v-for="(p, i) in daftarKerah" :key="i">
            <td>{{ i + 1 }}</td><td>{{ p.nama }}</td><td>{{ p.jenis }}</td><td>{{ p.pic || '—' }}</td>
            <td>{{ p.dikirim }}</td><td>{{ p.tiba ?? '—' }}</td><td>{{ p.kembali ?? '—' }}</td>
          </tr>
        </tbody>
      </table>
      <p v-else class="text-stone-500 mb-4">Tidak ada pengerahan tercatat.</p>

      <h2 class="font-bold text-[13px] mb-2">D. Korban</h2>
      <table v-if="daftarKorban.length" class="eq-reg-tabel mb-4">
        <thead><tr><th class="w-8">No</th><th>Nama</th><th>Triase</th><th>Kondisi</th><th>Tindakan</th><th>Ditangani</th><th>Status dan rujukan</th></tr></thead>
        <tbody>
          <tr v-for="(k, i) in daftarKorban" :key="i" class="break-inside-avoid">
            <td>{{ i + 1 }}</td>
            <td>{{ k.nama }}<template v-if="k.perusahaan"> · {{ k.perusahaan }}</template></td>
            <td>{{ k.triase }}<template v-if="k.labelKesadaran"> · {{ k.labelKesadaran }}</template></td>
            <td>{{ k.labelKondisi.join(', ') || '—' }}</td>
            <td>{{ k.tindakan || '—' }}</td>
            <td>{{ k.ditangani ?? '—' }} ({{ k.tangani }})</td>
            <td>{{ k.labelStatus }}<template v-if="k.faskes"> · {{ k.faskes }}</template></td>
          </tr>
        </tbody>
      </table>
      <p v-else class="text-stone-500 mb-4">Tidak ada korban tercatat.</p>

      <h2 class="font-bold text-[13px] mb-2">E. Log ECC</h2>
      <table class="eq-reg-tabel mb-4">
        <thead><tr><th class="w-24">Jam</th><th class="w-24">Jenis</th><th>Isi</th><th class="w-32">Oleh</th></tr></thead>
        <tbody>
          <tr v-for="(l, i) in daftarLog" :key="i"><td>{{ l.jam }}</td><td>{{ l.jenis }}</td><td>{{ l.isi }}</td><td>{{ l.oleh || '—' }}</td></tr>
        </tbody>
      </table>

      <h2 class="font-bold text-[13px] mb-2">F. Penutupan</h2>
      <p class="whitespace-pre-line mb-2">{{ a.ringkasan || 'Aktivasi belum ditutup.' }}</p>
      <p v-if="a.pelajaran" class="whitespace-pre-line"><b>Pelajaran:</b> {{ a.pelajaran }}</p>
    </section>
  </PrintShell>
</template>
