<script setup lang="ts">
/**
 * Inspeksi jalan tambang (Update 77).
 *
 * Temuan pada butir kritis (licin, tanggul, tepi jalan, debu) tidak
 * mengizinkan jalan tetap berstatus buka: pilihan "Buka" dinonaktifkan
 * di sini dan ditolak lagi oleh server.
 */
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

type Ruas = {
  id: number; kode: string; nama: string; status: string; statusLabel: string; terakhir: string | null; terlambat: boolean;
  lebar: number | null; grade: number | null; crossSlope: number | null; tanggul: number | null;
};
const props = defineProps<{
  jalan: Ruas[];
  inspeksi: Array<{
    id: number; jalan: string | null; waktu: string | null; pemeriksa: string; cuaca: string | null; skor: number;
    status: string; statusLabel: string; butirTemuan: string[]; kritis: boolean; ukur: string[]; temuan: string | null;
  }>;
  butirSering: Array<{ teks: string; n: number; kritis: boolean }>;
  butir: Array<{ kode: string; teks: string; kritis: boolean; masalah: string }>;
  opsi: { status: Record<string, string>; artiStatus: Record<string, string>; maksJam: number; zonaMenit: number; zona: string };
  tautan: Record<string, string>;
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const warnaStatus: Record<string, string> = {
  buka: 'bg-emerald-100 text-emerald-700', terbatas: 'bg-amber-100 text-amber-800', tutup: 'bg-red-600 text-white',
};
const cuaca = ['Cerah', 'Berawan', 'Gerimis', 'Hujan', 'Sesudah hujan', 'Berdebu', 'Berkabut'];
const pilihanJawab: Array<[string, string]> = [['baik', 'Baik'], ['temuan', 'Temuan'], ['na', 'T/B']];

/* Jam dinding lokasi tambang, bukan jam peramban. */
const sekarang = () => new Date(Date.now() + Number(props.opsi.zonaMenit) * 60000).toISOString().slice(0, 16);
const jawabanKosong = () => Object.fromEntries(props.butir.map((b) => [b.kode, ''])) as Record<string, string>;

const pertama = props.jalan.find((j) => j.terlambat) ?? props.jalan[0];
const form = useForm<any>({
  angkut_jalan_id: pertama?.id ?? '', waktu: sekarang(), pemeriksa: '', cuaca: 'Cerah', jawaban: jawabanKosong(),
  lebar_m: '', grade_persen: '', cross_slope_persen: '', tinggi_tanggul_m: '', status: pertama?.status ?? 'buka', temuan: '',
});
const ruas = computed(() => props.jalan.find((j) => j.id === Number(form.angkut_jalan_id)) || null);
/* Status bawaan mengikuti status ruas saat ini: membuka kembali jalan
   yang ditutup harus dipilih dengan sengaja, bukan terbawa isian bawaan. */
watch(ruas, (r) => { if (r) form.status = r.status === 'buka' && kritis.value.length ? 'terbatas' : r.status; });

const kritis = computed(() => props.butir.filter((b) => b.kritis && form.jawaban[b.kode] === 'temuan'));
const adaTemuan = computed(() => props.butir.some((b) => form.jawaban[b.kode] === 'temuan'));
const belum = computed(() => props.butir.filter((b) => !form.jawaban[b.kode]).length);
watch(kritis, (k) => { if (k.length && form.status === 'buka') form.status = 'terbatas'; });

const pesan = ref('');
function semuaBaik() {
  for (const b of props.butir) if (!form.jawaban[b.kode]) form.jawaban[b.kode] = 'baik';
}
function simpan() {
  pesan.value = '';
  if (belum.value) { pesan.value = `Masih ada ${belum.value} butir yang belum dinilai.`; return; }
  form.post(props.tautan.simpanInspeksi, {
    preserveScroll: true,
    onSuccess: () => {
      const pemeriksa = form.pemeriksa;
      form.reset();
      Object.assign(form, { jawaban: jawabanKosong(), waktu: sekarang(), pemeriksa, angkut_jalan_id: '' });
    },
  });
}

const maksSering = computed(() => Math.max(1, ...props.butirSering.map((b) => b.n)));
const terlambat = computed(() => props.jalan.filter((j) => j.terlambat).length);
</script>

<template>
  <Head title="Inspeksi Jalan Tambang" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <nav class="flex flex-wrap gap-2">
      <Link v-for="i in [['Ringkasan', tautan.dashboard], ['Regu Angkut', tautan.regu], ['Penimbangan', tautan.muatan], ['Armada', tautan.armada], ['Kesiapan & Kelelahan', tautan.kesiapan], ['Jalan Tambang', tautan.jalan]]" :key="i[0]"
            :href="i[1]" class="rounded-full px-4 py-2 text-[11px] font-bold bg-white text-stone-500 border border-stone-200">{{ i[0] }}</Link>
      <span class="rounded-full px-4 py-2 text-[11px] font-bold bg-cam-ink text-white">Inspeksi Jalan</span>
    </nav>

    <!-- ═══════════ ruas yang perlu diinspeksi ═══════════ -->
    <section :class="kartu">
      <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="text-[14px] font-bold text-cam-ink">Ruas aktif</h2>
        <p class="text-[11px]" :class="terlambat ? 'text-amber-700 font-bold' : 'text-stone-400'">
          {{ terlambat ? `${terlambat} ruas belum diinspeksi lebih dari ${opsi.maksJam} jam` : `Semua ruas terbuka sudah diinspeksi dalam ${opsi.maksJam} jam` }}</p>
      </div>
      <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <button v-for="j in jalan" :key="j.id" type="button" class="rounded-xl border p-3 text-left"
                :class="Number(form.angkut_jalan_id) === j.id ? 'border-cam-ink ring-1 ring-cam-ink' : j.terlambat ? 'border-amber-100 bg-amber-50' : 'border-stone-100'"
                @click="form.angkut_jalan_id = j.id">
          <div class="flex items-center justify-between gap-2">
            <b class="text-[12.5px] text-cam-ink">{{ j.kode }}</b>
            <span class="rounded-full px-2 py-0.5 text-[10px] font-bold" :class="warnaStatus[j.status]">{{ j.statusLabel }}</span>
          </div>
          <p class="text-[11px] text-stone-500">{{ j.nama }}</p>
          <p class="mt-1 text-[10.5px]" :class="j.terlambat ? 'text-amber-700 font-bold' : 'text-stone-400'">Terakhir: {{ j.terakhir ?? 'belum pernah' }}</p>
        </button>
        <p v-if="!jalan.length" class="text-[12px] text-stone-400">Belum ada ruas aktif. Daftarkan ruas di halaman Jalan Tambang.</p>
      </div>
    </section>

    <!-- ═══════════ formulir inspeksi ═══════════ -->
    <section v-if="jalan.length" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Catat inspeksi{{ ruas ? ` ${ruas.kode}` : '' }}</h2>
      <p class="text-[11.5px] text-stone-500">Lakukan di awal shift dan setiap kali sesudah hujan, sebelum unit mulai mengangkut.</p>
      <form class="mt-3 space-y-4" @submit.prevent="simpan">
        <div class="grid gap-3 sm:grid-cols-4">
          <label class="text-[11px] font-bold text-stone-500">Ruas
            <select v-model="form.angkut_jalan_id" required :class="masukan"><option value="">—</option><option v-for="j in jalan" :key="j.id" :value="j.id">{{ j.kode }} · {{ j.nama }}</option></select>
          </label>
          <label class="text-[11px] font-bold text-stone-500">Waktu ({{ opsi.zona }})<input v-model="form.waktu" type="datetime-local" required :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500">Pemeriksa<input v-model="form.pemeriksa" type="text" required maxlength="120" :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500">Cuaca
            <select v-model="form.cuaca" :class="masukan"><option v-for="c in cuaca" :key="c" :value="c">{{ c }}</option></select>
          </label>
        </div>

        <fieldset class="rounded-xl border border-stone-100 p-3">
          <legend class="px-1 text-[11px] font-bold text-stone-500">Butir pemeriksaan</legend>
          <div class="flex justify-end"><button type="button" class="text-[11px] font-bold text-cam-ink" @click="semuaBaik">Tandai sisanya baik</button></div>
          <div v-for="b in butir" :key="b.kode" class="flex flex-wrap items-center justify-between gap-2 border-b border-stone-50 py-2">
            <p class="text-[12px] text-stone-700">
              {{ b.teks }}
              <span v-if="b.kritis" class="ml-1 rounded-full bg-red-50 px-2 py-0.5 text-[10px] font-bold text-red-700">kritis</span>
            </p>
            <div class="flex gap-1" role="radiogroup" :aria-label="b.teks">
              <button v-for="[nilai, label] in pilihanJawab" :key="nilai" type="button" role="radio" :aria-checked="form.jawaban[b.kode] === nilai"
                      class="rounded-lg border px-3 py-1 text-[11px] font-bold"
                      :class="form.jawaban[b.kode] === nilai
                        ? (nilai === 'temuan' ? (b.kritis ? 'bg-red-600 text-white border-transparent' : 'bg-amber-500 text-white border-transparent') : 'bg-cam-ink text-white border-transparent')
                        : 'bg-white text-stone-500 border-stone-200'"
                      @click="form.jawaban[b.kode] = nilai">{{ label }}</button>
            </div>
          </div>
          <p class="mt-2 text-[10.5px] text-stone-400">T/B: tidak berlaku untuk ruas ini, misalnya separator pada ruas tanpa tikungan atau simpang.</p>
        </fieldset>

        <fieldset class="rounded-xl border border-stone-100 p-3">
          <legend class="px-1 text-[11px] font-bold text-stone-500">Pengukuran (bila diukur)</legend>
          <div class="grid gap-3 sm:grid-cols-4">
            <label class="text-[11px] font-bold text-stone-500">Lebar jalan (m)<input v-model="form.lebar_m" type="number" step="0.1" min="1" :placeholder="ruas?.lebar != null ? String(ruas.lebar) : ''" :class="masukan"></label>
            <label class="text-[11px] font-bold text-stone-500">Grade (%)<input v-model="form.grade_persen" type="number" step="0.1" min="0" max="40" :placeholder="ruas?.grade != null ? String(ruas.grade) : ''" :class="masukan"></label>
            <label class="text-[11px] font-bold text-stone-500">Cross slope (%)<input v-model="form.cross_slope_persen" type="number" step="0.1" min="0" max="15" :placeholder="ruas?.crossSlope != null ? String(ruas.crossSlope) : ''" :class="masukan"></label>
            <label class="text-[11px] font-bold text-stone-500">Tinggi tanggul (m)<input v-model="form.tinggi_tanggul_m" type="number" step="0.05" min="0" :placeholder="ruas?.tanggul != null ? String(ruas.tanggul) : ''" :class="masukan"></label>
          </div>
          <p class="mt-2 text-[10.5px] text-stone-400">Angka abu-abu adalah ukuran terakhir ruas. Angka baru memperbarui register bila inspeksi ini yang terbaru.</p>
        </fieldset>

        <div class="grid gap-3 sm:grid-cols-[220px_1fr]">
          <label class="text-[11px] font-bold text-stone-500">Status jalan sesudah inspeksi
            <select v-model="form.status" required :class="masukan">
              <option v-for="(t, k) in opsi.status" :key="k" :value="k" :disabled="k === 'buka' && kritis.length > 0">{{ t }}</option>
            </select>
            <span class="mt-1 block font-normal text-[10.5px] text-stone-500">{{ opsi.artiStatus[form.status] }}</span>
          </label>
          <label class="text-[11px] font-bold text-stone-500">Uraian temuan {{ adaTemuan ? '(wajib)' : '' }}
            <textarea v-model="form.temuan" rows="3" maxlength="2000" :required="adaTemuan" :class="masukan" placeholder="Lokasi (KM atau patok), ukuran, dan perbaikan yang perlu"></textarea>
          </label>
        </div>

        <p v-if="kritis.length" class="rounded-xl bg-red-50 px-3 py-2 text-[11.5px] text-red-700">
          Temuan kritis: {{ kritis.map((b) => b.masalah).join(', ') }}. Jalan tidak boleh berstatus buka sampai diperbaiki dan diinspeksi ulang.
        </p>

        <div class="flex flex-wrap items-center gap-3">
          <button class="eq-btn-utama" :disabled="form.processing">Simpan inspeksi</button>
          <span class="text-[11px] text-stone-400">{{ belum ? `${belum} butir belum dinilai` : 'Semua butir sudah dinilai' }}</span>
        </div>
        <p v-if="pesan" class="text-[11px] text-red-600">{{ pesan }}</p>
        <p v-for="(e, k) in form.errors" :key="k" class="text-[11px] text-red-600">{{ e }}</p>
      </form>
    </section>

    <section class="grid gap-5 lg:grid-cols-[2fr_1fr]">
      <!-- ═══════════ riwayat inspeksi ═══════════ -->
      <div :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Inspeksi 30 hari terakhir</h2>
        <div class="mt-3 overflow-x-auto">
          <table class="w-full text-[12px]">
            <thead><tr class="text-left text-[10px] uppercase tracking-wide text-stone-400 border-b border-stone-100"><th class="py-2 pr-3">Waktu</th><th class="py-2 pr-3">Ruas</th><th class="py-2 pr-3">Skor</th><th class="py-2 pr-3">Temuan</th><th class="py-2">Status</th></tr></thead>
            <tbody>
              <tr v-for="i in inspeksi" :key="i.id" class="border-b border-stone-50 align-top">
                <td class="py-2 pr-3 whitespace-nowrap text-stone-600">{{ i.waktu }}<p class="text-[10.5px] text-stone-400">{{ i.pemeriksa }}{{ i.cuaca ? ` · ${i.cuaca}` : '' }}</p></td>
                <td class="py-2 pr-3 font-bold text-stone-700">{{ i.jalan }}</td>
                <td class="py-2 pr-3 font-bold" :class="i.skor < 80 ? 'text-red-600' : i.skor < 100 ? 'text-amber-700' : 'text-emerald-700'">{{ i.skor }}</td>
                <td class="py-2 pr-3">
                  <span v-if="!i.butirTemuan.length" class="text-stone-400">tidak ada</span>
                  <template v-else>
                    <span :class="i.kritis ? 'text-red-600 font-bold' : 'text-amber-700'">{{ i.butirTemuan.join(', ') }}</span>
                    <p v-if="i.temuan" class="text-[11px] text-stone-500">{{ i.temuan }}</p>
                  </template>
                  <p v-if="i.ukur.length" class="text-[10.5px] text-stone-400">Diukur: {{ i.ukur.join(', ') }}</p>
                </td>
                <td class="py-2"><span class="rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="warnaStatus[i.status]">{{ i.statusLabel }}</span></td>
              </tr>
              <tr v-if="!inspeksi.length"><td colspan="5" class="py-6 text-center text-stone-400">Belum ada inspeksi dalam 30 hari terakhir.</td></tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- ═══════════ temuan berulang ═══════════ -->
      <div :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Temuan paling sering</h2>
        <p class="text-[11.5px] text-stone-500">30 hari terakhir. Temuan yang berulang menunjuk perbaikan yang belum menyentuh penyebabnya.</p>
        <div class="mt-3 space-y-2">
          <div v-for="b in butirSering" :key="b.teks">
            <div class="flex justify-between text-[11.5px]"><span :class="b.kritis ? 'text-red-700 font-bold' : 'text-stone-700'">{{ b.teks }}</span><b class="text-stone-700">{{ b.n }}</b></div>
            <div class="mt-1 h-2 rounded-full bg-stone-100"><div class="h-2 rounded-full" :class="b.kritis ? 'bg-red-600' : 'bg-amber-500'" :style="{ width: `${(b.n / maksSering) * 100}%` }"></div></div>
          </div>
          <p v-if="!butirSering.length" class="text-[12px] text-stone-400">Belum ada temuan.</p>
        </div>
      </div>
    </section>
  </div>
</template>
