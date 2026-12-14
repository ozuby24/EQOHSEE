<script setup lang="ts">
/**
 * Papan siaga publik, dibuka lewat QR tanpa masuk.
 *
 * Mode biasa untuk ponsel: semua bagian tersusun ke bawah. Mode
 * `pajangan` untuk layar ruang kendali: satu bagian besar tampil
 * bergantian, dan halaman dimuat ulang berkala supaya personel siaga
 * mengikuti pergantian shift.
 */
import { Head, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import BlankLayout from '../../Layouts/BlankLayout.vue';

defineOptions({ layout: BlankLayout });

interface Kuis { id: number; pertanyaan: string; pertanyaan_en: string | null; opsi: Record<string, string>; jawaban: string; penjelasan: string | null }

const props = defineProps<{
  mode: 'biasa' | 'pajangan';
  papan: { nama: string; perusahaan: string | null; utama: string | null };
  kontak: { nama: string; jenis: string; telepon: string | null }[];
  zona: { kode: string; nama: string; km: string; pos: string | null; ambulans: string | null; pic: string | null; telepon: string | null; warna: string | null }[];
  siaga: { tampil: boolean; shift: string; orang: { nama: string; posisi: string; telepon: string | null; zona: string | null }[] };
  titikKumpul: { kode: string; nama: string; lokasi: string | null }[];
  ethane: { kunci: string; judul: string; uraian: string }[];
  triase: { kode: string; label: string; warna: string; respon: string; contoh: string }[];
  prinsip: string[];
  alur: { judul: string; sub: string; uraian: string }[];
  kuis: Kuis[];
}>();

const daftarKontak = computed(() => props.kontak);
const daftarZona = computed(() => props.zona);
const daftarOrang = computed(() => props.siaga.orang);
const daftarTitik = computed(() => props.titikKumpul);
const daftarEthane = computed(() => props.ethane);
const daftarTriase = computed(() => props.triase);
const daftarPrinsip = computed(() => props.prinsip);
const daftarAlur = computed(() => props.alur);
const daftarKuis = computed(() => props.kuis);

const pita: Record<string, string> = { P1: 'bg-red-600 text-white', P2: 'bg-orange-500 text-white', P3: 'bg-amber-400 text-stone-900', P4: 'bg-emerald-500 text-white' };
const pilihan = ['a', 'b', 'c', 'd'];

/* ── kuis ── */
const jawab = reactive<Record<number, string>>({});
const skor = computed(() => props.kuis.filter((k) => jawab[k.id] === k.jawaban).length);
const selesaiKuis = computed(() => props.kuis.length > 0 && props.kuis.every((k) => jawab[k.id]));
function kelasKuis(k: Kuis, p: string): string {
  const dipilih = jawab[k.id];
  if (!dipilih) return 'border-white/15 hover:bg-white/10';
  if (p === k.jawaban) return 'border-emerald-400 bg-emerald-500/25';
  if (p === dipilih) return 'border-red-400 bg-red-500/25';
  return 'border-white/10 opacity-60';
}
function ulangKuis() { router.reload(); }

/* ── pajangan ── */
const bagian = computed(() => {
  const b = ['darurat', 'ethane', 'triase'];
  if (props.siaga.tampil) b.splice(1, 0, 'siaga');
  if (props.kuis.length) b.push('kuis');
  return b;
});
const aktif = ref(0);
let putar: ReturnType<typeof setInterval> | null = null;
let muat: ReturnType<typeof setInterval> | null = null;
const tampil = (nama: string) => props.mode === 'biasa' || bagian.value[aktif.value] === nama;

const jam = ref('');
function detakJam() { jam.value = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }); }

onMounted(() => {
  detakJam();
  const j = setInterval(detakJam, 15000);
  if (props.mode === 'pajangan') {
    putar = setInterval(() => { aktif.value = (aktif.value + 1) % bagian.value.length; }, 15000);
    muat = setInterval(() => router.reload(), 5 * 60 * 1000);
  }
  onBeforeUnmount(() => clearInterval(j));
});
onBeforeUnmount(() => { if (putar) clearInterval(putar); if (muat) clearInterval(muat); });

const besar = computed(() => props.mode === 'pajangan');
const kotak = 'rounded-2xl bg-white/[0.06] border border-white/10 p-4';
const judulBagian = 'text-[11px] font-bold uppercase tracking-[0.14em] text-white/60 mb-3';
</script>

