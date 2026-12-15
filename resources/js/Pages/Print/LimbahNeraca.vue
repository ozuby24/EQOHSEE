<script setup lang="ts">
/**
 * Neraca limbah B3 satu semester (Update 82). Permen LHK 6/2021 Pasal 80:
 * penghasil menyusun neraca limbah B3 dan menyampaikan laporan paling
 * sedikit sekali dalam enam bulan. Angka dihitung dari logbook TPS.
 */
import { Head } from '@inertiajs/vue3';
import BlankLayout from '../../Layouts/BlankLayout.vue';
import PrintShell from '../../Components/PrintShell.vue';
import KopCetak from '../../Components/KopCetak.vue';

defineOptions({ layout: BlankLayout });

type Baris = {
  jenisId: number; kode: string; nama: string; kategori: number; satuan: string; awal: number; masuk: number;
  perTujuan: Record<string, number>; keluar: number; akhir: number; lewat: number; kinerja: number | null;
};

const props = defineProps<{
  dok?: Record<string, any> | null;
  periode: { tahun: number; semester: number; nama: string; awal: string; akhir: string; sampai: string; berjalan: boolean };
  neraca: {
    baris: Baris[];
    total: { awalTon: number; masukTon: number; keluarTon: number; akhirTon: number; lewatTon: number; perTujuanTon: Record<string, number>; kinerja: number | null };
  };
  tujuan: Array<{ kunci: string; label: string }>;
  laporan: { tanggal: string | null; nomor: string | null } | null;
  dicetak: string;
  kembali?: string;
}>();

const angka = (v: number | null | undefined, d = 2) => v === null || v === undefined ? '—' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);
/* Kolom tujuan yang pada periode ini terisi saja, supaya tabel muat. */
const kolomTujuan = props.tujuan.filter((t) => Number(props.neraca.total.perTujuanTon[t.kunci] ?? 0) > 0);
const barisNeraca = props.neraca.baris.map((b, n) => ({ ...b, no: n + 1 }));
const lebarKosong = 8 + kolomTujuan.length;
</script>

<template>
  <Head :title="'Neraca limbah B3 ' + props.periode.nama" />
  <PrintShell :title="'Neraca limbah B3 ' + props.periode.nama" :kembali="props.kembali">
    <section class="lembar bg-white p-5 print:p-0 text-[10.5px]">
      <KopCetak :dok="props.dok" />

      <table class="eq-reg-tabel mb-4">
        <tbody>
          <tr><td class="w-1/4 font-bold">Periode</td><td>{{ props.periode.nama }}: {{ props.periode.awal }} sampai {{ props.periode.akhir }}</td></tr>
          <tr v-if="props.periode.berjalan"><td class="font-bold">Keadaan</td><td>Semester masih berjalan; angka dihitung sampai {{ props.periode.sampai }}.</td></tr>
          <tr>
            <td class="font-bold">Laporan</td>
            <td>
              <template v-if="props.laporan">Disampaikan {{ props.laporan.tanggal }}<template v-if="props.laporan.nomor">, tanda terima {{ props.laporan.nomor }}</template></template>
              <template v-else>Belum tercatat disampaikan</template>
            </td>
          </tr>
        </tbody>
      </table>

      <h3 class="mb-1.5 text-[12px] font-bold">A. Ringkasan (ton)</h3>
      <table class="eq-reg-tabel mb-5">
        <thead>
          <tr><th>Saldo awal</th><th>Masuk TPS</th><th>Diserahkan</th><th>Saldo akhir</th><th>Melewati batas simpan</th><th>Kinerja pengelolaan</th></tr>
        </thead>
        <tbody>
          <tr class="text-center">
            <td>{{ angka(props.neraca.total.awalTon, 3) }}</td>
            <td>{{ angka(props.neraca.total.masukTon, 3) }}</td>
            <td>{{ angka(props.neraca.total.keluarTon, 3) }}</td>
            <td>{{ angka(props.neraca.total.akhirTon, 3) }}</td>
            <td :class="props.neraca.total.lewatTon > 0 ? 'font-bold' : ''">{{ angka(props.neraca.total.lewatTon, 3) }}</td>
            <td class="font-bold">{{ props.neraca.total.kinerja === null ? '—' : angka(props.neraca.total.kinerja, 1) + '%' }}</td>
          </tr>
        </tbody>
      </table>

      <h3 class="mb-1.5 text-[12px] font-bold">B. Neraca per jenis limbah (satuan catat)</h3>
      <table class="eq-reg-tabel mb-4">
        <thead>
          <tr>
            <th class="w-[4%]">No</th><th>Kode</th><th>Nama limbah</th><th class="text-center">Kat.</th><th class="text-right">Saldo awal</th><th class="text-right">Masuk</th>
            <th v-for="t in kolomTujuan" :key="t.kunci" class="text-right">{{ t.label }}</th>
            <th class="text-right">Saldo akhir</th><th class="text-right">Lewat batas</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="b in barisNeraca" :key="b.jenisId">
            <td class="text-center">{{ b.no }}</td>
            <td>{{ b.kode }}</td>
            <td>{{ b.nama }}<span class="block text-stone-500">{{ b.satuan }}</span></td>
            <td class="text-center">{{ b.kategori }}</td>
            <td class="text-right">{{ angka(b.awal) }}</td>
            <td class="text-right">{{ angka(b.masuk) }}</td>
            <td v-for="t in kolomTujuan" :key="t.kunci" class="text-right">{{ angka(b.perTujuan[t.kunci] ?? 0) }}</td>
            <td class="text-right">{{ angka(b.akhir) }}</td>
            <td class="text-right" :class="b.lewat > 0 ? 'font-bold' : ''">{{ angka(b.lewat) }}</td>
          </tr>
          <tr v-if="!barisNeraca.length"><td :colspan="lebarKosong" class="text-center text-stone-500">Tidak ada limbah B3 tercatat sampai akhir periode ini.</td></tr>
        </tbody>
      </table>

      <p class="mb-6 text-[9.5px] text-stone-500">
        Saldo akhir = saldo awal + masuk − diserahkan. Kinerja = (saldo awal + masuk − yang melewati batas simpan) ÷ (saldo awal + masuk);
        rumus ini ketetapan aplikasi. Ton dihitung dari berat per satuan tiap jenis. Dicetak {{ props.dicetak }}.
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
