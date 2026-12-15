<script setup lang="ts">
/**
 * Observasi kepatuhan pemakaian APD (Update 81), inspeksi menurut
 * Permenakertrans PER.08/MEN/VII/2010 Pasal 7 ayat (2) huruf g.
 *
 * Pengamat menghitung, per jenis APD yang relevan di area itu, berapa
 * pekerja yang diamati dan berapa yang memakainya dengan benar. Persen
 * kepatuhan dihitung server dari angka itu, tidak diisi tangan.
 */
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import KartuGrafik from '../../Grafik/KartuGrafik.vue';
import Batang from '../../Grafik/Batang.vue';
import ApdNav from '../../Components/ApdNav.vue';

type Observasi = {
  id: number; waktu: string | null; lokasi: string; pekerjaan: string | null; pengamat: string; jumlahPekerja: number;
  diamati: number; patuh: number; persen: number | null; tidakPatuh: Array<{ nama: string; jumlah: number }>;
  temuan: string | null; tindakan: string | null;
};
type Rekap = { lokasi: string; observasi: number; diamati: number; patuh: number; persen: number | null };

const props = defineProps<{
  ringkas: {
    observasi30: number; diamati30: number; patuh30: number; persen30: number | null;
    observasi90: number; diamati90: number; patuh90: number; persen90: number | null;
  };
  perJenis: Array<{ jenis: string; nama: string; diamati: number; patuh: number; persen: number | null }>;
  perLokasi: Rekap[];
  daftar: Observasi[];
  halaman: { kini: number; akhir: number; total: number };
  jenis: Array<{ kunci: string; nama: string; contoh: string }>;
  awal: { waktu: string; pengamat: string };
  opsi: { target: number; batasGawat: number; zonaMenit: number; zona: string };
  tautan: Record<string, string>;
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const angka = (v: number | null | undefined, d = 1) => v === null || v === undefined ? '—' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);
const warnaPersen = (p: number | null) => p === null ? 'text-stone-400' : p >= props.opsi.target ? 'text-emerald-700' : p >= props.opsi.batasGawat ? 'text-amber-700' : 'text-red-700';
const keadaanPersen = (p: number | null): 'baik' | 'ingat' | 'gawat' | 'netral' =>
  p === null ? 'netral' : p >= props.opsi.target ? 'baik' : p >= props.opsi.batasGawat ? 'ingat' : 'gawat';

/** Batas atas isian waktu: jam setempat sekarang, dihitung dari selisih zona server. */
const kiniSetempat = () => new Date(Date.now() + Number(props.opsi.zonaMenit) * 60000).toISOString().slice(0, 16);

const form = useForm({
  waktu: props.awal.waktu,
  lokasi: '',
  pekerjaan: '',
  pengamat: props.awal.pengamat,
  jumlah_pekerja: '' as number | string,
  hasil: Object.fromEntries(props.jenis.map((j) => [j.kunci, { diamati: '' as number | string, patuh: '' as number | string }])) as Record<string, { diamati: number | string; patuh: number | string }>,
  temuan: '',
  tindakan: '',
});

const hitungan = computed(() => {
  let diamati = 0;
  let patuh = 0;
  for (const j of props.jenis) {
    diamati += Number(form.hasil[j.kunci].diamati) || 0;
    patuh += Number(form.hasil[j.kunci].patuh) || 0;
  }
  return { diamati, patuh, persen: diamati > 0 ? Math.round(patuh / diamati * 1000) / 10 : null };
});
const adaLanggar = computed(() => props.jenis.some((j) => (Number(form.hasil[j.kunci].patuh) || 0) < (Number(form.hasil[j.kunci].diamati) || 0)));

function isiSemua(j: string) {
  const n = Number(form.jumlah_pekerja) || 0;
  if (n > 0) { form.hasil[j].diamati = n; if (form.hasil[j].patuh === '') form.hasil[j].patuh = n; }
}

