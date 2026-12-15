<script setup lang="ts">
/**
 * Neraca dan laporan semester limbah B3 (Update 82), Permen LHK 6/2021
 * Pasal 80: neraca per jenis dari logbook TPS, dan catatan laporan yang
 * sudah disampaikan lewat pelaporan elektronik beserta salinan neracanya.
 */
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import LimbahNav from '../../Components/LimbahNav.vue';

type Baris = {
  jenisId: number; kode: string; nama: string; kategori: number; satuan: string;
  awal: number; masuk: number; perTujuan: Record<string, number>; keluar: number; akhir: number; lewat: number; kinerja: number | null;
  awalKg: number; masukKg: number; keluarKg: number; akhirKg: number; lewatKg: number;
};

const props = defineProps<{
  periode: { tahun: number; semester: number; nama: string; awal: string; akhir: string; sampai: string; berjalan: boolean };
  neraca: {
    baris: Baris[];
    total: { awalTon: number; masukTon: number; keluarTon: number; akhirTon: number; lewatTon: number; perTujuanTon: Record<string, number>; kinerja: number | null };
  };
  laporan: { tanggal: string | null; tanggalIsi: string | null; nomor: string | null; catatan: string | null } | null;
  riwayatLaporan: Array<{ id: number; nama: string; tahun: number; semester: number; tanggal: string | null; nomor: string | null; masukTon: number | null; keluarTon: number | null; kinerja: number | null }>;
  pilihan: Array<{ tahun: number; semester: number; label: string }>;
  tujuan: Array<{ kunci: string; label: string }>;
  opsi: { hari: string };
  bolehKelola: boolean;
  tautan: Record<string, string>;
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const angka = (v: number | null | undefined, d = 2) => v === null || v === undefined ? '—' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);
const warnaKinerja = (k: number | null) => k === null ? 'text-stone-400' : k >= 100 ? 'text-emerald-700' : k >= 90 ? 'text-amber-700' : 'text-red-700';

const pilih = ref(`${props.periode.tahun}-${props.periode.semester}`);
function ganti() {
  const [tahun, semester] = pilih.value.split('-');
  router.get(props.tautan.neraca, { tahun, semester }, { preserveScroll: true });
}

const form = useForm({
  tahun: props.periode.tahun,
  semester: props.periode.semester,
  tanggal_lapor: props.laporan?.tanggalIsi ?? props.opsi.hari,
  nomor_tanda_terima: props.laporan?.nomor ?? '',
  catatan: props.laporan?.catatan ?? '',
});
function simpan() {
  form.post(props.tautan.simpanLaporan, { preserveScroll: true });
}
const adaIsi = computed(() => props.neraca.baris.length > 0);
</script>

