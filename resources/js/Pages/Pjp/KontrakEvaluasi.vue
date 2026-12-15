<script setup lang="ts">
/**
 * Evaluasi akhir kontrak (CSMS, Update 80): lima aspek berbobot, total,
 * peringkat, dan rekomendasi pemakaian ulang PJP.
 *
 * Nilai usulan tiap aspek dihitung server dari data kontrak (inspeksi,
 * laporan bulanan, tindak lanjut). Penilai boleh mengubahnya; totalnya
 * selalu dihitung server dari kelima nilai, tidak disimpan.
 */
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import PjpNav from '../../Components/PjpNav.vue';
import PjpNavKontrak from '../../Components/PjpNavKontrak.vue';

type Aspek = { kunci: string; label: string; bobot: number; ket: string };
type Evaluasi = {
  id: number; tanggal: string | null; tanggalIsi: string | null; evaluator: string; nilai: Record<string, number>; total: number;
  peringkat: string; peringkatLabel: string; rekomendasi: string; rekomendasiLabel: string; kekuatan: string | null; perbaikan: string | null;
};

const props = defineProps<{
  kontrak: {
    id: number; nomor: string; judul: string; pjp: string | null; status: string; statusLabel: string;
    tingkat: string; tingkatLabel: string; selesaiPada: string | null; selesaiIsi: string | null;
  };
  pjp: { nama: string | null; status: string | null; statusLabel: string | null };
  evaluasi: Evaluasi | null;
  usulan: Record<string, { nilai: number | null; dasar: string }>;
  ringkas: { jam: number; bulan: number; kasus: number; mati: number; fr: number; sr: number; inspeksi: number; rataSkor: number | null };
  opsi: {
    aspek: Aspek[];
    peringkat: Array<{ kunci: string; label: string; batas: number }>;
    rekomendasi: Record<string, string>;
    zonaMenit: number;
  };
  bolehIsi: boolean;
  tautan: Record<string, string>;
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const angka = (v: number | null | undefined, d = 2) => v === null || v === undefined ? '—' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);

const warnaStatus: Record<string, string> = {
  rencana: 'bg-stone-100 text-stone-600', mobilisasi: 'bg-sky-100 text-sky-700', berjalan: 'bg-emerald-100 text-emerald-700',
  dihentikan: 'bg-red-100 text-red-700', selesai: 'bg-violet-100 text-violet-700',
};
const warnaPeringkat: Record<string, string> = {
  sangat_baik: 'bg-emerald-600 text-white', baik: 'bg-emerald-100 text-emerald-700', cukup: 'bg-amber-100 text-amber-800', kurang: 'bg-red-100 text-red-700',
};

const hariIni = () => new Date(Date.now() + Number(props.opsi.zonaMenit) * 60000).toISOString().slice(0, 10);
const nilaiAwal = (k: string) => props.evaluasi?.nilai[k] ?? props.usulan[k]?.nilai ?? '';

const form = useForm<any>({
  tanggal: props.evaluasi?.tanggalIsi ?? hariIni(),
  evaluator: props.evaluasi?.evaluator ?? '',
  ...Object.fromEntries(props.opsi.aspek.map((a) => [`skor_${a.kunci}`, nilaiAwal(a.kunci)])),
  rekomendasi: props.evaluasi?.rekomendasi ?? '',
  kekuatan: props.evaluasi?.kekuatan ?? '',
  perbaikan: props.evaluasi?.perbaikan ?? '',
});

const total = computed(() => {
  let t = 0;
  for (const a of props.opsi.aspek) t += (Number(form[`skor_${a.kunci}`]) || 0) * a.bobot / 100;
  return Math.round(t * 10) / 10;
});
const peringkatDari = (t: number) => props.opsi.peringkat.find((p) => t >= p.batas) ?? props.opsi.peringkat[props.opsi.peringkat.length - 1];
const peringkat = computed(() => peringkatDari(total.value));
/* Sama dengan CsmsPantau::rekomendasiBoleh: peringkat Kurang atau korban jiwa menutup "dapat dipakai lagi". */
const lanjutTertutup = computed(() => peringkat.value.kunci === 'kurang' || props.ringkas.mati > 0);
const perluPerbaikan = computed(() => form.rekomendasi && form.rekomendasi !== 'lanjut');

function pakaiUsulan() {
  for (const a of props.opsi.aspek) {
    const n = props.usulan[a.kunci]?.nilai;
    if (n !== null && n !== undefined) form[`skor_${a.kunci}`] = n;
  }
}
function simpan() {
  if (form.rekomendasi === 'lanjut' && lanjutTertutup.value) form.rekomendasi = '';
  form.post(props.tautan.simpan, { preserveScroll: true });
}
</script>

