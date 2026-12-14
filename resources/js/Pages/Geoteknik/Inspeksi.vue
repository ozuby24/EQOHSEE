<script setup lang="ts">
/**
 * Inspeksi visual lereng (Update 74). Butir kritis yang bertemuan
 * (retakan di crest, longsoran kecil, tonjolan di kaki) langsung membuka
 * kejadian TARP waspada; temuan lain menjadi tindak lanjut.
 */
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
  lereng: Array<{ id: number; kode: string; nama: string; terakhir: string | null; terlambat: boolean; skorTerakhir: number | null }>;
  inspeksi: Array<Record<string, any>>;
  butirSering: Array<{ teks: string; n: number }>;
  butir: Array<{ kode: string; teks: string; kritis: boolean }>;
  opsi: { maksJam: number };
  tautan: Record<string, string>;
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const kini = () => { const d = new Date(); d.setMinutes(d.getMinutes() - d.getTimezoneOffset()); return d.toISOString().slice(0, 16); };

const form = useForm<any>({
  geo_lereng_id: '', waktu: kini(), pemeriksa: '', cuaca: '', temuan: '',
  jawaban: Object.fromEntries(props.butir.map((b) => [b.kode, 'baik'])),
});
const adaTemuan = computed(() => Object.values(form.jawaban).includes('temuan'));
const adaKritis = computed(() => props.butir.some((b) => b.kritis && form.jawaban[b.kode] === 'temuan'));
function simpan() {
  form.post(props.tautan.simpan, { preserveScroll: true, onSuccess: () => { form.reset('temuan'); form.jawaban = Object.fromEntries(props.butir.map((b) => [b.kode, 'baik'])); form.waktu = kini(); } });
}
const pilihan = [['baik', 'Baik', 'bg-emerald-600'], ['temuan', 'Temuan', 'bg-red-600'], ['na', 'N/A', 'bg-stone-500']];
const maksSering = computed(() => Math.max(1, ...props.butirSering.map((b) => b.n)));
</script>