<template>
  <Head title="Neraca & Laporan Limbah B3" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <LimbahNav :tautan="tautan" aktif="neraca" />

    <section :class="kartu">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <label class="text-[11px] font-bold text-stone-600">Periode
          <select v-model="pilih" :class="masukan" @change="ganti">
            <option v-for="p in pilihan" :key="`${p.tahun}-${p.semester}`" :value="`${p.tahun}-${p.semester}`">{{ p.label }}</option>
          </select>
        </label>
        <a :href="tautan.cetak" target="_blank" class="rounded-lg border border-stone-200 px-4 py-2 text-[12px] font-bold text-stone-600">Cetak neraca</a>
      </div>
      <p class="mt-2 text-[11.5px] text-stone-500">
        {{ periode.awal }} sampai {{ periode.akhir }}<template v-if="periode.berjalan">, semester berjalan: angka sampai {{ periode.sampai }}</template>.
        Saldo dan penyerahan dari logbook TPS; ton dihitung dari berat per satuan tiap jenis.
      </p>
    </section>

    <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Saldo awal</p>
        <p class="mt-1 text-[22px] font-extrabold text-cam-ink">{{ angka(neraca.total.awalTon, 3) }} t</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Masuk TPS</p>
        <p class="mt-1 text-[22px] font-extrabold text-cam-ink">{{ angka(neraca.total.masukTon, 3) }} t</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Diserahkan</p>
        <p class="mt-1 text-[22px] font-extrabold text-cam-ink">{{ angka(neraca.total.keluarTon, 3) }} t</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Saldo akhir</p>
        <p class="mt-1 text-[22px] font-extrabold text-cam-ink">{{ angka(neraca.total.akhirTon, 3) }} t</p>
        <p class="text-[11px]" :class="neraca.total.lewatTon > 0 ? 'font-bold text-red-700' : 'text-stone-500'">{{ angka(neraca.total.lewatTon, 3) }} t lewat batas simpan</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Kinerja pengelolaan</p>
        <p class="mt-1 text-[22px] font-extrabold" :class="warnaKinerja(neraca.total.kinerja)">{{ neraca.total.kinerja === null ? '—' : angka(neraca.total.kinerja, 1) + '%' }}</p>
        <p class="text-[11px] text-stone-500">limbah yang tidak lewat batas simpan</p>
      </div>
    </section>

    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Neraca per jenis limbah</h2>
      <p class="text-[11.5px] text-stone-500">Dalam satuan catat tiap jenis. Saldo akhir = saldo awal + masuk − diserahkan.</p>
      <p v-if="!adaIsi" class="mt-2 text-[12px] text-stone-400">Tidak ada limbah tercatat pada periode ini.</p>
      <div v-else class="mt-3 overflow-x-auto">
        <table class="w-full min-w-[980px] text-[12px]">
          <thead>
            <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
              <th class="py-2 pr-3">Kode</th><th class="py-2 pr-3">Jenis</th><th class="py-2 pr-3 text-center">Kat.</th>
              <th class="py-2 pr-3 text-right">Saldo awal</th><th class="py-2 pr-3 text-right">Masuk</th>
              <th v-for="t in tujuan" :key="t.kunci" class="py-2 pr-3 text-right">{{ t.label }}</th>
              <th class="py-2 pr-3 text-right">Saldo akhir</th><th class="py-2 pr-3 text-right">Lewat batas</th><th class="py-2 text-right">Kinerja</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="b in neraca.baris" :key="b.jenisId" class="border-t border-stone-100">
              <td class="py-2 pr-3 font-bold text-cam-ink">{{ b.kode }}</td>
              <td class="py-2 pr-3">{{ b.nama }}<span class="block text-[10.5px] text-stone-500">{{ b.satuan }}</span></td>
              <td class="py-2 pr-3 text-center">{{ b.kategori }}</td>
              <td class="py-2 pr-3 text-right">{{ angka(b.awal) }}</td>
              <td class="py-2 pr-3 text-right">{{ angka(b.masuk) }}</td>
              <td v-for="t in tujuan" :key="t.kunci" class="py-2 pr-3 text-right">{{ b.perTujuan[t.kunci] ? angka(b.perTujuan[t.kunci]) : '—' }}</td>
              <td class="py-2 pr-3 text-right font-bold">{{ angka(b.akhir) }}</td>
              <td class="py-2 pr-3 text-right" :class="b.lewat > 0 ? 'font-bold text-red-700' : 'text-stone-400'">{{ b.lewat > 0 ? angka(b.lewat) : '—' }}</td>
              <td class="py-2 text-right font-bold" :class="warnaKinerja(b.kinerja)">{{ b.kinerja === null ? '—' : angka(b.kinerja, 1) + '%' }}</td>
            </tr>
            <tr class="border-t-2 border-stone-200 font-bold">
              <td class="py-2 pr-3" colspan="3">Jumlah (ton)</td>
              <td class="py-2 pr-3 text-right">{{ angka(neraca.total.awalTon, 3) }}</td>
              <td class="py-2 pr-3 text-right">{{ angka(neraca.total.masukTon, 3) }}</td>
              <td v-for="t in tujuan" :key="t.kunci" class="py-2 pr-3 text-right">{{ angka(neraca.total.perTujuanTon[t.kunci] ?? 0, 3) }}</td>
              <td class="py-2 pr-3 text-right">{{ angka(neraca.total.akhirTon, 3) }}</td>
              <td class="py-2 pr-3 text-right">{{ angka(neraca.total.lewatTon, 3) }}</td>
              <td class="py-2 text-right" :class="warnaKinerja(neraca.total.kinerja)">{{ neraca.total.kinerja === null ? '—' : angka(neraca.total.kinerja, 1) + '%' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section class="grid gap-4 lg:grid-cols-2">
      <div :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Laporan {{ periode.nama }}</h2>
        <p class="text-[11.5px] text-stone-500">Laporan neraca disampaikan paling sedikit 1 kali dalam 6 bulan lewat pelaporan elektronik KLHK. Catat tanggal dan nomor tanda terimanya di sini; salinan neraca saat dicatat ikut tersimpan.</p>
        <p v-if="laporan" class="mt-2 rounded-lg bg-emerald-50 px-3 py-2 text-[12px] text-emerald-800">
          Dilaporkan {{ laporan.tanggal }}<template v-if="laporan.nomor">, tanda terima {{ laporan.nomor }}</template>.
        </p>
        <p v-else class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-[12px] text-amber-800">Belum dicatat sebagai dilaporkan.</p>
        <form v-if="bolehKelola" class="mt-3 space-y-3" @submit.prevent="simpan">
          <div class="grid gap-3 sm:grid-cols-2">
            <label class="text-[11px] font-bold text-stone-600">Tanggal lapor
              <input v-model="form.tanggal_lapor" type="date" required :max="opsi.hari" :class="masukan" />
              <span v-if="form.errors.tanggal_lapor" class="mt-1 block font-normal text-red-700">{{ form.errors.tanggal_lapor }}</span>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Nomor tanda terima
              <input v-model="form.nomor_tanda_terima" type="text" maxlength="80" :class="masukan" />
            </label>
          </div>
          <label class="block text-[11px] font-bold text-stone-600">Catatan
            <input v-model="form.catatan" type="text" maxlength="300" :class="masukan" />
          </label>
          <p v-if="form.errors.semester" class="text-[11px] text-red-700">{{ form.errors.semester }}</p>
          <button type="submit" class="rounded-lg bg-cam-ink px-4 py-2 text-[12px] font-bold text-white disabled:opacity-50" :disabled="form.processing">{{ laporan ? 'Perbarui catatan laporan' : 'Catat sebagai dilaporkan' }}</button>
        </form>
      </div>
      <div :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Riwayat laporan</h2>
        <p v-if="!riwayatLaporan.length" class="mt-2 text-[12px] text-stone-400">Belum ada laporan yang dicatat.</p>
        <table v-else class="mt-2 w-full text-[12px]">
          <thead>
            <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
              <th class="py-1.5 pr-3">Semester</th><th class="py-1.5 pr-3">Dilaporkan</th><th class="py-1.5 pr-3 text-right">Masuk (t)</th><th class="py-1.5 text-right">Kinerja</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="r in riwayatLaporan" :key="r.id" class="border-t border-stone-100">
              <td class="py-1.5 pr-3">{{ r.nama }}</td>
              <td class="py-1.5 pr-3">{{ r.tanggal }}<span v-if="r.nomor" class="block text-[10.5px] text-stone-500">{{ r.nomor }}</span></td>
              <td class="py-1.5 pr-3 text-right">{{ angka(r.masukTon, 3) }}</td>
              <td class="py-1.5 text-right" :class="warnaKinerja(r.kinerja)">{{ r.kinerja === null ? '—' : angka(r.kinerja, 1) + '%' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
