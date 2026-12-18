<script setup lang="ts">
/**
 * Surat Respon Manajemen auditi atas hasil Audit Internal SMKP Minerba (port
 * DBEST #24): kop berupa logo perusahaan, nama & alamat perusahaan di kaki
 * setiap lembar, judul, paragraf, butir respon bernomor, tanda tangan auditi
 * (PJO pada IUJP, KTT/PTL pada IUP), dan tembusan. Isi diukur di wadah
 * tersembunyi lalu dibagi ke lembar A4; Word disusun dari isi yang sama.
 */
import { computed, onMounted, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import CetakLayout from '../../../Components/Smkp/CetakLayout.vue';
import Lembar from '../../../Components/Smkp/Lembar.vue';
import Ikon from '../../../Components/Smkp/Ikon.vue';
import Dialog from '../../../Components/Dialog.vue';
import { useDialog } from '../../../dialog';
import { useSusunLembar } from '../../../smkp/lib/susunLembar';
import { useLogoRapi } from '../../../smkp/lib/logoRapi';
import type { BlokCetak as Blok } from '../../../smkp/lib/blokCetak';
import type { KopDok, PihakTtd, RingkasAudit, TtdForm } from '../../../smkp/types';
import BlankLayout from '../../../Layouts/BlankLayout.vue';

defineOptions({ layout: BlankLayout });

const props = defineProps<{
  audit: RingkasAudit;
  judul: string[];
  isi: { pembuka: string; pengantar: string; butir: string[]; penutup: string; tembusan: string[] };
  pihak: { kunci: PihakTtd; nama: string; jabatan: string; tempat: string; perusahaan: string };
  salam: string;
  logo: string | null;
  kaki: Array<{ t: string; tebal?: boolean; warna?: string }>;
  kurang: string[];
  ttd: TtdForm;
  kembali: string;
}>();

const { dialog, tanya, batal, lanjut } = useDialog();

/** Logo kepala surat dipangkas dari tepi kosong agar rata kiri dengan teks. */
const logoSurat = useLogoRapi(() => props.logo);

// Surat tidak memakai kop dokumen terkendali (Lembar `polos`); Word hanya mengambil logonya.
const dokSurat = computed<KopDok>(() => ({
  jenis: '', judul: 'Respon Manajemen', nomor: '', terbit: null, setuju: null, revisi: '', divisi: '', departemen: '',
  logo: props.logo, perusahaan: props.audit.perusahaan.nama,
}));

/** Blok lembar surat; tiap butir satu blok agar daftar panjang dapat berlanjut ke lembar berikutnya. */
type BlokSurat =
  | { k: 'judul'; isi: string[] }
  | { k: 'teks'; isi: string; lekat?: boolean; kecil?: boolean; rapat?: boolean }
  | { k: 'butir'; nomor: number; isi: string; kecil?: boolean; akhir: boolean }
  | { k: 'tandatangan' };

const paragraf = (t: string) => t.split(/\n\s*\n/).map((x) => x.trim()).filter(Boolean);

const blok = computed<BlokSurat[]>(() => {
  const b: BlokSurat[] = [{ k: 'judul', isi: props.judul }];
  paragraf(props.isi.pembuka).forEach((x) => b.push({ k: 'teks', isi: x }));
  const pengantar = paragraf(props.isi.pengantar);
  pengantar.forEach((x, i) => b.push({ k: 'teks', isi: x, lekat: i === pengantar.length - 1, rapat: i === pengantar.length - 1 }));
  props.isi.butir.forEach((x, i) => b.push({ k: 'butir', nomor: i + 1, isi: x, akhir: i === props.isi.butir.length - 1 }));
  // Paragraf penutup terakhir tidak dipisah dari tanda tangan.
  const penutup = paragraf(props.isi.penutup);
  penutup.forEach((x, i) => b.push({ k: 'teks', isi: x, lekat: i === penutup.length - 1 }));
  b.push({ k: 'tandatangan' });
  if (props.isi.tembusan.length) {
    b.push({ k: 'teks', isi: 'Tembusan:', kecil: true, lekat: true, rapat: true });
    props.isi.tembusan.forEach((x, i) => b.push({ k: 'butir', nomor: i + 1, isi: x, kecil: true, akhir: i === props.isi.tembusan.length - 1 }));
  }
  return b;
});

const { ukurEl, lembar } = useSusunLembar(blok, { bawah: 34 });
// Isi tiap lembar: blok utuh (surat tidak memuat tabel yang dipecah).
const halaman = computed(() => lembar.value?.map((isi) => isi.map((c) => ({ i: c.i, b: blok.value[c.i] }))) ?? null);

const jarak = (b: BlokSurat) => {
  if (b.k === 'judul') return 'pb-[18pt]';
  if (b.k === 'butir') return b.kecil ? '' : b.akhir ? 'pb-[12pt]' : 'pb-[4pt]';
  if (b.k === 'teks') return b.kecil ? 'pt-[6pt]' : b.rapat ? 'pb-[4pt]' : 'pb-[12pt]';
  return 'pb-[12pt]';
};

/* ---------- tanda tangan digital ---------- */
const gambar = computed(() => props.ttd.gambar[props.pihak.kunci] ?? null);
const bisaGambar = computed(() => !!props.ttd.bisaGambar?.[props.pihak.kunci]);
const galat = ref('');
const proses = ref(false);
const opsi = {
  preserveScroll: true, preserveState: true, only: ['ttd'],
  onStart: () => { proses.value = true; galat.value = ''; },
  onError: (e: Record<string, string>) => { galat.value = Object.values(e).filter(Boolean).join(' '); },
  onFinish: () => { proses.value = false; },
};

function unggah(e: Event) {
  const input = e.target as HTMLInputElement;
  const berkas = input.files?.[0];
  input.value = '';
  if (berkas) router.post(`${props.ttd.url}/ttd`, { pihak: props.pihak.kunci, berkas }, { ...opsi, forceFormData: true });
}

async function hapusTtd() {
  if (!await tanya({
    judul: 'Hapus gambar tanda tangan?',
    pesan: `Gambar tanda tangan ${props.pihak.jabatan} juga dipakai formulir lain audit ini dan ikut terhapus dari sana.`,
    labelAksi: 'Hapus',
    nada: 'bahaya',
  })) return;
  router.delete(`${props.ttd.url}/ttd/${props.pihak.kunci}`, opsi);
}

/* ---------- Word ---------- */
const blokWord = computed<Blok[]>(() => {
  const b: Blok[] = [{ k: 'judul', tingkat: 0, isi: props.judul }];
  paragraf(props.isi.pembuka).forEach((x) => b.push({ k: 'teks', inden: 0, isi: [x] }));
  const pengantar = paragraf(props.isi.pengantar);
  pengantar.forEach((x, i) => b.push({ k: 'teks', inden: 0, isi: [x], lekat: i === pengantar.length - 1 }));
  if (props.isi.butir.length) b.push({ k: 'daftar', gaya: '1.', inden: 1, butir: props.isi.butir.map((x) => ({ isi: [x] })) });
  const penutup = paragraf(props.isi.penutup);
  penutup.forEach((x, i) => b.push({ k: 'teks', inden: 0, isi: [x], lekat: i === penutup.length - 1 }));
  b.push({ k: 'ttd', id: 'respon', tata: 'surat' });
  if (props.isi.tembusan.length) {
    b.push({ k: 'teks', inden: 0, isi: ['Tembusan:'], lekat: true, kecil: true });
    b.push({ k: 'daftar', gaya: '1.', inden: 0, kecil: true, butir: props.isi.tembusan.map((x) => ({ isi: [x] })) });
  }
  return b;
});

const menyusunWord = ref(false);
async function unduhWord() {
  if (menyusunWord.value) return;
  menyusunWord.value = true;
  try {
    const { unduhWord: susunWord } = await import('../../../smkp/lib/wordCetak');
    await susunWord({
      namaBerkas: `Respon Manajemen Audit SMKP ${props.audit.perusahaan.nama} ${props.audit.tahun}`,
      judul: props.judul.join(' '),
      dok: dokSurat.value,
      blok: blokWord.value,
      surat: { kaki: props.kaki },
      ttd: { respon: [{
        peran: props.pihak.jabatan, nama: props.pihak.nama, jabatan: props.pihak.jabatan, gambar: gambar.value,
        tempat: props.pihak.tempat, salam: props.salam, perusahaan: props.pihak.perusahaan,
      }] },
    });
  } catch (e) {
    console.error(e);
    window.alert('Dokumen Word gagal disusun. Muat ulang halaman lalu coba lagi.');
  } finally {
    menyusunWord.value = false;
  }
}

// Tautan "Unduh Word" dari halaman lain membuka halaman ini dengan ?unduh=word.
onMounted(() => {
  const alamat = new URL(window.location.href);
  if (alamat.searchParams.get('unduh') !== 'word') return;
  alamat.searchParams.delete('unduh');
  router.replace({ url: alamat.pathname + alamat.search + alamat.hash, preserveState: true, preserveScroll: true });
  void unduhWord();
});

const peringatan = computed(() => (props.kurang.length
  ? `Respon Manajemen belum lengkap: ${props.kurang.join(', ')} belum diisi.`
  : null));
</script>

<template>
  <Head title="Respon Manajemen" />
  <CetakLayout judul="Respon Manajemen" :kembali="kembali" :peringatan="peringatan">
    <template #aksi>
      <button type="button" class="btn btn-kecil border border-white/20 bg-white/10 text-white hover:bg-white/20" :disabled="menyusunWord"
              title="Unduh sebagai dokumen Word (.docx) untuk disunting" @click="unduhWord">
        <Ikon nama="unduh" class="w-4 h-4" />
        <span>{{ menyusunWord ? 'Menyusun…' : 'Word' }}<span v-if="!menyusunWord" class="hidden sm:inline"> (.docx)</span></span>
      </button>
    </template>

    <!-- Wadah ukur: tata letak sama dengan lembar cetak, tidak terlihat. -->
    <div ref="ukurEl" class="smkp-ukur no-print" aria-hidden="true" inert>
      <Lembar polos :dok="dokSurat" :halaman="1" :dari="1" class="smkp-surat">
        <div class="surat-kepala" />
        <div data-awal />
        <div v-for="(b, i) in blok" :key="i" data-blok class="flow-root" :class="jarak(b)">
          <template v-if="b.k === 'judul'">
            <p v-for="(x, j) in b.isi" :key="j" class="text-center font-bold uppercase leading-[1.6]">{{ x }}</p>
          </template>
          <p v-else-if="b.k === 'teks'" class="text-justify whitespace-pre-line" :class="b.kecil ? 'text-[9pt] leading-[1.5]' : ''">{{ b.isi }}</p>
          <div v-else-if="b.k === 'butir'" class="flex" :class="b.kecil ? 'pl-[4mm] text-[9pt] leading-[1.5]' : 'pl-[7mm]'">
            <span class="flex-none" :class="b.kecil ? 'w-[6mm]' : 'w-[7mm]'">{{ b.nomor }}.</span><span class="min-w-0 flex-1 text-justify whitespace-pre-line">{{ b.isi }}</span>
          </div>
          <div v-else>
            <p class="pb-[6pt]">{{ pihak.tempat }}</p>
            <p>{{ salam }}</p>
            <p class="font-bold">{{ pihak.perusahaan }}</p>
            <div class="h-[22mm]" />
            <p class="font-bold underline">{{ pihak.nama || '……………………………' }}</p>
            <p class="font-bold">{{ pihak.jabatan }}</p>
          </div>
        </div>
      </Lembar>
    </div>

    <p v-if="!halaman" class="text-center text-[12.5px] text-slate-500 py-10">Menyusun halaman…</p>
    <template v-else>
      <Lembar v-for="(isiLembar, n) in halaman" :key="n" polos :dok="dokSurat" :halaman="n + 1" :dari="halaman.length" class="smkp-surat">
        <div class="surat-kepala">
          <img v-if="logoSurat" :src="logoSurat" :alt="`Logo ${pihak.perusahaan}`" class="block h-[15mm] w-auto max-w-[70mm] object-contain object-left">
          <p v-else class="pt-[5mm] text-[13pt] font-bold">{{ pihak.perusahaan }}</p>
        </div>
        <div v-for="x in isiLembar" :key="x.i" class="flow-root" :class="jarak(x.b)">
          <template v-if="x.b.k === 'judul'">
            <p v-for="(t, j) in x.b.isi" :key="j" class="text-center font-bold uppercase leading-[1.6]">{{ t }}</p>
          </template>
          <p v-else-if="x.b.k === 'teks'" class="text-justify whitespace-pre-line" :class="x.b.kecil ? 'text-[9pt] leading-[1.5]' : ''">{{ x.b.isi }}</p>
          <div v-else-if="x.b.k === 'butir'" class="flex" :class="x.b.kecil ? 'pl-[4mm] text-[9pt] leading-[1.5]' : 'pl-[7mm]'">
            <span class="flex-none" :class="x.b.kecil ? 'w-[6mm]' : 'w-[7mm]'">{{ x.b.nomor }}.</span><span class="min-w-0 flex-1 text-justify whitespace-pre-line">{{ x.b.isi }}</span>
          </div>
          <div v-else>
            <p class="pb-[6pt]">{{ pihak.tempat }}</p>
            <p>{{ salam }}</p>
            <p class="font-bold">{{ pihak.perusahaan }}</p>
            <div class="relative h-[22mm]">
              <img v-if="gambar" :src="gambar" :alt="`Tanda tangan ${pihak.nama || pihak.jabatan}`" class="absolute left-0 bottom-0 h-auto w-auto max-h-[22mm] max-w-[60mm]">
              <div v-if="bisaGambar" class="no-print absolute left-[62mm] bottom-[2mm] flex flex-wrap gap-1.5 text-[11px] leading-tight">
                <label class="cursor-pointer rounded-md border border-slate-300 bg-white px-2 py-1 font-semibold text-teal-700 hover:bg-slate-50" :class="proses ? 'pointer-events-none opacity-60' : ''">
                  {{ gambar ? 'Ganti TTD' : 'Unggah TTD' }}
                  <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="unggah">
                </label>
                <button v-if="gambar" type="button" class="rounded-md border border-slate-300 bg-white px-2 py-1 font-semibold text-rose-700 hover:bg-rose-50" :disabled="proses" @click="hapusTtd">Hapus</button>
              </div>
            </div>
            <p class="font-bold underline">{{ pihak.nama || '……………………………' }}</p>
            <p class="font-bold">{{ pihak.jabatan }}</p>
            <p v-if="galat" class="no-print mt-1 text-[11px] font-medium text-rose-600">{{ galat }}</p>
          </div>
        </div>
        <footer class="surat-kaki">
          <p v-for="(k, j) in kaki" :key="j" :class="k.tebal ? 'font-bold' : ''" :style="{ color: k.warna, fontSize: j === 0 ? '8pt' : undefined }">{{ k.t }}</p>
        </footer>
      </Lembar>
    </template>
    <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
  </CetakLayout>
</template>