<template>
  <Head title="Inspeksi Visual Lereng" />

  <div class="space-y-5">
    <section>
      <p class="text-[10px] font-bold uppercase tracking-[.16em] text-cam-orange">Geoteknik · Inspeksi</p>
      <h1 class="text-[20px] font-extrabold text-cam-ink">Inspeksi visual lereng</h1>
      <p class="text-[12px] text-stone-500">Alat membaca satu titik; mata pengawas membaca seluruh muka lereng. Setiap lereng aktif diinspeksi paling lambat tiap {{ opsi.maksJam }} jam.</p>
      <nav class="mt-2 flex flex-wrap gap-4 text-[12px] font-bold">
        <Link :href="tautan.dashboard" class="text-cam-orange-dark hover:underline">← Dasbor lereng</Link>
        <Link :href="tautan.tarp" class="text-cam-orange-dark hover:underline">TARP</Link>
        <Link :href="tautan.papan" class="text-cam-orange-dark hover:underline">Papan status lereng</Link>
      </nav>
    </section>

    <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <button v-for="l in lereng" :key="l.id" type="button" :class="kartu" class="!p-4 text-left border-2"
              :style="{ borderColor: Number(form.geo_lereng_id) === l.id ? '#E8792B' : undefined }" @click="form.geo_lereng_id = l.id">
        <p class="text-[13px] font-bold text-cam-ink">{{ l.kode }} · {{ l.nama }}</p>
        <p class="text-[11.5px]" :class="l.terlambat ? 'text-red-600 font-bold' : 'text-stone-500'">{{ l.terakhir ? `Terakhir ${l.terakhir}` : 'Belum pernah diinspeksi' }}<template v-if="l.skorTerakhir !== null"> · skor {{ l.skorTerakhir }}%</template></p>
      </button>
      <p v-if="!lereng.length" class="text-[12px] text-stone-400">Belum ada lereng aktif.</p>
    </section>

    <section v-if="lereng.length" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Catat inspeksi</h2>
      <form class="mt-3 space-y-4" @submit.prevent="simpan">
        <div class="grid gap-3 sm:grid-cols-4">
          <label class="text-[11px] font-bold text-stone-500">Lereng
            <select v-model="form.geo_lereng_id" required :class="masukan"><option value="">—</option><option v-for="l in lereng" :key="l.id" :value="l.id">{{ l.kode }} · {{ l.nama }}</option></select></label>
          <label class="text-[11px] font-bold text-stone-500">Waktu<input v-model="form.waktu" type="datetime-local" required :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500">Pemeriksa<input v-model="form.pemeriksa" type="text" required :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500">Cuaca<input v-model="form.cuaca" type="text" placeholder="Cerah, hujan ringan, ..." :class="masukan"></label>
        </div>
        <ul class="divide-y divide-stone-100">
          <li v-for="b in butir" :key="b.kode" class="py-2 flex flex-wrap items-center justify-between gap-2">
            <span class="text-[12.5px]">{{ b.teks }} <span v-if="b.kritis" class="ml-1 rounded-full bg-red-50 text-red-700 px-2 py-0.5 text-[10px] font-bold">kritis</span></span>
            <span class="flex gap-1" role="radiogroup" :aria-label="b.teks">
              <button v-for="p in pilihan" :key="p[0]" type="button" role="radio" :aria-checked="form.jawaban[b.kode] === p[0]"
                      class="rounded-lg px-3 py-1.5 text-[11px] font-bold border"
                      :class="form.jawaban[b.kode] === p[0] ? `${p[2]} text-white border-transparent` : 'bg-white text-stone-500 border-stone-200'"
                      @click="form.jawaban[b.kode] = p[0]">{{ p[1] }}</button>
            </span>
          </li>
        </ul>
        <label v-if="adaTemuan" class="block text-[11px] font-bold text-stone-500">Uraian temuan (lokasi, ukuran, perkembangan)
          <textarea v-model="form.temuan" rows="3" required :class="masukan" /></label>
        <p v-if="adaKritis" class="rounded-xl bg-red-50 border border-red-100 px-3 py-2 text-[12px] text-red-700 font-bold">Ada temuan kritis. Menyimpan inspeksi ini membuka kejadian TARP waspada untuk lereng ini.</p>
        <button class="eq-btn-utama" :disabled="form.processing">Simpan inspeksi</button>
        <p v-for="(e, k) in form.errors" :key="k" class="text-[11px] text-red-600">{{ e }}</p>
      </form>
    </section>

    <section class="grid gap-5 lg:grid-cols-[2fr_1fr]">
      <article :class="kartu" class="overflow-x-auto">
        <h2 class="text-[14px] font-bold text-cam-ink">Riwayat 90 hari</h2>
        <table class="mt-3 w-full text-[12px]">
          <thead class="text-left text-[10.5px] uppercase tracking-wide text-stone-400"><tr><th class="py-2 pr-3">Waktu</th><th class="pr-3">Lereng</th><th class="pr-3">Pemeriksa</th><th class="pr-3 text-right">Skor</th><th class="pr-3">Temuan</th></tr></thead>
          <tbody>
            <tr v-for="i in inspeksi" :key="i.id" class="border-t border-stone-100 align-top">
              <td class="py-2 pr-3 whitespace-nowrap">{{ i.waktu }}</td><td class="pr-3 font-bold">{{ i.lereng }}</td><td class="pr-3">{{ i.pemeriksa }}</td>
              <td class="pr-3 text-right font-bold" :class="i.skor < 80 ? 'text-red-600' : 'text-emerald-700'">{{ i.skor }}%</td>
              <td class="pr-3">{{ i.butirTemuan.join('; ') || '—' }}<span v-if="i.memicuTarp" class="ml-1 rounded-full bg-red-600 text-white px-2 py-0.5 text-[10px] font-bold">TARP</span><p v-if="i.temuan" class="text-[11px] text-stone-500">{{ i.temuan }}</p></td>
            </tr>
            <tr v-if="!inspeksi.length"><td colspan="5" class="py-4 text-stone-400">Belum ada inspeksi.</td></tr>
          </tbody>
        </table>
      </article>
      <article :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Temuan paling sering</h2>
        <ul class="mt-3 space-y-2">
          <li v-for="b in butirSering" :key="b.teks" class="text-[11.5px]">
            <div class="flex justify-between gap-2"><span>{{ b.teks }}</span><b>{{ b.n }}</b></div>
            <div class="mt-0.5 h-2 rounded bg-stone-100"><div class="h-2 rounded bg-red-500" :style="{ width: `${(b.n / maksSering) * 100}%` }" /></div>
          </li>
          <li v-if="!butirSering.length" class="text-[11.5px] text-stone-400">Belum ada temuan dalam 90 hari.</li>
        </ul>
      </article>
    </section>
  </div>
</template>