<template>
  <Head :title="`Evaluasi akhir ${kontrak.nomor}`" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <PjpNav :tautan="tautan" aktif="kontrak" />

    <div class="flex flex-wrap items-center gap-2">
      <Link :href="tautan.kontrak" class="eq-btn-lain px-4 !flex-none">← Semua kontrak</Link>
      <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" :class="warnaStatus[kontrak.status]">{{ kontrak.statusLabel }}</span>
      <span v-if="kontrak.selesaiPada" class="text-[12px] text-stone-500">Ditutup {{ kontrak.selesaiPada }}</span>
      <Link :href="tautan.pjp" class="ml-auto text-[12px] font-bold text-cam-orange-dark">{{ pjp.nama ?? 'PJP' }} · {{ pjp.statusLabel }}</Link>
    </div>

    <PjpNavKontrak :tautan="tautan" aktif="evaluasi" />

    <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Jam kerja</p>
        <p class="mt-1 text-[26px] font-extrabold text-cam-ink">{{ angka(ringkas.jam, 0) }}</p>
        <p class="text-[11px] text-stone-500">{{ ringkas.bulan }} laporan bulanan</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Kecelakaan · FR · SR</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="ringkas.kasus ? 'text-red-700' : 'text-emerald-700'">{{ ringkas.kasus }}</p>
        <p class="text-[11px] text-stone-500">FR {{ angka(ringkas.fr) }} · SR {{ angka(ringkas.sr) }}<span v-if="ringkas.mati" class="font-bold text-red-700"> · {{ ringkas.mati }} mati</span></p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Inspeksi lapangan</p>
        <p class="mt-1 text-[26px] font-extrabold text-cam-ink">{{ ringkas.inspeksi }}</p>
        <p class="text-[11px] text-stone-500">rata-rata skor {{ ringkas.rataSkor === null ? '—' : ringkas.rataSkor + '%' }}</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Hasil evaluasi</p>
        <template v-if="evaluasi">
          <p class="mt-1 text-[26px] font-extrabold text-cam-ink">{{ angka(evaluasi.total, 1) }}</p>
          <p class="text-[11px]"><span class="rounded-full px-2 py-0.5 font-bold" :class="warnaPeringkat[evaluasi.peringkat]">{{ evaluasi.peringkatLabel }}</span> {{ evaluasi.rekomendasiLabel }}</p>
        </template>
        <template v-else>
          <p class="mt-1 text-[26px] font-extrabold text-stone-300">—</p>
          <p class="text-[11px] text-stone-500">{{ kontrak.status === 'selesai' ? 'Belum dievaluasi' : 'Dievaluasi sesudah kontrak ditutup' }}</p>
        </template>
      </div>
    </section>

    <!-- ═══════════ formulir ═══════════ -->
    <section :class="kartu">
      <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="text-[14px] font-bold text-cam-ink">{{ bolehIsi ? (evaluasi ? 'Ubah evaluasi akhir' : 'Isi evaluasi akhir') : (kontrak.status === 'selesai' ? 'Evaluasi akhir' : 'Gambaran sementara') }}</h2>
        <button v-if="bolehIsi" type="button" class="text-[11px] font-bold text-cam-ink" @click="pakaiUsulan">Pakai nilai usulan</button>
      </div>
      <p class="text-[11.5px] text-stone-500">
        <template v-if="kontrak.status !== 'selesai'">Evaluasi akhir diisi KTT atau admin sesudah kontrak ditutup. Nilai di bawah adalah usulan dari data kontrak sejauh ini.</template>
        <template v-else-if="!bolehIsi">Evaluasi akhir diisi oleh KTT atau admin.</template>
        <template v-else>Nilai usulan dihitung dari data kontrak; ubah bila pengamatan pengawas berbeda dan tulis alasannya di catatan.</template>
      </p>

      <form class="mt-4 space-y-4" @submit.prevent="simpan">
        <div v-if="bolehIsi" class="grid gap-3 sm:grid-cols-3">
          <label class="text-[11px] font-bold text-stone-500">Tanggal evaluasi<input v-model="form.tanggal" type="date" required :min="kontrak.selesaiIsi ?? undefined" :max="hariIni()" :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500 sm:col-span-2">Evaluator<input v-model="form.evaluator" type="text" required maxlength="120" :class="masukan" placeholder="Nama dan jabatan penilai"></label>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full min-w-[640px] text-[12px]">
            <thead>
              <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
                <th class="py-2 pr-3">Aspek</th><th class="py-2 pr-3 text-right">Bobot</th><th class="py-2 pr-3">Dasar usulan</th>
                <th class="py-2 pr-3 text-right">Usulan</th><th class="py-2 text-right">Nilai</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="a in opsi.aspek" :key="a.kunci" class="border-t border-stone-100 align-top">
                <td class="py-2 pr-3 font-bold text-cam-ink">{{ a.label }}<span class="block text-[10.5px] font-normal text-stone-400">{{ a.ket }}</span></td>
                <td class="py-2 pr-3 text-right">{{ a.bobot }}%</td>
                <td class="py-2 pr-3 text-[11.5px] text-stone-600">{{ usulan[a.kunci]?.dasar }}</td>
                <td class="py-2 pr-3 text-right">{{ usulan[a.kunci]?.nilai ?? '—' }}</td>
                <td class="py-2 text-right">
                  <input v-if="bolehIsi" v-model="form[`skor_${a.kunci}`]" type="number" min="0" max="100" required
                         :aria-label="`Nilai ${a.label}`" class="w-20 rounded-lg border-stone-200 text-right text-[12px]">
                  <span v-else class="font-bold">{{ evaluasi?.nilai[a.kunci] ?? usulan[a.kunci]?.nilai ?? '—' }}</span>
                </td>
              </tr>
            </tbody>
            <tfoot>
              <tr class="border-t-2 border-stone-200">
                <td class="py-2 pr-3 font-bold text-cam-ink" colspan="4">Total berbobot</td>
                <td class="py-2 text-right">
                  <span class="text-[16px] font-extrabold text-cam-ink">{{ angka(bolehIsi ? total : (evaluasi?.total ?? total), 1) }}</span>
                  <span class="ml-2 rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="warnaPeringkat[bolehIsi || !evaluasi ? peringkat.kunci : evaluasi.peringkat]">
                    {{ bolehIsi || !evaluasi ? peringkat.label : evaluasi.peringkatLabel }}
                  </span>
                </td>
              </tr>
            </tfoot>
          </table>
        </div>
        <p class="text-[10.5px] text-stone-400">Peringkat: {{ opsi.peringkat.map((p) => `${p.label} ${p.batas > 0 ? '≥ ' + p.batas : '< ' + opsi.peringkat[opsi.peringkat.length - 2]?.batas}`).join(' · ') }}. Bobot dan ambang ini kebijakan bawaan aplikasi, bukan angka peraturan.</p>

        <template v-if="bolehIsi">
          <fieldset class="rounded-xl border border-stone-100 p-3">
            <legend class="px-1 text-[11px] font-bold text-stone-500">Rekomendasi pemakaian ulang PJP</legend>
            <div class="grid gap-2 sm:grid-cols-3">
              <label v-for="(label, kunci) in opsi.rekomendasi" :key="kunci"
                     class="flex items-start gap-2 rounded-xl border p-3 text-[12px]"
                     :class="[form.rekomendasi === kunci ? 'border-cam-ink' : 'border-stone-200', kunci === 'lanjut' && lanjutTertutup ? 'opacity-50' : '']">
                <input v-model="form.rekomendasi" type="radio" name="rekomendasi" :value="kunci" required :disabled="kunci === 'lanjut' && lanjutTertutup" class="mt-0.5">
                <span><span class="font-bold text-cam-ink">{{ label }}</span>
                  <span v-if="kunci === 'tidak'" class="block text-[10.5px] text-stone-500">Status PJP menjadi Perlu Tindak Lanjut.</span>
                  <span v-if="kunci === 'lanjut' && lanjutTertutup" class="block text-[10.5px] text-stone-500">{{ ringkas.mati ? 'Tertutup: kontrak memakan korban jiwa.' : 'Tertutup: peringkat Kurang.' }}</span>
                </span>
              </label>
            </div>
          </fieldset>

          <div class="grid gap-3 sm:grid-cols-2">
            <label class="text-[11px] font-bold text-stone-500">Kekuatan kontraktor
              <textarea v-model="form.kekuatan" rows="3" maxlength="2000" :class="masukan" placeholder="Yang patut dipertahankan pada kontrak berikutnya"></textarea>
            </label>
            <label class="text-[11px] font-bold text-stone-500">Perbaikan yang dituntut {{ perluPerbaikan ? '(wajib)' : '' }}
              <textarea v-model="form.perbaikan" rows="3" maxlength="2000" :required="Boolean(perluPerbaikan)" :class="masukan" placeholder="Yang harus dibuktikan sebelum PJP ini dipakai lagi"></textarea>
            </label>
          </div>

          <div class="flex flex-wrap items-center gap-3">
            <button class="eq-btn-utama" :disabled="form.processing">{{ evaluasi ? 'Simpan perubahan' : 'Simpan evaluasi' }}</button>
          </div>
          <p v-for="(e, k) in form.errors" :key="k" class="text-[11px] text-red-600">{{ e }}</p>
        </template>

        <div v-else-if="evaluasi" class="grid gap-3 sm:grid-cols-2">
          <div class="rounded-xl bg-stone-50 p-3 text-[12px]">
            <p class="text-[11px] font-bold text-stone-500">Rekomendasi</p>
            <p class="mt-1 font-bold text-cam-ink">{{ evaluasi.rekomendasiLabel }}</p>
            <p class="mt-1 text-[11px] text-stone-500">{{ evaluasi.evaluator }} · {{ evaluasi.tanggal }}</p>
          </div>
          <div class="rounded-xl bg-stone-50 p-3 text-[12px]">
            <p v-if="evaluasi.kekuatan"><span class="font-bold">Kekuatan:</span> {{ evaluasi.kekuatan }}</p>
            <p v-if="evaluasi.perbaikan" class="mt-1"><span class="font-bold">Perbaikan:</span> {{ evaluasi.perbaikan }}</p>
            <p v-if="!evaluasi.kekuatan && !evaluasi.perbaikan" class="text-stone-400">Tanpa catatan.</p>
          </div>
        </div>
      </form>
    </section>
  </div>
</template>