function simpan() {
  form.post(props.tautan.simpan, {
    preserveScroll: true,
    onSuccess: () => form.reset('lokasi', 'pekerjaan', 'jumlah_pekerja', 'hasil', 'temuan', 'tindakan'),
  });
}

const galat = (kunci: string) => (form.errors as Record<string, string>)[kunci];
const barisJenis = computed(() => props.perJenis.map((j) => ({ label: j.nama, nilai: j.persen ?? 0, keadaan: keadaanPersen(j.persen) })));
const barisLokasi = computed(() => props.perLokasi.map((l) => ({ label: l.lokasi, nilai: l.persen ?? 0, keadaan: keadaanPersen(l.persen) })));

function ke(halaman: number) {
  router.get(props.tautan.kepatuhan, { page: halaman > 1 ? halaman : undefined }, { preserveScroll: true, preserveState: true });
}
</script>

<template>
  <Head title="Kepatuhan APD" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <ApdNav :tautan="tautan" aktif="kepatuhan" />

    <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Kepatuhan 30 hari</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="warnaPersen(ringkas.persen30)">{{ ringkas.persen30 === null ? '—' : angka(ringkas.persen30) + '%' }}</p>
        <p class="text-[11px] text-stone-500">{{ ringkas.patuh30 }} dari {{ ringkas.diamati30 }} pemakaian benar · target {{ opsi.target }}%</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Observasi 30 hari</p>
        <p class="mt-1 text-[26px] font-extrabold text-cam-ink">{{ ringkas.observasi30 }}</p>
        <p class="text-[11px] text-stone-500">{{ ringkas.observasi90 }} dalam 90 hari</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Kepatuhan 90 hari</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="warnaPersen(ringkas.persen90)">{{ ringkas.persen90 === null ? '—' : angka(ringkas.persen90) + '%' }}</p>
        <p class="text-[11px] text-stone-500">{{ ringkas.patuh90 }} dari {{ ringkas.diamati90 }} pemakaian benar</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Batas</p>
        <p class="mt-1 text-[12px] text-stone-600">Hijau mulai {{ opsi.target }}%, merah di bawah {{ opsi.batasGawat }}%.</p>
        <p class="text-[11px] text-stone-500">Ambang ini kebijakan aplikasi, bukan angka peraturan.</p>
      </div>
    </section>

    <section class="grid gap-4 lg:grid-cols-2">
      <KartuGrafik judul="Kepatuhan per jenis APD" catatan="Persen pemakaian yang benar, 90 hari terakhir." :angka="`${perJenis.length} jenis`">
        <Batang v-if="barisJenis.length" :baris="barisJenis" satuan="%" :satuan-tampak="true" :maks-tetap="100" />
        <p v-else class="py-6 text-center text-[12px] text-stone-400">Belum ada observasi dalam 90 hari terakhir.</p>
        <template #tabel>
          <table>
            <thead><tr><th class="text-left">Jenis</th><th class="text-right">Diamati</th><th class="text-right">Benar</th><th class="text-right">Persen</th></tr></thead>
            <tbody><tr v-for="j in perJenis" :key="j.jenis"><td>{{ j.nama }}</td><td class="text-right">{{ j.diamati }}</td><td class="text-right">{{ j.patuh }}</td><td class="text-right">{{ angka(j.persen) }}%</td></tr></tbody>
          </table>
        </template>
      </KartuGrafik>
      <KartuGrafik judul="Lokasi dengan kepatuhan terendah" catatan="Delapan lokasi terendah, 90 hari terakhir." :angka="`${perLokasi.length} lokasi`">
        <Batang v-if="barisLokasi.length" :baris="barisLokasi" satuan="%" :satuan-tampak="true" :maks-tetap="100" :apa-adanya="true" />
        <p v-else class="py-6 text-center text-[12px] text-stone-400">Belum ada observasi dalam 90 hari terakhir.</p>
        <template #tabel>
          <table>
            <thead><tr><th class="text-left">Lokasi</th><th class="text-right">Observasi</th><th class="text-right">Diamati</th><th class="text-right">Persen</th></tr></thead>
            <tbody><tr v-for="l in perLokasi" :key="l.lokasi"><td>{{ l.lokasi }}</td><td class="text-right">{{ l.observasi }}</td><td class="text-right">{{ l.diamati }}</td><td class="text-right">{{ angka(l.persen) }}%</td></tr></tbody>
          </table>
        </template>
      </KartuGrafik>
    </section>

    <!-- ═══════════ catat observasi ═══════════ -->
    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Catat observasi</h2>
      <p class="text-[11.5px] text-stone-500">Isi hanya jenis APD yang relevan dengan pekerjaan di area itu. "Benar" berarti dipakai, sesuai, dan dalam keadaan baik. Waktu dalam {{ opsi.zona }}.</p>
      <form class="mt-3 space-y-3" @submit.prevent="simpan">
        <div class="grid gap-3 md:grid-cols-5">
          <label class="text-[11px] font-bold text-stone-600">Waktu
            <input v-model="form.waktu" type="datetime-local" required :max="kiniSetempat()" :class="masukan" />
            <span v-if="form.errors.waktu" class="mt-1 block font-normal text-red-700">{{ form.errors.waktu }}</span>
          </label>
          <label class="text-[11px] font-bold text-stone-600">Lokasi
            <input v-model="form.lokasi" type="text" required maxlength="150" placeholder="mis. Front Pit 2" :class="masukan" />
            <span v-if="form.errors.lokasi" class="mt-1 block font-normal text-red-700">{{ form.errors.lokasi }}</span>
          </label>
          <label class="text-[11px] font-bold text-stone-600">Pekerjaan
            <input v-model="form.pekerjaan" type="text" maxlength="150" placeholder="mis. pemuatan batubara" :class="masukan" />
          </label>
          <label class="text-[11px] font-bold text-stone-600">Pengamat
            <input v-model="form.pengamat" type="text" required maxlength="120" :class="masukan" />
          </label>
          <label class="text-[11px] font-bold text-stone-600">Pekerja diamati
            <input v-model="form.jumlah_pekerja" type="number" min="1" max="500" required :class="masukan" />
            <span v-if="form.errors.jumlah_pekerja" class="mt-1 block font-normal text-red-700">{{ form.errors.jumlah_pekerja }}</span>
          </label>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full min-w-[560px] text-[12px]">
            <thead>
              <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
                <th class="py-1.5 pr-3">Jenis APD</th><th class="py-1.5 pr-3">Diamati</th><th class="py-1.5 pr-3">Memakai dengan benar</th><th class="py-1.5"></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="j in jenis" :key="j.kunci" class="border-t border-stone-100 align-top">
                <td class="py-1.5 pr-3"><span class="font-bold text-cam-ink">{{ j.nama }}</span><span class="block text-[10.5px] text-stone-500">{{ j.contoh }}</span></td>
                <td class="py-1.5 pr-3">
                  <input v-model="form.hasil[j.kunci].diamati" type="number" min="0" max="500" :aria-label="`Diamati, ${j.nama}`" class="w-24 rounded-lg border-stone-200 text-[12px]" />
                  <span v-if="galat(`hasil.${j.kunci}.diamati`)" class="mt-1 block text-[11px] text-red-700">{{ galat(`hasil.${j.kunci}.diamati`) }}</span>
                </td>
                <td class="py-1.5 pr-3">
                  <input v-model="form.hasil[j.kunci].patuh" type="number" min="0" max="500" :aria-label="`Benar, ${j.nama}`" class="w-24 rounded-lg border-stone-200 text-[12px]" />
                  <span v-if="galat(`hasil.${j.kunci}.patuh`)" class="mt-1 block text-[11px] text-red-700">{{ galat(`hasil.${j.kunci}.patuh`) }}</span>
                </td>
                <td class="py-1.5 text-right">
                  <button type="button" class="text-[11px] font-bold text-cam-orange-dark hover:underline" @click="isiSemua(j.kunci)">Semua diamati</button>
                </td>
              </tr>
            </tbody>
          </table>
          <p v-if="form.errors.hasil" class="mt-1 text-[11px] text-red-700">{{ form.errors.hasil }}</p>
        </div>

        <p class="text-[12px]">
          Hasil: <span class="font-bold" :class="warnaPersen(hitungan.persen)">{{ hitungan.persen === null ? '—' : angka(hitungan.persen) + '%' }}</span>
          <span class="text-stone-500">({{ hitungan.patuh }} dari {{ hitungan.diamati }} pemakaian)</span>
        </p>

        <div class="grid gap-3 md:grid-cols-2">
          <label class="text-[11px] font-bold text-stone-600">Temuan
            <textarea v-model="form.temuan" rows="2" maxlength="1000" placeholder="mis. dua operator tidak memakai pelindung telinga di dekat crusher" :class="masukan"></textarea>
          </label>
          <label class="text-[11px] font-bold text-stone-600">Tindakan di tempat<span v-if="adaLanggar" class="text-red-700"> (wajib)</span>
            <textarea v-model="form.tindakan" rows="2" maxlength="1000" :required="adaLanggar" placeholder="mis. pekerja dihentikan, diberi APD pengganti, dan diberi pengarahan" :class="masukan"></textarea>
            <span v-if="form.errors.tindakan" class="mt-1 block font-normal text-red-700">{{ form.errors.tindakan }}</span>
          </label>
        </div>
        <button type="submit" class="rounded-lg bg-cam-ink px-4 py-2 text-[12px] font-bold text-white disabled:opacity-50" :disabled="form.processing">Simpan observasi</button>
      </form>
    </section>

    <!-- ═══════════ daftar ═══════════ -->
    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Riwayat observasi</h2>
      <p v-if="!daftar.length" class="mt-2 text-[12px] text-stone-400">Belum ada observasi.</p>
      <ul v-else class="mt-2 divide-y divide-stone-100">
        <li v-for="o in daftar" :key="o.id" class="flex flex-wrap items-start justify-between gap-2 py-2.5">
          <div class="min-w-0">
            <p class="text-[12.5px] font-bold text-cam-ink">{{ o.lokasi }}<span v-if="o.pekerjaan" class="font-normal text-stone-500"> · {{ o.pekerjaan }}</span></p>
            <p class="text-[11px] text-stone-500">{{ o.waktu }} · {{ o.pengamat }} · {{ o.jumlahPekerja }} pekerja diamati</p>
            <p v-if="o.tidakPatuh.length" class="mt-0.5 text-[11px] text-red-700">Tidak benar: {{ o.tidakPatuh.map((t) => `${t.nama} ${t.jumlah}`).join(', ') }}</p>
            <p v-if="o.temuan" class="mt-0.5 text-[11px] text-stone-600"><span class="font-bold">Temuan:</span> {{ o.temuan }}</p>
            <p v-if="o.tindakan" class="text-[11px] text-stone-600"><span class="font-bold">Tindakan:</span> {{ o.tindakan }}</p>
          </div>
          <div class="text-right">
            <p class="text-[16px] font-extrabold" :class="warnaPersen(o.persen)">{{ o.persen === null ? '—' : angka(o.persen) + '%' }}</p>
            <p class="text-[11px] text-stone-500">{{ o.patuh }}/{{ o.diamati }}</p>
          </div>
        </li>
      </ul>
      <div v-if="halaman.akhir > 1" class="mt-3 flex items-center justify-between text-[11.5px]">
        <button type="button" class="rounded-lg border border-stone-200 px-3 py-1.5 font-bold text-stone-600 disabled:opacity-40" :disabled="halaman.kini <= 1" @click="ke(halaman.kini - 1)">Sebelumnya</button>
        <span class="text-stone-500">Halaman {{ halaman.kini }} dari {{ halaman.akhir }}</span>
        <button type="button" class="rounded-lg border border-stone-200 px-3 py-1.5 font-bold text-stone-600 disabled:opacity-40" :disabled="halaman.kini >= halaman.akhir" @click="ke(halaman.kini + 1)">Berikutnya</button>
      </div>
    </section>
  </div>
</template>