<template>
  <Head :title="`Siaga darurat · ${papan.nama}`" />

  <div class="min-h-screen bg-[#0F1A14] text-white">
    <div :class="['mx-auto px-4 py-5 space-y-5', besar ? 'max-w-none md:px-10 md:py-8' : 'max-w-3xl']">
      <header class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <div class="text-[11px] font-bold uppercase tracking-[0.16em] text-white/60">{{ papan.perusahaan ?? 'Tanggap darurat' }}</div>
          <div :class="['font-extrabold', besar ? 'text-[34px]' : 'text-[22px]']">{{ papan.nama }}</div>
        </div>
        <div class="text-right">
          <div :class="['font-extrabold tabular-nums', besar ? 'text-[34px]' : 'text-[20px]']">{{ jam }}</div>
          <div class="text-[11px] text-white/60">Shift {{ siaga.shift }}</div>
        </div>
      </header>

      <section v-if="papan.utama" class="rounded-2xl bg-red-600 px-5 py-4 flex flex-wrap items-center justify-between gap-3">
        <div class="text-[12px] font-bold uppercase tracking-[0.12em]">Saluran darurat</div>
        <div :class="['font-extrabold', besar ? 'text-[40px]' : 'text-[24px]']">{{ papan.utama }}</div>
      </section>

      <section v-if="tampil('darurat')" class="grid gap-4 md:grid-cols-2">
        <div :class="kotak">
          <div :class="judulBagian">Kontak darurat</div>
          <ul class="space-y-2">
            <li v-for="(k, i) in daftarKontak" :key="i" class="flex items-center justify-between gap-3">
              <div class="min-w-0"><div class="font-bold text-[13.5px]">{{ k.nama }}</div><div class="text-[11px] text-white/50">{{ k.jenis }}</div></div>
              <a v-if="k.telepon" :href="`tel:${k.telepon}`" class="shrink-0 rounded-lg bg-white/10 px-3 py-1.5 text-[13px] font-bold tabular-nums">{{ k.telepon }}</a>
            </li>
          </ul>
          <p v-if="!daftarKontak.length" class="text-[12px] text-white/50">Belum ada kontak.</p>
        </div>
        <div class="space-y-4">
          <div v-for="z in daftarZona" :key="z.kode" :class="kotak">
            <div class="flex items-center gap-2 mb-1">
              <span class="inline-block h-3 w-3 rounded-full" :style="{ background: z.warna || '#9AE66E' }"></span>
              <span class="font-bold text-[13.5px]">{{ z.kode }} · {{ z.nama }}</span>
              <span class="text-[11px] text-white/50">KM {{ z.km }}</span>
            </div>
            <div class="text-[12px] text-white/70">Pos FAR: {{ z.pos ?? '—' }} · Ambulans: {{ z.ambulans ?? '—' }}</div>
            <div v-if="z.pic" class="text-[12px] text-white/70">PIC {{ z.pic }} <a v-if="z.telepon" :href="`tel:${z.telepon}`" class="font-bold text-white">{{ z.telepon }}</a></div>
          </div>
          <div v-if="daftarTitik.length" :class="kotak">
            <div :class="judulBagian">Titik kumpul</div>
            <ul class="space-y-1 text-[12.5px]">
              <li v-for="t in daftarTitik" :key="t.kode"><b>{{ t.kode }}</b> {{ t.nama }}<span v-if="t.lokasi" class="text-white/50"> · {{ t.lokasi }}</span></li>
            </ul>
          </div>
          <div :class="kotak">
            <div :class="judulBagian">Prinsip 3A</div>
            <div class="flex flex-wrap gap-2">
              <span v-for="p in daftarPrinsip" :key="p" class="rounded-lg bg-white/10 px-3 py-1.5 text-[12.5px] font-bold">{{ p }}</span>
            </div>
          </div>
        </div>
      </section>

      <section v-if="siaga.tampil && tampil('siaga')" :class="kotak">
        <div :class="judulBagian">Personel siaga shift {{ siaga.shift }}</div>
        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
          <div v-for="(o, i) in daftarOrang" :key="i" class="rounded-xl bg-white/[0.05] px-3 py-2">
            <div :class="['font-bold', besar ? 'text-[17px]' : 'text-[13.5px]']">{{ o.nama }}</div>
            <div class="text-[11.5px] text-white/60">{{ o.posisi }}<span v-if="o.zona"> · {{ o.zona }}</span></div>
            <a v-if="o.telepon" :href="`tel:${o.telepon}`" class="text-[12.5px] font-bold tabular-nums">{{ o.telepon }}</a>
          </div>
        </div>
        <p v-if="!daftarOrang.length" class="text-[12px] text-white/50">Roster shift ini belum diisi.</p>
      </section>

      <section v-if="tampil('ethane')" class="grid gap-4 md:grid-cols-2">
        <div :class="kotak">
          <div :class="judulBagian">Laporkan dengan ETHANE</div>
          <ol class="space-y-2">
            <li v-for="(e, i) in daftarEthane" :key="i" class="flex gap-3">
              <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-[#9AE66E] font-extrabold text-[#0F1A14]">{{ e.kunci }}</span>
              <div><div class="font-bold text-[13px]">{{ e.judul }}</div><div class="text-[12px] text-white/70">{{ e.uraian }}</div></div>
            </li>
          </ol>
        </div>
        <div :class="kotak">
          <div :class="judulBagian">Alur respon</div>
          <ol class="space-y-2">
            <li v-for="(a, i) in daftarAlur" :key="i" class="flex gap-3">
              <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-white/10 text-[12px] font-bold">{{ i + 1 }}</span>
              <div><div class="font-bold text-[13px]">{{ a.judul }} <span class="font-normal text-white/50">· {{ a.sub }}</span></div><div class="text-[12px] text-white/70">{{ a.uraian }}</div></div>
            </li>
          </ol>
        </div>
      </section>

      <section v-if="tampil('triase')" :class="kotak">
        <div :class="judulBagian">Triase</div>
        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
          <div v-for="t in daftarTriase" :key="t.kode" class="rounded-xl overflow-hidden bg-white/[0.05]">
            <div :class="['px-3 py-2 font-extrabold text-[14px]', pita[t.kode]]">{{ t.kode }} · {{ t.label }}</div>
            <div class="px-3 py-2 space-y-1">
              <div class="text-[12.5px] font-bold">{{ t.respon }}</div>
              <div class="text-[11.5px] text-white/60">{{ t.contoh }}</div>
            </div>
          </div>
        </div>
      </section>

      <section v-if="daftarKuis.length && tampil('kuis')" :class="kotak">
        <div class="flex items-center justify-between gap-3 mb-3">
          <div :class="judulBagian" class="!mb-0">Kuis siaga</div>
          <div v-if="selesaiKuis" class="text-[12.5px] font-bold">Benar {{ skor }}/{{ daftarKuis.length }}</div>
        </div>
        <div class="space-y-4">
          <div v-for="(k, i) in daftarKuis" :key="k.id" class="space-y-2">
            <div class="text-[13.5px] font-bold">{{ i + 1 }}. {{ k.pertanyaan }}</div>
            <div v-if="k.pertanyaan_en" class="text-[12px] italic text-white/50">{{ k.pertanyaan_en }}</div>
            <div class="grid gap-1.5 md:grid-cols-2">
              <button v-for="p in pilihan" :key="p" type="button" :disabled="!!jawab[k.id]"
                :class="['text-left rounded-xl border px-3 py-2 text-[12.5px] transition', kelasKuis(k, p)]" @click="jawab[k.id] = p">
                <b>{{ p.toUpperCase() }}.</b> {{ k.opsi[p] }}
              </button>
            </div>
            <p v-if="jawab[k.id] && k.penjelasan" class="text-[11.5px] text-white/60">{{ k.penjelasan }}</p>
          </div>
        </div>
        <button v-if="selesaiKuis" type="button" class="mt-4 rounded-xl bg-[#9AE66E] px-4 py-2 text-[12.5px] font-bold text-[#0F1A14]" @click="ulangKuis">Soal lain</button>
      </section>

      <div v-if="besar" class="flex justify-center gap-2 pt-2">
        <span v-for="(b, i) in bagian" :key="b" :class="['h-1.5 rounded-full transition-all', i === aktif ? 'w-8 bg-white' : 'w-3 bg-white/30']"></span>
      </div>
    </div>
  </div>
</template>
