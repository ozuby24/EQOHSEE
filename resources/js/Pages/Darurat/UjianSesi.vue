<script setup lang="ts">
/**
 * Lembar pengerjaan ujian ERT.
 *
 * Kunci jawaban baru dikirim server setelah sesi dikumpulkan. Jawaban
 * disimpan sementara di peramban supaya muat ulang halaman tidak
 * menghapus pekerjaan peserta; saat waktu habis lembarnya dikumpulkan
 * otomatis.
 */
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';

interface Soal {
  id: number; no: number; bab: string | null; pertanyaan: string; pertanyaan_en: string | null;
  opsi: Record<string, string>; pilihan: string | null; kunci: string | null; penjelasan: string | null;
}

const props = defineProps<{
  judul: string;
  subjudul: string;
  sesi: { id: number; nama: string; selesai: boolean; benar: number | null; skor: number | null; lulus: boolean | null; ambang: number; jumlah: number; sisaDetik: number | null; kompetensi: boolean };
  soal: Soal[];
  tautan: { kumpul: string; ujian: string };
}>();

const pilihan = ['a', 'b', 'c', 'd'];
const daftarSoal = computed(() => props.soal);
const kunciSimpan = `eq-ujian-${props.sesi.id}`;

const jawaban = reactive<Record<string, string>>({});
for (const s of props.soal) if (s.pilihan) jawaban[String(s.id)] = s.pilihan;

const terjawab = computed(() => Object.keys(jawaban).length);
const form = useForm({ jawaban: {} as Record<string, string> });

function kumpul() {
  form.jawaban = { ...jawaban };
  form.post(props.tautan.kumpul, {
    preserveScroll: false,
    onSuccess: () => { try { localStorage.removeItem(kunciSimpan); } catch { /* abaikan */ } },
  });
}

/* ── pewaktu ── */
const sisa = ref<number | null>(props.sesi.sisaDetik);
let detak: ReturnType<typeof setInterval> | null = null;
const labelSisa = computed(() => {
  if (sisa.value === null) return null;
  const m = Math.floor(sisa.value / 60);
  const d = sisa.value % 60;
  return `${String(m).padStart(2, '0')}:${String(d).padStart(2, '0')}`;
});

onMounted(() => {
  if (props.sesi.selesai) return;
  try {
    const lama = JSON.parse(localStorage.getItem(kunciSimpan) ?? '{}') as Record<string, string>;
    for (const [k, v] of Object.entries(lama)) if (!jawaban[k] && pilihan.includes(v)) jawaban[k] = v;
  } catch { /* abaikan */ }
  if (sisa.value !== null) {
    detak = setInterval(() => {
      if (sisa.value === null) return;
      sisa.value = Math.max(0, sisa.value - 1);
      if (sisa.value === 0 && !form.processing) {
        if (detak) clearInterval(detak);
        kumpul();
      }
    }, 1000);
  }
});
onBeforeUnmount(() => { if (detak) clearInterval(detak); });
watch(jawaban, (j) => {
  if (props.sesi.selesai) return;
  try { localStorage.setItem(kunciSimpan, JSON.stringify(j)); } catch { /* abaikan */ }
}, { deep: true });

function kelasPilihan(s: Soal, p: string): string {
  if (!props.sesi.selesai) {
    return jawaban[String(s.id)] === p ? 'border-cam-ink bg-stone-50 font-bold text-cam-ink' : 'border-stone-200 text-stone-600 hover:bg-stone-50';
  }
  if (p === s.kunci) return 'border-emerald-200 bg-emerald-50 font-bold text-emerald-700';
  if (p === s.pilihan) return 'border-red-100 bg-red-50 text-red-700';
  return 'border-stone-100 text-stone-500';
}

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100';
const tombolUtama = 'rounded-xl bg-cam-ink px-5 py-2.5 text-[12.5px] font-bold text-white hover:opacity-90 disabled:opacity-60';
</script>

<template>
  <Head :title="judul" />

  <div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <Link :href="tautan.ujian" class="text-[12px] font-bold text-stone-500 hover:underline">Kembali ke ujian</Link>
      <div v-if="!sesi.selesai" class="flex items-center gap-3 text-[12.5px]">
        <span class="text-stone-500">{{ terjawab }}/{{ sesi.jumlah }} terjawab</span>
        <span v-if="labelSisa" :class="['rounded-lg px-3 py-1 font-bold tabular-nums', (sisa ?? 0) <= 60 ? 'bg-red-50 text-red-700' : 'bg-stone-100 text-cam-ink']">{{ labelSisa }}</span>
      </div>
    </div>

    <section v-if="sesi.selesai" :class="[kartu, 'p-5 flex flex-wrap items-center gap-5']">
      <div :class="['text-[34px] font-extrabold tabular-nums', sesi.lulus ? 'text-emerald-700' : 'text-red-700']">{{ sesi.skor }}</div>
      <div class="min-w-0">
        <div class="text-[14px] font-bold text-cam-ink">{{ sesi.lulus ? 'Lulus' : 'Belum lulus' }}</div>
        <div class="text-[12px] text-stone-500">{{ sesi.benar }} dari {{ sesi.jumlah }} benar, ambang lulus {{ sesi.ambang }}.</div>
        <div v-if="sesi.kompetensi" class="text-[12px] text-emerald-700">Catatan kompetensi anggota sudah diterbitkan.</div>
      </div>
    </section>

    <article v-for="s in daftarSoal" :key="s.id" :class="[kartu, 'p-4 space-y-2']">
      <div class="text-[13px] font-bold text-cam-ink"><span class="text-stone-400">{{ s.no }}.</span> {{ s.pertanyaan }}</div>
      <div v-if="s.pertanyaan_en" class="text-[12px] italic text-stone-500">{{ s.pertanyaan_en }}</div>
      <div class="grid gap-1.5 md:grid-cols-2">
        <label v-for="p in pilihan" :key="p" :class="['flex items-start gap-2 rounded-xl border px-3 py-2 text-[12.5px] transition', kelasPilihan(s, p), sesi.selesai ? '' : 'cursor-pointer']">
          <input v-model="jawaban[String(s.id)]" type="radio" :name="`soal-${s.id}`" :value="p" :disabled="sesi.selesai" class="mt-0.5">
          <span><b>{{ p.toUpperCase() }}.</b> {{ s.opsi[p] }}</span>
        </label>
      </div>
      <p v-if="sesi.selesai && s.penjelasan" class="text-[11.5px] text-stone-500">{{ s.penjelasan }}</p>
    </article>

    <div v-if="!sesi.selesai" class="flex items-center justify-end gap-3">
      <span v-if="form.errors.jawaban" class="text-[12px] text-red-600">{{ form.errors.jawaban }}</span>
      <span v-if="terjawab < sesi.jumlah" class="text-[12px] text-stone-500">{{ sesi.jumlah - terjawab }} soal belum dijawab.</span>
      <button type="button" :class="tombolUtama" :disabled="form.processing" @click="kumpul">Kumpulkan</button>
    </div>
  </div>
</template>
